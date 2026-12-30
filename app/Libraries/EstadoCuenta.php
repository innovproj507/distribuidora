<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Estado de cuenta de un cliente en texto para WhatsApp (negritas con *…*): facturas y saldos
 * anteriores pendientes, últimos pagos, total y crédito disponible. Lo usan la web y el celular
 * (GET /m/api/cliente/{id}/estado-cuenta) para que el mensaje sea siempre el mismo.
 */
final class EstadoCuenta
{
    /** @return array{texto: string, telefono: string, url: string, saldo: float, favor: float} */
    public static function whatsapp(int $clienteId, int $empresaId, int $sucursalId): array
    {
        $c = Db::row("SELECT cliente_id, codigo, nombre, telefono, saldo_pendiente, limite_credito FROM clientes WHERE cliente_id = ? AND empresa_id = ?", [$clienteId, $empresaId]);
        if (!$c) throw new \RuntimeException('Cliente no encontrado.');
        $empresa  = Db::row("SELECT nombre_comercial, razon_social FROM companies WHERE empresa_id = ?", [$empresaId]) ?? [];
        $tienda   = Db::row("SELECT nombre, telefono FROM branches WHERE sucursal_id = ?", [$sucursalId]) ?? [];
        $pend     = CobroService::pendientes($clienteId, $empresaId);
        $pagos    = Db::all("SELECT numero, fecha, forma_pago, monto FROM cobros WHERE cliente_id = ? AND empresa_id = ? ORDER BY fecha DESC, cobro_id DESC LIMIT 3", [$clienteId, $empresaId]);
        $total    = round(array_sum(array_map(fn ($p) => (float) $p['pendiente'], $pend)), 2);
        $limite   = (float) $c['limite_credito'];
        $favor    = CobroService::favor($clienteId, $empresaId);

        $dinero = fn (float $n): string => '$' . number_format($n, 2);
        $fecha  = fn (?string $f): string => $f ? date('d/m/Y', strtotime($f)) : '';
        $linea  = '━━━━━━━━━━━━━━━━';

        $l   = [];
        $l[] = '*' . mb_strtoupper((string) ($empresa['nombre_comercial'] ?? $empresa['razon_social'] ?? 'Inversiones Arango'), 'UTF-8') . '*';
        // Solo el primer teléfono de la tienda (algunas tienen varios en el mismo campo)
        $telTienda = trim((string) (preg_split('/[\/,;\n]| y |\s{2,}/u', trim((string) ($tienda['telefono'] ?? '')))[0] ?? ''));
        $l[] = trim(($tienda['nombre'] ?? '') . ($telTienda !== '' ? ' · Tel. ' . $telTienda : ''));
        $l[] = $linea;
        $l[] = '*ESTADO DE CUENTA*';
        $l[] = 'Cliente: ' . $c['nombre'] . ($c['codigo'] ? ' (' . $c['codigo'] . ')' : '');
        $l[] = 'Fecha: ' . date('d/m/Y');
        $l[] = '';

        if ($pend) {
            $l[] = '*Facturas pendientes*';
            foreach ($pend as $p) {
                $abonado = (float) ($p['abonado'] ?? 0);
                $l[] = '• ' . $fecha($p['fecha'] ?? null) . ' · ' . $p['numero_factura']
                    . ($p['venta_id'] === null ? ' (saldo anterior)' : '')
                    . ' · *' . $dinero((float) $p['pendiente']) . '*'
                    . ($abonado > 0 ? ' _(abonado ' . $dinero($abonado) . ')_' : '');
            }
            $l[] = '';
        }
        if ($pagos) {
            $l[] = '*Últimos pagos recibidos*';
            foreach ($pagos as $p) {
                $l[] = '• ' . $fecha($p['fecha']) . ' · ' . $p['numero'] . ' · ' . CobroService::etiqueta((string) $p['forma_pago']) . ' · ' . $dinero((float) $p['monto']);
            }
            $l[] = '';
        }

        $l[] = $linea;
        if ($total > 0.004) {
            $l[] = '*TOTAL PENDIENTE: ' . $dinero($total) . '*';
            if ($limite > 0) {
                $l[] = 'Límite de crédito: ' . $dinero($limite) . ' · Disponible: ' . $dinero(max(0, $limite - $total));
            }
            $l[] = '';
            $l[] = 'Puede realizar su abono en nuestra tienda en efectivo, por Yappy o transferencia. Si ya realizó el pago, por favor envíenos el comprobante y disculpe la molestia.';
        } else {
            $l[] = '*Su cuenta está al día.* No tiene saldo pendiente.';
        }
        if ($favor > 0.004) {
            $l[] = '*SALDO A FAVOR: ' . $dinero($favor) . '*';
        }
        $l[] = '';
        // Enlace al estado de cuenta completo (todas las facturas y todos los abonos)
        $l[] = '📄 *Vea su estado de cuenta completo aquí:*';
        $l[] = self::crearEnlace($clienteId, $empresaId);
        $l[] = '_Enlace personal, válido por ' . self::DIAS_ENLACE . ' días._';
        $l[] = '';
        $l[] = '¡Gracias por su preferencia!';

        $texto    = implode("\n", $l);
        $telefono = self::telefonoWhatsapp((string) $c['telefono']);
        return [
            'texto'    => $texto,
            'telefono' => $telefono,
            // Sin teléfono válido WhatsApp abre para elegir el contacto
            'url'      => 'https://wa.me/' . $telefono . '?text=' . rawurlencode($texto),
            'saldo'    => $total,
            'favor'    => $favor,
        ];
    }

    /**
     * El cuaderno del cliente (pestaña "Estado de cuenta" de la web): cargos (saldos anteriores y la
     * parte a crédito de cada factura, ya neta de devoluciones) y abonos (cada cobro completo), del más
     * antiguo al más nuevo y con saldo corrido. Consolidado entre tiendas y sin costos. Un saldo corrido
     * negativo es saldo a favor del cliente; saldo_cliente = lo que debe − lo que tiene a favor.
     *
     * @return array{filas: array, cargos: float, abonos: float, saldo: float, saldo_cliente: float, diferencia: float, favor: float}
     */
    public static function cuaderno(int $clienteId, int $empresaId): array
    {
        $filas = [];
        $fila  = fn (array $f): array => $f + ['cargo' => 0.0, 'abono' => 0.0, 'tienda' => null, 'numero' => '', 'venta_id' => null, 'sucursal_id' => null, 'detalle' => '', 'items' => []];

        foreach (Db::all(
            "SELECT s.numero, s.fecha, s.monto, s.referencia, b.nombre AS tienda FROM saldos_anteriores s
             LEFT JOIN branches b ON b.sucursal_id = s.sucursal_id
             WHERE s.cliente_id = ? AND s.empresa_id = ? AND s.estado <> 'anulada'",
            [$clienteId, $empresaId]
        ) as $s) {
            $filas[] = $fila([
                'orden' => 0, 'fecha' => $s['fecha'] . ' 00:00:00', 'concepto' => 'Saldo anterior', 'numero' => (string) $s['numero'],
                'detalle' => (string) $s['referencia'], 'tienda' => $s['tienda'], 'cargo' => (float) $s['monto'],
            ]);
        }

        // Productos de todas las facturas a crédito en una sola consulta, netos de lo devuelto
        $items = [];
        foreach (Db::all(
            "SELECT d.venta_id, p.nombre, d.cantidad, d.cantidad_devuelta, d.unidad_nombre, d.factor, d.total_linea
             FROM ventas_detalle d JOIN ventas v ON v.venta_id = d.venta_id JOIN productos p ON p.producto_id = d.producto_id
             WHERE v.cliente_id = ? AND v.empresa_id = ? AND v.estado <> 'anulada'
               AND EXISTS (SELECT 1 FROM ventas_pagos pg WHERE pg.venta_id = v.venta_id AND pg.forma_pago = 'CREDITO')
             ORDER BY d.detalle_id",
            [$clienteId, $empresaId]
        ) as $d) {
            $queda = round((float) $d['cantidad'] - (float) $d['cantidad_devuelta'], 4);
            if ($queda <= 0) continue;
            $unidad = (string) $d['unidad_nombre'];
            $factor = (float) $d['factor'];
            $cant   = $queda;
            // Caja devuelta en parte: lo que queda se muestra en unidades sueltas
            if ($factor > 1 && abs($queda - round($queda, 2)) > 0.00001) {
                [$cant, $unidad] = [$queda * $factor, 'unid.'];
            }
            $items[$d['venta_id']][] = [
                'nombre' => $d['nombre'], 'cantidad' => round($cant, 2), 'unidad' => $unidad,
                'importe' => round((float) $d['total_linea'] * $queda / (float) $d['cantidad'], 2),
            ];
        }

        foreach (Db::all(
            "SELECT v.venta_id, v.numero_factura, v.fecha, v.total, v.sucursal_id, b.nombre AS tienda, SUM(pg.monto) AS credito,
                    (SELECT COUNT(*) FROM ventas_devoluciones dv WHERE dv.venta_id = v.venta_id) AS devoluciones
             FROM ventas v JOIN ventas_pagos pg ON pg.venta_id = v.venta_id AND pg.forma_pago = 'CREDITO'
             LEFT JOIN branches b ON b.sucursal_id = v.sucursal_id
             WHERE v.cliente_id = ? AND v.empresa_id = ? AND v.estado <> 'anulada'
             GROUP BY v.venta_id, v.numero_factura, v.fecha, v.total, v.sucursal_id, b.nombre",
            [$clienteId, $empresaId]
        ) as $v) {
            $notas = [];
            if ((int) $v['devoluciones'] > 0) $notas[] = 'ya descontado lo devuelto';
            if (abs((float) $v['total'] - (float) $v['credito']) > 0.004) {
                $notas[] = 'total de la factura $' . number_format((float) $v['total'], 2) . ', a crédito $' . number_format((float) $v['credito'], 2);
            }
            $filas[] = $fila([
                'orden' => 0, 'fecha' => (string) $v['fecha'], 'concepto' => 'Factura', 'numero' => (string) $v['numero_factura'],
                'venta_id' => (int) $v['venta_id'], 'sucursal_id' => (int) $v['sucursal_id'], 'tienda' => $v['tienda'],
                'detalle' => implode(' · ', $notas), 'items' => $items[$v['venta_id']] ?? [], 'cargo' => (float) $v['credito'],
            ]);
        }

        // Si una devolución sacó dinero de un abono, el cobro queda con menos aplicado que su monto
        $fechaDevuelto = (string) Db::value(
            "SELECT MAX(dv.fecha) FROM ventas_devoluciones dv JOIN ventas v ON v.venta_id = dv.venta_id
             WHERE v.cliente_id = ? AND v.empresa_id = ? AND dv.reembolso IN ('EFECTIVO', 'YAPPY', 'TRANSFERENCIA')",
            [$clienteId, $empresaId]
        );
        foreach (Db::all(
            "SELECT c.numero, c.fecha, c.monto, c.forma_pago, c.a_favor, c.favor_devuelto, b.nombre AS tienda,
                    COALESCE((SELECT SUM(monto) FROM cobros_ventas WHERE cobro_id = c.cobro_id), 0) AS aplicado
             FROM cobros c LEFT JOIN branches b ON b.sucursal_id = c.sucursal_id
             WHERE c.cliente_id = ? AND c.empresa_id = ?",
            [$clienteId, $empresaId]
        ) as $c) {
            $filas[] = $fila([
                'orden' => 1, 'fecha' => (string) $c['fecha'],
                'concepto' => (in_array($c['forma_pago'], CobroService::SIN_DINERO, true) ? '' : 'Abono ') . CobroService::etiqueta((string) $c['forma_pago']),
                'numero' => (string) $c['numero'], 'tienda' => $c['tienda'], 'abono' => (float) $c['monto'],
            ]);
            // Ni aplicado, ni a favor, ni devuelto como saldo a favor: se devolvió por un producto
            $devuelto = round((float) $c['monto'] - (float) $c['aplicado'] - (float) $c['a_favor'] - (float) $c['favor_devuelto'], 2);
            if ($devuelto > 0.004) {
                $filas[] = $fila([
                    'orden' => 2, 'fecha' => max((string) $c['fecha'], $fechaDevuelto), 'concepto' => 'Dinero devuelto al cliente',
                    'numero' => (string) $c['numero'], 'detalle' => 'por una devolución de producto ya abonado', 'tienda' => $c['tienda'], 'cargo' => $devuelto,
                ]);
            }
        }

        foreach (Db::all(
            "SELECT f.fecha, f.monto, f.forma_pago, f.motivo, b.nombre AS tienda FROM favor_devoluciones f
             LEFT JOIN branches b ON b.sucursal_id = f.sucursal_id
             WHERE f.cliente_id = ? AND f.empresa_id = ?",
            [$clienteId, $empresaId]
        ) as $d) {
            $filas[] = $fila([
                'orden' => 2, 'fecha' => (string) $d['fecha'], 'concepto' => 'Saldo a favor devuelto', 'tienda' => $d['tienda'],
                'detalle' => CobroService::etiqueta((string) $d['forma_pago']) . ' · ' . $d['motivo'], 'cargo' => (float) $d['monto'],
            ]);
        }

        usort($filas, fn ($a, $b) => [$a['fecha'], $a['orden'], $a['numero']] <=> [$b['fecha'], $b['orden'], $b['numero']]);
        $saldo = 0.0;
        foreach ($filas as &$f) {
            $saldo = round($saldo + $f['cargo'] - $f['abono'], 2);
            $f['saldo'] = $saldo;
        }
        unset($f);

        $cliente = (float) Db::value("SELECT saldo_pendiente FROM clientes WHERE cliente_id = ? AND empresa_id = ?", [$clienteId, $empresaId]);
        $favor    = CobroService::favor($clienteId, $empresaId);
        $cliente  = round($cliente - $favor, 2);
        return [
            'favor'         => $favor,
            'filas'         => $filas,
            'cargos'        => round(array_sum(array_column($filas, 'cargo')), 2),
            'abonos'        => round(array_sum(array_column($filas, 'abono')), 2),
            'saldo'         => $saldo,
            'saldo_cliente' => round($cliente, 2),
            'diferencia'    => round($cliente - $saldo, 2),
        ];
    }

    /** Todos los abonos (cobros) del cliente en la empresa, con a qué se aplicó cada uno. Dos consultas, sin N+1. */
    public static function abonos(int $clienteId, int $empresa): array
    {
        $abonos  = Db::all(
            "SELECT c.cobro_id, c.numero, c.monto, c.a_favor, c.favor_devuelto, c.forma_pago, c.referencia, c.comprobante, c.notas, c.sucursal_id, c.fecha,
                    b.nombre AS tienda, u.username AS registro
             FROM cobros c
             LEFT JOIN branches b ON b.sucursal_id = c.sucursal_id
             LEFT JOIN users u ON u.id = c.usuario_id
             WHERE c.cliente_id = ? AND c.empresa_id = ?
             ORDER BY c.fecha DESC, c.cobro_id DESC",
            [$clienteId, $empresa]
        );
        if (!$abonos) {
            return [];
        }
        $ids = array_map('intval', array_column($abonos, 'cobro_id'));
        $aplic = Db::all(
            "SELECT cv.cobro_id, cv.venta_id, cv.saldo_id, cv.monto, cv.de_favor, v.numero_factura, v.sucursal_id AS venta_sucursal, s.numero AS saldo_numero
             FROM cobros_ventas cv
             LEFT JOIN ventas v ON v.venta_id = cv.venta_id
             LEFT JOIN saldos_anteriores s ON s.saldo_id = cv.saldo_id
             WHERE cv.cobro_id IN (" . implode(',', $ids) . ")
             ORDER BY cv.cobro_id, cv.id",
            []
        );
        $por = [];
        foreach ($aplic as $a) {
            $por[(int) $a['cobro_id']][] = $a;
        }
        foreach ($abonos as &$ab) {
            $ab['aplicado'] = $por[(int) $ab['cobro_id']] ?? [];
        }
        unset($ab);
        return $abonos;
    }

    /** Abonos anulados del cliente, solo para mostrarlos tachados en la ficha (no suman en nada). */
    public static function abonosAnulados(int $clienteId, int $empresa): array
    {
        return Db::all(
            "SELECT a.cobro_id, a.numero, a.monto, a.forma_pago, a.referencia, a.fecha, a.motivo, a.anulado_en,
                    b.nombre AS tienda, u.username AS registro, ua.username AS anulo
             FROM cobros_anulados a
             LEFT JOIN branches b ON b.sucursal_id = a.sucursal_id
             LEFT JOIN users u ON u.id = a.usuario_id
             LEFT JOIN users ua ON ua.id = a.anulado_por
             WHERE a.cliente_id = ? AND a.empresa_id = ?
             ORDER BY a.anulado_en DESC, a.id DESC",
            [$clienteId, $empresa]
        );
    }

    /** Lo que muestra la ventana "Anular abono" de un abono de abonos(). */
    public static function datosAnular(array $ab): array
    {
        $aplicado = [];
        $suma     = 0.0;
        $usadoEn  = [];
        foreach ($ab['aplicado'] as $a) {
            $suma      += (float) $a['monto'];
            $numero     = $a['venta_id'] ? ($a['numero_factura'] ?? 'Factura') : ($a['saldo_numero'] ?? 'Saldo anterior');
            $deFavor    = !empty($a['de_favor']);
            $aplicado[] = ['numero' => $numero, 'monto' => (float) $a['monto'], 'de_favor' => $deFavor];
            if ($deFavor) $usadoEn[$numero] = true;
        }
        $aFavor   = round((float) ($ab['a_favor'] ?? 0), 2);
        $devuelto = round((float) ($ab['favor_devuelto'] ?? 0), 2);
        $parcial  = $suma + $aFavor + $devuelto < (float) $ab['monto'] - 0.004;
        // Las mismas reglas de CobroService::anular(), en el mismo orden
        $gasto  = $ab['forma_pago'] === 'PAGO GUARDADO'
            ? (int) Db::value("SELECT gasto_id FROM gastos WHERE cobro_id = ? LIMIT 1", [$ab['cobro_id']]) : 0;
        $motivo = match (true) {
            $ab['forma_pago'] === 'PAGO GUARDADO' => 'Es el pago guardado de un trabajo; anula el gasto' . ($gasto ? ' ' . GastoService::numero($gasto) : '') . '.',
            $ab['forma_pago'] === 'DEVOLUCION' => 'Es el saldo a favor que dejó una devolución de producto.',
            $devuelto > 0.004 => 'Ya se le devolvió $' . number_format($devuelto, 2) . ' de ese saldo a favor al cliente.',
            $usadoEn !== [] => 'Parte de este depósito ya se usó en ' . implode(', ', array_keys($usadoEn)) . '.',
            $parcial => 'Parte de este abono ya se le devolvió al cliente por una devolución de producto.',
            default => null,
        };
        return [
            'id'       => (int) $ab['cobro_id'],
            'numero'   => (string) $ab['numero'],
            'monto'    => (float) $ab['monto'],
            'forma'    => (string) $ab['forma_pago'],
            'aplicado' => $aplicado,
            // Parte ya devuelta al cliente por una devolución: no se puede anular
            'parcial'     => $parcial,
            'usado_favor' => $usadoEn !== [],
            'a_favor'     => $aFavor,
            'deuda'       => round($suma, 2),   // lo que el cliente volvería a deber
            'motivo'      => $motivo,           // por qué no se puede anular (null = se puede)
        ];
    }

    public const DIAS_ENLACE = 30;

    /**
     * Enlace público al estado de cuenta completo (/ec/{token}). Token de 43 caracteres al azar
     * (32 bytes); en la base solo queda su SHA-256. Revoca los enlaces anteriores del cliente.
     */
    public static function crearEnlace(int $clienteId, int $empresaId): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        Db::query("UPDATE clientes_enlaces SET revocado = 1 WHERE cliente_id = ? AND empresa_id = ? AND revocado = 0", [$clienteId, $empresaId]);
        Db::insert('clientes_enlaces', [
            'empresa_id' => $empresaId,
            'cliente_id' => $clienteId,
            'token_hash' => hash('sha256', $token),
            'creado_por' => Auth::id(),
            'creado_en'  => date('Y-m-d H:i:s'),
            'expira_en'  => date('Y-m-d H:i:s', strtotime('+' . self::DIAS_ENLACE . ' days')),
        ]);
        return base_url('ec/' . $token);
    }

    /** Enlace vigente para ese token, o null (no existe, revocado o vencido). Cuenta el acceso. */
    public static function porToken(string $token): ?array
    {
        if (!preg_match('/^[A-Za-z0-9_-]{40,60}$/', $token)) return null;
        $e = Db::row(
            "SELECT * FROM clientes_enlaces WHERE token_hash = ? AND revocado = 0 AND expira_en > NOW()",
            [hash('sha256', $token)]
        );
        if ($e) {
            Db::query("UPDATE clientes_enlaces SET accesos = accesos + 1, ultimo_acceso = NOW() WHERE enlace_id = ?", [$e['enlace_id']]);
        }
        return $e;
    }

    /**
     * Datos para la página pública: empresa, cliente, pendientes (con sus productos), todos los pagos
     * (con la factura a la que se aplicaron) y compras a crédito ya pagadas de los últimos 6 meses.
     */
    public static function datosPublicos(int $clienteId, int $empresaId): array
    {
        $c = Db::row("SELECT cliente_id, codigo, nombre, saldo_pendiente, limite_credito FROM clientes WHERE cliente_id = ? AND empresa_id = ?", [$clienteId, $empresaId]) ?? [];
        $pend = CobroService::pendientes($clienteId, $empresaId);
        foreach ($pend as &$p) {
            $p['items'] = $p['venta_id'] === null ? [] : Db::all(
                "SELECT pr.nombre, d.cantidad, d.unidad_nombre, d.total_linea FROM ventas_detalle d JOIN productos pr ON pr.producto_id = d.producto_id WHERE d.venta_id = ?",
                [$p['venta_id']]
            );
        }
        unset($p);
        return [
            'empresa'  => Db::row("SELECT nombre_comercial, razon_social, ruc, dv FROM companies WHERE empresa_id = ?", [$empresaId]) ?? [],
            'cliente'  => $c,
            'favor'    => CobroService::favor($clienteId, $empresaId),
            'pend'     => $pend,
            'total'    => round(array_sum(array_map(fn ($p) => (float) $p['pendiente'], $pend)), 2),
            'pagos'    => Db::all(
                "SELECT c.numero, c.fecha, c.forma_pago, c.monto, c.a_favor,
                        (SELECT GROUP_CONCAT(COALESCE(v.numero_factura, s.numero) SEPARATOR ', ')
                         FROM cobros_ventas cv LEFT JOIN ventas v ON v.venta_id = cv.venta_id LEFT JOIN saldos_anteriores s ON s.saldo_id = cv.saldo_id
                         WHERE cv.cobro_id = c.cobro_id) AS aplicado
                 FROM cobros c WHERE c.cliente_id = ? AND c.empresa_id = ? ORDER BY c.fecha DESC, c.cobro_id DESC",
                [$clienteId, $empresaId]
            ),
            'pagadas'  => Db::all(
                "SELECT v.numero_factura, v.fecha, v.total FROM ventas v
                 WHERE v.cliente_id = ? AND v.empresa_id = ? AND v.estado = 'pagada' AND v.fecha >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
                   AND EXISTS (SELECT 1 FROM ventas_pagos p WHERE p.venta_id = v.venta_id AND p.forma_pago = 'CREDITO')
                 ORDER BY v.fecha DESC",
                [$clienteId, $empresaId]
            ),
        ];
    }

    /**
     * Número para wa.me: solo dígitos, con código de país. Panamá: 8 dígitos (celular 6xxx-xxxx)
     * o 7 (fijo) → se antepone 507. '' si no se puede (WhatsApp deja elegir el contacto).
     */
    public static function telefonoWhatsapp(string $tel): string
    {
        // Si hay varios números ("6589-8898 / 6836-9298") se usa el primero
        $primero = preg_split('/[\/,;]| y |\s{2,}/u', trim($tel))[0] ?? '';
        $d = preg_replace('/\D/', '', $primero) ?? '';
        if ($d === '') return '';
        if (str_starts_with($d, '00')) $d = substr($d, 2);
        if (strlen($d) === 8 || strlen($d) === 7) return '507' . $d;
        if (strlen($d) >= 10) return $d;
        return '';
    }
}
