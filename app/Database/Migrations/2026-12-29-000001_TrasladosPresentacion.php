<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Presentación en que se escribió cada línea de traslado (Saco de 250, Caja de 12…), para que quien
 * recibe la vea como se envió. cantidad/cantidad_recibida siguen en unidades base.
 *   php spark migrate
 */
class TrasladosPresentacion extends Migration
{
    public function up(): void
    {
        $this->db->query(
            "ALTER TABLE traslados_detalle
             ADD COLUMN presentacion VARCHAR(50) NULL AFTER cantidad,
             ADD COLUMN factor_presentacion DECIMAL(12,2) NOT NULL DEFAULT 1 AFTER presentacion"
        );
    }

    public function down(): void
    {
        $this->db->query("ALTER TABLE traslados_detalle DROP COLUMN presentacion, DROP COLUMN factor_presentacion");
    }
}
