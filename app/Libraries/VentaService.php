<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Registro de ventas. Lo usan el POS web, el formulario de venta y la PWA móvil,
 * para que todas las ventas tengan la misma factura, ITBMS, pagos, crédito y kardex.
 */
final class VentaService
{
    /**
     * Procesa una venta. El llamador abre y cierra la transacción.
     *
     * $data: items[{producto_id, cantidad, precio, descuento?, unidad_id?, deposito_id?}],
     *        pagos[{forma_pago, monto}] (o forma_pago suelto), cliente_id?, descuento?,
     *        aplicar_itbms?, notas?, cotizacion_origen_id?
     * $ctx:  empresa_id, sucursal_id, deposito_id (por defecto para ítems sin depósito), ip
     *
     * Saldo a favor: un pago SALDO_FAVOR (y todo CREDITO) se guarda como una sola línea CREDITO y al final
     * CobroService::aplicarFavor() la cubre con lo que el cliente tenga a favor. Una venta de contado sin
     * SALDO_FAVOR nunca toca el favor.
     *
     * @return array{success: bool, venta_id: int, numero_factura: string, total: float, vuelto: float, favor_usado: float, favor_queda: float}
     */
    public static function procesar(array $data, array $ctx): array
    {
        $items = $data['items'] ?? [];
        if (empty($items)) {
            throw new \RuntimeException('No hay productos en la venta.');
        }

        // Pagos: [{forma_pago, monto}] o forma_pago suelto (modo de un solo pago)
        $pagos = $data['pagos'] ?? null;
        if (empty($pagos) || !is_array($pagos)) {
            $pagos = [['forma_pago' => $data['forma_pago'] ?? 'EFECTIVO', 'monto' => 0, 'referencia' => $data['referencia'] ?? null]];
        }
        foreach ($pagos as &$pg) {
            $pg['forma_pago'] = strtoupper(trim($pg['forma_pago'] ?? 'EFECTIVO'));
            $pg['monto']      = max(0.0, (float) ($pg['monto'] ?? 0));
            // Nº de comprobante (Yappy, transferencia…), opcional
            $ref              = trim((string) ($pg['referencia'] ?? ''));
            $pg['referencia'] = $ref !== '' ? mb_substr($ref, 0, 100) : null;
        }
        unset($pg);

        $clienteId  = !empty($data['cliente_id']) ? (int) $data['cliente_id'] : null;
        $hayCredito = count(array_filter($pagos, fn ($p) => in_array($p['forma_pago'], ['CREDITO', 'SALDO_FAVOR'], true))) > 0;

        // El cliente se bloquea antes que nada (antes de numerar): es la primera lectura de la transacción,
        // así su saldo y su saldo a favor se leen al día y el orden cliente → venta no se interbloquea.
        if ($hayCredito && $clienteId) {
            Db::row("SELECT cliente_id FROM clientes WHERE cliente_id = ? FOR UPDATE", [$clienteId]);
        }

        // Caja abierta del vendedor (si la empresa la exige y no hay, se rechaza antes de escribir)
        $cajaId = CajaService::paraVenta($ctx);

        // ventas.forma_pago nunca dice SALDO_FAVOR: es crédito cubierto por el favor
        $resumen = function (array $pagos): string {
            $formas = array_values(array_unique(array_map(fn ($p) => $p['forma_pago'] === 'SALDO_FAVOR' ? 'CREDITO' : $p['forma_pago'], $pagos)));
            return count($formas) === 1 ? $formas[0] : 'MIXTO';
        };
        $formaPagoResumen = $resumen($pagos);

        $itbmsRate     = (float) env('ITBMS_RATE', 0.07);
        $subtotal      = 0.0;
        $costoTotal    = 0.0;
        $numeroFactura = NumeracionService::siguiente('factura', $ctx['empresa_id'], (int) $ctx['sucursal_id']);

        $ventaId = Db::insert('ventas', [
            'caja_id'        => $cajaId,
            'sucursal_id'    => $ctx['sucursal_id'],
            'empresa_id'     => $ctx['empresa_id'],
            'numero_factura' => $numeroFactura,
            'cliente_id'     => $clienteId,
            'vendedor_id'    => Auth::id(),
            'forma_pago'     => $formaPagoResumen,
            'estado'         => $hayCredito ? 'pendiente' : 'pagada',
            'notas'          => $data['notas'] ?? '',
            'ip'             => $ctx['ip'] ?? null,
            'subtotal'       => 0,
            'descuento'      => (float) ($data['descuento'] ?? 0),
            'itbms'          => 0,
            'total'          => 0,
            'costo'          => 0,
            'fecha'          => date('Y-m-d H:i:s'),
        ]);

        foreach ($items as $item) {
            $productoId = (int) $item['producto_id'];
            $cantidad   = (float) $item['cantidad'];
            // Sin depósito explícito se usa el activo de la sesión, para que siempre
            // se descuente stock (antes el POS web no lo enviaba y no bajaba inventario).
            $depositoId = (int) ($item['deposito_id'] ?? 0) ?: (int) ($ctx['deposito_id'] ?? 0);
            if ($depositoId > 0) {
                // Un deposito_id enviado por el cliente no puede descontar stock de otra sucursal
                SucursalService::exigirDepositoDeSucursal($depositoId, (int) $ctx['sucursal_id']);
            }

            $factor       = 1.0;
            $unidadId     = null;
            $unidadNombre = null;
            if (!empty($item['unidad_id'])) {
                // La presentación debe ser del producto (si no, un factor ajeno alteraría el stock)
                $u = Db::row("SELECT unidad_id, nombre, factor_conversion FROM productos_unidades WHERE unidad_id = ? AND producto_id = ?", [(int) $item['unidad_id'], $productoId]);
                if (!$u) {
                    throw new \RuntimeException('La presentación indicada no pertenece al producto.');
                }
                $factor       = max(0.001, (float) $u['factor_conversion']);
                $unidadId     = (int) $u['unidad_id'];
                $unidadNombre = $u['nombre'];
            }
            if ($unidadId === null) {
                // Venta en la unidad base: si no es "unidad" (lb, kg, gal…) la línea lo dice en la factura
                $um = (string) (Db::value("SELECT unidad_medida FROM productos WHERE producto_id = ?", [$productoId]) ?? 'und');
                if ($um !== 'und') {
                    $unidadNombre = ProductoService::abreviatura($um);
                }
            }
            $cantidadBase = $cantidad * $factor;

            $precio     = (float) $item['precio'];
            $descuento  = (float) ($item['descuento'] ?? 0);

            if ($cantidad <= 0) {
                throw new \RuntimeException('Las cantidades deben ser mayores que cero.');
            }
            if ($precio < 0 || $descuento < 0 || $descuento > $cantidad * $precio + 0.005) {
                throw new \RuntimeException('Precio o descuento inválido en una de las líneas.');
            }
            if ($depositoId > 0) {
                // Sin stock suficiente no se vende (las líneas del mismo producto ya descontaron antes en este bucle)
                $inv = Db::row(
                    "SELECT i.existencia, p.nombre FROM inventario i JOIN productos p ON p.producto_id = i.producto_id
                     WHERE i.producto_id = ? AND i.deposito_id = ? FOR UPDATE",
                    [$productoId, $depositoId]
                );
                if (!$inv || (float) $inv['existencia'] < $cantidadBase - 0.0001) {
                    $nombre = $inv['nombre'] ?? Db::value("SELECT nombre FROM productos WHERE producto_id = ?", [$productoId]) ?? "#{$productoId}";
                    throw new \RuntimeException("Stock insuficiente de \"{$nombre}\" (hay " . (float) ($inv['existencia'] ?? 0) . ', pides ' . (float) $cantidadBase . ').');
                }
            }
            $totalLinea = ($cantidad * $precio) - $descuento;
            $itbmsLinea = $totalLinea * $itbmsRate;
            $subtotal  += $totalLinea;

            $costo = $depositoId
                ? (float) (Db::value("SELECT ultimo_costo FROM inventario WHERE producto_id = ? AND deposito_id = ? LIMIT 1", [$productoId, $depositoId]) ?? 0)
                : 0.0;
            $costoTotal += $costo * $cantidadBase;

            $detalleId = Db::insert('ventas_detalle', [
                'venta_id'    => $ventaId,
                'producto_id' => $productoId,
                'cantidad'    => $cantidad,
                'precio'      => $precio,
                'costo'       => $costo,
                'itbms'       => $itbmsLinea,
                'descuento'   => $descuento,
                'total_linea' => $totalLinea + $itbmsLinea,
                'deposito_id' => $depositoId ?: null,
                'unidad_id'     => $unidadId,
                'unidad_nombre' => $unidadNombre,
                'factor'        => $factor,
            ]);

            if ($depositoId) {
                $inventarioId = InventarioService::inventarioId($productoId, $depositoId);
                if ($inventarioId) {
                    InventarioService::registrar($inventarioId, 'salida', $cantidadBase, $ventaId, 'ventas', "Venta #{$numeroFactura}");
                }

                $manejaLotes = (int) Db::value("SELECT maneja_lotes FROM productos WHERE producto_id = ?", [$productoId]);
                if ($manejaLotes) {
                    $consumido = InventarioService::descontarLotesFefo($productoId, $depositoId, $cantidadBase, $ventaId, 'ventas');
                    if ($consumido) {
                        Db::query("UPDATE ventas_detalle SET lote_id = ? WHERE detalle_id = ?", [array_key_first($consumido), $detalleId]);
                    }
                }
            }
        }

        $descuentoGlobal = (float) ($data['descuento'] ?? 0);
        $itbmsTotal      = ($data['aplicar_itbms'] ?? true) ? $subtotal * $itbmsRate : 0;
        $total           = round($subtotal + $itbmsTotal - $descuentoGlobal, 2);

        // SALDO_FAVOR no puede pasar de lo que dejan los pagos que no son efectivo (nunca genera vuelto):
        // lo entregado en efectivo de más se devuelve como vuelto, no reduce el favor que se usa.
        $cabe = max(0, round($total - array_sum(array_map(fn ($p) => in_array($p['forma_pago'], ['SALDO_FAVOR', 'EFECTIVO'], true) ? 0.0 : $p['monto'], $pagos)), 2));
        foreach ($pagos as $i => $p) {
            if ($p['forma_pago'] !== 'SALDO_FAVOR' || $p['monto'] <= 0) continue;
            $usar = round(min($p['monto'], $cabe), 2);
            $cabe = round($cabe - $usar, 2);
            if ($usar <= 0.004) {
                unset($pagos[$i]);
            } else {
                $pagos[$i]['monto'] = $usar;
            }
        }
        $pagos = array_values($pagos) ?: [['forma_pago' => 'EFECTIVO', 'monto' => 0.0, 'referencia' => null]];

        $totalPagado = array_sum(array_column($pagos, 'monto'));
        if ($totalPagado > 0 && $totalPagado < $total - 0.01) {
            throw new \RuntimeException('El monto pagado ($' . number_format($totalPagado, 2) . ') es menor al total ($' . number_format($total, 2) . ').');
        }
        if ($totalPagado == 0) {
            $pagos[0]['monto'] = $total; // un solo pago por el total exacto
        } elseif ($totalPagado > $total + 0.005) {
            // El cliente entregó de más (vuelto): los pagos registrados deben sumar el total,
            // si no el vuelto se cuenta como ingreso en efectivo. El vuelto sale de las líneas en efectivo.
            $exceso = $totalPagado - $total;
            for ($i = count($pagos) - 1; $i >= 0 && $exceso > 0.005; $i--) {
                if ($pagos[$i]['forma_pago'] !== 'EFECTIVO') continue;
                $quitar            = min($exceso, (float) $pagos[$i]['monto']);
                $pagos[$i]['monto'] = round((float) $pagos[$i]['monto'] - $quitar, 2);
                $exceso            -= $quitar;
            }

            // Pagó de más por Yappy / transferencia y se le dio el vuelto en efectivo: el pago queda por lo
            // que de verdad entró (cuadra con la cuenta) y el vuelto sale de la caja como salida de efectivo.
            $exceso = round($exceso, 2);
            if ($exceso > 0.005) {
                $digital = array_sum(array_map(fn ($p) => in_array($p['forma_pago'], ['YAPPY', 'TRANSFERENCIA'], true) ? (float) $p['monto'] : 0.0, $pagos));
                if ($digital + 0.005 < $exceso) {
                    throw new \RuntimeException('Solo se puede dar vuelto del efectivo o de un pago por Yappy / transferencia.');
                }
                if (!$cajaId) {
                    throw new \RuntimeException('Para dar vuelto en efectivo abre tu caja primero.');
                }
                $formasVuelto = implode('/', array_unique(array_map(fn ($p) => $p['forma_pago'], array_filter($pagos, fn ($p) => in_array($p['forma_pago'], ['YAPPY', 'TRANSFERENCIA'], true)))));
                CajaService::movimiento($cajaId, 'salida', $exceso, 'Vuelto en efectivo de pago ' . ucfirst(strtolower($formasVuelto)) . " (venta {$numeroFactura})");
            }
        }
        // Una línea que quedó en 0 (efectivo devuelto entero como vuelto) no cuenta como forma de pago
        $pagos = array_values(array_filter($pagos, fn ($p) => $p['monto'] > 0)) ?: $pagos;

        // Crédito y saldo a favor: una sola deuda CREDITO por la suma
        $aCredito     = 0.0;
        $deCredito    = array_values(array_filter($pagos, fn ($p) => in_array($p['forma_pago'], ['CREDITO', 'SALDO_FAVOR'], true)));
        if ($deCredito) {
            $conFavor = count(array_filter($deCredito, fn ($p) => $p['forma_pago'] === 'CREDITO')) === 0;
            if (!$clienteId) {
                throw new \RuntimeException($conFavor ? 'Elige el cliente para usar su saldo a favor.' : 'Debe seleccionar un cliente para ventas a crédito.');
            }
            $cliente = Db::row("SELECT limite_credito, saldo_pendiente FROM clientes WHERE cliente_id = ?", [$clienteId]);
            if (!$cliente) {
                throw new \RuntimeException('Cliente no encontrado.');
            }
            $favor    = CobroService::favor($clienteId, (int) $ctx['empresa_id']);
            $pideFavor = round(array_sum(array_map(fn ($p) => $p['forma_pago'] === 'SALDO_FAVOR' ? $p['monto'] : 0.0, $deCredito)), 2);
            if ($pideFavor > $favor + 0.004) {
                throw new \RuntimeException('Solo tiene $' . number_format($favor, 2) . ' a favor.');
            }
            $aCredito = round(array_sum(array_column($deCredito, 'monto')), 2);
            // El límite solo se exige sobre lo que el saldo a favor no cubre
            $excede     = round(max(0, $aCredito - $favor), 2);
            $disponible = (float) $cliente['limite_credito'] - (float) $cliente['saldo_pendiente'];
            if ($excede > 0.004 && $excede > $disponible + 0.01) {
                throw new \RuntimeException('Crédito insuficiente. Disponible: $' . number_format($disponible, 2)
                    . ($favor > 0 ? ' (más $' . number_format($favor, 2) . ' a favor)' : '') . '.');
            }
            Db::query("UPDATE clientes SET saldo_pendiente = saldo_pendiente + ? WHERE cliente_id = ?", [$aCredito, $clienteId]);

            $referencia = $deCredito[0]['referencia'];
            $pagos      = array_values(array_filter($pagos, fn ($p) => !in_array($p['forma_pago'], ['CREDITO', 'SALDO_FAVOR'], true)));
            if ($aCredito > 0) {
                $pagos[] = ['forma_pago' => 'CREDITO', 'monto' => $aCredito, 'referencia' => $referencia];
            }
        }

        Db::update('ventas', [
            'subtotal'             => round($subtotal, 2),
            'itbms'                => round($itbmsTotal, 2),
            'total'                => $total,
            'costo'                => round($costoTotal, 2),
            'cotizacion_origen_id' => !empty($data['cotizacion_origen_id']) ? (int) $data['cotizacion_origen_id'] : null,
            'forma_pago'           => $pagos ? $resumen($pagos) : $formaPagoResumen,
            'estado'               => $aCredito > 0 ? 'pendiente' : 'pagada',
        ], ['venta_id' => $ventaId]);

        foreach ($pagos as $pg) {
            if ($pg['monto'] > 0) {
                Db::insert('ventas_pagos', ['venta_id' => $ventaId, 'forma_pago' => $pg['forma_pago'], 'monto' => round($pg['monto'], 2), 'referencia' => $pg['referencia']]);
            }
        }

        if (!empty($data['cotizacion_origen_id'])) {
            Db::query("UPDATE cotizaciones SET estado = 'convertida' WHERE cotizacion_id = ?", [(int) $data['cotizacion_origen_id']]);
        }

        // El saldo a favor cubre la deuda de esta factura (si la cubre toda queda 'pagada')
        if ($aCredito > 0) {
            CobroService::aplicarFavor($clienteId, (int) $ctx['empresa_id'], $ventaId);
        }

        return [
            'success'        => true,
            'venta_id'       => $ventaId,
            'numero_factura' => $numeroFactura,
            'total'          => $total,
            'vuelto'         => max(0, round($totalPagado - $total, 2)),
            'favor_usado'    => CobroService::favorUsado($ventaId),
            'favor_queda'    => $clienteId ? CobroService::favor($clienteId, (int) $ctx['empresa_id']) : 0.0,
        ];
    }

    /**
     * Devolución parcial de una línea de la factura (producto dañado o que el cliente regresa).
     * - Producto: $reingresa = vuelve al stock (kardex "entrada"); si no (dañado), no vuelve a la venta.
     * - Dinero (ver repartoDevolucion()): primero baja lo que la factura debe a crédito; si además había
     *   abonos a esta factura, ese dinero pasa a las otras deudas del cliente (la más antigua primero),
     *   sin tocar la caja. Solo lo que sobre (o lo pagado al contado) se reembolsa con $reembolso
     *   (EFECTIVO sale de la caja abierta de quien devuelve; YAPPY / TRANSFERENCIA solo se registra;
     *   SALDO_FAVOR lo deja a favor del cliente: lo que sale de abonos vuelve a su mismo cobro y lo pagado
     *   al contado crea un cobro 'DEVOLUCION').
     *   Abono reembolsado: cobros.monto no cambia (ese dinero sí entró), se reduce su aplicación en
     *   cobros_ventas y la diferencia es el dinero devuelto.
     * $ctx: empresa_id, sucursal_id, cliente_id (de clienteDeVenta(), leído antes de la transacción).
     * - Baja el total de la factura y genera una nota de crédito. El llamador abre la transacción.
     *
     * @return array{nota: string, monto: float, a_credito: float, reaplicado: float, reaplicado_en: array, reembolso: float, forma: string, mensaje: string, a_favor: float, favor: float}
     */
    public static function devolverLinea(int $ventaId, int $detalleId, float $cantidad, bool $reingresa, string $motivo, string $reembolso, array $ctx, bool $enUnidades = false): array
    {
        // El cliente se bloquea antes que la venta (mismo orden que CobroService::registrar, sin interbloqueos).
        // Su id llega en $ctx para que la primera lectura de la transacción ya sea la del bloqueo.
        $clienteId = array_key_exists('cliente_id', $ctx) ? $ctx['cliente_id'] : self::clienteDeVenta($ventaId);
        if ($clienteId) {
            Db::row("SELECT cliente_id FROM clientes WHERE cliente_id = ? FOR UPDATE", [$clienteId]);
        }
        $v = Db::row("SELECT * FROM ventas WHERE venta_id = ? AND sucursal_id = ? FOR UPDATE", [$ventaId, $ctx['sucursal_id']]);
        if (!$v) throw new \RuntimeException('Venta no encontrada en esta sucursal.');
        if ($v['estado'] === 'anulada') throw new \RuntimeException('La venta está anulada.');
        $d = Db::row("SELECT d.*, p.nombre FROM ventas_detalle d JOIN productos p ON p.producto_id = d.producto_id WHERE d.detalle_id = ? AND d.venta_id = ? FOR UPDATE", [$detalleId, $ventaId]);
        if (!$d) throw new \RuntimeException('Esa línea no es de esta factura.');
        $motivo = trim($motivo);
        $factor = max(0.001, (float) $d['factor']);
        // En unidades sueltas (p. ej. 2 latas de una línea vendida por caja): la cantidad llega en unidades
        // base y se convierte a la presentación vendida (2 / 24 = 0.0833 cajas, guardado con 4 decimales).
        $enUnidades = $enUnidades && $factor > 1.0001;
        $cantidad   = round($cantidad, 2);
        $cantPres   = $enUnidades ? round($cantidad / $factor, 4) : $cantidad;
        $cantBase   = $enUnidades ? $cantidad : $cantidad * $factor;
        $quedan     = round((float) $d['cantidad'] - (float) $d['cantidad_devuelta'], 4);
        if ($motivo === '') throw new \RuntimeException('Escribe el motivo de la devolución.');
        if ($cantidad <= 0 || $cantPres > $quedan + 0.0005) {
            $max = $enUnidades ? round($quedan * $factor, 2) : round($quedan, 2);
            throw new \RuntimeException('Cantidad inválida: de esta línea se pueden devolver ' . (float) $max . ($enUnidades ? ' unidades' : '') . '.');
        }

        // Monto proporcional de la línea (incluye su ITBMS y descuento)
        $proporcion = $cantPres / (float) $d['cantidad'];
        $monto      = round((float) $d['total_linea'] * $proporcion, 2);
        $itbms      = round((float) $d['itbms'] * $proporcion, 2);

        // Producto en buen estado: vuelve al stock del depósito de la venta
        if ($reingresa && $d['deposito_id']) {
            $inventarioId = InventarioService::inventarioId((int) $d['producto_id'], (int) $d['deposito_id']);
            if ($inventarioId) {
                InventarioService::registrar($inventarioId, 'entrada', $cantBase, $ventaId, 'ventas_devolucion', "Devolución venta #{$v['numero_factura']}: {$motivo}");
            }
        }

        // Dinero: deuda de esta factura, luego abonos que pasan a otras deudas, y lo que sobre se reembolsa
        $info = self::datosDevolucion($v);
        $r    = self::repartoDevolucion($monto, $info['pendiente'], $info['abonado'], $info['otra_deuda']);
        [$aCredito, $deAbonos, $reaplicado, $devolver] = [$r['a_credito'], $r['de_abonos'], $r['reaplicado'], $r['reembolso']];
        $forma = $devolver > 0.004 ? strtoupper(trim($reembolso)) : ($reaplicado > 0.004 ? 'REAPLICADO' : 'CREDITO');

        $dejaAFavor = $devolver > 0.004 && $forma === 'SALDO_FAVOR';
        if ($dejaAFavor && !$v['cliente_id']) {
            throw new \RuntimeException('La factura no tiene cliente: no se puede dejar saldo a favor.');
        }

        $reaplicadoEn = $deAbonos > 0.004 ? self::moverAbonos($v, $deAbonos, $reaplicado, $dejaAFavor) : [];

        // La línea CREDITO baja lo que ya no se debe y los abonos que salieron de esta factura
        $baja = round($aCredito + $deAbonos, 2);
        foreach (Db::all("SELECT pago_id, monto FROM ventas_pagos WHERE venta_id = ? AND forma_pago = 'CREDITO' ORDER BY pago_id", [$ventaId]) as $pg) {
            if ($baja <= 0.004) break;
            $parte = round(min($baja, (float) $pg['monto']), 2);
            Db::query("UPDATE ventas_pagos SET monto = monto - ? WHERE pago_id = ?", [$parte, $pg['pago_id']]);
            $baja = round($baja - $parte, 2);
        }
        $bajaSaldo = round($aCredito + $reaplicado, 2);
        if ($bajaSaldo > 0.004 && $v['cliente_id']) {
            Db::query("UPDATE clientes SET saldo_pendiente = GREATEST(0, saldo_pendiente - ?) WHERE cliente_id = ?", [$bajaSaldo, $v['cliente_id']]);
        }
        if ($dejaAFavor) {
            // Lo pagado al contado: ese dinero ya entró; queda como un cobro sin dinero nuevo, todo a favor
            $contado = round($devolver - ($deAbonos - $reaplicado), 2);
            if ($contado > 0.004) {
                CobroService::registrar((int) $v['cliente_id'], $contado, 'DEVOLUCION', null, "Devolución de la venta {$v['numero_factura']}",
                    ['empresa_id' => (int) $v['empresa_id'], 'sucursal_id' => (int) $v['sucursal_id'], 'sin_dinero' => 'DEVOLUCION']);
            }
        } elseif ($devolver > 0.004) {
            if (!in_array($forma, ['EFECTIVO', 'YAPPY', 'TRANSFERENCIA'], true)) throw new \RuntimeException('Elige cómo se le devuelve el dinero al cliente.');
            if ($forma === 'EFECTIVO') {
                $caja = CajaService::abiertaId((int) $ctx['sucursal_id']);
                if (!$caja) throw new \RuntimeException('Para devolver efectivo abre tu caja primero (o devuélvelo por Yappy / transferencia).');
                CajaService::movimiento($caja, 'salida', $devolver, "Devolución en efectivo (venta {$v['numero_factura']})");
            }
        }

        // La factura baja su total; si ya no debe nada queda pagada
        $nuevoTotal = round((float) $v['total'] - $monto, 2);
        $pendiente  = (float) Db::value("SELECT COALESCE(SUM(monto), 0) FROM ventas_pagos WHERE venta_id = ? AND forma_pago = 'CREDITO'", [$ventaId]) - CobroService::abonado($ventaId);
        Db::update('ventas', [
            'subtotal' => round((float) $v['subtotal'] - ($monto - $itbms), 2),
            'itbms'    => round((float) $v['itbms'] - $itbms, 2),
            'total'    => $nuevoTotal,
            'costo'    => round(max(0, (float) $v['costo'] - (float) $d['costo'] * $cantBase), 2),
            'estado'   => $v['estado'] === 'pendiente' && $pendiente <= 0.004 ? 'pagada' : $v['estado'],
        ], ['venta_id' => $ventaId]);

        // Si el cliente debe en otra parte, lo que quedó a favor cubre esa deuda de una vez
        $usadoAhora = $v['cliente_id'] ? CobroService::aplicarFavor((int) $v['cliente_id'], (int) $v['empresa_id']) : [];
        $aFavor     = $dejaAFavor ? round(max(0, $devolver - array_sum(array_column($usadoAhora, 'monto'))), 2) : 0.0;

        // Qué pasó con el dinero, en una frase (mensaje en pantalla, nota de crédito y bitácora)
        $pesos  = fn (float $n): string => '$' . number_format($n, 2);
        $partes = [];
        if ($aCredito > 0.004) $partes[] = $pesos($aCredito) . ' se descuentan de lo que debía de esta factura';
        if ($reaplicado > 0.004) {
            $partes[] = $pesos($reaplicado) . ' se descuentan de otras deudas ('
                . implode(', ', array_map(fn ($x) => $x['numero'] . ' ' . $pesos($x['monto']), $reaplicadoEn)) . ')';
        }
        if ($dejaAFavor) {
            if ($usadoAhora) {
                $partes[] = 'del saldo a favor se cubren otras deudas ('
                    . implode(', ', array_map(fn ($x) => $x['numero_factura'] . ' ' . $pesos($x['monto']), $usadoAhora)) . ')';
            }
            $partes[] = 'quedan ' . $pesos($aFavor) . ' a favor del cliente';
        } else {
            $partes[] = $devolver > 0.004
                ? 'se devuelven ' . $pesos($devolver) . ' al cliente en ' . strtolower($forma)
                : 'no se devuelve dinero';
        }
        $dinero = implode('; ', $partes);

        $numeroNota = 'NC' . date('Ymd') . str_pad((string) ((int) Db::value("SELECT COUNT(*) FROM notas_credito WHERE DATE(fecha) = CURDATE()") + 1), 4, '0', STR_PAD_LEFT);
        $descripcion = 'Devolución: ' . (float) $cantidad . ($enUnidades ? ' unidades' : '') . ' × ' . $d['nombre'] . " — {$motivo}" . ($reingresa ? ' (vuelve al inventario)' : ' (dañado, no vuelve a la venta)');
        $descripcion .= ' | Dinero: ' . $dinero;
        $notaId = Db::insert('notas_credito', [
            'venta_id' => $ventaId, 'sucursal_id' => $v['sucursal_id'], 'empresa_id' => $v['empresa_id'],
            'numero' => $numeroNota, 'motivo' => $descripcion, 'monto' => $monto, 'estado' => 'aplicada', 'usuario_id' => Auth::id(),
        ]);
        Db::insert('ventas_devoluciones', [
            'venta_id' => $ventaId, 'detalle_id' => $detalleId, 'nota_id' => $notaId, 'cantidad' => $cantPres, 'monto' => $monto,
            'reingresa' => $reingresa ? 1 : 0, 'reembolso' => $forma, 'motivo' => mb_substr($motivo, 0, 255),
            'usuario_id' => Auth::id(), 'fecha' => date('Y-m-d H:i:s'),
        ]);
        Db::query("UPDATE ventas_detalle SET cantidad_devuelta = cantidad_devuelta + ? WHERE detalle_id = ?", [$cantPres, $detalleId]);

        if ($v['caja_id']) CajaService::refrescarCierre((int) $v['caja_id']);

        return [
            'nota' => $numeroNota, 'monto' => $monto, 'a_credito' => $aCredito, 'reaplicado' => $reaplicado, 'reaplicado_en' => $reaplicadoEn,
            'reembolso' => $devolver, 'forma' => $forma, 'numero_factura' => (string) $v['numero_factura'], 'descripcion' => $descripcion,
            'mensaje' => "Devolución registrada ({$numeroNota}). La factura baja " . $pesos($monto) . ": {$dinero}.",
            'a_favor' => $aFavor, 'favor' => $v['cliente_id'] ? CobroService::favor((int) $v['cliente_id'], (int) $v['empresa_id']) : 0.0,
        ];
    }

    /** Cliente de una venta. El controlador lo lee antes de abrir la transacción de devolverLinea(). */
    public static function clienteDeVenta(int $ventaId): ?int
    {
        return ((int) Db::value("SELECT cliente_id FROM ventas WHERE venta_id = ?", [$ventaId])) ?: null;
    }

    /**
     * Lo que hace falta para repartir una devolución: lo que la factura aún debe, lo abonado a ella
     * y lo que el cliente debe en otras facturas y saldos anteriores.
     *
     * @return array{pendiente: float, abonado: float, otra_deuda: float}
     */
    public static function datosDevolucion(array $venta): array
    {
        $ventaId = (int) $venta['venta_id'];
        $credito = (float) Db::value("SELECT COALESCE(SUM(monto), 0) FROM ventas_pagos WHERE venta_id = ? AND forma_pago = 'CREDITO'", [$ventaId]);
        $abonado = round(CobroService::abonado($ventaId), 2);
        $otra    = 0.0;
        if (!empty($venta['cliente_id'])) {
            foreach (CobroService::pendientes((int) $venta['cliente_id'], (int) $venta['empresa_id']) as $p) {
                if ($p['venta_id'] === null || (int) $p['venta_id'] !== $ventaId) $otra += (float) $p['pendiente'];
            }
        }
        return ['pendiente' => round(max(0, $credito - $abonado), 2), 'abonado' => $abonado, 'otra_deuda' => round($otra, 2)];
    }

    /**
     * Reparto del monto devuelto (las pantallas de devolver repiten esta cuenta para avisar antes):
     * 1) lo que la factura todavía debe; 2) del resto, lo cubierto por abonos pasa a otras deudas;
     * 3) lo que sobre (abonos sin deuda donde ponerlos, o pagado al contado) se reembolsa.
     *
     * @return array{a_credito: float, de_abonos: float, reaplicado: float, reembolso: float}
     */
    public static function repartoDevolucion(float $monto, float $pendiente, float $abonado, float $otraDeuda): array
    {
        $aCredito   = round(min($monto, $pendiente), 2);
        $resto      = round($monto - $aCredito, 2);
        $deAbonos   = round(min($resto, $abonado), 2);
        $reaplicado = round(min($deAbonos, $otraDeuda), 2);
        return ['a_credito' => $aCredito, 'de_abonos' => $deAbonos, 'reaplicado' => $reaplicado, 'reembolso' => round($resto - $reaplicado, 2)];
    }

    /**
     * Saca $sacar de los abonos aplicados a la venta (los más recientes primero) y pone $reaplicar de eso
     * en las otras deudas del cliente. Lo que se saca y no se reaplica es lo que se le devuelve; con $aFavor
     * vuelve al saldo a favor del mismo cobro. Las filas conservan su de_favor al moverse.
     *
     * @return array<int, array{numero: string, monto: float}> en qué deudas quedó
     */
    private static function moverAbonos(array $venta, float $sacar, float $reaplicar, bool $aFavor = false): array
    {
        $ventaId  = (int) $venta['venta_id'];
        $destinos = array_values(array_filter(
            CobroService::pendientes((int) $venta['cliente_id'], (int) $venta['empresa_id']),
            fn ($p) => $p['venta_id'] === null || (int) $p['venta_id'] !== $ventaId
        ));
        $en = [];
        $i  = 0;
        foreach (Db::all("SELECT id, cobro_id, monto, de_favor FROM cobros_ventas WHERE venta_id = ? ORDER BY cobro_id DESC, id DESC FOR UPDATE", [$ventaId]) as $fila) {
            if ($sacar <= 0.004) break;
            $toma  = round(min($sacar, (float) $fila['monto']), 2);
            $sacar = round($sacar - $toma, 2);
            $queda = round((float) $fila['monto'] - $toma, 2);
            $queda > 0.004
                ? Db::update('cobros_ventas', ['monto' => $queda], ['id' => $fila['id']])
                : Db::query("DELETE FROM cobros_ventas WHERE id = ?", [$fila['id']]);

            while ($toma > 0.004 && $reaplicar > 0.004 && isset($destinos[$i])) {
                $p       = $destinos[$i];
                $parte   = round(min($toma, $reaplicar, (float) $p['pendiente']), 2);
                $esSaldo = $p['venta_id'] === null;
                $columna = $esSaldo ? 'saldo_id' : 'venta_id';
                $destino = (int) $p[$columna];
                // Si ese cobro ya tenía algo aplicado a la deuda de destino, se suma en la misma fila
                $ya = Db::value("SELECT id FROM cobros_ventas WHERE cobro_id = ? AND {$columna} = ? AND de_favor = ? LIMIT 1", [$fila['cobro_id'], $destino, $fila['de_favor']]);
                $ya
                    ? Db::query("UPDATE cobros_ventas SET monto = monto + ? WHERE id = ?", [$parte, $ya])
                    : Db::insert('cobros_ventas', ['cobro_id' => $fila['cobro_id'], $columna => $destino, 'monto' => $parte, 'de_favor' => $fila['de_favor']]);

                $en[$p['numero_factura']] = round(($en[$p['numero_factura']] ?? 0) + $parte, 2);
                $toma      = round($toma - $parte, 2);
                $reaplicar = round($reaplicar - $parte, 2);
                $destinos[$i]['pendiente'] = round((float) $p['pendiente'] - $parte, 2);
                if ($destinos[$i]['pendiente'] <= 0.004) {
                    $esSaldo
                        ? Db::update('saldos_anteriores', ['estado' => 'pagada'], ['saldo_id' => $destino])
                        : Db::update('ventas', ['estado' => 'pagada'], ['venta_id' => $destino]);
                    $i++;
                }
            }
            if ($aFavor && $toma > 0.004) {
                Db::query("UPDATE cobros SET a_favor = a_favor + ? WHERE cobro_id = ?", [$toma, $fila['cobro_id']]);
            }
        }
        return array_map(fn ($numero, $monto) => ['numero' => (string) $numero, 'monto' => $monto], array_keys($en), array_values($en));
    }

    /** Vuelto entregado en efectivo por un pago de más con Yappy / transferencia (salida de caja de la venta). */
    public static function vueltoEfectivo(string $numeroFactura, ?int $cajaId): float
    {
        if (!$cajaId || $numeroFactura === '') return 0.0;
        return round((float) Db::value(
            "SELECT COALESCE(SUM(monto), 0) FROM caja_movimientos WHERE caja_id = ? AND tipo = 'salida' AND motivo LIKE ?",
            [$cajaId, 'Vuelto en efectivo%(venta ' . $numeroFactura . ')']
        ), 2);
    }

    /**
     * Agrega un producto que se quedó fuera de una factura ya hecha (solo del día, no anulada, sin abonos
     * normales; lo pagado con saldo a favor no lo impide). $ctx: empresa_id, sucursal_id, deposito_id,
     * cliente_id (de clienteDeVenta(), leído antes de la transacción).
     * Precio de lista de la tienda, valida stock, kardex con el número de la factura, recalcula totales.
     * El monto extra: si la factura tiene crédito real (CREDITO menos lo pagado con favor) se suma al
     * crédito; si no, gasta primero el saldo a favor que quede (solo si la factura ya usó favor) y el resto
     * entra con $formaPago (efectivo exige que la caja de la venta siga abierta). El llamador abre la
     * transacción.
     *
     * @param array $item {producto_id, cantidad, unidad_id?}
     * @return array{total: float, agregado: float, numero_factura: string, favor_usado: float, favor_queda: float}
     */
    public static function agregarLinea(int $ventaId, array $item, ?string $formaPago, array $ctx): array
    {
        // Cliente antes que la venta (mismo orden que los abonos)
        $clienteId = array_key_exists('cliente_id', $ctx) ? $ctx['cliente_id'] : self::clienteDeVenta($ventaId);
        if ($clienteId) {
            Db::row("SELECT cliente_id FROM clientes WHERE cliente_id = ? FOR UPDATE", [$clienteId]);
        }
        $v = Db::row("SELECT * FROM ventas WHERE venta_id = ? AND sucursal_id = ? FOR UPDATE", [$ventaId, $ctx['sucursal_id']]);
        if (!$v) throw new \RuntimeException('Venta no encontrada en esta sucursal.');
        if ($v['estado'] === 'anulada') throw new \RuntimeException('La venta está anulada.');
        if (substr((string) $v['fecha'], 0, 10) !== date('Y-m-d')) {
            throw new \RuntimeException('Solo se pueden agregar productos a facturas de hoy. Para una factura anterior, anúlala y hazla de nuevo.');
        }
        if (CobroService::abonado($ventaId, true) > 0) {
            throw new \RuntimeException('La factura ya tiene abonos; no se puede cambiar.');
        }

        $productoId = (int) ($item['producto_id'] ?? 0);
        $cantidad   = round((float) ($item['cantidad'] ?? 0), 2);
        if ($productoId <= 0 || $cantidad <= 0) throw new \RuntimeException('Indica el producto y una cantidad mayor que cero.');
        $sucursalId = (int) $v['sucursal_id'];
        // Mismo depósito que el resto de la factura (o el activo)
        $depositoId = (int) (Db::value("SELECT deposito_id FROM ventas_detalle WHERE venta_id = ? AND deposito_id IS NOT NULL LIMIT 1", [$ventaId]) ?? 0)
            ?: (int) ($ctx['deposito_id'] ?? 0);
        SucursalService::exigirDepositoDeSucursal($depositoId, $sucursalId);

        $factor = 1.0; $unidadId = null; $unidadNombre = null;
        $precio = self::precioLista($productoId, 'a', $sucursalId);
        if (!empty($item['unidad_id'])) {
            $u = null;
            foreach (PrecioTienda::unidades($productoId, $sucursalId) as $x) {
                if ((int) $x['unidad_id'] === (int) $item['unidad_id']) $u = $x;
            }
            if (!$u) throw new \RuntimeException('La presentación indicada no pertenece al producto.');
            $factor = max(0.001, (float) $u['factor_conversion']);
            $unidadId = (int) $u['unidad_id'];
            $unidadNombre = $u['nombre'];
            $precio = (float) $u['precio_a'];
        } else {
            $um = (string) (Db::value("SELECT unidad_medida FROM productos WHERE producto_id = ?", [$productoId]) ?? 'und');
            if ($um !== 'und') $unidadNombre = ProductoService::abreviatura($um);
        }
        if ($precio <= 0) throw new \RuntimeException('Ese producto no tiene precio en esta tienda.');
        $cantidadBase = $cantidad * $factor;

        $inv = Db::row("SELECT i.inventario_id, i.existencia, i.ultimo_costo, p.nombre FROM inventario i JOIN productos p ON p.producto_id = i.producto_id
                        WHERE i.producto_id = ? AND i.deposito_id = ? FOR UPDATE", [$productoId, $depositoId]);
        if (!$inv || (float) $inv['existencia'] < $cantidadBase - 0.0001) {
            $nombre = $inv['nombre'] ?? (Db::value("SELECT nombre FROM productos WHERE producto_id = ?", [$productoId]) ?? "#{$productoId}");
            throw new \RuntimeException("Stock insuficiente de \"{$nombre}\" (hay " . (float) ($inv['existencia'] ?? 0) . ', pides ' . (float) $cantidadBase . ').');
        }

        // ITBMS igual que el resto de la factura (si la venta no lo llevó, la línea tampoco)
        $itbmsRate  = (float) $v['itbms'] > 0 ? (float) env('ITBMS_RATE', 0.07) : 0.0;
        $totalLinea = round($cantidad * $precio, 2);
        $itbmsLinea = $totalLinea * $itbmsRate;
        $agregado   = round($totalLinea + $itbmsLinea, 2);
        $costo      = (float) $inv['ultimo_costo'];

        Db::insert('ventas_detalle', [
            'venta_id' => $ventaId, 'producto_id' => $productoId, 'cantidad' => $cantidad, 'precio' => $precio,
            'costo' => $costo, 'itbms' => $itbmsLinea, 'descuento' => 0, 'total_linea' => $agregado,
            'deposito_id' => $depositoId, 'unidad_id' => $unidadId, 'unidad_nombre' => $unidadNombre, 'factor' => $factor,
        ]);
        InventarioService::registrar((int) $inv['inventario_id'], 'salida', $cantidadBase, $ventaId, 'ventas', "Venta #{$v['numero_factura']} (producto agregado después)");

        // Pago del monto agregado
        $credito     = Db::row("SELECT pago_id FROM ventas_pagos WHERE venta_id = ? AND forma_pago = 'CREDITO' LIMIT 1", [$ventaId]);
        $usado       = CobroService::favorUsado($ventaId);
        $creditoReal = round((float) Db::value("SELECT COALESCE(SUM(monto), 0) FROM ventas_pagos WHERE venta_id = ? AND forma_pago = 'CREDITO'", [$ventaId]) - $usado, 2);
        // Factura que ya usó saldo a favor y no está fiada: el extra gasta primero el favor que quede
        $deFavor = $creditoReal <= 0.004 && $usado > 0.004 && $v['cliente_id']
            ? round(min($agregado, CobroService::favor((int) $v['cliente_id'], (int) $v['empresa_id'])), 2)
            : 0.0;
        $resto = round($agregado - $deFavor, 2);
        $forma = null;
        if ($resto > 0.004) {
            $forma = $creditoReal > 0.004 ? 'CREDITO' : strtoupper(trim((string) ($formaPago ?: 'EFECTIVO')));
            if (!in_array($forma, ['EFECTIVO', 'YAPPY', 'TRANSFERENCIA', 'TARJETA', 'CREDITO'], true)) {
                throw new \RuntimeException('Forma de pago no válida.');
            }
        }
        $aCredito = round($deFavor + ($forma === 'CREDITO' ? $resto : 0), 2);
        if ($aCredito > 0) {
            if (!$v['cliente_id']) throw new \RuntimeException('La factura no tiene cliente: no se puede cargar a crédito.');
            if ($credito) {
                Db::query("UPDATE ventas_pagos SET monto = monto + ? WHERE pago_id = ?", [$aCredito, $credito['pago_id']]);
            } else {
                Db::insert('ventas_pagos', ['venta_id' => $ventaId, 'forma_pago' => 'CREDITO', 'monto' => $aCredito, 'referencia' => null]);
            }
            Db::query("UPDATE clientes SET saldo_pendiente = saldo_pendiente + ? WHERE cliente_id = ?", [$aCredito, $v['cliente_id']]);
        }
        if ($forma !== null && $forma !== 'CREDITO') {
            if ($forma === 'EFECTIVO') {
                $estadoCaja = $v['caja_id'] ? Db::value("SELECT estado FROM cajas WHERE caja_id = ?", [$v['caja_id']]) : null;
                if ($v['caja_id'] && $estadoCaja !== 'abierta') {
                    throw new \RuntimeException('La caja de esta venta ya se cerró: el efectivo no cuadraría. Usa otra forma de pago o crédito.');
                }
            }
            Db::insert('ventas_pagos', ['venta_id' => $ventaId, 'forma_pago' => $forma, 'monto' => $resto, 'referencia' => null]);
        }

        $formas = array_column(Db::all("SELECT DISTINCT forma_pago FROM ventas_pagos WHERE venta_id = ?", [$ventaId]), 'forma_pago');
        $total  = round((float) $v['total'] + $agregado, 2);
        // Pendiente si queda algo sin cubrir de lo que está en CREDITO; el favor se aplica justo abajo
        $porPagar = round((float) Db::value("SELECT COALESCE(SUM(monto), 0) FROM ventas_pagos WHERE venta_id = ? AND forma_pago = 'CREDITO'", [$ventaId]) - CobroService::abonado($ventaId), 2);
        Db::update('ventas', [
            'subtotal'   => round((float) $v['subtotal'] + $totalLinea, 2),
            'itbms'      => round((float) $v['itbms'] + $itbmsLinea, 2),
            'total'      => $total,
            'costo'      => round((float) $v['costo'] + $costo * $cantidadBase, 2),
            'forma_pago' => count($formas) === 1 ? $formas[0] : 'MIXTO',
            'estado'     => $porPagar > 0.004 ? 'pendiente' : (in_array('CREDITO', $formas, true) ? 'pagada' : $v['estado']),
        ], ['venta_id' => $ventaId]);

        $aplicado = $aCredito > 0 ? CobroService::aplicarFavor((int) $v['cliente_id'], (int) $v['empresa_id'], $ventaId) : [];

        if ($v['caja_id']) {
            CajaService::refrescarCierre((int) $v['caja_id']); // si la caja estaba cerrada (crédito / digital) actualiza su resumen
        }
        return ['total' => $total, 'agregado' => $agregado, 'numero_factura' => (string) $v['numero_factura'],
            'favor_usado' => round(array_sum(array_column($aplicado, 'monto')), 2),
            'favor_queda' => $v['cliente_id'] ? CobroService::favor((int) $v['cliente_id'], (int) $v['empresa_id']) : 0.0];
    }

    /**
     * Anula una venta: devuelve el stock (con kardex), libera el crédito si estaba pendiente (lo pagado con
     * saldo a favor vuelve al favor) y genera la nota de crédito. El llamador abre y cierra la transacción y
     * pasa $clienteId = clienteDeVenta(), leído antes de abrirla.
     *
     * @return string número de la nota de crédito
     */
    public static function anular(int $ventaId, int $sucursalId, int $empresaId, string $motivo, ?int $clienteId = null): string
    {
        // Cliente antes que la venta (mismo orden que los abonos)
        $clienteId ??= self::clienteDeVenta($ventaId);
        if ($clienteId) {
            Db::row("SELECT cliente_id FROM clientes WHERE cliente_id = ? FOR UPDATE", [$clienteId]);
        }
        $venta = Db::row("SELECT * FROM ventas WHERE venta_id = ? AND sucursal_id = ? FOR UPDATE", [$ventaId, $sucursalId]);
        if (!$venta) {
            throw new \RuntimeException('Venta no encontrada.');
        }
        if ($venta['estado'] === 'anulada') {
            throw new \RuntimeException('Esta venta ya fue anulada.');
        }
        // Lo devuelto que ya quedó a favor del cliente no se puede deshacer anulando la factura
        if (Db::value("SELECT 1 FROM ventas_devoluciones WHERE venta_id = ? AND reembolso = 'SALDO_FAVOR' LIMIT 1", [$ventaId])) {
            throw new \RuntimeException('Esta venta tiene una devolución que quedó como saldo a favor; no se puede anular. Devuelve los productos que faltan uno por uno.');
        }
        $abonado = CobroService::abonado($ventaId, true);
        if ($abonado > 0.004) {
            throw new \RuntimeException('Esta venta tiene abonos registrados ($' . number_format($abonado, 2) . '); no se puede anular sin devolver ese dinero al cliente.');
        }

        foreach (Db::all("SELECT producto_id, cantidad, cantidad_devuelta, deposito_id, factor FROM ventas_detalle WHERE venta_id = ?", [$ventaId]) as $d) {
            if (!$d['deposito_id']) continue;
            // Lo ya devuelto (devolución parcial) no se repone otra vez
            $cantidad = (float) $d['cantidad'] - (float) $d['cantidad_devuelta'];
            if ($cantidad <= 0) continue;
            $inventarioId = InventarioService::inventarioId((int) $d['producto_id'], (int) $d['deposito_id']);
            if ($inventarioId) {
                // cantidad está en la presentación vendida; el stock se repone en unidades base
                InventarioService::registrar($inventarioId, 'entrada', $cantidad * max(0.001, (float) $d['factor']), $ventaId, 'ventas_anulacion', "Anulación venta #{$venta['numero_factura']}");
            }
        }

        // Lo pagado con saldo a favor vuelve al favor (una venta 'pagada' así vuelve a contar como pendiente)
        $liberado = $venta['cliente_id'] ? CobroService::liberarFavor('venta_id', $ventaId, (int) $venta['cliente_id']) : 0.0;

        // Una venta a crédito pendiente deja de sumar al saldo del cliente
        if (($venta['estado'] === 'pendiente' || $liberado > 0) && $venta['cliente_id']) {
            $credito = (float) Db::value("SELECT COALESCE(SUM(monto), 0) FROM ventas_pagos WHERE venta_id = ? AND forma_pago = 'CREDITO'", [$ventaId]);
            if ($credito > 0) {
                Db::query("UPDATE clientes SET saldo_pendiente = GREATEST(0, saldo_pendiente - ?) WHERE cliente_id = ?", [$credito, $venta['cliente_id']]);
            }
        }

        Db::update('ventas', ['estado' => 'anulada'], ['venta_id' => $ventaId]);
        // El favor liberado cubre lo que el cliente deba en otra parte
        if ($venta['cliente_id']) {
            CobroService::aplicarFavor((int) $venta['cliente_id'], $empresaId);
        }

        $count      = (int) Db::value("SELECT COUNT(*) FROM notas_credito WHERE DATE(fecha) = CURDATE()");
        $numeroNota = 'NC' . date('Ymd') . str_pad((string) ($count + 1), 4, '0', STR_PAD_LEFT);

        Db::insert('notas_credito', [
            'venta_id'    => $ventaId,
            'sucursal_id' => $sucursalId,
            'empresa_id'  => $empresaId,
            'numero'      => $numeroNota,
            'motivo'      => $motivo,
            'monto'       => $venta['total'],
            'usuario_id'  => Auth::id(),
        ]);

        return $numeroNota;
    }

    /**
     * Precio de lista del producto para el tipo pedido (a/b/c), con respaldo en el precio A.
     * Lo usa la API para no confiar en precios enviados por el cliente.
     */
    public static function precioLista(int $productoId, string $tipo = 'a', ?int $sucursalId = null): float
    {
        $sucursalId ??= PrecioTienda::sucursalActual();
        $tipo   = in_array($tipo, ['a', 'b', 'c'], true) ? $tipo : 'a';
        $precio = PrecioTienda::precio($productoId, $sucursalId, $tipo);
        if ($precio <= 0 && $tipo !== 'a') {
            $precio = PrecioTienda::precio($productoId, $sucursalId, 'a');
        }
        return $precio;
    }
}
