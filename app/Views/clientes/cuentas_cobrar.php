<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>

<?php
$cobradoHoy = array_sum(array_map(fn ($c) => (float) $c['total'], $cobrosHoy ?? []));
// Datos para buscar y filtrar en la pantalla (sin recargar)
$lista = array_map(fn ($c) => [
    'id'       => (int) $c['cliente_id'],
    'nombre'   => (string) $c['nombre'],
    'ruc'      => (string) ($c['ruc'] ?? ''),
    'telefono' => (string) ($c['telefono'] ?? ''),
    'saldo'    => (float) $c['saldo_pendiente'],
    'eliminado' => ($c['estado'] ?? '') === 'eliminado',
    'limite'   => (float) $c['cupo_credito'],
    'ultima'   => $c['ultima_venta_credito'] ? date('d/m/Y', strtotime($c['ultima_venta_credito'])) : '',
], $cuentas);
// Para depositar se puede elegir cualquier cliente activo, deba o no
$todos = array_map(fn ($c) => [
    'id'       => (int) $c['cliente_id'],
    'codigo'   => (string) ($c['codigo'] ?? ''),
    'nombre'   => (string) $c['nombre'],
    'ruc'      => (string) ($c['ruc'] ?? ''),
    'telefono' => (string) ($c['telefono'] ?? ''),
    'saldo'    => (float) $c['saldo_pendiente'],
    'favor'    => (float) $c['favor'],
], $clientes);
$json = fn ($x) => json_encode($x, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>

<div x-data="cuentasCobrar()">

<div class="bg-white rounded-2xl shadow-sm border border-slate-100 overflow-hidden">
    <div class="p-4 border-b border-slate-100 flex flex-wrap items-center gap-2">
        <div class="relative flex-1 min-w-[220px]">
            <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-300 text-sm"></i>
            <input type="search" x-model="q" placeholder="Buscar cliente por nombre, teléfono o RUC…" autofocus
                   class="w-full pl-9 pr-3 py-2 text-sm border border-slate-200 rounded-lg focus:ring-2 focus:ring-sky-200 focus:border-sky-400 outline-none">
        </div>
        <template x-for="f in [['todos','Todos','fa-list'],['excedidos','Excedidos','fa-triangle-exclamation'],['antiguos','Último crédito +30 días','fa-clock-rotate-left']]" :key="f[0]">
            <button type="button" @click="filtro = f[0]" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-sm font-semibold"
                    :class="filtro === f[0] ? 'bg-sky-500 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"><i class="fas" :class="f[2]"></i><span x-text="f[1]"></span></button>
        </template>
        <select x-model="orden" class="px-3 py-1.5 text-sm border border-slate-200 rounded-lg bg-white">
            <option value="saldo">Mayor deuda primero</option>
            <option value="nombre">A → Z</option>
            <option value="antiguo">Crédito más viejo primero</option>
        </select>
        <div class="flex items-center gap-3 ml-auto">
            <?php if (\App\Libraries\Auth::can('clientes.editar')): ?>
            <a href="/clientes/saldos-anteriores/importar" class="text-sky-600 hover:text-sky-700 font-semibold text-sm flex items-center gap-1.5">
                <i class="fas fa-file-import"></i> Importar saldos anteriores
            </a>
            <?php endif; ?>
            <?php if ($puedeCobrar): ?>
            <button type="button" @click="deposito()" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-500 text-white rounded-lg text-sm font-semibold hover:bg-emerald-600">
                <i class="fas fa-piggy-bank"></i> Registrar depósito
            </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-100">
            <thead class="bg-slate-50/50">
                <tr>
                    <th class="px-5 py-3 text-left text-xs font-bold text-slate-400 uppercase"><i class="fas fa-user mr-1"></i>Cliente</th>
                    <th class="px-5 py-3 text-right text-xs font-bold text-slate-400 uppercase"><i class="fas fa-coins mr-1"></i>Debe</th>
                    <th class="px-5 py-3 text-right text-xs font-bold text-slate-400 uppercase"><i class="fas fa-gauge-high mr-1"></i>Límite</th>
                    <th class="px-5 py-3 text-center text-xs font-bold text-slate-400 uppercase"><i class="fas fa-clock-rotate-left mr-1"></i>Último crédito</th>
                    <th class="px-5 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 bg-white">
                <template x-for="c in visibles()" :key="c.id">
                    <tr class="hover:bg-slate-50/50">
                        <td class="px-5 py-3">
                            <a :href="'/clientes/' + c.id" class="text-sm font-bold text-slate-700 hover:text-sky-600" x-text="c.nombre"></a>
                            <span x-show="c.eliminado" class="ml-1 inline-flex items-center gap-1 px-1.5 py-0.5 rounded-full text-[10px] font-bold bg-slate-200 text-slate-600" title="Cliente eliminado: su deuda sigue pendiente"><i class="fas fa-trash-can"></i> Eliminado</span>
                            <div class="text-[11px] text-slate-400" x-text="[c.telefono, c.ruc].filter(Boolean).join(' · ')"></div>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <span class="text-sm font-black text-rose-600" x-text="dinero(c.saldo)"></span>
                        </td>
                        <td class="px-5 py-3 text-right">
                            <span class="text-xs inline-flex items-center gap-1" :class="c.saldo > c.limite && c.limite > 0 ? 'text-rose-600 font-bold' : 'text-slate-500'">
                                <template x-if="c.limite > 0"><span x-text="dinero(c.limite)"></span></template>
                                <template x-if="!(c.limite > 0)"><span title="Sin límite de crédito"><i class="fas fa-infinity"></i> Sin límite</span></template>
                                <template x-if="c.limite > 0 && c.saldo > c.limite"><span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-bold" title="Debe más de su límite de crédito"><i class="fas fa-triangle-exclamation"></i> Excedido</span></template>
                            </span>
                        </td>
                        <td class="px-5 py-3 text-center text-xs text-slate-500" x-text="c.ultima || '—'"></td>
                        <td class="px-5 py-3 text-right whitespace-nowrap">
                            <?php if ($puedeCobrar): ?>
                            <button type="button" @click="abrir(c)" title="Cobrar" aria-label="Cobrar"
                                    class="inline-flex w-8 h-8 rounded-lg bg-emerald-500 text-white hover:bg-emerald-600 items-center justify-center align-middle shadow-sm">
                                <i class="fas fa-hand-holding-dollar"></i>
                            </button>
                            <?php endif; ?>
                            <button type="button" @click="whatsapp(c)" title="Enviar estado de cuenta por WhatsApp" aria-label="Enviar estado de cuenta por WhatsApp"
                                    class="inline-flex w-8 h-8 rounded-lg text-white items-center justify-center align-middle" style="background:#25D366">
                                <i class="fab fa-whatsapp"></i>
                            </button>
                            <a :href="'/clientes/' + c.id" title="Ver ficha del cliente" aria-label="Ver ficha del cliente" class="inline-flex w-8 h-8 rounded-lg bg-blue-50 text-blue-600 hover:bg-blue-500 hover:text-white transition-colors items-center justify-center align-middle">
                                <i class="fas fa-eye text-xs"></i>
                            </a>
                        </td>
                    </tr>
                </template>
                <tr x-show="!visibles().length">
                    <td colspan="5" class="px-5 py-12 text-center text-slate-400 text-sm" x-text="clientes.length ? 'Ningún cliente coincide con la búsqueda.' : '¡No hay cuentas pendientes por cobrar!'"></td>
                </tr>
            </tbody>
        </table>
    </div>
</div>

<?php if ($conFavor): ?>
<div class="bg-white rounded-2xl shadow-sm border border-emerald-100 overflow-hidden mt-4">
    <div class="px-5 py-3 bg-emerald-50/60 flex flex-wrap justify-between gap-2">
        <span class="text-sm font-bold text-emerald-800"><i class="fas fa-piggy-bank mr-1"></i> Clientes con saldo a favor (<?= count($conFavor) ?>)</span>
        <span class="text-sm font-black text-emerald-700">$<?= number_format($totalFavor, 2) ?></span>
    </div>
    <div class="divide-y divide-slate-100 max-h-72 overflow-y-auto">
        <?php foreach ($conFavor as $c): ?>
        <div class="px-5 py-2 flex items-center justify-between gap-3">
            <a href="/clientes/<?= (int) $c['cliente_id'] ?>" class="text-sm font-semibold text-slate-700 hover:text-sky-600"><?= esc($c['nombre']) ?></a>
            <span class="flex items-center gap-3">
                <span class="text-sm font-bold text-emerald-600">$<?= number_format((float) $c['favor'], 2) ?></span>
                <?php if ($puedeCobrar): ?>
                <button type="button" @click="abrirId(<?= (int) $c['cliente_id'] ?>)" title="Registrar depósito" aria-label="Registrar depósito"
                        class="inline-flex w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 hover:bg-emerald-500 hover:text-white items-center justify-center"><i class="fas fa-plus text-xs"></i></button>
                <?php endif; ?>
            </span>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Modal de cobro -->
<div x-show="abierto" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4" @keydown.escape.window="abierto = false">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-lg max-h-[92vh] overflow-y-auto" @click.outside="if (!guardando) abierto = false">
        <!-- Paso: elegir cliente (depósito) -->
        <div x-show="!cliente && !recibo" class="p-6">
            <div class="flex items-start justify-between mb-3">
                <h3 class="text-lg font-bold text-slate-800">Registrar depósito</h3>
                <button type="button" @click="abierto = false" class="text-slate-400 hover:text-slate-600"><i class="fas fa-times"></i></button>
            </div>
            <input type="search" x-model="qCliente" x-ref="qCliente" placeholder="Buscar cliente por nombre, código, teléfono o RUC…"
                   class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg mb-2 focus:ring-2 focus:ring-sky-200 focus:border-sky-400 outline-none">
            <div class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                <template x-for="c in clientesBuscados()" :key="c.id">
                    <button type="button" @click="abrir(c)" class="w-full flex justify-between gap-3 text-left px-2 py-2 hover:bg-sky-50">
                        <span class="min-w-0">
                            <span class="block text-sm font-semibold text-slate-700 truncate" x-text="c.nombre"></span>
                            <span class="block text-[11px] text-slate-400" x-text="[c.codigo, c.telefono, c.ruc].filter(Boolean).join(' · ')"></span>
                        </span>
                        <span class="shrink-0 text-xs font-bold" :class="c.favor > 0 ? 'text-emerald-600' : 'text-rose-600'"
                              x-text="c.favor > 0 ? 'A favor ' + dinero(c.favor) : (c.saldo > 0 ? 'Debe ' + dinero(c.saldo) : '')"></span>
                    </button>
                </template>
                <p x-show="!clientesBuscados().length" class="px-2 py-4 text-sm text-slate-400">No hay clientes con ese nombre.</p>
            </div>
        </div>

        <!-- Paso: cobrar -->
        <div x-show="cliente && !recibo" class="p-6">
            <div class="flex items-start justify-between mb-1">
                <h3 class="text-lg font-bold text-slate-800" x-text="cliente ? (cargado && deuda() <= 0 ? 'Depósito · ' : '') + cliente.nombre : ''"></h3>
                <button type="button" @click="abierto = false" class="text-slate-400 hover:text-slate-600"><i class="fas fa-times"></i></button>
            </div>
            <p class="text-sm text-slate-500 mb-4">
                <span x-show="deuda() > 0">Debe <b class="text-rose-600" x-text="dinero(deuda())"></b></span>
                <span x-show="cargado && deuda() <= 0">No debe nada.</span>
                <span x-show="favor > 0"> A favor <b class="text-emerald-600" x-text="dinero(favor)"></b></span>
            </p>

            <p x-show="deuda() > 0" class="text-xs font-bold text-slate-500 uppercase mb-2">1 · ¿Qué paga?</p>
            <div x-show="deuda() > 0" class="flex flex-col gap-1.5 mb-4 max-h-56 overflow-y-auto">
                <label class="flex items-center gap-3 px-3 py-2 rounded-lg border cursor-pointer" :class="factura === null ? 'border-sky-400 bg-sky-50' : 'border-slate-200'">
                    <input type="radio" name="cb-que" :checked="factura === null" @change="elegirFactura(null)">
                    <span class="flex-1 text-sm"><b>Abono a la cuenta</b> <span class="text-slate-500">— se aplica a lo más antiguo primero</span></span>
                </label>
                <template x-for="f in facturas" :key="f.numero_factura">
                    <label class="flex items-center gap-3 px-3 py-2 rounded-lg border" :class="[f.venta_id ? 'cursor-pointer' : 'opacity-70', factura === f ? 'border-sky-400 bg-sky-50' : 'border-slate-200']">
                        <input type="radio" name="cb-que" :disabled="!f.venta_id" :checked="factura === f" @change="elegirFactura(f)">
                        <span class="flex-1 text-sm">
                            <span class="font-mono" x-text="f.numero_factura"></span>
                            <span class="text-xs text-slate-500" x-text="' · ' + fecha(f.fecha) + (Number(f.abonado) > 0 ? ' · abonado ' + dinero(f.abonado) : '')"></span>
                        </span>
                        <span class="text-sm font-bold" x-text="dinero(f.pendiente)"></span>
                    </label>
                </template>
            </div>

            <p class="text-xs font-bold text-slate-500 uppercase mb-2" x-text="deuda() > 0 ? '2 · ¿Cuánto paga?' : '¿Cuánto deposita?'"></p>
            <div class="flex gap-2 mb-1">
                <input type="number" step="0.01" min="0" x-model.number="monto" x-ref="monto" placeholder="0.00"
                       class="flex-1 px-3 py-2 text-lg font-bold border border-slate-300 rounded-lg focus:ring-2 focus:ring-sky-200 focus:border-sky-400 outline-none">
                <button type="button" x-show="tope() > 0" @click="monto = tope()" class="px-3 py-2 bg-slate-100 text-slate-700 rounded-lg text-sm font-semibold hover:bg-slate-200">Todo</button>
            </div>
            <p class="text-xs mb-4" :class="notaMonto().clase" x-text="notaMonto().texto"></p>

            <p class="text-xs font-bold text-slate-500 uppercase mb-2" x-text="deuda() > 0 ? '3 · ¿Cómo paga?' : '¿Cómo paga?'"></p>
            <div class="grid grid-cols-5 gap-1.5 mb-3">
                <template x-for="f in [['EFECTIVO','Efectivo'],['YAPPY','Yappy'],['TRANSFERENCIA','Transf.'],['TARJETA','Tarjeta'],['CHEQUE','Cheque']]" :key="f[0]">
                    <button type="button" @click="forma = f[0]" class="py-2 rounded-lg text-xs font-bold border"
                            :class="forma === f[0] ? 'bg-sky-500 text-white border-sky-500' : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'" x-text="f[1]"></button>
                </template>
            </div>
            <input type="text" x-show="forma !== 'EFECTIVO'" x-model="referencia" maxlength="100" placeholder="Referencia / nº de comprobante (opcional)"
                   class="w-full px-3 py-2 text-sm border border-slate-300 rounded-lg mb-3">
            <!-- Foto del comprobante: obligatoria con Yappy / transferencia / cheque; opcional con tarjeta -->
            <div x-show="forma !== 'EFECTIVO'" class="mb-3 rounded-lg border p-3" :class="exigeFoto() && !foto ? 'border-amber-300 bg-amber-50' : 'border-slate-200'">
                <p class="text-sm font-semibold text-slate-700 mb-1">
                    Foto del comprobante <span x-show="exigeFoto()" class="text-rose-500">* obligatoria</span><span x-show="!exigeFoto()" class="text-slate-400 font-normal">(voucher, opcional)</span>
                </p>
                <input type="file" accept="image/*" x-ref="foto" @change="elegirFoto($event)"
                       class="w-full text-sm file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:bg-sky-50 file:text-sky-700 file:font-semibold">
                <img x-show="fotoUrl" :src="fotoUrl" class="mt-2 max-h-32 rounded-lg border border-slate-200">
            </div>

            <p class="text-sm text-rose-600 mb-2" x-text="error"></p>
            <button type="button" @click="cobrar()" :disabled="!puedeEnviar()"
                    class="w-full py-3 bg-emerald-500 text-white rounded-xl font-bold hover:bg-emerald-600 disabled:opacity-40">
                <i class="fas fa-check mr-1"></i> <span x-text="guardando ? 'Registrando…' : (deuda() > 0 ? 'Cobrar ' : 'Depositar ') + dinero(monto || 0) + ' en ' + forma.toLowerCase()"></span>
            </button>
        </div>

        <!-- Paso: recibo -->
        <div x-show="recibo" class="p-6 text-center">
            <div class="w-14 h-14 rounded-full bg-emerald-100 text-emerald-600 mx-auto mb-3 flex items-center justify-center text-2xl"><i class="fas fa-check"></i></div>
            <h3 class="text-lg font-bold text-slate-800" x-text="recibo && !recibo.aplicado.length ? 'Depósito registrado' : 'Cobro registrado'"></h3>
            <p class="text-sm text-slate-500 mb-4">Recibo <span class="font-mono" x-text="recibo ? recibo.numero : ''"></span></p>
            <div class="text-left bg-slate-50 rounded-xl p-4 mb-4 text-sm">
                <div class="flex justify-between mb-1"><span>Cobrado</span><b x-text="recibo ? dinero(recibo.monto) : ''"></b></div>
                <div class="flex justify-between mb-2"><span>Queda debiendo</span><b x-text="recibo ? dinero(recibo.saldo) : ''"></b></div>
                <div class="flex justify-between mb-2 text-emerald-700" x-show="recibo && recibo.favor > 0"><span>Queda a favor</span><b x-text="recibo ? dinero(recibo.favor) : ''"></b></div>
                <p class="text-xs text-slate-500" x-text="recibo ? recibo.aplicado.map(a => a.numero_factura + ': ' + dinero(a.monto) + (a.liquidada ? ' (pagada)' : ' (abono)')).join(' · ') : ''"></p>
            </div>
            <button type="button" @click="location.reload()" class="w-full py-3 bg-sky-500 text-white rounded-xl font-bold hover:bg-sky-600">Listo</button>
        </div>
    </div>
</div>

</div>

<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script src="/assets/js/foto-producto.js?v=1"></script>
<script>
function cuentasCobrar() {
    const CSRF = <?= json_encode(csrf_hash()) ?>;
    const sinAcento = s => String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    const hoy = new Date();
    return {
        clientes: <?= $json($lista) ?>,
        todos: <?= $json($todos) ?>,
        clienteSel: <?= (int) $clienteSel ?>,
        puedeCobrar: <?= $puedeCobrar ? 'true' : 'false' ?>,
        qCliente: '', favor: 0, cargado: false,
        q: '', filtro: <?= json_encode(in_array($ver, ['excedidos', 'antiguos'], true) ? $ver : 'todos') ?>, orden: 'saldo',
        abierto: false, cliente: null, facturas: [], factura: null, monto: '', forma: 'EFECTIVO', referencia: '',
        guardando: false, error: '', recibo: null, foto: null, fotoUrl: '',

        exigeFoto() { return ['YAPPY', 'TRANSFERENCIA', 'CHEQUE'].includes(this.forma); },
        // Estado de cuenta por WhatsApp: la ventana se abre ya (si no, el navegador la bloquea) y luego va a wa.me
        async whatsapp(c) {
            const w = window.open('', '_blank');
            try {
                const r = await fetch('/m/api/cliente/' + c.id + '/estado-cuenta', { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const d = await r.json();
                if (!r.ok) throw new Error(d.error || 'No se pudo armar el estado de cuenta');
                if (w) w.location = d.url; else location.href = d.url;
            } catch (e) { if (w) w.close(); alert(e.message); }
        },
        async elegirFoto(ev) {
            const f = ev.target.files && ev.target.files[0];
            if (!f) { this.foto = null; this.fotoUrl = ''; return; }
            try { this.foto = window.FotoProducto ? await FotoProducto.reducir(f) : f; } catch (e) { this.foto = f; }
            this.fotoUrl = URL.createObjectURL(this.foto);
        },

        dinero(n) { return '$' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); },
        fecha(f) { const d = String(f || '').slice(0, 10).split('-'); return d.length === 3 ? d[2] + '/' + d[1] : ''; },
        dias(c) { if (!c.ultima) return 0; const [d, m, a] = c.ultima.split('/'); return Math.floor((hoy - new Date(a, m - 1, d)) / 86400000); },
        visibles() {
            const q = sinAcento(this.q.trim());
            let l = this.clientes.filter(c => !q || sinAcento(c.nombre + ' ' + c.telefono + ' ' + c.ruc).includes(q));
            if (this.filtro === 'excedidos') l = l.filter(c => c.saldo > c.limite);
            if (this.filtro === 'antiguos') l = l.filter(c => this.dias(c) > 30);
            const o = this.orden;
            return l.slice().sort((a, b) => o === 'nombre' ? a.nombre.localeCompare(b.nombre) : (o === 'antiguo' ? this.dias(b) - this.dias(a) : b.saldo - a.saldo));
        },
        deuda() { return Math.round(this.facturas.reduce((s, f) => s + Number(f.pendiente), 0) * 100) / 100; },
        tope() { return Math.round((this.factura ? Number(this.factura.pendiente) : this.deuda()) * 100) / 100; },
        // Con «Abono a la cuenta», lo que pasa de la deuda queda a favor del cliente
        sobrante() { return this.factura ? 0 : Math.max(0, Math.round(((Number(this.monto) || 0) - this.tope()) * 100) / 100); },
        notaMonto() {
            const m = Number(this.monto) || 0;
            if (this.sobrante() > 0) return { texto: 'Quedarán ' + this.dinero(this.sobrante()) + ' a favor del cliente', clase: 'text-emerald-600 font-semibold' };
            if (this.factura && m > this.tope() + 0.005) return { texto: 'Es más de lo que debe de esta factura (' + this.dinero(this.tope()) + '). Para dejar saldo a favor usa «Abono a la cuenta».', clase: 'text-rose-600 font-semibold' };
            return { texto: m > 0 && this.deuda() > 0 ? 'Quedará debiendo ' + this.dinero(this.deuda() - m) : ' ', clase: 'text-slate-500' };
        },
        puedeEnviar() {
            const m = Number(this.monto) || 0;
            return !this.guardando && this.cargado && m > 0 && !(this.factura && m > this.tope() + 0.005) && !(this.exigeFoto() && !this.foto);
        },
        elegirFactura(f) { this.factura = f; this.monto = f ? Number(f.pendiente) : ''; this.$nextTick(() => this.$refs.monto.focus()); },

        init() { if (this.clienteSel && this.puedeCobrar) this.abrirId(this.clienteSel); },
        abrirId(id) {
            const c = this.todos.find(x => x.id === id) || this.clientes.find(x => x.id === id);
            if (c) this.abrir(c);
        },
        deposito() {
            this.cliente = null; this.recibo = null; this.qCliente = ''; this.error = ''; this.abierto = true;
            this.$nextTick(() => this.$refs.qCliente.focus());
        },
        clientesBuscados() {
            const q = sinAcento(this.qCliente.trim());
            return (q ? this.todos.filter(c => sinAcento([c.nombre, c.codigo, c.telefono, c.ruc].join(' ')).includes(q)) : this.todos).slice(0, 40);
        },

        async abrir(c) {
            this.cliente = c; this.facturas = []; this.factura = null; this.monto = ''; this.forma = 'EFECTIVO';
            this.referencia = ''; this.error = ''; this.recibo = null; this.abierto = true;
            this.favor = 0; this.cargado = false;
            if (location.search.includes('cliente=')) history.replaceState(null, '', location.pathname);
            this.foto = null; this.fotoUrl = ''; if (this.$refs.foto) this.$refs.foto.value = '';
            try {
                const r = await fetch('/m/api/cliente/' + c.id + '/pendientes', { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                const d = await r.json();
                if (!r.ok) throw new Error(d.error || 'No se pudo cargar');
                if (!this.cliente || this.cliente.id !== c.id) return;
                this.facturas = d.facturas || [];
                this.favor = Number(d.favor) || 0;
                this.cargado = true;
                this.$nextTick(() => this.$refs.monto.focus());
            } catch (e) { this.error = e.message; }
        },

        async cobrar() {
            if (this.exigeFoto() && !this.foto) { this.error = 'Adjunta la foto del comprobante.'; return; }
            if (!this.puedeEnviar()) return;
            const confirmarFavor = f => Dialogo.confirmar('Quedarán ' + this.dinero(f) + ' a favor de ' + this.cliente.nombre + '. ¿Correcto?', { ok: 'Sí, registrar' });
            const sobrante = this.sobrante();
            // guardando antes del diálogo: si no, el clic en él cuenta como «fuera» y cierra la ventana
            this.guardando = true; this.error = '';
            if (sobrante > 0 && !await confirmarFavor(sobrante)) { this.guardando = false; return; }
            try {
                // Cobro y foto van juntos: si la foto no llega, el cobro no se registra
                const datos = new FormData();
                datos.append('cliente_id', this.cliente.id);
                datos.append('monto', Number(this.monto));
                datos.append('forma_pago', this.forma);
                datos.append('referencia', this.forma === 'EFECTIVO' ? '' : this.referencia);
                if (sobrante > 0) datos.append('permitir_favor', '1');
                if (this.factura && this.factura.venta_id) datos.append('venta_id', this.factura.venta_id);
                if (this.foto && this.forma !== 'EFECTIVO') datos.append('foto', this.foto, 'comprobante.jpg');
                const enviar = async () => {
                    const r = await fetch('/m/api/cobro', {
                        method: 'POST', credentials: 'same-origin', body: datos,
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF },
                    });
                    const d = await r.json().catch(() => ({ error: 'La sesión expiró: recarga la página.' }));
                    return { r, d };
                };
                let { r, d } = await enviar();
                // Dos avisos posibles, uno tras otro: queda saldo a favor (la deuda cambió) y abono igual a uno recién registrado
                while (r.status === 409) {
                    if (d.repetido && !datos.has('confirmar_repetido')) {
                        if (!await Dialogo.confirmar(d.error, { ok: 'Es otro pago, registrar', peligro: true })) { this.guardando = false; return; }
                        datos.append('confirmar_repetido', '1');
                    } else if (Number(d.a_favor) > 0 && !datos.has('permitir_favor')) {
                        if (!await confirmarFavor(d.a_favor)) { this.guardando = false; return; }
                        datos.append('permitir_favor', '1');
                    } else break;
                    ({ r, d } = await enviar());
                }
                if (!r.ok) throw new Error(d.error || 'No se pudo registrar el cobro');
                this.recibo = d;
            } catch (e) { this.error = e.message; }
            this.guardando = false;
        },
    };
}
</script>
<?php $this->endSection(); ?>
