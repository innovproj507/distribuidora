<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Historial de costos por producto y tienda (tabla costos_historial). Se llama desde donde cambia
 * el costo: recepción de compras, ingreso manual de stock con costo, edición del costo y
 * recepción de traslados (origen 'traslado').
 * Nunca lanza: un fallo aquí no debe frenar una compra ni una venta.
 */
class CostoHistorial
{
    public static function registrar(
        int $productoId,
        int $sucursalId,
        ?int $depositoId,
        ?float $anterior,
        float $nuevo,
        ?float $promedio,
        ?float $cantidad,
        string $origen,
        ?int $compraId = null,
        ?int $proveedorId = null
    ): void {
        if ($nuevo <= 0 || $productoId <= 0 || $sucursalId <= 0) {
            return;
        }
        try {
            Db::insert('costos_historial', [
                'producto_id'    => $productoId,
                'sucursal_id'    => $sucursalId,
                'deposito_id'    => $depositoId,
                'compra_id'      => $compraId,
                'proveedor_id'   => $proveedorId ?: null,
                'costo_anterior' => $anterior,
                'costo_nuevo'    => $nuevo,
                'costo_promedio' => $promedio,
                'cantidad'       => $cantidad,
                'origen'         => $origen,
                'usuario_id'     => Auth::id() ?: null,
                'fecha'          => date('Y-m-d H:i:s'),
            ]);
        } catch (\Throwable $e) {
            log_message('error', 'CostoHistorial: ' . $e->getMessage());
        }
    }

    /** Sucursal a la que pertenece un depósito (0 si no existe). */
    public static function sucursalDeDeposito(int $depositoId): int
    {
        return (int) (Db::value("SELECT sucursal_id FROM depositos WHERE deposito_id = ?", [$depositoId]) ?? 0);
    }
}
