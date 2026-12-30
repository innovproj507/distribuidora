<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>
<?php
use App\Libraries\GastoService;
$m = fn ($v) => '$' . number_format((float) $v, 2);
$variasTiendas = count(array_unique(array_column($colabs, 'sucursal_id'))) > 1;
$sucActual = (int) (session('sucursal_actual')['sucursal_id'] ?? 0);
?>
<div x-data="{ form: null }">

<div class="flex flex-wrap gap-2 mb-4">
    <?php if ($gestionar): ?><button type="button" @click="form = { id: 0, nombre: '', cargo: '', telefono: '', sueldo: '', por_dia: 0, sucursal: <?= $sucActual ?>, notas: '', activo: 1 }" class="inline-flex items-center gap-2 px-4 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600"><i class="fas fa-user-plus"></i> Nuevo colaborador</button><?php endif; ?>
    <a href="/gastos/pagar" class="inline-flex items-center gap-2 px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold hover:bg-emerald-700"><i class="fas fa-user-check"></i> Pagar quincena</a>
    <a href="/gastos" class="inline-flex items-center gap-2 px-4 py-2 bg-white border border-gray-200 text-gray-700 rounded-lg text-sm font-semibold hover:bg-gray-50"><i class="fas fa-list"></i> Gastos</a>
</div>

<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-x-auto">
    <table class="min-w-full text-sm">
        <thead><tr class="text-xs font-semibold text-gray-500 uppercase tracking-wider text-left bg-gray-50">
            <th class="px-4 py-3">Colaborador</th><?php if ($variasTiendas): ?><th class="px-4 py-3">Tienda</th><?php endif; ?>
            <th class="px-4 py-3 text-right">Sueldo quincena</th><th class="px-4 py-3 text-right">Adelantos pendientes</th><th class="px-4 py-3 text-right">Guardado</th><th class="px-4 py-3">Última quincena pagada</th><th class="px-4 py-3"></th>
        </tr></thead>
        <tbody class="divide-y divide-gray-50">
        <?php foreach ($colabs as $c): $pagadaActual = $c['ultimo'] && $c['ultimo']['periodo'] === $periodoActual; ?>
            <tr class="hover:bg-gray-50 cursor-pointer <?= (int) $c['activo'] ? '' : 'opacity-50' ?>" onclick="location.href='/gastos/colaboradores/<?= (int) $c['colaborador_id'] ?>'">
                <td class="px-4 py-2.5"><div class="font-semibold text-gray-800"><?= esc($c['nombre']) ?><?= (int) $c['activo'] ? '' : ' <span class="text-xs font-normal text-gray-500">(inactivo)</span>' ?></div><div class="text-xs text-gray-500"><?= esc($c['cargo']) ?></div></td>
                <?php if ($variasTiendas): ?><td class="px-4 py-2.5"><?= esc($c['sucursal']) ?></td><?php endif; ?>
                <td class="px-4 py-2.5 text-right font-semibold whitespace-nowrap"><?= (int) $c['por_dia'] ? '<span class="font-normal text-gray-500">por día</span>' : $m($c['sueldo_quincenal']) ?></td>
                <td class="px-4 py-2.5 text-right <?= $c['adelantos'] > 0 ? 'font-semibold text-amber-600' : 'text-gray-300' ?>"><?= $c['adelantos'] > 0 ? $m($c['adelantos']) : '—' ?></td>
                <td class="px-4 py-2.5 text-right <?= $c['guardado'] > 0 ? 'font-semibold text-emerald-700' : 'text-gray-300' ?>"><?= $c['guardado'] > 0 ? $m($c['guardado']) : '—' ?></td>
                <td class="px-4 py-2.5 text-xs">
                    <?php if ($c['ultimo']): ?>
                        <span class="<?= $pagadaActual ? 'text-emerald-700 font-semibold' : 'text-gray-600' ?>"><?= $pagadaActual ? '<i class="fas fa-check mr-1"></i>' : '' ?><?= esc(GastoService::nombrePeriodo($c['ultimo']['periodo'])) ?></span>
                    <?php else: ?><span class="text-gray-400">Nunca</span><?php endif; ?>
                </td>
                <td class="px-4 py-2.5 text-right whitespace-nowrap" data-no-fila>
                    <?php if ((int) $c['activo'] && (int) $c['por_dia']): ?>
                    <a href="/gastos/nuevo?tipo=<?= esc($c['trabajo'], 'attr') ?>&colaborador=<?= (int) $c['colaborador_id'] ?>" title="Pagarle un día o viaje" class="inline-flex w-8 h-8 rounded-lg items-center justify-center bg-cyan-50 text-cyan-700 hover:bg-cyan-600 hover:text-white" onclick="event.stopPropagation()"><i class="fas fa-ship"></i></a>
                    <?php elseif ((int) $c['activo']): ?>
                    <a href="/gastos/nuevo?tipo=adelanto&colaborador=<?= (int) $c['colaborador_id'] ?>" title="Dar adelanto" class="inline-flex w-8 h-8 rounded-lg items-center justify-center bg-amber-50 text-amber-600 hover:bg-amber-500 hover:text-white" onclick="event.stopPropagation()"><i class="fas fa-hand-holding-dollar"></i></a>
                    <?php if (!$pagadaActual): ?><a href="/gastos/pagar?colaborador=<?= (int) $c['colaborador_id'] ?>" title="Pagar quincena" class="inline-flex w-8 h-8 rounded-lg items-center justify-center bg-emerald-50 text-emerald-600 hover:bg-emerald-600 hover:text-white" onclick="event.stopPropagation()"><i class="fas fa-user-check"></i></a><?php endif; ?>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$colabs): ?><tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">No hay colaboradores<?= $gestionar ? '. Agrega el primero con "Nuevo colaborador".' : '.' ?></td></tr><?php endif; ?>
        </tbody>
    </table>
</div>

<?php if ($gestionar): ?><?= view('gastos/_form_colaborador', ['sucursales' => $sucursales]) ?><?php endif; ?>
</div>
<?php $this->endSection(); ?>
