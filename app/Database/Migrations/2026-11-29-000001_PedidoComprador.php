<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pedidos de la tienda → comprador en la ciudad:
 *  - compras.pedido_estado (enviado | en_compra | comprado), quién compró y cuándo.
 *  - compras_detalle.comprado (0 = falta, 1 = comprado, 2 = no se encontró) y cantidad_pedida
 *    (lo que pidió la tienda, porque `cantidad` pasa a ser lo realmente comprado).
 *  - Rol `comprador` en users.rol (trabaja solo desde la app del celular).
 *   php spark migrate
 */
class PedidoComprador extends Migration
{
    public function up(): void
    {
        $this->db->query("ALTER TABLE compras
            ADD COLUMN pedido_estado VARCHAR(15) NULL AFTER pedido_texto,
            ADD COLUMN comprador_id INT NULL AFTER pedido_estado,
            ADD COLUMN fecha_comprado DATETIME NULL AFTER comprador_id");
        $this->db->query("ALTER TABLE compras_detalle
            ADD COLUMN comprado TINYINT NOT NULL DEFAULT 0 AFTER cantidad_recibida,
            ADD COLUMN cantidad_pedida DECIMAL(12,2) NULL AFTER comprado");
        // Los pedidos que ya estaban esperando mercancía quedan como "enviado"
        $this->db->query("UPDATE compras SET pedido_estado = 'enviado' WHERE origen = 'pedido' AND estado = 'pendiente'");
        $this->db->query("ALTER TABLE users MODIFY rol ENUM('vendedor','encargado','cajero','supervisor','gerente','auditor','superadmin','comprador') NOT NULL DEFAULT 'cajero'");
    }

    public function down(): void
    {
        $this->db->query("UPDATE users SET rol = 'cajero' WHERE rol = 'comprador'");
        $this->db->query("ALTER TABLE users MODIFY rol ENUM('vendedor','encargado','cajero','supervisor','gerente','auditor','superadmin') NOT NULL DEFAULT 'cajero'");
        $this->db->query("ALTER TABLE compras_detalle DROP COLUMN cantidad_pedida, DROP COLUMN comprado");
        $this->db->query("ALTER TABLE compras DROP COLUMN fecha_comprado, DROP COLUMN comprador_id, DROP COLUMN pedido_estado");
    }
}
