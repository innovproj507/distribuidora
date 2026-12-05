<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Devolver unidades sueltas de una línea vendida por caja (2 latas de una caja de 24 = 0.0833 cajas):
 * la cantidad devuelta se guarda con 4 decimales.
 *   php spark migrate
 */
class DevolucionesDecimales extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE ventas_detalle MODIFY cantidad_devuelta DECIMAL(14,4) NOT NULL DEFAULT 0");
        $this->db->query("ALTER TABLE ventas_devoluciones MODIFY cantidad DECIMAL(14,4) NOT NULL");
    }

    public function down(): void
    {
        $this->db->query("ALTER TABLE ventas_detalle MODIFY cantidad_devuelta DECIMAL(12,2) NOT NULL DEFAULT 0");
        $this->db->query("ALTER TABLE ventas_devoluciones MODIFY cantidad DECIMAL(12,2) NOT NULL");
    }
}
