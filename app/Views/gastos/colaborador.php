<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>
<?php
use App\Libraries\GastoService;
$m = fn ($v) => '$' . number_format((float) $v, 2);
$totalPend = array_sum(array_map(fn ($a) => (float) $a['monto'], $pendientes));
$tipos = GastoService::TIPOS;
$porDia = (bool) (int) $c['por_dia'];
$conGuardado = $porDia || ($cliente && $favor > 0);
$formJs = [
    'id' => (int) $c['colaborador_id'], 'nombre' => $c['nombre'], 'cargo' => (string) $c['cargo'], 'telefono' => (string) $c['telefono'],
    'sueldo' => (float) $c['sueldo_quincenal'], 'por_dia' => (int) $c['por_dia'], 'sucursal' => (int) $c['sucursal_id'], 'notas' => (string) $c['notas'], 'activo' => (int) $c['activo'],
];
?>
<div x-data="{ form: null, entregar: false, editar: <?= esc(json_encode($formJs), 'attr') ?> }">

<div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-4">
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <div class="text-xs text-gray-500"><?= $porDia ? 'Forma de cobro' : 'Sueldo por quincena' ?></div>
        <div class="text-2xl font-bold text-gray-800"><?= $porDia ? 'Por día o viaje' : $m($c['sueldo_quincenal']) ?></div>
        <div class="text-xs text-gray-400 mt-1"><?= esc($c['telefono'] ?: '') ?><?= $c['notas'] ? ' · ' . esc($c['notas']) : '' ?></div>
    </div>
    <?php if (!$porDia): ?>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <div class="text-xs text-gray-500">Adelantos pendientes de descontar</div>
        <div class="text-2xl font-bold <?= $totalPend > 0 ? 'text-amber-600' : 'text-gray-300' ?>"><?= $m($totalPend) ?></div>
        <div class="text-xs text-gray-400 mt-1"><?= count($pendientes) ?> adelanto(s)</div>
    </div>
    <?php endif; ?>
    <?php if ($conGuardado): ?>
    <div class="bg-white rounded-2xl border border-emerald-200 shadow-sm p-4">
        <div class="text-xs text-gray-500">Saldo a favor en su cuenta</div>
        <div class="text-2xl font-bold <?= $favor > 0 ? 'text-emerald-700' : 'text-gray-300' ?>">Tiene guardado <?= $m($favor) ?></div>
        <?php if ($cliente && (float) $cliente['saldo_pendiente'] > 0): ?><div class="text-xs font-semibold text-red-600">Debe <?= $m($cliente['saldo_pendiente']) ?></div><?php endif; ?>
        <?php if ($gestionar && $favor > 0): ?>
        <button type="button" @click="entregar = true" class="mt-2 w-full px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold hover:bg-emerald-700"><i class="fas fa-money-bill-wave mr-1"></i> Entregarle dinero</button>
        <?php endif; ?>
        <?php if ($cliente && $favor > 0): ?><p class="text-xs text-gray-500 mt-2">Si quiere mercancía: véndele en el punto de venta eligiendo a «<?= esc($cliente['nombre']) ?>» y marca «Usar saldo a favor».</p><?php endif; ?>
        <?php if ($cliente && \App\Libraries\Auth::can('clientes.ver')): ?><a href="/clientes/<?= (int) $cliente['cliente_id'] ?>" class="text-xs text-sky-600 underline">Ver su cuenta de cliente</a><?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 flex flex-col gap-2 justify-center">
        <?php if ((int) $c['activo'] && $porDia): ?>
        <a href="/gastos/nuevo?tipo=<?= esc($trabajo, 'attr') ?>&colaborador=<?= (int) $c['colaborador_id'] ?>" class="text-center px-4 py-2 bg-cyan-600 text-white rounded-lg text-sm font-semibold hover:bg-cyan-700"><i class="fas fa-ship mr-1"></i> Pagarle un día o viaje</a>
        <?php elseif ((int) $c['activo']): ?>
        <a href="/gastos/pagar?colaborador=<?= (int) $c['colaborador_id'] ?>" class="text-center px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold hover:bg-emerald-700"><i class="fas fa-user-check mr-1"></i> Pagar quincena</a>
        <a href="/gastos/nuevo?tipo=adelanto&colaborador=<?= (int) $c['colaborador_id'] ?>" class="text-center px-4 py-2 bg-amber-500 text-white rounded-lg text-sm font-semibold hover:bg-amber-600"><i class="fas fa-hand-holding-dollar mr-1"></i> Dar adelanto</a>
        <?php else: ?><p class="text-sm text-gray-500 text-center">Inactivo (ya no trabaja aquí)</p><?php endif; ?>
        <?php if ($gestionar): ?><button type="button" @click="form = editar" class="px-4 py-2 bg-white border border-gray-200 text-gray-700 rounded-lg text-sm font-semibold hover:bg-gray-50"><i class="fas fa-pen mr-1"></i> Editar datos y sueldo</button><?php endif; ?>
    </div>
</div>

<?php if ($movimientos): ?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-x-auto mb-4">
    <div class="px-4 py-3 border-b border-gray-100 font-bold text-gray-700"><i class="fas fa-piggy-bank mr-1 text-emerald-600"></i>Movimientos de lo guardado</div>
    <table class="min-w-full text-sm">
        <tbody class="divide-y divide-gray-50">
        <?php foreach ($movimientos as $mv): ?>
            <tr>
                <td class="px-4 py-2 whitespace-nowrap text-xs text-gray-500"><?= date('d/m/Y', strtotime((string) $mv['fecha'])) ?></td>
                <td class="px-4 py-2"><span class="font-semibold text-gray-800"><?= esc($mv['que']) ?></span><div class="text-xs text-gray-500"><?= esc($mv['detalle']) ?></div></td>
                <td class="px-4 py-2 text-right font-bold whitespace-nowrap <?= $mv['monto'] < 0 ? 'text-rose-600' : 'text-emerald-700' ?>"><?= ($mv['monto'] < 0 ? '−' : '+') . $m(abs($mv['monto'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>
<?php endif; ?>

<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-x-auto">
    <div class="px-4 py-3 border-b border-gray-100 font-bold text-gray-700"><i class="fas fa-clock-rotate-left mr-1 text-gray-400"></i>Pagos y adelantos</div>
    <table class="min-w-full text-sm">
        <thead><tr class="text-xs font-semibold text-gray-500 uppercase tracking-wider text-left bg-gray-50">
            <th class="px-4 py-3">Nº</th><th class="px-4 py-3">Fecha</th><th class="px-4 py-3">Qué</th><th class="px-4 py-3">Pago</th><th class="px-4 py-3 text-right">Monto</th><th class="px-4 py-3">Registró</th><th></th>
        </tr></thead>
        <tbody class="divide-y divide-gray-50">
        <?php foreach ($historial as $g): $anulado = $g['estado'] !== 'activo'; [$nom, $ico, $col] = $tipos[$g['tipo']] ?? [$g['tipo'], 'fa-receipt', 'bg-gray-100 text-gray-700']; ?>
            <tr class="<?= $anulado ? 'opacity-50' : '' ?>">
                <td class="px-4 py-2.5 font-semibold whitespace-nowrap"><?= GastoService::numero((int) $g['gasto_id']) ?></td>
                <td class="px-4 py-2.5 whitespace-nowrap"><?= date('d/m/Y H:i', strtotime($g['fecha'])) ?></td>
                <td class="px-4 py-2.5">
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold <?= $col ?>"><i class="fas <?= $ico ?> text-[10px]"></i> <?= esc($nom) ?></span>
                    <?php if ($g['tipo'] === 'salario'): ?>
                        <div class="text-xs text-gray-600 mt-1">Quincena del <?= esc(GastoService::nombrePeriodo($g['periodo'])) ?>
                        <?php if ((float) $g['adelantos_descontados'] > 0): ?> · sueldo <?= $m($g['sueldo_base']) ?> − adelantos <?= $m($g['adelantos_descontados']) ?><?php endif; ?></div>
                    <?php elseif ($g['tipo'] === 'adelanto' && !$anulado): ?>
                        <div class="text-xs mt-1 <?= $g['descontado_en'] ? 'text-gray-400' : 'text-amber-600 font-semibold' ?>"><?= $g['descontado_en'] ? 'Descontado en ' . GastoService::numero((int) $g['descontado_en']) : 'Pendiente de descontar' ?><?= $g['descripcion'] ? ' · ' . esc($g['descripcion']) : '' ?></div>
                    <?php endif; ?>
                    <?php if ($anulado): ?><div class="text-xs text-red-500">Anulado: <?= esc($g['motivo_anulacion']) ?></div><?php endif; ?>
                </td>
                <td class="px-4 py-2.5 text-xs whitespace-nowrap"><?= esc(GastoService::nombreForma($g['forma_pago'])) ?><div class="text-gray-400"><?= $g['caja_id'] ? 'caja #' . (int) $g['caja_id'] : '' ?></div></td>
                <td class="px-4 py-2.5 text-right font-bold whitespace-nowrap <?= $anulado ? 'line-through text-gray-400' : '' ?>"><?= $m($g['monto']) ?></td>
                <td class="px-4 py-2.5 text-xs text-gray-500"><?= esc($g['usuario']) ?></td>
                <td class="px-4 py-2.5 text-right"><?php if ($g['comprobante']): ?><a href="/gastos/<?= (int) $g['gasto_id'] ?>/comprobante" target="_blank" title="Ver recibo" class="inline-flex w-8 h-8 rounded-lg items-center justify-center bg-sky-50 text-sky-600 hover:bg-sky-500 hover:text-white"><i class="fas fa-paperclip"></i></a><?php endif; ?></td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$historial): ?><tr><td colspan="7" class="px-4 py-10 text-center text-gray-400">Todavía no hay pagos ni adelantos.</td></tr><?php endif; ?>
        </tbody>
    </table>
</div>
<?php if ($gestionar): ?><p class="text-xs text-gray-400 mt-2">Para anular un pago o adelanto, hazlo desde <a href="/gastos?estado=todos&desde=<?= date('Y-01-01') ?>" class="underline">Gastos</a>.</p><?php endif; ?>

<?php if ($gestionar): ?><?= view('gastos/_form_colaborador', ['sucursales' => $sucursales]) ?><?php endif; ?>

<?php if ($gestionar && $favor > 0): ?>
<!-- Entregarle (parte de) lo guardado -->
<div x-show="entregar" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="entregar = false">
    <form method="POST" action="/gastos/colaboradores/<?= (int) $c['colaborador_id'] ?>/entregar" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 space-y-3" @click.outside="entregar = false"
          x-data="{ forma: 'EFECTIVO', enviando: false }" @submit="enviando = true">
        <?= csrf_field() ?>
        <h3 class="text-lg font-bold text-gray-800">Entregarle dinero a <?= esc($c['nombre']) ?></h3>
        <p class="text-sm text-gray-500">Tiene guardado <?= $m($favor) ?>. Esto no crea otro gasto: ya se contó el día que trabajó.</p>
        <div><label class="form-label">Monto</label>
            <div class="relative"><span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">$</span>
                <input type="number" name="monto" step="0.01" min="0.01" max="<?= number_format($favor, 2, '.', '') ?>" value="<?= number_format($favor, 2, '.', '') ?>" required inputmode="decimal" class="w-full pl-7 rounded-lg border border-gray-300 bg-white px-3 py-2 text-lg font-bold"></div></div>
        <div><label class="form-label">¿Cómo?</label>
            <select name="forma_pago" x-model="forma" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                <?php foreach (\App\Libraries\CobroService::FORMAS_DEVOLVER as $f): ?><option value="<?= $f ?>"><?= esc(\App\Libraries\CobroService::etiqueta($f)) ?></option><?php endforeach; ?>
            </select></div>
        <div x-show="forma === 'EFECTIVO'" class="space-y-1 text-sm">
            <label class="flex items-center gap-2 <?= $caja ? '' : 'opacity-50' ?>"><input type="radio" name="de_caja" value="1" <?= $caja ? 'checked' : 'disabled' ?>> Sale del efectivo de mi caja <?= $caja ? '(#' . (int) $caja['caja_id'] . ')' : '(no tienes caja abierta)' ?></label>
            <label class="flex items-center gap-2"><input type="radio" name="de_caja" value="0" <?= $caja ? '' : 'checked' ?>> Fuera de la caja</label>
        </div>
        <div><label class="form-label">Nota <span class="text-gray-400 font-normal">(opcional)</span></label>
            <input type="text" name="nota" maxlength="150" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"></div>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" @click="entregar = false" class="px-4 py-2 rounded-lg text-sm bg-gray-100 text-gray-700">Cancelar</button>
            <button class="px-4 py-2 rounded-lg text-sm bg-emerald-600 text-white font-semibold disabled:opacity-50" :disabled="enviando">Entregar</button>
        </div>
    </form>
</div>
<?php endif; ?>
</div>
<?php $this->endSection(); ?>
