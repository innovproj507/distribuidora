<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>
<?php
use App\Libraries\GastoService;
$m = fn ($v) => '$' . number_format((float) $v, 2);
$tipos = GastoService::TIPOS;
?>

<div x-data="{ anular: null, motivo: '' }">

<div class="flex flex-wrap gap-2 mb-4">
    <a href="/gastos/nuevo" class="inline-flex items-center gap-2 px-4 py-2 bg-rose-500 text-white rounded-lg text-sm font-semibold hover:bg-rose-600"><i class="fas fa-plus"></i> Registrar gasto</a>
    <a href="/gastos/nuevo?tipo=adelanto" class="inline-flex items-center gap-2 px-4 py-2 bg-amber-500 text-white rounded-lg text-sm font-semibold hover:bg-amber-600"><i class="fas fa-hand-holding-dollar"></i> Adelanto / vale</a>
    <a href="/gastos/pagar" class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold hover:bg-emerald-700"><i class="fas fa-user-check"></i> Pagar quincena</a>
    <a href="/gastos/colaboradores" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 rounded-lg text-sm font-semibold hover:bg-gray-50"><i class="fas fa-id-badge"></i> Colaboradores</a>
</div>

<form method="GET" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 mb-4 flex flex-wrap items-end gap-3">
    <div><label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-calendar-day mr-1"></i>Desde</label><input type="date" name="desde" value="<?= esc($desde, 'attr') ?>" class="py-1.5 text-sm border-0 border-b border-gray-200 focus:ring-0 focus:border-sky-400"></div>
    <div><label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-calendar-check mr-1"></i>Hasta</label><input type="date" name="hasta" value="<?= esc($hasta, 'attr') ?>" class="py-1.5 text-sm border-0 border-b border-gray-200 focus:ring-0 focus:border-sky-400"></div>
    <div><label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-tag mr-1"></i>Tipo</label>
        <select name="tipo" class="py-1.5 text-sm border-0 border-b border-gray-200 focus:ring-0 focus:border-sky-400">
            <option value="">Todos</option>
            <?php foreach ($tipos as $k => $t): ?><option value="<?= $k ?>" <?= $tipo === $k ? 'selected' : '' ?>><?= esc($t[0]) ?></option><?php endforeach; ?>
        </select></div>
    <div><label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-circle-half-stroke mr-1"></i>Estado</label>
        <select name="estado" class="py-1.5 text-sm border-0 border-b border-gray-200 focus:ring-0 focus:border-sky-400">
            <option value="activo" <?= $estado === 'activo' ? 'selected' : '' ?>>Vigentes</option>
            <option value="anulado" <?= $estado === 'anulado' ? 'selected' : '' ?>>Anulados</option>
            <option value="todos" <?= $estado === 'todos' ? 'selected' : '' ?>>Todos</option>
        </select></div>
    <?php if ($puedeTodas): ?>
    <div><label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-store mr-1"></i>Tienda</label>
        <select name="sucursal" class="py-1.5 text-sm border-0 border-b border-gray-200 focus:ring-0 focus:border-sky-400">
            <option value="">La tienda activa</option>
            <option value="todas" <?= $sucursalSel === 'todas' ? 'selected' : '' ?>>Todas las tiendas</option>
            <?php foreach (session('sucursales_disponibles') ?? [] as $s): ?><option value="<?= (int) $s['sucursal_id'] ?>" <?= $sucursalSel === (string) $s['sucursal_id'] ? 'selected' : '' ?>><?= esc($s['nombre']) ?></option><?php endforeach; ?>
        </select></div>
    <?php endif; ?>
    <button class="px-4 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600"><i class="fas fa-filter mr-1"></i> Filtrar</button>
</form>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-4 mb-4">
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 <?= $resultado ? '' : 'lg:col-span-3' ?>">
        <div class="flex items-center justify-between mb-2">
            <h3 class="text-sm font-bold text-gray-700"><i class="fas fa-chart-pie mr-1 text-rose-500"></i>Gastos del periodo</h3>
            <span class="text-xl font-bold text-rose-600"><?= $m($total) ?></span>
        </div>
        <?php if (!$porTipo): ?><p class="text-sm text-gray-400">Sin gastos.</p><?php endif; ?>
        <?php foreach ($porTipo as $k => $v): [$nom, $ico, $col] = $tipos[$k] ?? [$k, 'fa-receipt', 'bg-gray-100 text-gray-700']; ?>
            <div class="flex items-center justify-between py-1 text-sm">
                <span class="inline-flex items-center gap-2"><span class="w-6 h-6 rounded-md inline-flex items-center justify-center <?= $col ?>"><i class="fas <?= $ico ?> text-[11px]"></i></span><?= esc($nom) ?></span>
                <span class="font-semibold text-gray-800"><?= $m($v) ?></span>
            </div>
        <?php endforeach; ?>
    </div>
    <?php if ($resultado): ?>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 lg:col-span-2">
        <h3 class="text-sm font-bold text-gray-700 mb-3"><i class="fas fa-scale-balanced mr-1 text-emerald-600"></i>Resultado del periodo <span class="font-normal text-gray-400">(ventas − costo de lo vendido − gastos)</span></h3>
        <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-center">
            <div class="rounded-xl bg-gray-50 p-3"><div class="text-xs text-gray-500">Ventas</div><div class="font-bold text-gray-800"><?= $m($resultado['ventas']) ?></div></div>
            <div class="rounded-xl bg-gray-50 p-3"><div class="text-xs text-gray-500">Costo de lo vendido</div><div class="font-bold text-gray-800">− <?= $m($resultado['costo']) ?></div></div>
            <div class="rounded-xl bg-gray-50 p-3"><div class="text-xs text-gray-500">Gastos</div><div class="font-bold text-rose-600">− <?= $m($resultado['gastos']) ?></div></div>
            <div class="rounded-xl p-3 <?= $resultado['neta'] >= 0 ? 'bg-emerald-50' : 'bg-red-50' ?>"><div class="text-xs text-gray-500">Ganancia real</div><div class="font-bold text-lg <?= $resultado['neta'] >= 0 ? 'text-emerald-700' : 'text-red-600' ?>"><?= ($resultado['neta'] < 0 ? '−' : '') . $m(abs($resultado['neta'])) ?></div></div>
        </div>
        <p class="text-xs text-gray-400 mt-2">El costo de lo vendido sale del costo de cada producto; si un costo está mal cargado, la ganancia también.</p>
    </div>
    <?php endif; ?>
</div>

<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead><tr class="text-xs font-semibold text-gray-500 uppercase tracking-wider text-left bg-gray-50">
            <th class="px-4 py-3">Nº</th><th class="px-4 py-3">Fecha</th><th class="px-4 py-3">Tipo</th><th class="px-4 py-3">Detalle</th>
            <th class="px-4 py-3">Pago</th><th class="px-4 py-3 text-right">Monto</th><th class="px-4 py-3">Registró</th><th class="px-4 py-3"></th>
        </tr></thead>
        <tbody class="divide-y divide-gray-50">
        <?php foreach ($gastos as $g): $anulado = $g['estado'] !== 'activo'; [$nom, $ico, $col] = $tipos[$g['tipo']] ?? [$g['tipo'], 'fa-receipt', 'bg-gray-100 text-gray-700']; ?>
            <tr class="<?= $anulado ? 'opacity-50' : '' ?>">
                <td class="px-4 py-2.5 font-semibold text-gray-700 whitespace-nowrap"><?= GastoService::numero((int) $g['gasto_id']) ?></td>
                <td class="px-4 py-2.5 whitespace-nowrap"><div><?= date('d/m/Y', strtotime($g['fecha'])) ?></div><div class="text-xs text-gray-400"><?= date('H:i', strtotime($g['fecha'])) ?><?= $sucursalSel === 'todas' ? ' · ' . esc($g['sucursal']) : '' ?></div></td>
                <td class="px-4 py-2.5 whitespace-nowrap"><span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold <?= $col ?>"><i class="fas <?= $ico ?> text-[10px]"></i> <?= esc($nom) ?></span></td>
                <td class="px-4 py-2.5">
                    <?php if ($g['colaborador']): ?><a href="/gastos/colaboradores/<?= (int) $g['colaborador_id'] ?>" class="font-semibold text-sky-700 hover:underline"><?= esc($g['colaborador']) ?></a><?php endif; ?>
                    <?php if ($g['tipo'] === 'adelanto' && !$anulado): ?>
                        <span class="text-xs <?= $g['descontado_en'] ? 'text-gray-400' : 'text-amber-600 font-semibold' ?>"><?= $g['descontado_en'] ? '· descontado en ' . GastoService::numero((int) $g['descontado_en']) : '· pendiente de descontar' ?></span>
                    <?php endif; ?>
                    <?php if ($g['tipo'] !== 'salario' || !$g['colaborador']): ?><div class="text-xs text-gray-500"><?= esc($g['descripcion']) ?></div><?php else: ?><div class="text-xs text-gray-500"><?= esc(preg_replace('/^(Quincena .*?) · [^·]+?(?= ·|$)/u', '$1', (string) $g['descripcion'])) ?></div><?php endif; ?>
                    <?php if ($anulado): ?><div class="text-xs text-red-500">Anulado: <?= esc($g['motivo_anulacion']) ?></div><?php endif; ?>
                </td>
                <td class="px-4 py-2.5 whitespace-nowrap text-xs">
                    <div class="font-semibold text-gray-700"><?= esc(GastoService::nombreForma($g['forma_pago'])) ?></div>
                    <div class="text-gray-400"><?= $g['caja_id'] ? 'de la caja #' . (int) $g['caja_id'] : ($g['forma_pago'] === 'EFECTIVO' ? 'fuera de la caja' : esc($g['referencia'] ?? '')) ?></div>
                </td>
                <td class="px-4 py-2.5 text-right font-bold whitespace-nowrap <?= $anulado ? 'line-through text-gray-400' : 'text-gray-900' ?>"><?= $m($g['monto']) ?></td>
                <td class="px-4 py-2.5 text-xs text-gray-500"><?= esc($g['usuario']) ?></td>
                <td class="px-4 py-2.5 whitespace-nowrap text-right">
                    <?php if ($g['comprobante']): ?><a href="/gastos/<?= (int) $g['gasto_id'] ?>/comprobante" target="_blank" title="Ver recibo" class="inline-flex w-8 h-8 rounded-lg items-center justify-center bg-sky-50 text-sky-600 hover:bg-sky-500 hover:text-white"><i class="fas fa-paperclip"></i></a><?php endif; ?>
                    <?php if ($gestionar && !$anulado): ?><button type="button" title="Anular" @click="anular = { id: <?= (int) $g['gasto_id'] ?>, n: '<?= GastoService::numero((int) $g['gasto_id']) ?>', caja: <?= $g['caja_id'] ? 'true' : 'false' ?>, guardado: <?= $g['cobro_id'] ? 'true' : 'false' ?> }; motivo = ''" class="inline-flex w-8 h-8 rounded-lg items-center justify-center bg-red-50 text-red-500 hover:bg-red-500 hover:text-white"><i class="fas fa-ban"></i></button><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$gastos): ?><tr><td colspan="8" class="px-4 py-10 text-center text-gray-400">No hay gastos en este periodo.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<!-- Anular -->
<div x-show="anular" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="anular = null">
    <form method="POST" :action="'/gastos/' + (anular ? anular.id : 0) + '/anular'" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5" @click.outside="anular = null">
        <?= csrf_field() ?>
        <h3 class="text-lg font-bold text-gray-800 mb-1">Anular gasto <span x-text="anular?.n"></span></h3>
        <p class="text-sm text-gray-500 mb-3" x-show="anular?.caja">El dinero vuelve a entrar en la caja (si sigue abierta).</p>
        <p class="text-sm text-gray-500 mb-3" x-show="anular?.guardado">Se quita de lo que la persona tiene guardado (no se puede si ya lo usó o se le entregó).</p>
        <label class="form-label">¿Por qué se anula?</label>
        <input type="text" name="motivo" x-model="motivo" required maxlength="200" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" placeholder="Se registró dos veces, monto equivocado…">
        <div class="flex justify-end gap-2 mt-4">
            <button type="button" @click="anular = null" class="px-4 py-2 rounded-lg text-sm bg-gray-100 text-gray-700">Cancelar</button>
            <button class="px-4 py-2 rounded-lg text-sm bg-red-500 text-white font-semibold" :disabled="!motivo.trim()">Anular</button>
        </div>
    </form>
</div>

</div>
<?php $this->endSection(); ?>
