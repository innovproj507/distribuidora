<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Pago por día o viaje (motoristas, ayudantes, marineros) con la opción de dejarlo guardado.
 *  - colaboradores.por_dia: cobra por día/viaje, no por quincena.
 *  - colaboradores.cliente_id: su cuenta de cliente; lo guardado es saldo a favor de esa cuenta.
 *  - gastos.cobro_id: el cobro 'PAGO GUARDADO' creado al guardar el pago.
 *   php spark migrate
 */
class PagoPorViaje extends Migration
{
    private const COLUMNAS = [
        'colaboradores' => ['por_dia' => 'TINYINT(1) NOT NULL DEFAULT 0', 'cliente_id' => 'INT NULL'],
        'gastos'        => ['cobro_id' => 'INT NULL'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNAS as $tabla => $nuevas) {
            foreach ($nuevas as $columna => $tipo) {
                // Sin fieldExists(): usa la caché de columnas y no vería lo recién agregado
                if (!$this->db->query("SHOW COLUMNS FROM {$tabla} LIKE '{$columna}'")->getNumRows()) {
                    $this->db->query("ALTER TABLE {$tabla} ADD COLUMN {$columna} {$tipo}");
                }
            }
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNAS as $tabla => $columnas) {
            $this->forge->dropColumn($tabla, array_keys($columnas));
        }
    }
}
