<?php
/** Modal para crear/editar colaborador. Espera en el x-data padre: form (objeto o null). Vars: $sucursales */
?>
<div x-show="form" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4" @keydown.escape.window="form = null">
    <form method="POST" action="/gastos/colaboradores/guardar" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-5 space-y-3" @click.outside="form = null">
        <?= csrf_field() ?>
        <input type="hidden" name="colaborador_id" :value="form?.id || ''">
        <h3 class="text-lg font-bold text-gray-800" x-text="form?.id ? 'Editar colaborador' : 'Nuevo colaborador'"></h3>
        <div><label class="form-label">Nombre</label><input type="text" name="nombre" :value="form?.nombre" required maxlength="120" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"></div>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="form-label">Cargo</label><input type="text" name="cargo" :value="form?.cargo" maxlength="80" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" placeholder="Ayudante, cajera…"></div>
            <div><label class="form-label">Teléfono</label><input type="text" name="telefono" :value="form?.telefono" maxlength="40" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm"></div>
        </div>
        <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="por_dia" value="1" class="rounded mt-0.5" :checked="form?.por_dia == 1" @change="form.por_dia = $event.target.checked ? 1 : 0"> <span>Cobra por día o viaje (motorista, ayudante, marinero, chofer)</span></label>
        <div class="grid grid-cols-2 gap-3">
            <div><label class="form-label">Sueldo por quincena <span class="text-gray-400 font-normal" x-show="form?.por_dia == 1">(opcional)</span></label>
                <div class="relative"><span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-400">$</span>
                <input type="number" name="sueldo_quincenal" :value="form?.sueldo" step="0.01" min="0" :required="form?.por_dia != 1" class="w-full pl-7 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-semibold"></div></div>
            <div><label class="form-label">Tienda</label>
                <select name="sucursal_id" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm">
                    <?php foreach ($sucursales as $s): ?><option value="<?= (int) $s['sucursal_id'] ?>" :selected="form?.sucursal == <?= (int) $s['sucursal_id'] ?>"><?= esc($s['nombre']) ?></option><?php endforeach; ?>
                </select></div>
        </div>
        <div><label class="form-label">Notas</label><input type="text" name="notas" :value="form?.notas" maxlength="250" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm" placeholder="Cédula, día de entrada…"></div>
        <label class="flex items-center gap-2 text-sm" x-show="form?.id"><input type="checkbox" name="activo" value="0" :checked="form && !form.activo" class="rounded"> Ya no trabaja aquí (inactivo)</label>
        <div class="flex justify-end gap-2 pt-2">
            <button type="button" @click="form = null" class="px-4 py-2 rounded-lg text-sm bg-gray-100 text-gray-700">Cancelar</button>
            <button class="px-4 py-2 rounded-lg text-sm bg-sky-500 text-white font-semibold">Guardar</button>
        </div>
    </form>
</div>
