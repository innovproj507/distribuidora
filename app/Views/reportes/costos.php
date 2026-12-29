<?php
$this->extend('layouts/app');

$dinero = fn ($v) => '$' . number_format((float) $v, 4);
$din2   = fn ($v) => '$' . number_format((float) $v, 2);
$campo  = 'w-full py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none';
$origenes = ['compra' => 'Compra', 'stock' => 'Ingreso manual', 'manual' => 'Cambio de costo', 'traslado' => 'Traslado'];
$qs = array_filter(['sucursal' => $sucursal_filtro ?: null, 'desde' => $desde, 'hasta' => $hasta, 'q' => $q, 'categoria' => $categoria ?: null, 'solo_cambios' => $solo_cambios ? 1 : null], fn ($v) => $v !== null && $v !== '');
?>
<?php $this->section('extra_css'); ?><?= view('reportes/_imprimir') ?><?php $this->endSection(); ?>
<?php $this->section('content'); ?>

<form method="GET" class="no-print bg-white rounded-2xl border border-gray-100 shadow-sm p-4 mb-4 flex flex-wrap items-end gap-4">
    <?= view('reportes/_sucursal', ['sucursales_reporte' => $sucursales_reporte ?? [], 'sucursal_filtro' => $sucursal_filtro ?? 0]) ?>
    <div>
        <label class="block text-xs font-semibold text-gray-500 mb-1">Desde</label>
        <input type="date" name="desde" value="<?= esc($desde, 'attr') ?>" class="<?= $campo ?>">
    </div>
    <div>
        <label class="block text-xs font-semibold text-gray-500 mb-1">Hasta</label>
        <input type="date" name="hasta" value="<?= esc($hasta, 'attr') ?>" class="<?= $campo ?>">
    </div>
    <div class="min-w-48 flex-1">
        <label class="block text-xs font-semibold text-gray-500 mb-1">Producto o código</label>
        <input type="search" name="q" value="<?= esc($q, 'attr') ?>" placeholder="Buscar…" class="<?= $campo ?>">
    </div>
    <div>
        <label class="block text-xs font-semibold text-gray-500 mb-1">Categoría</label>
        <select name="categoria" class="<?= $campo ?>">
            <option value="">Todas</option>
            <?php foreach ($categorias as $c): ?>
            <option value="<?= (int) $c['categoria_id'] ?>" <?= (int) $categoria === (int) $c['categoria_id'] ? 'selected' : '' ?>><?= esc($c['nombre']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <label class="flex items-center gap-2 text-sm text-gray-600 pb-1.5"><input type="checkbox" name="solo_cambios" value="1" <?= $solo_cambios ? 'checked' : '' ?>> Solo donde cambió</label>
    <div class="flex gap-2">
        <button class="px-4 py-2 bg-sky-600 text-white rounded-lg text-sm font-semibold hover:bg-sky-700">Ver</button>
        <a href="/reportes/costos?<?= esc(http_build_query($qs + ['formato' => 'xlsx']), 'attr') ?>" class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold hover:bg-emerald-700 shadow-sm"><i class="fas fa-file-excel"></i> Excel</a>
        <button type="button" onclick="window.print()" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 rounded-lg text-sm font-semibold hover:bg-gray-50"><i class="fas fa-print"></i> Imprimir</button>
    </div>
</form>

<div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-4">
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4"><p class="text-[11px] text-gray-400 uppercase font-semibold">Registros</p><p class="text-2xl font-bold text-gray-800"><?= count($filas) ?></p></div>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4"><p class="text-[11px] text-gray-400 uppercase font-semibold">Productos distintos</p><p class="text-2xl font-bold text-gray-800"><?= (int) $resumen['productos'] ?></p></div>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4"><p class="text-[11px] text-gray-400 uppercase font-semibold">Subió el costo</p><p class="text-2xl font-bold text-red-600"><?= (int) $resumen['suben'] ?></p></div>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4"><p class="text-[11px] text-gray-400 uppercase font-semibold">Bajó el costo</p><p class="text-2xl font-bold text-emerald-600"><?= (int) $resumen['bajan'] ?></p></div>
</div>

<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-xs uppercase text-gray-500">
            <tr>
                <th class="px-4 py-3 text-left">Fecha</th>
                <th class="px-4 py-3 text-left">Producto</th>
                <th class="px-4 py-3 text-left">Tienda</th>
                <th class="px-4 py-3 text-left">Origen</th>
                <th class="px-4 py-3 text-right">Costo anterior</th>
                <th class="px-4 py-3 text-right">Costo nuevo</th>
                <th class="px-4 py-3 text-right">Variación</th>
                <th class="px-4 py-3 text-right">Promedio</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
        <?php foreach ($filas as $f): ?>
            <tr>
                <td class="px-4 py-2 text-gray-600 whitespace-nowrap"><?= date('d/m/Y H:i', strtotime($f['fecha'])) ?></td>
                <td class="px-4 py-2"><a href="/inventario/<?= (int) $f['producto_id'] ?>" class="font-medium text-gray-800 hover:text-sky-600"><?= esc($f['nombre']) ?></a>
                    <span class="block text-[11px] text-gray-400 font-mono"><?= esc($f['codigo']) ?> · <?= esc($f['categoria']) ?></span></td>
                <td class="px-4 py-2 text-gray-600"><?= esc($f['sucursal']) ?></td>
                <td class="px-4 py-2 text-xs text-gray-600"><?= esc($origenes[$f['origen']] ?? $f['origen']) ?>
                    <?php if ($f['compra']): ?><a href="/compras/<?= (int) $f['compra_id'] ?>" class="block font-mono text-sky-600"><?= esc($f['compra']) ?></a><?php endif; ?>
                    <?php if ($f['proveedor']): ?><span class="block text-gray-400"><?= esc($f['proveedor']) ?></span><?php endif; ?></td>
                <td class="px-4 py-2 text-right font-mono text-gray-500"><?= $f['costo_anterior'] !== null ? $dinero($f['costo_anterior']) : '—' ?></td>
                <td class="px-4 py-2 text-right font-mono font-semibold"><?= $dinero($f['costo_nuevo']) ?></td>
                <td class="px-4 py-2 text-right font-mono text-xs <?= $f['dif'] > 0.00005 ? 'text-red-600' : ($f['dif'] < -0.00005 ? 'text-emerald-600' : 'text-gray-400') ?>">
                    <?php if ($f['costo_anterior'] === null): ?>—<?php elseif (abs($f['dif']) < 0.00005): ?>igual<?php else: ?>
                        <?= $f['dif'] > 0 ? '▲' : '▼' ?> <?= $din2(abs($f['dif'])) ?> (<?= number_format(abs($f['pct']), 1) ?>%)<?php endif; ?></td>
                <td class="px-4 py-2 text-right font-mono text-gray-500"><?= $f['costo_promedio'] !== null ? $dinero($f['costo_promedio']) : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$filas): ?>
            <tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">No hay cambios de costo en ese período.</td></tr>
        <?php endif; ?>
        </tbody>
    </table>
</div>
<?php if (count($filas) >= 1000): ?><p class="text-xs text-gray-400 mt-2">Se muestran los 1000 más recientes; acota las fechas o el producto para ver otros.</p><?php endif; ?>

<?php $this->endSection(); ?>
