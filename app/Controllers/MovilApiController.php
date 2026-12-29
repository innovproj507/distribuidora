<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AuditService;
use App\Libraries\Auth;
use App\Libraries\Db;
use App\Libraries\InventarioService;
use App\Libraries\PrecioTienda;
use App\Libraries\TrasladoService;

/**
 * JSON propio de la PWA (/m/api/*): lista paginada de productos con el stock del depósito
 * activo y registro de entradas/salidas. El CSRF lo valida el filtro global (X-CSRF-TOKEN).
 */
class MovilApiController extends BaseController
{
    private const POR_PAGINA = 40;

    /** GET /m/api/productos?q=&categoria=&stock_bajo=1&offset= */
    public function productos()
    {
        if (!Auth::can('pos.usar') && !Auth::can('productos.ver') && !Auth::can('inventario.ver') && !Auth::can('compras.crear') && !Auth::can('traslados.crear')) {
            return $this->json(['error' => 'No tienes permiso para ver productos.'], 403);
        }

        $q           = trim((string) ($this->request->getGet('q') ?? ''));
        // Lector con teclado de EE. UU. en teclado latinoamericano: "PROD'00054" → "PROD-00054"
        if (str_contains($q, "'") && !preg_match('/\s/', $q)) $q = str_replace("'", '-', $q);
        $categoriaId = (int) ($this->request->getGet('categoria') ?? 0);
        $soloBajo    = $this->request->getGet('stock_bajo') === '1';
        $porVencer   = $this->request->getGet('por_vencer') === '1';
        $offset      = max(0, (int) ($this->request->getGet('offset') ?? 0));
        $vendidos    = $this->request->getGet('orden') === 'vendidos';
        // ids=1,2,3: productos puntuales (refrescar un carrito guardado o en espera)
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', (string) ($this->request->getGet('ids') ?? '')))))), 0, 200);

        $where  = ["p.estado = 'activo'", 'p.empresa_id = ?'];
        $params = [$this->depositoId()];
        // Más vendidos de la tienda en 30 días primero (POS)
        $joinVendidos = '';
        if ($vendidos) {
            $joinVendidos = "LEFT JOIN (SELECT d.producto_id, SUM(d.cantidad * COALESCE(NULLIF(d.factor, 0), 1)) AS vendidos
                                        FROM ventas_detalle d JOIN ventas v ON v.venta_id = d.venta_id
                                        WHERE v.sucursal_id = ? AND v.estado <> 'anulada' AND v.fecha >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
                                        GROUP BY d.producto_id) vv ON vv.producto_id = p.producto_id";
            $params[] = $this->sucursalId();
        }
        $params[] = $this->empresaId();
        if ($ids) {
            $where[] = 'p.producto_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')';
            array_push($params, ...$ids);
        }

        if ($q !== '') {
            // Código / código de barras con la frase completa, o nombre con todas las palabras
            $terminos   = preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [$q];
            $condNombre = implode(' AND ', array_fill(0, count($terminos), 'p.nombre LIKE ?'));
            // …o el código de barras exacto de una presentación (la caja tiene su propio código)
            $where[]    = "(p.codigo LIKE ? OR p.codigo_barras LIKE ? OR p.supplier_part_no LIKE ? OR ({$condNombre})
                            OR EXISTS (SELECT 1 FROM productos_unidades pu WHERE pu.producto_id = p.producto_id AND pu.codigo_barras = ? AND pu.codigo_barras <> ''))";
            $params[]   = "%{$q}%";
            $params[]   = "%{$q}%";
            $params[]   = "%{$q}%";
            foreach ($terminos as $t) {
                $params[] = "%{$t}%";
            }
            $params[] = $q;
        }
        if ($categoriaId > 0) {
            $where[]  = 'p.categoria_id = ?';
            $params[] = $categoriaId;
        }
        if ($soloBajo) {
            $where[] = 'COALESCE(i.existencia, 0) <= COALESCE(i.minimo, 0)';
        }
        if ($porVencer) {
            // Vencidos o que vencen en los próximos días (con stock)
            $where[]  = 'i.fecha_vencimiento IS NOT NULL AND i.existencia > 0 AND DATEDIFF(i.fecha_vencimiento, CURDATE()) <= ?';
            $params[] = InventarioService::DIAS_AVISO_VENCIMIENTO;
        }

        $porPagina = $ids ? count($ids) : self::POR_PAGINA;
        $limite    = $porPagina + 1; // uno extra para saber si hay más
        $orden     = $porVencer ? 'i.fecha_vencimiento, p.nombre' : ($vendidos ? 'COALESCE(vv.vendidos, 0) DESC, p.nombre' : 'p.nombre');
        $s      = (int) $this->sucursalId(); // precios y costo de esta tienda
        $filas  = Db::all(
            "SELECT p.producto_id, p.codigo, p.codigo_barras, p.nombre, COALESCE(NULLIF(i.costo_promedio, 0), p.costo, 0) AS costo, p.maneja_lotes, p.unidad_medida,
                    p.imagen_principal, c.nombre AS categoria_nombre,
                    COALESCE(i.existencia, 0) AS existencia, COALESCE(i.minimo, 0) AS minimo, COALESCE(i.ubicacion, '') AS ubicacion, i.fecha_vencimiento,
                    COALESCE(pa.precio, 0) AS precio_a,
                    COALESCE(pb.precio, 0) AS precio_b,
                    COALESCE(pc.precio, 0) AS precio_c
             FROM productos p
             LEFT JOIN inventario i ON i.producto_id = p.producto_id AND i.deposito_id = ?
             LEFT JOIN categorias_productos c ON c.categoria_id = p.categoria_id
             LEFT JOIN precios_productos pa ON pa.producto_id = p.producto_id AND pa.tipo_precio = 'a' AND pa.sucursal_id = {$s}
             LEFT JOIN precios_productos pb ON pb.producto_id = p.producto_id AND pb.tipo_precio = 'b' AND pb.sucursal_id = {$s}
             LEFT JOIN precios_productos pc ON pc.producto_id = p.producto_id AND pc.tipo_precio = 'c' AND pc.sucursal_id = {$s}
             {$joinVendidos}
             WHERE " . implode(' AND ', $where) . "
             ORDER BY {$orden}
             LIMIT {$limite} OFFSET {$offset}",
            $params
        );

        $hayMas = count($filas) > $porPagina;
        $filas  = array_slice($filas, 0, $porPagina);

        // Presentaciones (docena, caja…) de los productos de la página; precio de la presentación
        // = el propio de la presentación, o precio unitario × factor si no tiene.
        $presentaciones = [];
        if ($filas) {
            $idsPagina = array_map(fn ($f) => (int) $f['producto_id'], $filas);
            $mapaPrecio = array_column($filas, 'precio_a', 'producto_id');
            foreach (Db::all(
                "SELECT u.unidad_id, u.producto_id, u.nombre, u.factor_conversion, COALESCE(x.precio_a, 0) AS precio_a, u.codigo_barras
                 FROM productos_unidades u LEFT JOIN productos_unidades_precios x ON x.unidad_id = u.unidad_id AND x.sucursal_id = {$s}
                 WHERE u.producto_id IN (" . implode(',', array_fill(0, count($idsPagina), '?')) . ") ORDER BY u.factor_conversion",
                $idsPagina
            ) as $u) {
                $factor = (float) $u['factor_conversion'];
                $propio = (float) $u['precio_a'];
                $presentaciones[(int) $u['producto_id']][] = [
                    'unidad_id' => (int) $u['unidad_id'],
                    'nombre'    => $u['nombre'],
                    'factor'    => $factor,
                    'precio'    => $propio > 0 ? $propio : round((float) ($mapaPrecio[$u['producto_id']] ?? 0) * $factor, 2),
                    'codigo_barras' => (string) ($u['codigo_barras'] ?? ''),
                ];
            }
        }

        $verCosto  = ver_costos();
        $productos = array_map(function (array $p) use ($verCosto, $presentaciones): array {
            $item = [
                'producto_id'      => (int) $p['producto_id'],
                'codigo'           => $p['codigo'],
                'codigo_barras'    => $p['codigo_barras'],
                'nombre'           => $p['nombre'],
                // Unidad de venta: 'und' o lb, kg… (um = abreviatura para mostrar; fraccion = se vende con decimales)
                'unidad_medida'    => \App\Libraries\ProductoService::unidadMedida($p['unidad_medida']),
                'um'               => \App\Libraries\ProductoService::abreviatura($p['unidad_medida']),
                'fraccion'         => \App\Libraries\ProductoService::UNIDADES_MEDIDA[\App\Libraries\ProductoService::unidadMedida($p['unidad_medida'])][2],
                'categoria_nombre' => $p['categoria_nombre'],
                'imagen'           => $p['imagen_principal'] ? '/assets/uploads/' . $p['imagen_principal'] : null,
                'maneja_lotes'     => (bool) $p['maneja_lotes'],
                'existencia'       => (float) $p['existencia'],
                'minimo'           => (float) $p['minimo'],
                'ubicacion'        => (string) $p['ubicacion'],
                'vence'            => InventarioService::estadoVencimiento($p['fecha_vencimiento']),
                'precio_a'         => (float) $p['precio_a'],
                'precio_b'         => (float) $p['precio_b'],
                'precio_c'         => (float) $p['precio_c'],
                'unidades'         => $presentaciones[(int) $p['producto_id']] ?? [],
            ];
            if ($verCosto) {
                $item['costo'] = (float) $p['costo'];
            }
            return $item;
        }, $filas);

        return $this->json([
            'productos'   => $productos,
            'hay_mas'     => $hayMas,
            'offset'      => $offset + count($productos),
            'deposito_id' => $this->depositoId(),
        ]);
    }

    /**
     * POST /m/api/movimiento {producto_id, tipo: entrada|salida|hay, cantidad, motivo, esperado?, deposito_id?}
     * 'hay' = "Hay ahora": cantidad es lo contado y esperado la existencia que mostraba la pantalla.
     */
    public function movimiento()
    {
        if (!Auth::can('inventario.ajustar')) {
            return $this->json(['error' => 'No tienes permiso para ajustar inventario.'], 403);
        }

        $data       = $this->jsonInput();
        $productoId = (int) ($data['producto_id'] ?? 0);
        $tipo       = (string) ($data['tipo'] ?? '');
        $cantidad   = (float) ($data['cantidad'] ?? 0);
        $motivo     = trim((string) ($data['motivo'] ?? ''));
        $depositoId = $this->depositoId();

        // Antes cualquier cosa que no fuera 'salida' se guardaba como entrada
        if (!in_array($tipo, ['entrada', 'salida', 'hay'], true)) {
            return $this->json(['error' => 'Elige Hay ahora, Entró o Salió.'], 422);
        }

        if ($tipo === 'hay') {
            // Se mira el valor crudo: (float) '' daría 0 y pasaría como "contado 0"
            if (!is_numeric($data['cantidad'] ?? null) || $cantidad < 0 || !is_numeric($data['esperado'] ?? null)) {
                return $this->json(['error' => 'Escribe cuántos hay (puede ser 0).'], 422);
            }
            // La pantalla web dice el depósito que muestra; si la sesión cambió de tienda, no se guarda
            if (!empty($data['deposito_id']) && (int) $data['deposito_id'] !== (int) $depositoId) {
                return $this->json(['error' => 'Cambiaste de tienda o depósito. Recarga la página.'], 422);
            }
        } elseif ($cantidad <= 0) {
            return $this->json(['error' => 'La cantidad debe ser mayor que cero.'], 422);
        }

        $producto = Db::row("SELECT producto_id, nombre, maneja_lotes FROM productos WHERE producto_id = ? AND empresa_id = ?", [$productoId, $this->empresaId()]);
        if (!$producto || !$depositoId) {
            return $this->json(['error' => 'Producto o depósito no encontrado.'], 404);
        }
        if ($producto['maneja_lotes']) {
            // El stock de productos con lotes se mueve solo desde la gestión de lotes
            return $this->json(['error' => 'Este producto maneja lotes; registra el movimiento desde la versión web.'], 422);
        }

        try {
            Db::begin();

            $inv = Db::row("SELECT inventario_id, existencia FROM inventario WHERE producto_id = ? AND deposito_id = ? FOR UPDATE", [$productoId, $depositoId]);
            if (!$inv) {
                $inv = ['inventario_id' => Db::insert('inventario', ['producto_id' => $productoId, 'deposito_id' => $depositoId, 'existencia' => 0]), 'existencia' => 0];
            }

            if ($tipo === 'hay') {
                $actual = (float) $inv['existencia'];
                if (abs($actual - (float) $data['esperado']) > 0.005) {
                    Db::rollback();
                    return $this->json([
                        'error'      => 'La existencia cambió mientras contabas (ahora hay ' . rtrim(rtrim(number_format($actual, 2, '.', ','), '0'), '.') . '). Revisa y vuelve a guardar.',
                        'existencia' => $actual,
                    ], 409);
                }
                $contado = round($cantidad, 2);
                $hay = InventarioService::fijarExistencia((int) $inv['inventario_id'], $contado, 'Hay ahora: contado ' . $contado . ($motivo !== '' ? ' — ' . $motivo : ''));
                Db::commit();
                if ($hay['diferencia'] != 0.0) {
                    AuditService::log(
                        'inventario.ajustar',
                        "Hay ahora de {$producto['nombre']}: {$hay['anterior']} → {$hay['nuevo']} (móvil/web)",
                        $productoId, 'producto',
                        ['tipo' => 'hay_ahora', 'deposito_id' => $depositoId] + $hay,
                        $this->empresaId()
                    );
                }
                return $this->json(['success' => true, 'existencia' => $hay['nuevo'], 'diferencia' => $hay['diferencia']]);
            }

            if ($tipo === 'salida' && $cantidad > (float) $inv['existencia']) {
                Db::rollback();
                return $this->json(['error' => 'No hay stock suficiente. Existencia actual: ' . (float) $inv['existencia']], 422);
            }

            $existencia = InventarioService::registrar(
                (int) $inv['inventario_id'], $tipo, $cantidad, null, 'movil',
                $motivo !== '' ? $motivo : ($tipo === 'entrada' ? 'Entrada desde móvil' : 'Salida desde móvil')
            );

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            log_message('error', 'Movimiento móvil: ' . $e->getMessage());
            return $this->json(['error' => 'No se pudo registrar el movimiento.'], 500);
        }

        AuditService::log(
            'inventario.ajustar',
            ucfirst($tipo) . " de {$cantidad} uds de {$producto['nombre']} (móvil)",
            $productoId, 'producto',
            ['tipo' => $tipo, 'cantidad' => $cantidad, 'deposito_id' => $depositoId, 'existencia' => $existencia],
            $this->empresaId()
        );

        return $this->json(['success' => true, 'existencia' => $existencia]);
    }

    /**
     * POST /m/api/venta/{id}/comprobante (multipart "foto") — foto del comprobante de Yappy/transferencia.
     * Solo quien hizo la venta (o quien puede anular ventas), en la sucursal activa. Se guarda fuera de public/.
     */
    public function subirComprobante(int $id)
    {
        $v = Db::row("SELECT venta_id, vendedor_id, comprobante FROM ventas WHERE venta_id = ? AND sucursal_id = ?", [$id, $this->sucursalId()]);
        if (!$v) return $this->json(['error' => 'Venta no encontrada.'], 404);
        if ((int) $v['vendedor_id'] !== (int) Auth::id() && !Auth::can('ventas.anular')) {
            return $this->json(['error' => 'Sin permiso para esta venta.'], 403);
        }

        $file = $this->request->getFile('foto');
        if ($file === null || !$file->isValid() || $file->hasMoved()) {
            return $this->json(['error' => 'No llegó la foto.'], 422);
        }
        $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime  = $file->getMimeType();
        if (!isset($tipos[$mime]) || $file->getSize() > 8 * 1024 * 1024) {
            return $this->json(['error' => 'La foto debe ser JPG, PNG o WEBP de menos de 8 MB.'], 422);
        }

        $sub    = date('Y/m');
        $nombre = 'v' . $id . '_' . bin2hex(random_bytes(8)) . '.' . $tipos[$mime];
        $file->move(WRITEPATH . 'uploads/comprobantes/' . $sub, $nombre);
        if ($v['comprobante']) {
            @unlink(WRITEPATH . 'uploads/comprobantes/' . $v['comprobante']); // se reemplaza la anterior
        }
        Db::update('ventas', ['comprobante' => $sub . '/' . $nombre], ['venta_id' => $id]);
        AuditService::log('ventas.comprobante', "Comprobante de pago adjuntado a la venta #{$id}", $id, 'venta', [], $this->empresaId());
        return $this->json(['success' => true, 'v' => md5($sub . '/' . $nombre)]);
    }

    /**
     * POST /m/api/cobro/{id}/comprobante (multipart "foto") — foto del comprobante de un abono
     * (Yappy / transferencia / cheque; voucher de tarjeta). Quien registró el cobro o quien puede
     * anular ventas, en la sucursal activa. Se guarda fuera de public/, como las ventas.
     */
    public function subirComprobanteCobro(int $id)
    {
        $c = Db::row("SELECT cobro_id, numero, usuario_id, comprobante FROM cobros WHERE cobro_id = ? AND sucursal_id = ?", [$id, $this->sucursalId()]);
        if (!$c) return $this->json(['error' => 'Cobro no encontrado en esta tienda.'], 404);
        if ((int) $c['usuario_id'] !== (int) Auth::id() && !Auth::can('ventas.anular')) {
            return $this->json(['error' => 'Sin permiso para este cobro.'], 403);
        }
        $file = $this->request->getFile('foto');
        if ($file === null || !$file->isValid() || $file->hasMoved()) {
            return $this->json(['error' => 'No llegó la foto.'], 422);
        }
        $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $mime  = $file->getMimeType();
        if (!isset($tipos[$mime]) || $file->getSize() > 8 * 1024 * 1024) {
            return $this->json(['error' => 'La foto debe ser JPG, PNG o WEBP de menos de 8 MB.'], 422);
        }
        $sub    = date('Y/m');
        $nombre = 'c' . $id . '_' . bin2hex(random_bytes(8)) . '.' . $tipos[$mime];
        $file->move(WRITEPATH . 'uploads/comprobantes/' . $sub, $nombre);
        if ($c['comprobante']) {
            @unlink(WRITEPATH . 'uploads/comprobantes/' . $c['comprobante']);
        }
        Db::update('cobros', ['comprobante' => $sub . '/' . $nombre], ['cobro_id' => $id]);
        AuditService::log('cobros.comprobante', "Comprobante adjuntado al cobro {$c['numero']}", $id, 'cobro', [], $this->empresaId());
        return $this->json(['success' => true, 'v' => md5($sub . '/' . $nombre)]);
    }

    /** GET /m/api/cobro/{id}/comprobante — foto del comprobante de un abono (cobros de las sucursales del usuario). */
    public function verComprobanteCobro(int $id)
    {
        if (!Auth::can('clientes.ver') && !Auth::can('ventas.ver')) return $this->json(['error' => 'Sin permiso.'], 403);
        $sucursales = array_map('intval', array_column(\App\Libraries\SucursalService::disponibles((int) $this->empresaId()), 'sucursal_id')) ?: [0];
        $ruta = Db::value(
            "SELECT comprobante FROM cobros WHERE cobro_id = ? AND sucursal_id IN (" . implode(',', array_fill(0, count($sucursales), '?')) . ")",
            array_merge([$id], $sucursales)
        );
        $archivo = $ruta ? realpath(WRITEPATH . 'uploads/comprobantes/' . $ruta) : false;
        $base    = realpath(WRITEPATH . 'uploads/comprobantes');
        if (!$archivo || !$base || !str_starts_with($archivo, $base) || !is_file($archivo)) {
            return $this->response->setStatusCode(404)->setBody('Sin comprobante.');
        }
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($archivo, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
        return $this->response->setHeader('Content-Type', $mime)->setHeader('Cache-Control', 'private, max-age=86400')->setBody((string) file_get_contents($archivo));
    }

    /** GET /m/api/venta/{id}/comprobante — muestra la foto (ventas de las sucursales del usuario). */
    public function verComprobante(int $id)
    {
        if (!Auth::can('ventas.ver') && !Auth::can('pos.usar')) return $this->json(['error' => 'Sin permiso.'], 403);
        $sucursales = array_map('intval', array_column(\App\Libraries\SucursalService::disponibles((int) $this->empresaId()), 'sucursal_id')) ?: [0];
        $ruta = Db::value(
            "SELECT comprobante FROM ventas WHERE venta_id = ? AND sucursal_id IN (" . implode(',', array_fill(0, count($sucursales), '?')) . ")",
            array_merge([$id], $sucursales)
        );
        $archivo = $ruta ? realpath(WRITEPATH . 'uploads/comprobantes/' . $ruta) : false;
        $base    = realpath(WRITEPATH . 'uploads/comprobantes');
        if (!$archivo || !$base || !str_starts_with($archivo, $base) || !is_file($archivo)) {
            return $this->response->setStatusCode(404)->setBody('Sin comprobante.');
        }
        $mime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($archivo, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
        return $this->response->setHeader('Content-Type', $mime)->setHeader('Cache-Control', 'private, max-age=86400')->setBody((string) file_get_contents($archivo));
    }

    /** GET /m/api/venta/{id} — cabecera, ítems y pagos de una venta de la sucursal. */
    public function venta(int $id)
    {
        if (!Auth::can('ventas.ver') && !Auth::can('pos.usar')) return $this->json(['error' => 'Sin permiso.'], 403);
        $v = $this->datosVenta($id);
        if (!$v) return $this->json(['error' => 'Venta no encontrada.'], 404);
        return $this->json($v);
    }

    /**
     * GET /m/venta/{id}/ticket — ticket de 58 mm para imprimir desde el navegador (laptop con la
     * impresora por USB, o el servicio de impresión del celular). El texto lo arma ticket.js,
     * igual que el que se manda por Bluetooth.
     */
    public function ticket(int $id)
    {
        if (!Auth::can('ventas.ver') && !Auth::can('pos.usar')) return redirect()->to('/m');
        $v = $this->datosVenta($id);
        if (!$v) return $this->response->setStatusCode(404)->setBody('Venta no encontrada.');
        return view('movil/ticket', ['venta' => $v]);
    }

    /** Venta de la sucursal activa con ítems, pagos y la cabecera del ticket (empresa y tienda). */
    private function datosVenta(int $id): ?array
    {
        $v = Db::row(
            "SELECT v.venta_id, v.numero_factura, v.subtotal, v.itbms, v.descuento, v.total, v.estado, v.forma_pago, v.fecha, v.notas, v.vendedor_id, v.caja_id, v.cliente_id, v.empresa_id,
                    (v.comprobante IS NOT NULL) AS tiene_comprobante, MD5(COALESCE(v.comprobante, '')) AS comprobante_v,
                    c.nombre AS cliente_nombre, c.ruc AS cliente_ruc, u.username AS vendedor
             FROM ventas v LEFT JOIN clientes c ON v.cliente_id = c.cliente_id LEFT JOIN users u ON u.id = v.vendedor_id
             WHERE v.venta_id = ? AND v.sucursal_id = ?",
            [$id, $this->sucursalId()]
        );
        if (!$v) return null;
        $v['items'] = Db::all(
            "SELECT d.detalle_id, p.nombre, d.cantidad, d.cantidad_devuelta, d.unidad_nombre, d.factor, d.precio, d.total_linea FROM ventas_detalle d JOIN productos p ON p.producto_id = d.producto_id WHERE d.venta_id = ?",
            [$id]
        );

        // Devolver un producto / agregar uno que se quedó fuera (mismas reglas que el detalle web)
        $puedeAnular = $v['estado'] !== 'anulada' && Auth::can('ventas.anular');
        // Lo pagado con saldo a favor no cuenta como abono (no impide agregar productos)
        $abonos      = (int) Db::value("SELECT COUNT(*) FROM cobros_ventas WHERE venta_id = ? AND de_favor = 0", [$id]);
        $clienteId   = (int) (Db::value("SELECT cliente_id FROM ventas WHERE venta_id = ?", [$id]) ?? 0);
        $v['puede_devolver'] = $puedeAnular;
        // Cuánto de una devolución baja deuda y cuánto se le devuelve (ver VentaService::repartoDevolucion)
        $v['devolucion'] = $puedeAnular ? \App\Libraries\VentaService::datosDevolucion($v) : null;
        $v['favor_usado']    = \App\Libraries\CobroService::favorUsado($id);
        $v['favor_cliente']  = $clienteId > 0 ? \App\Libraries\CobroService::favor($clienteId, (int) $this->empresaId()) : 0.0;
        unset($v['cliente_id'], $v['empresa_id']);
        $v['puede_agregar']  = $puedeAnular && substr((string) $v['fecha'], 0, 10) === date('Y-m-d') && $abonos === 0;
        $v['tiene_cliente']  = $clienteId > 0;
        $v['falta_pagar']    = 0.0;
        if ($v['estado'] === 'pendiente' && $clienteId > 0) {
            foreach (\App\Libraries\CobroService::pendientes($clienteId, (int) $this->empresaId()) as $p) {
                if ($p['venta_id'] !== null && (int) $p['venta_id'] === $id) {
                    $v['falta_pagar'] = round((float) $p['pendiente'], 2);
                }
            }
        }
        // Lo pagado con saldo a favor sale como SALDO_FAVOR; CREDITO queda con lo fiado de verdad (firma del ticket)
        $v['pagos'] = \App\Libraries\CobroService::pagosConFavor(
            Db::all("SELECT forma_pago, monto, referencia FROM ventas_pagos WHERE venta_id = ?", [$id]), $v['favor_usado']
        );
        $v['vuelto'] = \App\Libraries\VentaService::vueltoEfectivo((string) $v['numero_factura'], $v['caja_id'] ? (int) $v['caja_id'] : null);
        unset($v['caja_id']);
        // Adjuntar / cambiar el comprobante después de cobrar: quien hizo la venta o quien puede anular
        $v['puede_comprobante'] = $v['estado'] !== 'anulada'
            && ((int) $v['vendedor_id'] === (int) Auth::id() || Auth::can('ventas.anular'));
        unset($v['vendedor_id']);

        $empresa  = session('empresa_actual') ?? [];
        $sucursal = Db::row("SELECT nombre, direccion, telefono FROM branches WHERE sucursal_id = ?", [$this->sucursalId()]) ?? [];
        $ruc = trim((string) ($empresa['ruc'] ?? ''));
        if ($ruc !== '' && !empty($empresa['dv'])) $ruc .= ' DV ' . $empresa['dv'];
        $v['cabecera'] = [
            'empresa'   => (string) ($empresa['nombre_comercial'] ?? ($empresa['razon_social'] ?? 'Distribuidora')),
            'razon'     => (string) ($empresa['razon_social'] ?? ''),
            'ruc'       => $ruc,
            'sucursal'  => (string) ($sucursal['nombre'] ?? ''),
            'direccion' => (string) ($sucursal['direccion'] ?? ''),
            'telefono'  => (string) ($sucursal['telefono'] ?? ''),
        ];
        return $v;
    }

    /** POST /m/api/compra/{id}/recibir {recibidas: {detalle_id: cantidad}} — entra al depósito de la compra. */
    public function recibirCompra(int $id)
    {
        if (!Auth::can('compras.recibir')) return $this->json(['error' => 'Sin permiso.'], 403);
        $compra = Db::row("SELECT * FROM compras WHERE compra_id = ? AND sucursal_id = ?", [$id, $this->sucursalId()]);
        if (!$compra || in_array($compra['estado'], ['recibida', 'cancelada'], true)) {
            return $this->json(['error' => 'Esta compra no admite recepción.'], 422);
        }
        $entrada   = $this->jsonInput();
        $recibidas = [];
        foreach ((array) ($entrada['recibidas'] ?? []) as $detalleId => $cantidad) {
            $recibidas[(int) $detalleId] = (float) $cantidad;
        }
        // Cualquiera que recibe puede recibir menos (llegó la mitad); nunca más de lo pendiente
        // (CompraService::recibirPendientes lo limita).
        try {
            // Vencimiento opcional por línea {detalle_id: 'Y-m-d'}: se valida antes de tocar nada
            $vencimientos = [];
            foreach ((array) ($entrada['vencimientos'] ?? []) as $detalleId => $fecha) {
                if (($f = InventarioService::fechaVencimiento((string) $fecha)) && ($recibidas[(int) $detalleId] ?? 0) > 0) {
                    $vencimientos[(int) $detalleId] = $f;
                }
            }
            Db::begin();
            $estado = \App\Libraries\CompraService::recibirPendientes($id, $compra, $recibidas, (int) $compra['deposito_id']);
            foreach ($vencimientos as $detalleId => $f) {
                $productoId = Db::value(
                    "SELECT d.producto_id FROM compras_detalle d JOIN productos p ON p.producto_id = d.producto_id
                     WHERE d.detalle_id = ? AND d.compra_id = ? AND p.controla_vencimiento = 1",
                    [$detalleId, $id]
                );
                if ($productoId) {
                    InventarioService::fijarVencimiento((int) $productoId, (int) $compra['deposito_id'], $f);
                }
            }
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException || $e instanceof \DomainException ? $e->getMessage() : 'No se pudo registrar la recepción.'], 422);
        }
        AuditService::log('compras.recibir', "Recepción {$estado} — Compra #{$id} (móvil)", $id, 'compra', ['estado' => $estado], $this->empresaId());
        return $this->json(['success' => true, 'estado' => $estado]);
    }

    /** POST /m/api/compra/{id}/reparto {destino_id, cantidades: {producto_id: cantidad}} */
    public function repartoCompra(int $id)
    {
        if (!Auth::can('traslados.crear')) return $this->json(['error' => 'Sin permiso.'], 403);
        if (!Db::value("SELECT 1 FROM compras WHERE compra_id = ? AND sucursal_id = ?", [$id, $this->sucursalId()])) {
            return $this->json(['error' => 'Compra no encontrada.'], 404);
        }
        $data      = $this->jsonInput();
        $cantidades = [];
        foreach ((array) ($data['cantidades'] ?? []) as $productoId => $cantidad) {
            $cantidades[(int) $productoId] = (float) $cantidad;
        }
        try {
            Db::begin();
            $trasladoId = \App\Libraries\PedidoCiudadService::enviarReparto($id, (int) ($data['destino_id'] ?? 0), $cantidades, ['empresa_id' => $this->empresaId()]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo crear el traslado.'], 422);
        }
        AuditService::log('inventario.traslado', "Traslado #{$trasladoId} enviado desde la compra #{$id} (móvil)", $trasladoId, 'traslado', [], $this->empresaId());
        return $this->json(['success' => true, 'traslado_id' => $trasladoId]);
    }

    /** Presentaciones de un producto con el mismo formato que /m/api/productos. */
    private function presentacionesDe(int $productoId): array
    {
        $s = (int) $this->sucursalId();
        $precioUnidad = PrecioTienda::precio($productoId, $s);
        return array_map(function (array $u) use ($precioUnidad): array {
            $factor = (float) $u['factor_conversion'];
            $propio = (float) $u['precio_a'];
            return [
                'unidad_id' => (int) $u['unidad_id'], 'nombre' => $u['nombre'], 'factor' => $factor,
                'precio'    => $propio > 0 ? $propio : round($precioUnidad * $factor, 2),
            ];
        }, PrecioTienda::unidades($productoId, $s));
    }

    /** POST /m/api/producto/{id}/presentacion {nombre, factor, precio?} */
    public function agregarPresentacion(int $id)
    {
        if (!Auth::can('productos.editar')) return $this->json(['error' => 'Sin permiso.'], 403);
        if (!Db::value("SELECT 1 FROM productos WHERE producto_id = ? AND empresa_id = ?", [$id, $this->empresaId()])) {
            return $this->json(['error' => 'Producto no encontrado.'], 404);
        }
        $d      = $this->jsonInput();
        $nombre = trim((string) ($d['nombre'] ?? ''));
        $factor = round((float) ($d['factor'] ?? 0), 2);
        if ($nombre === '' || mb_strlen($nombre) > 50 || $factor <= 0) {
            return $this->json(['error' => 'Indica el nombre y cuántas unidades trae (mayor que cero).'], 422);
        }
        if (Db::value("SELECT 1 FROM productos_unidades WHERE producto_id = ? AND LOWER(nombre) = LOWER(?)", [$id, $nombre])) {
            return $this->json(['error' => "Ya existe una presentación \"{$nombre}\" para este producto."], 422);
        }
        $unidadId = Db::insert('productos_unidades', [
            'producto_id' => $id, 'nombre' => $nombre, 'factor_conversion' => $factor,
            'precio_a' => 0, 'precio_b' => 0, 'precio_c' => 0, 'codigo_barras' => '',
        ]);
        // Presentación nueva: mismo precio en todas las tiendas; después cada una cambia el suyo
        PrecioTienda::fijarUnidad($unidadId, null, max(0, round((float) ($d['precio'] ?? 0), 10)));
        AuditService::log('productos.editar', "Presentación \"{$nombre}\" (×{$factor}) agregada (móvil)", $id, 'producto', [], $this->empresaId());
        return $this->json(['success' => true, 'unidades' => $this->presentacionesDe($id)]);
    }

    /** POST /m/api/presentacion/{id}/eliminar */
    public function quitarPresentacion(int $id)
    {
        if (!Auth::can('productos.editar')) return $this->json(['error' => 'Sin permiso.'], 403);
        $u = Db::row(
            "SELECT u.unidad_id, u.producto_id, u.nombre FROM productos_unidades u JOIN productos p ON p.producto_id = u.producto_id
             WHERE u.unidad_id = ? AND p.empresa_id = ?", [$id, $this->empresaId()]
        );
        if (!$u) return $this->json(['error' => 'Presentación no encontrada.'], 404);
        Db::query("DELETE FROM productos_unidades_precios WHERE unidad_id = ?", [$id]);
        Db::query("DELETE FROM productos_unidades WHERE unidad_id = ?", [$id]);
        AuditService::log('productos.editar', "Presentación \"{$u['nombre']}\" quitada (móvil)", (int) $u['producto_id'], 'producto', [], $this->empresaId());
        return $this->json(['success' => true, 'unidades' => $this->presentacionesDe((int) $u['producto_id'])]);
    }

    /** POST /m/api/conteo {alcance: todo|ubicacion|categoria, ubicacion?, categoria_id?, descripcion?} — sobre el depósito activo. */
    public function crearConteo()
    {
        if (!Auth::can('conteos.crear')) return $this->json(['error' => 'Sin permiso.'], 403);
        $d       = $this->jsonInput();
        $alcance = (string) ($d['alcance'] ?? 'todo');
        $filtro  = [];
        $texto   = 'Conteo completo';
        if ($alcance === 'ubicacion') {
            $filtro['ubicacion'] = (string) ($d['ubicacion'] ?? '');
            $texto = 'Conteo de ' . ($filtro['ubicacion'] !== '' ? $filtro['ubicacion'] : 'productos sin ubicación');
        } elseif ($alcance === 'categoria') {
            $cat = Db::row("SELECT categoria_id, nombre FROM categorias_productos WHERE categoria_id = ? AND empresa_id = ?", [(int) ($d['categoria_id'] ?? 0), $this->empresaId()]);
            if (!$cat) return $this->json(['error' => 'Categoría no encontrada.'], 422);
            $filtro['categoria_id'] = (int) $cat['categoria_id'];
            $texto = 'Conteo de ' . $cat['nombre'];
        }
        $descripcion = trim((string) ($d['descripcion'] ?? '')) ?: $texto . ' · ' . date('d/m/Y');

        try {
            Db::begin();
            $id = \App\Libraries\ConteoService::crear($this->empresaId(), $this->sucursalId(), $this->depositoId(), $alcance === 'todo' ? 'completo' : 'ciclico', $descripcion, $filtro);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo abrir el conteo.'], 422);
        }
        AuditService::log('inventario.conteo', "Conteo #{$id} abierto (móvil): {$descripcion}", $id, 'conteo', [], $this->empresaId());
        return $this->json(['success' => true, 'conteo_id' => $id]);
    }

    /**
     * POST /m/api/vencimiento {producto_id, fecha: 'Y-m-d'|''} — próximo vencimiento del producto en el
     * depósito activo (desde el conteo, la ficha o la recepción). '' lo quita.
     */
    public function vencimiento()
    {
        if (!Auth::can('conteos.crear') && !Auth::can('productos.editar') && !Auth::can('productos.editar_basico') && !Auth::can('compras.recibir')) {
            return $this->json(['error' => 'Sin permiso.'], 403);
        }
        $d          = $this->jsonInput();
        $productoId = (int) ($d['producto_id'] ?? 0);
        // Depósito: el indicado (p. ej. el del conteo) si es de la sucursal y el usuario lo puede usar; si no, el activo
        $depositoId = (int) ($d['deposito_id'] ?? 0);
        if (!$depositoId || !\App\Libraries\SucursalService::puedeUsarDeposito($depositoId, (int) $this->sucursalId())) {
            $depositoId = $this->depositoId();
        }
        if (!$depositoId || !Db::value("SELECT 1 FROM productos WHERE producto_id = ? AND empresa_id = ?", [$productoId, $this->empresaId()])) {
            return $this->json(['error' => 'Producto no encontrado.'], 404);
        }
        try {
            InventarioService::fijarVencimiento($productoId, $depositoId, isset($d['fecha']) ? (string) $d['fecha'] : null);
        } catch (\DomainException $e) {
            return $this->json(['error' => $e->getMessage()], 422);
        }
        $fecha = Db::value("SELECT fecha_vencimiento FROM inventario WHERE producto_id = ? AND deposito_id = ?", [$productoId, $depositoId]);
        return $this->json(['success' => true, 'fecha' => $fecha, 'estado' => InventarioService::estadoVencimiento($fecha)]);
    }

    /** POST /m/api/conteo/{id}/linea {producto_id, cantidad|null, ubicacion?} */
    public function anotarConteo(int $id)
    {
        if (!Auth::can('conteos.crear')) return $this->json(['error' => 'Sin permiso.'], 403);
        if (!\App\Libraries\ConteoService::buscar($id, $this->empresaId(), $this->sucursalId())) return $this->json(['error' => 'Conteo no encontrado.'], 404);
        $d        = $this->jsonInput();
        $cantidad = array_key_exists('cantidad', $d) && $d['cantidad'] !== null && $d['cantidad'] !== '' ? (float) $d['cantidad'] : null;
        try {
            Db::begin();
            $linea = \App\Libraries\ConteoService::anotar($id, (int) ($d['producto_id'] ?? 0), $cantidad, isset($d['ubicacion']) ? (string) $d['ubicacion'] : null);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo guardar.'], 422);
        }
        return $this->json(['success' => true, 'linea' => $linea, 'resumen' => \App\Libraries\ConteoService::resumen($id)]);
    }

    /** POST /m/api/conteo/{id}/aplicar — lleva el stock a lo contado y cierra. */
    public function aplicarConteo(int $id)
    {
        if (!Auth::can('conteos.reconciliar')) return $this->json(['error' => 'Sin permiso para aplicar ajustes.'], 403);
        try {
            Db::begin();
            $n = \App\Libraries\ConteoService::aplicarAjustes($id, $this->empresaId(), $this->sucursalId());
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudieron aplicar los ajustes.'], 422);
        }
        AuditService::log('inventario.ajustar', "Ajuste de inventario por conteo #{$id}: {$n} líneas ajustadas (móvil)", $id, 'conteo', ['diferencias' => $n], $this->empresaId());
        return $this->json(['success' => true, 'ajustadas' => $n]);
    }

    /** POST /m/api/conteo/{id}/cancelar */
    public function cancelarConteo(int $id)
    {
        if (!Auth::can('conteos.crear')) return $this->json(['error' => 'Sin permiso.'], 403);
        try {
            \App\Libraries\ConteoService::cancelar($id, $this->empresaId(), $this->sucursalId());
        } catch (\RuntimeException $e) {
            return $this->json(['error' => $e->getMessage()], 422);
        }
        return $this->json(['success' => true]);
    }

    /** GET /m/api/cliente/{id}/pendientes — facturas a crédito por cobrar y últimos recibos. */
    public function clientePendientes(int $id)
    {
        if (!Auth::can('clientes.ver')) return $this->json(['error' => 'Sin permiso.'], 403);
        $cliente = Db::row("SELECT cliente_id, nombre, telefono, saldo_pendiente FROM clientes WHERE cliente_id = ? AND empresa_id = ?", [$id, $this->empresaId()]);
        if (!$cliente) return $this->json(['error' => 'Cliente no encontrado.'], 404);
        return $this->json([
            'cliente'  => $cliente,
            'favor'    => \App\Libraries\CobroService::favor($id, $this->empresaId()),
            'facturas' => \App\Libraries\CobroService::pendientes($id, $this->empresaId()),
            'recibos'  => Db::all("SELECT numero, monto, forma_pago, fecha FROM cobros WHERE cliente_id = ? ORDER BY cobro_id DESC LIMIT 5", [$id]),
        ]);
    }

    /** GET /m/api/cliente/{id}/estado-cuenta — mensaje de WhatsApp con el estado de cuenta (texto + enlace wa.me). */
    public function estadoCuenta(int $id)
    {
        if (!Auth::can('clientes.ver')) return $this->json(['error' => 'Sin permiso.'], 403);
        try {
            $r = \App\Libraries\EstadoCuenta::whatsapp($id, (int) $this->empresaId(), (int) $this->sucursalId());
        } catch (\RuntimeException $e) {
            return $this->json(['error' => $e->getMessage()], 404);
        }
        AuditService::log('clientes.estado_cuenta', 'Estado de cuenta por WhatsApp (saldo $' . number_format($r['saldo'], 2) . ')', $id, 'cliente', [], $this->empresaId());
        return $this->json($r);
    }

    /**
     * GET /m/api/cliente/{id}/cuaderno — estado de cuenta tipo cuaderno (saldo corrido) y abonos del cliente,
     * consolidado entre tiendas. Sin costos. `ver` = la factura es de la tienda activa (abre /m/ventas?venta=).
     */
    public function clienteCuaderno(int $id)
    {
        if (!Auth::can('clientes.ver')) return $this->json(['error' => 'Sin permiso.'], 403);
        $empresa = (int) $this->empresaId();
        if (!Db::row("SELECT cliente_id FROM clientes WHERE cliente_id = ? AND empresa_id = ?", [$id, $empresa])) {
            return $this->json(['error' => 'Cliente no encontrado.'], 404);
        }
        $activa  = (int) $this->sucursalId();
        $cuaderno = \App\Libraries\EstadoCuenta::cuaderno($id, $empresa);
        foreach ($cuaderno['filas'] as &$f) {
            $f['ver'] = $f['venta_id'] !== null && (int) $f['sucursal_id'] === $activa;
        }
        unset($f);
        $abonos = \App\Libraries\EstadoCuenta::abonos($id, $empresa);
        foreach ($abonos as &$a) {
            $a['foto'] = $a['comprobante'] ? md5((string) $a['comprobante']) : null;
            unset($a['comprobante'], $a['notas']);
            foreach ($a['aplicado'] as &$x) {
                $x['ver'] = !empty($x['venta_id']) && (int) ($x['venta_sucursal'] ?? 0) === $activa;
            }
            unset($x);
        }
        unset($a);
        foreach ($abonos as &$a) {
            $a['anular'] = Auth::can('cobros.anular') ? \App\Libraries\EstadoCuenta::datosAnular($a) : null;
        }
        unset($a);
        return $this->json([
            'cuaderno' => $cuaderno,
            'abonos'   => $abonos,
            'anulados' => \App\Libraries\EstadoCuenta::abonosAnulados($id, $empresa),
        ]);
    }

    /** POST /m/api/cobro/{id}/anular {motivo, motivo_otro?} — ver CobroService::anular(). */
    public function anularCobro(int $id)
    {
        $d      = $this->jsonInput();
        $motivo = \App\Libraries\CobroService::motivoAnulacion($d['motivo'] ?? '', $d['motivo_otro'] ?? '');
        $ctx    = [
            'empresa_id' => (int) $this->empresaId(),
            'cliente_id' => \App\Libraries\CobroService::clienteDeCobro($id),
            'sucursales' => array_column(\App\Libraries\SucursalService::disponibles((int) $this->empresaId()), 'sucursal_id'),
        ];
        try {
            Db::begin();
            $r = \App\Libraries\CobroService::anular($id, $motivo, $ctx);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo anular el abono.'], 422);
        }
        return $this->json(['success' => true, 'mensaje' => "Abono {$r['numero']} anulado."] + $r);
    }

    /**
     * GET /m/api/cliente/{id}/historial — movimientos del cliente, el más reciente primero:
     * compras (ventas, de todas las tiendas), saldos anteriores y abonos.
     */
    public function clienteHistorial(int $id)
    {
        if (!Auth::can('clientes.ver')) return $this->json(['error' => 'Sin permiso.'], 403);
        $empresa = $this->empresaId();
        $cliente = Db::row("SELECT cliente_id, saldo_pendiente FROM clientes WHERE cliente_id = ? AND empresa_id = ?", [$id, $empresa]);
        if (!$cliente) return $this->json(['error' => 'Cliente no encontrado.'], 404);

        $mov = [];
        foreach (Db::all(
            "SELECT v.venta_id, v.numero_factura, v.fecha, v.total, v.estado, v.sucursal_id, b.nombre AS tienda,
                    COALESCE((SELECT SUM(monto) FROM ventas_pagos WHERE venta_id = v.venta_id AND forma_pago = 'CREDITO'), 0) AS credito,
                    COALESCE((SELECT SUM(monto) FROM cobros_ventas WHERE venta_id = v.venta_id), 0) AS abonado
             FROM ventas v LEFT JOIN branches b ON b.sucursal_id = v.sucursal_id
             WHERE v.cliente_id = ? AND v.empresa_id = ? ORDER BY v.fecha DESC LIMIT 60",
            [$id, $empresa]
        ) as $v) {
            $credito = (float) $v['credito'];
            $mov[] = [
                'tipo' => 'venta', 'id' => (int) $v['venta_id'], 'numero' => $v['numero_factura'], 'fecha' => $v['fecha'],
                'monto' => (float) $v['total'], 'estado' => $v['estado'], 'tienda' => $v['tienda'],
                'credito' => $credito, 'falta' => $v['estado'] === 'pendiente' ? max(0, round($credito - (float) $v['abonado'], 2)) : 0,
                'ver' => (int) $v['sucursal_id'] === (int) $this->sucursalId(),
            ];
        }
        foreach (\App\Libraries\SaldoAnteriorService::delCliente($id, $empresa) as $s) {
            $mov[] = [
                'tipo' => 'saldo', 'id' => (int) $s['saldo_id'], 'numero' => $s['numero'], 'fecha' => $s['fecha'] . ' 00:00:00',
                'monto' => (float) $s['monto'], 'estado' => $s['estado'], 'referencia' => $s['referencia'],
                'falta' => $s['estado'] === 'pendiente' ? max(0, round((float) $s['monto'] - (float) $s['abonado'], 2)) : 0,
            ];
        }
        foreach (Db::all(
            "SELECT c.cobro_id, c.numero, c.fecha, c.monto, c.a_favor, c.forma_pago, c.referencia, c.comprobante,
                    (SELECT GROUP_CONCAT(COALESCE(v.numero_factura, s.numero) SEPARATOR ', ')
                     FROM cobros_ventas cv LEFT JOIN ventas v ON v.venta_id = cv.venta_id LEFT JOIN saldos_anteriores s ON s.saldo_id = cv.saldo_id
                     WHERE cv.cobro_id = c.cobro_id) AS aplicado
             FROM cobros c WHERE c.cliente_id = ? AND c.empresa_id = ? ORDER BY c.fecha DESC LIMIT 60",
            [$id, $empresa]
        ) as $c) {
            $mov[] = [
                'tipo' => 'abono', 'id' => (int) $c['cobro_id'], 'numero' => $c['numero'], 'fecha' => $c['fecha'],
                'monto' => (float) $c['monto'], 'forma' => $c['forma_pago'], 'referencia' => $c['referencia'], 'aplicado' => $c['aplicado'],
                'a_favor' => (float) $c['a_favor'],
                'foto'  => $c['comprobante'] ? md5((string) $c['comprobante']) : null,
            ];
        }
        usort($mov, fn ($a, $b) => strcmp($b['fecha'], $a['fecha']));

        return $this->json([
            'saldo'       => (float) $cliente['saldo_pendiente'],
            'favor'       => \App\Libraries\CobroService::favor($id, $empresa),
            'movimientos' => $mov,
            'puedeCobrar' => Auth::can('ventas.crear') || Auth::can('pos.usar'),
        ]);
    }

    /** POST /m/api/cliente/{id}/devolver-favor {monto, forma_pago, motivo} — ver CobroService::devolverFavor(). */
    public function devolverFavor(int $id)
    {
        $d = $this->jsonInput();
        try {
            Db::begin();
            $r = \App\Libraries\CobroService::devolverFavor(
                $id, (float) ($d['monto'] ?? 0), (string) ($d['forma_pago'] ?? ''), (string) ($d['motivo'] ?? ''),
                ['empresa_id' => (int) $this->empresaId(), 'sucursal_id' => (int) $this->sucursalId()]
            );
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo devolver el saldo a favor.'], 422);
        }
        return $this->json(['success' => true, 'mensaje' => 'Se devolvieron $' . number_format($r['monto'], 2) . '. Queda a favor $' . number_format($r['favor'], 2) . '.'] + $r);
    }

    /**
     * POST /m/api/cobro {cliente_id, monto, forma_pago, referencia?, venta_id?, confirmar_repetido?, permitir_favor?}
     * 409 + repetido si es igual a uno reciente; 409 + a_favor si pasa de la deuda y falta permitir_favor.
     */
    public function crearCobro()
    {
        if (!Auth::can('ventas.crear') && !Auth::can('pos.usar')) return $this->json(['error' => 'Sin permiso para registrar cobros.'], 403);
        // JSON (sin foto) o multipart con "foto": Yappy / transferencia / cheque exigen la foto del comprobante
        $d    = str_contains((string) $this->request->getHeaderLine('Content-Type'), 'multipart/') ? (array) $this->request->getPost() : $this->jsonInput();
        $foto = $this->request->getFile('foto');
        $forma = strtoupper((string) ($d['forma_pago'] ?? 'EFECTIVO'));
        $tieneFoto = $foto !== null && $foto->isValid() && !$foto->hasMoved();
        $ruta = null;
        try {
            if (\App\Libraries\Comprobantes::exigeFoto($forma) || $tieneFoto) {
                \App\Libraries\Comprobantes::validar($foto);
            }
            Db::begin();
            $res = \App\Libraries\CobroService::registrar(
                (int) ($d['cliente_id'] ?? 0), (float) ($d['monto'] ?? 0), $forma,
                isset($d['referencia']) ? (string) $d['referencia'] : null, null,
                ['empresa_id' => $this->empresaId(), 'sucursal_id' => $this->sucursalId(), 'confirmar_repetido' => !empty($d['confirmar_repetido']),
                 'permitir_favor' => !empty($d['permitir_favor'])],
                !empty($d['venta_id']) ? (int) $d['venta_id'] : null
            );
            if ($tieneFoto) {
                $ruta = \App\Libraries\Comprobantes::guardar($foto, 'c' . $res['cobro_id']);
                Db::update('cobros', ['comprobante' => $ruta], ['cobro_id' => $res['cobro_id']]);
            }
            Db::commit();
        } catch (\App\Libraries\AbonoRepetido $e) {
            Db::rollback();
            \App\Libraries\Comprobantes::borrar($ruta);
            return $this->json(['error' => $e->getMessage(), 'repetido' => true], 409);
        } catch (\App\Libraries\SaldoAFavor $e) {
            Db::rollback();
            \App\Libraries\Comprobantes::borrar($ruta);
            return $this->json(['error' => $e->getMessage(), 'a_favor' => $e->aFavor], 409);
        } catch (\Throwable $e) {
            Db::rollback();
            \App\Libraries\Comprobantes::borrar($ruta);
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo registrar el cobro.'], 422);
        }
        $res['comprobante'] = $ruta !== null;
        AuditService::log('ventas.cobro', "Cobro {$res['numero']} de \${$res['monto']} (móvil)", $res['cobro_id'], 'cobro', ['cliente_id' => (int) ($d['cliente_id'] ?? 0)], $this->empresaId());
        return $this->json(['success' => true] + $res);
    }

    /** GET /m/api/traslado/{id} — líneas de un traslado de la sucursal (origen o destino). */
    public function traslado(int $id)
    {
        if (!Auth::can('traslados.ver')) return $this->json(['error' => 'Sin permiso.'], 403);
        $suc = $this->sucursalId();
        $t = Db::row(
            "SELECT t.traslado_id, t.numero, t.estado, t.notas, t.fecha_envio, t.fecha_recepcion, dd.sucursal_id AS destino_sucursal_id,
                    bo.nombre AS origen_sucursal, bd.nombre AS destino_sucursal
             FROM traslados t
             JOIN depositos do ON t.deposito_origen_id = do.deposito_id
             JOIN depositos dd ON t.deposito_destino_id = dd.deposito_id
             JOIN branches bo ON do.sucursal_id = bo.sucursal_id
             JOIN branches bd ON dd.sucursal_id = bd.sucursal_id
             WHERE t.traslado_id = ? AND (do.sucursal_id = ? OR dd.sucursal_id = ?)",
            [$id, $suc, $suc]
        );
        if (!$t) return $this->json(['error' => 'Traslado no encontrado.'], 404);
        $t['items'] = Db::all(
            "SELECT d.producto_id, p.nombre, p.codigo, p.unidad_medida, d.cantidad, d.cantidad_recibida, d.presentacion, d.factor_presentacion
             FROM traslados_detalle d JOIN productos p ON p.producto_id = d.producto_id WHERE d.traslado_id = ? ORDER BY p.nombre",
            [$id]
        );
        $unidades = [];
        if ($t['items']) {
            $ids = array_map(fn ($i) => (int) $i['producto_id'], $t['items']);
            foreach (Db::all(
                "SELECT producto_id, nombre, factor_conversion FROM productos_unidades
                 WHERE producto_id IN (" . implode(',', array_fill(0, count($ids), '?')) . ") ORDER BY factor_conversion",
                $ids
            ) as $u) {
                $unidades[(int) $u['producto_id']][] = ['nombre' => $u['nombre'], 'factor' => (float) $u['factor_conversion']];
            }
        }
        foreach ($t['items'] as &$item) {
            $item['factor_presentacion'] = (float) $item['factor_presentacion'];
            $item['um']                  = \App\Libraries\ProductoService::abreviatura($item['unidad_medida']);
            $item['unidades']            = $unidades[(int) $item['producto_id']] ?? [];
            unset($item['unidad_medida']);
        }
        unset($item);
        $t['puede_cancelar'] = $t['estado'] === 'en_transito' && (Auth::can('traslados.crear') || Auth::can('traslados.aprobar'));
        return $this->json($t);
    }

    /** POST /m/api/traslado/{id}/cancelar {motivo} — un traslado en tránsito vuelve al stock del origen. */
    public function cancelarTraslado(int $id)
    {
        if (!Auth::can('traslados.crear') && !Auth::can('traslados.aprobar')) return $this->json(['error' => 'Sin permiso.'], 403);
        $motivo = trim((string) ($this->jsonInput()['motivo'] ?? ''));
        try {
            Db::begin();
            TrasladoService::cancelar($id, ['empresa_id' => $this->empresaId(), 'sucursal_id' => $this->sucursalId()], $motivo);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo cancelar el traslado.'], 422);
        }
        AuditService::log('inventario.traslado', "Traslado #{$id} cancelado (móvil)" . ($motivo !== '' ? ": {$motivo}" : ''), $id, 'traslado', [], $this->empresaId());
        return $this->json(['success' => true]);
    }

    /** POST /m/api/traslado {destino_id, notas, items[{producto_id, cantidad, pres_nombre?, pres_factor?}], confirmar_avisos?} — sale del depósito activo. */
    public function enviarTraslado()
    {
        if (!Auth::can('traslados.crear')) return $this->json(['error' => 'Sin permiso.'], 403);
        $data = $this->jsonInput();
        if (empty($data['confirmar_avisos']) && is_array($data['items'] ?? null)) {
            $avisos = TrasladoService::revisarEnvio($data['items'], (int) $this->depositoId(), (int) ($data['destino_id'] ?? 0));
            if ($avisos) return $this->json(['error' => 'Revisa estas cantidades', 'avisos' => $avisos], 409);
        }
        try {
            Db::begin();
            $id = TrasladoService::enviar(
                $this->depositoId(), (int) ($data['destino_id'] ?? 0), $data['items'] ?? [],
                trim((string) ($data['notas'] ?? '')),
                ['empresa_id' => $this->empresaId(), 'sucursal_id' => $this->sucursalId()]
            );
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo registrar el traslado.'], 422);
        }
        AuditService::log('inventario.traslado', "Traslado #{$id} enviado (móvil)", $id, 'traslado', [], $this->empresaId());
        return $this->json(['success' => true, 'traslado_id' => $id]);
    }

    /** POST /m/api/traslado/{id}/recibir {recibidas: {producto_id: cantidad base}, confirmar_avisos?} — solo la sucursal destino. */
    public function recibirTraslado(int $id)
    {
        if (!Auth::can('traslados.crear') && !Auth::can('traslados.aprobar') && !Auth::can('traslados.recibir')) return $this->json(['error' => 'Sin permiso.'], 403);
        $esDestino = Db::value(
            "SELECT 1 FROM traslados t JOIN depositos dd ON t.deposito_destino_id = dd.deposito_id WHERE t.traslado_id = ? AND dd.sucursal_id = ?",
            [$id, $this->sucursalId()]
        );
        if (!$esDestino) return $this->json(['error' => 'Este traslado no va hacia tu tienda.'], 403);

        $data      = $this->jsonInput();
        $recibidas = [];
        foreach ((array) ($data['recibidas'] ?? []) as $productoId => $cantidad) {
            $recibidas[(int) $productoId] = (float) $cantidad;
        }
        if (empty($data['confirmar_avisos']) && TrasladoService::porRecibir($id, (int) $this->sucursalId())) {
            $avisos = TrasladoService::revisarRecepcion($id, $recibidas);
            if ($avisos) return $this->json(['error' => 'Revisa estas cantidades', 'avisos' => $avisos], 409);
        }
        try {
            Db::begin();
            TrasladoService::recibir($id, ['empresa_id' => $this->empresaId(), 'sucursal_id' => $this->sucursalId()], $recibidas);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo recibir el traslado.'], 422);
        }
        AuditService::log('inventario.traslado', "Traslado #{$id} recibido (móvil)", $id, 'traslado', ['recibidas' => $recibidas], $this->empresaId());
        return $this->json(['success' => true]);
    }

    /** POST /m/api/alerta/{id}/resolver */
    public function resolverAlerta(int $id)
    {
        if (!Auth::can('alertas.resolver')) return $this->json(['error' => 'Sin permiso.'], 403);
        Db::query("UPDATE alertas_inventario SET estado = 'resuelta', fecha_lectura = NOW() WHERE alerta_id = ? AND empresa_id = ?", [$id, $this->empresaId()]);
        return $this->json(['ok' => true]);
    }
}
