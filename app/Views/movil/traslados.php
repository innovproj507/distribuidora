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
<a href="/m/traslados/nuevo" class="btn-hero mb-4">
  <i class="fas fa-paper-plane"></i> Enviar mercancía
</a>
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
let trasladoActual = null;
let lineas = []; // líneas del traslado abierto: { producto_id, nombre, enviada, unidades, factor, valor }
const NOMBRES_UM = { uds: 'Unidad', lb: 'Libra', kg: 'Kg', oz: 'Onza', gal: 'Galón', lt: 'Litro', m: 'Metro', pie: 'Pie', yd: 'Yarda', pulg: 'Pulgada' };

function pluralDe(nombre, n) {
  const u = String(nombre).toLowerCase();
  if (n === 1 || u === 'kg' || /s$/.test(u)) return u;
  return u === 'galón' ? 'galones' : u + (/[aeiou]$/.test(u) ? 's' : 'es');
}
function cantidadTexto(n, base) { return Number(n).toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' ' + pluralDe(base, Number(n)); }
/** La cantidad base en la presentación de ese factor, o null si no sale exacta con 2 decimales. */
function enFactor(base, factor) {
  const q = Math.round(base / factor * 100) / 100;
  return Math.abs(q * factor - base) < 0.001 ? q : null;
}

function prepararLinea(i) {
  const enviada = Number(i.cantidad);
  const factorEnvio = Number(i.factor_presentacion) || 1;
  const unidades = [{ nombre: NOMBRES_UM[i.um] || 'Unidad', factor: 1 }];
  // La presentación con que se envió va primero: si ya no existe en el producto, se sigue ofreciendo
  const propias = factorEnvio > 1 ? [{ nombre: i.presentacion || 'Caja', factor: factorEnvio }] : [];
  propias.concat(i.unidades || []).forEach(function (u) {
    if (u.factor > 1 && !unidades.some(function (x) { return x.factor === u.factor; })) unidades.push({ nombre: u.nombre, factor: u.factor });
  });
  unidades.sort(function (a, b) { return a.factor - b.factor; });
  const q = factorEnvio > 1 ? enFactor(enviada, factorEnvio) : null;
  return {
    producto_id: i.producto_id, nombre: i.nombre, enviada: enviada, unidades: unidades,
    factor: q === null ? 1 : factorEnvio, valor: String(q === null ? enviada : q),
  };
}

/** Lo que se envía al servidor, en unidades base. Sin tocar la línea sale exactamente lo enviado. */
function recibidaBase(l) {
  const n = Math.round((parseFloat(l.valor) || 0) * l.factor * 100) / 100;
  return Math.abs(n - l.enviada) < 0.005 ? l.enviada : n;
}

function textoEnviado(i) {
  const base = NOMBRES_UM[i.um] || 'Unidad';
  const enviada = Number(i.cantidad);
  const f = Number(i.factor_presentacion) || 1;
  if (f > 1) {
    const veces = Math.round(enviada / f * 100) / 100;
    return 'Enviaron ' + numero(veces) + ' ' + pluralDe(i.presentacion || 'Caja', veces) + ' de ' + numero(f) + ' = ' + cantidadTexto(enviada, base);
  }
  const d = desglose(enviada, i.unidades, i.um);
  return 'Enviaron ' + cantidadTexto(enviada, base) + (d ? ' (' + d + ')' : '');
}

function textoEntran(l) {
  const n = recibidaBase(l);
  const base = l.unidades[0].nombre;
  let t = (n === 1 ? 'Va a entrar ' : 'Van a entrar ') + cantidadTexto(n, base);
  const dif = Math.round((n - l.enviada) * 100) / 100;
  if (dif !== 0) t += ' · ' + numero(Math.abs(dif)) + (dif > 0 ? ' de más' : ' menos') + ' de lo enviado';
  return t;
}

function pintarEntran(k) {
  const el = document.getElementById('entran-' + k);
  el.textContent = textoEntran(lineas[k]);
  el.style.color = recibidaBase(lineas[k]) !== lineas[k].enviada ? 'var(--red)' : 'var(--amber-dark)';
}

function escribirRecibida(k, valor) {
  lineas[k].valor = valor;
  pintarEntran(k);
}

/** Cambiar de unidad convierte lo escrito si sale exacto; si no, se conserva el número. */
async function cambiarUnidadRecepcion(k, select) {
  const l = lineas[k];
  let factor = parseFloat(select.value) || 1;
  if (select.value === 'otra') {
    const texto = String(await Dialogo.pedir('¿Cuántas unidades trae cada caja o bulto?', '') || '').trim();
    // "1,000" = mil; "12,5" = 12.5
    factor = Math.round(Number(/^\d{1,3}(,\d{3})+$/.test(texto) ? texto.replace(/,/g, '') : texto.replace(',', '.')) * 100) / 100;
    if (!(factor > 1)) { pintarEditables(); return; }
    if (!l.unidades.some(function (u) { return u.factor === factor; })) {
      l.unidades.push({ nombre: 'Caja', factor: factor });
      l.unidades.sort(function (a, b) { return a.factor - b.factor; });
    }
  }
  const q = l.valor === '' ? null : enFactor(recibidaBase(l), factor);
  if (q !== null) l.valor = String(q);
  l.factor = factor;
  pintarEditables();
}

function pintarEditables() {
  document.getElementById('rec-items').innerHTML = lineas.map(function (l, k) {
    return '<div class="card !p-3"><p class="text-sm font-medium">' + esc(l.nombre) + '</p>' +
      '<p class="text-xs mb-2" style="color:var(--ink-soft)">' + esc(l.texto) + '</p>' +
      '<div class="flex items-center gap-2">' +
        '<select class="field-input !py-2 flex-1 min-w-0" style="font-family:\'Inter\'" onchange="cambiarUnidadRecepcion(' + k + ', this)">' +
          l.unidades.map(function (u) {
            return '<option value="' + u.factor + '"' + (u.factor === l.factor ? ' selected' : '') + '>' + esc(u.nombre) + (u.factor > 1 ? ' (' + numero(u.factor) + ')' : '') + '</option>';
          }).join('') +
          '<option value="otra">Caja / bulto de…</option>' +
        '</select>' +
        '<input type="number" inputmode="decimal" step="0.01" min="0" value="' + esc(l.valor) + '" oninput="escribirRecibida(' + k + ', this.value)" class="field-input !py-2 flex-shrink-0" style="width:90px; text-align:right">' +
      '</div>' +
      '<p class="text-base font-bold mt-2" id="entran-' + k + '"></p></div>';
  }).join('');
  lineas.forEach(function (l, k) { pintarEntran(k); });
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
      ? 'Escribe la cantidad exacta que llegó, aunque sea mayor o menor a la enviada: la diferencia queda registrada.'
      : 'Estado: ' + t.estado.replace('_', ' ');
    lineas = [];
    if (editable) {
      lineas = t.items.map(function (i) { const l = prepararLinea(i); l.texto = textoEnviado(i); return l; });
      pintarEditables();
    } else {
      document.getElementById('rec-items').innerHTML = t.items.map(function (i) {
        const fin = i.cantidad_recibida !== null && i.cantidad_recibida !== undefined;
        const dif = fin && Number(i.cantidad_recibida) < Number(i.cantidad) - 0.001;
        return '<div class="card !p-3"><p class="text-sm truncate">' + esc(i.nombre) + '</p>' +
          '<p class="text-xs" style="color:' + (dif ? 'var(--red)' : 'var(--ink-soft)') + '">' + esc(textoEnviado(i)) +
          (fin ? ' · recibido ' + numero(i.cantidad_recibida) : '') + '</p></div>';
      }).join('');
    }
    document.getElementById('btn-recibir').disabled = false;
    document.getElementById('btn-recibir').textContent = 'Confirmar recepción';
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
  lineas.forEach(function (l) { recibidas[l.producto_id] = recibidaBase(l); });
  const boton = document.getElementById('btn-recibir');
  if (boton.disabled) return;
  boton.disabled = true; boton.textContent = 'Guardando…';
  const url = '/m/api/traslado/' + trasladoActual.traslado_id + '/recibir';
  try {
    try {
      await api(url, { method: 'POST', body: { recibidas: recibidas } });
    } catch (e) {
      if (!(e.data && e.data.avisos)) throw e;
      const bien = await Dialogo.confirmar(e.data.avisos.map(function (a) { return '• ' + a; }).join('\n\n') + '\n\n¿Está bien así?',
        { titulo: e.message, ok: 'Sí, está bien', cancelar: 'Revisar' });
      if (!bien) {
        boton.disabled = false; boton.textContent = 'Confirmar recepción';
        return;
      }
      await api(url, { method: 'POST', body: { recibidas: recibidas, confirmar_avisos: true } });
    }
    toast('Mercancía recibida.');
    setTimeout(function () { location.reload(); }, 700);
  } catch (e) {
    toast(e.message, 'error');
    boton.disabled = false; boton.textContent = 'Confirmar recepción';
  }
}
</script>
<?php $this->endSection(); ?>
