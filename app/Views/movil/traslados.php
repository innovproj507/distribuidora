<?php
$this->extend('layouts/movil');

$estadoT = [
    'en_transito' => ['En el bote', 'var(--orange-light)', 'var(--orange)'],
    'recibido'    => ['Recibido',   'var(--green-light)',  'var(--green)'],
    'pendiente'   => ['Pendiente',  'var(--amber-light)',  'var(--amber-dark)'],
    'cancelado'   => ['Cancelado',  'var(--red-light)',    'var(--red)'],
];
?>
<?php $this->section('content'); ?>

<?php
$unid = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
$tarjeta = function (array $t, string $rumbo, bool $entrante) use ($estadoT, $puedeRecibir, $unid): void {
    $e = $estadoT[$t['estado']] ?? [ucfirst((string) $t['estado']), 'var(--line)', 'var(--ink-soft)'];
    $accion = $entrante ? 'abrirRecepcion' : 'verTraslado';
    ?>
    <button type="button" onclick="<?= $accion ?>(<?= (int) $t['traslado_id'] ?>)" class="card !p-3.5 text-left w-full">
      <div class="flex items-center gap-3">
        <div class="badge-icon" style="background:<?= $entrante ? 'var(--orange-light)' : 'var(--navy-light)' ?>; color:<?= $entrante ? 'var(--orange)' : 'var(--navy)' ?>">
          <i class="fas <?= $entrante ? 'fa-truck-ramp-box' : 'fa-paper-plane' ?> text-sm"></i>
        </div>
        <div class="flex-1 min-w-0">
          <p class="text-sm font-semibold truncate"><?= $entrante ? 'Desde ' : 'Hacia ' ?><?= esc($rumbo) ?></p>
          <p class="text-xs truncate" style="color:var(--ink-soft)"><?= esc($t['numero']) ?> · <?= date('d/m H:i', strtotime($t['fecha_envio'])) ?></p>
        </div>
        <span class="text-[11px] font-semibold px-2 py-1 rounded-full flex-shrink-0" style="background:<?= $e[1] ?>; color:<?= $e[2] ?>"><?= esc($e[0]) ?></span>
      </div>
      <div class="flex items-center justify-between mt-3 pt-3 border-t text-xs" style="border-color:var(--line); color:var(--ink-soft)">
        <span><?= (int) $t['lineas'] ?> producto<?= (int) $t['lineas'] === 1 ? '' : 's' ?> · <?= $unid($t['unidades']) ?> unidades</span>
        <?php if ($entrante && $puedeRecibir): ?><span class="font-semibold" style="color:var(--navy)">Contar y recibir →</span><?php else: ?><span style="color:var(--navy)">Ver detalle →</span><?php endif; ?>
      </div>
    </button>
<?php };
?>

<?php if ($puedeEnviar && $destinos): ?>
<button type="button" onclick="abrirNuevoEnvio()" class="btn-hero mb-4">
  <i class="fas fa-paper-plane"></i> Enviar mercancía
</button>
<?php elseif ($puedeEnviar): ?>
<p class="card text-sm mb-4" style="color:var(--ink-soft)">Para enviar mercancía primero crea la otra tienda (Más → Todo el sistema → Sucursales).</p>
<?php endif; ?>

<!-- Pestañas -->
<div class="flex gap-2 mb-4 p-1 rounded-2xl bg-white border" style="border-color:var(--line)" id="tabs-traslados">
  <button type="button" data-tab="recibir" onclick="verTab('recibir')" class="flex-1 py-2.5 rounded-xl text-sm font-semibold">
    Por recibir <?php if ($porRecibir): ?><span class="ml-1 px-1.5 py-0.5 rounded-full text-[11px] text-white" style="background:var(--orange)"><?= count($porRecibir) ?></span><?php endif; ?>
  </button>
  <button type="button" data-tab="enviados" onclick="verTab('enviados')" class="flex-1 py-2.5 rounded-xl text-sm font-semibold">Enviados</button>
</div>

<div id="tab-recibir" class="flex flex-col gap-2.5 pb-4">
  <?php if (empty($porRecibir)): ?>
    <div class="card text-center py-8">
      <div class="text-4xl mb-2">📭</div>
      <p class="text-sm font-semibold">Nada en camino</p>
      <p class="text-xs mt-1" style="color:var(--ink-soft)">Cuando otra tienda te envíe mercancía aparece aquí.</p>
    </div>
  <?php endif; ?>
  <?php foreach ($porRecibir as $t) $tarjeta($t, $t['origen_sucursal'], true); ?>
</div>

<div id="tab-enviados" class="flex flex-col gap-2.5 pb-4" style="display:none">
  <?php if (empty($enviados)): ?>
    <div class="card text-center py-8">
      <div class="text-4xl mb-2">📦</div>
      <p class="text-sm font-semibold">Todavía no has enviado traslados</p>
    </div>
  <?php endif; ?>
  <?php foreach ($enviados as $t) $tarjeta($t, $t['destino_sucursal'], false); ?>
</div>

<!-- Sheet: nuevo envío -->
<div id="sheet-envio" class="sheet" style="transform:translateY(110%); max-height:94vh">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-3">
    <h2 class="font-head text-lg font-semibold">Nuevo envío</h2>
    <button type="button" onclick="cerrarSheet('sheet-envio')" class="w-8 h-8 rounded-full flex items-center justify-center" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <label class="field-label">Destino</label>
  <select id="envio-destino" class="field-input mb-3" style="font-family:'Inter'">
    <?php foreach ($destinos as $d): ?>
      <option value="<?= (int) $d['deposito_id'] ?>"><?= esc($d['sucursal'] . ' · ' . $d['deposito']) ?></option>
    <?php endforeach; ?>
  </select>

  <div id="envio-items" class="flex flex-col gap-2 mb-3"></div>

  <label class="field-label">Agregar producto</label>
  <input type="search" id="envio-buscar" class="field-input mb-2" style="font-family:'Inter'" placeholder="Buscar nombre o código" autocomplete="off">
  <div id="envio-resultados" class="flex flex-col gap-2 mb-3" style="max-height:26vh; overflow-y:auto"></div>

  <label class="field-label">Notas (opcional)</label>
  <input id="envio-notas" class="field-input mb-3" style="font-family:'Inter'" placeholder="Ej: viaja en el bote de las 7am">
  <p class="text-xs text-center mb-2" id="envio-resumen" style="color:var(--ink-soft)"></p>
  <button type="button" id="btn-enviar" onclick="confirmarEnvio()" class="btn-primario">Enviar traslado</button>
</div>

<!-- Sheet: recibir / ver -->
<div id="sheet-recibir" class="sheet" style="transform:translateY(110%); max-height:94vh">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-1">
    <h2 class="font-head text-lg font-semibold" id="rec-titulo">Traslado</h2>
    <button type="button" onclick="cerrarSheet('sheet-recibir')" class="w-8 h-8 rounded-full flex items-center justify-center" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <div class="flex items-center gap-2 text-sm font-semibold mb-1" id="rec-ruta"></div>
  <p class="text-xs mb-3" id="rec-ayuda" style="color:var(--ink-soft)"></p>
  <div id="rec-items" class="flex flex-col gap-2 mb-4"></div>
  <p class="text-xs mb-3 card" id="rec-notas" style="display:none; color:var(--ink-soft); white-space:pre-line"></p>
  <button type="button" id="btn-recibir" onclick="confirmarRecepcion()" class="btn-primario">Confirmar recepción</button>
  <button type="button" id="btn-cancelar" onclick="cancelarTraslado()" class="w-full mt-3 py-3 rounded-xl font-semibold text-sm" style="background:var(--red-light); color:var(--red); display:none"><i class="fas fa-ban mr-1"></i> Cancelar traslado (el stock vuelve al origen)</button>
</div>

<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script>
const envio = {};          // producto_id → { p, cantidad }
let trasladoActual = null;

// ── Envío ────────────────────────────────────────────────────────────────────
const lista = new ListaProductos({
  contenedor: 'envio-resultados',
  filtros: function () { return { q: document.getElementById('envio-buscar').value.trim() }; },
  renderItem: function (p) {
    return '<button type="button" onclick="agregarEnvio(' + p.producto_id + ')" class="card !p-3 flex items-center gap-3 text-left" style="' + (p.existencia > 0 ? '' : 'opacity:.45') + '">' +
      '<div class="flex-1 min-w-0"><p class="text-sm truncate">' + esc(p.nombre) + '</p>' +
      '<p class="text-xs" style="color:var(--ink-soft)">' + esc(p.codigo || '') + ' · hay ' + numero(p.existencia) + '</p></div>' +
      '<span class="text-lg" style="color:var(--navy)">+</span></button>';
  },
});

function abrirNuevoEnvio() {
  abrirSheet('sheet-envio');
  lista.cargar(true);
  renderEnvio();
}

// Pestañas
function verTab(tab) {
  ['recibir', 'enviados'].forEach(function (n) { document.getElementById('tab-' + n).style.display = n === tab ? 'flex' : 'none'; });
  document.querySelectorAll('#tabs-traslados button').forEach(function (b) {
    const on = b.dataset.tab === tab;
    b.style.background = on ? 'var(--navy)' : 'transparent';
    b.style.color = on ? 'white' : 'var(--ink-soft)';
  });
  try { sessionStorage.setItem('traslados_tab', tab); } catch (e) {}
}
verTab((function () { try { return sessionStorage.getItem('traslados_tab') || '<?= $porRecibir ? 'recibir' : 'enviados' ?>'; } catch (e) { return 'recibir'; } })());

function agregarEnvio(id) {
  const p = lista.get(id) || (envio[id] && envio[id].p);
  if (!p) return;
  const actual = envio[id] ? envio[id].cantidad : 0;
  if (actual + 1 > p.existencia) { toast('Solo hay ' + numero(p.existencia) + ' en existencia.', 'error'); return; }
  envio[id] = { p: p, cantidad: actual + 1 };
  renderEnvio();
}

function fijarCantidadEnvio(id, valor) {
  const item = envio[id];
  if (!item) return;
  const n = parseFloat(valor);
  if (!(n > 0)) { delete envio[id]; }
  else if (n > item.p.existencia) { toast('Solo hay ' + numero(item.p.existencia) + ' en existencia.', 'error'); item.cantidad = item.p.existencia; }
  else { item.cantidad = n; }
  renderEnvio();
}

function pasoEnvio(id, delta) {
  const item = envio[id];
  if (!item) return;
  fijarCantidadEnvio(id, Math.round((item.cantidad + delta) * 100) / 100);
}

function renderEnvio() {
  const ids = Object.keys(envio);
  document.getElementById('envio-items').innerHTML = ids.map(function (id) {
    const it = envio[id];
    return '<div class="card !p-3 flex items-center gap-3"><div class="flex-1 min-w-0"><p class="text-sm font-medium truncate">' + esc(it.p.nombre) + '</p>' +
      '<p class="text-xs" style="color:var(--ink-soft)">Disponible ' + numero(it.p.existencia) + '</p></div>' +
      '<div class="flex items-center gap-1.5">' +
      '<button type="button" onclick="pasoEnvio(' + id + ', -1)" class="w-9 h-9 rounded-full text-lg font-bold" style="background:var(--navy-light); color:var(--navy)">−</button>' +
      '<input type="number" inputmode="decimal" step="0.01" min="0" value="' + it.cantidad + '" onchange="fijarCantidadEnvio(' + id + ', this.value)" class="field-input !px-1" style="width:62px; text-align:center">' +
      '<button type="button" onclick="pasoEnvio(' + id + ', 1)" class="w-9 h-9 rounded-full text-lg font-bold text-white" style="background:var(--navy)">+</button></div></div>';
  }).join('');
  const unidades = ids.reduce(function (s, id) { return s + envio[id].cantidad; }, 0);
  document.getElementById('envio-resumen').textContent = ids.length ? ids.length + ' producto' + (ids.length === 1 ? '' : 's') + ' · ' + numero(unidades) + ' unidades' : '';
}

document.getElementById('envio-buscar').addEventListener('input', debounce(function () { lista.cargar(true); }, 300));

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
    setTimeout(function () { location.reload(); }, 700);
  } catch (e) {
    toast(e.message, 'error');
    boton.disabled = false; boton.textContent = 'Enviar traslado';
  }
}

// ── Recepción / detalle ──────────────────────────────────────────────────────
async function cargarTraslado(id, recibir) {
  try {
    const t = await api('/m/api/traslado/' + id);
    trasladoActual = t;
    const editable = recibir && t.estado === 'en_transito';
    document.getElementById('rec-titulo').textContent = t.numero;
    document.getElementById('rec-ruta').innerHTML = '<span>' + esc(t.origen_sucursal) + '</span><i class="fas fa-arrow-right text-xs" style="color:var(--navy)"></i><span>' + esc(t.destino_sucursal) + '</span>';
    const nt = document.getElementById('rec-notas');
    nt.textContent = t.notas || ''; nt.style.display = t.notas ? 'block' : 'none';
    document.getElementById('btn-cancelar').style.display = t.puede_cancelar ? 'block' : 'none';
    document.getElementById('rec-ayuda').textContent = editable
      ? 'Cuenta lo que llegó. Si falta o se rompió algo, baja la cantidad: la diferencia queda registrada.'
      : 'Estado: ' + t.estado.replace('_', ' ');
    document.getElementById('rec-items').innerHTML = t.items.map(function (i) {
      const fin = i.cantidad_recibida !== null && i.cantidad_recibida !== undefined;
      const dif = fin && Number(i.cantidad_recibida) < Number(i.cantidad) - 0.001;
      return '<div class="card !p-3 flex items-center gap-3"><div class="flex-1 min-w-0"><p class="text-sm truncate">' + esc(i.nombre) + '</p>' +
        '<p class="text-xs" style="color:' + (dif ? 'var(--red)' : 'var(--ink-soft)') + '">Enviado ' + numero(i.cantidad) +
        (fin ? ' · recibido ' + numero(i.cantidad_recibida) : '') + '</p></div>' +
        (editable ? '<input type="number" inputmode="decimal" step="0.01" min="0" max="' + i.cantidad + '" value="' + i.cantidad + '" data-producto="' + i.producto_id + '" class="field-input rec-cantidad" style="width:90px; text-align:right">' : '') + '</div>';
    }).join('');
    document.getElementById('btn-recibir').style.display = editable ? 'block' : 'none';
    abrirSheet('sheet-recibir');
  } catch (e) { toast(e.message, 'error'); }
}
async function cancelarTraslado() {
  if (!trasladoActual) return;
  const motivo = await Dialogo.pedir('¿Cancelar el traslado ' + trasladoActual.numero + '? Lo enviado vuelve al stock del depósito de origen.\n\nMotivo (opcional):', '');
  if (motivo === null) return;
  try {
    await api('/m/api/traslado/' + trasladoActual.traslado_id + '/cancelar', { method: 'POST', body: { motivo: motivo } });
    toast('Traslado cancelado.');
    setTimeout(function () { location.reload(); }, 700);
  } catch (e) { toast(e.message, 'error'); }
}
function abrirRecepcion(id) { cargarTraslado(id, true); }
function verTraslado(id) { cargarTraslado(id, false); }

async function confirmarRecepcion() {
  if (!trasladoActual) return;
  const recibidas = {};
  document.querySelectorAll('.rec-cantidad').forEach(function (el) { recibidas[el.dataset.producto] = parseFloat(el.value) || 0; });
  const boton = document.getElementById('btn-recibir');
  boton.disabled = true; boton.textContent = 'Guardando…';
  try {
    await api('/m/api/traslado/' + trasladoActual.traslado_id + '/recibir', { method: 'POST', body: { recibidas: recibidas } });
    toast('Mercancía recibida.');
    setTimeout(function () { location.reload(); }, 700);
  } catch (e) {
    toast(e.message, 'error');
    boton.disabled = false; boton.textContent = 'Confirmar recepción';
  }
}
</script>
<?php $this->endSection(); ?>
