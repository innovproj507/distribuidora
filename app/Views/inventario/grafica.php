<?php
/**
 * Gráfica del producto: ventas y compras mes a mes (últimos 12 meses).
 * @var array $producto $meses
 * @var int $productoId
 */
$this->extend('layouts/app');
$this->section('content');

$nombre = (string) ($producto['nombre'] ?? '');
$nombresMes = ['01' => 'Ene', '02' => 'Feb', '03' => 'Mar', '04' => 'Abr', '05' => 'May', '06' => 'Jun', '07' => 'Jul', '08' => 'Ago', '09' => 'Sep', '10' => 'Oct', '11' => 'Nov', '12' => 'Dic'];
$etiquetas = array_map(fn ($x) => $nombresMes[substr($x['mes'], 5, 2)] . ' ' . substr($x['mes'], 2, 2), $meses);
$totVentas  = array_sum(array_column($meses, 'ventas'));
$totMonto   = array_sum(array_column($meses, 'ventas_monto'));
$totCompras = array_sum(array_column($meses, 'compras'));
$n = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
?>
<div class="w-full" style="font-family:'Ubuntu','Inter',sans-serif">
<div class="bg-white border border-gray-200 rounded-md overflow-hidden mb-4">
    <?= view('inventario/_tabs_producto', ['productoId' => $productoId, 'activa' => 'grafica']) ?>

    <div class="flex items-center justify-between gap-3 px-4 py-2.5 border-b border-gray-200" style="background:#f9f9f9">
        <h1 class="flex items-center gap-2 font-bold text-lg" style="color:#14532d"><i class="far fa-file-lines"></i><?= esc($nombre) ?></h1>
    </div>
    <div class="px-4 py-2.5 border-b border-gray-200 text-sm text-gray-700" style="background:#f5f5f5">Gráfica: ventas y compras de los últimos 12 meses</div>

    <div class="p-4">
        <p class="mb-3 text-sm text-gray-600">
            <b><?= $n($totVentas) ?></b> unidades vendidas · <b>$<?= number_format($totMonto, 2) ?></b> · <b><?= $n($totCompras) ?></b> unidades compradas
        </p>
        <div class="h-80"><canvas id="grafica-producto"></canvas></div>
    </div>
</div>
</div>
<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script>
    new Chart(document.getElementById('grafica-producto').getContext('2d'), {
        type: 'bar',
        data: {
            labels: <?= json_encode($etiquetas, JSON_UNESCAPED_UNICODE) ?>,
            datasets: [
                { label: 'Unidades vendidas', data: <?= json_encode(array_column($meses, 'ventas')) ?>, backgroundColor: '#14532d', borderRadius: 4 },
                { label: 'Unidades compradas', data: <?= json_encode(array_column($meses, 'compras')) ?>, backgroundColor: '#2e9e4f', borderRadius: 4 }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'bottom' } },
            scales: { y: { beginAtZero: true }, x: { grid: { display: false } } }
        }
    });
</script>
<?php $this->endSection(); ?>
