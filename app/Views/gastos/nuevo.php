<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>
<?php
$tipoSel  = old('tipo', $tipoInicial ?: '');
$colabSel = (int) old('colaborador_id', $colabInicial ?: 0);
$formaSel = old('forma_pago', 'EFECTIVO');
$deCaja   = old('de_caja', $caja ? '1' : '0');

// Pago por día o viaje: las filas vuelven como estaban si hubo un error (sin escapar: van por json_encode)
$filasViejas = old('personas', null, false);
$filasViejas = is_array($filasViejas) ? array_values($filasViejas) : [];
$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
?>

<div class="max-w-2xl" x-data="formGasto()">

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
            <button type="button" @click="elegirTipo('<?= $k ?>')"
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
        <?php if (!array_filter($colabsLista, fn ($c) => !(int) $c['por_dia'])): ?>
            <p class="text-sm text-gray-500">No hay colaboradores. <?= $gestionar ? '<a href="/gastos/colaboradores" class="text-sky-600 underline">Agrégalos aquí</a>.' : 'Pídele al gerente que los agregue.' ?></p>
        <?php else: ?>
        <select name="colaborador_id" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" :required="tipo === 'adelanto'" :disabled="tipo !== 'adelanto'">
            <option value="">Elige…</option>
            <?php foreach ($colabsLista as $c): if ((int) $c['por_dia']) continue; ?><option value="<?= (int) $c['colaborador_id'] ?>" <?= $colabSel === (int) $c['colaborador_id'] ? 'selected' : '' ?>><?= esc($c['nombre']) ?><?= $c['cargo'] ? ' · ' . esc($c['cargo']) : '' ?><?= $gestionar && count(array_unique(array_column($colabsLista, 'sucursal_id'))) > 1 ? ' (' . esc($c['sucursal']) . ')' : '' ?></option><?php endforeach; ?>
        </select>
        <p class="text-xs text-gray-400 mt-1">Queda pendiente y se descuenta solo cuando le pagues la quincena.</p>
        <?php endif; ?>
    </div>

    <fieldset x-show="esJornal()" x-cloak :disabled="!esJornal()" class="space-y-3 min-w-0">
        <label class="form-label">2. ¿A quién se le paga?</label>
        <template x-for="(f, i) in filas" :key="f.clave">
            <div class="border border-gray-200 rounded-xl p-3 space-y-3 bg-gray-50">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-gray-500" x-text="'Persona ' + (i + 1)"></span>
                    <button type="button" x-show="filas.length > 1" @click="filas.splice(i, 1)" title="Quitar" class="w-8 h-8 rounded-lg bg-red-50 text-red-500 hover:bg-red-500 hover:text-white">✕</button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <select :name="'personas[' + i + '][trabajo]'" x-model="f.trabajo" @change="f.tocado = true" class="w-full min-w-0 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                        <?php foreach ($jornal as $k): ?><option value="<?= $k ?>" :selected="f.trabajo === '<?= $k ?>'"><?= esc($tipos[$k][0]) ?></option><?php endforeach; ?>
                    </select>
                    <select :name="'personas[' + i + '][colaborador_id]'" x-model="f.persona" @change="sugerirCuenta(f, true)" :required="esJornal()" class="w-full min-w-0 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                        <option value="">¿Quién?</option>
                        <template x-for="p in personas" :key="p.id">
                            <option :value="p.id" :selected="f.persona === p.id" x-text="p.nombre + (variasTiendas ? ' (' + p.tienda + ')' : '')"></option>
                        </template>
                        <option value="nuevo" :selected="f.persona === 'nuevo'">➕ Persona nueva…</option>
                    </select>
                    <div class="relative"><span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">$</span>
                        <input type="number" :name="'personas[' + i + '][monto]'" x-model="f.monto" step="0.01" min="0.01" :required="esJornal()" inputmode="decimal" placeholder="Monto" class="w-full pl-7 rounded-lg border border-gray-300 bg-white px-3 py-2 text-base font-bold"></div>
                </div>
                <template x-if="f.persona === 'nuevo'">
                    <input type="text" :name="'personas[' + i + '][nombre]'" x-model="f.nombre" @input="sugerirCuenta(f)" required minlength="2" maxlength="120" placeholder="Nombre de la persona" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                </template>
                <input type="hidden" :name="'personas[' + i + '][guardar]'" :value="f.guardar ? 1 : 0">
                <div class="flex gap-2">
                    <button type="button" @click="f.guardar = false" :class="!f.guardar ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white text-gray-700 border-gray-200'" class="flex-1 px-3 py-2 border rounded-lg text-sm font-semibold">Se le paga</button>
                    <?php if ($gestionar): ?>
                    <button type="button" @click="f.guardar = true; sugerirCuenta(f)" :class="f.guardar ? 'bg-sky-600 text-white border-sky-600' : 'bg-white text-gray-700 border-gray-200'" class="flex-1 px-3 py-2 border rounded-lg text-sm font-semibold">Lo deja guardado</button>
                    <?php endif; ?>
                </div>
                <template x-if="f.guardar && f.persona">
                    <div class="text-sm space-y-1">
                        <template x-if="conCuenta(f)">
                            <p class="text-gray-600" x-text="'Ya tiene guardado ' + money(conCuenta(f).favor)"></p>
                        </template>
                        <template x-if="!conCuenta(f)">
                            <div>
                                <label class="form-label">Su cuenta de cliente</label>
                                <select :name="'personas[' + i + '][cliente]'" x-model="f.cliente" @change="f.cuentaElegida = true" required class="w-full min-w-0 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                                    <option value="nueva" :selected="f.cliente === 'nueva'">Crear cuenta nueva</option>
                                    <template x-for="c in clientes" :key="c.id">
                                        <option :value="c.id" :selected="f.cliente === c.id" x-text="c.nombre"></option>
                                    </template>
                                </select>
                            </div>
                        </template>
                        <p class="font-semibold text-red-600" x-show="deuda(f) > 0" x-text="'Debe ' + money(deuda(f)) + ': esto baja primero su deuda.'"></p>
                    </div>
                </template>
            </div>
        </template>
        <button type="button" @click="agregar()" x-show="filas.length < 20" class="w-full px-3 py-2 border border-dashed border-gray-300 rounded-lg text-sm font-semibold text-gray-600 hover:bg-gray-50"><i class="fas fa-user-plus mr-1"></i> Agregar otra persona</button>
        <p class="text-sm text-gray-700"><span class="font-bold" x-text="'Total ' + money(suma())"></span> · <span x-text="'se paga ' + money(suma(false))"></span> · <span x-text="'queda guardado ' + money(suma(true))"></span></p>
    </fieldset>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div x-show="!esJornal()">
            <label class="form-label">2. Monto</label>
            <div class="relative"><span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">$</span>
                <input type="number" name="monto" step="0.01" min="0.01" :required="!esJornal()" :disabled="esJornal()" value="<?= esc(old('monto'), 'attr') ?>" class="w-full pl-7 rounded-lg border border-gray-300 bg-white px-3 py-2 text-lg font-bold" inputmode="decimal"></div>
        </div>
        <?php if ($gestionar): ?>
        <div>
            <label class="form-label">Fecha</label>
            <input type="date" name="fecha" value="<?= esc(old('fecha', $hoy), 'attr') ?>" max="<?= $hoy ?>" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
        </div>
        <?php endif; ?>
    </div>

    <div x-show="!todoGuardado()">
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
            <input type="text" name="referencia" value="<?= esc(old('referencia'), 'attr') ?>" maxlength="100" placeholder="Referencia / nº de operación (opcional)" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
        </div>
        <?php else: ?>
        <input type="hidden" name="forma_pago" value="EFECTIVO"><input type="hidden" name="de_caja" value="1">
        <p class="text-sm text-gray-700"><i class="fas fa-money-bill-wave text-emerald-600 mr-1"></i> Efectivo de tu caja<?= $caja ? ' #' . (int) $caja['caja_id'] : '' ?>. <span class="text-gray-400">Los pagos por Yappy o banco los registra el gerente.</span></p>
        <?php endif; ?>
    </div>

    <div>
        <label class="form-label">Detalle <span class="text-gray-400 font-normal" x-text="tipo === 'otro' ? '(obligatorio)' : '(opcional)'"></span></label>
        <input type="text" name="descripcion" value="<?= esc(old('descripcion'), 'attr') ?>" maxlength="250" :required="tipo === 'otro'" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" placeholder="Ej.: flete de la mercancía de la ciudad, recibo de luz de noviembre…">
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

<script>
function formGasto() {
    const jornal = <?= json_encode($jornal, $flags) ?>;
    let clave = 0;
    return {
        tipo: <?= json_encode((string) old('tipo', $tipoInicial ?: '', false), $flags) ?>,
        forma: <?= json_encode((string) old('forma_pago', 'EFECTIVO', false), $flags) ?>,
        deCaja: <?= $deCaja === '1' ? 'true' : 'false' ?>,
        enviando: false,
        filas: [],
        personas: <?= json_encode($personas, $flags) ?>,
        clientes: <?= json_encode($clientes, $flags) ?>,
        variasTiendas: false,
        init() {
            this.variasTiendas = new Set(this.personas.map(p => p.tienda)).size > 1;
            const viejas = <?= json_encode($filasViejas, $flags) ?>;
            viejas.forEach(v => this.agregar({
                trabajo: v.trabajo, persona: v.colaborador_id || '', nombre: v.nombre || '', monto: v.monto || '',
                guardar: v.guardar === '1', cliente: v.cliente || 'nueva', tocado: true, cuentaElegida: !!v.cliente,
            }));
            if (!this.filas.length) {
                const ini = <?= json_encode((string) ($colabInicial ?: ''), $flags) ?>;
                this.agregar({ persona: this.personas.some(p => p.id === ini) ? ini : '' });
            }
        },
        agregar(datos = {}) {
            this.filas.push(Object.assign({
                clave: ++clave, trabajo: jornal.includes(this.tipo) ? this.tipo : jornal[0], persona: '', nombre: '',
                monto: '', guardar: false, cliente: 'nueva', tocado: false, cuentaElegida: false,
            }, datos));
        },
        elegirTipo(t) {
            this.tipo = t;
            if (jornal.includes(t)) this.filas.forEach(f => { if (!f.tocado) f.trabajo = t; });
        },
        esJornal() { return jornal.includes(this.tipo); },
        todoGuardado() { return this.esJornal() && this.filas.length > 0 && this.filas.every(f => f.guardar); },
        conCuenta(f) { return this.personas.find(p => p.id === f.persona && p.cuenta) || null; },
        normalizar(s) { return String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/\s+/g, ' ').trim(); },
        // Propone la cuenta de cliente con el mismo nombre, mientras no se haya elegido a mano
        sugerirCuenta(f, cambioPersona = false) {
            if (cambioPersona) f.cuentaElegida = false;
            if (f.cuentaElegida) return;
            const p = this.personas.find(x => x.id === f.persona);
            const nombre = this.normalizar(f.persona === 'nuevo' ? f.nombre : (p ? p.nombre : ''));
            const c = nombre ? this.clientes.find(x => this.normalizar(x.nombre) === nombre) : null;
            f.cliente = c ? c.id : 'nueva';
        },
        deuda(f) {
            const p = this.conCuenta(f);
            if (p) return p.debe;
            const c = this.clientes.find(x => x.id === f.cliente);
            return c ? c.debe : 0;
        },
        suma(guardado = null) {
            return this.filas.filter(f => guardado === null || f.guardar === guardado).reduce((s, f) => s + (parseFloat(f.monto) || 0), 0);
        },
        money(v) { return '$' + (Number(v) || 0).toFixed(2); },
    };
}
</script>
<?php $this->endSection(); ?>
