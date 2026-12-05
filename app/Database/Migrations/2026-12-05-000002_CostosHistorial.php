<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Historial de costos: cada vez que cambia el costo de un producto en una tienda (recepción de una
 * compra, ingreso manual con costo, cambio desde la edición) queda una fila con el costo anterior, el
 * nuevo, el promedio resultante y de qué compra/proveedor vino. Alimenta el reporte "Cambios de costo"
 * y el historial del detalle del producto. Se rellena con las compras ya recibidas.
 *   php spark migrate
 */
class CostosHistorial extends Migration
{
    public function up(): void
    {
        $this->db->query(
            "CREATE TABLE costos_historial (
                id             INT AUTO_INCREMENT PRIMARY KEY,
                producto_id    INT NOT NULL,
                sucursal_id    INT NOT NULL,
                deposito_id    INT NULL,
                compra_id      INT NULL,
                proveedor_id   INT NULL,
                costo_anterior DECIMAL(22,10) NULL,
                costo_nuevo    DECIMAL(22,10) NOT NULL,
                costo_promedio DECIMAL(22,10) NULL,
                cantidad       DECIMAL(14,4) NULL,
                origen         VARCHAR(12) NOT NULL DEFAULT 'compra',
                usuario_id     INT NULL,
                fecha          DATETIME NOT NULL,
                KEY idx_costos_producto (producto_id, sucursal_id, fecha),
                KEY idx_costos_fecha (fecha),
                KEY idx_costos_compra (compra_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );

        // Compras ya recibidas: un punto de costo por línea, en orden, con el costo anterior de la misma tienda
        $filas = $this->db->query(
            "SELECT d.producto_id, c.sucursal_id, c.deposito_id, c.compra_id, c.proveedor_id, d.costo, d.cantidad_recibida,
                    c.usuario_id, COALESCE(c.fecha_recepcion, c.fecha_registro, c.fecha_compra) AS fecha
             FROM compras_detalle d JOIN compras c ON c.compra_id = d.compra_id
             WHERE d.cantidad_recibida > 0 AND d.costo > 0 AND c.estado IN ('recibida', 'parcialmente_recibida')
             ORDER BY d.producto_id, c.sucursal_id, COALESCE(c.fecha_recepcion, c.fecha_registro, c.fecha_compra), d.detalle_id"
        )->getResultArray();

        $previo = [];
        foreach ($filas as $f) {
            $k = $f['producto_id'] . '-' . $f['sucursal_id'];
            $this->db->table('costos_historial')->insert([
                'producto_id'    => $f['producto_id'],
                'sucursal_id'    => $f['sucursal_id'],
                'deposito_id'    => $f['deposito_id'],
                'compra_id'      => $f['compra_id'],
                'proveedor_id'   => $f['proveedor_id'] ?: null,
                'costo_anterior' => $previo[$k] ?? null,
                'costo_nuevo'    => $f['costo'],
                'cantidad'       => $f['cantidad_recibida'],
                'origen'         => 'compra',
                'usuario_id'     => $f['usuario_id'] ?: null,
                'fecha'          => $f['fecha'],
            ]);
            $previo[$k] = $f['costo'];
        }
    }

    public function down(): void
    {
        $this->db->query("DROP TABLE costos_historial");
    }
}
