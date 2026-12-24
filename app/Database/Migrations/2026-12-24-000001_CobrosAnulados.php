<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Abonos anulados: al anular un cobro se copia aquí (con a qué se había aplicado) y se borran sus
 * filas de cobros / cobros_ventas, así ninguna consulta que suma cobros tiene que cambiar.
 *   php spark migrate
 */
class CobrosAnulados extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS cobros_anulados (
            id          INT AUTO_INCREMENT PRIMARY KEY,
            cobro_id    INT NOT NULL,
            numero      VARCHAR(30) NULL,
            empresa_id  INT NOT NULL,
            sucursal_id INT NOT NULL,
            cliente_id  INT NOT NULL,
            monto       DECIMAL(12,2) NOT NULL,
            forma_pago  VARCHAR(20) NOT NULL,
            referencia  VARCHAR(100) NULL,
            comprobante VARCHAR(255) NULL,
            notas       TEXT NULL,
            usuario_id  INT NULL COMMENT 'Quien registró el abono',
            caja_id     INT NULL,
            fecha       DATETIME NOT NULL COMMENT 'Fecha del abono original',
            aplicado    JSON NULL COMMENT 'venta_id, saldo_id, numero, monto',
            motivo      VARCHAR(255) NOT NULL,
            anulado_por INT NULL,
            anulado_en  DATETIME NOT NULL,
            UNIQUE KEY uq_ca_cobro (cobro_id),
            KEY idx_ca_cliente (cliente_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }

    public function down(): void
    {
        $this->forge->dropTable('cobros_anulados', true);
    }
}
