<?php
/**
 * Pestañas del producto (estilo Stock Manager): se incluye en el detalle, la gráfica y los historiales.
 * @var int    $productoId
 * @var string $activa  detalle | grafica | ventas | cotizaciones | compras | traslados | ajustes
 */
use App\Libraries\Auth;

$pestanas = [
    ['detalle',      'Detalles de Producto', "/inventario/{$productoId}",              true],
    ['grafica',      'Gráfica',              "/inventario/{$productoId}/grafica",      Auth::can('productos.ver')],
    ['ventas',       'Ventas',               "/inventario/{$productoId}/ventas",       Auth::can('ventas.ver')],
    ['cotizaciones', 'Cotizaciones',         "/inventario/{$productoId}/cotizaciones", Auth::can('cotizaciones.ver')],
    ['compras',      'Compras',              "/inventario/{$productoId}/compras",      Auth::can('compras.ver')],
    ['traslados',    'Traslados',            "/inventario/{$productoId}/traslados",    Auth::can('traslados.ver')],
    ['ajustes',      'Ajustes de Cantidad',  "/inventario/{$productoId}/ajustes",      Auth::can('inventario.ver') || Auth::can('productos.ver')],
];
?>
<style>
    .pt-tabs { display:flex; flex-wrap:wrap; gap:0; background:#f5f5f5; border-bottom:1px solid #ddd; padding:8px 8px 0; font-family:"Ubuntu","Inter",sans-serif; }
    .pt-tab { padding:.6rem 1rem; font-size:.9rem; color:#14532d; text-decoration:none; border:1px solid transparent; border-bottom:0; margin-bottom:-1px; border-radius:4px 4px 0 0; }
    .pt-tab:hover { background:#eaeaea; }
    .pt-tab.activa { background:#fff; color:#333; border-color:#ddd; font-weight:500; }
    @media print { .pt-tabs { display:none; } }
</style>
<nav class="pt-tabs" aria-label="Secciones del producto">
    <?php foreach ($pestanas as [$clave, $texto, $url, $ver]): if (!$ver) continue; ?>
    <a href="<?= $url ?>" class="pt-tab <?= $clave === $activa ? 'activa' : '' ?>"><?= $texto ?></a>
    <?php endforeach; ?>
</nav>
