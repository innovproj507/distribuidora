<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Abonos de clientes a ventas a crédito (parciales o totales). El llamador abre y cierra la transacción.
 *
 * Pendiente de una factura = su monto a crédito (ventas_pagos CREDITO) − lo aplicado en cobros_ventas.
 * El saldo del cliente (clientes.saldo_pendiente) baja con cada abono; la factura pasa a 'pagada' al llegar a 0.
 */
final class CobroService
{
    public const FORMAS = ['EFECTIVO', 'YAPPY', 'TARJETA', 'TRANSFERENCIA', 'CHEQUE'];

    /** Un abono igual dentro de estos minutos pide confirmación (ver AbonoRepetido). */
    public const MINUTOS_REPETIDO = 5;

    /**
     * Deudas pendientes del cliente (más antigua primero) con lo abonado y lo que falta: facturas a
     * crédito (venta_id) y saldos anteriores al sistema (saldo_id, venta_id null, numero_factura = SA-…).
     */
    public static function pendientes(int $clienteId, int $empresaId): array
    {
        $filas = Db::all(
            "SELECT v.venta_id, NULL AS saldo_id, v.numero_factura, v.fecha, v.total, v.sucursal_id,
                    COALESCE((SELECT SUM(monto) FROM ventas_pagos WHERE venta_id = v.venta_id AND forma_pago = 'CREDITO'), 0) AS credito,
                    COALESCE((SELECT SUM(monto) FROM cobros_ventas WHERE venta_id = v.venta_id), 0) AS abonado
             FROM ventas v
             WHERE v.cliente_id = ? AND v.empresa_id = ? AND v.estado = 'pendiente'",
            [$clienteId, $empresaId]
        );
        $saldos = Db::all(
            "SELECT NULL AS venta_id, s.saldo_id, s.numero AS numero_factura, CONCAT(s.fecha, ' 00:00:00') AS fecha, s.monto AS total, s.sucursal_id,
                    s.monto AS credito,
                    COALESCE((SELECT SUM(monto) FROM cobros_ventas WHERE saldo_id = s.saldo_id), 0) AS abonado
             FROM saldos_anteriores s
             WHERE s.cliente_id = ? AND s.empresa_id = ? AND s.estado = 'pendiente'",
            [$clienteId, $empresaId]
        );
        $filas = array_merge($saldos, $filas);
        foreach ($filas as &$f) {
            $f['pendiente'] = round((float) $f['credito'] - (float) $f['abonado'], 2);
        }
        unset($f);
        // Más antigua primero; a igual fecha, el saldo anterior antes que la factura
        usort($filas, fn ($a, $b) => [$a['fecha'], $a['venta_id'] === null ? 0 : 1, (int) $a['venta_id'], (int) $a['saldo_id']]
                                  <=> [$b['fecha'], $b['venta_id'] === null ? 0 : 1, (int) $b['venta_id'], (int) $b['saldo_id']]);
        return array_values(array_filter($filas, fn ($f) => $f['pendiente'] > 0.004));
    }

    /**
     * @param ?int $ventaId aplicar solo a esa factura; null = a las más antiguas primero
     * @param array $ctx empresa_id, sucursal_id y confirmar_repetido (el usuario confirmó que es otro pago)
     * @return array{cobro_id:int, numero:string, monto:float, aplicado:array, saldo:float}
     * @throws AbonoRepetido si hay un abono igual reciente y no se confirmó
     */
    public static function registrar(int $clienteId, float $monto, string $formaPago, ?string $referencia, ?string $notas, array $ctx, ?int $ventaId = null): array
    {
        $monto     = round($monto, 2);
        $formaPago = strtoupper(trim($formaPago));
        if ($monto <= 0) {
            throw new \RuntimeException('El monto del abono debe ser mayor que cero.');
        }
        if (!in_array($formaPago, self::FORMAS, true)) {
            throw new \RuntimeException('Forma de pago no válida.');
        }

        $cliente = Db::row("SELECT cliente_id, nombre, saldo_pendiente FROM clientes WHERE cliente_id = ? AND empresa_id = ? FOR UPDATE", [$clienteId, $ctx['empresa_id']]);
        if (!$cliente) {
            throw new \RuntimeException('Cliente no encontrado.');
        }

        // Ya con el cliente bloqueado (dos envíos simultáneos pasan de uno en uno): ¿se registró este
        // mismo abono hace un momento? cobros.fecha la pone MySQL, así que se compara con NOW().
        if (empty($ctx['confirmar_repetido'])) {
            $igual = Db::row(
                "SELECT numero, TIMESTAMPDIFF(MINUTE, fecha, NOW()) AS minutos FROM cobros
                 WHERE cliente_id = ? AND sucursal_id = ? AND forma_pago = ? AND ABS(monto - ?) < 0.005
                   AND fecha >= NOW() - INTERVAL " . self::MINUTOS_REPETIDO . " MINUTE
                 ORDER BY cobro_id DESC LIMIT 1",
                [$clienteId, $ctx['sucursal_id'], $formaPago, $monto]
            );
            if ($igual) {
                $hace = (int) $igual['minutos'] < 1 ? 'menos de 1 min' : (int) $igual['minutos'] . ' min';
                throw new AbonoRepetido('Ya hay un abono de $' . number_format($monto, 2) . " a este cliente registrado hace {$hace} ({$igual['numero']}). Si es otro pago distinto, confírmalo.");
            }
        }

        $pendientes = self::pendientes($clienteId, (int) $ctx['empresa_id']);
        if ($ventaId !== null) {
            $pendientes = array_values(array_filter($pendientes, fn ($p) => $p['venta_id'] !== null && (int) $p['venta_id'] === $ventaId));
            if (!$pendientes) {
                throw new \RuntimeException('Esa factura no tiene saldo pendiente.');
            }
        }
        $deuda = round(array_sum(array_column($pendientes, 'pendiente')), 2);
        if ($monto > $deuda + 0.004) {
            throw new \RuntimeException('El abono ($' . number_format($monto, 2) . ') es mayor que lo pendiente ($' . number_format($deuda, 2) . ').');
        }

        $datos = [
            'empresa_id'  => $ctx['empresa_id'],
            'sucursal_id' => $ctx['sucursal_id'],
            'cliente_id'  => $clienteId,
            'monto'       => $monto,
            'forma_pago'  => $formaPago,
            'referencia'  => $referencia !== null && trim($referencia) !== '' ? mb_substr(trim($referencia), 0, 100) : null,
            'notas'       => $notas !== null && trim($notas) !== '' ? trim($notas) : null,
            'usuario_id'  => Auth::id(),
            // El abono entra en la caja abierta de quien cobra (si tiene una)
            'caja_id'     => CajaService::abiertaId(isset($ctx['sucursal_id']) ? (int) $ctx['sucursal_id'] : null),
        ];
        $cobroId = Db::insert('cobros', $datos);
        // Un recibo anulado nunca se reutiliza: los cobros anulados se borran de la tabla y, según la
        // versión de MySQL, al reiniciar el servidor el contador puede volver atrás.
        $piso = (int) Db::value("SELECT COALESCE(MAX(cobro_id), 0) FROM cobros_anulados");
        if ($cobroId <= $piso) {
            Db::query("DELETE FROM cobros WHERE cobro_id = ?", [$cobroId]);
            $cobroId = Db::insert('cobros', ['cobro_id' => $piso + 1] + $datos);
        }
        $numero = 'REC-' . str_pad((string) $cobroId, 6, '0', STR_PAD_LEFT);
        Db::update('cobros', ['numero' => $numero], ['cobro_id' => $cobroId]);

        $restante = $monto;
        $aplicado = [];
        foreach ($pendientes as $p) {
            if ($restante <= 0.004) break;
            $parte = round(min($restante, (float) $p['pendiente']), 2);
            $esSaldo = $p['venta_id'] === null;
            Db::insert('cobros_ventas', [
                'cobro_id' => $cobroId,
                'venta_id' => $esSaldo ? null : $p['venta_id'],
                'saldo_id' => $esSaldo ? $p['saldo_id'] : null,
                'monto'    => $parte,
            ]);
            $restante -= $parte;
            $liquidada = $parte >= (float) $p['pendiente'] - 0.004;
            if ($liquidada) {
                $esSaldo
                    ? Db::update('saldos_anteriores', ['estado' => 'pagada'], ['saldo_id' => $p['saldo_id']])
                    : Db::update('ventas', ['estado' => 'pagada'], ['venta_id' => $p['venta_id']]);
            }
            $aplicado[] = [
                'venta_id' => $esSaldo ? null : (int) $p['venta_id'], 'saldo_id' => $esSaldo ? (int) $p['saldo_id'] : null,
                'numero_factura' => $p['numero_factura'], 'monto' => $parte, 'liquidada' => $liquidada,
            ];
        }

        Db::query("UPDATE clientes SET saldo_pendiente = GREATEST(0, saldo_pendiente - ?) WHERE cliente_id = ?", [$monto, $clienteId]);
        $saldo = (float) Db::value("SELECT saldo_pendiente FROM clientes WHERE cliente_id = ?", [$clienteId]);

        return ['cobro_id' => $cobroId, 'numero' => $numero, 'monto' => $monto, 'aplicado' => $aplicado, 'saldo' => $saldo];
    }

    /** Cliente de un cobro (vigente o anulado). Se lee antes de abrir la transacción de anular(). */
    public static function clienteDeCobro(int $cobroId): ?int
    {
        return ((int) Db::value(
            "SELECT cliente_id FROM cobros WHERE cobro_id = ? UNION ALL SELECT cliente_id FROM cobros_anulados WHERE cobro_id = ? LIMIT 1",
            [$cobroId, $cobroId]
        )) ?: null;
    }

    /** Motivo elegido en pantalla: uno de los rápidos, o el texto escrito si se eligió "Otro". */
    public static function motivoAnulacion(mixed $motivo, mixed $otro): string
    {
        $motivo = trim((string) $motivo);
        return $motivo === 'Otro' ? trim((string) $otro) : $motivo;
    }

    /**
     * Anula un abono: lo copia a cobros_anulados, borra sus filas y devuelve la deuda a las facturas y
     * saldos anteriores donde estaba aplicado. El llamador abre y cierra la transacción.
     *
     * @param array $ctx empresa_id, sucursales (ids a los que el usuario tiene acceso) y cliente_id
     *                   (clienteDeCobro(), leído antes de abrir la transacción)
     * @return array{cobro_id:int, numero:string, monto:float, cliente_id:int, saldo_antes:float, saldo:float}
     */
    public static function anular(int $cobroId, string $motivo, array $ctx): array
    {
        $motivo = mb_substr(trim($motivo), 0, 255);
        if (mb_strlen($motivo) < 3) {
            throw new \RuntimeException('Escribe el motivo de la anulación.');
        }

        // Mismo orden de bloqueo que registrar(): primero el cliente, después el cobro
        $clienteId = array_key_exists('cliente_id', $ctx) ? $ctx['cliente_id'] : self::clienteDeCobro($cobroId);
        $cliente   = $clienteId
            ? Db::row("SELECT cliente_id, saldo_pendiente FROM clientes WHERE cliente_id = ? AND empresa_id = ? FOR UPDATE", [$clienteId, $ctx['empresa_id']])
            : null;
        $c = Db::row("SELECT * FROM cobros WHERE cobro_id = ? AND empresa_id = ? FOR UPDATE", [$cobroId, $ctx['empresa_id']]);
        if (!$c) {
            if (Db::value("SELECT id FROM cobros_anulados WHERE cobro_id = ? AND empresa_id = ?", [$cobroId, $ctx['empresa_id']])) {
                throw new \RuntimeException('Este abono ya fue anulado.');
            }
            throw new \RuntimeException('Abono no encontrado.');
        }
        if (!$cliente || (int) $c['cliente_id'] !== (int) $clienteId) {
            throw new \RuntimeException('Cliente del abono no encontrado.');
        }
        if (!in_array((int) $c['sucursal_id'], array_map('intval', $ctx['sucursales']), true)) {
            throw new \RuntimeException('No tienes acceso a la tienda donde se registró este abono.');
        }

        $filas = Db::all(
            "SELECT cv.venta_id, cv.saldo_id, cv.monto, COALESCE(v.numero_factura, s.numero) AS numero
             FROM cobros_ventas cv
             LEFT JOIN ventas v ON v.venta_id = cv.venta_id
             LEFT JOIN saldos_anteriores s ON s.saldo_id = cv.saldo_id
             WHERE cv.cobro_id = ? ORDER BY cv.id FOR UPDATE",
            [$cobroId]
        );
        $monto    = round((float) $c['monto'], 2);
        $aplicado = round(array_sum(array_map(fn ($f) => (float) $f['monto'], $filas)), 2);
        if ($aplicado < $monto - 0.004) {
            throw new \RuntimeException("No se puede anular {$c['numero']}: parte de ese abono (\$" . number_format($monto - $aplicado, 2)
                . ') ya se le devolvió al cliente por una devolución de producto.');
        }

        $ahora = date('Y-m-d H:i:s');
        Db::insert('cobros_anulados', [
            'cobro_id'    => $cobroId,
            'numero'      => $c['numero'],
            'empresa_id'  => $c['empresa_id'],
            'sucursal_id' => $c['sucursal_id'],
            'cliente_id'  => $c['cliente_id'],
            'monto'       => $monto,
            'forma_pago'  => $c['forma_pago'],
            'referencia'  => $c['referencia'],
            'comprobante' => $c['comprobante'],
            'notas'       => $c['notas'],
            'usuario_id'  => $c['usuario_id'],
            'caja_id'     => $c['caja_id'],
            'fecha'       => $c['fecha'],
            'aplicado'    => json_encode(array_map(fn ($f) => [
                'venta_id' => $f['venta_id'] === null ? null : (int) $f['venta_id'],
                'saldo_id' => $f['saldo_id'] === null ? null : (int) $f['saldo_id'],
                'numero'   => $f['numero'],
                'monto'    => round((float) $f['monto'], 2),
            ], $filas), JSON_UNESCAPED_UNICODE),
            'motivo'      => $motivo,
            'anulado_por' => Auth::id(),
            'anulado_en'  => $ahora,
        ]);

        if ($c['caja_id']) {
            CajaService::descontarAbonoAnulado((int) $c['caja_id'], (string) $c['forma_pago'], $monto,
                "Abono {$c['numero']} (\$" . number_format($monto, 2) . ') anulado el ' . date('d/m/Y') . ": {$motivo}");
        }

        Db::query("DELETE FROM cobros_ventas WHERE cobro_id = ?", [$cobroId]);
        Db::query("DELETE FROM cobros WHERE cobro_id = ?", [$cobroId]);

        // Lo que quedó debiendo vuelve a 'pendiente' (las anuladas no se tocan)
        foreach ($filas as $f) {
            if ($f['venta_id'] !== null) {
                Db::query(
                    "UPDATE ventas SET estado = 'pendiente' WHERE venta_id = ? AND estado = 'pagada'
                     AND (SELECT COALESCE(SUM(monto), 0) FROM ventas_pagos WHERE venta_id = ? AND forma_pago = 'CREDITO')
                       - (SELECT COALESCE(SUM(monto), 0) FROM cobros_ventas WHERE venta_id = ?) > 0.004",
                    [$f['venta_id'], $f['venta_id'], $f['venta_id']]
                );
            } else {
                Db::query(
                    "UPDATE saldos_anteriores SET estado = 'pendiente' WHERE saldo_id = ? AND estado = 'pagada'
                     AND monto - (SELECT COALESCE(SUM(monto), 0) FROM cobros_ventas WHERE saldo_id = ?) > 0.004",
                    [$f['saldo_id'], $f['saldo_id']]
                );
            }
        }

        Db::query("UPDATE clientes SET saldo_pendiente = saldo_pendiente + ? WHERE cliente_id = ?", [$aplicado, $clienteId]);
        $antes = round((float) $cliente['saldo_pendiente'], 2);
        $saldo = round((float) Db::value("SELECT saldo_pendiente FROM clientes WHERE cliente_id = ?", [$clienteId]), 2);

        AuditService::log('ventas.anular_cobro',
            "Abono {$c['numero']} anulado: \$" . number_format($monto, 2) . " {$c['forma_pago']}. Motivo: {$motivo}. Saldo \$"
            . number_format($antes, 2) . ' → $' . number_format($saldo, 2),
            (int) $clienteId, 'cliente',
            ['cobro_id' => $cobroId, 'numero' => $c['numero'], 'monto' => $monto, 'forma_pago' => $c['forma_pago'],
             'motivo' => $motivo, 'saldo_antes' => $antes, 'saldo_despues' => $saldo],
            (int) $ctx['empresa_id']);

        return ['cobro_id' => $cobroId, 'numero' => (string) $c['numero'], 'monto' => $monto,
            'cliente_id' => (int) $clienteId, 'saldo_antes' => $antes, 'saldo' => $saldo];
    }

    /** Lo ya abonado a una factura (para impedir anularla con cobros aplicados). */
    public static function abonado(int $ventaId): float
    {
        return (float) Db::value("SELECT COALESCE(SUM(monto), 0) FROM cobros_ventas WHERE venta_id = ?", [$ventaId]);
    }
}
