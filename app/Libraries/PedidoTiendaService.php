<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Pedido de la tienda a la persona que compra en la ciudad: la tienda arma la lista con los
 * productos del sistema (en caja, bulto, unidad…), se envía por WhatsApp y queda como compra
 * pendiente (compras.origen = 'pedido') en el depósito de la tienda, lista para recibirla
 * cuando llegue la mercancía. Lo que no existe en el sistema va como "producto nuevo" solo en
 * el texto y en las notas de la compra.
 */
final class PedidoTiendaService
{
    /** Días de cobertura para la sugerencia (demanda diaria de los últimos 30 días × días). */
    public const DIAS_SUGERENCIA = 7;

    /** Marcador del número de compra dentro del texto; el servidor lo reemplaza al guardar. */
    public const MARCA_NUMERO = '{NUMERO}';

    /**
     * Catálogo para armar el pedido: productos activos con su categoría, stock de la tienda
     * (todos sus depósitos), mínimo y ventas de 30 días en la tienda, presentaciones y una
     * cantidad sugerida en unidades base.
     */
    public static function catalogo(int $empresaId, int $sucursalId): array
    {
        $filas = Db::all(
            "SELECT p.producto_id, p.codigo, p.nombre, p.codigo_barras, p.supplier_part_no, p.unidad_medida,
                    p.imagen_principal, p.proveedor_id, COALESCE(pv.nombre, 'Sin proveedor') AS proveedor,
                    COALESCE(c.nombre, 'Sin categoría') AS categoria,
                    COALESCE(SUM(i.existencia), 0) AS existencia,
                    COALESCE(MAX(i.minimo), 0) AS minimo,
                    COALESCE((SELECT SUM(m.cantidad) FROM inventario_movimientos m
                              JOIN inventario im ON im.inventario_id = m.inventario_id
                              JOIN depositos dm ON dm.deposito_id = im.deposito_id
                              WHERE im.producto_id = p.producto_id AND dm.sucursal_id = ?
                                AND m.tipo = 'salida' AND m.referencia_tipo = 'ventas'
                                AND m.fecha_registro >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) AS vendido30
             FROM productos p
             LEFT JOIN categorias_productos c ON c.categoria_id = p.categoria_id
             LEFT JOIN proveedores pv ON pv.proveedor_id = p.proveedor_id
             LEFT JOIN inventario i ON i.producto_id = p.producto_id
                  AND i.deposito_id IN (SELECT deposito_id FROM depositos WHERE sucursal_id = ? AND estado = 'activo')
             WHERE p.empresa_id = ? AND p.estado = 'activo'
             GROUP BY p.producto_id
             ORDER BY categoria, p.nombre",
            [$sucursalId, $sucursalId, $empresaId]
        );
        if (!$filas) return [];

        $ids = array_map(fn ($f) => (int) $f['producto_id'], $filas);
        $in  = implode(',', $ids);

        $pres = [];
        foreach (Db::all("SELECT producto_id, unidad_id, nombre, factor_conversion FROM productos_unidades
                          WHERE producto_id IN ({$in}) AND factor_conversion > 1 ORDER BY factor_conversion") as $u) {
            $pres[(int) $u['producto_id']][] = ['id' => (int) $u['unidad_id'], 'n' => $u['nombre'], 'f' => (float) $u['factor_conversion']];
        }

        // Presentación con que esta tienda pidió/compró la última vez cada producto
        $ultima = [];
        foreach (Db::all(
            "SELECT d.producto_id, d.presentacion
             FROM compras_detalle d JOIN compras c ON c.compra_id = d.compra_id
             WHERE c.sucursal_id = ? AND c.estado <> 'cancelada' AND d.presentacion IS NOT NULL
             ORDER BY c.compra_id DESC", [$sucursalId]) as $r) {
            $ultima[(int) $r['producto_id']] ??= mb_strtolower((string) $r['presentacion']);
        }

        $out = [];
        foreach ($filas as $f) {
            $pid      = (int) $f['producto_id'];
            $exist    = (float) $f['existencia'];
            $minimo   = (float) $f['minimo'];
            $demanda  = (float) $f['vendido30'] / 30;
            $objetivo = max($demanda * self::DIAS_SUGERENCIA, $minimo);
            $sug      = $objetivo > 0 ? max(0.0, ceil($objetivo - $exist)) : 0.0;

            $p = $pres[$pid] ?? [];
            $porDefecto = 0;
            if ($p) {
                $porDefecto = end($p)['id']; // la mayor (caja, bulto…)
                foreach ($p as $u) {
                    if (isset($ultima[$pid]) && mb_strtolower($u['n']) === $ultima[$pid]) $porDefecto = $u['id'];
                }
            }

            $out[] = [
                'id'   => $pid,
                'c'    => $f['codigo'],
                'n'    => $f['nombre'],
                'cat'  => $f['categoria'],
                'pv'   => (int) ($f['proveedor_id'] ?? 0),
                'pvn'  => $f['proveedor'],
                'b'    => trim(($f['codigo_barras'] ?? '') . ' ' . ($f['supplier_part_no'] ?? '')),
                'um'   => ProductoService::abreviatura((string) ($f['unidad_medida'] ?: 'und')),
                'img'  => $f['imagen_principal'] ? '/assets/uploads/' . $f['imagen_principal'] : null,
                'ex'   => round($exist, 2),
                'min'  => round($minimo, 2),
                'v30'  => round((float) $f['vendido30'], 2),
                'sug'  => $sug,
                'pres' => $p,
                'pd'   => $porDefecto,
            ];
        }
        return $out;
    }

    /**
     * Guarda el pedido como compra pendiente en el depósito de la tienda.
     *
     * @param array  $lineas [{producto_id, cantidad, unidad_id?, nota?}] cantidad en la presentación elegida
     * @param array  $nuevos [{nombre, cantidad, unidad}] productos que no están en el sistema
     * @param string $texto  mensaje de WhatsApp con MARCA_NUMERO donde va el número de la compra
     * @param array  $ctx    empresa_id, sucursal_id, deposito_id
     * @return array{compra_id:int, numero:string, texto:string}
     */
    public static function crear(array $lineas, array $nuevos, string $notas, string $texto, array $ctx, ?int $proveedorForzado = null): array
    {
        if ($proveedorForzado && !Db::value("SELECT COUNT(*) FROM proveedores WHERE proveedor_id = ? AND empresa_id = ?", [$proveedorForzado, $ctx['empresa_id']])) {
            throw new \RuntimeException('El proveedor elegido no existe.');
        }
        $deposito = (int) $ctx['deposito_id'];
        SucursalService::exigirDepositoDeSucursal($deposito, (int) $ctx['sucursal_id']);

        $items  = [];
        $vistos = [];
        foreach ($lineas as $l) {
            $pid  = (int) ($l['producto_id'] ?? 0);
            $cant = round((float) ($l['cantidad'] ?? 0), 2);
            if ($pid <= 0 || $cant <= 0) continue;
            if (isset($vistos[$pid])) throw new \RuntimeException('Un producto está repetido en el pedido.');
            $vistos[$pid] = true;

            $prod = Db::row("SELECT proveedor_id FROM productos WHERE producto_id = ? AND empresa_id = ? AND estado = 'activo'", [$pid, $ctx['empresa_id']]);
            if (!$prod) {
                throw new \RuntimeException('Un producto del pedido ya no existe o está inactivo. Recarga la página.');
            }
            $unidadId = (int) ($l['unidad_id'] ?? 0);
            $factor   = 1.0;
            $presNom  = '';
            if ($unidadId > 0) {
                $u = Db::row("SELECT nombre, factor_conversion FROM productos_unidades WHERE unidad_id = ? AND producto_id = ?", [$unidadId, $pid]);
                if (!$u) throw new \RuntimeException('La presentación elegida no es de ese producto. Recarga la página.');
                $factor  = max(1.0, (float) $u['factor_conversion']);
                $presNom = (string) $u['nombre'];
            }
            $costoBase = PrecioTienda::costo($pid, (int) $ctx['sucursal_id']);
            $items[] = [
                'producto_id' => $pid,
                'proveedor'   => $proveedorForzado ?: (int) ($prod['proveedor_id'] ?? 0),
                'cantidad'    => $cant,                 // en la presentación
                'costo'       => $costoBase * $factor,  // costo de la presentación (estimado)
                'unidad_id'   => $unidadId ?: null,
                'pres_nombre' => $presNom,
                'pres_factor' => $factor,
                'deposito_id' => $deposito,
            ];
        }

        $extra = [];
        foreach ($nuevos as $n) {
            $nombre = mb_substr(trim((string) ($n['nombre'] ?? '')), 0, 120);
            $cant   = round((float) ($n['cantidad'] ?? 0), 2);
            if ($nombre === '' || $cant <= 0) continue;
            $extra[] = '- ' . rtrim(rtrim(number_format($cant, 2, '.', ''), '0'), '.') . ' ' . mb_substr(trim((string) ($n['unidad'] ?? '')), 0, 20) . ' ' . $nombre;
        }
        if (!$items) {
            throw new \RuntimeException($extra
                ? 'Agrega al menos un producto del sistema; los productos nuevos van junto a ellos (o créalos primero en Productos).'
                : 'Agrega al menos un producto con cantidad.');
        }

        // Un pedido (compra pendiente) por proveedor: cada uno se compra y se factura por separado
        $porProveedor = [];
        foreach ($items as $it) { $porProveedor[$it['proveedor']][] = $it; }
        ksort($porProveedor);

        $creadas = [];
        $primera = true;
        foreach ($porProveedor as $provId => $grupo) {
            $provNombre = $provId ? (string) Db::value("SELECT nombre FROM proveedores WHERE proveedor_id = ?", [$provId]) : 'Sin proveedor';
            $nota = 'Pedido interno (' . date('d/m/Y') . ') · ' . $provNombre;
            if (trim($notas) !== '') $nota .= "\nNota: " . mb_substr(trim($notas), 0, 500);
            if ($extra && $primera) $nota .= "\nProductos nuevos (no están en el sistema):\n" . implode("\n", $extra);
            $primera = false;

            foreach ($grupo as &$g) { unset($g['proveedor']); }
            unset($g);
            $compraId = CompraService::registrar([
                'guardar_como_pendiente' => true,
                'proveedor_id'           => $provId ?: null,
                'notas'                  => $nota,
                'items'                  => $grupo,
            ], ['empresa_id' => (int) $ctx['empresa_id'], 'sucursal_id' => (int) $ctx['sucursal_id'], 'deposito_id' => $deposito]);
            $creadas[] = ['compra_id' => $compraId, 'proveedor' => $provNombre,
                          'numero' => (string) Db::value("SELECT numero_factura FROM compras WHERE compra_id = ?", [$compraId])];
        }

        $numeros = implode(' + ', array_column($creadas, 'numero'));
        $texto   = mb_substr(str_replace(self::MARCA_NUMERO, $numeros, $texto), 0, 20000);
        foreach ($creadas as $c) {
            Db::update('compras', ['origen' => 'pedido', 'pedido_texto' => $texto !== '' ? $texto : null, 'pedido_estado' => 'enviado'], ['compra_id' => $c['compra_id']]);
        }

        return ['compra_id' => $creadas[0]['compra_id'], 'numero' => $numeros, 'texto' => $texto, 'compras' => $creadas];
    }

    /** Últimos pedidos de la tienda con su estado. */
    public static function historial(int $empresaId, int $sucursalId, int $limite = 30): array
    {
        return Db::all(
            "SELECT c.compra_id, c.numero_factura, c.estado, c.pedido_estado, c.fecha_registro, c.fecha_compra, u.username,
                    COALESCE(pv.nombre, 'Sin proveedor') AS proveedor,
                    (SELECT COUNT(*) FROM compras_detalle d WHERE d.compra_id = c.compra_id) AS lineas,
                    (SELECT COUNT(*) FROM compras_detalle d WHERE d.compra_id = c.compra_id AND d.comprado = 1) AS comprados
             FROM compras c LEFT JOIN users u ON u.id = c.usuario_id LEFT JOIN proveedores pv ON pv.proveedor_id = c.proveedor_id
             WHERE c.empresa_id = ? AND c.sucursal_id = ? AND c.origen = 'pedido'
             ORDER BY c.compra_id DESC LIMIT " . max(1, min(100, $limite)),
            [$empresaId, $sucursalId]
        );
    }

    /** Líneas de un pedido para repetirlo (en la presentación en que se pidió) y su texto. */
    public static function detalle(int $compraId, int $empresaId, int $sucursalId): ?array
    {
        $c = Db::row(
            "SELECT compra_id, numero_factura, estado, pedido_texto FROM compras
             WHERE compra_id = ? AND empresa_id = ? AND sucursal_id = ? AND origen = 'pedido'",
            [$compraId, $empresaId, $sucursalId]
        );
        if (!$c) return null;
        $c['lineas'] = [];
        foreach (Db::all("SELECT d.producto_id, d.cantidad, d.presentacion, d.factor_presentacion FROM compras_detalle d WHERE d.compra_id = ?", [$compraId]) as $d) {
            $factor   = max(1.0, (float) $d['factor_presentacion']);
            $unidadId = null;
            if ($factor > 1 && $d['presentacion'] !== null) {
                $unidadId = Db::value(
                    "SELECT unidad_id FROM productos_unidades WHERE producto_id = ? AND LOWER(nombre) = LOWER(?) LIMIT 1",
                    [(int) $d['producto_id'], $d['presentacion']]
                );
            }
            $c['lineas'][] = [
                'producto_id' => (int) $d['producto_id'],
                'unidad_id'   => $unidadId ? (int) $unidadId : 0,
                'cantidad'    => round((float) $d['cantidad'] / ($unidadId ? $factor : 1), 2),
            ];
        }
        return $c;
    }

    /** A quién se le manda el pedido (comprador en la ciudad). */
    public static function destinatario(int $empresaId): array
    {
        $r = Db::row("SELECT pedido_contacto, pedido_telefono FROM companies WHERE empresa_id = ?", [$empresaId]) ?? [];
        $tel = (string) ($r['pedido_telefono'] ?? '');
        return [
            'contacto' => (string) ($r['pedido_contacto'] ?? ''),
            'telefono' => $tel,
            'wa'       => $tel !== '' ? EstadoCuenta::telefonoWhatsapp($tel) : '',
        ];
    }

    /** Notas del pedido sin la línea automática "Pedido interno (fecha) · proveedor". */
    public static function notasUsuario(string $notas): string
    {
        $l = array_filter(preg_split('/\R/', trim($notas)) ?: [], fn ($x) => trim($x) !== '' && !str_starts_with(trim($x), 'Pedido interno ('));
        return implode("\n", $l);
    }

    /** Mensaje de WhatsApp (con negritas) de un pedido, para mandarlo al comprador. */
    public static function textoWhatsapp(array $p, string $tienda): string
    {
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $plural = function (string $u, float $q): string {
            $u = mb_strtolower($u);
            if ($q == 1.0 || preg_match('/\s/', $u) || in_array($u, ['uds', 'und', 'lb', 'kg', 'oz', 'lt', 'm', 'pie', 'yd', 'pulg', 'gal'], true)) return $u;
            return preg_match('/[aeiou]$/', $u) ? $u . 's' : $u . 'es';
        };
        $l = ['*PEDIDO DE COMPRA*', '*' . $p['proveedor'] . '*', 'Pedido ' . $p['numero_factura'] . ' · ' . date('d/m/Y', strtotime((string) $p['fecha_registro']))];
        if ($tienda !== '') $l[] = 'Para: ' . $tienda;
        $l[] = '';
        foreach ($p['items'] as $it) {
            $u = mb_strtolower((string) $it['unidad']);
            $l[] = '• ' . $n($it['pedida']) . ' ' . ($u === 'uds' ? ((float) $it['pedida'] == 1.0 ? 'und' : 'uds') : $plural($u, (float) $it['pedida'])) . ' ' . $it['nombre'];
        }
        $notas = self::notasUsuario((string) $p['notas']);
        if ($notas !== '') { $l[] = ''; $l[] = '📝 ' . preg_replace('/\s*\n\s*/', ' · ', $notas); }
        $l[] = '';
        $l[] = 'Total: ' . count($p['items']) . (count($p['items']) === 1 ? ' producto' : ' productos');
        return implode("\n", $l);
    }

    // ── Lista y ficha del pedido (pantallas internas) ─────────────────────────────────────────

    /** Estado que se muestra de un pedido: el del pedido mientras espera, luego el de la compra. */
    public static function etiquetaEstado(array $p): array
    {
        $estado = (string) $p['estado'];
        if ($estado === 'pendiente') {
            $paso = (string) ($p['pedido_estado'] ?? 'enviado');
            if ($paso === 'en_compra') return ['en_compra', 'Comprando ' . (int) ($p['comprados'] ?? 0) . '/' . (int) ($p['lineas'] ?? 0), 'bg-sky-100 text-sky-800'];
            if ($paso === 'comprado')  return ['comprado', 'Comprado · por recibir', 'bg-violet-100 text-violet-800'];
            return ['nuevo', 'Por comprar', 'bg-amber-100 text-amber-800'];
        }
        return [
            'parcialmente_recibida' => ['parcial', 'Llegó una parte', 'bg-sky-100 text-sky-800'],
            'recibida'              => ['recibido', 'Recibido', 'bg-emerald-100 text-emerald-800'],
            'cancelada'             => ['anulado', 'Anulado', 'bg-gray-100 text-gray-500'],
        ][$estado] ?? [$estado, ucfirst($estado), 'bg-gray-100 text-gray-600'];
    }

    /**
     * Pedidos de la sucursal activa (más recientes primero).
     * @param string $filtro todos | nuevo | en_compra | comprado | recibido | anulado
     */
    public static function lista(int $empresaId, int $sucursalId, string $filtro = 'todos', string $buscar = '', int $limite = 200): array
    {
        $where  = "c.empresa_id = ? AND c.sucursal_id = ? AND c.origen = 'pedido'";
        $params = [$empresaId, $sucursalId];
        $where .= match ($filtro) {
            'nuevo'     => " AND c.estado = 'pendiente' AND COALESCE(c.pedido_estado, 'enviado') = 'enviado'",
            'en_compra' => " AND c.estado = 'pendiente' AND c.pedido_estado = 'en_compra'",
            'comprado'  => " AND c.estado = 'pendiente' AND c.pedido_estado = 'comprado'",
            'recibido'  => " AND c.estado IN ('recibida', 'parcialmente_recibida')",
            'anulado'   => " AND c.estado = 'cancelada'",
            default     => '',
        };
        if ($buscar !== '') {
            $where .= " AND (c.numero_factura LIKE ? OR pv.nombre LIKE ?)";
            array_push($params, "%{$buscar}%", "%{$buscar}%");
        }
        return Db::all(
            "SELECT c.compra_id, c.numero_factura, c.estado, c.pedido_estado, c.fecha_registro, c.fecha_comprado, c.comprobantes,
                    COALESCE(pv.nombre, 'Sin proveedor') AS proveedor, u.username AS creador, ub.username AS comprador,
                    (SELECT COUNT(*) FROM compras_detalle d WHERE d.compra_id = c.compra_id) AS lineas,
                    (SELECT COUNT(*) FROM compras_detalle d WHERE d.compra_id = c.compra_id AND d.comprado = 1) AS comprados
             FROM compras c
             LEFT JOIN proveedores pv ON pv.proveedor_id = c.proveedor_id
             LEFT JOIN users u ON u.id = c.usuario_id
             LEFT JOIN users ub ON ub.id = c.comprador_id
             WHERE {$where}
             ORDER BY c.compra_id DESC LIMIT " . max(1, min(500, $limite)),
            $params
        );
    }

    /** Conteo por estado para los botones de filtro de la lista. */
    public static function conteos(int $empresaId, int $sucursalId): array
    {
        $r = Db::row(
            "SELECT COUNT(*) AS todos,
                    COALESCE(SUM(estado = 'pendiente' AND COALESCE(pedido_estado, 'enviado') = 'enviado'), 0) AS nuevo,
                    COALESCE(SUM(estado = 'pendiente' AND pedido_estado = 'en_compra'), 0) AS en_compra,
                    COALESCE(SUM(estado = 'pendiente' AND pedido_estado = 'comprado'), 0) AS comprado,
                    COALESCE(SUM(estado IN ('recibida', 'parcialmente_recibida')), 0) AS recibido,
                    COALESCE(SUM(estado = 'cancelada'), 0) AS anulado
             FROM compras WHERE empresa_id = ? AND sucursal_id = ? AND origen = 'pedido'",
            [$empresaId, $sucursalId]
        ) ?? [];
        return array_map('intval', $r);
    }

    /** Pedido completo para su pantalla: cabecera, líneas (pedido vs comprado) y fotos de factura. */
    public static function ficha(int $compraId, int $empresaId, int $sucursalId): ?array
    {
        $p = Db::row(
            "SELECT c.*, COALESCE(pv.nombre, 'Sin proveedor') AS proveedor, u.username AS creador, ub.username AS comprador,
                    (SELECT COUNT(*) FROM compras_detalle d WHERE d.compra_id = c.compra_id) AS lineas,
                    (SELECT COUNT(*) FROM compras_detalle d WHERE d.compra_id = c.compra_id AND d.comprado = 1) AS comprados
             FROM compras c
             LEFT JOIN proveedores pv ON pv.proveedor_id = c.proveedor_id
             LEFT JOIN users u ON u.id = c.usuario_id
             LEFT JOIN users ub ON ub.id = c.comprador_id
             WHERE c.compra_id = ? AND c.empresa_id = ? AND c.sucursal_id = ? AND c.origen = 'pedido'",
            [$compraId, $empresaId, $sucursalId]
        );
        if (!$p) return null;
        $p['fotos'] = json_decode((string) ($p['comprobantes'] ?? ''), true) ?: [];
        $p['items'] = [];
        foreach (Db::all(
            "SELECT d.detalle_id, d.cantidad, d.cantidad_pedida, d.cantidad_recibida, d.comprado, d.costo, d.total_linea, d.presentacion, d.factor_presentacion,
                    p.codigo, p.nombre, p.unidad_medida
             FROM compras_detalle d JOIN productos p ON p.producto_id = d.producto_id
             WHERE d.compra_id = ? ORDER BY p.nombre", [$compraId]) as $d) {
            $factor = max(1.0, (float) $d['factor_presentacion']);
            $pedida = (float) ($d['cantidad_pedida'] ?? $d['cantidad']);
            $p['items'][] = [
                'id'       => (int) $d['detalle_id'],
                'codigo'   => $d['codigo'],
                'nombre'   => $d['nombre'],
                'unidad'   => $factor > 1 && $d['presentacion'] ? (string) $d['presentacion'] : ProductoService::abreviatura((string) ($d['unidad_medida'] ?: 'und')),
                'factor'   => $factor,
                'um'       => ProductoService::abreviatura((string) ($d['unidad_medida'] ?: 'und')),
                'pedida'   => round($pedida / $factor, 2),
                'estado'   => (int) $d['comprado'],
                'comprada' => (int) $d['comprado'] === 1 ? round((float) $d['cantidad'] / $factor, 2) : null,
                'recibida' => round((float) $d['cantidad_recibida'] / $factor, 2),
                'costo'    => round((float) $d['costo'] * $factor, 4),
                'total'    => (float) $d['total_linea'],
            ];
        }
        return $p;
    }

    // ── Cambios a un pedido que todavía no se compra del todo ────────────────────────────────

    private static function pedidoEditable(int $compraId, int $empresaId, int $sucursalId): array
    {
        $c = Db::row(
            "SELECT * FROM compras WHERE compra_id = ? AND empresa_id = ? AND sucursal_id = ? AND origen = 'pedido' AND estado = 'pendiente'
               AND COALESCE(pedido_estado, 'enviado') IN ('enviado', 'en_compra')", [$compraId, $empresaId, $sucursalId]);
        if (!$c) throw new \RuntimeException('Este pedido ya no admite cambios (ya está comprado, recibido o anulado).');
        return $c;
    }

    private static function recalcular(int $compraId): void
    {
        $t = round((float) Db::value("SELECT COALESCE(SUM(total_linea), 0) FROM compras_detalle WHERE compra_id = ?", [$compraId]), 2);
        Db::update('compras', ['monto_subtotal' => $t, 'monto_itbms' => 0, 'monto_total' => $t], ['compra_id' => $compraId]);
    }

    /** Datos para editar un pedido: lo que se puede cambiar, lo ya comprado (bloqueado) y el proveedor. */
    public static function paraEditar(int $compraId, int $empresaId, int $sucursalId): ?array
    {
        try { $c = self::pedidoEditable($compraId, $empresaId, $sucursalId); } catch (\RuntimeException) { return null; }
        $out = [
            'id' => (int) $c['compra_id'], 'numero' => $c['numero_factura'], 'proveedor_id' => (int) ($c['proveedor_id'] ?? 0),
            'proveedor' => (string) (Db::value("SELECT nombre FROM proveedores WHERE proveedor_id = ?", [(int) ($c['proveedor_id'] ?? 0)]) ?: 'Sin proveedor'),
            'notas' => (string) $c['notas'], 'lineas' => [], 'bloqueadas' => [],
        ];
        foreach (Db::all(
            "SELECT d.producto_id, d.cantidad, d.cantidad_pedida, d.comprado, d.presentacion, d.factor_presentacion, p.codigo, p.nombre, p.unidad_medida
             FROM compras_detalle d JOIN productos p ON p.producto_id = d.producto_id WHERE d.compra_id = ? ORDER BY p.nombre", [$compraId]) as $d) {
            $factor = max(1.0, (float) $d['factor_presentacion']);
            $pedida = (float) ($d['cantidad_pedida'] ?? $d['cantidad']);
            if ((int) $d['comprado'] === 1) {
                $out['bloqueadas'][] = [
                    'codigo' => $d['codigo'], 'nombre' => $d['nombre'], 'comprada' => round((float) $d['cantidad'] / $factor, 2),
                    'unidad' => $factor > 1 && $d['presentacion'] ? (string) $d['presentacion'] : ProductoService::abreviatura((string) ($d['unidad_medida'] ?: 'und')),
                ];
                continue;
            }
            $unidadId = 0;
            if ($factor > 1 && $d['presentacion'] !== null) {
                $unidadId = (int) Db::value("SELECT unidad_id FROM productos_unidades WHERE producto_id = ? AND LOWER(nombre) = LOWER(?) LIMIT 1", [(int) $d['producto_id'], $d['presentacion']]);
            }
            $out['lineas'][] = ['producto_id' => (int) $d['producto_id'], 'unidad_id' => $unidadId, 'cantidad' => round($pedida / ($unidadId ? $factor : 1), 2)];
        }
        return $out;
    }

    /**
     * Guarda los cambios de un pedido que todavía no se terminó de comprar: cambia el proveedor y
     * reemplaza las líneas sin comprar por las del formulario (las ya compradas no se tocan).
     *
     * @return array{lineas:int, omitidas:string[]}
     */
    public static function actualizar(int $compraId, ?int $proveedorId, array $lineas, array $nuevos, string $notas, array $ctx): array
    {
        $c = self::pedidoEditable($compraId, (int) $ctx['empresa_id'], (int) $ctx['sucursal_id']);
        if ($proveedorId && !Db::value("SELECT COUNT(*) FROM proveedores WHERE proveedor_id = ? AND empresa_id = ?", [$proveedorId, $ctx['empresa_id']])) {
            throw new \RuntimeException('El proveedor elegido no existe.');
        }

        $compradas = [];
        foreach (Db::all("SELECT producto_id FROM compras_detalle WHERE compra_id = ? AND comprado = 1", [$compraId]) as $r) $compradas[(int) $r['producto_id']] = true;

        // Validar todo antes de borrar nada
        $nuevasLineas = []; $omitidas = []; $vistos = [];
        foreach ($lineas as $l) {
            $pid  = (int) ($l['producto_id'] ?? 0);
            $cant = round((float) ($l['cantidad'] ?? 0), 2);
            if ($pid <= 0 || $cant <= 0 || isset($vistos[$pid])) continue;
            $vistos[$pid] = true;
            if (!Db::value("SELECT COUNT(*) FROM productos WHERE producto_id = ? AND empresa_id = ? AND estado = 'activo'", [$pid, $ctx['empresa_id']])) {
                throw new \RuntimeException('Un producto del pedido ya no existe o está inactivo. Recarga la página.');
            }
            if (isset($compradas[$pid])) { $omitidas[] = (string) Db::value("SELECT nombre FROM productos WHERE producto_id = ?", [$pid]); continue; }
            $unidadId = (int) ($l['unidad_id'] ?? 0);
            $factor = 1.0; $presNom = '';
            if ($unidadId > 0) {
                $u = Db::row("SELECT nombre, factor_conversion FROM productos_unidades WHERE unidad_id = ? AND producto_id = ?", [$unidadId, $pid]);
                if (!$u) throw new \RuntimeException('La presentación elegida no es de ese producto. Recarga la página.');
                $factor = max(1.0, (float) $u['factor_conversion']); $presNom = (string) $u['nombre'];
            }
            $base = round($cant * $factor, 2);
            $costo = PrecioTienda::costo($pid, (int) $ctx['sucursal_id']);
            $nuevasLineas[] = [
                'compra_id' => $compraId, 'producto_id' => $pid, 'cantidad' => $base, 'cantidad_recibida' => 0, 'comprado' => 0,
                'cantidad_pedida' => $base, 'costo' => $costo, 'presentacion' => $presNom !== '' ? $presNom : null,
                'factor_presentacion' => $factor, 'itbms' => 0, 'total_linea' => round($base * $costo, 2),
            ];
        }
        if (!$nuevasLineas && !$compradas) throw new \RuntimeException('El pedido debe tener al menos un producto. Si ya no hace falta, anúlalo.');

        Db::query("DELETE FROM compras_detalle WHERE compra_id = ? AND comprado <> 1", [$compraId]);
        foreach ($nuevasLineas as $linea) Db::insert('compras_detalle', $linea);
        self::recalcular($compraId);

        $nota = trim((string) $c['notas']);
        $extra = [];
        foreach ($nuevos as $n) {
            $nombre = mb_substr(trim((string) ($n['nombre'] ?? '')), 0, 120);
            $cant = round((float) ($n['cantidad'] ?? 0), 2);
            if ($nombre !== '' && $cant > 0) $extra[] = '- ' . rtrim(rtrim(number_format($cant, 2, '.', ''), '0'), '.') . ' ' . mb_substr(trim((string) ($n['unidad'] ?? '')), 0, 20) . ' ' . $nombre;
        }
        if ($extra) $nota .= "\nProductos nuevos agregados (" . date('d/m/Y') . "):\n" . implode("\n", $extra);
        if (trim($notas) !== '') $nota .= "\nNota (" . date('d/m/Y') . '): ' . mb_substr(trim($notas), 0, 500);
        Db::update('compras', ['proveedor_id' => $proveedorId ?: null, 'notas' => $nota], ['compra_id' => $compraId]);

        return ['lineas' => count($nuevasLineas), 'omitidas' => $omitidas];
    }

    /** Quita una línea que todavía no se compró (el pedido debe quedar con al menos una). */
    public static function quitarLinea(int $compraId, int $detalleId, int $empresaId, int $sucursalId): void
    {
        self::pedidoEditable($compraId, $empresaId, $sucursalId);
        $d = Db::row("SELECT comprado FROM compras_detalle WHERE detalle_id = ? AND compra_id = ?", [$detalleId, $compraId]);
        if (!$d) throw new \RuntimeException('La línea no es de este pedido.');
        if ((int) $d['comprado'] === 1) throw new \RuntimeException('Esa línea ya se compró: no se puede quitar.');
        if ((int) Db::value("SELECT COUNT(*) FROM compras_detalle WHERE compra_id = ?", [$compraId]) <= 1) {
            throw new \RuntimeException('El pedido debe tener al menos un producto. Si ya no hace falta, anúlalo.');
        }
        Db::query("DELETE FROM compras_detalle WHERE detalle_id = ?", [$detalleId]);
        self::recalcular($compraId);
    }

    // ── Comprador en la ciudad ────────────────────────────────────────────────────────────────
    // Lista de compras del pedido: el comprador marca lo que va comprando (cantidad y costo reales)
    // y al terminar el pedido queda "comprado". El inventario NO sube aquí: sube cuando la tienda
    // recibe la mercancía (Compras → Recibir), como siempre.

    /** Pedidos de todas las tiendas que todavía hay que comprar. */
    public static function paraComprar(int $empresaId): array
    {
        return Db::all(
            "SELECT c.compra_id, c.numero_factura, c.pedido_estado, c.fecha_registro, b.nombre AS tienda,
                    COALESCE(pv.nombre, 'Sin proveedor') AS proveedor,
                    COUNT(d.detalle_id) AS lineas,
                    COALESCE(SUM(d.comprado = 1), 0) AS comprados,
                    COALESCE(SUM(d.comprado = 2), 0) AS no_encontrados
             FROM compras c
             JOIN branches b ON b.sucursal_id = c.sucursal_id
             LEFT JOIN proveedores pv ON pv.proveedor_id = c.proveedor_id
             LEFT JOIN compras_detalle d ON d.compra_id = c.compra_id
             WHERE c.empresa_id = ? AND c.origen = 'pedido' AND c.estado = 'pendiente'
               AND c.pedido_estado IN ('enviado', 'en_compra')
             GROUP BY c.compra_id, c.numero_factura, c.pedido_estado, c.fecha_registro, b.nombre, pv.nombre
             ORDER BY b.nombre, pv.nombre, c.compra_id",
            [$empresaId]
        );
    }

    /** Pedido con sus líneas listas para marcar (cantidades y costos en la presentación pedida). */
    public static function paraMarcar(int $compraId, int $empresaId): ?array
    {
        $c = Db::row(
            "SELECT c.compra_id, c.numero_factura, c.pedido_estado, c.notas, c.proveedor_id, c.numero_factura_proveedor,
                    c.fecha_registro, c.comprobantes, b.nombre AS tienda, COALESCE(pv.nombre, 'Sin proveedor') AS proveedor
             FROM compras c JOIN branches b ON b.sucursal_id = c.sucursal_id
             LEFT JOIN proveedores pv ON pv.proveedor_id = c.proveedor_id
             WHERE c.compra_id = ? AND c.empresa_id = ? AND c.origen = 'pedido' AND c.estado = 'pendiente'
               AND c.pedido_estado IN ('enviado', 'en_compra')",
            [$compraId, $empresaId]
        );
        if (!$c) return null;
        $c['fotos'] = json_decode((string) ($c['comprobantes'] ?? ''), true) ?: [];
        unset($c['comprobantes']);
        $c['lineas'] = [];
        foreach (Db::all(
            "SELECT d.detalle_id, d.producto_id, d.cantidad, d.cantidad_pedida, d.comprado, d.costo, d.presentacion, d.factor_presentacion,
                    p.codigo, p.nombre, p.imagen_principal, p.unidad_medida
             FROM compras_detalle d JOIN productos p ON p.producto_id = d.producto_id
             WHERE d.compra_id = ? ORDER BY p.nombre", [$compraId]) as $d) {
            $factor  = max(1.0, (float) $d['factor_presentacion']);
            $pedida  = (float) ($d['cantidad_pedida'] ?? $d['cantidad']);
            $c['lineas'][] = [
                'id'        => (int) $d['detalle_id'],
                'codigo'    => $d['codigo'],
                'nombre'    => $d['nombre'],
                'img'       => $d['imagen_principal'] ? '/assets/uploads/' . $d['imagen_principal'] : null,
                'unidad'    => $factor > 1 && $d['presentacion'] ? (string) $d['presentacion'] : ProductoService::abreviatura((string) ($d['unidad_medida'] ?: 'und')),
                'factor'    => $factor,
                'um'        => ProductoService::abreviatura((string) ($d['unidad_medida'] ?: 'und')),
                'pedida'    => round($pedida / $factor, 2),
                'estado'    => (int) $d['comprado'],
                'comprada'  => (int) $d['comprado'] === 1 ? round((float) $d['cantidad'] / $factor, 2) : null,
                'costo'     => round((float) $d['costo'] * $factor, 4),   // por presentación (el estimado hasta que se compre)
            ];
        }
        return $c;
    }

    /** @return array{comprados:int, lineas:int} avance del pedido */
    private static function avance(int $compraId): array
    {
        $r = Db::row("SELECT COUNT(*) AS lineas, COALESCE(SUM(comprado = 1), 0) AS comprados FROM compras_detalle WHERE compra_id = ?", [$compraId]) ?? [];
        return ['comprados' => (int) ($r['comprados'] ?? 0), 'lineas' => (int) ($r['lineas'] ?? 0)];
    }

    /**
     * Marca una línea: estado 1 = comprado (cantidad y costo por presentación), 2 = no se encontró,
     * 0 = desmarcar (vuelve a lo pedido). `cantidad` de la línea pasa a ser lo realmente comprado.
     */
    public static function marcarLinea(int $compraId, int $detalleId, int $estado, float $cantidad, float $costo, int $usuarioId, int $empresaId): array
    {
        if (!in_array($estado, [0, 1, 2], true)) throw new \RuntimeException('Estado de línea no válido.');
        if (!self::paraMarcar($compraId, $empresaId)) throw new \RuntimeException('Este pedido ya no está en compra.');
        $d = Db::row("SELECT * FROM compras_detalle WHERE detalle_id = ? AND compra_id = ?", [$detalleId, $compraId]);
        if (!$d) throw new \RuntimeException('La línea no es de este pedido.');

        $factor = max(1.0, (float) $d['factor_presentacion']);
        $pedida = (float) ($d['cantidad_pedida'] ?? $d['cantidad']);
        $set    = ['cantidad_pedida' => $pedida, 'comprado' => $estado];
        if ($estado === 1) {
            $cantidad = round($cantidad, 2);
            if ($cantidad <= 0) throw new \RuntimeException('Escribe cuánto compraste.');
            if ($costo < 0) throw new \RuntimeException('El costo no puede ser negativo.');
            $set['cantidad']    = round($cantidad * $factor, 2);
            $set['costo']       = $costo / $factor;
            $set['total_linea'] = round($cantidad * $costo, 2);
        } elseif ($estado === 2) {
            $set['cantidad']    = 0;
            $set['total_linea'] = 0;
        } else {
            $set['cantidad']    = $pedida;
            $set['total_linea'] = round($pedida * (float) $d['costo'], 2);
        }
        Db::update('compras_detalle', $set, ['detalle_id' => $detalleId]);
        Db::update('compras', ['pedido_estado' => 'en_compra', 'comprador_id' => $usuarioId], ['compra_id' => $compraId]);
        return self::avance($compraId);
    }

    /**
     * Termina la compra: quita lo que no se compró (opcionalmente lo pasa a un pedido nuevo), deja
     * los costos reales y el pedido queda "comprado", pendiente de recibir en la tienda.
     *
     * @param string $faltantes 'pasar' = lo que faltó pasa a un pedido nuevo; 'descartar' = se quita
     * @return array{numero:string, comprados:int, faltaron:int, nuevo:?string}
     */
    public static function terminar(int $compraId, int $usuarioId, int $empresaId, ?int $proveedorId, string $facturaProveedor, string $faltantes): array
    {
        $c = Db::row(
            "SELECT * FROM compras WHERE compra_id = ? AND empresa_id = ? AND origen = 'pedido' AND estado = 'pendiente'
               AND pedido_estado IN ('enviado', 'en_compra')", [$compraId, $empresaId]);
        if (!$c) throw new \RuntimeException('Este pedido ya no está en compra.');
        if ($proveedorId && !Db::value("SELECT COUNT(*) FROM proveedores WHERE proveedor_id = ? AND empresa_id = ?", [$proveedorId, $empresaId])) {
            throw new \RuntimeException('El proveedor elegido no existe.');
        }

        $lineas   = Db::all("SELECT d.*, p.nombre FROM compras_detalle d JOIN productos p ON p.producto_id = d.producto_id WHERE d.compra_id = ?", [$compraId]);
        $compradas = array_filter($lineas, fn ($l) => (int) $l['comprado'] === 1);
        $faltan    = array_filter($lineas, fn ($l) => (int) $l['comprado'] !== 1);
        if (!$compradas) throw new \RuntimeException('Marca al menos un producto como comprado.');

        $nuevo = null;
        if ($faltan && $faltantes === 'pasar') {
            $items = [];
            foreach ($faltan as $l) {
                $factor   = max(1.0, (float) $l['factor_presentacion']);
                $pedida   = (float) ($l['cantidad_pedida'] ?? $l['cantidad']);
                $unidadId = null;
                if ($factor > 1 && $l['presentacion'] !== null) {
                    $unidadId = Db::value("SELECT unidad_id FROM productos_unidades WHERE producto_id = ? AND LOWER(nombre) = LOWER(?) LIMIT 1", [(int) $l['producto_id'], $l['presentacion']]);
                }
                $items[] = [
                    'producto_id' => (int) $l['producto_id'],
                    'cantidad'    => round($pedida / $factor, 2),
                    'costo'       => (float) $l['costo'] * $factor,
                    'unidad_id'   => $unidadId ? (int) $unidadId : null,
                    'pres_nombre' => $unidadId ? (string) $l['presentacion'] : '',
                    'pres_factor' => $factor,
                    'deposito_id' => (int) $c['deposito_id'],
                ];
            }
            $nuevoId = CompraService::registrar([
                'guardar_como_pendiente' => true,
                'notas'                  => 'Lo que faltó del pedido ' . $c['numero_factura'] . ' (' . date('d/m/Y') . ')',
                'items'                  => $items,
            ], ['empresa_id' => (int) $c['empresa_id'], 'sucursal_id' => (int) $c['sucursal_id'], 'deposito_id' => (int) $c['deposito_id']]);
            Db::update('compras', ['origen' => 'pedido', 'pedido_estado' => 'enviado'], ['compra_id' => $nuevoId]);
            $nuevo = (string) Db::value("SELECT numero_factura FROM compras WHERE compra_id = ?", [$nuevoId]);
        }

        // Fuera lo que no se compró
        if ($faltan) {
            Db::query("DELETE FROM compras_detalle WHERE compra_id = ? AND comprado <> 1", [$compraId]);
        }
        $subtotal = (float) Db::value("SELECT COALESCE(SUM(total_linea), 0) FROM compras_detalle WHERE compra_id = ?", [$compraId]);

        $nota = trim((string) $c['notas']);
        if ($faltan) {
            $nota .= "\nFaltó (" . date('d/m/Y') . '): ' . implode(', ', array_map(fn ($l) => $l['nombre'], $faltan))
                   . ($nuevo ? " → pasó al pedido {$nuevo}." : ' → se descartó.');
        }
        Db::update('compras', [
            'proveedor_id'             => $proveedorId ?: $c['proveedor_id'],
            'numero_factura_proveedor' => $facturaProveedor !== '' ? mb_substr($facturaProveedor, 0, 100) : $c['numero_factura_proveedor'],
            'monto_subtotal'           => round($subtotal, 2),
            'monto_itbms'              => 0,
            'monto_total'              => round($subtotal, 2),
            'pedido_estado'            => 'comprado',
            'comprador_id'             => $usuarioId,
            'fecha_comprado'           => date('Y-m-d H:i:s'),
            'fecha_compra'             => date('Y-m-d'),
            'notas'                    => $nota,
        ], ['compra_id' => $compraId]);

        return ['numero' => (string) $c['numero_factura'], 'comprados' => count($compradas), 'faltaron' => count($faltan), 'nuevo' => $nuevo];
    }
}
