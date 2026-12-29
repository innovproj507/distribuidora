<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Traslados entre depósitos: enviar() saca del origen (traslado_salida) y deja el traslado
 * en tránsito; recibir() lo ingresa al destino (traslado_entrada). Lo usan la web y la API.
 * El llamador abre y cierra la transacción.
 */
final class TrasladoService
{
    /**
     * @param array $items [{producto_id, cantidad, pres_nombre?, pres_factor?}] cantidad en unidades base;
     *                     pres_* solo recuerda la presentación en que se escribió
     * @param array $ctx   empresa_id, sucursal_id (el origen debe ser de esta sucursal)
     */
    public static function enviar(int $origenId, int $destinoId, array $items, string $notas, array $ctx): int
    {
        if (!$origenId || !$destinoId || $origenId === $destinoId) {
            throw new \RuntimeException('Origen y destino deben ser depósitos distintos.');
        }
        if (empty($items)) {
            throw new \RuntimeException('Agregue al menos un producto.');
        }
        if (!Db::value("SELECT 1 FROM depositos WHERE deposito_id = ? AND sucursal_id = ? AND estado = 'activo'", [$origenId, $ctx['sucursal_id']])) {
            throw new \RuntimeException('El depósito de origen no pertenece a esta sucursal.');
        }
        if (!Db::value(
            "SELECT 1 FROM depositos d JOIN branches b ON d.sucursal_id = b.sucursal_id WHERE d.deposito_id = ? AND b.empresa_id = ? AND d.estado = 'activo'",
            [$destinoId, $ctx['empresa_id']]
        )) {
            throw new \RuntimeException('El depósito de destino no es válido.');
        }

        $trasladoId = Db::insert('traslados', [
            'empresa_id'          => $ctx['empresa_id'],
            'deposito_origen_id'  => $origenId,
            'deposito_destino_id' => $destinoId,
            'usuario_envia_id'    => Auth::id(),
            'estado'              => 'en_transito',
            'fecha_envio'         => date('Y-m-d H:i:s'),
            'notas'               => $notas,
        ]);
        Db::update('traslados', ['numero' => 'TR-' . str_pad((string) $trasladoId, 6, '0', STR_PAD_LEFT)], ['traslado_id' => $trasladoId]);

        foreach ($items as $item) {
            $productoId = (int) $item['producto_id'];
            $cantidad   = (float) $item['cantidad'];
            if ($cantidad <= 0) continue;

            $inv = Db::row(
                "SELECT i.inventario_id, i.existencia, p.nombre FROM inventario i JOIN productos p ON p.producto_id = i.producto_id
                 WHERE i.producto_id = ? AND i.deposito_id = ? FOR UPDATE",
                [$productoId, $origenId]
            );
            if (!$inv) {
                throw new \RuntimeException("El producto #{$productoId} no existe en el depósito de origen.");
            }
            if ($cantidad > (float) $inv['existencia']) {
                throw new \RuntimeException("Stock insuficiente de \"{$inv['nombre']}\" en origen (hay " . (float) $inv['existencia'] . ').');
            }

            $factor = round((float) ($item['pres_factor'] ?? 1), 2);
            $nombre = null;
            if ($factor > 1) {
                $nombre = mb_substr(trim((string) ($item['pres_nombre'] ?? '')), 0, 50) ?: 'Caja';
            } else {
                $factor = 1;
            }

            Db::insert('traslados_detalle', [
                'traslado_id' => $trasladoId, 'producto_id' => $productoId, 'cantidad' => $cantidad,
                'presentacion' => $nombre, 'factor_presentacion' => $factor,
            ]);
            InventarioService::registrar((int) $inv['inventario_id'], 'traslado_salida', $cantidad, $trasladoId, 'traslados', "Traslado #{$trasladoId} hacia destino");
        }

        return $trasladoId;
    }

    /**
     * Avisos antes de enviar: "1" suelto de un producto que viene en saco o caja suele ser 1 saco mal escrito.
     * No bloquea; el llamador pide confirmar. No compara con traslados anteriores (ese historial está contaminado).
     *
     * @return string[]
     */
    public static function revisarEnvio(array $items, int $origenId, int $destinoId): array
    {
        $totales = [];
        $enPresentacion = [];
        foreach ($items as $item) {
            $productoId = (int) ($item['producto_id'] ?? 0);
            $cantidad   = (float) ($item['cantidad'] ?? 0);
            if ($productoId <= 0 || $cantidad <= 0) continue;
            $totales[$productoId] = ($totales[$productoId] ?? 0) + $cantidad;
            if ((float) ($item['pres_factor'] ?? 1) > 1) $enPresentacion[$productoId] = true;
        }
        $totales = array_diff_key($totales, $enPresentacion);
        if (!$totales) return [];

        [$productos, $presentaciones] = self::datosAvisos(array_keys($totales));

        $avisos = [];
        foreach ($totales as $productoId => $cantidad) {
            if (!isset($productos[$productoId])) continue;
            $aviso = self::avisoSuelto($productos[$productoId], $presentaciones[$productoId] ?? [], round($cantidad, 2), 'enviar');
            if ($aviso !== null) $avisos[] = $aviso;
        }
        return $avisos;
    }

    /** El traslado está en tránsito y es de la sucursal (origen o destino). */
    public static function porRecibir(int $trasladoId, int $sucursalId): bool
    {
        return (bool) Db::value(
            "SELECT 1 FROM traslados t
             JOIN depositos do ON t.deposito_origen_id = do.deposito_id
             JOIN depositos dd ON t.deposito_destino_id = dd.deposito_id
             WHERE t.traslado_id = ? AND t.estado = 'en_transito' AND (do.sucursal_id = ? OR dd.sucursal_id = ?)",
            [$trasladoId, $sucursalId, $sucursalId]
        );
    }

    /**
     * Avisos antes de recibir. El llamador debe comprobar antes porRecibir().
     *
     * @param array<int,float>|null $recibidas producto_id → cantidad base; una línea ausente se toma completa
     * @return string[]
     */
    public static function revisarRecepcion(int $trasladoId, ?array $recibidas): array
    {
        $lineas = Db::all("SELECT producto_id, cantidad, factor_presentacion FROM traslados_detalle WHERE traslado_id = ?", [$trasladoId]);
        if (!$lineas) return [];

        [$productos, $presentaciones] = self::datosAvisos(array_values(array_unique(array_map(fn ($l) => (int) $l['producto_id'], $lineas))));

        $avisos = [];
        foreach ($lineas as $l) {
            $productoId = (int) $l['producto_id'];
            $p = $productos[$productoId] ?? null;
            if (!$p) continue;
            $enviada  = round((float) $l['cantidad'], 2);
            $recibida = round(isset($recibidas[$productoId]) ? (float) $recibidas[$productoId] : $enviada, 2);
            if ($recibida < 0) continue; // recibir() lo rechaza
            $pres  = $presentaciones[$productoId] ?? [];
            $aviso = null;

            if (abs($recibida - $enviada) > 0.001 && ($recibida >= 2 * $enviada - 0.001 || $recibida <= $enviada / 2 + 0.001)) {
                $aviso = "{$p['nombre']}: enviaron " . self::num($enviada) . ' ' . self::unidad($p, $enviada)
                    . ' y pones ' . self::num($recibida) . '.';
                if ($recibida > 0) {
                    foreach ($pres as $u) {
                        if (abs($enviada / $recibida - $u['factor']) < 0.001) {
                            $nombre = mb_strtolower($u['nombre']);
                            if (!str_ends_with($nombre, 's')) $nombre = ProductoService::plural($nombre);
                            $aviso .= " ¿Contaste {$nombre} en vez de " . self::unidad($p, 2) . '?';
                            break;
                        }
                    }
                }
            } elseif ((float) $l['factor_presentacion'] <= 1) {
                $aviso = self::avisoSuelto($p, $pres, $recibida, 'recibir');
            }

            if ($aviso === null) continue;
            if ($recibida < $enviada - 0.001) $aviso .= ' Lo que falta no vuelve solo a la tienda que lo envió.';
            $avisos[] = $aviso;
        }
        return $avisos;
    }

    /** Productos y presentaciones (factor > 1, de mayor a menor) para armar los avisos. */
    private static function datosAvisos(array $ids): array
    {
        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $productos = [];
        foreach (Db::all("SELECT producto_id, nombre, unidad_medida FROM productos WHERE producto_id IN ({$marcas})", $ids) as $p) {
            $productos[(int) $p['producto_id']] = $p;
        }
        $presentaciones = [];
        foreach (Db::all(
            "SELECT producto_id, nombre, factor_conversion FROM productos_unidades
             WHERE producto_id IN ({$marcas}) AND factor_conversion > 1 ORDER BY factor_conversion DESC",
            $ids
        ) as $u) {
            $presentaciones[(int) $u['producto_id']][] = ['nombre' => (string) $u['nombre'], 'factor' => (float) $u['factor_conversion']];
        }
        return [$productos, $presentaciones];
    }

    /** Cantidad entera y pequeña, sin presentación, de un producto que viene en bultos mayores. */
    private static function avisoSuelto(array $producto, array $presentaciones, float $cantidad, string $verbo): ?string
    {
        if ($cantidad <= 0 || $cantidad > 5 || abs($cantidad - round($cantidad)) > 0.001) return null;
        $mayor = $presentaciones[0] ?? null;
        if (!$mayor || $mayor['factor'] <= $cantidad) return null;

        $base   = ProductoService::UNIDADES_MEDIDA[ProductoService::unidadMedida($producto['unidad_medida'])][0];
        $suelto = in_array($base, ['Unidad', 'Libra', 'Onza', 'Yarda', 'Pulgada'], true) ? 'suelta' : 'suelto';
        if ($cantidad > 1) $suelto .= 's';
        $n = self::num($cantidad);
        $bulto = mb_strtolower($mayor['nombre']);
        if ($cantidad > 1 && !str_ends_with($bulto, 's')) $bulto = ProductoService::plural($bulto);

        return "{$producto['nombre']}: vas a {$verbo} {$n} " . self::unidad($producto, $cantidad) . " {$suelto}, no {$n} "
            . $bulto
            . ' (' . self::num($mayor['factor'] * $cantidad) . ' ' . self::unidad($producto, $mayor['factor'] * $cantidad) . ').';
    }

    /** Nombre de la unidad de venta del producto, en singular o plural según la cantidad. */
    private static function unidad(array $producto, float $cantidad): string
    {
        $unidad = mb_strtolower(ProductoService::UNIDADES_MEDIDA[ProductoService::unidadMedida($producto['unidad_medida'])][0]);
        return abs($cantidad - 1) < 0.001 ? $unidad : ProductoService::plural($unidad);
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ','), '0'), '.');
    }

    /** Cancela un traslado en tránsito: lo enviado vuelve al stock del depósito de origen. */
    public static function cancelar(int $trasladoId, array $ctx, string $motivo = ''): void
    {
        $traslado = Db::row(
            "SELECT t.* FROM traslados t
             JOIN depositos do ON t.deposito_origen_id = do.deposito_id
             JOIN depositos dd ON t.deposito_destino_id = dd.deposito_id
             WHERE t.traslado_id = ? AND (do.sucursal_id = ? OR dd.sucursal_id = ?) FOR UPDATE",
            [$trasladoId, $ctx['sucursal_id'], $ctx['sucursal_id']]
        );
        if (!$traslado || $traslado['estado'] !== 'en_transito') {
            throw new \RuntimeException('Solo se puede cancelar un traslado que está en tránsito.');
        }

        $notas = trim((string) $traslado['notas']);
        $nota  = 'CANCELADO ' . date('d/m/Y H:i') . ' por ' . (Auth::user()['username'] ?? 'usuario') . ($motivo !== '' ? ': ' . $motivo : '');
        Db::update('traslados', ['estado' => 'cancelado', 'notas' => trim($notas . "\n" . $nota)], ['traslado_id' => $trasladoId]);

        foreach (Db::all("SELECT * FROM traslados_detalle WHERE traslado_id = ?", [$trasladoId]) as $d) {
            $inventarioId = InventarioService::inventarioId((int) $d['producto_id'], (int) $traslado['deposito_origen_id']);
            if (!$inventarioId || (float) $d['cantidad'] <= 0) continue;
            InventarioService::registrar($inventarioId, 'entrada', (float) $d['cantidad'], $trasladoId, 'traslados', "Traslado #{$trasladoId} cancelado (vuelve al origen)");
        }
    }

    /**
     * Recibe en el destino un traslado en tránsito de la sucursal (como origen o destino).
     *
     * @param array<int,float>|null $recibidas producto_id → cantidad realmente recibida. Null = todo lo enviado.
     *                                         Una línea ausente del mapa se toma completa; la diferencia queda en
     *                                         traslados_detalle.cantidad_recibida (no vuelve al origen). Si se recibe
     *                                         MÁS de lo enviado, el excedente se descuenta del stock del origen.
     */
    public static function recibir(int $trasladoId, array $ctx, ?array $recibidas = null): void
    {
        $traslado = Db::row(
            "SELECT t.* FROM traslados t
             JOIN depositos do ON t.deposito_origen_id = do.deposito_id
             JOIN depositos dd ON t.deposito_destino_id = dd.deposito_id
             WHERE t.traslado_id = ? AND (do.sucursal_id = ? OR dd.sucursal_id = ?) FOR UPDATE",
            [$trasladoId, $ctx['sucursal_id'], $ctx['sucursal_id']]
        );
        if (!$traslado || $traslado['estado'] !== 'en_transito') {
            throw new \RuntimeException('Este traslado no está en tránsito o ya fue recibido.');
        }

        Db::update('traslados', ['estado' => 'recibido', 'usuario_recibe_id' => Auth::id(), 'fecha_recepcion' => date('Y-m-d H:i:s')], ['traslado_id' => $trasladoId]);

        foreach (Db::all("SELECT * FROM traslados_detalle WHERE traslado_id = ?", [$trasladoId]) as $detalle) {
            $enviada  = (float) $detalle['cantidad'];
            $recibida = isset($recibidas[(int) $detalle['producto_id']]) ? (float) $recibidas[(int) $detalle['producto_id']] : $enviada;
            if ($recibida < 0) {
                throw new \RuntimeException('La cantidad recibida no puede ser negativa.');
            }
            Db::update('traslados_detalle', ['cantidad_recibida' => $recibida], ['detalle_id' => $detalle['detalle_id']]);

            // Llegó más de lo registrado al enviar (se envió contando mal): el excedente ya salió
            // físicamente del origen, así que se descuenta ahora de su stock.
            $exceso = round($recibida - $enviada, 2);
            if ($exceso > 0.001) {
                $origenInv = InventarioService::inventarioId((int) $detalle['producto_id'], (int) $traslado['deposito_origen_id']);
                if ($origenInv) {
                    InventarioService::registrar($origenInv, 'traslado_salida', $exceso, $trasladoId, 'traslados', "Traslado #{$trasladoId}: llegó más de lo enviado (+{$exceso})");
                }
            }
            if ($recibida <= 0) continue;
            $detalle['cantidad'] = $recibida;

            $inventarioId = InventarioService::inventarioId((int) $detalle['producto_id'], (int) $traslado['deposito_destino_id']);

            // Costo que viaja con la mercancía: el promedio del origen (o su último costo)
            $origen = Db::row(
                "SELECT costo_promedio, ultimo_costo FROM inventario WHERE producto_id = ? AND deposito_id = ?",
                [$detalle['producto_id'], $traslado['deposito_origen_id']]
            );
            $costoOrigen = (float) ($origen['costo_promedio'] ?? 0);
            if ($costoOrigen <= 0) {
                $costoOrigen = (float) ($origen['ultimo_costo'] ?? 0);
            }
            // Foto del destino ANTES de la entrada (y antes de crear la fila, si es nueva)
            $destino = $inventarioId
                ? Db::row("SELECT existencia, costo_promedio, ultimo_costo FROM inventario WHERE inventario_id = ?", [$inventarioId])
                : null;

            if (!$inventarioId) {
                // Nuevo en el destino: hereda el costo del origen para no quedar en 0
                $inventarioId = Db::insert('inventario', [
                    'producto_id'    => $detalle['producto_id'],
                    'deposito_id'    => $traslado['deposito_destino_id'],
                    'existencia'     => 0,
                    'costo_promedio' => $origen['costo_promedio'] ?? 0,
                    'ultimo_costo'   => $origen['ultimo_costo'] ?? 0,
                ]);
            }

            InventarioService::registrar($inventarioId, 'traslado_entrada', (float) $detalle['cantidad'], $trasladoId, 'traslados', "Traslado #{$trasladoId} recibido");

            // Costo del destino: promedio ponderado con lo recibido (no toca productos.costo ni la otra tienda)
            if ($costoOrigen > 0 && (int) $traslado['deposito_origen_id'] !== (int) $traslado['deposito_destino_id']) {
                $anterior = (float) ($destino['ultimo_costo'] ?? 0);
                $promedio = PrecioTienda::promedio((float) ($destino['existencia'] ?? 0), (float) ($destino['costo_promedio'] ?? 0), $recibida, $costoOrigen);
                Db::query(
                    "UPDATE inventario SET costo_promedio = ?, ultimo_costo = ?, fecha_actualizacion_costo = NOW() WHERE inventario_id = ?",
                    [$promedio, $costoOrigen, $inventarioId]
                );
                if (abs($costoOrigen - $anterior) > 0.0000001) {
                    $depositoDestino = (int) $traslado['deposito_destino_id'];
                    CostoHistorial::registrar((int) $detalle['producto_id'], CostoHistorial::sucursalDeDeposito($depositoDestino), $depositoDestino,
                        $anterior > 0 ? $anterior : null, $costoOrigen, $promedio, $recibida, 'traslado');
                }
            }

            // Vencimiento: si el destino no tiene fecha, toma la del origen (la mercancía es la misma)
            Db::query(
                "UPDATE inventario d JOIN inventario o ON o.producto_id = d.producto_id AND o.deposito_id = ?
                 SET d.fecha_vencimiento = o.fecha_vencimiento
                 WHERE d.inventario_id = ? AND d.fecha_vencimiento IS NULL AND o.fecha_vencimiento IS NOT NULL",
                [$traslado['deposito_origen_id'], $inventarioId]
            );
        }
    }
}
