<?php
$this->extend('layouts/movil');

$estadoCompra = [
    'recibida'              => ['Recibida',  'var(--green-light)',  'var(--green)'],
    'pendiente'             => ['Pendiente', 'var(--orange-light)', 'var(--orange)'],
    'parcialmente_recibida' => ['Parcial',   'var(--amber-light)',  'var(--amber-dark)'],
    'cancelada'             => ['Cancelada', 'var(--red-light)',    'var(--red)'],
];
$proveedoresJs = array_map(fn ($p) => ['id' => (int) $p['proveedor_id'], 'nombre' => $p['nombre']], $proveedores);
?>
<?php $this->section('content'); ?>

<?php if ($puedeCrear): ?>
<button type="button" onclick="abrirNuevaCompra()" class="stat-card stat-teal block w-full text-left mb-4">
  <div class="flex items-center justify-between">
    <div>
      <p class="font-head text-lg font-semibold">Registrar compra</p>
      <p class="text-xs text-white/80 mt-1">Factura de proveedor · entra al inventario</p>
    </div>
    <div class="w-12 h-12 rounded-full bg-white/15 flex items-center justify-center text-2xl">📥</div>
  </div>
</button>
<?php endif; ?>

<h2 class="font-head text-sm font-semibold mb-2">Compras recientes</h2>
<div class="flex flex-col gap-2 pb-4">
  <?php if (empty($compras)): ?>
    <p class="text-sm" style="color:var(--ink-soft)">Todavía no hay compras registradas.</p>
  <?php endif; ?>
  <?php foreach ($compras as $c): $ec = $estadoCompra[$c['estado']] ?? [ucfirst((string) $c['estado']), 'var(--line)', 'var(--ink-soft)']; ?>
    <a href="/m/compras/<?= (int) $c['compra_id'] ?>" class="card !p-3 flex items-center gap-3">
      <div class="badge-icon text-lg" style="background:var(--teal-light)">🚚</div>
      <div class="flex-1 min-w-0">
        <p class="text-sm font-medium truncate"><?= esc($c['proveedor_nombre'] ?: 'Sin proveedor') ?></p>
        <p class="text-xs truncate" style="color:var(--ink-soft)">
          <?= esc($c['numero_factura']) ?><?= !empty($c['numero_factura_proveedor']) ? ' (fact. ' . esc($c['numero_factura_proveedor']) . ')' : '' ?> ·<?= $c['fecha_compra'] ? date('d/m/Y', strtotime($c['fecha_compra'])) : '' ?> · <?= (int) $c['items'] ?> ítem(s)
        </p>
      </div>
      <div class="text-right flex-shrink-0">
        <?php if (ver_costos()): ?><p class="font-mono text-sm font-semibold"><?= '$' . number_format((float) $c['monto_total'], 2) ?></p><?php endif; ?>
        <span class="text-[10px] px-1.5 py-0.5 rounded" style="background:<?= $ec[1] ?>; color:<?= $ec[2] ?>"><?= esc($ec[0]) ?></span>
      </div>
    </a>
  <?php endforeach; ?>
</div>

<?php if ($puedeCrear): ?>
<!-- Sheet: nueva compra (mismo flujo que compras.php de arango) -->
<div id="sheet-compra" class="sheet" style="transform:translateY(110%); max-height:94vh">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-3">
    <h2 class="font-head text-lg font-semibold">Nueva compra</h2>
    <button type="button" onclick="cerrarSheet('sheet-compra')" class="w-8 h-8 rounded-full flex items-center justify-center" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>

  <div class="grid grid-cols-2 gap-3 mb-3">
    <div>
      <label class="field-label">Proveedor</label>
      <input class="field-input" style="font-family:'Inter'" id="compra-proveedor" list="lista-proveedores" placeholder="Nombre" autocomplete="off">
      <datalist id="lista-proveedores">
        <?php foreach ($proveedores as $prov): ?>
          <option value="<?= esc($prov['nombre']) ?>">
        <?php endforeach; ?>
      </datalist>
    </div>
    <div>
      <label class="field-label">Factura del proveedor</label>
      <input class="field-input" style="font-family:'Inter'" id="compra-factura" placeholder="Opcional (si no dio, vacío)">
    </div>
  </div>

  <div class="mb-2 flex items-center gap-2 bg-white rounded-xl border px-3 py-2" style="border-color:var(--line)">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6B7794" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
    <input type="search" id="compra-busqueda" class="flex-1 text-sm outline-none bg-transparent" placeholder="Buscar producto para agregar" autocomplete="off">
  </div>
  <div class="flex flex-col gap-2 mb-3 overflow-y-auto" id="compra-productos" style="max-height:24vh"></div>

  <div class="flex items-center justify-between mb-2">
    <h3 class="font-head text-sm font-semibold">Factura en curso</h3>
    <span class="font-mono text-sm font-semibold">Total: <span id="compra-total">$0.00</span></span>
  </div>
  <div id="compra-items" class="flex flex-col gap-2 mb-2"></div>
  <p id="compra-vacio" class="text-sm text-center py-3" style="color:var(--ink-soft)">Toca un producto para agregarlo.</p>
  <p class="text-xs mb-4" style="color:var(--ink-soft)">El costo es el de lo que elijas (unidad o caja), como viene en la factura. La compra se registra como <b>recibida</b> y suma al inventario del depósito actual.</p>

  <button type="button" id="btn-registrar-compra" onclick="registrarCompra()" class="btn-primario mb-2" style="background:var(--teal)">Registrar compra</button>
</div>

<!-- Sheet: costo de la caja (encima de la compra, con su propio fondo para que cerrarla no toque la compra) -->
<div id="caja-fondo" class="sheet-backdrop" style="z-index:75" onclick="cerrarCaja()"></div>
<div id="sheet-caja" class="sheet" style="transform:translateY(110%); z-index:80">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-1">
    <h2 class="font-head text-lg font-semibold">Costo por caja</h2>
    <button type="button" onclick="cerrarCaja()" class="w-8 h-8 rounded-full flex items-center justify-center" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <p class="text-sm font-medium mb-1" id="caja-nombre"></p>
  <p class="text-xs mb-3" style="color:var(--ink-soft)" id="caja-ayuda"></p>
  <label class="field-label" for="caja-trae" id="caja-trae-label"></label>
  <input type="number" inputmode="decimal" min="0" step="any" id="caja-trae" class="field-input mb-3" style="font-size:20px"
    oninput="pintarCaja()" onfocus="this.select()" onkeydown="if (event.key === 'Enter') { event.preventDefault(); aplicarCaja(); }">
  <label class="field-label" for="caja-costo">Costo de la caja $</label>
  <input type="number" inputmode="decimal" min="0" step="any" id="caja-costo" class="field-input mb-3" style="font-size:20px"
    oninput="pintarCaja()" onfocus="this.select()" onkeydown="if (event.key === 'Enter') { event.preventDefault(); aplicarCaja(); }">
  <div id="caja-resultado" class="card !p-3 mb-3" style="display:none; background:var(--green-light)">
    <p class="text-base font-bold" id="caja-unidad"></p>
    <p class="text-sm font-semibold" id="caja-entran"></p>
  </div>
  <div id="caja-aviso-cajas" class="card !p-3 mb-3 text-sm" style="display:none; background:var(--amber-light); color:var(--amber-dark)">
    <p id="caja-aviso-texto"></p>
    <button type="button" id="caja-son" onclick="sonCajas()" class="mt-2 px-3 py-2 rounded-xl bg-white border font-semibold" style="border-color:var(--amber-dark)"></button>
  </div>
  <p id="caja-aviso-cara" class="card !p-3 mb-3 text-sm font-medium" style="display:none; background:var(--red-light); color:var(--red)"></p>
  <button type="button" id="caja-usar" onclick="aplicarCaja()" class="btn-primario mb-2" style="background:var(--teal)">Usar este costo</button>
</div>
<?php endif; ?>

<?php $this->endSection(); ?>

<?php if ($puedeCrear): ?>
<?php $this->section('extra_js'); ?>
<script>
const DEPOSITO_ID = <?= json_encode((int) ($deposito_actual['deposito_id'] ?? 0)) ?>;
const PROVEEDORES = <?= json_encode($proveedoresJs, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
const compra = {}; // producto_id → { p, unidades, factor, cantidad, costo } (cantidad y costo de lo elegido)
const NOMBRES_UM = { uds: 'Unidad', lb: 'Libra', kg: 'Kg', oz: 'Onza', gal: 'Galón', lt: 'Litro', m: 'Metro', pie: 'Pie', yd: 'Yarda', pulg: 'Pulgada' };

const listaCompra = new ListaProductos({
  contenedor: 'compra-productos',
  filtros: function () { return { q: document.getElementById('compra-busqueda').value.trim() }; },
  renderItem: function (p) {
    return '<button type="button" onclick="agregarACompra(' + p.producto_id + ')" class="card flex gap-3 !p-2.5 text-left">' +
      htmlAvatarProducto(p, 'w-10 h-10') +
      '<div class="flex-1 min-w-0">' +
        '<p class="text-sm font-medium truncate">' + esc(p.nombre) + '</p>' +
        '<p class="text-xs" style="color:var(--ink-soft)">' + esc(p.codigo || '') + ' · ' + numero(p.existencia) + ' uds' +
          (p.costo !== undefined ? ' · costo ' + dinero(p.costo) : '') + '</p>' +
      '</div>' +
    '</button>';
  },
});

function abrirNuevaCompra() {
  abrirSheet('sheet-compra');
  if (!listaCompra.offset) listaCompra.cargar(true);
}

function agregarACompra(id) {
  const p = listaCompra.get(id);
  if (!p) return;
  if (p.maneja_lotes) {
    toast('Este producto maneja lotes; registra la compra desde la versión web.', 'error');
    return;
  }
  if (compra[id]) {
    compra[id].cantidad += 1;
  } else {
    // Siempre se empieza por la unidad; la caja se elige
    const unidades = [{ nombre: NOMBRES_UM[p.um] || 'Unidad', factor: 1 }];
    (p.unidades || []).forEach(function (u) {
      if (u.factor > 1 && !unidades.some(function (x) { return x.factor === u.factor; })) unidades.push({ nombre: u.nombre, factor: u.factor });
    });
    compra[id] = { p: p, unidades: unidades, factor: 1, cantidad: 1, costo: p.costo || 0 };
  }
  renderCompra();
}

function quitarDeCompra(id) {
  delete compra[id];
  renderCompra();
}

function actualizarLinea(id, campo, valor) {
  compra[id][campo] = parseFloat(valor) || 0;
  if (campo === 'costo') compra[id].costo_escrito = compra[id].factor === 1;
  document.getElementById('linea-' + id).textContent = dinero(compra[id].cantidad * compra[id].costo);
  document.getElementById('entran-' + id).textContent = textoEntran(compra[id]);
  document.getElementById('compra-total').textContent = dinero(totalCompra());
}

function nombreElegido(it) {
  const u = it.unidades.find(function (x) { return x.factor === it.factor; });
  return (u ? u.nombre : 'Unidad').toLowerCase();
}
function unidadesBase(it) { return Math.round(it.cantidad * it.factor * 100) / 100; }
function costoBase(it) { return it.costo / it.factor; }
function textoEntran(it) {
  const n = unidadesBase(it);
  let u = it.unidades[0].nombre.toLowerCase();
  if (n !== 1) u = plural(u);
  return (n === 1 ? 'Va a entrar ' : 'Van a entrar ') + n.toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' ' + u;
}

function plural(u) {
  if (u === 'kg') return u;
  return u === 'galón' ? 'galones' : u + (/[aeiou]$/.test(u) ? 's' : 'es');
}

// ── Costo por caja: la factura trae lo de la caja y la línea se guarda por unidad ──
let cajaId = null;

function abrirCaja(id) {
  const it = compra[id];
  cajaId = id;
  const base = it.unidades[0].nombre.toLowerCase();
  const factores = (it.p.unidades || []).map(function (u) { return u.factor; })
    .filter(function (f, i, todos) { return f > 1 && todos.indexOf(f) === i; });
  document.getElementById('caja-nombre').textContent = it.p.nombre;
  document.getElementById('caja-ayuda').textContent = 'Escribe lo que dice la factura y el sistema saca lo de cada ' + base + '.';
  document.getElementById('caja-trae-label').textContent =
    (['kg', 'galón', 'litro', 'metro', 'pie'].indexOf(base) >= 0 ? '¿Cuántos ' : '¿Cuántas ') + plural(base) + ' trae la caja?';
  document.getElementById('caja-trae').value = factores.length === 1 ? factores[0] : '';
  // Solo lo escrito a mano: el costo que trae el producto ya es por unidad y no se divide otra vez
  document.getElementById('caja-costo').value = it.costo_escrito ? it.costo : '';
  pintarCaja();
  document.getElementById('caja-fondo').classList.add('visible');
  abrirSheet('sheet-caja');
  document.getElementById('caja-trae').focus({ preventScroll: true });
}

function cerrarCaja() {
  document.getElementById('caja-fondo').classList.remove('visible');
  cerrarSheet('sheet-caja');
  document.activeElement.blur();
}

function calculoCaja() {
  const it = compra[cajaId];
  const trae = parseFloat(document.getElementById('caja-trae').value) || 0;
  const costo = parseFloat(document.getElementById('caja-costo').value) || 0;
  const r = { valido: false, trae: trae, texto: '', entran: '', avisoCajas: '', botonCajas: '', avisoCara: '' };
  if (!it || !(trae > 1)) return r;

  const base = it.unidades[0].nombre.toLowerCase();
  const cant = it.cantidad;
  const num = function (v) { return v.toLocaleString('en-US', { maximumFractionDigits: 2 }); };
  const unidades = function (n) { return num(n) + ' ' + (n === 1 ? base : plural(base)); };
  const cajas = function (n) { return num(n) + (n === 1 ? ' caja' : ' cajas'); };

  if (costo > 0) {
    r.valido = true;
    r.costo = Math.round(costo / trae * 1e10) / 1e10;
    r.texto = 'Cada ' + base + ': cuesta $' + r.costo.toFixed(4);
    r.entran = textoEntran(it) + ' = ' + cajas(Math.round(cant / trae * 100) / 100) + ' de ' + num(trae);
    const ref = parseFloat(it.p.costo) || 0;
    if (ref > 0 && r.costo < ref / 4) {
      r.avisoCara = 'En el sistema, 1 ' + base + ' de este producto cuesta $' + ref.toFixed(2) + ': parece que aquí 1 ' + base
        + ' ya es la caja completa. Si es así, no dividas: cierra esta ventana y pon cuántas cajas son en Cantidad.';
    }
  }
  if (!r.avisoCara && cant > 0 && cant < trae) {
    r.avisoCajas = 'Pusiste ' + unidades(cant) + ', menos de una caja.';
    r.botonCajas = (cant === 1 ? 'Es ' : 'Son ') + cajas(cant) + ' (' + unidades(Math.round(cant * trae * 100) / 100) + ')';
  }
  return r;
}

function pintarCaja() {
  const r = calculoCaja();
  const ver = function (id, si) { document.getElementById(id).style.display = si ? 'block' : 'none'; };
  ver('caja-resultado', r.valido);
  ver('caja-aviso-cajas', r.avisoCajas);
  ver('caja-aviso-cara', r.avisoCara);
  document.getElementById('caja-unidad').textContent = r.texto;
  document.getElementById('caja-entran').textContent = r.entran;
  document.getElementById('caja-aviso-texto').textContent = r.avisoCajas;
  document.getElementById('caja-son').textContent = r.botonCajas;
  document.getElementById('caja-aviso-cara').textContent = r.avisoCara;
  const usar = document.getElementById('caja-usar');
  usar.disabled = !r.valido;
  usar.style.opacity = r.valido ? '1' : '.5';
}

function sonCajas() {
  const it = compra[cajaId];
  it.cantidad = Math.round(it.cantidad * calculoCaja().trae * 100) / 100;
  renderCompra();
  pintarCaja();
}

function aplicarCaja() {
  const r = calculoCaja();
  if (!r.valido) return;
  compra[cajaId].costo = r.costo;
  compra[cajaId].costo_escrito = false;
  renderCompra();
  cerrarCaja();
}

/** Producto que se vende por peso (libra, kg, onza): se compra en sacos. */
function esPesoCompra(it) {
  const base = String(((it.unidades || [])[0] || {}).nombre || '').toLowerCase();
  return base === 'libra' || base === 'kg' || base === 'onza';
}

/** Cambiar de unidad a caja: la cantidad escrita se mantiene y el costo pasa a ser el de lo elegido. */
async function cambiarPresentacionCompra(id, select) {
  const it = compra[id];
  let factor = parseFloat(select.value) || 1;
  if (select.value === 'otra') {
    // Por peso (papas, arroz…): el saco trae N libras; si no, la caja trae N unidades
    const peso = esPesoCompra(it);
    const texto = String(await Dialogo.pedir(peso ? '¿Cuántas ' + (it.unidades[0].nombre.toLowerCase() === 'kg' ? 'kg' : it.unidades[0].nombre.toLowerCase() + 's') + ' trae cada saco? (Ej.: 100)' : '¿Cuántas unidades trae cada caja o bulto?', '') || '').trim();
    // "1,000" = mil; "12,5" = 12.5
    factor = Math.round(Number(/^\d{1,3}(,\d{3})+$/.test(texto) ? texto.replace(/,/g, '') : texto.replace(',', '.')) * 100) / 100;
    if (!(factor > 1)) { renderCompra(); return; }
    if (!it.unidades.some(function (u) { return u.factor === factor; })) {
      it.unidades.push({ nombre: peso ? 'Saco' : 'Caja', factor: factor });
      it.unidades.sort(function (a, b) { return a.factor - b.factor; });
    }
  }
  it.costo = Math.round(it.costo / it.factor * factor * 1e10) / 1e10;
  it.factor = factor;
  renderCompra();
}

function totalCompra() {
  return Object.keys(compra).reduce(function (s, id) { return s + compra[id].cantidad * compra[id].costo; }, 0);
}

function renderCompra() {
  const ids = Object.keys(compra);
  document.getElementById('compra-vacio').style.display = ids.length ? 'none' : 'block';
  let html = '';
  ids.forEach(function (id) {
    const it = compra[id];
    html += '<div class="card !p-3">' +
      '<div class="flex items-center justify-between mb-2">' +
        '<p class="text-sm font-medium truncate pr-2">' + esc(it.p.nombre) + '</p>' +
        '<button type="button" onclick="quitarDeCompra(' + id + ')" class="text-xs flex-shrink-0" style="color:var(--red)">Quitar</button>' +
      '</div>' +
      '<select class="field-input !py-2 mb-2" style="font-family:\'Inter\'" onchange="cambiarPresentacionCompra(' + id + ', this)">' +
        it.unidades.map(function (u) {
          return '<option value="' + u.factor + '"' + (u.factor === it.factor ? ' selected' : '') + '>' + esc(u.nombre) + (u.factor > 1 ? ' (' + numero(u.factor) + ')' : '') + '</option>';
        }).join('') +
        '<option value="otra">' + (esPesoCompra(it) ? 'Saco de… (escribir las libras)' : 'Caja / bulto de…') + '</option>' +
      '</select>' +
      '<div class="grid grid-cols-3 gap-2 items-end">' +
        '<div><label class="field-label">Cantidad</label>' +
          '<input type="number" inputmode="decimal" min="0.01" step="any" class="field-input !py-2" value="' + it.cantidad + '" oninput="actualizarLinea(' + id + ', \'cantidad\', this.value)"></div>' +
        '<div><label class="field-label">Costo por ' + esc(nombreElegido(it)) + '</label>' +
          '<input type="number" inputmode="decimal" min="0" step="any" class="field-input !py-2" value="' + it.costo + '" oninput="actualizarLinea(' + id + ', \'costo\', this.value)"></div>' +
        '<p class="font-mono text-sm font-semibold text-right pb-2" id="linea-' + id + '">' + dinero(it.cantidad * it.costo) + '</p>' +
      '</div>' +
      (it.factor === 1
        ? '<div class="grid grid-cols-3 gap-2 mt-1"><span></span><button type="button" onclick="abrirCaja(' + id + ')" class="col-span-2 justify-self-start text-xs font-semibold px-2 rounded-lg" style="min-height:28px; background:var(--amber-light); color:var(--amber-dark)">📦 ¿Es de la caja?</button></div>'
        : '') +
      '<p class="text-base font-bold mt-2" style="color:var(--amber-dark)" id="entran-' + id + '">' + esc(textoEntran(it)) + '</p>' +
    '</div>';
  });
  document.getElementById('compra-items').innerHTML = html;
  document.getElementById('compra-total').textContent = dinero(totalCompra());
}

/** Devuelve el proveedor_id; si el nombre no existe lo crea con el endpoint de compras web. */
async function resolverProveedor() {
  const nombre = document.getElementById('compra-proveedor').value.trim();
  if (!nombre) return null;
  const existente = PROVEEDORES.find(function (p) { return p.nombre.toLowerCase() === nombre.toLowerCase(); });
  if (existente) return existente.id;
  const res = await api('/api/compras/proveedor-rapido', { method: 'POST', body: { nombre: nombre } });
  PROVEEDORES.push({ id: res.proveedor.id, nombre: res.proveedor.nombre });
  return res.proveedor.id;
}

async function registrarCompra() {
  const ids = Object.keys(compra);
  if (!ids.length) { toast('Agrega al menos un producto.', 'error'); return; }
  for (let i = 0; i < ids.length; i++) {
    if (compra[ids[i]].cantidad <= 0) { toast('Revisa las cantidades: deben ser mayores que cero.', 'error'); return; }
  }

<?php if (ver_costos()): ?>
  const caros = ids.map(function (id) { return compra[id]; })
    .filter(function (it) { return it.p.precio_a > 0 && costoBase(it) > it.p.precio_a; })
    .map(function (it) { return '• ' + it.p.nombre + ': costo $' + costoBase(it).toFixed(4) + ' por ' + it.unidades[0].nombre.toLowerCase() + ', precio de venta $' + it.p.precio_a.toFixed(2); });
  if (caros.length && !await Dialogo.confirmar('El costo es mayor que el precio de venta:\n\n' + caros.join('\n')
    + '\n\n¿Escribiste el costo de la caja o bulto en vez del de la unidad?\n\n¿Guardar así de todos modos?')) return;
<?php endif; ?>

  const boton = document.getElementById('btn-registrar-compra');
  if (boton.disabled) return;
  boton.disabled = true;
  boton.textContent = 'Registrando…';
  try {
    const proveedorId = await resolverProveedor();
    const total = Math.round(totalCompra() * 100) / 100;
    const cuerpo = {
        proveedor_id: proveedorId,
        numero_factura: document.getElementById('compra-factura').value.trim(),
        fecha_compra: new Date().toLocaleDateString('en-CA'),
        notas: 'Compra desde móvil',
        subtotal: total,
        itbms: 0,
        total: total,
        // El servidor recibe unidades base: 2 cajas de 12 a $30 → 24 unidades a $2.50
        items: ids.map(function (id) {
          const it = compra[id];
          return {
            producto_id: parseInt(id, 10),
            cantidad: unidadesBase(it),
            costo: Math.round(costoBase(it) * 1e10) / 1e10,
            pres_factor: it.factor,
            pres_nombre: it.factor > 1 ? it.unidades.find(function (u) { return u.factor === it.factor; }).nombre : '',
            deposito_id: DEPOSITO_ID,
          };
        }),
    };
    let res;
    try {
      res = await api('/compras/guardar', { method: 'POST', body: cuerpo });
    } catch (e) {
      if (!(e.data && e.data.avisos)) throw e;
      // Cantidades o costos que no cuadran: preguntar y reenviar
      const bien = await Dialogo.confirmar(e.data.avisos.map(function (a) { return '• ' + a; }).join('\n\n') + '\n\n¿Está bien así?',
        { titulo: e.message, ok: 'Sí, está bien', cancelar: 'Revisar' });
      if (!bien) {
        boton.disabled = false;
        boton.textContent = 'Registrar compra';
        return;
      }
      cuerpo.confirmar_avisos = true;
      res = await api('/compras/guardar', { method: 'POST', body: cuerpo });
    }
    toast('Compra #' + res.compra_id + ' registrada.');
    setTimeout(function () { window.location.reload(); }, 900);
  } catch (e) {
    toast(e.message, 'error');
    boton.disabled = false;
    boton.textContent = 'Registrar compra';
  }
}

document.getElementById('compra-busqueda').addEventListener('input', debounce(function () { listaCompra.cargar(true); }, 300));
</script>
<?php $this->endSection(); ?>
<?php endif; ?>
