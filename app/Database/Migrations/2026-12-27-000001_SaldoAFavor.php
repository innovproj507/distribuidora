<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Saldo a favor del cliente: vive en el propio cobro (cobros.a_favor = parte todavía sin usar).
 * Gastarlo es una deuda CREDITO normal + filas en cobros_ventas con de_favor = 1.
 *   php spark migrate
 */
class SaldoAFavor extends Migration
{
    public function up(): void
    {
        $columnas = [
            'cobros'        => ['a_favor' => 'DECIMAL(12,2) NOT NULL DEFAULT 0', 'favor_devuelto' => 'DECIMAL(12,2) NOT NULL DEFAULT 0'],
            'cobros_ventas' => ['de_favor' => 'TINYINT(1) NOT NULL DEFAULT 0'],
        ];
        foreach ($columnas as $tabla => $nuevas) {
            foreach ($nuevas as $columna => $tipo) {
                // Sin fieldExists(): usa la caché de columnas y no vería lo recién agregado
                if (!$this->db->query("SHOW COLUMNS FROM {$tabla} LIKE '{$columna}'")->getNumRows()) {
                    $this->db->query("ALTER TABLE {$tabla} ADD COLUMN {$columna} {$tipo}");
                }
            }
        }

        $this->db->query("CREATE TABLE IF NOT EXISTS favor_devoluciones (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            empresa_id  INT NOT NULL,
            sucursal_id INT NOT NULL,
            cliente_id  INT NOT NULL,
            monto       DECIMAL(12,2) NOT NULL,
            forma_pago  VARCHAR(20) NOT NULL,
            motivo      VARCHAR(255) NOT NULL,
            detalle     JSON NULL COMMENT 'cobro_id, numero, monto',
            usuario_id  INT NULL,
            caja_id     INT NULL,
            fecha       DATETIME NOT NULL,
            KEY idx_fd_cliente (cliente_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down(): void
    {
        $this->forge->dropTable('favor_devoluciones', true);
        $this->forge->dropColumn('cobros_ventas', 'de_favor');
        $this->forge->dropColumn('cobros', ['a_favor', 'favor_devuelto']);
    }
}
