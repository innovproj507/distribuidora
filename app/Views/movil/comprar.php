<?php
/**
 * Lista de compras de un pedido (comprador en la ciudad).
 * Variables: $pedido (compra_id, numero_factura, tienda, notas, proveedor_id, numero_factura_proveedor, lineas[]), $proveedores
 */
$this->extend('layouts/movil');
$j = fn ($v) => json_encode($v, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
// Los productos que no están en el sistema viajan en las notas del pedido
$notas = trim((string) $pedido['notas']);
?>
<?php $this->section('content'); ?>

<div class="card mb-3">
  <div class="flex items-center justify-between gap-3">
    <div class="min-w-0">
      <p class="text-sm font-semibold truncate">🚚 <?= esc($pedido['proveedor']) ?></p>
      <p class="text-xs" style="color:var(--ink-soft)">🏪 <?= esc($pedido['tienda']) ?> · <?= esc($pedido['numero_factura']) ?> · <?= date('d/m/Y', strtotime((string) $pedido['fecha_registro'])) ?></p>
    </div>
    <div class="text-right flex-shrink-0">
      <p class="font-mono text-sm font-semibold" id="c-gastado">$0.00</p>
      <p class="text-[10px]" style="color:var(--ink-soft)">comprado</p>
    </div>
  </div>
  <div class="mt-2.5">
    <div class="flex justify-between text-[11px] mb-1" style="color:var(--ink-soft)"><span id="c-avance-txt">0 de 0 productos</span><span id="c-avance-pct">0%</span></div>
    <div class="h-2 rounded-full" style="background:var(--line)"><div id="c-avance-bar" class="h-2 rounded-full" style="width:0; background:var(--green); transition:width .25s"></div></div>
  </div>
  <?php if ($notas !== ''): ?>
  <details class="mt-2.5"><summary class="text-xs font-semibold cursor-pointer" style="color:var(--navy)">Notas del pedido</summary>
    <p class="text-xs mt-1.5 whitespace-pre-line" style="color:var(--ink-soft)"><?= esc($notas) ?></p></details>
  <?php endif; ?>
</div>

<div class="card mb-3 !p-3">
  <div class="flex items-center justify-between gap-2">
    <div><p class="text-sm font-semibold">📷 Factura del proveedor</p><p class="text-[11px]" style="color:var(--ink-soft)">Toma la foto apenas compres. Puedes subir varias.</p></div>
    <label class="px-3 py-2 rounded-xl text-sm font-semibold text-white cursor-pointer" style="background:var(--navy)">Foto<input type="file" accept="image/*" capture="environment" class="hidden" onchange="subirFoto(this)"></label>
  </div>
  <div id="c-fotos" class="flex gap-2 mt-2 flex-wrap"></div>
</div>

<div class="flex gap-2 mb-3 text-xs font-semibold" id="c-filtros">
  <button type="button" data-f="faltan" class="c-f px-3 py-1.5 rounded-full border">Faltan (<span id="n-faltan">0</span>)</button>
  <button type="button" data-f="hechos" class="c-f px-3 py-1.5 rounded-full border">Listos (<span id="n-hechos">0</span>)</button>
  <button type="button" data-f="todos" class="c-f px-3 py-1.5 rounded-full border">Todos</button>
</div>
<input type="search" id="c-buscar" placeholder="Buscar en la lista…" autocomplete="off" class="field-input mb-3">

<div id="c-lista" class="flex flex-col gap-2 pb-4"></div>

<div class="pb-24">
  <button type="button" id="c-terminar" onclick="abrirTerminar()" class="btn-primario">✅ Terminar compra</button>
</div>

<!-- Sheet: terminar -->
<div id="sheet-terminar" class="sheet" style="transform:translateY(110%); max-height:92vh">
  <div class="sheet-handle"></div>
  <div class="p-4 flex flex-col gap-3">
    <h3 class="font-head text-base font-semibold">Terminar la compra</h3>
    <p class="text-sm" id="t-resumen"></p>
    <div>
      <label class="text-xs font-semibold" style="color:var(--ink-soft)">Proveedor (opcional)</label>
      <select id="t-proveedor" class="field-input mt-1">
        <option value="0">— Varios / sin proveedor —</option>
        <?php foreach ($proveedores as $pr): ?>
          <option value="<?= (int) $pr['proveedor_id'] ?>" <?= (int) ($pedido['proveedor_id'] ?? 0) === (int) $pr['proveedor_id'] ? 'selected' : '' ?>><?= esc($pr['nombre']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label class="text-xs font-semibold" style="color:var(--ink-soft)">N° de factura del proveedor (opcional)</label>
      <input id="t-factura" class="field-input mt-1" value="<?= esc((string) ($pedido['numero_factura_proveedor'] ?? ''), 'attr') ?>" maxlength="100">
    </div>
    <div id="t-faltan" class="hidden rounded-xl p-3" style="background:var(--amber-light)">
      <p class="text-sm font-semibold mb-2" style="color:var(--amber-dark)">Hay <span id="t-n-faltan">0</span> productos sin comprar</p>
      <label class="flex items-start gap-2 text-sm mb-1.5"><input type="radio" name="t-pasar" value="pasar" checked class="mt-0.5"> <span><b>Pasarlos a un pedido nuevo</b> para comprarlos después</span></label>
      <label class="flex items-start gap-2 text-sm"><input type="radio" name="t-pasar" value="descartar" class="mt-0.5"> <span><b>Quitarlos</b> del pedido</span></label>
    </div>
    <p class="text-xs" style="color:var(--ink-soft)">El pedido queda <b>comprado</b>. El inventario sube cuando la tienda recibe la mercancía.</p>
    <button type="button" id="t-ok" onclick="terminar()" class="btn-primario">Confirmar</button>
    <button type="button" onclick="cerrarSheets()" class="w-full py-3 text-sm" style="color:var(--ink-soft)">Cancelar</button>
  </div>
</div>

<script>
const PEDIDO = <?= (int) $pedido['compra_id'] ?>;
const CSRF = <?= $j(csrf_hash()) ?>;
let LINEAS = <?= $j($pedido['lineas']) ?>;
let FOTOS = <?= (int) count($pedido['fotos']) ?>;
let filtro = 'faltan', busqueda = '';

function esc(s) { const d = document.createElement('div'); d.textContent = String(s ?? ''); return d.innerHTML; }
function num(n) { return (Math.round(n * 100) / 100).toLocaleString('en-US', {maximumFractionDigits: 2}); }
function din(n) { return '$' + Number(n || 0).toFixed(2); }
function norm(s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); }
function msg(t) { if (window.toast) toast(t); else alert(t); }

async function post(url, data) {
  const r = await fetch(url, {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: JSON.stringify(data)});
  let j = null; try { j = await r.json(); } catch (e) {}
  if (!r.ok || !j || j.error) throw new Error(j && j.error ? j.error : 'Se perdió la conexión. Inténtalo de nuevo.');
  return j;
}

function tarjeta(l) {
  const base = 'card !p-3';
  const img = l.img ? `<img src="${esc(l.img)}" loading="lazy" alt="" class="w-11 h-11 rounded-lg object-cover flex-shrink-0">` : `<div class="w-11 h-11 rounded-lg flex-shrink-0 flex items-center justify-center" style="background:var(--line)">📦</div>`;
  const cab = `<div class="flex items-center gap-2.5">${img}<div class="flex-1 min-w-0"><p class="text-sm font-semibold leading-tight">${esc(l.nombre)}</p>
      <p class="text-[11px]" style="color:var(--ink-soft)"><span class="font-mono">${esc(l.codigo)}</span> · pedido: <b>${num(l.pedida)} ${esc(l.unidad)}</b>${l.factor > 1 ? ` <span style="color:var(--ink-soft)">(= ${num(l.pedida * l.factor)} ${esc(l.um)})</span>` : ''}</p></div></div>`;
  if (l.estado === 1) {
    return `<div class="${base}" style="border-left:4px solid var(--green)">${cab}
      <div class="flex items-center justify-between mt-2 text-sm"><span style="color:var(--green)">✔ Compré <b>${num(l.comprada)} ${esc(l.unidad)}</b> × ${din(l.costo)}</span>
      <button class="text-xs underline" style="color:var(--ink-soft)" onclick="deshacer(${l.id})">Deshacer</button></div></div>`;
  }
  if (l.estado === 2) {
    return `<div class="${base}" style="border-left:4px solid var(--red)">${cab}
      <div class="flex items-center justify-between mt-2 text-sm"><span style="color:var(--red)">✖ No lo encontré</span>
      <button class="text-xs underline" style="color:var(--ink-soft)" onclick="deshacer(${l.id})">Deshacer</button></div></div>`;
  }
  return `<div class="${base}">${cab}
    <div class="grid grid-cols-2 gap-2 mt-2.5">
      <div><label class="text-[10px] font-semibold" style="color:var(--ink-soft)">Cantidad (${esc(l.unidad)})${l.factor > 1 ? ' · ×' + num(l.factor) + ' ' + esc(l.um) : ''}</label>
        <input id="q-${l.id}" type="number" inputmode="decimal" step="any" min="0" value="${l.pedida}" ${l.factor > 1 ? `oninput="undEnVivo(${l.id}, ${l.factor}, this.value)"` : ''} class="field-input" style="padding:8px 10px">
        ${l.factor > 1 ? `<p class="text-[11px] mt-1" style="color:var(--ink-soft)">= <b id="und-${l.id}">${num(l.pedida * l.factor)}</b> ${esc(l.um)}</p>` : ''}</div>
      <div><label class="text-[10px] font-semibold" style="color:var(--ink-soft)">Costo por ${esc(l.unidad)} ($)</label>
        <input id="c-${l.id}" type="number" inputmode="decimal" step="any" min="0" value="${l.costo > 0 ? l.costo : ''}" placeholder="0.00" class="field-input" style="padding:8px 10px"></div>
    </div>
    <div class="grid grid-cols-3 gap-2 mt-2.5">
      <button onclick="comprado(${l.id})" class="col-span-2 py-2.5 rounded-xl text-sm font-semibold text-white" style="background:var(--green)">✓ Comprado</button>
      <button onclick="noHalle(${l.id})" class="py-2.5 rounded-xl text-sm font-semibold" style="background:var(--red-light); color:var(--red)">No hallé</button>
    </div></div>`;
}

function render() {
  const q = norm(busqueda).split(/\s+/).filter(Boolean);
  const todas = LINEAS;
  const hechos = todas.filter(l => l.estado !== 0).length;
  const compradas = todas.filter(l => l.estado === 1);
  const gastado = compradas.reduce((s, l) => s + l.comprada * l.costo, 0);
  const pct = todas.length ? Math.round(hechos * 100 / todas.length) : 0;
  document.getElementById('c-gastado').textContent = din(gastado);
  document.getElementById('c-avance-txt').textContent = hechos + ' de ' + todas.length + ' productos';
  document.getElementById('c-avance-pct').textContent = pct + '%';
  document.getElementById('c-avance-bar').style.width = pct + '%';
  document.getElementById('n-faltan').textContent = todas.length - hechos;
  document.getElementById('n-hechos').textContent = hechos;
  document.querySelectorAll('.c-f').forEach(b => {
    const on = b.dataset.f === filtro;
    b.style.background = on ? 'var(--navy)' : 'white'; b.style.color = on ? 'white' : 'var(--ink-soft)'; b.style.borderColor = on ? 'var(--navy)' : 'var(--line)';
  });
  let vis = todas.filter(l => (!q.length || q.every(w => norm(l.nombre + ' ' + l.codigo).includes(w)))
    && (filtro === 'todos' || (filtro === 'faltan' ? l.estado === 0 : l.estado !== 0)));
  // pendientes primero
  vis = [...vis].sort((a, b) => (a.estado === 0 ? 0 : 1) - (b.estado === 0 ? 0 : 1));
  document.getElementById('c-lista').innerHTML = vis.map(tarjeta).join('')
    || `<div class="card text-center text-sm py-6" style="color:var(--ink-soft)">${filtro === 'faltan' ? '🎉 No falta nada por marcar' : 'No hay productos aquí.'}</div>`;
}

function undEnVivo(id, factor, v) {
  const el = document.getElementById('und-' + id);
  if (el) el.textContent = num((parseFloat(v) || 0) * factor);
}
async function marcar(id, estado, cantidad, costo) {
  const av = await post('/m/api/comprar/' + PEDIDO + '/linea', {detalle_id: id, estado, cantidad, costo});
  const l = LINEAS.find(x => x.id === id);
  l.estado = estado;
  if (estado === 1) { l.comprada = cantidad; l.costo = costo; } else { l.comprada = null; }
  render();
  return av;
}
async function comprado(id) {
  const q = parseFloat(document.getElementById('q-' + id).value), c = parseFloat(document.getElementById('c-' + id).value);
  if (!(q > 0)) { msg('Escribe cuánto compraste'); return; }
  if (!(c >= 0)) { msg('Escribe el costo'); return; }
  try { await marcar(id, 1, q, c); } catch (e) { alert(e.message); }
}
async function noHalle(id) { try { await marcar(id, 2, 0, 0); } catch (e) { alert(e.message); } }
async function deshacer(id) { try { await marcar(id, 0, 0, 0); } catch (e) { alert(e.message); } }

function pintarFotos() {
  document.getElementById('c-fotos').innerHTML = Array.from({length: FOTOS}, (_, i) =>
    `<a href="/m/api/compra/${PEDIDO}/factura/${i}" target="_blank"><img src="/m/api/compra/${PEDIDO}/factura/${i}" alt="Factura ${i + 1}" class="w-14 h-14 rounded-lg object-cover border"></a>`).join('');
}
async function subirFoto(input) {
  const f = input.files && input.files[0]; if (!f) return;
  try {
    const r = window.FotoProducto ? await FotoProducto.reducir(f) : f;
    const fd = new FormData(); fd.append('foto', r, 'factura.jpg');
    const resp = await fetch('/m/api/comprar/' + PEDIDO + '/factura', {method: 'POST', headers: {'X-CSRF-TOKEN': CSRF, 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: fd});
    const j = await resp.json().catch(() => null);
    if (!resp.ok || !j || j.error) throw new Error(j && j.error ? j.error : 'No se pudo subir la foto.');
    FOTOS = j.total; pintarFotos(); msg('Foto guardada');
  } catch (e) { alert(e.message); }
  input.value = '';
}

function abrirTerminar() {
  const comp = LINEAS.filter(l => l.estado === 1).length, faltan = LINEAS.filter(l => l.estado !== 1).length;
  if (!comp) { msg('Marca al menos un producto como comprado'); return; }
  document.getElementById('t-resumen').innerHTML = `Compraste <b>${comp}</b> de ${LINEAS.length} productos · <b>${din(LINEAS.filter(l => l.estado === 1).reduce((s, l) => s + l.comprada * l.costo, 0))}</b>`;
  document.getElementById('t-faltan').classList.toggle('hidden', faltan === 0);
  document.getElementById('t-n-faltan').textContent = faltan;
  abrirSheet('sheet-terminar');
}
async function terminar() {
  if (FOTOS === 0 && !await Dialogo.confirmar('No subiste la foto de la factura. ¿Terminar de todos modos?')) return;
  const btn = document.getElementById('t-ok'); btn.disabled = true;
  try {
    const r = await post('/m/api/comprar/' + PEDIDO + '/terminar', {
      proveedor_id: Number(document.getElementById('t-proveedor').value) || 0,
      factura: document.getElementById('t-factura').value,
      faltantes: (document.querySelector('input[name="t-pasar"]:checked') || {}).value || 'pasar',
    });
    await alert('Listo: pedido ' + r.numero + ' comprado (' + r.comprados + ' productos).' + (r.nuevo ? '\nLo que faltó pasó al pedido ' + r.nuevo + '.' : ''));
    location.href = '/m/comprar';
  } catch (e) { alert(e.message); btn.disabled = false; }
}

document.querySelectorAll('.c-f').forEach(b => b.addEventListener('click', () => { filtro = b.dataset.f; render(); }));
document.getElementById('c-buscar').addEventListener('input', e => { busqueda = e.target.value; render(); });
render();
pintarFotos();
</script>
<script src="/assets/js/foto-producto.js?v=1"></script>

<?php $this->endSection(); ?>
