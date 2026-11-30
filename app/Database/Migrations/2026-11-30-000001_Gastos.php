<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Gastos y pago de colaboradores (GastoService).
 *  - colaboradores: personas a las que se les paga por quincena (sueldo_quincenal), por tienda.
 *  - gastos: todo dinero que sale que no es compra de mercancía: pago de quincena, adelantos/vales,
 *    transporte, luz, alquiler… Si es efectivo de la caja, caja_movimiento_id apunta a la salida
 *    registrada en caja_movimientos (así el arqueo cuadra). Un adelanto queda pendiente hasta que
 *    un pago de quincena lo descuenta (descontado_en = gasto_id de ese pago).
 *   php spark migrate
 */
class Gastos extends Migration
{
    public function up(): void
    {
        $this->db->query("CREATE TABLE IF NOT EXISTS colaboradores (
            colaborador_id   INT AUTO_INCREMENT PRIMARY KEY,
            empresa_id       INT NOT NULL,
            sucursal_id      INT NOT NULL,
            nombre           VARCHAR(120) NOT NULL,
            cargo            VARCHAR(80) NULL,
            telefono         VARCHAR(40) NULL,
            sueldo_quincenal DECIMAL(12,2) NOT NULL DEFAULT 0,
            activo           TINYINT(1) NOT NULL DEFAULT 1,
            notas            VARCHAR(255) NULL,
            creado_en        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_colab_sucursal (sucursal_id, activo)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $this->db->query("CREATE TABLE IF NOT EXISTS gastos (
            gasto_id              INT AUTO_INCREMENT PRIMARY KEY,
            empresa_id            INT NOT NULL,
            sucursal_id           INT NOT NULL,
            fecha                 DATETIME NOT NULL,
            tipo                  VARCHAR(30) NOT NULL,
            descripcion           VARCHAR(255) NULL,
            monto                 DECIMAL(12,2) NOT NULL,
            forma_pago            VARCHAR(20) NOT NULL DEFAULT 'EFECTIVO',
            referencia            VARCHAR(100) NULL,
            caja_id               INT NULL,
            caja_movimiento_id    INT NULL,
            colaborador_id        INT NULL,
            periodo               VARCHAR(10) NULL COMMENT 'quincena pagada: 2026-11-1 (1-15) o 2026-11-2 (16-fin)',
            sueldo_base           DECIMAL(12,2) NULL,
            adelantos_descontados DECIMAL(12,2) NULL,
            descontado_en         INT NULL COMMENT 'adelanto: gasto_id del pago de quincena que lo descontó',
            comprobante           VARCHAR(255) NULL,
            usuario_id            INT NULL,
            estado                VARCHAR(10) NOT NULL DEFAULT 'activo',
            anulado_por           INT NULL,
            anulado_en            DATETIME NULL,
            motivo_anulacion      VARCHAR(255) NULL,
            creado_en             DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_gastos_suc_fecha (sucursal_id, fecha),
            KEY idx_gastos_colab (colaborador_id, tipo, estado),
            KEY idx_gastos_caja (caja_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(): void
    {
        $this->db->query("DROP TABLE IF EXISTS gastos");
        $this->db->query("DROP TABLE IF EXISTS colaboradores");
    }
}
