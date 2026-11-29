<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Fotos de la factura del proveedor de una compra (la sube el comprador en la ciudad): lista JSON de
 * rutas relativas dentro de writable/uploads/comprobantes/.
 *   php spark migrate
 */
class CompraFacturaFotos extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE compras ADD COLUMN comprobantes TEXT NULL AFTER pedido_texto");
    }

    public function down(): void
    {
        $this->db->query("ALTER TABLE compras DROP COLUMN comprobantes");
    }
}
