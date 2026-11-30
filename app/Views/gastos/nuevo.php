<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>
<?php
$tipoSel  = old('tipo', $tipoInicial ?: '');
$colabSel = (int) old('colaborador_id', $colabInicial ?: 0);
$formaSel = old('forma_pago', 'EFECTIVO');
$deCaja   = old('de_caja', $caja ? '1' : '0');
?>

<div class="max-w-2xl" x-data="{
        tipo: <?= esc(json_encode($tipoSel), 'attr') ?>,
        forma: <?= esc(json_encode($formaSel), 'attr') ?>,
        deCaja: <?= $deCaja === '1' ? 'true' : 'false' ?>,
        enviando: false
     }">

<?php if (!$caja): ?>
<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
    <i class="fas fa-triangle-exclamation mr-1"></i>
    No tienes una caja abierta en esta tienda.
    <?= $gestionar ? 'Puedes registrar el gasto como "fuera de la caja" o por Yappy/banco.' : 'Para pagar con el efectivo de la caja, <a href="/caja" class="font-semibold underline">abre tu caja</a> primero.' ?>
</div>
<?php endif; ?>

<form method="POST" action="/gastos/guardar" enctype="multipart/form-data" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-5" @submit="enviando = true">
    <?= csrf_field() ?>
    <input type="hidden" name="tipo" :value="tipo">

    <div>
        <label class="form-label">1. ¿Qué tipo de gasto es?</label>
        <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
            <?php foreach ($tipos as $k => [$nom, $ico, $col]): if ($k === 'salario') continue; ?>
            <button type="button" @click="tipo = '<?= $k ?>'"
                    :class="tipo === '<?= $k ?>' ? 'ring-2 ring-sky-500 border-sky-300 bg-sky-50' : 'border-gray-200 hover:bg-gray-50'"
                    class="flex items-center gap-2 border rounded-xl px-3 py-2 text-left text-sm">
                <span class="w-7 h-7 shrink-0 rounded-lg inline-flex items-center justify-center <?= $col ?>"><i class="fas <?= $ico ?> text-xs"></i></span>
                <span class="leading-tight"><?= esc($nom) ?></span>
            </button>
            <?php endforeach; ?>
        </div>
        <p class="text-xs text-gray-400 mt-2">¿El sueldo de la quincena? Va en <a href="/gastos/pagar" class="text-sky-600 underline">Pagar quincena</a>, que descuenta los adelantos.</p>
    </div>

    <div x-show="tipo === 'adelanto'" x-cloak>
        <label class="form-label">¿A quién?</label>
        <?php if (!$colabsLista): ?>
            <p class="text-sm text-gray-500">No hay colaboradores. <?= $gestionar ? '<a href="/gastos/colaboradores" class="text-sky-600 underline">Agrégalos aquí</a>.' : 'Pídele al gerente que los agregue.' ?></p>
        <?php else: ?>
        <select name="colaborador_id" class="w-full rounded-lg border-gray-300 text-sm" :required="tipo === 'adelanto'">
            <option value="">Elige…</option>
            <?php foreach ($colabsLista as $c): ?><option value="<?= (int) $c['colaborador_id'] ?>" <?= $colabSel === (int) $c['colaborador_id'] ? 'selected' : '' ?>><?= esc($c['nombre']) ?><?= $c['cargo'] ? ' · ' . esc($c['cargo']) : '' ?><?= $gestionar && count(array_unique(array_column($colabsLista, 'sucursal_id'))) > 1 ? ' (' . esc($c['sucursal']) . ')' : '' ?></option><?php endforeach; ?>
        </select>
        <p class="text-xs text-gray-400 mt-1">Queda pendiente y se descuenta solo cuando le pagues la quincena.</p>
        <?php endif; ?>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
            <label class="form-label">2. Monto</label>
            <div class="relative"><span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">$</span>
                <input type="number" name="monto" step="0.01" min="0.01" required value="<?= esc(old('monto'), 'attr') ?>" class="w-full pl-7 rounded-lg border-gray-300 text-lg font-bold" inputmode="decimal"></div>
        </div>
        <?php if ($gestionar): ?>
        <div>
            <label class="form-label">Fecha</label>
            <input type="date" name="fecha" value="<?= esc(old('fecha', $hoy), 'attr') ?>" max="<?= $hoy ?>" class="w-full rounded-lg border-gray-300 text-sm">
        </div>
        <?php endif; ?>
    </div>

    <div>
        <label class="form-label">3. ¿Cómo se pagó?</label>
        <?php if ($gestionar): ?>
        <div class="flex flex-wrap gap-2">
            <?php foreach ($formas as $f): ?>
            <button type="button" @click="forma = '<?= $f ?>'" :class="forma === '<?= $f ?>' ? 'bg-sky-500 text-white border-sky-500' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
                    class="px-3 py-1.5 border rounded-lg text-sm font-semibold"><?= ucfirst(strtolower($f)) ?></button>
            <?php endforeach; ?>
        </div>
        <input type="hidden" name="forma_pago" :value="forma">
        <div x-show="forma === 'EFECTIVO'" class="mt-3 space-y-1 text-sm">
            <label class="flex items-center gap-2 <?= $caja ? '' : 'opacity-50' ?>"><input type="radio" name="de_caja" value="1" @change="deCaja = true" <?= $caja ? '' : 'disabled' ?> :checked="deCaja"> Sale del efectivo de mi caja <?= $caja ? '(#' . (int) $caja['caja_id'] . ')' : '(no tienes caja abierta)' ?></label>
            <label class="flex items-center gap-2"><input type="radio" name="de_caja" value="0" @change="deCaja = false" :checked="!deCaja"> Fuera de la caja (lo pagó el dueño de su bolsillo, otro día…)</label>
        </div>
        <div x-show="forma !== 'EFECTIVO'" x-cloak class="mt-3">
            <input type="text" name="referencia" value="<?= esc(old('referencia'), 'attr') ?>" maxlength="100" placeholder="Referencia / nº de operación (opcional)" class="w-full rounded-lg border-gray-300 text-sm">
        </div>
        <?php else: ?>
        <input type="hidden" name="forma_pago" value="EFECTIVO"><input type="hidden" name="de_caja" value="1">
        <p class="text-sm text-gray-700"><i class="fas fa-money-bill-wave text-emerald-600 mr-1"></i> Efectivo de tu caja<?= $caja ? ' #' . (int) $caja['caja_id'] : '' ?>. <span class="text-gray-400">Los pagos por Yappy o banco los registra el gerente.</span></p>
        <?php endif; ?>
    </div>

    <div>
        <label class="form-label">Detalle <span class="text-gray-400 font-normal" x-text="tipo === 'otro' ? '(obligatorio)' : '(opcional)'"></span></label>
        <input type="text" name="descripcion" value="<?= esc(old('descripcion'), 'attr') ?>" maxlength="250" :required="tipo === 'otro'" class="w-full rounded-lg border-gray-300 text-sm" placeholder="Ej.: flete de la mercancía de la ciudad, recibo de luz de noviembre…">
    </div>

    <div>
        <label class="form-label">Foto del recibo <span class="text-gray-400 font-normal">(opcional)</span></label>
        <input type="file" name="foto" accept="image/*" capture="environment" class="block w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700">
    </div>

    <div class="flex flex-wrap gap-2 pt-2">
        <button class="px-5 py-2.5 bg-rose-500 text-white rounded-lg font-semibold hover:bg-rose-600 disabled:opacity-50" :disabled="!tipo || enviando"><i class="fas fa-check mr-1"></i> Guardar gasto</button>
        <button name="otro" value="1" class="px-4 py-2.5 bg-white border border-gray-200 text-gray-700 rounded-lg font-semibold hover:bg-gray-50 disabled:opacity-50" :disabled="!tipo || enviando">Guardar y registrar otro</button>
        <a href="/gastos" class="px-4 py-2.5 text-gray-500 hover:text-gray-700">Cancelar</a>
    </div>
</form>
</div>

<?php $this->endSection(); ?>
