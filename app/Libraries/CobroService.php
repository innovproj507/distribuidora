<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Abonos de clientes a ventas a crédito (parciales o totales). El llamador abre y cierra la transacción.
 *
 * Pendiente de una factura = su monto a crédito (ventas_pagos CREDITO) − lo aplicado en cobros_ventas.
 * El saldo del cliente (clientes.saldo_pendiente) baja con cada abono; la factura pasa a 'pagada' al llegar a 0.
 *
 * Saldo a favor: lo que un cobro trae de más queda en cobros.a_favor (favor del cliente = su suma). Gastarlo es
 * una deuda CREDITO normal más filas en cobros_ventas con de_favor = 1; el dinero entró en caja el día del
 * depósito, así que gastarlo no la toca. Un cliente no tiene a la vez deuda y saldo a favor: todo lo que crea
 * deuda o libera favor termina en aplicarFavor().
 */
final class CobroService
{
    public const FORMAS = ['EFECTIVO', 'YAPPY', 'TARJETA', 'TRANSFERENCIA', 'CHEQUE'];

    /** Cobros que no son dinero recibido hoy (formas internas): nunca se aceptan desde las pantallas. */
    public const SIN_DINERO = ['DEVOLUCION', 'SALDO INICIAL', 'PAGO GUARDADO'];

    /** Formas en que se le puede devolver al cliente su saldo a favor. */
    public const FORMAS_DEVOLVER = ['EFECTIVO', 'YAPPY', 'TRANSFERENCIA'];

    public const ETIQUETAS = [
        'EFECTIVO' => 'Efectivo', 'YAPPY' => 'Yappy', 'TRANSFERENCIA' => 'Transferencia', 'TARJETA' => 'Tarjeta', 'CHEQUE' => 'Cheque',
        'CREDITO' => 'Crédito', 'SALDO_FAVOR' => 'Saldo a favor',
        'DEVOLUCION' => 'Devolución de producto', 'SALDO INICIAL' => 'Saldo a favor inicial',
        'PAGO GUARDADO' => 'Pago guardado (trabajo)',
    ];

    public static function etiqueta(string $forma): string
    {
        return self::ETIQUETAS[strtoupper($forma)] ?? $forma;
    }

    /** Condición SQL para las consultas que suman dinero recibido. */
    public static function sqlConDinero(string $columna = 'forma_pago'): string
    {
        return $columna . " NOT IN ('" . implode("', '", self::SIN_DINERO) . "')";
    }

    /** Subconsulta SQL con el saldo a favor del cliente de la fila ($alias = alias de la tabla clientes). */
    public static function sqlFavor(string $alias = 'clientes'): string
    {
        return "(SELECT COALESCE(SUM(a_favor), 0) FROM cobros WHERE cobros.cliente_id = {$alias}.cliente_id AND cobros.empresa_id = {$alias}.empresa_id)";
    }

    public static function favor(int $clienteId, int $empresaId): float
    {
        return round((float) Db::value("SELECT COALESCE(SUM(a_favor), 0) FROM cobros WHERE cliente_id = ? AND empresa_id = ?", [$clienteId, $empresaId]), 2);
    }

    /**
     * Clientes para las pantallas de cobro (depositar a cualquiera y lista "con saldo a favor"): los activos
     * más los inactivos que aún tengan saldo a favor, por nombre.
     */
    public static function clientesConSaldos(int $empresaId): array
    {
        return Db::all(
            "SELECT * FROM (
                SELECT c.cliente_id, c.codigo, c.nombre, c.ruc, c.telefono, c.estado, c.limite_credito, c.saldo_pendiente, " . self::sqlFavor('c') . " AS favor
                FROM clientes c WHERE c.empresa_id = ?
             ) t WHERE estado = 'activo' OR favor > 0 ORDER BY nombre",
            [$empresaId]
        );
    }

    /** Parte de una factura que se pagó con saldo a favor. */
    public static function favorUsado(int $ventaId): float
    {
        return round((float) Db::value("SELECT COALESCE(SUM(monto), 0) FROM cobros_ventas WHERE venta_id = ? AND de_favor = 1", [$ventaId]), 2);
    }

    /**
     * Pagos de una venta como se muestran: la parte de la línea CREDITO pagada con saldo a favor sale como
     * SALDO_FAVOR y CREDITO queda solo con lo fiado de verdad (si es 0, no sale).
     */
    public static function pagosConFavor(array $pagos, float $usado): array
    {
        if ($usado <= 0.004) {
            return $pagos;
        }
        $salida = [];
        $resto  = $usado;
        foreach ($pagos as $p) {
            if (strtoupper((string) $p['forma_pago']) === 'CREDITO') {
                $parte      = round(min($resto, (float) $p['monto']), 2);
                $resto      = round($resto - $parte, 2);
                $p['monto'] = round((float) $p['monto'] - $parte, 2);
                if ($p['monto'] <= 0.004) continue;
            }
            $salida[] = $p;
        }
        $salida[] = ['forma_pago' => 'SALDO_FAVOR', 'monto' => $usado, 'referencia' => null];
        return $salida;
    }

    /**
     * Gasta el saldo a favor en las deudas pendientes (o solo en esa factura): cobros más antiguos primero.
     * Supone al cliente ya bloqueado dentro de la transacción.
     *
     * @return array<int, array{numero_factura: string, venta_id: ?int, saldo_id: ?int, monto: float}>
     */
    public static function aplicarFavor(int $clienteId, int $empresaId, ?int $ventaId = null): array
    {
        $cobros = Db::all(
            "SELECT cobro_id, a_favor FROM cobros WHERE cliente_id = ? AND empresa_id = ? AND a_favor > 0 ORDER BY fecha, cobro_id FOR UPDATE",
            [$clienteId, $empresaId]
        );
        if (!$cobros) {
            return [];
        }
        $pendientes = self::pendientes($clienteId, $empresaId);
        if ($ventaId !== null) {
            $pendientes = array_filter($pendientes, fn ($p) => $p['venta_id'] !== null && (int) $p['venta_id'] === $ventaId);
        }

        $aplicado = [];
        $total    = 0.0;
        $i        = 0;
        foreach ($pendientes as $p) {
            $esSaldo = $p['venta_id'] === null;
            $columna = $esSaldo ? 'saldo_id' : 'venta_id';
            $destino = (int) $p[$columna];
            $falta   = round((float) $p['pendiente'], 2);
            $usado   = 0.0;
            while ($falta > 0.004 && isset($cobros[$i])) {
                $cobroId = (int) $cobros[$i]['cobro_id'];
                $parte   = round(min($falta, (float) $cobros[$i]['a_favor']), 2);
                $ya      = Db::value("SELECT id FROM cobros_ventas WHERE cobro_id = ? AND {$columna} = ? AND de_favor = 1 LIMIT 1", [$cobroId, $destino]);
                $ya
                    ? Db::query("UPDATE cobros_ventas SET monto = monto + ? WHERE id = ?", [$parte, $ya])
                    : Db::insert('cobros_ventas', ['cobro_id' => $cobroId, $columna => $destino, 'monto' => $parte, 'de_favor' => 1]);
                Db::query("UPDATE cobros SET a_favor = a_favor - ? WHERE cobro_id = ?", [$parte, $cobroId]);
                $cobros[$i]['a_favor'] = round((float) $cobros[$i]['a_favor'] - $parte, 2);
                if ($cobros[$i]['a_favor'] <= 0.004) $i++;
                $falta = round($falta - $parte, 2);
                $usado = round($usado + $parte, 2);
            }
            if ($usado <= 0) break;
            if ($falta <= 0.004) {
                $esSaldo
                    ? Db::update('saldos_anteriores', ['estado' => 'pagada'], ['saldo_id' => $destino])
                    : Db::update('ventas', ['estado' => 'pagada'], ['venta_id' => $destino]);
            }
            $total      = round($total + $usado, 2);
            $aplicado[] = [
                'numero_factura' => (string) $p['numero_factura'], 'venta_id' => $esSaldo ? null : $destino,
                'saldo_id' => $esSaldo ? $destino : null, 'monto' => $usado,
            ];
        }
        if ($total > 0) {
            Db::query("UPDATE clientes SET saldo_pendiente = GREATEST(0, saldo_pendiente - ?) WHERE cliente_id = ?", [$total, $clienteId]);
        }
        return $aplicado;
    }

    /**
     * Deshace lo que una factura o un saldo anterior tomó del saldo a favor: vuelve a a_favor de su cobro y la
     * deuda queda pendiente otra vez. Supone al cliente ya bloqueado.
     *
     * @param 'venta_id'|'saldo_id' $columna
     */
    public static function liberarFavor(string $columna, int $id, int $clienteId): float
    {
        if (!in_array($columna, ['venta_id', 'saldo_id'], true)) {
            throw new \InvalidArgumentException('Columna no válida.');
        }
        $total = 0.0;
        foreach (Db::all("SELECT id, cobro_id, monto FROM cobros_ventas WHERE {$columna} = ? AND de_favor = 1 FOR UPDATE", [$id]) as $f) {
            Db::query("UPDATE cobros SET a_favor = a_favor + ? WHERE cobro_id = ?", [$f['monto'], $f['cobro_id']]);
            Db::query("DELETE FROM cobros_ventas WHERE id = ?", [$f['id']]);
            $total = round($total + (float) $f['monto'], 2);
        }
        if ($total > 0) {
            $tabla = $columna === 'venta_id' ? 'ventas' : 'saldos_anteriores';
            Db::query("UPDATE {$tabla} SET estado = 'pendiente' WHERE {$columna} = ? AND estado = 'pagada'", [$id]);
            Db::query("UPDATE clientes SET saldo_pendiente = saldo_pendiente + ? WHERE cliente_id = ?", [$total, $clienteId]);
        }
        return $total;
    }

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
     * @param array $ctx empresa_id, sucursal_id, confirmar_repetido (el usuario confirmó que es otro pago),
     *                   permitir_favor (lo que sobre de la deuda queda como saldo a favor) y sin_dinero (uso
     *                   interno, forma de SIN_DINERO: no entra a caja ni se aplica; todo queda a favor y el
     *                   llamador decide si llama a aplicarFavor())
     * @return array{cobro_id:int, numero:string, monto:float, aplicado:array, saldo:float, a_favor:float, favor:float}
     * @throws AbonoRepetido si hay un abono igual reciente y no se confirmó
     * @throws SaldoAFavor si el monto pasa de la deuda (sin factura elegida) y no se permitió dejar a favor
     */
    public static function registrar(int $clienteId, float $monto, string $formaPago, ?string $referencia, ?string $notas, array $ctx, ?int $ventaId = null): array
    {
        $monto     = round($monto, 2);
        $formaPago = strtoupper(trim($formaPago));
        if ($monto <= 0) {
            throw new \RuntimeException('El monto del abono debe ser mayor que cero.');
        }
        $sinDinero = isset($ctx['sin_dinero']) ? strtoupper((string) $ctx['sin_dinero']) : null;
        if ($sinDinero !== null) {
            if (!in_array($sinDinero, self::SIN_DINERO, true)) {
                throw new \RuntimeException('Forma de pago no válida.');
            }
            [$formaPago, $ventaId] = [$sinDinero, null];
        } elseif (!in_array($formaPago, self::FORMAS, true)) {
            throw new \RuntimeException('Forma de pago no válida.');
        }

        $cliente = Db::row("SELECT cliente_id, nombre, saldo_pendiente FROM clientes WHERE cliente_id = ? AND empresa_id = ? FOR UPDATE", [$clienteId, $ctx['empresa_id']]);
        if (!$cliente) {
            throw new \RuntimeException('Cliente no encontrado.');
        }

        // Ya con el cliente bloqueado (dos envíos simultáneos pasan de uno en uno): ¿se registró este
        // mismo abono hace un momento? cobros.fecha la pone MySQL, así que se compara con NOW().
        if ($sinDinero === null && empty($ctx['confirmar_repetido'])) {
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

        $pendientes = $sinDinero !== null ? [] : self::pendientes($clienteId, (int) $ctx['empresa_id']);
        if ($ventaId !== null) {
            $pendientes = array_values(array_filter($pendientes, fn ($p) => $p['venta_id'] !== null && (int) $p['venta_id'] === $ventaId));
            if (!$pendientes) {
                throw new \RuntimeException('Esa factura no tiene saldo pendiente.');
            }
        }
        $deuda = round(array_sum(array_column($pendientes, 'pendiente')), 2);
        $sobra = round(max(0, $monto - $deuda), 2);
        if ($sobra > 0.004) {
            $texto = 'El abono ($' . number_format($monto, 2) . ') es mayor que lo pendiente ($' . number_format($deuda, 2) . ').';
            if ($ventaId !== null) {
                throw new \RuntimeException($texto . ' Para dejar saldo a favor usa «Abono a la cuenta».');
            }
            if ($sinDinero === null && empty($ctx['permitir_favor'])) {
                throw new SaldoAFavor($texto . ' Quedarían $' . number_format($sobra, 2) . ' a favor del cliente.', $sobra);
            }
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
            'caja_id'     => $sinDinero !== null ? null : CajaService::abiertaId(isset($ctx['sucursal_id']) ? (int) $ctx['sucursal_id'] : null),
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

        // El saldo baja por lo aplicado; lo que no encontró deuda queda a favor en este mismo cobro
        $enDeudas = round(array_sum(array_column($aplicado, 'monto')), 2);
        $aFavor   = round($monto - $enDeudas, 2);
        if ($aFavor > 0.004) {
            Db::update('cobros', ['a_favor' => $aFavor], ['cobro_id' => $cobroId]);
        } else {
            $aFavor = 0.0;
        }
        Db::query("UPDATE clientes SET saldo_pendiente = GREATEST(0, saldo_pendiente - ?) WHERE cliente_id = ?", [$enDeudas, $clienteId]);
        $saldo = (float) Db::value("SELECT saldo_pendiente FROM clientes WHERE cliente_id = ?", [$clienteId]);

        return ['cobro_id' => $cobroId, 'numero' => $numero, 'monto' => $monto, 'aplicado' => $aplicado, 'saldo' => $saldo,
            'a_favor' => $aFavor, 'favor' => self::favor($clienteId, (int) $ctx['empresa_id'])];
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
     *                   (clienteDeCobro(), leído antes de abrir la transacción). desde_gasto = true solo
     *                   cuando lo pide GastoService::anular (un 'PAGO GUARDADO' no se anula suelto)
     * @return array{cobro_id:int, numero:string, monto:float, cliente_id:int, saldo_antes:float, saldo:float, favor:float}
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
            "SELECT cv.venta_id, cv.saldo_id, cv.monto, cv.de_favor, COALESCE(v.numero_factura, s.numero) AS numero
             FROM cobros_ventas cv
             LEFT JOIN ventas v ON v.venta_id = cv.venta_id
             LEFT JOIN saldos_anteriores s ON s.saldo_id = cv.saldo_id
             WHERE cv.cobro_id = ? ORDER BY cv.id FOR UPDATE",
            [$cobroId]
        );
        $monto    = round((float) $c['monto'], 2);
        $aplicado = round(array_sum(array_map(fn ($f) => (float) $f['monto'], $filas)), 2);
        $aFavor   = round((float) $c['a_favor'], 2);
        if ($c['forma_pago'] === 'PAGO GUARDADO' && ($ctx['desde_gasto'] ?? false) !== true) {
            $gasto = (int) Db::value("SELECT gasto_id FROM gastos WHERE cobro_id = ? LIMIT 1", [$cobroId]);
            throw new \RuntimeException("No se puede anular {$c['numero']}: es el pago guardado de un trabajo; anula el gasto"
                . ($gasto ? ' ' . GastoService::numero($gasto) : '') . '.');
        }
        if ($c['forma_pago'] === 'DEVOLUCION') {
            throw new \RuntimeException("No se puede anular {$c['numero']}: es el saldo a favor que dejó una devolución de producto.");
        }
        if ((float) $c['favor_devuelto'] > 0.004) {
            throw new \RuntimeException("No se puede anular {$c['numero']}: ya se le devolvió \$" . number_format((float) $c['favor_devuelto'], 2) . ' de ese saldo a favor al cliente.');
        }
        $usadoEn = array_unique(array_column(array_filter($filas, fn ($f) => (int) $f['de_favor'] === 1), 'numero'));
        if ($usadoEn) {
            throw new \RuntimeException("No se puede anular {$c['numero']}: parte de este depósito ya se usó en " . implode(', ', $usadoEn) . '.');
        }
        if ($aplicado + $aFavor < $monto - 0.004) {
            throw new \RuntimeException("No se puede anular {$c['numero']}: parte de ese abono (\$" . number_format($monto - $aplicado - $aFavor, 2)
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
            'aplicado'    => json_encode(array_merge(array_map(fn ($f) => [
                'venta_id' => $f['venta_id'] === null ? null : (int) $f['venta_id'],
                'saldo_id' => $f['saldo_id'] === null ? null : (int) $f['saldo_id'],
                'numero'   => $f['numero'],
                'monto'    => round((float) $f['monto'], 2),
            ], $filas), $aFavor > 0.004 ? [['venta_id' => null, 'saldo_id' => null, 'numero' => 'Saldo a favor', 'monto' => $aFavor]] : []), JSON_UNESCAPED_UNICODE),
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
        // Si el cliente tiene otro saldo a favor, cubre lo que acaba de volver a deber
        self::aplicarFavor((int) $clienteId, (int) $ctx['empresa_id']);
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
            'cliente_id' => (int) $clienteId, 'saldo_antes' => $antes, 'saldo' => $saldo, 'favor' => self::favor((int) $clienteId, (int) $ctx['empresa_id'])];
    }

    /**
     * Devuelve al cliente (todo o parte) de su saldo a favor. EFECTIVO sale de la caja abierta de quien
     * devuelve; YAPPY / TRANSFERENCIA solo se registran. El llamador abre y cierra la transacción.
     *
     * @param array $ctx empresa_id, sucursal_id, fuera_caja (EFECTIVO que no sale de ninguna caja)
     * @return array{id:int, monto:float, forma_pago:string, favor:float}
     */
    public static function devolverFavor(int $clienteId, float $monto, string $forma, string $motivo, array $ctx): array
    {
        $monto  = round($monto, 2);
        $forma  = strtoupper(trim($forma));
        $motivo = mb_substr(trim($motivo), 0, 255);
        if ($monto <= 0) {
            throw new \RuntimeException('El monto debe ser mayor que cero.');
        }
        if (!in_array($forma, self::FORMAS_DEVOLVER, true)) {
            throw new \RuntimeException('Elige cómo se le devuelve el dinero al cliente.');
        }
        if (mb_strlen($motivo) < 3) {
            throw new \RuntimeException('Escribe el motivo de la devolución.');
        }
        $cliente = Db::row("SELECT cliente_id, nombre FROM clientes WHERE cliente_id = ? AND empresa_id = ? FOR UPDATE", [$clienteId, $ctx['empresa_id']]);
        if (!$cliente) {
            throw new \RuntimeException('Cliente no encontrado.');
        }
        $cobros = Db::all(
            "SELECT cobro_id, numero, a_favor FROM cobros WHERE cliente_id = ? AND empresa_id = ? AND a_favor > 0 ORDER BY fecha, cobro_id FOR UPDATE",
            [$clienteId, $ctx['empresa_id']]
        );
        $favor = round(array_sum(array_map(fn ($c) => (float) $c['a_favor'], $cobros)), 2);
        if ($monto > $favor + 0.004) {
            throw new \RuntimeException('El cliente solo tiene $' . number_format($favor, 2) . ' a favor.');
        }

        $cajaId = null;
        $fueraCaja = $forma === 'EFECTIVO' && ($ctx['fuera_caja'] ?? false) === true;
        if ($forma === 'EFECTIVO' && !$fueraCaja) {
            $cajaId = CajaService::abiertaId((int) $ctx['sucursal_id']);
            if (!$cajaId) {
                throw new \RuntimeException('Para devolver efectivo abre tu caja primero (o devuélvelo por Yappy / transferencia).');
            }
            CajaService::movimiento($cajaId, 'salida', $monto, "Devolución de saldo a favor a {$cliente['nombre']}");
        }

        $resta   = $monto;
        $detalle = [];
        foreach ($cobros as $c) {
            if ($resta <= 0.004) break;
            $parte = round(min($resta, (float) $c['a_favor']), 2);
            Db::query("UPDATE cobros SET a_favor = a_favor - ?, favor_devuelto = favor_devuelto + ? WHERE cobro_id = ?", [$parte, $parte, $c['cobro_id']]);
            $detalle[] = ['cobro_id' => (int) $c['cobro_id'], 'numero' => $c['numero'], 'monto' => $parte];
            $resta = round($resta - $parte, 2);
        }
        $id = Db::insert('favor_devoluciones', [
            'empresa_id' => $ctx['empresa_id'], 'sucursal_id' => $ctx['sucursal_id'], 'cliente_id' => $clienteId,
            'monto' => $monto, 'forma_pago' => $forma, 'motivo' => $motivo, 'detalle' => json_encode($detalle, JSON_UNESCAPED_UNICODE),
            'usuario_id' => Auth::id(), 'caja_id' => $cajaId, 'fecha' => date('Y-m-d H:i:s'),
        ]);
        $queda = self::favor($clienteId, (int) $ctx['empresa_id']);
        AuditService::log('clientes.devolver_favor',
            'Saldo a favor devuelto a ' . $cliente['nombre'] . ': $' . number_format($monto, 2) . " {$forma}" . ($fueraCaja ? ' (fuera de la caja)' : '') . ". Motivo: {$motivo}. Queda \$" . number_format($queda, 2),
            $clienteId, 'cliente', ['id' => $id, 'monto' => $monto, 'forma_pago' => $forma, 'motivo' => $motivo, 'cobros' => $detalle],
            (int) $ctx['empresa_id']);

        return ['id' => $id, 'monto' => $monto, 'forma_pago' => $forma, 'favor' => $queda];
    }

    /** Lo ya abonado a una factura; $soloNormales deja fuera lo pagado con saldo a favor (no impide anular). */
    public static function abonado(int $ventaId, bool $soloNormales = false): float
    {
        return (float) Db::value(
            "SELECT COALESCE(SUM(monto), 0) FROM cobros_ventas WHERE venta_id = ?" . ($soloNormales ? ' AND de_favor = 0' : ''),
            [$ventaId]
        );
    }
}
