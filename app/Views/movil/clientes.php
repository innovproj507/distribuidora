<?php
$this->extend('layouts/movil');

$conSaldo = array_filter($clientes, fn ($c) => (float) $c['saldo_pendiente'] > 0);
$totalPorCobrar = array_sum(array_map(fn ($c) => (float) $c['saldo_pendiente'], $conSaldo));
?>
<?php $this->section('content'); ?>

<div class="mb-3 flex items-center gap-2">
  <div class="flex items-center gap-2 bg-white rounded-xl border px-3 py-2 flex-1" style="border-color:var(--line)">
    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6B7794" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
    <input type="search" id="input-busqueda" class="flex-1 text-sm outline-none bg-transparent" placeholder="Buscar cliente, teléfono o RUC" autocomplete="off">
  </div>
  <?php if ($puedeCrear): ?>
    <button type="button" onclick="abrirSheet('sheet-nuevo')" class="w-10 h-10 rounded-xl flex items-center justify-center text-xl flex-shrink-0 text-white" style="background:var(--navy)" title="Nuevo cliente">+</button>
  <?php endif; ?>
</div>

<?php if ($totalPorCobrar > 0): ?>
<div class="stat-card stat-amber mb-4">
  <div class="flex items-center justify-between">
    <div>
      <p class="text-xs text-white/80">Por cobrar</p>
      <p class="font-mono text-xl font-semibold"><?= '$' . number_format($totalPorCobrar, 2) ?></p>
    </div>
    <p class="text-xs text-white/80"><?= count($conSaldo) ?> cliente<?= count($conSaldo) === 1 ? '' : 's' ?> con saldo</p>
  </div>
</div>
<?php endif; ?>

<div class="flex gap-2 overflow-x-auto pb-3" id="chips-clientes">
  <button type="button" class="chip activo" data-f="todos" onclick="ponerFiltroCli('todos')">Todos <span class="opacity-70">· <?= count($clientes) ?></span></button>
  <button type="button" class="chip" data-f="saldo" onclick="ponerFiltroCli('saldo')">Con saldo <span class="opacity-70">· <?= count($conSaldo) ?></span></button>
  <button type="button" class="chip" data-f="excedidos" onclick="ponerFiltroCli('excedidos')">Excedidos</button>
</div>

<p class="text-sm text-center mt-8" id="msg-sin-busqueda" style="color:var(--ink-soft); display:none">Ningún cliente coincide con la búsqueda.</p>

<div class="flex flex-col gap-2.5 pb-2" id="lista-clientes">
  <?php if (empty($clientes)): ?>
    <p class="text-sm text-center mt-8" style="color:var(--ink-soft)">Todavía no hay clientes registrados.</p>
  <?php endif; ?>

  <?php foreach ($clientes as $c):
    $saldo = (float) $c['saldo_pendiente'];
    $busqueda = mb_strtolower($c['nombre'] . ' ' . ($c['telefono'] ?? '') . ' ' . ($c['ruc'] ?? '') . ' ' . ($c['codigo'] ?? ''), 'UTF-8');
    $datos = [
        'id'         => (int) $c['cliente_id'],
        'codigo'     => $c['codigo'],
        'nombre'     => $c['nombre'],
        'telefono'   => $c['telefono'],
        'email'      => $c['email'],
        'ruc'        => $c['ruc'],
        'limite'     => (float) $c['limite_credito'],
        'saldo'      => $saldo,
        'favor'      => (float) $c['favor'],
        'dias'       => (int) $c['dias_credito'],
    ];
  ?>
    <button type="button" onclick='verCliente(<?= json_encode($datos, JSON_HEX_APOS | JSON_HEX_TAG | JSON_HEX_QUOT | JSON_HEX_AMP) ?>)' data-id="<?= (int) $c['cliente_id'] ?>"
            class="card text-left flex items-center gap-3 !p-3 cliente-card" data-busqueda="<?= esc($busqueda) ?>" data-saldo="<?= $saldo ?>" data-excedido="<?= $saldo > (float) $c['limite_credito'] ? 1 : 0 ?>" data-limite="<?= (float) $c['limite_credito'] ?>">
      <div class="badge-icon text-lg" style="background:var(--navy-light)">👤</div>
      <div class="flex-1 min-w-0">
        <p class="text-sm font-medium truncate"><?= esc($c['nombre']) ?></p>
        <p class="text-xs truncate" style="color:var(--ink-soft)"><?= esc($c['telefono'] ?: 'Sin teléfono') ?><?= $c['codigo'] ? ' · ' . esc($c['codigo']) : '' ?></p>
      </div>
      <?php if ($saldo > 0): ?>
        <span class="cli-saldo font-mono text-xs font-semibold px-2 py-1 rounded-lg flex-shrink-0" style="background:var(--orange-light); color:var(--orange)"><?= '$' . number_format($saldo, 2) ?></span>
      <?php endif; ?>
      <?php if ((float) $c['favor'] > 0): ?>
        <span class="cli-favor font-mono text-xs font-semibold px-2 py-1 rounded-lg flex-shrink-0" style="background:var(--green-light); color:var(--green)">A favor <?= '$' . number_format((float) $c['favor'], 2) ?></span>
      <?php endif; ?>
    </button>
  <?php endforeach; ?>
</div>

<!-- Paginación -->
<div id="paginacion" class="flex items-center justify-between gap-2 mb-6" style="display:none">
  <button type="button" id="pag-ant" onclick="irPaginaCli(paginaCli - 1)" class="px-4 py-2.5 rounded-xl text-sm font-semibold bg-white border" style="border-color:var(--line); color:var(--navy)">‹ Anterior</button>
  <div class="text-center">
    <p class="text-sm font-semibold" id="pag-texto"></p>
    <p class="text-[11px]" id="pag-rango" style="color:var(--ink-soft)"></p>
  </div>
  <button type="button" id="pag-sig" onclick="irPaginaCli(paginaCli + 1)" class="px-4 py-2.5 rounded-xl text-sm font-semibold text-white" style="background:var(--navy)">Siguiente ›</button>
</div>

<!-- Sheet: detalle de cliente -->
<div id="sheet-detalle" class="sheet" style="transform:translateY(110%)">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-4">
    <h2 class="font-head text-lg font-semibold truncate pr-2" id="det-nombre"></h2>
    <button type="button" onclick="cerrarSheet('sheet-detalle')" class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <div class="card mb-3 text-sm flex flex-col gap-2">
    <div class="flex justify-between"><span style="color:var(--ink-soft)">Código</span><span id="det-codigo" class="font-mono"></span></div>
    <div class="flex justify-between"><span style="color:var(--ink-soft)">Teléfono</span><a id="det-telefono" style="color:var(--navy)"></a></div>
    <div class="flex justify-between"><span style="color:var(--ink-soft)">RUC</span><span id="det-ruc"></span></div>
    <div class="flex justify-between"><span style="color:var(--ink-soft)">Email</span><span id="det-email" class="truncate pl-4"></span></div>
  </div>
  <div class="grid grid-cols-2 gap-3 mb-4">
    <div class="card !p-3"><p class="text-xs" style="color:var(--ink-soft)">Saldo pendiente</p><p class="font-mono font-semibold" id="det-saldo"></p></div>
    <div class="card !p-3"><p class="text-xs" style="color:var(--ink-soft)">Crédito disponible</p><p class="font-mono font-semibold" id="det-disponible"></p></div>
    <div class="card !p-3 col-span-2 flex items-center justify-between" id="det-favor-bloque" style="display:none; background:var(--green-light); color:var(--green)"><p class="text-sm font-semibold">A favor</p><p class="font-mono font-semibold" id="det-favor"></p></div>
  </div>
  <a id="det-cobrar" href="#" class="block w-full py-3 rounded-xl font-semibold text-center text-white mb-3" style="background:var(--teal); display:none">Registrar abono o depósito</a>
  <?php if (\App\Libraries\Auth::can('cobros.anular')): ?>
  <button type="button" id="det-devfavor" onclick="abrirDevolverFavor()" class="block w-full py-3 rounded-xl font-semibold text-center mb-3" style="display:none; background:var(--green-light); color:var(--green)">Devolver saldo a favor</button>
  <?php endif; ?>
  <button type="button" id="det-whatsapp" onclick="enviarEstadoCuenta(clienteVisto)" class="block w-full py-3 rounded-xl font-semibold text-center mb-3" style="background:#25D366; color:white">💬 Enviar estado de cuenta por WhatsApp</button>
  <div class="flex gap-2 overflow-x-auto pb-2" id="chips-det">
    <button type="button" class="chip activo" data-t="historial" onclick="verPestana('historial')">Historial</button>
    <button type="button" class="chip" data-t="cuaderno" onclick="verPestana('cuaderno')">Estado de cuenta</button>
    <button type="button" class="chip" data-t="abonos" onclick="verPestana('abonos')">Abonos</button>
  </div>
  <div id="det-historial" class="flex flex-col gap-2 mb-3" style="max-height:42vh; overflow-y:auto"></div>
  <div id="det-cuaderno" class="mb-3" style="display:none; max-height:48vh; overflow-y:auto"></div>
  <div id="det-abonos" class="flex flex-col gap-2 mb-3" style="display:none; max-height:48vh; overflow-y:auto"></div>
  <?php if (!in_array(\App\Libraries\Auth::rol(), \App\Filters\SoloMovilFilter::ROLES, true)): ?>
  <a id="det-web" href="#" class="block text-center text-xs py-2" style="color:var(--ink-soft)">Abrir en la versión web</a>
  <?php endif; ?>
</div>

<?php if (\App\Libraries\Auth::can('cobros.anular')): ?>
<!-- Sheet: anular abono (queda encima de la ficha) -->
<div id="sheet-anular" class="sheet" style="transform:translateY(110%)">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-3">
    <h2 class="font-head text-lg font-semibold">Anular abono <span id="an-numero"></span></h2>
    <button type="button" onclick="cerrarSheet('sheet-anular')" class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <div style="max-height:62vh; overflow-y:auto">
    <p class="text-sm mb-2"><b id="an-monto" class="font-mono"></b> · <span id="an-forma"></span></p>
    <p class="text-[11px] uppercase font-bold" style="color:var(--ink-soft)">Aplicado a</p>
    <div id="an-aplicado" class="text-xs mb-3"></div>
    <p class="text-sm font-semibold mb-2" id="an-efecto" style="color:var(--red)"></p>
    <p class="text-sm mb-2" id="an-efectivo" style="color:var(--orange); display:none">Si ese dinero sí entró, devuélvelo o no anules.</p>
    <p class="text-sm mb-2" id="an-parcial" style="color:var(--orange); display:none">No se puede anular: parte de este abono ya se le devolvió al cliente por una devolución de producto.</p>
    <p class="field-label">Motivo</p>
    <?php foreach (['Está repetido', 'Monto equivocado', 'Cliente equivocado', 'El pago no llegó', 'Otro'] as $motivo): ?>
    <label class="flex items-center gap-2 text-sm py-1.5">
      <input type="radio" name="an-motivo" value="<?= esc($motivo, 'attr') ?>" onchange="motivoAnular()"> <?= esc($motivo) ?>
    </label>
    <?php endforeach; ?>
    <input class="field-input mt-1" style="font-family:'Inter'; display:none" id="an-otro" maxlength="255" placeholder="Escribe el motivo">
    <button type="button" id="an-boton" onclick="guardarAnulacion()" class="block w-full py-3 rounded-xl font-semibold text-center text-white mt-3" style="background:var(--red)">Anular abono</button>
  </div>
</div>

<!-- Sheet: devolver saldo a favor -->
<div id="sheet-devfavor" class="sheet" style="transform:translateY(110%)">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-2">
    <h2 class="font-head text-lg font-semibold">Devolver saldo a favor</h2>
    <button type="button" onclick="cerrarSheet('sheet-devfavor')" class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <p class="text-sm mb-3" style="color:var(--ink-soft)" id="df-info"></p>
  <label class="field-label">Monto</label>
  <input type="number" inputmode="decimal" step="0.01" min="0.01" id="df-monto" class="field-input mb-3 text-lg">
  <label class="field-label">¿Cómo se le devuelve?</label>
  <select id="df-forma" class="field-input mb-3" style="font-family:'Inter'">
    <option value="EFECTIVO">Efectivo (sale de tu caja)</option>
    <option value="YAPPY">Yappy</option>
    <option value="TRANSFERENCIA">Transferencia</option>
  </select>
  <label class="field-label">Motivo</label>
  <input type="text" id="df-motivo" maxlength="255" class="field-input mb-4" style="font-family:'Inter'" placeholder="Ej: el cliente lo pidió">
  <button type="button" id="df-boton" onclick="guardarDevolverFavor()" class="btn-primario" style="background:var(--teal)">Devolver</button>
</div>
<?php endif; ?>

<?php if ($puedeCrear): ?>
<!-- Sheet: nuevo cliente -->
<div id="sheet-nuevo" class="sheet" style="transform:translateY(110%)">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-4">
    <h2 class="font-head text-lg font-semibold">Nuevo cliente</h2>
    <button type="button" onclick="cerrarSheet('sheet-nuevo')" class="w-8 h-8 rounded-full flex items-center justify-center" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <form onsubmit="return crearCliente(event)">
    <label class="field-label">Nombre</label>
    <input class="field-input mb-3" style="font-family:'Inter'" id="nc-nombre" required>
    <div class="grid grid-cols-2 gap-3 mb-3">
      <div>
        <label class="field-label">Teléfono</label>
        <input class="field-input" style="font-family:'Inter'" id="nc-telefono" inputmode="tel">
      </div>
      <div>
        <label class="field-label">RUC / Cédula</label>
        <input class="field-input" style="font-family:'Inter'" id="nc-ruc">
      </div>
    </div>
    <label class="field-label">Email (opcional)</label>
    <input class="field-input mb-3" style="font-family:'Inter'" type="email" id="nc-email">
    <?php if (\App\Libraries\Auth::can('clientes.editar')): ?>
    <!-- Crédito: solo quien puede editar clientes (el servidor ignora el límite de los demás) -->
    <div class="grid grid-cols-2 gap-3 mb-5">
      <div>
        <label class="field-label">Límite de crédito $</label>
        <input class="field-input" style="font-family:'Inter'" id="nc-limite" type="number" inputmode="decimal" min="0" step="0.01" placeholder="0 = sin crédito">
      </div>
      <div>
        <label class="field-label">Días para pagar</label>
        <input class="field-input" style="font-family:'Inter'" id="nc-dias" type="number" inputmode="numeric" min="0" step="1" placeholder="Ej: 15">
      </div>
    </div>
    <button type="submit" id="nc-guardar" class="btn-primario">Guardar cliente</button>
    <?php else: ?>
    <button type="submit" id="nc-guardar" class="btn-primario mt-2">Guardar cliente</button>
    <p class="text-xs text-center mt-3" style="color:var(--ink-soft)">El límite de crédito lo pone el encargado o el gerente.</p>
    <?php endif; ?>
  </form>
</div>
<?php endif; ?>

<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script>
// Estado de cuenta por WhatsApp (el texto lo arma el servidor, igual que en la web)
let clienteVisto = null;
async function enviarEstadoCuenta(id) {
  if (!id) return;
  try {
    const d = await api('/m/api/cliente/' + id + '/estado-cuenta');
    if (!d.telefono) toast('El cliente no tiene teléfono: elige el contacto en WhatsApp.');
    location.href = d.url;
  } catch (e) { toast(e.message, 'error'); }
}

// Saldos que cambiaron en esta pantalla (la tarjeta de la lista trae el que había al cargar)
const saldosNuevos = {};
let limiteVisto = 0, favorVisto = 0;

function ponerSaldoFicha(saldo, favor) {
  favorVisto = Number(favor) || 0;
  document.getElementById('det-saldo').textContent = dinero(saldo);
  document.getElementById('det-disponible').textContent = limiteVisto > 0 ? dinero(Math.max(0, limiteVisto - saldo)) : 'Sin crédito';
  document.getElementById('det-favor').textContent = dinero(favorVisto);
  document.getElementById('det-favor-bloque').style.display = favorVisto > 0 ? 'flex' : 'none';
  const dev = document.getElementById('det-devfavor');
  if (dev) dev.style.display = favorVisto > 0 ? 'block' : 'none';
}

// Ficha y tarjeta de la lista con los montos que acaba de mandar el servidor
function ponerSaldos(id, saldo, favor) {
  saldosNuevos[id] = { saldo: saldo, favor: favor };
  const tarjeta = document.querySelector('.cliente-card[data-id="' + Number(id) + '"]');
  if (tarjeta) {
    tarjeta.dataset.saldo = saldo;
    tarjeta.dataset.excedido = saldo > Number(tarjeta.dataset.limite) ? '1' : '0';
    marcaTarjeta(tarjeta, 'cli-saldo', 'var(--orange-light)', 'var(--orange)', saldo > 0 ? dinero(saldo) : '');
    marcaTarjeta(tarjeta, 'cli-favor', 'var(--green-light)', 'var(--green)', favor > 0 ? 'A favor ' + dinero(favor) : '');
  }
  if (clienteVisto === id) ponerSaldoFicha(saldo, favor);
}

function marcaTarjeta(tarjeta, clase, fondo, color, texto) {
  let marca = tarjeta.querySelector('.' + clase);
  if (!marca) {
    if (!texto) return;
    marca = document.createElement('span');
    marca.className = clase + ' font-mono text-xs font-semibold px-2 py-1 rounded-lg flex-shrink-0';
    marca.style.cssText = 'background:' + fondo + '; color:' + color;
    tarjeta.appendChild(marca);
  }
  marca.textContent = texto;
  marca.style.display = texto ? '' : 'none';
}

// Saldo negativo = a favor del cliente
function textoSaldo(n) { return Number(n) < -0.004 ? 'a favor ' + dinero(Math.abs(n)) : dinero(Math.max(0, Number(n))); }

const FORMAS_PAGO = { EFECTIVO: 'Efectivo', YAPPY: 'Yappy', TRANSFERENCIA: 'Transferencia', TARJETA: 'Tarjeta', CHEQUE: 'Cheque', CREDITO: 'Crédito', SALDO_FAVOR: 'Saldo a favor', DEVOLUCION: 'Devolución de producto', 'SALDO INICIAL': 'Saldo a favor inicial', 'PAGO GUARDADO': 'Pago guardado (trabajo)' };
const SIN_DINERO = ['DEVOLUCION', 'SALDO INICIAL', 'PAGO GUARDADO'];
function nombreForma(f) { return FORMAS_PAGO[f] || f; }

function verCliente(c) {
  clienteVisto = c.id;
  limiteVisto = c.limite;
  if (c.id in saldosNuevos) { c.saldo = saldosNuevos[c.id].saldo; c.favor = saldosNuevos[c.id].favor; }
  document.getElementById('det-nombre').textContent = c.nombre;
  document.getElementById('det-codigo').textContent = c.codigo || '—';
  const tel = document.getElementById('det-telefono');
  tel.textContent = c.telefono || '—';
  if (c.telefono) { tel.href = 'tel:' + c.telefono.replace(/[^0-9+]/g, ''); } else { tel.removeAttribute('href'); }
  document.getElementById('det-ruc').textContent = c.ruc || '—';
  document.getElementById('det-email').textContent = c.email || '—';
  ponerSaldoFicha(c.saldo, c.favor);
  const web = document.getElementById('det-web');
  if (web) web.href = '/clientes/' + c.id;
  document.getElementById('det-cobrar').style.display = 'none';
  document.getElementById('det-historial').innerHTML = '<p class="text-xs text-center py-3" style="color:var(--ink-soft)">Cargando…</p>';
  cuadernoDatos = null;
  document.getElementById('det-cuaderno').innerHTML = '';
  document.getElementById('det-abonos').innerHTML = '';
  verPestana('historial');
  abrirSheet('sheet-detalle');
  cargarHistorial(c.id);
}

// Pestañas de la ficha: Historial / Estado de cuenta (cuaderno) / Abonos. Cuaderno y abonos se piden una vez por cliente.
let cuadernoDatos = null;
function verPestana(t) {
  document.querySelectorAll('#chips-det .chip').forEach(function (b) { b.classList.toggle('activo', b.dataset.t === t); });
  document.getElementById('det-historial').style.display = t === 'historial' ? 'flex' : 'none';
  document.getElementById('det-cuaderno').style.display = t === 'cuaderno' ? 'block' : 'none';
  document.getElementById('det-abonos').style.display = t === 'abonos' ? 'flex' : 'none';
  if (t !== 'historial') cargarCuaderno(clienteVisto, t);
}

async function cargarCuaderno(id, t) {
  const caja = document.getElementById(t === 'cuaderno' ? 'det-cuaderno' : 'det-abonos');
  if (!cuadernoDatos || cuadernoDatos.id !== id) {
    caja.innerHTML = '<p class="text-xs text-center py-3" style="color:var(--ink-soft)">Cargando…</p>';
    try {
      const d = await api('/m/api/cliente/' + id + '/cuaderno');
      cuadernoDatos = { id: id, d: d };
    } catch (e) {
      caja.innerHTML = '<p class="text-xs text-center py-3" style="color:var(--red)">' + esc(e.message) + '</p>';
      return;
    }
  }
  if (cuadernoDatos.id !== id) return;
  document.getElementById('det-cuaderno').innerHTML = pintarCuaderno(cuadernoDatos.d.cuaderno);
  document.getElementById('det-abonos').innerHTML = pintarAbonos(cuadernoDatos.d.abonos, cuadernoDatos.d.anulados || []);
}

function enlaceVenta(texto, ver, ventaId) {
  return ver ? '<a href="/m/ventas?venta=' + Number(ventaId) + '" style="color:var(--navy); font-weight:600">' + esc(texto) + '</a>' : '<b>' + esc(texto) + '</b>';
}

function pintarCuaderno(c) {
  if (!c.filas.length) return '<p class="text-xs text-center py-3" style="color:var(--ink-soft)">Sin movimientos todavía.</p>';
  const aFavor = c.saldo < -0.004;
  let h = '<div class="card !p-3 mb-2 flex items-center justify-between"><span class="text-xs" style="color:var(--ink-soft)">' + (aFavor ? 'Saldo a favor' : 'Saldo pendiente') + '</span><span class="font-mono text-xl font-semibold" style="color:' + (c.saldo > 0.004 ? 'var(--orange)' : 'var(--green)') + '">' + dinero(Math.abs(c.saldo)) + '</span></div>';
  if (Math.abs(c.diferencia) > 0.004) {
    h += '<p class="text-xs mb-2" style="color:var(--red)">Ojo: el saldo del cliente es ' + textoSaldo(c.saldo_cliente) + ' y el cuaderno suma ' + textoSaldo(c.saldo) + ' (diferencia ' + dinero(Math.abs(c.diferencia)) + ').</p>';
  }
  c.filas.forEach(function (f) {
    const abono = f.abono > 0;
    let items = '';
    (f.items || []).forEach(function (i) { items += '<p class="text-[11px]" style="color:var(--ink-soft)">• ' + esc(i.cantidad + ' ' + (i.unidad || '') + ' ' + i.nombre) + ' · ' + dinero(i.importe) + '</p>'; });
    h += '<div class="card !p-3 mb-2">' +
      '<div class="flex items-start justify-between gap-2"><div class="min-w-0">' +
      '<p class="text-sm font-medium">' + esc(f.concepto) + ' ' + enlaceVenta(f.numero, f.ver, f.venta_id) + '</p>' +
      '<p class="text-xs" style="color:var(--ink-soft)">' + fechaCorta(f.fecha) + (f.tienda ? ' · ' + esc(f.tienda) : '') + '</p></div>' +
      '<div class="text-right flex-shrink-0"><p class="font-mono text-sm font-semibold" style="color:' + (abono ? 'var(--green)' : 'inherit') + '">' + (abono ? '−' + dinero(f.abono) : '+' + dinero(f.cargo)) + '</p>' +
      '<p class="text-[11px]" style="color:' + (f.saldo < -0.004 ? 'var(--green)' : 'var(--ink-soft)') + '">Saldo ' + textoSaldo(f.saldo) + '</p></div></div>' +
      (f.detalle ? '<p class="text-[11px] mt-1" style="color:var(--ink-soft)">' + esc(f.detalle) + '</p>' : '') + items + '</div>';
  });
  h += '<div class="card !p-3 flex items-center justify-between font-semibold"' + (aFavor ? ' style="color:var(--green)"' : '') + '><span class="text-sm">' + (aFavor ? 'A favor del cliente' : 'Total a pagar') + '</span><span class="font-mono text-lg">' + dinero(Math.abs(c.saldo)) + '</span></div>';
  return h;
}

function pintarAbonos(lista, anulados) {
  if (!lista.length && !anulados.length) return '<p class="text-xs text-center py-3" style="color:var(--ink-soft)">Este cliente no ha hecho abonos.</p>';
  let total = 0, cuantos = 0, h = '';
  lista.forEach(function (a) {
    // Devolución y saldo inicial no son dinero recibido: no suman como abonos
    if (SIN_DINERO.indexOf(a.forma_pago) === -1) { total += Number(a.monto); cuantos++; }
    let apl = '', suma = 0;
    a.aplicado.forEach(function (x) {
      suma += Number(x.monto);
      const esSaldo = x.saldo_id && !x.venta_id;
      apl += '<p class="text-xs">' + enlaceVenta(esSaldo ? (x.saldo_numero || 'SA') : (x.numero_factura || 'Factura'), x.ver, x.venta_id) + ' <span style="color:var(--ink-soft)">' + dinero(x.monto) + (Number(x.de_favor) ? ' (con saldo a favor)' : '') + '</span></p>';
    });
    const aFavor = Number(a.a_favor) || 0, favorDevuelto = Number(a.favor_devuelto) || 0;
    if (aFavor > 0.004) apl += '<p class="text-xs font-semibold" style="color:var(--green)">Queda a favor ' + dinero(aFavor) + '</p>';
    if (favorDevuelto > 0.004) apl += '<p class="text-xs font-semibold" style="color:var(--orange)">Saldo a favor devuelto ' + dinero(favorDevuelto) + '</p>';
    const resto = Math.round((Number(a.monto) - suma - aFavor - favorDevuelto) * 100) / 100;
    if (resto > 0.004) apl += '<p class="text-xs font-semibold" style="color:var(--orange)">Devuelto al cliente ' + dinero(resto) + '</p>';
    const foto = a.foto ? ' <a href="/m/api/cobro/' + Number(a.cobro_id) + '/comprobante?v=' + encodeURIComponent(a.foto) + '" target="_blank" rel="noopener">📎</a>' : '';
    h += '<div class="card !p-3">' +
      '<div class="flex items-start justify-between gap-2"><div><p class="text-sm font-medium">' + esc(a.numero) + foto + '</p>' +
      '<p class="text-xs" style="color:var(--ink-soft)">' + fechaCorta(a.fecha) + ' · ' + esc(nombreForma(a.forma_pago)) + (a.referencia ? ' · ' + esc(a.referencia) : '') + '</p></div>' +
      '<p class="font-mono text-sm font-semibold" style="color:var(--green)">' + dinero(a.monto) + '</p></div>' +
      (apl ? '<div class="mt-1">' + apl + '</div>' : '') +
      '<p class="text-[11px] mt-1" style="color:var(--ink-soft)">' + esc(a.tienda || '') + (a.registro ? ' · ' + esc(a.registro) : '') + '</p>' +
      (a.anular ? '<button type="button" class="block ml-auto text-xs font-semibold mt-1 px-2 py-1" style="color:var(--red)" onclick="abrirAnular(' + Number(a.cobro_id) + ')">Anular</button>' : '') +
      '</div>';
  });
  if (cuantos) h += '<div class="card !p-3 flex items-center justify-between font-semibold"><span class="text-sm">Total abonado (' + cuantos + ')</span><span class="font-mono" style="color:var(--green)">' + dinero(total) + '</span></div>';
  // Anulados: solo constancia, no suman ni cuentan
  if (anulados.length) h += '<p class="text-[11px] uppercase font-bold mt-2" style="color:var(--ink-soft)">Abonos anulados</p>';
  anulados.forEach(function (a) {
    h += '<div class="card !p-3 opacity-60" style="color:var(--ink-soft)">' +
      '<div class="flex items-start justify-between gap-2" style="text-decoration:line-through"><div><p class="text-sm font-medium">' + esc(a.numero) + '</p>' +
      '<p class="text-xs">' + fechaCorta(a.fecha) + ' · ' + esc(nombreForma(a.forma_pago)) + (a.referencia ? ' · ' + esc(a.referencia) : '') + '</p></div>' +
      '<p class="font-mono text-sm font-semibold">' + dinero(a.monto) + '</p></div>' +
      '<p class="text-[11px] mt-1">Anulado ' + fechaCorta(a.anulado_en) + ' por ' + esc(a.anulo || '—') + ': ' + esc(a.motivo) + '</p></div>';
  });
  return h;
}

// Anular abono (solo gerente; el botón sale cuando el servidor manda "anular")
let abonoPorAnular = null;
function abrirAnular(cobroId) {
  const abono = ((cuadernoDatos && cuadernoDatos.d.abonos) || []).find(function (a) { return Number(a.cobro_id) === cobroId; });
  if (!abono || !abono.anular) return;
  const a = abonoPorAnular = abono.anular;
  const $ = function (id) { return document.getElementById(id); };
  $('an-numero').textContent = a.numero;
  $('an-monto').textContent = dinero(a.monto);
  $('an-forma').textContent = nombreForma(a.forma);
  const favor = Number(a.a_favor) || 0, debe = Number(a.deuda) || 0, no = !!a.motivo;
  $('an-aplicado').innerHTML = a.aplicado.map(function (x) { return '<p>' + esc(x.numero) + ' — ' + dinero(x.monto) + (x.de_favor ? ' (con saldo a favor)' : '') + '</p>'; }).join('')
    + (favor > 0 ? '<p>Saldo a favor — ' + dinero(favor) + '</p>' : '');
  $('an-efecto').textContent = no ? '' : [debe > 0 ? 'El cliente volverá a deber ' + dinero(debe) + '.' : '', favor > 0 ? 'Se quitan ' + dinero(favor) + ' de su saldo a favor.' : ''].join(' ').trim();
  $('an-efectivo').style.display = a.forma === 'EFECTIVO' && !no ? 'block' : 'none';
  $('an-parcial').textContent = no ? 'No se puede anular: ' + a.motivo : '';
  $('an-parcial').style.display = no ? 'block' : 'none';
  document.querySelectorAll('input[name="an-motivo"]').forEach(function (r) { r.checked = false; });
  $('an-otro').value = '';
  motivoAnular();
  $('an-boton').disabled = no;
  $('an-boton').style.opacity = no ? .4 : 1;
  $('an-boton').textContent = 'Anular abono';
  abrirSheet('sheet-anular');
}

function motivoAnular() {
  const elegido = document.querySelector('input[name="an-motivo"]:checked');
  document.getElementById('an-otro').style.display = elegido && elegido.value === 'Otro' ? 'block' : 'none';
}

let anulando = false;
async function guardarAnulacion() {
  if (anulando || !abonoPorAnular) return;
  const elegido = document.querySelector('input[name="an-motivo"]:checked');
  const otro = document.getElementById('an-otro').value.trim();
  const motivo = elegido ? elegido.value : '';
  if (!motivo || (motivo === 'Otro' && otro.length < 3)) { toast('Elige o escribe el motivo.', 'error'); return; }
  const boton = document.getElementById('an-boton');
  const cliente = clienteVisto;
  anulando = true;
  boton.disabled = true;
  boton.textContent = 'Anulando…';
  try {
    const r = await api('/m/api/cobro/' + Number(abonoPorAnular.id) + '/anular', { method: 'POST', body: { motivo: motivo, motivo_otro: otro } });
    toast(r.mensaje);
    cerrarSheet('sheet-anular');
    actualizarSaldo(cliente);
  } catch (e) {
    toast(e.message, 'error');
    boton.disabled = false;
    boton.textContent = 'Anular abono';
  }
  anulando = false;
}

// Tras anular o devolver: ficha (saldo, favor, historial, abonos) y la tarjeta de la lista
function actualizarSaldo(id) {
  cuadernoDatos = null;
  cargarHistorial(id); // trae saldo y favor al día
  if (clienteVisto === id) cargarCuaderno(id, 'abonos');
}

<?php if (\App\Libraries\Auth::can('cobros.anular')): ?>
// Devolver saldo a favor (todo o parte)
function abrirDevolverFavor() {
  document.getElementById('df-info').textContent = document.getElementById('det-nombre').textContent + ' tiene ' + dinero(favorVisto) + ' a favor.';
  document.getElementById('df-monto').value = favorVisto.toFixed(2);
  document.getElementById('df-forma').value = 'EFECTIVO';
  document.getElementById('df-motivo').value = '';
  abrirSheet('sheet-devfavor');
}

let devolviendo = false;
async function guardarDevolverFavor() {
  if (devolviendo) return;
  const monto = Math.round((parseFloat(document.getElementById('df-monto').value) || 0) * 100) / 100;
  const motivo = document.getElementById('df-motivo').value.trim();
  if (monto <= 0 || monto > favorVisto + 0.004) { toast('Escribe un monto entre 0 y ' + dinero(favorVisto) + '.', 'error'); return; }
  if (motivo.length < 3) { toast('Escribe el motivo.', 'error'); return; }
  const boton = document.getElementById('df-boton');
  const cliente = clienteVisto;
  devolviendo = true;
  boton.disabled = true;
  try {
    const r = await api('/m/api/cliente/' + cliente + '/devolver-favor', { method: 'POST', body: { monto: monto, forma_pago: document.getElementById('df-forma').value, motivo: motivo } });
    toast(r.mensaje);
    cerrarSheet('sheet-devfavor');
    actualizarSaldo(cliente);
  } catch (e) { toast(e.message, 'error'); }
  boton.disabled = false;
  devolviendo = false;
}
<?php endif; ?>

function fechaCorta(f) {
  const p = String(f || '').substr(0, 10).split('-');
  return p.length === 3 ? p[2] + '/' + p[1] + '/' + p[0].substr(2) : '';
}

async function cargarHistorial(id) {
  const caja = document.getElementById('det-historial');
  try {
    const d = await api('/m/api/cliente/' + id + '/historial');
    ponerSaldos(id, Number(d.saldo), Number(d.favor) || 0);
    if (clienteVisto !== id) return; // mientras cargaba se abrió otro cliente
    const cobrar = document.getElementById('det-cobrar');
    if (d.puedeCobrar) {
      cobrar.href = '/m/cobrar?cliente=' + id;
      cobrar.style.display = 'block';
    }
    caja.innerHTML = d.movimientos.map(filaHistorial).join('') ||
      '<p class="text-xs text-center py-3" style="color:var(--ink-soft)">Sin movimientos todavía.</p>';
  } catch (e) {
    caja.innerHTML = '<p class="text-xs text-center py-3" style="color:var(--red)">' + esc(e.message) + '</p>';
  }
}

function etiqueta(texto, fondo, color) {
  return '<span class="text-[10px] font-semibold px-1.5 py-0.5 rounded" style="background:' + fondo + '; color:' + color + '">' + esc(texto) + '</span>';
}

function filaHistorial(m) {
  let icono, titulo, detalle, monto, estado = '', anulada = m.estado === 'anulada';
  if (m.tipo === 'abono') {
    icono = '💵';
    titulo = (SIN_DINERO.indexOf(m.forma) === -1 ? 'Abono ' : nombreForma(m.forma) + ' ') + m.numero;
    detalle = nombreForma(m.forma) + (m.aplicado ? ' · a ' + m.aplicado : '') + (Number(m.a_favor) > 0 ? ' · a favor ' + dinero(m.a_favor) : '') + (m.referencia ? ' · ' + m.referencia : '');
    monto = '<span style="color:var(--green)">−' + dinero(m.monto) + '</span>';
  } else if (m.tipo === 'saldo') {
    icono = '📒';
    titulo = 'Saldo anterior ' + m.numero;
    detalle = m.referencia || 'Deuda de antes del sistema';
    monto = dinero(m.monto);
  } else {
    icono = '🧾';
    titulo = 'Compra ' + m.numero;
    detalle = m.tienda || '';
    monto = dinero(m.monto);
    if (!anulada && m.credito <= 0) estado = etiqueta('Contado', 'var(--navy-light)', 'var(--navy)');
  }
  if (anulada) {
    estado = etiqueta('Anulada', '#eee', '#888');
  } else if (m.tipo !== 'abono' && m.falta > 0) {
    estado = etiqueta('Debe ' + dinero(m.falta), 'var(--orange-light)', 'var(--orange)');
  } else if (m.tipo !== 'abono' && (m.estado === 'pagada' && (m.tipo === 'saldo' || m.credito > 0))) {
    estado = etiqueta('Pagada', 'var(--green-light)', 'var(--green)');
  }
  // Abono con foto del comprobante: al tocarlo se abre la foto
  if (m.tipo === 'abono' && m.foto) estado = etiqueta('📎 comprobante', 'var(--navy-light)', 'var(--navy)');
  const abrir = m.tipo === 'venta' && m.ver ? ' onclick="location.href=\'/m/ventas?venta=' + Number(m.id) + '\'" style="cursor:pointer"'
    : (m.tipo === 'abono' && m.foto ? ' onclick="window.open(\'/m/api/cobro/' + Number(m.id) + '/comprobante?v=' + esc(m.foto) + '\', \'_blank\')" style="cursor:pointer"' : '');
  return '<div class="card !p-3 flex items-center gap-3' + (anulada ? ' opacity-50' : '') + '"' + abrir + '>' +
    '<div class="text-lg">' + icono + '</div>' +
    '<div class="flex-1 min-w-0"><p class="text-sm font-medium truncate">' + esc(titulo) + '</p>' +
    '<p class="text-xs truncate" style="color:var(--ink-soft)">' + fechaCorta(m.fecha) + (detalle ? ' · ' + esc(detalle) : '') + '</p></div>' +
    '<div class="text-right flex-shrink-0"><p class="font-mono text-sm font-semibold">' + monto + '</p>' + estado + '</div></div>';
}

async function crearCliente(ev) {
  ev.preventDefault();
  const boton = document.getElementById('nc-guardar');
  boton.disabled = true;
  try {
    await api('/ventas/clientes/rapido', {
      method: 'POST',
      body: {
        nombre: document.getElementById('nc-nombre').value.trim(),
        telefono: document.getElementById('nc-telefono').value.trim(),
        ruc: document.getElementById('nc-ruc').value.trim(),
        email: document.getElementById('nc-email').value.trim(),
        limite_credito: (document.getElementById('nc-limite') || {}).value || 0,
        dias_credito: (document.getElementById('nc-dias') || {}).value || 0,
      },
    });
    window.location.reload();
  } catch (e) {
    toast(e.message, 'error');
    boton.disabled = false;
  }
  return false;
}

// Filtro + paginación locales: la lista de clientes ya viene completa del servidor
const POR_PAGINA = 15;
let paginaCli = 1;
let filtroCli = 'todos';
const sinAcentos = function (s) { return String(s).toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, ''); };
const tarjetasCli = Array.prototype.slice.call(document.querySelectorAll('.cliente-card'));
tarjetasCli.forEach(function (c) { c.dataset.busqueda = sinAcentos(c.dataset.busqueda); });

function ponerFiltroCli(f) {
  filtroCli = f;
  document.querySelectorAll('#chips-clientes .chip').forEach(function (b) { b.classList.toggle('activo', b.dataset.f === f); });
  paginaCli = 1;
  pintarClientes(true);
}

function irPaginaCli(n) {
  paginaCli = n;
  pintarClientes(true);
}

function pintarClientes(subir) {
  const q = sinAcentos(document.getElementById('input-busqueda').value.trim());
  const coinciden = tarjetasCli.filter(function (c) {
    if (q && c.dataset.busqueda.indexOf(q) === -1) return false;
    if (filtroCli === 'saldo' && !(parseFloat(c.dataset.saldo) > 0)) return false;
    if (filtroCli === 'excedidos' && c.dataset.excedido !== '1') return false;
    return true;
  });
  const paginas = Math.max(1, Math.ceil(coinciden.length / POR_PAGINA));
  paginaCli = Math.min(Math.max(1, paginaCli), paginas);
  const desde = (paginaCli - 1) * POR_PAGINA;
  tarjetasCli.forEach(function (c) { c.style.display = 'none'; });
  coinciden.slice(desde, desde + POR_PAGINA).forEach(function (c) { c.style.display = 'flex'; });

  document.getElementById('msg-sin-busqueda').style.display = coinciden.length === 0 && tarjetasCli.length ? 'block' : 'none';
  const barra = document.getElementById('paginacion');
  barra.style.display = coinciden.length > POR_PAGINA ? 'flex' : 'none';
  document.getElementById('pag-texto').textContent = 'Página ' + paginaCli + ' de ' + paginas;
  document.getElementById('pag-rango').textContent = (desde + 1) + '–' + Math.min(desde + POR_PAGINA, coinciden.length) + ' de ' + coinciden.length;
  const ant = document.getElementById('pag-ant'), sig = document.getElementById('pag-sig');
  ant.disabled = paginaCli <= 1; ant.style.opacity = ant.disabled ? .4 : 1;
  sig.disabled = paginaCli >= paginas; sig.style.opacity = sig.disabled ? .4 : 1;
  if (subir) window.scrollTo({ top: 0, behavior: 'smooth' });
}

document.getElementById('input-busqueda').addEventListener('input', function () { paginaCli = 1; pintarClientes(false); });
pintarClientes(false);
</script>
<?php $this->endSection(); ?>
