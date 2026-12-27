<?php
$this->extend('layouts/movil');
$total = array_sum(array_map(fn ($c) => (float) $c['saldo_pendiente'], $cuentas));
$cobradoHoy = array_sum(array_map(fn ($c) => (float) $c['total'], $cobrosHoy));
// Depósito: cualquier cliente activo (los inactivos con favor solo salen en el bloque de saldo a favor)
$clientesDep = array_values(array_map(fn ($c) => [
    'id'     => (int) $c['cliente_id'],
    'nombre' => $c['nombre'],
    'codigo' => (string) $c['codigo'],
    'buscar' => $c['nombre'] . ' ' . $c['codigo'] . ' ' . $c['ruc'] . ' ' . $c['telefono'],
    'favor'  => (float) $c['favor'],
    'saldo'  => (float) $c['saldo_pendiente'],
], array_filter($clientes, fn ($c) => $c['estado'] === 'activo')));
?>
<?php $this->section('content'); ?>

<div class="grid grid-cols-2 gap-3 mb-3">
  <div class="stat-card stat-amber">
    <p class="text-xs text-white/80">Por cobrar</p>
    <p class="font-mono text-xl font-semibold"><?= '$' . number_format($total, 2) ?></p>
    <p class="text-[11px] text-white/80 mt-1"><?= count($cuentas) ?> cliente<?= count($cuentas) === 1 ? '' : 's' ?></p>
  </div>
  <div class="stat-card stat-teal">
    <p class="text-xs text-white/80">Cobrado hoy</p>
    <p class="font-mono text-xl font-semibold"><?= '$' . number_format($cobradoHoy, 2) ?></p>
    <p class="text-[11px] text-white/80 mt-1 truncate"><?= $cobrosHoy ? esc(implode(' · ', array_map(fn ($c) => ucfirst(strtolower($c['forma_pago'])) . ' $' . number_format((float) $c['total'], 0), $cobrosHoy))) : 'Sin cobros aún' ?></p>
  </div>
</div>

<?php if ($puedeCobrar): ?>
<button type="button" onclick="abrirDeposito()" class="block w-full py-3 rounded-xl font-semibold text-center text-white mb-3" style="background:var(--navy)">💰 Registrar depósito</button>
<?php endif; ?>

<?php if ($conFavor): ?>
<details class="card !p-3 mb-3">
  <summary class="flex items-center justify-between gap-2 text-sm font-semibold cursor-pointer">
    <span>Clientes con saldo a favor · <?= count($conFavor) ?></span>
    <span class="font-mono" style="color:var(--green)"><?= '$' . number_format((float) $totalFavor, 2) ?></span>
  </summary>
  <div class="flex flex-col mt-2" style="max-height:40vh; overflow-y:auto">
    <?php foreach ($conFavor as $c): $activo = $c['estado'] === 'activo'; ?>
      <button type="button" <?= $puedeCobrar && $activo ? 'onclick="abrirCobro(' . (int) $c['cliente_id'] . ')"' : 'disabled' ?> class="flex items-center justify-between gap-3 text-left text-sm py-2 border-t" style="border-color:var(--line)">
        <span class="truncate"><?= esc($c['nombre']) ?><?php if (!$activo): ?> <span class="text-[10px] px-1.5 py-0.5 rounded" style="background:var(--line); color:var(--ink-soft)">inactivo</span><?php endif; ?></span>
        <span class="font-mono font-semibold flex-shrink-0" style="color:var(--green)"><?= '$' . number_format((float) $c['favor'], 2) ?></span>
      </button>
    <?php endforeach; ?>
  </div>
</details>
<?php endif; ?>

<!-- Buscar cliente -->
<div class="mb-2 flex items-center gap-2 bg-white rounded-xl border px-3 py-2" style="border-color:var(--line)">
  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6B7794" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg>
  <input type="search" id="buscar" class="flex-1 text-sm outline-none bg-transparent" placeholder="Buscar cliente o teléfono" autocomplete="off" oninput="filtrar()">
</div>
<div class="flex gap-2 mb-3 text-xs">
  <button type="button" class="chip-filtro px-3 py-1.5 rounded-full font-semibold" data-f="todos" onclick="ponerFiltro('todos')">Todos</button>
  <button type="button" class="chip-filtro px-3 py-1.5 rounded-full font-semibold" data-f="excedidos" onclick="ponerFiltro('excedidos')">Excedidos</button>
  <button type="button" class="chip-filtro px-3 py-1.5 rounded-full font-semibold" data-f="az" onclick="ponerFiltro('az')">A → Z</button>
</div>

<p class="text-sm text-center mt-6" id="sin-resultados" style="color:var(--ink-soft); display:none">Ningún cliente coincide.</p>
<div class="flex flex-col gap-2 pb-4" id="lista">
  <?php if (empty($cuentas)): ?><p class="text-sm text-center mt-6" style="color:var(--ink-soft)">Sin saldos pendientes 🎉</p><?php endif; ?>
  <?php foreach ($cuentas as $c):
    $saldo = (float) $c['saldo_pendiente']; $limite = (float) $c['limite_credito'];
    $tel = preg_replace('/[^0-9+]/', '', (string) $c['telefono']);
    $buscar = mb_strtolower($c['nombre'] . ' ' . $c['telefono'], 'UTF-8'); ?>
    <div class="card !p-3 cliente-card" data-buscar="<?= esc($buscar) ?>" data-nombre="<?= esc(mb_strtolower($c['nombre'], 'UTF-8')) ?>"
         data-saldo="<?= $saldo ?>" data-excedido="<?= $saldo > $limite ? 1 : 0 ?>">
      <div class="flex items-center justify-between gap-3">
        <div class="min-w-0">
          <p class="text-sm font-medium truncate"><?= esc($c['nombre']) ?></p>
          <p class="text-xs" style="color:var(--ink-soft)">
            <?= $c['ultima'] ? 'Último crédito ' . date('d/m', strtotime($c['ultima'])) : 'Sin crédito reciente' ?>
            · <?= $limite > 0 ? 'límite $' . number_format($limite, 0) . ($saldo > $limite ? ' <b style="color:var(--red)">excedido</b>' : '') : '<b style="color:var(--red)">sin límite</b>' ?>
          </p>
        </div>
        <p class="font-mono text-base font-semibold flex-shrink-0" style="color:var(--orange)"><?= '$' . number_format($saldo, 2) ?></p>
      </div>
      <div class="flex gap-2 mt-3">
        <?php if ($puedeCobrar): ?>
          <button type="button" onclick="abrirCobro(<?= (int) $c['cliente_id'] ?>)" class="flex-[2] text-center text-sm py-2 rounded-lg font-semibold text-white" style="background:var(--teal)">💵 Cobrar</button>
        <?php endif; ?>
        <?php if ($tel): ?>
          <a href="tel:<?= esc($tel) ?>" class="flex-1 text-center text-xs py-2 rounded-lg font-medium" style="background:var(--navy-light); color:var(--navy)">📞</a>
        <?php endif; ?>
        <button type="button" onclick="enviarEstadoCuenta(<?= (int) $c['cliente_id'] ?>)" class="flex-1 text-center text-xs py-2 rounded-lg font-semibold" style="background:#25D366; color:white" title="Enviar estado de cuenta por WhatsApp">💬 Estado</button>
      </div>
    </div>
  <?php endforeach; ?>
</div>

<!-- Sheet: elegir cliente para un depósito -->
<div id="sheet-deposito" class="sheet" style="transform:translateY(110%)">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-3">
    <h2 class="font-head text-lg font-semibold">¿Quién deposita?</h2>
    <button type="button" onclick="cerrarSheet('sheet-deposito')" class="w-8 h-8 rounded-full flex items-center justify-center" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <input type="search" id="dep-buscar" class="field-input mb-2" style="font-family:'Inter'" placeholder="Nombre, código, RUC o teléfono" autocomplete="off" oninput="pintarDeposito()">
  <div id="dep-lista" class="flex flex-col gap-1.5" style="max-height:52vh; overflow-y:auto"></div>
</div>

<!-- Sheet: cobro en 3 pasos -->
<div id="sheet-cobro" class="sheet" style="transform:translateY(110%); max-height:94vh; overflow-y:auto">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-1">
    <h2 class="font-head text-lg font-semibold" id="cb-nombre">Cobro</h2>
    <button type="button" onclick="cerrarSheet('sheet-cobro')" class="w-8 h-8 rounded-full flex items-center justify-center" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <p class="text-sm mb-1" style="color:var(--ink-soft)" id="cb-debe">Debe <span class="font-mono font-semibold" style="color:var(--orange)" id="cb-saldo"></span></p>
  <p class="text-sm mb-1 font-semibold" style="color:var(--ink)" id="cb-cliente"></p>
  <p class="text-sm mb-2 font-semibold" style="color:var(--green)" id="cb-favor"></p>

  <div id="cb-paso1">
    <p class="field-label">1 · ¿Qué paga?</p>
    <div id="cb-facturas" class="flex flex-col gap-1.5 mb-3" style="max-height:28vh; overflow-y:auto"></div>
  </div>

  <p class="field-label" id="cb-label-monto">2 · ¿Cuánto paga?</p>
  <div class="flex gap-2 mb-1">
    <input type="number" inputmode="decimal" step="0.01" min="0" id="cb-monto" class="field-input text-lg" placeholder="0.00" oninput="resumenCobro()">
    <button type="button" id="cb-todo" onclick="document.getElementById('cb-monto').value = tope().toFixed(2); resumenCobro()" class="px-4 rounded-xl text-sm font-semibold flex-shrink-0" style="background:var(--navy-light); color:var(--navy)">Todo</button>
  </div>
  <p class="text-xs mb-3" id="cb-queda" style="color:var(--ink-soft)">&nbsp;</p>

  <p class="field-label" id="cb-label-forma">3 · ¿Cómo paga?</p>
  <div class="grid grid-cols-3 gap-2 mb-3">
    <button type="button" class="chip-pago chip-cb activo" data-forma="EFECTIVO" onclick="elegirFormaCobro('EFECTIVO')">💵 Efectivo</button>
    <button type="button" class="chip-pago chip-cb" data-forma="YAPPY" onclick="elegirFormaCobro('YAPPY')">📱 Yappy</button>
    <button type="button" class="chip-pago chip-cb" data-forma="TRANSFERENCIA" onclick="elegirFormaCobro('TRANSFERENCIA')">🏦 Transf.</button>
    <button type="button" class="chip-pago chip-cb" data-forma="TARJETA" onclick="elegirFormaCobro('TARJETA')">💳 Tarjeta</button>
    <button type="button" class="chip-pago chip-cb" data-forma="CHEQUE" onclick="elegirFormaCobro('CHEQUE')">🧾 Cheque</button>
  </div>
  <input id="cb-ref" class="field-input mb-3" style="font-family:'Inter'; display:none" placeholder="Referencia / nº de comprobante (opcional)">
  <!-- Foto del comprobante: obligatoria con Yappy / transferencia / cheque; opcional con tarjeta (voucher) -->
  <div id="cb-foto-bloque" class="rounded-xl p-3 mb-4" style="display:none; border:1.5px solid var(--line)">
    <p class="text-sm font-semibold mb-2">Foto del comprobante <span id="cb-foto-req" style="color:var(--red)">* obligatoria</span><span id="cb-foto-opc" style="color:var(--ink-soft); font-weight:400">(voucher, opcional)</span></p>
    <div class="flex gap-2">
      <label class="flex-1 text-center py-2.5 rounded-xl text-sm font-medium cursor-pointer" style="background:var(--navy-light); color:var(--navy)">📷 Tomar foto
        <input type="file" accept="image/*" capture="environment" class="hidden" onchange="elegirFotoCobro(this)">
      </label>
      <label class="flex-1 text-center py-2.5 rounded-xl text-sm font-medium cursor-pointer" style="background:var(--navy-light); color:var(--navy)">🖼️ Galería
        <input type="file" accept="image/*" class="hidden" onchange="elegirFotoCobro(this)">
      </label>
    </div>
    <div id="cb-foto-previa" class="mt-2 items-center gap-2" style="display:none">
      <img id="cb-foto-img" alt="Comprobante" class="w-16 h-16 rounded-lg object-cover border" style="border-color:var(--line)">
      <span class="text-xs flex-1" style="color:var(--green)">✓ Foto lista</span>
      <button type="button" onclick="quitarFotoCobro()" class="text-xs font-semibold px-2 py-1 rounded-lg" style="color:var(--red)">Quitar</button>
    </div>
  </div>
  <button type="button" id="btn-cobro" onclick="confirmarCobro()" class="btn-primario" style="background:var(--teal)">Cobrar</button>
</div>

<!-- Sheet: recibo -->
<div id="sheet-recibo" class="sheet text-center" style="transform:translateY(110%)">
  <div class="sheet-handle"></div>
  <div class="w-16 h-16 rounded-full mx-auto mb-3 flex items-center justify-center text-3xl" style="background:var(--green-light)">✓</div>
  <h2 class="font-head text-lg font-semibold" id="rc-titulo">Cobro registrado</h2>
  <p class="text-sm mb-4" style="color:var(--ink-soft)">Recibo <span id="rc-numero" class="font-mono"></span></p>
  <div class="card text-left mb-4">
    <div class="flex justify-between text-sm mb-1"><span>Cobrado</span><span class="font-mono font-semibold" id="rc-monto"></span></div>
    <div class="flex justify-between text-sm mb-2" id="rc-saldo-fila"><span>Queda debiendo</span><span class="font-mono font-semibold" id="rc-saldo"></span></div>
    <div class="flex justify-between text-sm mb-2" id="rc-favor-fila" style="display:none; color:var(--green)"><span>Queda a favor</span><span class="font-mono font-semibold" id="rc-favor"></span></div>
    <p class="text-xs" id="rc-aplicado" style="color:var(--ink-soft)"></p>
  </div>
  <button type="button" onclick="location.href = location.pathname" class="btn-primario">Listo</button>
</div>

<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script src="/assets/js/foto-producto.js?v=1"></script>
<script>
// Estado de cuenta por WhatsApp (mismo texto que la web)
async function enviarEstadoCuenta(id) {
  try {
    const d = await api('/m/api/cliente/' + id + '/estado-cuenta');
    if (!d.telefono) toast('El cliente no tiene teléfono: elige el contacto en WhatsApp.');
    location.href = d.url;
  } catch (e) { toast(e.message, 'error'); }
}

const CLIENTES_DEP = <?= json_encode($clientesDep, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
let nombreCobro = '';
let clienteCobro = null, facturasCobro = [], facturaElegida = null, formaCobro = 'EFECTIVO', filtroActual = 'todos', fotoCobro = null;
const FORMAS_CON_FOTO = ['YAPPY', 'TRANSFERENCIA', 'CHEQUE'];

async function elegirFotoCobro(input) {
  const f = input.files && input.files[0];
  input.value = '';
  if (!f) return;
  try { fotoCobro = window.FotoProducto ? await FotoProducto.reducir(f) : f; } catch (e) { fotoCobro = f; }
  document.getElementById('cb-foto-img').src = URL.createObjectURL(fotoCobro);
  document.getElementById('cb-foto-previa').style.display = 'flex';
  resumenCobro();
}
function quitarFotoCobro() {
  fotoCobro = null;
  document.getElementById('cb-foto-previa').style.display = 'none';
  document.getElementById('cb-foto-img').removeAttribute('src');
  resumenCobro();
}
const sinAcento = function (s) { return String(s || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase(); };

// ── Lista: buscar y filtrar ──
function ponerFiltro(f) { filtroActual = f; filtrar(); }
function filtrar() {
  const q = sinAcento(document.getElementById('buscar').value.trim());
  const cards = Array.prototype.slice.call(document.querySelectorAll('.cliente-card'));
  let visibles = 0;
  cards.forEach(function (c) {
    const ok = (!q || sinAcento(c.dataset.buscar).indexOf(q) !== -1) && (filtroActual !== 'excedidos' || c.dataset.excedido === '1');
    c.style.display = ok ? '' : 'none';
    if (ok) visibles++;
  });
  cards.sort(function (a, b) { return filtroActual === 'az' ? a.dataset.nombre.localeCompare(b.dataset.nombre) : Number(b.dataset.saldo) - Number(a.dataset.saldo); })
       .forEach(function (c) { document.getElementById('lista').appendChild(c); });
  document.querySelectorAll('.chip-filtro').forEach(function (b) {
    const activo = b.dataset.f === filtroActual;
    b.style.background = activo ? 'var(--navy)' : '#fff';
    b.style.color = activo ? '#fff' : 'var(--ink)';
    b.style.border = '1px solid var(--line)';
  });
  document.getElementById('sin-resultados').style.display = cards.length && !visibles ? 'block' : 'none';
}
filtrar();

// ── Depósito: elegir cualquier cliente activo ──
function abrirDeposito() {
  document.getElementById('dep-buscar').value = '';
  pintarDeposito();
  abrirSheet('sheet-deposito');
}
function pintarDeposito() {
  const q = sinAcento(document.getElementById('dep-buscar').value.trim());
  const hallados = CLIENTES_DEP.filter(function (c) { return !q || sinAcento(c.buscar).indexOf(q) !== -1; });
  document.getElementById('dep-lista').innerHTML = hallados.slice(0, 40).map(function (c) {
    const dato = c.saldo > 0 ? '<span style="color:var(--orange)">Debe ' + dinero(c.saldo) + '</span>'
      : (c.favor > 0 ? '<span style="color:var(--green)">A favor ' + dinero(c.favor) + '</span>' : '');
    return '<button type="button" onclick="elegirDepositante(' + Number(c.id) + ')" class="card !p-3 flex items-center justify-between gap-3 text-left">' +
      '<span class="min-w-0"><span class="block text-sm font-medium truncate">' + esc(c.nombre) + '</span><span class="block text-xs" style="color:var(--ink-soft)">' + esc(c.codigo) + '</span></span>' +
      '<span class="font-mono text-xs font-semibold flex-shrink-0">' + dato + '</span></button>';
  }).join('') || '<p class="text-sm text-center py-4" style="color:var(--ink-soft)">Ningún cliente coincide.</p>';
}
function elegirDepositante(id) {
  cerrarSheet('sheet-deposito');
  setTimeout(function () { abrirCobro(id); }, 200);
}

// ── Cobro ──
function deuda() { return facturasCobro.reduce(function (s, f) { return s + Number(f.pendiente); }, 0); }
function tope() { return Math.round((facturaElegida ? Number(facturaElegida.pendiente) : deuda()) * 100) / 100; }
function sinDeuda() { return Math.round(deuda() * 100) <= 0; }
// Lo que quedaría a favor: solo con «Abono a la cuenta» (una factura concreta no admite pagar de más)
function sobrante(monto) { return facturaElegida ? 0 : Math.max(0, Math.round((monto - tope()) * 100) / 100); }

function elegirFormaCobro(f) {
  formaCobro = f;
  document.querySelectorAll('.chip-cb').forEach(function (b) { b.classList.toggle('activo', b.dataset.forma === f); });
  document.getElementById('cb-ref').style.display = f === 'EFECTIVO' ? 'none' : '';
  const exige = FORMAS_CON_FOTO.indexOf(f) !== -1;
  document.getElementById('cb-foto-bloque').style.display = f === 'EFECTIVO' ? 'none' : '';
  document.getElementById('cb-foto-req').style.display = exige ? '' : 'none';
  document.getElementById('cb-foto-opc').style.display = exige ? 'none' : '';
  resumenCobro();
}

function pintarFacturas() {
  const fila = function (activa, contenido, accion, deshabilitada) {
    return '<button type="button" ' + (deshabilitada ? 'disabled' : 'onclick="' + accion + '"') + ' class="flex items-center gap-2 text-left text-sm rounded-xl px-3 py-2"' +
      ' style="background:' + (activa ? 'var(--teal-light)' : 'white') + '; border:1.5px solid ' + (activa ? 'var(--teal)' : 'var(--line)') + (deshabilitada ? '; opacity:.6' : '') + '">' +
      '<span style="font-size:16px">' + (activa ? '◉' : '○') + '</span>' + contenido + '</button>';
  };
  let html = fila(facturaElegida === null, '<span class="flex-1"><b>Abono a la cuenta</b><br><span class="text-xs" style="color:var(--ink-soft)">Se aplica a lo más antiguo primero</span></span>', 'elegirFactura(-1)', false);
  html += facturasCobro.map(function (f, i) {
    const parcial = Number(f.abonado) > 0;
    const fecha = String(f.fecha || '').substr(5, 5).split('-').reverse().join('/');
    return fila(facturaElegida === f,
      '<span class="flex-1 min-w-0"><span class="font-mono text-xs">' + esc(f.numero_factura) + '</span><br><span class="text-xs" style="color:var(--ink-soft)">' + esc(fecha) + (parcial ? ' · abonado ' + dinero(f.abonado) : '') + '</span></span>' +
      '<span class="font-mono font-semibold">' + dinero(f.pendiente) + '</span>', 'elegirFactura(' + i + ')', !f.venta_id);
  }).join('');
  document.getElementById('cb-facturas').innerHTML = html;
}

function elegirFactura(i) {
  facturaElegida = i < 0 ? null : facturasCobro[i];
  document.getElementById('cb-monto').value = facturaElegida ? Number(facturaElegida.pendiente).toFixed(2) : '';
  pintarFacturas();
  resumenCobro();
}

function resumenCobro() {
  const m = parseFloat(document.getElementById('cb-monto').value) || 0;
  const q = document.getElementById('cb-queda');
  const boton = document.getElementById('btn-cobro');
  if (facturaElegida && m > tope() + 0.005) { q.textContent = 'Es más de lo que debe (' + dinero(tope()) + '). Usa «Abono a la cuenta» para dejar saldo a favor.'; q.style.color = 'var(--red)'; }
  else if (sobrante(m) > 0) { q.textContent = 'Quedarán ' + dinero(sobrante(m)) + ' a favor del cliente'; q.style.color = 'var(--green)'; }
  else { q.textContent = m > 0 ? 'Quedará debiendo ' + dinero(deuda() - m) : ' '; q.style.color = 'var(--ink-soft)'; }
  const nombres = { EFECTIVO: 'efectivo', YAPPY: 'Yappy', TRANSFERENCIA: 'transferencia', TARJETA: 'tarjeta', CHEQUE: 'cheque' };
  const faltaFoto = FORMAS_CON_FOTO.indexOf(formaCobro) !== -1 && !fotoCobro;
  document.getElementById('cb-foto-bloque').style.borderColor = faltaFoto ? 'var(--orange)' : 'var(--line)';
  const verbo = sinDeuda() ? 'Registrar depósito' : 'Cobrar';
  boton.textContent = faltaFoto ? 'Falta la foto del comprobante' : (m > 0 ? verbo + ' ' + dinero(m) + ' en ' + nombres[formaCobro] : verbo);
  boton.style.opacity = faltaFoto ? '.6' : '';
}

async function abrirCobro(id) {
  try {
    const d = await api('/m/api/cliente/' + id + '/pendientes');
    clienteCobro = id;
    facturasCobro = d.facturas || [];
    facturaElegida = null;
    nombreCobro = d.cliente.nombre;
    const deposito = sinDeuda();
    document.getElementById('cb-nombre').textContent = deposito ? 'Depósito' : nombreCobro;
    document.getElementById('cb-cliente').textContent = deposito ? nombreCobro : '';
    document.getElementById('cb-debe').style.display = deposito ? 'none' : '';
    document.getElementById('cb-paso1').style.display = deposito ? 'none' : '';
    document.getElementById('cb-todo').style.display = deposito ? 'none' : '';
    document.getElementById('cb-label-monto').textContent = deposito ? '1 · ¿Cuánto deposita?' : '2 · ¿Cuánto paga?';
    document.getElementById('cb-label-forma').textContent = deposito ? '2 · ¿Cómo paga?' : '3 · ¿Cómo paga?';
    document.getElementById('cb-favor').textContent = Number(d.favor) > 0 ? 'Tiene ' + dinero(d.favor) + ' a favor' : '';
    document.getElementById('cb-saldo').textContent = dinero(deuda());
    document.getElementById('cb-monto').value = '';
    document.getElementById('cb-ref').value = '';
    quitarFotoCobro();
    pintarFacturas();
    elegirFormaCobro('EFECTIVO');
    abrirSheet('sheet-cobro');
  } catch (e) { toast(e.message, 'error'); }
}

async function confirmarCobro() {
  const monto = parseFloat(document.getElementById('cb-monto').value) || 0;
  if (monto <= 0) { toast('Escribe cuánto paga.', 'error'); return; }
  if (facturaElegida && monto > tope() + 0.005) { toast('Es más de lo que debe (' + dinero(tope()) + '). Usa «Abono a la cuenta» para dejar saldo a favor.', 'error'); return; }
  if (FORMAS_CON_FOTO.indexOf(formaCobro) !== -1 && !fotoCobro) { toast('Toma o elige la foto del comprobante.', 'error'); return; }
  const boton = document.getElementById('btn-cobro');
  boton.disabled = true; boton.textContent = 'Registrando…';
  const eraDeposito = sinDeuda();
  const preguntaFavor = function (favor) { return Dialogo.confirmar('Quedarán ' + dinero(favor) + ' a favor de ' + nombreCobro + '. ¿Correcto?', { ok: 'Sí, registrar', peligro: false }); };
  try {
    // Cobro y foto van juntos: si la foto no llega, el cobro no se registra
    const datos = new FormData();
    datos.append('cliente_id', clienteCobro);
    datos.append('monto', monto);
    datos.append('forma_pago', formaCobro);
    datos.append('referencia', formaCobro === 'EFECTIVO' ? '' : document.getElementById('cb-ref').value.trim());
    if (facturaElegida && facturaElegida.venta_id) datos.append('venta_id', facturaElegida.venta_id);
    if (fotoCobro && formaCobro !== 'EFECTIVO') datos.append('foto', fotoCobro, 'comprobante.jpg');
    const enviar = async function () {
      const resp = await fetch('/m/api/cobro', {
        method: 'POST', credentials: 'same-origin', body: datos,
        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': CSRF_TOKEN },
      });
      const r = await resp.json().catch(function () { return { error: 'La sesión expiró: vuelve a entrar.' }; });
      return { resp: resp, r: r };
    };
    // Paga de más: se pregunta antes de enviar
    if (sobrante(monto) > 0) {
      if (!await preguntaFavor(sobrante(monto))) return;
      datos.set('permitir_favor', '1');
    }
    let { resp, r } = await enviar();
    // Los dos 409 pueden llegar uno tras otro; cada uno se pregunta y se reenvía una sola vez
    while (resp.status === 409) {
      if (r.repetido && !datos.has('confirmar_repetido')) {
        // Abono igual a uno recién registrado: solo se repite si el usuario confirma que es otro pago
        if (!await Dialogo.confirmar(r.error, { ok: 'Es otro pago, registrar', peligro: true })) return;
        datos.set('confirmar_repetido', '1');
      } else if (r.a_favor !== undefined && !datos.has('permitir_favor')) {
        // La deuda cambió desde que se abrió la ventana: el servidor dice cuánto quedaría a favor
        if (!await preguntaFavor(r.a_favor)) return;
        datos.set('permitir_favor', '1');
      } else break;
      ({ resp, r } = await enviar());
    }
    if (!resp.ok) throw new Error(r.error || 'No se pudo registrar el cobro');
    cerrarSheet('sheet-cobro');
    document.getElementById('rc-numero').textContent = r.numero;
    document.getElementById('rc-monto').textContent = dinero(r.monto);
    document.getElementById('rc-titulo').textContent = eraDeposito ? 'Depósito registrado' : 'Cobro registrado';
    document.getElementById('rc-saldo').textContent = dinero(r.saldo);
    document.getElementById('rc-saldo-fila').style.display = eraDeposito && !(Number(r.saldo) > 0) ? 'none' : 'flex';
    document.getElementById('rc-favor').textContent = dinero(r.favor);
    document.getElementById('rc-favor-fila').style.display = Number(r.favor) > 0 ? 'flex' : 'none';
    document.getElementById('rc-aplicado').textContent = r.aplicado.map(function (a) {
      return a.numero_factura + ': ' + dinero(a.monto) + (a.liquidada ? ' (pagada)' : ' (abono)');
    }).join(' · ');
    abrirSheet('sheet-recibo');
  } catch (e) { toast(e.message, 'error'); }
  finally { boton.disabled = false; resumenCobro(); }
}

// /m/cobrar?cliente=ID abre directamente el cobro de ese cliente (botón "Cobrar abono" de Clientes)
(function () {
  const id = parseInt(new URLSearchParams(location.search).get('cliente'), 10);
  if (id > 0) abrirCobro(id);
})();
</script>
<?php $this->endSection(); ?>
