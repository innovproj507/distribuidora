<?php
$this->extend('layouts/movil');
?>
<?php $this->section('content'); ?>

<!-- PASO 1: elegir productos (como el carrito de la venta) -->
<div id="paso-elegir">
  <div class="card !p-3 mb-3 flex items-center gap-3">
    <div class="badge-icon" style="background:var(--navy-light); color:var(--navy)"><i class="fas fa-paper-plane text-sm"></i></div>
    <div class="flex-1 min-w-0">
      <p class="text-[11px]" style="color:var(--ink-soft)">Sale de <?= esc($deposito_actual['nombre'] ?? 'tu depósito') ?> hacia</p>
      <select id="envio-destino" class="w-full text-sm font-semibold bg-transparent outline-none py-0.5" style="font-family:'Inter'">
        <?php foreach ($destinos as $d): ?>
          <option value="<?= (int) $d['deposito_id'] ?>"><?= esc($d['sucursal'] . ' · ' . $d['deposito']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>

  <div class="mb-3 flex items-center gap-2 bg-white rounded-2xl border px-3 py-2.5" style="border-color:var(--line)">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#66756B" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
    <input type="search" id="envio-buscar" class="flex-1 text-sm outline-none bg-transparent" placeholder="Buscar producto o código" autocomplete="off">
    <button type="button" onclick="Escaner.abrir(function (c) { const b = document.getElementById('envio-buscar'); b.value = c; lista.cargar(true); })" class="flex-shrink-0 w-9 h-9 rounded-lg text-base" style="background:var(--navy-light)" title="Escanear código de barras">📷</button>
  </div>

  <div class="flex flex-col gap-2.5" id="envio-resultados" style="padding-bottom:90px"></div>
</div>

<!-- Barra fija con el resumen del envío -->
<div id="envio-barra" class="fixed left-0 right-0 px-5 py-3" style="bottom:78px; background:var(--navy-dark); z-index:35; display:none">
  <button type="button" onclick="verResumen()" class="w-full flex items-center justify-between text-white">
    <span class="text-sm font-medium"><span id="barra-productos">0</span> producto(s) · <span id="barra-unidades">0</span> unidades</span>
    <span class="font-semibold text-sm">Ver envío →</span>
  </button>
</div>

<!-- PASO 2: resumen del envío, pantalla completa -->
<div id="paso-resumen" style="display:none; padding-top:14px; padding-bottom:110px">
  <button type="button" onclick="verProductos()" class="text-sm font-semibold mb-3 inline-flex items-center gap-1" style="color:var(--navy)"><i class="fas fa-arrow-left text-xs"></i> Seguir agregando</button>

  <div class="card !p-3 mb-3 flex items-center gap-2 text-sm font-semibold">
    <span class="truncate"><?= esc($deposito_actual['nombre'] ?? 'Origen') ?></span>
    <i class="fas fa-arrow-right text-xs flex-shrink-0" style="color:var(--navy)"></i>
    <span class="truncate" id="resumen-destino"></span>
  </div>

  <p class="font-head text-sm font-semibold mb-2">Productos del envío</p>
  <div id="envio-items" class="flex flex-col gap-2 mb-4"></div>

  <label class="field-label">Notas (opcional)</label>
  <input id="envio-notas" class="field-input mb-3" style="font-family:'Inter'" placeholder="Ej: viaja en el bote de las 7am">

  <div class="card !p-3 flex items-center justify-between text-sm mb-4">
    <span style="color:var(--ink-soft)">Total del envío</span>
    <span class="font-semibold" id="resumen-total"></span>
  </div>

  <button type="button" id="btn-enviar" onclick="confirmarEnvio()" class="btn-primario">Enviar traslado</button>
</div>

<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script src="/assets/js/escaner.js?v=1"></script>
<script src="/assets/js/lector-teclado.js?v=2"></script>
<script>
const envio = {};   // producto_id → { p, cantidad }

const lista = new ListaProductos({
  contenedor: 'envio-resultados',
  filtros: function () { return { q: document.getElementById('envio-buscar').value.trim() }; },
  renderItem: function (p) {
    const sin = p.existencia <= 0;
    const n = envio[p.producto_id] ? envio[p.producto_id].cantidad : 0;
    return '<button type="button" onclick="agregarEnvio(' + p.producto_id + ')" class="card flex gap-3 !p-3 text-left' + (sin ? ' opacity-50' : '') + '">' +
      htmlAvatarProducto(p, 'w-12 h-12') +
      '<div class="flex-1 min-w-0"><p class="text-sm font-medium truncate">' + esc(p.nombre) + '</p>' +
      '<p class="text-xs" style="color:var(--ink-soft)">' + esc(p.codigo || '') + ' · ' + (sin ? 'Sin stock' : 'hay ' + numero(p.existencia)) +
      (n > 0 ? ' · <b style="color:var(--navy)">' + numero(n) + ' en el envío</b>' : '') + '</p></div>' +
      '<span class="self-center w-9 h-9 rounded-full flex items-center justify-center text-lg font-bold text-white flex-shrink-0" style="background:var(--navy)">+</span></button>';
  },
});

function agregarEnvio(id) {
  const p = lista.get(id) || (envio[id] && envio[id].p);
  if (!p) return;
  const actual = envio[id] ? envio[id].cantidad : 0;
  if (actual + 1 > p.existencia) { toast('Solo hay ' + numero(p.existencia) + ' en existencia.', 'error'); return; }
  envio[id] = { p: p, cantidad: actual + 1 };
  refrescar();
}

function fijarCantidadEnvio(id, valor) {
  const item = envio[id];
  if (!item) return;
  const n = parseFloat(valor);
  if (!(n > 0)) { delete envio[id]; }
  else if (n > item.p.existencia) { toast('Solo hay ' + numero(item.p.existencia) + ' en existencia.', 'error'); item.cantidad = item.p.existencia; }
  else { item.cantidad = n; }
  refrescar();
}

function pasoEnvio(id, delta) {
  const item = envio[id];
  if (item) fijarCantidadEnvio(id, Math.round((item.cantidad + delta) * 100) / 100);
}

function totales() {
  const ids = Object.keys(envio);
  return { productos: ids.length, unidades: ids.reduce(function (s, id) { return s + envio[id].cantidad; }, 0) };
}

function refrescar() {
  const t = totales();
  document.getElementById('envio-barra').style.display = t.productos && document.getElementById('paso-resumen').style.display === 'none' ? 'block' : 'none';
  document.getElementById('barra-productos').textContent = t.productos;
  document.getElementById('barra-unidades').textContent = numero(t.unidades);
  document.getElementById('resumen-total').textContent = t.productos + ' producto' + (t.productos === 1 ? '' : 's') + ' · ' + numero(t.unidades) + ' unidades';
  lista.repintar();
  if (document.getElementById('paso-resumen').style.display !== 'none') pintarItems();
}

function pintarItems() {
  const ids = Object.keys(envio);
  if (!ids.length) { verProductos(); return; }
  document.getElementById('envio-items').innerHTML = ids.map(function (id) {
    const it = envio[id];
    return '<div class="card !p-3 flex items-center gap-3">' + htmlAvatarProducto(it.p, 'w-11 h-11') +
      '<div class="flex-1 min-w-0"><p class="text-sm font-medium truncate">' + esc(it.p.nombre) + '</p>' +
      '<p class="text-xs" style="color:var(--ink-soft)">Disponible ' + numero(it.p.existencia) + '</p>' +
      '<button type="button" onclick="fijarCantidadEnvio(' + id + ', 0)" class="text-[11px] font-semibold mt-1" style="color:var(--red)">Quitar</button></div>' +
      '<div class="flex items-center gap-1.5">' +
      '<button type="button" onclick="pasoEnvio(' + id + ', -1)" class="w-9 h-9 rounded-full text-lg font-bold" style="background:var(--navy-light); color:var(--navy)">−</button>' +
      '<input type="number" inputmode="decimal" step="0.01" min="0" value="' + it.cantidad + '" onchange="fijarCantidadEnvio(' + id + ', this.value)" class="field-input !px-1" style="width:58px; text-align:center">' +
      '<button type="button" onclick="pasoEnvio(' + id + ', 1)" class="w-9 h-9 rounded-full text-lg font-bold text-white" style="background:var(--navy)">+</button></div></div>';
  }).join('');
}

function verResumen() {
  const sel = document.getElementById('envio-destino');
  document.getElementById('resumen-destino').textContent = sel.options[sel.selectedIndex].text;
  document.getElementById('paso-elegir').style.display = 'none';
  document.getElementById('envio-barra').style.display = 'none';
  document.getElementById('paso-resumen').style.display = 'block';
  pintarItems();
  window.scrollTo({ top: 0 });
}

function verProductos() {
  document.getElementById('paso-resumen').style.display = 'none';
  document.getElementById('paso-elegir').style.display = 'block';
  refrescar();
}

document.getElementById('envio-buscar').addEventListener('input', debounce(function () { lista.cargar(true); }, 300));
lista.cargar(true);

async function confirmarEnvio() {
  const ids = Object.keys(envio);
  if (!ids.length) { toast('Agrega al menos un producto.', 'error'); return; }
  const boton = document.getElementById('btn-enviar');
  boton.disabled = true; boton.textContent = 'Enviando…';
  try {
    await api('/m/api/traslado', { method: 'POST', body: {
      destino_id: parseInt(document.getElementById('envio-destino').value, 10),
      notas: document.getElementById('envio-notas').value.trim(),
      items: ids.map(function (id) { return { producto_id: parseInt(id, 10), cantidad: envio[id].cantidad }; }),
    }});
    toast('Traslado enviado.');
    try { sessionStorage.setItem('traslados_tab', 'enviados'); } catch (e) {}
    setTimeout(function () { location.href = '/m/traslados'; }, 600);
  } catch (e) {
    toast(e.message, 'error');
    boton.disabled = false; boton.textContent = 'Enviar traslado';
  }
}
</script>
<?php $this->endSection(); ?>
