<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>
<?php
$datos = array_map(fn ($c) => [
    'id'        => (int) $c['colaborador_id'],
    'nombre'    => $c['nombre'],
    'cargo'     => (string) ($c['cargo'] ?? ''),
    'tienda'    => (string) ($c['sucursal'] ?? ''),
    'sueldo'    => (float) $c['sueldo_quincenal'],
    'adelantos' => $c['adelantos'],
    'pagadas'   => $c['pagadas'],
], $colabs);
$variasTiendas = count(array_unique(array_column($colabs, 'sucursal_id'))) > 1;
?>

<div class="max-w-3xl" x-data="pagoQuincena()">

<?php if (!$colabs): ?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-8 text-center text-gray-500">
    <i class="fas fa-id-badge text-4xl text-gray-300 mb-3"></i>
    <p>Todavía no hay colaboradores.</p>
    <?php if ($gestionar): ?><a href="/gastos/colaboradores" class="inline-block mt-3 px-4 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold">Agregar colaboradores</a><?php else: ?><p class="text-sm mt-1">Pídele al gerente que los agregue con su sueldo.</p><?php endif; ?>
</div>
<?php else: ?>

<?php if (!$caja): ?>
<div class="mb-4 rounded-xl border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
    <i class="fas fa-triangle-exclamation mr-1"></i> No tienes una caja abierta en esta tienda.
    <?= $gestionar ? 'Puedes pagar "fuera de la caja" o por Yappy/banco.' : 'Para pagar con el efectivo de la caja, <a href="/caja" class="font-semibold underline">abre tu caja</a> primero.' ?>
</div>
<?php endif; ?>

<form method="POST" action="/gastos/pagar" enctype="multipart/form-data" class="space-y-4" @submit="if (!validar()) $event.preventDefault(); else enviando = true">
    <?= csrf_field() ?>
    <input type="hidden" name="colaborador_id" :value="sel ? sel.id : ''">

    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5">
        <label class="form-label">1. ¿A quién le pagas?</label>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
            <template x-for="c in colabs" :key="c.id">
                <button type="button" @click="elegir(c)" :class="sel && sel.id === c.id ? 'ring-2 ring-emerald-500 border-emerald-300 bg-emerald-50' : 'border-gray-200 hover:bg-gray-50'"
                        class="text-left border rounded-xl px-3 py-2">
                    <div class="font-semibold text-gray-800" x-text="c.nombre"></div>
                    <div class="text-xs text-gray-500">
                        <span x-text="money(c.sueldo) + ' por quincena'"></span>
                        <span x-show="c.cargo" x-text="' · ' + c.cargo"></span>
                        <?php if ($variasTiendas): ?><span x-text="' · ' + c.tienda"></span><?php endif; ?>
                    </div>
                    <div class="text-xs font-semibold text-amber-600" x-show="c.adelantos.length" x-text="'Adelantos pendientes: ' + money(c.adelantos.reduce((s, a) => s + a.monto, 0))"></div>
                </button>
            </template>
        </div>
    </div>

    <template x-if="sel">
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-5 space-y-4">
        <div>
            <label class="form-label">2. ¿Qué quincena?</label>
            <select name="periodo" x-model="periodo" class="w-full sm:w-auto rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                <?php foreach ($periodos as $k => $nom): ?><option value="<?= $k ?>"><?= esc($nom) ?></option><?php endforeach; ?>
            </select>
            <p class="text-sm text-red-600 font-semibold mt-1" x-show="sel.pagadas.includes(periodo)"><i class="fas fa-circle-exclamation mr-1"></i>Esa quincena ya se le pagó.</p>
        </div>

        <div class="rounded-xl bg-gray-50 p-4 text-sm space-y-1">
            <div class="flex justify-between"><span>Sueldo de la quincena</span><span class="font-semibold" x-text="money(sel.sueldo)"></span></div>
            <template x-for="a in sel.adelantos" :key="a.id">
                <label class="flex justify-between items-center gap-2 cursor-pointer">
                    <span class="flex items-center gap-2"><input type="checkbox" name="adelantos[]" :value="a.id" x-model.number="marcados" class="rounded text-amber-500">
                        <span>Adelanto <span x-text="a.fecha"></span> <span class="text-gray-400" x-text="a.nota ? '· ' + a.nota : ''"></span></span></span>
                    <span class="font-semibold text-amber-700" x-text="'− ' + money(a.monto)"></span>
                </label>
            </template>
            <div x-show="!sel.adelantos.length" class="text-gray-400">Sin adelantos pendientes.</div>
            <div class="flex justify-between border-t border-gray-200 pt-2 mt-2 text-base"><span class="font-bold">A pagar</span><span class="font-bold text-emerald-700" x-text="money(calculado())"></span></div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div>
                <label class="form-label">3. Monto que se le paga</label>
                <div class="relative"><span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">$</span>
                    <input type="number" name="monto" step="0.01" min="0" x-model="monto" @input="tocado = true" class="w-full pl-7 rounded-lg border border-gray-300 bg-white px-3 py-2 text-lg font-bold" inputmode="decimal"></div>
                <p class="text-xs text-gray-400 mt-1">Si pagas más o menos (horas extra, bono, descuento), cámbialo y explica en la nota.</p>
            </div>
            <div x-show="distinto()">
                <label class="form-label">Nota <span class="text-red-500">*</span></label>
                <input type="text" name="nota" x-model="nota" maxlength="150" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" placeholder="Ej.: + 4 horas extra, − faltó un día">
            </div>
        </div>

        <div>
            <label class="form-label">4. ¿Cómo se paga?</label>
            <?php if ($gestionar): ?>
            <div class="flex flex-wrap gap-2">
                <?php foreach ($formas as $f): ?>
                <button type="button" @click="forma = '<?= $f ?>'" :class="forma === '<?= $f ?>' ? 'bg-sky-500 text-white border-sky-500' : 'bg-white text-gray-700 border-gray-200 hover:bg-gray-50'"
                        class="px-3 py-1.5 border rounded-lg text-sm font-semibold"><?= ucfirst(strtolower($f)) ?></button>
                <?php endforeach; ?>
            </div>
            <input type="hidden" name="forma_pago" :value="forma">
            <div x-show="forma === 'EFECTIVO'" class="mt-3 space-y-1 text-sm">
                <label class="flex items-center gap-2 <?= $caja ? '' : 'opacity-50' ?>"><input type="radio" name="de_caja" value="1" @change="deCaja = true" :checked="deCaja" <?= $caja ? '' : 'disabled' ?>> Sale del efectivo de mi caja <?= $caja ? '(#' . (int) $caja['caja_id'] . ')' : '(no tienes caja abierta)' ?></label>
                <label class="flex items-center gap-2"><input type="radio" name="de_caja" value="0" @change="deCaja = false" :checked="!deCaja"> Fuera de la caja</label>
            </div>
            <div x-show="forma !== 'EFECTIVO'" class="mt-3"><input type="text" name="referencia" maxlength="100" placeholder="Referencia / nº de operación (opcional)" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"></div>
            <div class="mt-3 max-w-xs"><label class="form-label">Fecha del pago</label><input type="date" name="fecha" value="<?= $hoy ?>" max="<?= $hoy ?>" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"></div>
            <?php else: ?>
            <input type="hidden" name="forma_pago" value="EFECTIVO"><input type="hidden" name="de_caja" value="1">
            <p class="text-sm text-gray-700"><i class="fas fa-money-bill-wave text-emerald-600 mr-1"></i> Efectivo de tu caja<?= $caja ? ' #' . (int) $caja['caja_id'] : '' ?>.</p>
            <?php endif; ?>
        </div>

        <div>
            <label class="form-label">Foto del recibo firmado <span class="text-gray-400 font-normal">(opcional)</span></label>
            <input type="file" name="foto" accept="image/*" capture="environment" class="block w-full text-sm text-gray-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-gray-100 file:text-gray-700">
        </div>

        <button class="w-full sm:w-auto px-6 py-3 bg-emerald-600 text-white rounded-lg font-bold hover:bg-emerald-700 disabled:opacity-50" :disabled="enviando || sel.pagadas.includes(periodo)">
            <i class="fas fa-check mr-1"></i> Pagar <span x-text="money(parseFloat(monto) || 0)"></span> a <span x-text="sel.nombre"></span>
        </button>
    </div>
    </template>
</form>
<?php endif; ?>
</div>

<script>
function pagoQuincena() {
    return {
        colabs: <?= json_encode($datos, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
        sel: null, periodo: <?= json_encode($periodoActual) ?>, marcados: [], monto: '', nota: '', tocado: false,
        forma: 'EFECTIVO', deCaja: <?= $caja ? 'true' : 'false' ?>, enviando: false,
        init() {
            const ini = <?= (int) $colabInicial ?>;
            const c = this.colabs.find(x => x.id === ini) || (this.colabs.length === 1 ? this.colabs[0] : null);
            if (c) this.elegir(c);
            this.$watch('marcados', () => { if (!this.tocado) this.monto = this.calculado().toFixed(2); });
        },
        elegir(c) {
            this.sel = c; this.marcados = c.adelantos.map(a => a.id); this.tocado = false; this.nota = '';
            this.monto = this.calculado().toFixed(2);
        },
        calculado() {
            if (!this.sel) return 0;
            const adel = this.sel.adelantos.filter(a => this.marcados.includes(a.id)).reduce((s, a) => s + a.monto, 0);
            return Math.round((this.sel.sueldo - adel) * 100) / 100;
        },
        distinto() { return Math.abs((parseFloat(this.monto) || 0) - this.calculado()) > 0.004; },
        validar() {
            if (!this.sel) { alert('Elige a quién le pagas.'); return false; }
            if (this.distinto() && !this.nota.trim()) { alert('El monto no es sueldo − adelantos. Escribe en la nota por qué.'); return false; }
            return confirm('¿Pagar ' + this.money(parseFloat(this.monto) || 0) + ' a ' + this.sel.nombre + '?');
        },
        money(v) { return '$' + (Number(v) || 0).toFixed(2); },
    };
}
</script>
<?php $this->endSection(); ?>
