<?php /** Ventana "Anular abono". La abre un botón con data-abono = EstadoCuenta::datosAnular(). Incluir una sola vez. */ ?>
<div id="modal-anular-abono" class="hidden fixed inset-0 flex items-center justify-center bg-black/50 p-4" style="z-index:1000">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6 overflow-y-auto" style="max-height:92vh">
        <h3 class="text-lg font-bold text-gray-800 mb-1">Anular abono <span id="aa-numero"></span></h3>
        <p class="text-sm text-gray-600 mb-2"><b id="aa-monto"></b> · <span id="aa-forma"></span></p>
        <div class="text-xs text-gray-500 mb-3"><p class="font-bold uppercase text-gray-400">Aplicado a</p><ul id="aa-aplicado"></ul></div>
        <p class="rounded-lg bg-rose-50 text-rose-800 text-sm p-3 mb-2" id="aa-efecto"></p>
        <p class="rounded-lg bg-amber-50 text-amber-800 text-sm p-3 mb-2 hidden" id="aa-efectivo">Si ese dinero sí entró, devuélvelo o no anules.</p>
        <p class="rounded-lg bg-amber-50 text-amber-800 text-sm p-3 mb-2 hidden" id="aa-motivo-no"></p>
        <form id="aa-form" method="POST" onsubmit="return enviarAnularAbono()">
            <?= csrf_field() ?>
            <p class="text-sm font-medium text-gray-700 mb-1">Motivo <span class="text-red-500">*</span></p>
            <?php foreach (['Está repetido', 'Monto equivocado', 'Cliente equivocado', 'El pago no llegó', 'Otro'] as $motivo): ?>
            <label class="flex items-center gap-2 text-sm py-1 cursor-pointer">
                <input type="radio" name="motivo" value="<?= esc($motivo, 'attr') ?>" onchange="motivoAnularAbono()"> <?= esc($motivo) ?>
            </label>
            <?php endforeach; ?>
            <input type="text" name="motivo_otro" id="aa-otro" maxlength="255" placeholder="Escribe el motivo" class="hidden w-full mt-1 px-3 py-2 border border-gray-300 rounded-lg text-sm">
            <p id="aa-error" class="text-sm text-red-600 mt-1"></p>
            <div class="flex gap-3 justify-end mt-3">
                <button type="button" onclick="document.getElementById('modal-anular-abono').classList.add('hidden')" class="px-4 py-2 border border-gray-300 rounded-lg text-sm text-gray-600 hover:bg-gray-50">Cancelar</button>
                <button type="submit" id="aa-boton" class="px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-semibold hover:bg-red-700 disabled:opacity-50">Anular abono</button>
            </div>
        </form>
    </div>
</div>
<script>
    function abrirAnularAbono(boton) {
        const a = JSON.parse(boton.dataset.abono);
        const $ = id => document.getElementById(id);
        const plata = n => '$' + Number(n).toFixed(2);
        const form = $('aa-form');
        form.reset();
        form.action = '/clientes/abonos/' + Number(a.id) + '/anular';
        $('aa-numero').textContent = a.numero;
        $('aa-monto').textContent = plata(a.monto);
        $('aa-forma').textContent = (<?= json_encode(\App\Libraries\CobroService::ETIQUETAS, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>)[a.forma] || a.forma;
        $('aa-aplicado').textContent = '';
        const linea = texto => {
            const li = document.createElement('li');
            li.textContent = texto;
            $('aa-aplicado').appendChild(li);
        };
        a.aplicado.forEach(x => linea(x.numero + ' — ' + plata(x.monto) + (x.de_favor ? ' (saldo a favor)' : '')));
        if (a.a_favor > 0) linea('Saldo a favor — ' + plata(a.a_favor));
        const bloqueado = !!a.motivo;
        $('aa-efecto').textContent = (a.deuda > 0 ? 'El cliente volverá a deber ' + plata(a.deuda) + '.' : 'Su deuda no cambia.')
            + (a.a_favor > 0 ? ' Se le quitan ' + plata(a.a_favor) + ' de saldo a favor.' : '');
        $('aa-efecto').classList.toggle('hidden', bloqueado);
        $('aa-efectivo').classList.toggle('hidden', a.forma !== 'EFECTIVO' || bloqueado);
        $('aa-motivo-no').textContent = bloqueado ? 'No se puede anular. ' + a.motivo : '';
        $('aa-motivo-no').classList.toggle('hidden', !bloqueado);
        $('aa-boton').disabled = bloqueado;
        $('aa-boton').textContent = 'Anular abono';
        $('aa-error').textContent = '';
        motivoAnularAbono();
        $('modal-anular-abono').classList.remove('hidden');
    }
    function motivoAnularAbono() {
        const elegido = document.querySelector('#aa-form input[name="motivo"]:checked');
        document.getElementById('aa-otro').classList.toggle('hidden', !elegido || elegido.value !== 'Otro');
    }
    function enviarAnularAbono() {
        const boton = document.getElementById('aa-boton');
        if (boton.disabled) return false;
        const elegido = document.querySelector('#aa-form input[name="motivo"]:checked');
        const motivo = !elegido ? '' : (elegido.value === 'Otro' ? document.getElementById('aa-otro').value.trim() : elegido.value);
        if (motivo.length < 3) {
            document.getElementById('aa-error').textContent = 'Elige o escribe el motivo.';
            return false;
        }
        boton.disabled = true;
        boton.textContent = 'Anulando…';
        return true;
    }
</script>
