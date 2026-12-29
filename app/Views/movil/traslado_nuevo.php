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
const envio = {};   // producto_id → { p, unidades, factor, cantidad } (cantidad de lo elegido)
const NOMBRES_UM = { uds: 'Unidad', lb: 'Libra', kg: 'Kg', oz: 'Onza', gal: 'Galón', lt: 'Litro', m: 'Metro', pie: 'Pie', yd: 'Yarda', pulg: 'Pulgada' };

// Lo que sale de verdad, en unidades del inventario
function baseDe(cantidad, factor) { return Math.round(cantidad * factor * 100) / 100; }
function unidadesBase(it) { return baseDe(it.cantidad, it.factor); }

function textoSalen(it) {
  const n = unidadesBase(it);
  let u = it.unidades[0].nombre.toLowerCase();
  if (n !== 1 && u !== 'kg') u = u === 'galón' ? 'galones' : u + (/[aeiou]$/.test(u) ? 's' : 'es');
  return (n === 1 ? 'Va a salir ' : 'Van a salir ') + n.toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' ' + u;
}

function textoHay(p) {
  const d = desglose(p.existencia, p.unidades, p.um);
  return numero(p.existencia) + (d ? ' (' + d + ')' : '');
}

/** Línea nueva: siempre se empieza por la unidad; el saco o la caja se elige. */
function lineaNueva(p) {
  const unidades = [{ nombre: NOMBRES_UM[p.um] || 'Unidad', factor: 1 }];
  (p.unidades || []).forEach(function (u) {
    if (u.factor > 1 && !unidades.some(function (x) { return x.factor === u.factor; })) unidades.push({ nombre: u.nombre, factor: u.factor });
  });
  return { p: p, unidades: unidades, factor: 1, cantidad: 0 };
}

const lista = new ListaProductos({
  contenedor: 'envio-resultados',
  filtros: function () { return { q: document.getElementById('envio-buscar').value.trim() }; },
  renderItem: function (p) {
    const sin = p.existencia <= 0;
    const n = envio[p.producto_id] ? unidadesBase(envio[p.producto_id]) : 0;
    return '<button type="button" onclick="agregarEnvio(' + p.producto_id + ')" class="card flex gap-3 !p-3 text-left' + (sin ? ' opacity-50' : '') + '">' +
      htmlAvatarProducto(p, 'w-12 h-12') +
      '<div class="flex-1 min-w-0"><p class="text-sm font-medium truncate">' + esc(p.nombre) + '</p>' +
      '<p class="text-xs" style="color:var(--ink-soft)">' + esc(p.codigo || '') + ' · ' + (sin ? 'Sin stock' : 'hay ' + esc(textoHay(p))) +
      (n > 0 ? ' · <b style="color:var(--navy)">' + numero(n) + ' en el envío</b>' : '') + '</p></div>' +
      '<span class="self-center w-9 h-9 rounded-full flex items-center justify-center text-lg font-bold text-white flex-shrink-0" style="background:var(--navy)">+</span></button>';
  },
});

function agregarEnvio(id) {
  const p = lista.get(id) || (envio[id] && envio[id].p);
  if (!p) return;
  const it = envio[id] || lineaNueva(p);
  const cantidad = Math.round((it.cantidad + 1) * 100) / 100;
  if (baseDe(cantidad, it.factor) > p.existencia) { toast('Solo hay ' + textoHay(p) + ' en existencia.', 'error'); return; }
  it.p = p;
  it.cantidad = cantidad;
  envio[id] = it;
  refrescar();
}

function fijarCantidadEnvio(id, valor) {
  const item = envio[id];
  if (!item) return;
  const n = parseFloat(valor);
  if (!(n > 0)) { delete envio[id]; }
  else if (baseDe(n, item.factor) > item.p.existencia) {
    toast('Solo hay ' + textoHay(item.p) + ' en existencia.', 'error');
    // Tope: sacos o cajas enteros si alcanza al menos uno; sueltos, todo lo que hay
    const tope = item.p.existencia / item.factor;
    item.cantidad = item.factor > 1 && tope >= 1 ? Math.floor(tope + 1e-6) : Math.floor(tope * 100 + 1e-6) / 100;
    if (!(item.cantidad > 0)) delete envio[id];
  }
  else { item.cantidad = n; }
  refrescar();
}

function pasoEnvio(id, delta) {
  const item = envio[id];
  if (item) fijarCantidadEnvio(id, Math.round((item.cantidad + delta) * 100) / 100);
}

/** Mientras se escribe solo cambia el texto; el valor se fija (y se valida) al salir del campo. */
function verSalen(id, valor) {
  const it = envio[id];
  if (it) document.getElementById('salen-' + id).textContent = textoSalen({ unidades: it.unidades, factor: it.factor, cantidad: parseFloat(valor) || 0 });
}

/** Cambiar de unidad: la cantidad escrita se mantiene (1 → 1 saco). */
async function cambiarUnidadEnvio(id, select) {
  const it = envio[id];
  if (!it) return;
  let factor = parseFloat(select.value) || 1;
  if (select.value === 'otra') {
    const texto = String(await Dialogo.pedir('¿Cuántas unidades trae cada caja o bulto?', '') || '').trim();
    // "1,000" = mil; "12,5" = 12.5
    factor = Math.round(Number(/^\d{1,3}(,\d{3})+$/.test(texto) ? texto.replace(/,/g, '') : texto.replace(',', '.')) * 100) / 100;
    if (!(factor > 1)) { pintarItems(); return; }
    if (!it.unidades.some(function (u) { return u.factor === factor; })) {
      it.unidades.push({ nombre: 'Caja', factor: factor });
      it.unidades.sort(function (a, b) { return a.factor - b.factor; });
    }
  }
  if (baseDe(it.cantidad, factor) > it.p.existencia) {
    toast('No alcanza: solo hay ' + textoHay(it.p) + ' en existencia.', 'error');
    pintarItems();
    return;
  }
  it.factor = factor;
  refrescar();
}

function totales() {
  const ids = Object.keys(envio);
  return { productos: ids.length, unidades: Math.round(ids.reduce(function (s, id) { return s + unidadesBase(envio[id]); }, 0) * 100) / 100 };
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
    return '<div class="card !p-3">' +
      '<div class="flex items-center gap-3 mb-2">' + htmlAvatarProducto(it.p, 'w-11 h-11') +
        '<div class="flex-1 min-w-0"><p class="text-sm font-medium truncate">' + esc(it.p.nombre) + '</p>' +
        '<p class="text-xs" style="color:var(--ink-soft)">Disponible ' + esc(textoHay(it.p)) + '</p></div>' +
        '<button type="button" onclick="fijarCantidadEnvio(' + id + ', 0)" class="text-xs font-semibold flex-shrink-0" style="color:var(--red)">Quitar</button>' +
      '</div>' +
      '<div class="flex items-center gap-1.5">' +
        '<select class="field-input !py-2 flex-1 min-w-0" style="font-family:\'Inter\'" onchange="cambiarUnidadEnvio(' + id + ', this)">' +
          it.unidades.map(function (u) {
            return '<option value="' + u.factor + '"' + (u.factor === it.factor ? ' selected' : '') + '>' + esc(u.nombre) + (u.factor > 1 ? ' (' + numero(u.factor) + ')' : '') + '</option>';
          }).join('') +
          '<option value="otra">Caja / bulto de…</option>' +
        '</select>' +
        '<button type="button" onclick="pasoEnvio(' + id + ', -1)" class="w-9 h-9 rounded-full text-lg font-bold flex-shrink-0" style="background:var(--navy-light); color:var(--navy)">−</button>' +
        '<input type="number" inputmode="decimal" step="0.01" min="0" value="' + it.cantidad + '" oninput="verSalen(' + id + ', this.value)" onchange="fijarCantidadEnvio(' + id + ', this.value)" class="field-input !px-1 flex-shrink-0" style="width:58px; text-align:center">' +
        '<button type="button" onclick="pasoEnvio(' + id + ', 1)" class="w-9 h-9 rounded-full text-lg font-bold text-white flex-shrink-0" style="background:var(--navy)">+</button>' +
      '</div>' +
      '<p class="text-base font-bold mt-2" style="color:' + (it.factor > 1 ? 'var(--amber-dark)' : 'var(--ink)') + '" id="salen-' + id + '">' + esc(textoSalen(it)) + '</p>' +
    '</div>';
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
  if (boton.disabled) return;
  boton.disabled = true; boton.textContent = 'Enviando…';
  try {
    const cuerpo = {
      destino_id: parseInt(document.getElementById('envio-destino').value, 10),
      notas: document.getElementById('envio-notas').value.trim(),
      // El servidor recibe unidades base: 2 sacos de 250 → 500 unidades
      items: ids.map(function (id) {
        const it = envio[id];
        return {
          producto_id: parseInt(id, 10),
          cantidad: unidadesBase(it),
          pres_factor: it.factor,
          pres_nombre: it.factor > 1 ? it.unidades.find(function (u) { return u.factor === it.factor; }).nombre : '',
        };
      }),
    };
    try {
      await api('/m/api/traslado', { method: 'POST', body: cuerpo });
    } catch (e) {
      if (!(e.data && e.data.avisos)) throw e;
      const bien = await Dialogo.confirmar(e.data.avisos.map(function (a) { return '• ' + a; }).join('\n\n') + '\n\n¿Está bien así?',
        { titulo: e.message, ok: 'Sí, está bien', cancelar: 'Revisar' });
      if (!bien) {
        boton.disabled = false; boton.textContent = 'Enviar traslado';
        return;
      }
      cuerpo.confirmar_avisos = true;
      await api('/m/api/traslado', { method: 'POST', body: cuerpo });
    }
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
