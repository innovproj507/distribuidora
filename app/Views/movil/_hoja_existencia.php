<?php
/**
 * Hoja "Cambiar existencia" (ficha e inventario de la PWA): Hay ahora / Entró / Salió.
 * Se usa con abrirExistencia({id, nombre, existencia, um, unidades:[{nombre,factor}], alGuardar, alCambiar}).
 */
?>
<div id="sheet-movimiento" class="sheet" style="transform:translateY(110%)">
  <div class="sheet-handle"></div>
  <div class="flex items-center justify-between mb-1">
    <h2 class="font-head text-lg font-semibold">Cambiar existencia</h2>
    <button type="button" onclick="cerrarSheet('sheet-movimiento')" class="w-8 h-8 rounded-full flex items-center justify-center" style="background:var(--navy-light); color:var(--navy)">✕</button>
  </div>
  <p class="text-sm mb-4" style="color:var(--ink-soft)">
    <span id="mov-producto-nombre" class="font-medium" style="color:var(--ink)"></span>
    · stock actual: <span id="mov-producto-stock" class="font-mono"></span>
  </p>

  <form onsubmit="return guardarMovimiento(event)">
    <div class="flex gap-2 mb-4">
      <button type="button" id="mov-btn-hay" onclick="elegirTipoMovimiento('hay')" class="flex-1 py-2.5 rounded-xl text-sm font-medium border">Hay ahora</button>
      <button type="button" id="mov-btn-entrada" onclick="elegirTipoMovimiento('entrada')" class="flex-1 py-2.5 rounded-xl text-sm font-medium border">+ Entró</button>
      <button type="button" id="mov-btn-salida" onclick="elegirTipoMovimiento('salida')" class="flex-1 py-2.5 rounded-xl text-sm font-medium border">− Salió</button>
    </div>

    <label class="field-label" id="mov-cantidad-label">¿Cuántos hay?</label>
    <div class="flex gap-2 mb-3">
      <input class="field-input flex-1" type="number" inputmode="decimal" id="mov-cantidad" min="0" step="any" required oninput="movTotal()">
      <select id="mov-factor" class="field-input" style="width:auto; font-family:'Inter'; display:none" onchange="movTotal()"></select>
    </div>
    <p class="-mt-2 mb-1" id="mov-total" style="color:var(--navy)"></p>
    <p class="text-sm mb-3" id="mov-resumen" style="color:var(--ink)"></p>

    <label class="field-label">Motivo (opcional)</label>
    <input class="field-input mb-5" style="font-family:'Inter'" id="mov-motivo" list="mov-motivos" placeholder="Ej: Consumo ayudantes, Uso local, Merma">
    <datalist id="mov-motivos">
      <?php foreach (\App\Controllers\ProductoController::MOTIVOS_SALIDA as $m): ?><option value="<?= esc($m, 'attr') ?>"><?php endforeach; ?>
    </datalist>

    <button type="submit" id="mov-guardar" class="btn-primario">Guardar</button>
  </form>
</div>

<script>
// Las funciones comunes (api, toast, numero…) vienen de app.js, que carga después: aquí solo se definen
let movProducto = null;
let movTipo = 'hay';

function movNum(n) { return Number(n || 0).toLocaleString('en-US', { maximumFractionDigits: 2 }); }
// Lo escrito puede estar en bandejas, cajas…: se envía en unidades base
function movCantidadBase() {
  return Math.round((parseFloat(document.getElementById('mov-cantidad').value) || 0) * parseFloat(document.getElementById('mov-factor').value || 1) * 100) / 100;
}
function movUnidades(n) {
  const um = movProducto.um || 'uds';
  return movNum(n) + ' ' + (um === 'uds' ? (n === 1 ? 'unidad' : 'unidades') : um);
}

function movTotal() {
  const f = parseFloat(document.getElementById('mov-factor').value || 1);
  const escrito = document.getElementById('mov-cantidad').value !== '';
  const base = movCantidadBase();
  const total = document.getElementById('mov-total');
  total.className = '-mt-2 mb-1 ' + (movTipo === 'hay' ? 'text-xl font-bold' : 'text-xs');
  total.textContent = f > 1 && escrito && (movTipo === 'hay' || base > 0) ? '= ' + movUnidades(base) : '';
  let resumen = '';
  if (movTipo === 'hay' && escrito) {
    const dif = Math.round((base - movProducto.existencia) * 100) / 100;
    resumen = 'El sistema dice ' + movNum(movProducto.existencia) + ' → va a quedar ' + movNum(base) +
      ' (' + (dif > 0 ? '+' : (dif < 0 ? '−' : '')) + movNum(Math.abs(dif)) + ')';
  }
  document.getElementById('mov-resumen').textContent = resumen;
}

function movCabecera() {
  const d = desglose(movProducto.existencia, movProducto.unidades, movProducto.um);
  document.getElementById('mov-producto-stock').textContent = movNum(movProducto.existencia) + ' ' + (movProducto.um || 'uds') + (d ? ' (' + d + ')' : '');
}

function abrirExistencia(producto) {
  movProducto = producto;
  document.getElementById('mov-producto-nombre').textContent = producto.nombre;
  movCabecera();
  const sel = document.getElementById('mov-factor');
  sel.innerHTML = '<option value="1">' + esc(producto.um || 'uds') + '</option>' + (producto.unidades || []).map(function (u) {
    return '<option value="' + Number(u.factor) + '">' + esc(u.nombre) + ' ×' + numero(u.factor) + '</option>';
  }).join('');
  sel.style.display = (producto.unidades || []).length ? '' : 'none';
  document.getElementById('mov-cantidad').value = '';
  document.getElementById('mov-motivo').value = '';
  elegirTipoMovimiento('hay');
  abrirSheet('sheet-movimiento');
}

function elegirTipoMovimiento(tipo) {
  movTipo = tipo;
  const colores = { hay: ['var(--navy-light)', 'var(--navy)'], entrada: ['var(--green-light)', 'var(--green)'], salida: ['var(--red-light)', 'var(--red)'] };
  Object.keys(colores).forEach(function (t) {
    document.getElementById('mov-btn-' + t).style.cssText = t === tipo
      ? 'background:' + colores[t][0] + '; color:' + colores[t][1] + '; border-color:' + colores[t][1]
      : 'background:white; color:var(--ink-soft); border-color:var(--line)';
  });
  document.getElementById('mov-cantidad-label').textContent = tipo === 'hay' ? '¿Cuántos hay?' : 'Cantidad';
  document.getElementById('mov-cantidad').min = tipo === 'hay' ? '0' : '0.01';
  movTotal();
}

async function guardarMovimiento(ev) {
  ev.preventDefault();
  const boton = document.getElementById('mov-guardar');
  if (boton.disabled) return false;
  boton.disabled = true;
  try {
    const motivo = document.getElementById('mov-motivo').value.trim();
    if (document.getElementById('mov-cantidad').value === '') { toast('Escribe la cantidad.', 'error'); return false; }
    const base = movCantidadBase();

    if (movTipo === 'hay') {
      const dif = Math.round((base - movProducto.existencia) * 100) / 100;
      if (dif !== 0 && Math.abs(dif) > movProducto.existencia / 2
        && !await Dialogo.confirmar('Es un cambio grande.\n\nEl sistema dice ' + movNum(movProducto.existencia) + ' y va a quedar ' + movNum(base) + '.\n\n¿Contaste bien?', { ok: 'Sí, guardar' })) {
        return false;
      }
    } else {
      // "Entró 530" escrito como conteo duplica el stock: se ofrece «Hay ahora»
      if (/conte|contar|contad|error/i.test(motivo)
        && await Dialogo.confirmar('El motivo «' + motivo + '» parece un conteo.\n\nCon «Hay ahora» escribes cuántos hay y el sistema saca la diferencia.', { ok: 'Usar «Hay ahora»', cancelar: 'No, seguir' })) {
        document.getElementById('mov-cantidad').value = ''; // lo escrito significaba otra cosa
        elegirTipoMovimiento('hay');
        return false;
      }
      if (movTipo === 'entrada' && /da[ñn]|merma|consumo|vencid|uso local|perdid|robo|regal/i.test(motivo)
        && !await Dialogo.confirmar('Marcaste ENTRÓ (suma al stock), pero el motivo «' + motivo + '» parece una salida.\n\n¿Seguro que es una entrada?')) {
        return false;
      }
    }

    const cuerpo = { producto_id: movProducto.id, tipo: movTipo, cantidad: base, motivo: motivo };
    if (movTipo === 'hay') cuerpo.esperado = movProducto.existencia;
    const res = await api('/m/api/movimiento', { method: 'POST', body: cuerpo });
    movProducto.alGuardar(Number(res.existencia));
  } catch (e) {
    if (e.data && e.data.existencia !== undefined) {
      // La existencia cambió mientras contaba: se muestra la nueva y no se guarda nada
      movProducto.existencia = Number(e.data.existencia);
      movCabecera();
      movTotal();
      if (movProducto.alCambiar) movProducto.alCambiar(movProducto.existencia);
      alert(e.message);
    } else {
      toast(e.message, 'error');
    }
  } finally {
    boton.disabled = false;
  }
  return false;
}
</script>
