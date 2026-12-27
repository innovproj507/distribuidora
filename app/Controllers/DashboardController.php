<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Db;
use App\Libraries\SmartInsightService;

class DashboardController extends BaseController
{
    public function index(): string
    {
        $sucursalId = $this->sucursalId();
        $empresaId  = $this->empresaId();
        $depositoId = $this->depositoId();

        if (!$depositoId) {
            $depositoId = (int) (Db::value(
                "SELECT deposito_id FROM depositos WHERE sucursal_id = ? AND estado = 'activo' ORDER BY es_principal DESC LIMIT 1",
                [$sucursalId]
            ) ?? 0);
        }

        $totalProductos = (int) Db::value(
            "SELECT COUNT(*) FROM productos p
             WHERE p.estado = 'activo' AND p.empresa_id = ?
               AND EXISTS (SELECT 1 FROM inventario i WHERE i.producto_id = p.producto_id AND i.deposito_id = ?)",
            [$empresaId, $depositoId]
        );

        $totalClientes = (int) Db::value(
            "SELECT COUNT(*) FROM clientes WHERE estado = 'activo' AND empresa_id = ?",
            [$empresaId]
        );

        $ventasHoy = Db::row(
            "SELECT COUNT(*) AS cantidad, COALESCE(SUM(total), 0) AS total
             FROM ventas WHERE DATE(fecha) = CURDATE() AND estado != 'anulada' AND sucursal_id = ?",
            [$sucursalId]
        );

        $ventasMes = Db::row(
            "SELECT COUNT(*) AS cantidad, COALESCE(SUM(total), 0) AS total
             FROM ventas WHERE fecha >= ? AND fecha < ? AND estado != 'anulada' AND sucursal_id = ?",
            [date('Y-m-01'), date('Y-m-01', strtotime('first day of next month')), $sucursalId]
        );

        $stockBajo = (int) Db::value(
            "SELECT COUNT(*) FROM inventario i JOIN productos p ON i.producto_id = p.producto_id
             WHERE i.existencia <= i.minimo AND i.existencia > 0 AND p.estado = 'activo' AND i.deposito_id = ?",
            [$depositoId]
        );

        $agotados = (int) Db::value(
            "SELECT COUNT(DISTINCT p.producto_id) FROM productos p
             JOIN inventario i ON p.producto_id = i.producto_id
             WHERE p.estado = 'activo' AND (i.existencia IS NULL OR i.existencia <= 0) AND i.deposito_id = ?",
            [$depositoId]
        );

        $ultimasVentas = Db::all(
            "SELECT v.*, c.nombre AS cliente_nombre, u.username AS vendedor_nombre
             FROM ventas v
             LEFT JOIN clientes c ON v.cliente_id = c.cliente_id
             LEFT JOIN users u ON v.vendedor_id = u.id
             WHERE v.sucursal_id = ?
             ORDER BY v.fecha DESC LIMIT 10",
            [$sucursalId]
        );

        $listaStockBajo = Db::all(
            "SELECT p.nombre, p.codigo, i.existencia, i.minimo, d.nombre AS deposito_nombre
             FROM inventario i
             JOIN productos p ON i.producto_id = p.producto_id
             JOIN depositos d ON i.deposito_id = d.deposito_id
             WHERE i.existencia <= i.minimo AND p.estado = 'activo' AND i.deposito_id = ?
             ORDER BY i.existencia ASC LIMIT 5",
            [$depositoId]
        );

        $aiEnabled = (bool) Db::value("SELECT ai_enabled FROM companies WHERE empresa_id = ?", [$empresaId]);
        $insights  = $aiEnabled ? SmartInsightService::generateInsights((int) $empresaId) : [];

        $lotesVenciendo = (int) Db::value(
            "SELECT COUNT(*) FROM lotes l
             JOIN depositos d ON l.deposito_id = d.deposito_id
             JOIN productos p ON l.producto_id = p.producto_id
             WHERE l.estado = 'activo' AND l.fecha_vencimiento IS NOT NULL
               AND DATEDIFF(l.fecha_vencimiento, CURDATE()) BETWEEN 0 AND 30
               AND p.empresa_id = ? AND d.sucursal_id = ?",
            [$empresaId, $sucursalId]
        );

        $lotesVencidos = (int) Db::value(
            "SELECT COUNT(*) FROM lotes l
             JOIN depositos d ON l.deposito_id = d.deposito_id
             JOIN productos p ON l.producto_id = p.producto_id
             WHERE l.estado = 'activo' AND l.fecha_vencimiento < CURDATE()
               AND p.empresa_id = ? AND d.sucursal_id = ?",
            [$empresaId, $sucursalId]
        );

        // Ventas de los últimos 7 días (días sin ventas en 0) para el gráfico
        $porDia = array_column(Db::all(
            "SELECT DATE(fecha) AS dia, SUM(total) AS total
             FROM ventas
             WHERE fecha >= DATE_SUB(CURDATE(), INTERVAL 6 DAY) AND estado != 'anulada' AND sucursal_id = ?
             GROUP BY DATE(fecha)",
            [$sucursalId]
        ), 'total', 'dia');

        $dias = ['Sunday' => 'Dom', 'Monday' => 'Lun', 'Tuesday' => 'Mar', 'Wednesday' => 'Mié', 'Thursday' => 'Jue', 'Friday' => 'Vie', 'Saturday' => 'Sáb'];
        $ventasSemanales = [];
        for ($i = 6; $i >= 0; $i--) {
            $ts = strtotime("-{$i} days");
            $ventasSemanales[] = [
                'label' => $dias[date('l', $ts)] . ' ' . date('d', $ts),
                'total' => (float) ($porDia[date('Y-m-d', $ts)] ?? 0),
            ];
        }

        return $this->render('dashboard.index', [
            'page_title'      => 'Dashboard',
            'page_subtitle'   => 'Resumen general del sistema',
            'totalProductos'  => $totalProductos,
            'totalClientes'   => $totalClientes,
            'ventasHoy'       => $ventasHoy,
            'ventasMes'       => $ventasMes,
            'stockBajo'       => $stockBajo,
            'agotados'        => $agotados,
            'ultimasVentas'   => $ultimasVentas,
            'listaStockBajo'  => $listaStockBajo,
            'insights'        => $insights,
            'ai_enabled'      => $aiEnabled,
            'lotesVenciendo'  => $lotesVenciendo,
            'lotesVencidos'   => $lotesVencidos,
            'ventasSemanales' => $ventasSemanales,
        ]);
    }

    /**
     * Resumen de un día (?tipo=dia&fecha=AAAA-MM-DD) o de un mes (?tipo=mes&mes=AAAA-MM)
     * para las tarjetas "Ventas hoy" y "Ventas del mes" del dashboard.
     */
    public function resumen(): \CodeIgniter\HTTP\ResponseInterface
    {
        if (!\App\Libraries\Auth::can('dashboard.ver')) {
            return $this->json(['error' => 'Sin permiso'], 403);
        }
        $suc  = (int) $this->sucursalId();
        $tipo = $this->request->getGet('tipo') === 'mes' ? 'mes' : 'dia';

        if ($tipo === 'mes') {
            $mes = (string) $this->request->getGet('mes');
            if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $mes)) $mes = date('Y-m');
            $desde = $mes . '-01';
            $hasta = date('Y-m-d', strtotime($desde . ' +1 month'));
        } else {
            $fecha = (string) $this->request->getGet('fecha');
            $d = \DateTime::createFromFormat('!Y-m-d', $fecha);
            if (!$d || $d->format('Y-m-d') !== $fecha) $fecha = date('Y-m-d');
            $desde = $fecha;
            $hasta = date('Y-m-d', strtotime($fecha . ' +1 day'));
        }
        $p = [$desde, $hasta, $suc];
        $rango = "v.fecha >= ? AND v.fecha < ? AND v.sucursal_id = ?";

        $tot = Db::row(
            "SELECT COALESCE(SUM(v.estado != 'anulada'), 0) AS cantidad,
                    COALESCE(SUM(IF(v.estado != 'anulada', v.total, 0)), 0) AS total,
                    COALESCE(SUM(IF(v.estado != 'anulada', v.subtotal, 0)), 0) AS subtotal,
                    COALESCE(SUM(IF(v.estado != 'anulada', v.itbms, 0)), 0) AS itbms,
                    COALESCE(SUM(IF(v.estado != 'anulada', v.descuento, 0)), 0) AS descuento,
                    COALESCE(SUM(IF(v.estado != 'anulada', v.costo, 0)), 0) AS costo,
                    COALESCE(SUM(v.estado = 'pendiente'), 0) AS pendientes,
                    COALESCE(SUM(IF(v.estado = 'pendiente', v.total, 0)), 0) AS monto_pendiente,
                    COALESCE(SUM(v.estado = 'anulada'), 0) AS anuladas,
                    COALESCE(SUM(IF(v.estado = 'anulada', v.total, 0)), 0) AS monto_anulado,
                    COUNT(DISTINCT IF(v.estado != 'anulada', v.cliente_id, NULL)) AS clientes
             FROM ventas v WHERE {$rango}", $p
        ) ?? [];
        $tot['productos'] = (int) Db::value(
            "SELECT COUNT(DISTINCT d.producto_id) FROM ventas_detalle d JOIN ventas v ON v.venta_id = d.venta_id
             WHERE {$rango} AND v.estado != 'anulada'", $p
        );

        // Formas de pago: los pagos registrados de cada venta (ajustados al total, sin el vuelto); si no tiene, su forma de pago general.
        // La parte de una línea CREDITO cubierta con saldo a favor se muestra aparte (SALDO_FAVOR); CREDITO es solo lo fiado.
        $favor = "LEFT JOIN (SELECT venta_id, SUM(monto) AS favor FROM cobros_ventas WHERE de_favor = 1 GROUP BY venta_id) f
                    ON f.venta_id = vp.venta_id AND vp.forma_pago = 'CREDITO'";
        $pagado = "(SELECT vp2.venta_id, vp2.forma_pago, SUM(vp2.monto) AS monto, v.total,
                           (SELECT SUM(p2.monto) FROM ventas_pagos p2 WHERE p2.venta_id = vp2.venta_id) AS suma
                    FROM ventas_pagos vp2 JOIN ventas v ON v.venta_id = vp2.venta_id
                    WHERE {$rango} AND v.estado != 'anulada'
                    GROUP BY vp2.venta_id, vp2.forma_pago, v.total) vp";
        $formas = Db::all(
            "SELECT fp AS forma, COUNT(DISTINCT vid) AS ventas, SUM(m) AS monto FROM (
                SELECT vp.venta_id AS vid, CONVERT(vp.forma_pago USING utf8mb4) COLLATE utf8mb4_unicode_ci AS fp,
                       (vp.monto - LEAST(COALESCE(f.favor, 0), vp.monto)) * vp.total / NULLIF(vp.suma, 0) AS m
                FROM {$pagado} {$favor}
                UNION ALL
                SELECT vp.venta_id, CONVERT('SALDO_FAVOR' USING utf8mb4) COLLATE utf8mb4_unicode_ci,
                       LEAST(f.favor, vp.monto) * vp.total / NULLIF(vp.suma, 0)
                FROM {$pagado} {$favor} WHERE f.favor > 0
                UNION ALL
                SELECT v.venta_id, CONVERT(v.forma_pago USING utf8mb4) COLLATE utf8mb4_unicode_ci, v.total FROM ventas v
                WHERE {$rango} AND v.estado != 'anulada'
                  AND NOT EXISTS (SELECT 1 FROM ventas_pagos vp WHERE vp.venta_id = v.venta_id)
             ) x WHERE m > 0.004 GROUP BY fp ORDER BY monto DESC", array_merge($p, $p, $p)
        );

        // Abonos recibidos en el período (de cualquier venta a crédito)
        $cobros = Db::all(
            "SELECT c.forma_pago AS forma, COUNT(*) AS cantidad, SUM(c.monto) AS monto
             FROM cobros c WHERE c.fecha >= ? AND c.fecha < ? AND c.sucursal_id = ? AND " . \App\Libraries\CobroService::sqlConDinero('c.forma_pago') . "
             GROUP BY c.forma_pago ORDER BY monto DESC", $p
        );

        $notas = Db::row(
            "SELECT COUNT(*) AS cantidad, COALESCE(SUM(monto), 0) AS monto
             FROM notas_credito WHERE fecha >= ? AND fecha < ? AND sucursal_id = ?", $p
        ) ?? [];

        $compras = Db::row(
            "SELECT COUNT(*) AS cantidad, COALESCE(SUM(monto_total), 0) AS monto
             FROM compras WHERE fecha_compra >= ? AND fecha_compra < ? AND sucursal_id = ?", $p
        ) ?? [];

        $productos = Db::all(
            "SELECT p.codigo, p.nombre, SUM(d.cantidad * COALESCE(NULLIF(d.factor, 0), 1)) AS unidades, SUM(d.total_linea) AS monto
             FROM ventas_detalle d
             JOIN ventas v ON v.venta_id = d.venta_id
             JOIN productos p ON p.producto_id = d.producto_id
             WHERE {$rango} AND v.estado != 'anulada'
             GROUP BY d.producto_id, p.codigo, p.nombre ORDER BY monto DESC LIMIT 10", $p
        );

        $vendedores = Db::all(
            "SELECT COALESCE(u.username, 'Sin usuario') AS nombre, COUNT(*) AS ventas, SUM(v.total) AS monto
             FROM ventas v LEFT JOIN users u ON u.id = v.vendedor_id
             WHERE {$rango} AND v.estado != 'anulada'
             GROUP BY v.vendedor_id, u.username ORDER BY monto DESC", $p
        );

        $clientes = Db::all(
            "SELECT COALESCE(c.nombre, 'Consumidor Final') AS nombre, COUNT(*) AS ventas, SUM(v.total) AS monto
             FROM ventas v LEFT JOIN clientes c ON c.cliente_id = v.cliente_id
             WHERE {$rango} AND v.estado != 'anulada'
             GROUP BY v.cliente_id, c.nombre ORDER BY monto DESC LIMIT 10", $p
        );

        // Gráfico: por hora (día) o por día (mes)
        $grafico = [];
        if ($tipo === 'mes') {
            $filas = array_column(Db::all(
                "SELECT DAY(v.fecha) AS k, SUM(v.total) AS t FROM ventas v
                 WHERE {$rango} AND v.estado != 'anulada' GROUP BY DAY(v.fecha)", $p
            ), 't', 'k');
            $n = (int) date('t', strtotime($desde));
            for ($i = 1; $i <= $n; $i++) {
                $grafico[] = ['label' => (string) $i, 'total' => round((float) ($filas[$i] ?? 0), 2)];
            }
        } else {
            $filas = array_column(Db::all(
                "SELECT HOUR(v.fecha) AS k, SUM(v.total) AS t FROM ventas v
                 WHERE {$rango} AND v.estado != 'anulada' GROUP BY HOUR(v.fecha)", $p
            ), 't', 'k');
            $horas = array_unique(array_merge(range(7, 18), array_map('intval', array_keys($filas))));
            sort($horas);
            foreach ($horas as $h) {
                $grafico[] = ['label' => $h . ':00', 'total' => round((float) ($filas[$h] ?? 0), 2)];
            }
        }

        $lista = [];
        if ($tipo === 'dia') {
            $lista = Db::all(
                "SELECT v.venta_id, v.numero_factura, v.fecha, v.total, v.estado,
                        COALESCE(c.nombre, 'Consumidor Final') AS cliente, u.username AS vendedor
                 FROM ventas v
                 LEFT JOIN clientes c ON c.cliente_id = v.cliente_id
                 LEFT JOIN users u ON u.id = v.vendedor_id
                 WHERE {$rango} ORDER BY v.fecha DESC LIMIT 300", $p
            );
        }

        // La ganancia solo la ve quien puede ver reportes
        $verGanancia = \App\Libraries\Auth::can('reportes.ver');
        $neto = (float) $tot['total'] - (float) $tot['itbms'];
        $tot['promedio'] = (int) $tot['cantidad'] > 0 ? round((float) $tot['total'] / (int) $tot['cantidad'], 2) : 0;
        $tot['ganancia'] = $verGanancia ? round($neto - (float) $tot['costo'], 2) : null;
        $tot['margen']   = $verGanancia && $neto > 0 ? round(($neto - (float) $tot['costo']) / $neto * 100, 1) : null;
        if (!$verGanancia) unset($tot['costo']);

        return $this->json([
            'tipo'       => $tipo,
            'desde'      => $desde,
            'totales'    => $tot,
            'formas'     => $formas,
            'cobros'     => $cobros,
            'notas'      => $notas,
            'compras'    => $compras,
            'productos'  => $productos,
            'vendedores' => $vendedores,
            'clientes'   => $clientes,
            'grafico'    => $grafico,
            'ventas'     => $lista,
        ]);
    }
}
