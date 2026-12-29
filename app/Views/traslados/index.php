<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>

<?php $s = $stats ?? []; $traslados = $traslados ?? []; $pagination = $pagination ?? []; ?>

<!-- Barra de búsqueda -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 mb-4">
    <form method="GET" id="search-form" class="flex flex-wrap items-end gap-3">

        <div class="flex-1 min-w-48">
            <label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-user mr-1"></i>Buscar por usuario</label>
            <div class="relative">
                <i class="fas fa-user absolute left-0 top-2 text-gray-400 text-xs"></i>
                <input type="text" name="buscar" id="search-input"
                    value="<?= esc($buscar ?? '') ?>"
                    placeholder="Nombre de quien realiza el traslado..."
                    class="w-full pl-5 py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none">
                <div id="search-spinner" class="absolute right-0 top-2 hidden">
                    <i class="fas fa-spinner fa-spin text-sky-500 text-xs"></i>
                </div>
            </div>
        </div>

        <div class="min-w-28">
            <label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-list-ol mr-1"></i>Por página</label>
            <select name="por_pagina" onchange="this.form.submit()"
                class="w-full py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none appearance-none">
                <?php foreach ([10, 25, 50, 100] as $n): ?>
                <option value="<?= $n ?>" <?= (($pagination['per_page'] ?? 25) == $n) ? 'selected' : '' ?>><?= $n ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="flex items-center gap-2 ml-auto">
            <span class="text-xs font-medium text-gray-400 whitespace-nowrap">
                <?= number_format($pagination['total'] ?? 0) ?> traslado(s)
                <?php if (!empty($buscar)): ?>
                <span class="text-sky-500">— filtrado</span>
                <?php endif; ?>
            </span>
            <?php if (!empty($buscar)): ?>
            <a href="/inventario/traslados"
                class="inline-flex items-center gap-1.5 px-3 py-2 border border-gray-200 text-gray-500 rounded-lg text-sm hover:bg-gray-50 transition"
                title="Quitar la búsqueda">
                <i class="fas fa-xmark"></i> Limpiar
            </a>
            <?php endif; ?>
            <a href="/inventario/traslados/nuevo"
                class="inline-flex items-center gap-1.5 px-4 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600 transition shadow-sm">
                <i class="fas fa-exchange-alt"></i> Nuevo Traslado
            </a>
        </div>
    </form>
</div>

<!-- Tabla -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">

    <div class="px-5 py-3.5 bg-gray-50/80 border-b border-gray-100 flex items-center justify-between">
        <span class="text-xs font-medium text-gray-500">Ordenado por más reciente</span>
        <span class="text-xs text-gray-400">
            Pág. <?= $pagination['current_page'] ?? 1 ?> / <?= $pagination['total_pages'] ?? 1 ?>
        </span>
    </div>

    <table class="w-full text-sm">
        <thead>
            <tr class="border-b border-gray-100 text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                <th class="px-5 py-3.5 bg-gray-50/80"><i class="fas fa-hashtag mr-1"></i>Traslado</th>
                <th class="px-5 py-3.5 bg-gray-50/80"><i class="fas fa-warehouse mr-1"></i>Origen</th>
                <th class="px-5 py-3.5 bg-gray-50/80"><i class="fas fa-location-arrow mr-1"></i>Destino</th>
                <th class="px-5 py-3.5 bg-gray-50/80 text-center"><i class="fas fa-toggle-on mr-1"></i>Estado</th>
                <th class="px-5 py-3.5 bg-gray-50/80"><i class="fas fa-user mr-1"></i>Enviado por</th>
                <th class="px-5 py-3.5 bg-gray-50/80 text-center">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
            <?php foreach ($traslados as $t): ?>
            <?php
                $badgeMap = [
                    'recibido'    => 'bg-emerald-500',
                    'en_transito' => 'bg-amber-500',
                    'borrador'    => 'bg-gray-400',
                    'cancelado'   => 'bg-red-500',
                ];
                $badgeClass = ($badgeMap[$t['estado']] ?? 'bg-gray-400') . ' text-white';
                // Texto e ícono de la etiqueta de estado
                [$badgeTxt, $badgeIcon] = match ($t['estado']) {
                    'recibido'    => ['Recibido', 'fa-check'],
                    'en_transito' => ['En tránsito', 'fa-truck'],
                    'borrador'    => ['Borrador', 'fa-pen'],
                    'cancelado'   => ['Cancelado', 'fa-ban'],
                    default       => [ucfirst(str_replace('_', ' ', (string) $t['estado'])), 'fa-circle'],
                };
            ?>
            <tr class="hover:bg-sky-50/40 transition-colors group">

                <!-- # -->
                <td class="px-5 py-3.5">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-lg bg-sky-500 text-white flex items-center justify-center shrink-0 shadow-sm shadow-sky-500/30">
                            <i class="fas fa-exchange-alt text-xs"></i>
                        </div>
                        <button type="button" onclick="verTraslado(<?= (int) $t['traslado_id'] ?>)" title="Ver los productos de este traslado" class="font-mono text-xs font-bold text-sky-600 hover:underline">#<?= $t['traslado_id'] ?></button>
                    </div>
                </td>

                <!-- Origen -->
                <td class="px-5 py-3.5 font-semibold text-gray-700 text-sm">
                    <?= esc($t['origen_nombre']) ?>
                </td>

                <!-- Destino -->
                <td class="px-5 py-3.5 text-gray-600 text-sm">
                    <div class="flex items-center gap-1.5">
                        <i class="fas fa-arrow-right text-gray-300 text-xs"></i>
                        <?= esc($t['destino_nombre']) ?>
                    </div>
                </td>

                <!-- Estado -->
                <td class="px-5 py-3.5 text-center">
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold whitespace-nowrap <?= $badgeClass ?>" title="<?= esc($badgeTxt) ?>"><i class="fas <?= $badgeIcon ?> text-[10px]"></i> <?= esc($badgeTxt) ?></span>
                </td>

                <!-- Enviado por -->
                <td class="px-5 py-3.5">
                    <p class="text-sm font-semibold text-gray-700"><?= esc($t['usuario_envia_nombre']) ?></p>
                    <p class="text-xs text-gray-400 mt-0.5"><?= date('d/m/Y H:i', strtotime($t['fecha_envio'])) ?></p>
                </td>

                <!-- Acciones -->
                <td class="px-5 py-3.5 text-center">
                    <div class="flex items-center justify-center gap-1.5">
                        <button type="button" onclick="verTraslado(<?= (int) $t['traslado_id'] ?>)" title="Ver detalle (productos)" aria-label="Ver detalle del traslado"
                            class="w-8 h-8 rounded-lg bg-sky-50 text-sky-600 hover:bg-sky-500 hover:text-white transition-colors flex items-center justify-center">
                            <i class="fas fa-eye text-xs"></i>
                        </button>
                        <?php if ($t['estado'] === 'en_transito'): ?>
                        <button type="button" onclick="abrirRecepcion(<?= (int) $t['traslado_id'] ?>)"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-emerald-500 text-white rounded-lg text-xs font-bold hover:bg-emerald-600 transition shadow-sm shadow-emerald-500/30">
                            <i class="fas fa-check"></i> Confirmar
                        </button>
                        <button type="button" onclick="cancelarTraslado(<?= (int) $t['traslado_id'] ?>)" title="Cancelar traslado (el stock vuelve al origen)" aria-label="Cancelar traslado"
                            class="w-8 h-8 rounded-lg bg-red-50 text-red-500 hover:bg-red-500 hover:text-white transition-colors flex items-center justify-center">
                            <i class="fas fa-ban text-xs"></i>
                        </button>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>

            <?php if (empty($traslados)): ?>
            <tr>
                <td colspan="6" class="px-4 py-16 text-center">
                    <div class="inline-flex flex-col items-center gap-2">
                        <div class="w-14 h-14 rounded-full bg-gray-100 flex items-center justify-center">
                            <i class="fas fa-exchange-alt text-gray-300 text-2xl"></i>
                        </div>
                        <p class="text-sm font-medium text-gray-400">No se encontraron traslados</p>
                        <?php if (empty($buscar)): ?>
                        <a href="/inventario/traslados/nuevo"
                            class="mt-1 text-sky-500 hover:underline text-sm font-medium">
                            Crear el primer traslado
                        </a>
                        <?php else: ?>
                        <a href="/inventario/traslados" class="mt-1 text-gray-400 hover:text-sky-500 text-xs">
                            Limpiar búsqueda
                        </a>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if (($pagination['total_pages'] ?? 1) > 1): ?>
<div class="mt-4">
    <?php echo view('partials/pagination', ['pagination' => $pagination]); ?>
</div>
<?php endif; ?>


<!-- Ventana: detalle del traslado -->
<style>
@media print {
    body * { visibility: hidden !important; }
    #traslado-modal, #traslado-modal * { visibility: visible !important; }
    #traslado-modal { position: absolute !important; inset: 0 !important; background: #fff !important; overflow: visible !important; padding: 0 !important; }
    #traslado-modal button { display: none !important; }
}
</style>
<div id="traslado-modal" class="fixed inset-0 bg-black/45 z-50 hidden items-start justify-center overflow-y-auto p-4 sm:p-8" onclick="if (event.target === this) cerrarTraslado()">
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-3xl">
        <button type="button" onclick="cerrarTraslado()" title="Cerrar" class="absolute top-3 right-4 z-10 text-3xl leading-none text-gray-300 hover:text-gray-500">&times;</button>
        <div id="traslado-modal-contenido"></div>
    </div>
</div>

<!-- Ventana: contar y recibir -->
<div x-data="recepcionTraslado()" @recibir-traslado.window="abrir($event.detail)" @keydown.escape.window="cerrar()">
    <div x-show="abierto" x-cloak style="display:none" class="fixed inset-0 bg-black/45 z-50 overflow-y-auto p-4 sm:p-8" @click.self="cerrar()">
        <div class="relative mx-auto bg-white rounded-2xl shadow-2xl w-full max-w-3xl">
            <div class="px-6 pt-5 pb-3 border-b border-gray-100">
                <h2 class="text-xl font-bold text-gray-900">Contar y recibir <span x-text="numero"></span></h2>
                <p class="text-sm text-gray-500 mt-0.5" x-text="ruta"></p>
                <p class="text-xs text-gray-400 mt-1">Escriba la cantidad exacta que llegó, aunque sea mayor o menor a la enviada: la diferencia queda registrada.</p>
            </div>
            <div class="px-6 py-2 divide-y divide-gray-100">
                <template x-for="(l, k) in lineas" :key="id + '-' + k">
                    <div class="py-3">
                        <div class="text-sm font-semibold text-gray-800" x-text="l.nombre"></div>
                        <div class="text-xs text-gray-500 mb-2" x-text="l.texto"></div>
                        <div class="flex flex-wrap items-center gap-2">
                            <select @change="elegirUnidad(l, $event.target)"
                                class="text-xs py-1.5 bg-amber-50 rounded border-amber-200 focus:border-amber-400 focus:ring-0 font-semibold text-amber-800">
                                <template x-for="u in l.unidades" :key="u.factor">
                                    <option :value="u.factor" :selected="u.factor === l.factor" x-text="u.nombre + (u.factor > 1 ? ' (' + u.factor + ')' : '')"></option>
                                </template>
                                <option value="otra">Caja / bulto de…</option>
                            </select>
                            <input type="number" step="any" min="0" x-model="l.valor"
                                class="w-24 text-right py-1.5 text-sm bg-gray-50 rounded-lg border border-gray-200 focus:border-sky-400 focus:ring-0 outline-none font-semibold">
                            <span class="text-sm font-bold" :class="recibida(l) !== l.enviada ? 'text-red-600' : 'text-amber-700'" x-text="textoEntran(l)"></span>
                        </div>
                    </div>
                </template>
            </div>
            <p class="px-6 pb-3 text-xs text-gray-500 whitespace-pre-line" x-show="notas" x-text="notas"></p>
            <div class="flex justify-end gap-2 px-6 py-4 border-t border-gray-100 bg-gray-50/70 rounded-b-2xl">
                <button type="button" @click="cerrar()" class="px-4 py-2 border border-gray-300 rounded-lg text-sm text-gray-600 hover:bg-white">Cerrar</button>
                <button type="button" @click="confirmar()" :disabled="enviando"
                    class="inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-500 text-white rounded-lg text-sm font-bold hover:bg-emerald-600 disabled:opacity-50">
                    <i class="fas fa-check"></i> Confirmar recepción
                </button>
            </div>
        </div>
    </div>
</div>
<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script>
    /* ── Detalle del traslado en una ventana ── */
    function cerrarTraslado() {
        var m = document.getElementById('traslado-modal');
        m.classList.add('hidden'); m.classList.remove('flex');
        document.getElementById('traslado-modal-contenido').innerHTML = '';
        document.body.style.overflow = '';
    }
    async function verTraslado(id) {
        var m = document.getElementById('traslado-modal'), c = document.getElementById('traslado-modal-contenido');
        c.innerHTML = '<div class="py-16 text-center text-gray-400"><i class="fas fa-spinner fa-spin mr-2"></i>Cargando traslado…</div>';
        m.classList.remove('hidden'); m.classList.add('flex'); document.body.style.overflow = 'hidden';
        try {
            var r = await fetch('/inventario/traslados/' + encodeURIComponent(id) + '/modal', { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
            if (!r.ok) throw new Error('No se pudo cargar el traslado');
            c.innerHTML = await r.text();
        } catch (e) { c.innerHTML = '<div class="py-16 text-center text-red-500">' + e.message + '</div>'; }
    }
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrarTraslado(); });

    async function cancelarTraslado(id) {
        var motivo = await Dialogo.pedir('¿Cancelar el traslado #' + id + '? Lo enviado vuelve al stock del depósito de origen.\n\nMotivo (opcional):');
        if (motivo === null) return;
        try {
            var r = await fetch('/inventario/traslados/' + id + '/cancelar', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>' },
                body: JSON.stringify({ motivo: motivo })
            });
            var res = await r.json();
            if (res.success) window.location.reload(); else alert('Error: ' + (res.error || 'No se pudo cancelar'));
        } catch (e) { alert('Ocurrió un error al cancelar el traslado'); }
    }

    /* ── Debounce de búsqueda ── */
    var searchTimeout;
    var searchInput = document.getElementById('search-input');
    if (searchInput) {
        searchInput.addEventListener('input', function(e) {
            clearTimeout(searchTimeout);
            var spinner = document.getElementById('search-spinner');
            if (e.target.value.length >= 2 || e.target.value.length === 0) {
                spinner.classList.remove('hidden');
                searchTimeout = setTimeout(function() {
                    buscarSinRecargar(document.getElementById('search-form'));
                }, 500);
            }
        });
    }

    /* ── Contar y recibir (misma lógica que la app del celular) ── */
    // Global y sin depender de la tabla: la búsqueda en vivo la reemplaza
    function abrirRecepcion(id) { window.dispatchEvent(new CustomEvent('recibir-traslado', { detail: id })); }

    function recepcionTraslado() {
        const NOMBRES_UM = { uds: 'Unidad', lb: 'Libra', kg: 'Kg', oz: 'Onza', gal: 'Galón', lt: 'Litro', m: 'Metro', pie: 'Pie', yd: 'Yarda', pulg: 'Pulgada' };
        const num = n => Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 });
        const plural = (nombre, n) => {
            const u = String(nombre).toLowerCase();
            if (n === 1 || u === 'kg' || /s$/.test(u)) return u;
            return u === 'galón' ? 'galones' : u + (/[aeiou]$/.test(u) ? 's' : 'es');
        };
        const cantidad = (n, base) => num(n) + ' ' + plural(base, Number(n));
        // La cantidad base en la presentación de ese factor, o null si no sale exacta con 2 decimales
        const enFactor = (base, factor) => {
            const q = Math.round(base / factor * 100) / 100;
            return Math.abs(q * factor - base) < 0.001 ? q : null;
        };
        // "2 sacos y 20 lb" (como desglose() de la app)
        const desglose = (total, pres, um) => {
            let resto = Math.round(total * 100) / 100;
            const lista = (pres || []).filter(p => p.factor > 1).sort((a, b) => b.factor - a.factor);
            if (!lista.length || resto < lista[lista.length - 1].factor) return '';
            const partes = [];
            lista.forEach(p => {
                const n = Math.floor((resto + 0.0001) / p.factor);
                if (n > 0) {
                    partes.push(n + ' ' + plural(p.nombre, n));
                    resto = Math.round((resto - n * p.factor) * 100) / 100;
                }
            });
            if (resto > 0) partes.push(num(resto) + ' ' + (!um || um === 'uds' ? plural('unidad', resto) : um));
            const ultimo = partes.pop();
            return partes.length ? partes.join(', ') + ' y ' + ultimo : ultimo;
        };

        function linea(i) {
            const enviada = Number(i.cantidad);
            const f = Number(i.factor_presentacion) || 1;
            const base = NOMBRES_UM[i.um] || 'Unidad';
            const unidades = [{ nombre: base, factor: 1 }];
            // La presentación con que se envió va primero: si ya no existe en el producto, se sigue ofreciendo
            (f > 1 ? [{ nombre: i.presentacion || 'Caja', factor: f }] : []).concat(i.unidades || []).forEach(u => {
                if (u.factor > 1 && !unidades.some(x => x.factor === u.factor)) unidades.push({ nombre: u.nombre, factor: u.factor });
            });
            unidades.sort((a, b) => a.factor - b.factor);
            let texto;
            if (f > 1) {
                const veces = Math.round(enviada / f * 100) / 100;
                texto = 'Enviaron ' + num(veces) + ' ' + plural(i.presentacion || 'Caja', veces) + ' de ' + num(f) + ' = ' + cantidad(enviada, base);
            } else {
                const d = desglose(enviada, i.unidades, i.um);
                texto = 'Enviaron ' + cantidad(enviada, base) + (d ? ' (' + d + ')' : '');
            }
            const q = f > 1 ? enFactor(enviada, f) : null;
            return { producto_id: i.producto_id, nombre: i.nombre, texto, enviada, unidades,
                     factor: q === null ? 1 : f, valor: String(q === null ? enviada : q) };
        }

        return {
            abierto: false,
            enviando: false,
            id: 0,
            numero: '',
            ruta: '',
            notas: '',
            lineas: [],
            async abrir(id) {
                try {
                    const r = await fetch('/m/api/traslado/' + encodeURIComponent(id), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
                    const t = await r.json();
                    if (!r.ok || t.error) return alert(t.error || 'No se pudo cargar el traslado');
                    if (t.estado !== 'en_transito') return alert('Este traslado no está en tránsito o ya fue recibido.');
                    this.id = t.traslado_id;
                    this.numero = t.numero;
                    this.ruta = t.origen_sucursal + ' → ' + t.destino_sucursal;
                    this.notas = t.notas || '';
                    this.lineas = t.items.map(linea);
                    this.enviando = false;
                    this.abierto = true;
                } catch (e) { alert('No se pudo cargar el traslado'); }
            },
            cerrar() { if (!this.enviando) this.abierto = false; },
            // En unidades base; sin tocar la línea sale exactamente lo enviado
            recibida(l) {
                const n = Math.round((parseFloat(l.valor) || 0) * l.factor * 100) / 100;
                return Math.abs(n - l.enviada) < 0.005 ? l.enviada : n;
            },
            textoEntran(l) {
                const n = this.recibida(l);
                const dif = Math.round((n - l.enviada) * 100) / 100;
                return (n === 1 ? 'Va a entrar ' : 'Van a entrar ') + cantidad(n, l.unidades[0].nombre)
                    + (dif !== 0 ? ' · ' + num(Math.abs(dif)) + (dif > 0 ? ' de más' : ' menos') + ' de lo enviado' : '');
            },
            // Cambiar de unidad convierte lo escrito si sale exacto; si no, se conserva el número
            async elegirUnidad(l, select) {
                let factor = parseFloat(select.value) || 1;
                if (select.value === 'otra') {
                    const texto = String(await Dialogo.pedir('¿Cuántas unidades trae cada caja o bulto?', '') ?? '').trim();
                    // "1,000" = mil; "12,5" = 12.5
                    factor = Math.round(Number(/^\d{1,3}(,\d{3})+$/.test(texto) ? texto.replace(/,/g, '') : texto.replace(',', '.')) * 100) / 100;
                    if (factor > 1 && !l.unidades.some(u => u.factor === factor)) {
                        l.unidades = [...l.unidades, { nombre: 'Caja', factor: factor }].sort((a, b) => a.factor - b.factor);
                    }
                }
                if (factor >= 1) {
                    const q = l.valor === '' ? null : enFactor(this.recibida(l), factor);
                    if (q !== null) l.valor = String(q);
                    l.factor = factor;
                }
                this.$nextTick(() => { select.value = String(l.factor); });
            },
            async confirmar() {
                if (this.enviando) return;
                this.enviando = true;
                const cuerpo = { recibidas: {} };
                this.lineas.forEach(l => { cuerpo.recibidas[l.producto_id] = this.recibida(l); });
                const enviar = () => fetch(`/inventario/traslados/${this.id}/recibir`, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>' },
                    body: JSON.stringify(cuerpo)
                });
                try {
                    let response = await enviar();
                    let res = await response.json();
                    if (response.status === 409 && res.avisos) {
                        if (!await Dialogo.confirmar(res.avisos.map(a => '• ' + a).join('\n\n') + '\n\n¿Está bien así?',
                            { titulo: res.error, ok: 'Sí, está bien', cancelar: 'Revisar' })) {
                            this.enviando = false;
                            return;
                        }
                        cuerpo.confirmar_avisos = true;
                        response = await enviar();
                        res = await response.json();
                    }
                    if (res.success) { window.location.reload(); return; }
                    alert('Error: ' + res.error);
                } catch (error) {
                    alert('Ocurrió un error al procesar la recepción');
                }
                this.enviando = false;
            }
        };
    }
</script>
<?php $this->endSection(); ?>
