<?php
/**
 * Nuevo pedido de compra, armado como una factura sin montos (web y celular).
 * Variables: $catalogo, $usuarioId, $movil (bool), $base ('/pedidos' | '/m/pedidos'), $api (URL del guardado)
 */
$jsonAttr = fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
$quien = (string) (\App\Libraries\Auth::user()['username'] ?? '');
$editar = $editar ?? null;
$proveedores = $proveedores ?? [];
?>
<div id="pf" class="<?= $movil ? 'pb-28 m-compacto' : 'pb-24' ?>">

  <?php if ($editar): ?>
  <div class="mb-4 rounded-xl px-4 py-3 text-sm" style="background:#fff7ed; border:1px solid #fdba74; color:#9a3412">
    <div class="flex flex-wrap items-center justify-between gap-2">
      <span><i class="fas fa-pen-to-square mr-1"></i>Editando el pedido <b class="font-mono"><?= esc($editar['numero']) ?></b>. Cambia lo que necesites y guarda.</span>
      <a href="<?= $base ?>/<?= (int) $editar['id'] ?>" class="font-semibold underline">Cancelar</a>
    </div>
    <div class="mt-3 flex flex-wrap items-center gap-2">
      <label class="font-semibold" for="pf-prov"><i class="fas fa-truck mr-1"></i>Proveedor:</label>
      <select id="pf-prov" onchange="PF.cambiarProveedor()" class="px-3 py-2 rounded-lg border border-orange-300 bg-white text-gray-900 text-sm min-w-[14rem]">
        <option value="0" <?= !$editar['proveedor_id'] ? 'selected' : '' ?>>— Sin proveedor —</option>
        <?php foreach ($proveedores as $pr): ?>
          <option value="<?= (int) $pr['proveedor_id'] ?>" <?= (int) $pr['proveedor_id'] === (int) $editar['proveedor_id'] ? 'selected' : '' ?>><?= esc($pr['nombre']) ?></option>
        <?php endforeach; ?>
      </select>
      <span class="text-xs">Todos los productos de este pedido se compran a este proveedor.</span>
    </div>
  </div>
  <?php endif; ?>

  <!-- Encabezado del documento -->
  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 mb-4">
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-sm">
      <div><p class="text-[11px] text-gray-500">Documento</p><p class="font-semibold text-gray-900">Pedido de compra</p></div>
      <div><p class="text-[11px] text-gray-500">Fecha</p><p class="font-semibold text-gray-900"><?= date('d/m/Y') ?></p></div>
      <div><p class="text-[11px] text-gray-500">Lo hace</p><p class="font-semibold text-gray-900"><?= esc($quien) ?></p></div>
      <div><p class="text-[11px] text-gray-500">Montos</p><p class="font-semibold text-gray-400">Sin montos (los pone el comprador)</p></div>
    </div>
    <?php if (!$editar): ?>
    <div class="mt-4 pt-4 border-t border-gray-100 flex flex-wrap items-center gap-3">
      <label for="pf-prov" class="text-sm font-semibold text-gray-700"><i class="fas fa-truck mr-1 text-gray-400"></i>Proveedor</label>
      <select id="pf-prov" onchange="PF.cambiarProveedor()" class="px-3 py-2.5 rounded-xl border border-gray-300 bg-white text-sm min-w-[16rem] focus:outline-none focus:ring-2 focus:ring-emerald-600">
        <option value="0">Automático: el proveedor de cada producto</option>
        <?php foreach ($proveedores as $pr): ?>
          <option value="<?= (int) $pr['proveedor_id'] ?>"><?= esc($pr['nombre']) ?></option>
        <?php endforeach; ?>
      </select>
      <span class="text-xs text-gray-400">Elige uno y todo el pedido va a ese proveedor. En automático se hace un pedido por proveedor.</span>
    </div>
    <?php endif; ?>
  </div>

  <!-- Búsqueda de productos -->
  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 mb-4 <?= $movil ? 'sticky top-0 z-20' : '' ?>">
    <div class="relative">
      <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-gray-400 text-sm"></i>
      <input type="search" id="pf-buscar" autofocus autocomplete="off" placeholder="Añadir un producto: escribe «4 sandias», «1 saco zapallo», el código o escanéalo…"
             class="w-full pl-10 pr-3 py-3 bg-gray-50 border border-gray-200 rounded-xl text-base focus:outline-none focus:ring-2 focus:ring-emerald-600 focus:bg-white">
      <div id="pf-res" class="hidden absolute left-0 right-0 top-full mt-1 z-30 bg-white border border-gray-200 rounded-xl shadow-xl max-h-80 overflow-y-auto divide-y divide-gray-100"></div>
    </div>
    <div class="flex flex-wrap items-center gap-2 mt-2.5 text-xs">
      <button type="button" onclick="PF.sugeridos()" class="px-3 py-1.5 rounded-full bg-amber-100 text-amber-900 font-semibold">⚠ Agregar los que faltan (<span id="pf-n-sug">0</span>)</button>
      <button type="button" onclick="PF.verNuevo()" class="px-3 py-1.5 rounded-full bg-violet-100 text-violet-800 font-semibold">+ Producto que no está en el sistema</button>
      <span class="text-gray-400 hidden sm:inline">Enter agrega el primero de la lista</span>
    </div>
  </div>

  <!-- Líneas -->
  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-4">
    <div class="overflow-x-auto">
      <table class="w-full text-sm">
        <thead style="background:#14532d">
          <tr class="text-white text-xs uppercase tracking-wider">
            <th class="px-3 py-2.5 text-left w-10">#</th>
            <th class="px-3 py-2.5 text-left">Producto</th>
            <th class="px-3 py-2.5 text-right hidden sm:table-cell" title="Existencia actual en la tienda">En tienda</th>
            <th class="px-3 py-2.5 text-left hidden sm:table-cell">Presentación</th>
            <th class="px-3 py-2.5 text-center">Cantidad</th>
            <th class="px-2 py-2.5 w-10"></th>
          </tr>
        </thead>
        <tbody id="pf-lineas"></tbody>
      </table>
    </div>
    <div id="pf-vacio" class="px-4 py-10 text-center text-gray-400 text-sm"><i class="fas fa-clipboard-list text-3xl mb-2 block text-gray-300"></i>Todavía no hay productos. Búscalos arriba y se agregan aquí.</div>
  </div>

  <!-- Productos que no están en el sistema -->
  <div id="pf-nuevo" class="hidden bg-white rounded-2xl border border-dashed border-gray-300 p-4 mb-4">
    <p class="text-sm font-semibold text-gray-800 mb-2"><i class="fas fa-plus-circle text-violet-600 mr-1"></i>Producto que no está en el sistema</p>
    <form class="grid grid-cols-12 gap-2" onsubmit="event.preventDefault(); PF.agregarNuevo()">
      <input id="nv-nombre" placeholder="Nombre (ej. Coditos Roma 200 g)" class="col-span-12 sm:col-span-6 px-3 py-2 border border-gray-200 rounded-xl text-sm">
      <input id="nv-cant" type="number" step="any" min="0" placeholder="Cant." class="col-span-4 sm:col-span-2 px-3 py-2 border border-gray-200 rounded-xl text-sm">
      <input id="nv-unidad" placeholder="caja" class="col-span-5 sm:col-span-2 px-3 py-2 border border-gray-200 rounded-xl text-sm">
      <button class="col-span-3 sm:col-span-2 text-white rounded-xl text-sm font-semibold" style="background:#14532d">Agregar</button>
    </form>
    <p class="text-[11px] text-gray-400 mt-2">Queda en las notas del primer pedido. Para recibirlo en el inventario hay que crearlo después en Productos.</p>
    <div id="pf-nuevos" class="mt-2 space-y-1"></div>
  </div>

  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4 mb-4">
    <label class="block text-xs font-semibold text-gray-500 mb-1">Nota para el comprador <span class="font-normal text-gray-400">(opcional)</span></label>
    <textarea id="pf-notas" rows="2" placeholder="Ej. traer el arroz de la marca de siempre" class="w-full px-3 py-2 border border-gray-200 rounded-xl text-sm"></textarea>
  </div>

  <div id="pf-borrador" class="hidden mb-4 bg-amber-50 border border-amber-200 text-amber-900 rounded-xl px-4 py-2.5 text-sm flex items-center justify-between gap-3">
    <span>Se recuperó el pedido que estabas armando.</span>
    <button type="button" onclick="PF.limpiar(true)" class="font-semibold underline">Empezar de cero</button>
  </div>

  <!-- Barra de guardado -->
  <div class="fixed inset-x-0 z-20 bg-white border-t border-gray-200 px-4 py-2.5 shadow-lg flex items-center justify-between gap-3 <?= $movil ? '' : 'lg:left-64' ?>" style="bottom: <?= $movil ? '78px' : '0' ?>">
    <div class="min-w-0">
      <p class="text-[11px] text-gray-500">Se crea un pedido por proveedor</p>
      <p id="pf-resumen" class="font-bold text-sm truncate" style="color:#14532d">0 productos</p>
    </div>
    <div class="flex gap-2">
      <button type="button" onclick="PF.limpiar()" class="px-3 py-2.5 rounded-xl text-sm font-semibold bg-gray-100 text-gray-700">Limpiar</button>
      <button type="button" id="pf-guardar" onclick="PF.guardar()" class="px-5 py-2.5 rounded-xl text-sm font-bold text-white disabled:opacity-50" style="background:#14532d"><i class="fas fa-floppy-disk mr-1"></i>Guardar pedido</button>
    </div>
  </div>
  <div id="pf-toast" class="fixed left-1/2 -translate-x-1/2 top-6 z-[60] pointer-events-none opacity-0 transition-opacity bg-slate-900 text-white text-sm font-semibold px-4 py-2.5 rounded-full shadow-lg"></div>
</div>

<script>
const PF = (() => {
  const CAT = <?= $jsonAttr($catalogo) ?>;
  const API = <?= $jsonAttr($api) ?>;
  const BASE = <?= $jsonAttr($base) ?>;
  const EDITAR = <?= $jsonAttr($editar) ?>;
  const EDITAR_ID = EDITAR ? EDITAR.id : 0;
  const CSRF = <?= $jsonAttr(csrf_hash()) ?>;
  const CLAVE = 'pedido_borrador_v2_<?= (int) $usuarioId ?>' + (EDITAR_ID ? '_e' + EDITAR_ID : '');
  const UNIDADES = ['saco', 'caja', 'bulto', 'lb', 'libra', 'mazo', 'tira', 'docena', 'paquete', 'paca', 'galon', 'galón', 'und', 'unidad', 'tarro', 'bolsa', 'atado', 'cesta', 'quintal', 'qq'];

  const porId = {};
  CAT.forEach(p => { porId[p.id] = p; p._q = norm(p.n + ' ' + p.c + ' ' + p.b); });
  let sel = {}, nuevos = [], orden = 0, parsed = {q: 0, texto: '', unidad: ''}, resultados = [];

  function norm(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
  function esc(s) { const d = document.createElement('div'); d.textContent = String(s ?? ''); return d.innerHTML; }
  function num(n) { return (Math.round(n * 100) / 100).toLocaleString('en-US', {maximumFractionDigits: 2}); }
  function toast(m) { const t = document.getElementById('pf-toast'); t.textContent = m; t.style.opacity = 1; clearTimeout(toast.t); toast.t = setTimeout(() => t.style.opacity = 0, 2500); }
  function provId() { const s = document.getElementById('pf-prov'); return s ? (Number(s.value) || 0) : 0; }
  function unico() { return !!EDITAR_ID || provId() > 0; }
  function provElegido() { const s = document.getElementById('pf-prov'); return s ? (s.options[s.selectedIndex].text.replace(/^— Sin proveedor —$/, 'Sin proveedor')) : ''; }
  function singular(w) { w = norm(w); return w.replace(/(es|s)$/, m => (w.length > 3 ? '' : m)); }

  /** Escribir como en el WhatsApp: "4 sandias", "1 saco zapallo", "20 lb muslo", "1/4 acido". */
  function parsear(t) {
    const m = String(t || '').trim().match(/^(\d+(?:[.,]\d+)?|\d+\/\d+)\s+(.+)$/);
    if (!m) return {q: 0, texto: String(t || ''), unidad: ''};
    let q = m[1];
    if (q.includes('/')) { const [a, b] = q.split('/').map(Number); q = b ? a / b : 0; } else q = parseFloat(q.replace(',', '.'));
    let texto = m[2], unidad = '';
    const w = texto.split(/\s+/);
    if (w.length > 1 && UNIDADES.includes(singular(w[0]))) { unidad = singular(w[0]); texto = w.slice(1).join(' '); }
    return {q: Math.round(q * 100) / 100, texto, unidad};
  }
  function pres(p, u) { return (p.pres || []).find(x => x.id === u) || null; }
  function factor(p, u) { const x = pres(p, u); return x ? x.f : 1; }
  function presPara(p, unidad, defecto) {
    if (!unidad) return defecto;
    const x = (p.pres || []).find(u => singular(u.n).startsWith(unidad) || unidad.startsWith(singular(u.n)));
    return x ? x.id : defecto;
  }
  function nombreUnidad(p, u, q) {
    const x = pres(p, u); if (!x) return p.um;
    const n = x.n.toLowerCase();
    if (q === 1 || /\s/.test(n)) return n;
    return /[aeiou]$/.test(n) ? n + 's' : n + 'es';
  }
  function hay(p) {
    let resto = p.ex, partes = [];
    if (resto <= 0) return num(resto) + ' ' + p.um;
    [...(p.pres || [])].sort((a, b) => b.f - a.f).forEach(x => {
      const k = Math.floor(resto / x.f + 1e-9);
      if (k > 0) { partes.push(k + ' ' + nombreUnidad(p, x.id, k)); resto = Math.round((resto - k * x.f) * 100) / 100; }
    });
    if (resto > 0 || !partes.length) partes.push(num(resto) + ' ' + p.um);
    return partes.join(' y ');
  }
  function sugEn(p, u) { const f = factor(p, u); return p.sug > 0 ? Math.max(1, Math.ceil(p.sug / f - 1e-9)) : 0; }

  /** Aviso informativo (nunca bloquea): ¿conviene pedir en cajas o en unidades? */
  function mayorPres(p, tope) {
    return [...(p.pres || [])].filter(x => x.f > 1 && (tope === undefined || x.f <= tope + 1e-9)).sort((a, b) => b.f - a.f)[0] || null;
  }
  function aviso(p, s) {
    const need = p.sug > 0 ? p.sug : 0;
    const btn = (txt, js) => `<button type="button" onclick="${js}" class="ml-1 px-2 py-0.5 rounded-md bg-white border border-current font-semibold">${esc(txt)}</button>`;
    const caja = (cls, txt, boton) => `<p class="mt-1 text-[11px] leading-snug rounded-lg px-2 py-1 ${cls}">${txt} ${boton}</p>`;
    const AMB = 'bg-amber-50 text-amber-800', VER = 'bg-emerald-50 text-emerald-800';
    if (s.u > 0) {
      const f = factor(p, s.u);
      if (f <= 1) return '';
      if (Math.abs(s.q - Math.round(s.q)) > 1e-9) {
        const und = Math.round(s.q * f * 100) / 100;
        return caja(AMB, `Las cajas se piden completas; ¿pides ${esc(num(und))} ${esc(p.um)}?`, btn('Pedir ' + num(und) + ' ' + p.um, `PF.aBase(${p.id}, ${und})`));
      }
      if (need <= 0) return '';
      const pedido = s.q * f;
      if (need < f * 0.5) {
        const n = Math.max(1, Math.ceil(need - 1e-9));
        return caja(AMB, `Solo faltan ${esc(num(need))} ${esc(p.um)}. Una ${esc(nombreUnidad(p, s.u, 1))} trae ${esc(num(f))}. Mejor pide ${esc(num(n))} ${esc(p.um)}.`, btn('Pedir ' + num(n) + ' ' + p.um, `PF.aBase(${p.id}, ${n})`));
      }
      if (pedido > need + f) {
        const z = Math.max(1, Math.ceil(need / f - 1e-9));
        return caja(AMB, `Pides ${esc(num(s.q))} ${esc(nombreUnidad(p, s.u, s.q))} (${esc(num(pedido))} ${esc(p.um)}) pero solo faltan ${esc(num(need))} ${esc(p.um)}: sobrarían ${esc(num(pedido - need))} ${esc(p.um)}.`, btn('Pedir ' + num(z) + ' ' + nombreUnidad(p, s.u, z), `PF.aCajas(${p.id}, ${s.u}, ${z})`));
      }
      return '';
    }
    const m = mayorPres(p, need);
    if (!m || need < m.f) return '';
    const x = Math.floor(need / m.f + 1e-9), r = Math.round((need - x * m.f) * 100) / 100;
    return caja(VER, `Faltan ${esc(num(need))} ${esc(p.um)} = ${esc(num(x))} ${esc(nombreUnidad(p, m.id, x))}${r > 0 ? ' + ' + esc(num(r)) + ' ' + esc(p.um) : ''}. Puedes pedir ${esc(num(x))} ${esc(nombreUnidad(p, m.id, x))}.`, btn('Pedir ' + num(x) + ' ' + nombreUnidad(p, m.id, x), `PF.aCajas(${p.id}, ${m.id}, ${x})`));
  }

  // ── búsqueda ──
  function buscar() {
    const q = norm(parsed.texto).trim().split(/\s+/).filter(Boolean).map(w => w.length > 3 ? w.replace(/(es|s)$/, '') : w);
    if (!q.length) return [];
    return CAT.filter(p => q.every(w => p._q.includes(w))).slice(0, 12);
  }
  function pintarResultados() {
    const box = document.getElementById('pf-res');
    resultados = buscar();
    if (!parsed.texto.trim()) { box.classList.add('hidden'); return; }
    box.classList.remove('hidden');
    box.innerHTML = resultados.length ? resultados.map(p => {
      const u = presPara(p, parsed.unidad, sel[p.id] ? sel[p.id].u : p.pd);
      const q = parsed.q > 0 ? parsed.q : 1;
      const nivel = p.ex <= 0 ? 'bg-rose-100 text-rose-700' : (p.min > 0 && p.ex <= p.min ? 'bg-amber-100 text-amber-800' : 'bg-gray-100 text-gray-600');
      return `<button type="button" onclick="PF.agregar(${p.id}, ${q}, ${u})" class="w-full text-left px-3 py-2.5 flex items-center gap-3 hover:bg-emerald-50">
        <div class="flex-1 min-w-0"><p class="text-sm font-semibold text-gray-900 leading-tight">${esc(p.n)}</p>
          <p class="text-[11px] mt-0.5 flex flex-wrap gap-1"><span class="font-mono text-gray-400">${esc(p.c)}</span>
            <span class="px-1.5 rounded bg-slate-100 text-slate-600">${esc(p.pvn || 'Sin proveedor')}</span>
            <span class="px-1.5 rounded ${nivel}">Hay ${esc(hay(p))}</span>${sel[p.id] ? '<span class="px-1.5 rounded bg-emerald-100 text-emerald-700">ya está</span>' : ''}</p></div>
        <span class="text-xs font-bold text-white px-2.5 py-1.5 rounded-lg whitespace-nowrap" style="background:#14532d">+ ${num(q)} ${esc(nombreUnidad(p, u, q))}</span></button>`;
    }).join('') : `<div class="px-4 py-4 text-sm text-gray-500">No hay productos con “${esc(parsed.texto.trim())}”. Si no está en el sistema, usa “Producto que no está en el sistema”.</div>`;
  }

  // ── líneas ──
  function elegidos() { return CAT.filter(p => sel[p.id]).sort((a, b) => (a.pvn || '').localeCompare(b.pvn || '', 'es') || sel[a.id].o - sel[b.id].o); }
  function pintar() {
    const items = elegidos();
    let html = '', prov = null, n = 0;
    items.forEach(p => {
      const s = sel[p.id], nombreProv = unico() ? provElegido() : (p.pvn || 'Sin proveedor');
      if (nombreProv !== prov) { prov = nombreProv; html += `<tr class="bg-slate-50"><td colspan="6" class="px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide text-slate-500"><i class="fas fa-truck mr-1"></i>${esc(prov)} <span class="font-normal normal-case text-slate-400">${unico() ? '· proveedor de este pedido' : (nombreProv === 'Sin proveedor' ? '· elige un proveedor arriba para estos' : '· una compra aparte')}</span></td></tr>`; }
      const ops = `<option value="0" ${s.u === 0 ? 'selected' : ''}>${esc(p.um)}</option>` + (p.pres || []).map(x => `<option value="${x.id}" ${s.u === x.id ? 'selected' : ''}>${esc(x.n)} ×${num(x.f)}</option>`).join('');
      const av = aviso(p, s);
      n++;
      html += `<tr class="border-t border-gray-100">
        <td class="px-3 py-2 text-gray-400 text-xs">${n}</td>
        <td class="px-3 py-2"><p class="font-semibold text-gray-900 leading-tight">${esc(p.n)}</p><p class="text-[11px] text-gray-400"><span class="font-mono">${esc(p.c)}</span><span class="sm:hidden"> · Hay ${esc(hay(p))}</span></p>
          <select onchange="PF.unidad(${p.id}, this.value)" class="sm:hidden mt-1 bg-white border border-gray-200 text-xs rounded-lg px-1.5 py-1">${ops}</select>${av}</td>
        <td class="px-3 py-2 text-right hidden sm:table-cell text-xs ${p.ex <= 0 ? 'text-rose-600 font-semibold' : 'text-gray-600'}">${esc(hay(p))}</td>
        <td class="px-3 py-2 hidden sm:table-cell"><select onchange="PF.unidad(${p.id}, this.value)" class="bg-white border border-gray-200 text-sm rounded-lg px-2 py-1.5">${ops}</select></td>
        <td class="px-3 py-2"><div class="flex items-center justify-center bg-gray-100 rounded-xl p-0.5 w-fit mx-auto">
          <button type="button" onclick="PF.mas(${p.id}, -1)" class="w-8 h-8 rounded-lg bg-white text-gray-700 font-bold" aria-label="Menos">−</button>
          <input type="number" min="0" step="any" inputmode="decimal" value="${s.q}" onchange="PF.cantidad(${p.id}, this.value)" class="w-14 text-center bg-transparent font-bold focus:outline-none">
          <button type="button" onclick="PF.mas(${p.id}, 1)" class="w-8 h-8 rounded-lg text-white font-bold" style="background:#14532d" aria-label="Más">+</button></div>
          ${s.u > 0 ? `<p class="text-[11px] text-center text-gray-500 mt-1">= <b>${num(s.q * factor(p, s.u))}</b> ${esc(p.um)}</p>` : ''}</td>
        <td class="px-2 py-2 text-center"><button type="button" onclick="PF.cantidad(${p.id}, 0)" class="text-gray-300 hover:text-rose-500 px-1" title="Quitar"><i class="fas fa-xmark"></i></button></td></tr>`;
    });
    if (EDITAR_ID && EDITAR.bloqueadas.length) {
      html = `<tr class="bg-emerald-50"><td colspan="6" class="px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide text-emerald-700"><i class="fas fa-lock mr-1"></i>Ya comprado (no se cambia)</td></tr>`
        + EDITAR.bloqueadas.map(b => `<tr class="border-t border-gray-100 bg-emerald-50/40"><td class="px-3 py-2 text-emerald-600"><i class="fas fa-check"></i></td><td class="px-3 py-2" colspan="3"><span class="font-semibold text-gray-800">${esc(b.nombre)}</span> <span class="font-mono text-[11px] text-gray-400">${esc(b.codigo)}</span></td><td class="px-3 py-2 text-center font-bold text-emerald-700">${num(b.comprada)} ${esc(b.unidad)}</td><td></td></tr>`).join('') + html;
    }
    document.getElementById('pf-lineas').innerHTML = html;
    document.getElementById('pf-vacio').classList.toggle('hidden', items.length > 0 || (EDITAR_ID && EDITAR.bloqueadas.length > 0));
    const provs = unico() ? 1 : new Set(items.map(p => p.pvn || 'Sin proveedor')).size;
    const total = items.length + nuevos.length + (EDITAR_ID ? EDITAR.bloqueadas.length : 0);
    document.getElementById('pf-resumen').textContent = total + (total === 1 ? ' producto' : ' productos') + (provs ? ' · ' + provs + (provs === 1 ? ' proveedor' : ' proveedores') : '');
    document.getElementById('pf-guardar').disabled = items.length === 0 && !(EDITAR_ID && EDITAR.bloqueadas.length);
    document.getElementById('pf-n-sug').textContent = CAT.filter(p => p.sug > 0 && !sel[p.id]).length;
    document.getElementById('pf-nuevos').innerHTML = nuevos.map((x, i) => `<div class="flex items-center gap-2 text-sm"><span class="font-bold text-violet-700">${num(x.cantidad)} ${esc(x.unidad)}</span><span class="flex-1">${esc(x.nombre)}</span><button type="button" onclick="PF.quitarNuevo(${i})" class="text-gray-300 hover:text-rose-500"><i class="fas fa-xmark"></i></button></div>`).join('');
    if (nuevos.length) document.getElementById('pf-nuevo').classList.remove('hidden');
    guardarBorrador();
  }
  function guardarBorrador() {
    try {
      const notas = document.getElementById('pf-notas').value;
      if (!Object.keys(sel).length && !nuevos.length && !notas) localStorage.removeItem(CLAVE);
      else localStorage.setItem(CLAVE, JSON.stringify({sel, nuevos, notas}));
    } catch (e) {}
  }
  function poner(id, q, u) {
    const p = porId[id]; if (!p) return;
    q = Math.round(Math.max(0, Number(q) || 0) * 100) / 100;
    if (q <= 0) delete sel[id]; else sel[id] = {q, u: u ?? (sel[id] ? sel[id].u : p.pd), o: sel[id] ? sel[id].o : ++orden};
    pintar();
  }
  async function post(url, data) {
    const r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: JSON.stringify(data)});
    let j = null; try { j = await r.json(); } catch (e) {}
    if (!r.ok || !j || j.error) throw new Error(j && j.error ? j.error : 'Se perdió la sesión o la conexión. Tu pedido sigue guardado en este equipo: recarga e inténtalo de nuevo.');
    return j;
  }

  let guardando = false;
  return {
    init() {
      if (EDITAR_ID) {
        // se abre con lo que ya tiene el pedido (un borrador guardado de esta edición tiene prioridad)
        EDITAR.lineas.forEach(l => { const p = porId[l.producto_id]; if (p) sel[p.id] = {q: l.cantidad, u: pres(p, l.unidad_id) ? l.unidad_id : 0, o: ++orden}; });
        document.getElementById('pf-notas').placeholder = 'Nota para agregar al pedido (opcional)';
      }
      try {
        const b = JSON.parse(localStorage.getItem(CLAVE) || 'null');
        if (b) {
          if (EDITAR_ID) sel = {};
          Object.entries(b.sel || {}).forEach(([id, s]) => { const p = porId[id]; if (p) sel[id] = {q: s.q, u: pres(p, s.u) ? s.u : 0, o: ++orden}; });
          nuevos = b.nuevos || [];
          document.getElementById('pf-notas').value = b.notas || '';
          if (Object.keys(sel).length || nuevos.length) document.getElementById('pf-borrador').classList.remove('hidden');
        }
      } catch (e) {}
      const inp = document.getElementById('pf-buscar');
      inp.addEventListener('input', () => { parsed = parsear(inp.value); pintarResultados(); });
      inp.addEventListener('keydown', e => {
        if (e.key === 'Escape') { inp.value = ''; parsed = parsear(''); pintarResultados(); return; }
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const t = norm(parsed.texto).trim(); if (!t) return;
        const exacto = CAT.find(p => norm(p.c) === t || norm(p.b).split(' ').includes(t));
        const p = exacto || resultados[0];
        if (!p) { toast('No se encontró'); return; }
        const u = presPara(p, parsed.unidad, sel[p.id] ? sel[p.id].u : p.pd);
        PF.agregar(p.id, parsed.q > 0 ? parsed.q : 1, u);
      });
      document.addEventListener('click', e => { if (!e.target.closest('#pf-buscar') && !e.target.closest('#pf-res')) document.getElementById('pf-res').classList.add('hidden'); });
      document.getElementById('pf-notas').addEventListener('input', guardarBorrador);
      if (window.LectorTeclado) LectorTeclado.escuchar(codigo => {
        const c = norm(codigo);
        const p = CAT.find(x => norm(x.c) === c || norm(x.b).split(' ').includes(c));
        if (p) { poner(p.id, (sel[p.id]?.q || 0) + 1); toast('+1 ' + p.n); } else toast('No se encontró ' + codigo);
      });
      pintar();
    },
    agregar(id, q, u) {
      const p = porId[id]; if (!p) return;
      poner(id, (sel[id] ? sel[id].q : 0) + q, u);
      toast('+' + num(q) + ' ' + p.n);
      const inp = document.getElementById('pf-buscar'); inp.value = ''; parsed = parsear(''); pintarResultados(); inp.focus();
    },
    mas(id, d) { const s = sel[id]; poner(id, Math.max(0, (s ? s.q : 0) + d)); },
    cantidad(id, v) { poner(id, v); },
    aBase(id, q) { poner(id, q, 0); },
    aCajas(id, u, q) { poner(id, q, u); },
    unidad(id, v) { if (sel[id]) { sel[id].u = Number(v) || 0; pintar(); } },
    sugeridos() {
      let n = 0;
      CAT.forEach(p => { if (p.sug > 0 && !sel[p.id]) { sel[p.id] = {q: sugEn(p, p.pd), u: p.pd, o: ++orden}; n++; } });
      pintar(); toast(n ? `Se agregaron ${n} productos. Revisa las cantidades.` : 'No falta nada por pedir');
    },
    cambiarProveedor() { pintar(); },
    verNuevo() { document.getElementById('pf-nuevo').classList.toggle('hidden'); },
    agregarNuevo() {
      const nombre = document.getElementById('nv-nombre').value.trim();
      const cantidad = Number(document.getElementById('nv-cant').value) || 0;
      const unidad = document.getElementById('nv-unidad').value.trim() || 'unidad';
      if (!nombre || cantidad <= 0) { toast('Escribe el nombre y la cantidad'); return; }
      nuevos.push({nombre, cantidad, unidad});
      ['nv-nombre', 'nv-cant', 'nv-unidad'].forEach(i => document.getElementById(i).value = '');
      pintar();
    },
    quitarNuevo(i) { nuevos.splice(i, 1); pintar(); },
    async limpiar(sinPreguntar) {
      if (!sinPreguntar && (Object.keys(sel).length || nuevos.length) && !await Dialogo.confirmar('¿Borrar todo el pedido que estás armando?')) return;
      sel = {}; nuevos = []; document.getElementById('pf-notas').value = '';
      document.getElementById('pf-borrador').classList.add('hidden');
      pintar();
    },
    async guardar() {
      if (guardando) return;
      const items = elegidos();
      if (!items.length) { toast('El pedido está vacío'); return; }
      const provs = unico() ? 1 : new Set(items.map(p => p.pvn || 'Sin proveedor')).size;
      if (!await Dialogo.confirmar(EDITAR_ID ? `¿Guardar los cambios del pedido (${items.length} productos sin comprar)?` : `¿Guardar el pedido de ${items.length + nuevos.length} productos?\n\nSe crea ${provs === 1 ? 'un pedido' : provs + ' pedidos (uno por proveedor)'} y el comprador los verá para comprarlos.`)) return;
      guardando = true;
      const btn = document.getElementById('pf-guardar'); btn.disabled = true;
      try {
        const r = await post(API, {editar_id: EDITAR_ID, proveedor_id: provId(), lineas: items.map(p => ({producto_id: p.id, cantidad: sel[p.id].q, unidad_id: sel[p.id].u || 0})), nuevos, notas: document.getElementById('pf-notas').value});
        try { localStorage.removeItem(CLAVE); } catch (e) {}
        if (EDITAR_ID && r.omitidas && r.omitidas.length) alert('Ya estaban comprados y no se tocaron: ' + r.omitidas.join(', '));
        location.href = EDITAR_ID ? BASE + '/' + EDITAR_ID : BASE;
      } catch (e) { alert(e.message); guardando = false; btn.disabled = false; }
    },
  };
})();
document.addEventListener('DOMContentLoaded', () => PF.init());
</script>
