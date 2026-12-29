<?php
/**
 * Detalle del producto — diseño tipo Stock Manager (vista solamente; usa los mismos datos
 * que entrega ProductoController::detalle): código de barras y QR, foto con indicadores,
 * lista de datos, cantidad por depósito con total, presentaciones, proveedor/descripción
 * y el formulario de agregar stock.
 */
$this->extend('layouts/app');

$precios_map = [];
foreach (($precios ?? []) as $pp) {
    $tipo = is_array($pp) ? ($pp['tipo_precio'] ?? '') : ($pp->tipo_precio ?? '');
    $val  = is_array($pp) ? ($pp['precio'] ?? 0) : ($pp->precio ?? 0);
    $precios_map[$tipo] = $val;
}
$id        = (int) $producto->producto_id;
$precio    = (float) ($precios_map['a'] ?? 0);
$costo     = (float) $producto->costo;
$stockTot  = (float) array_sum(array_column($inventarios ?? [], 'existencia'));
$aqui      = null;
foreach (($inventarios ?? []) as $inv) {
    if ((int) $inv['deposito_id'] === (int) ($deposito_actual['deposito_id'] ?? 0)) {
        $aqui = $inv;
    }
}
$codigoBarra = trim((string) ($producto->codigo_barras ?: $producto->codigo));
$num    = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
$dinero = fn ($v) => '$' . number_format((float) $v, 2);
$fila   = fn (string $etiqueta, string $valor) => '<div class="px-4 py-2.5 grid grid-cols-3 gap-4 sm:px-6"><dt class="text-sm font-medium text-gray-500">' . $etiqueta . '</dt><dd class="text-sm text-gray-900 col-span-2">' . ($valor !== '' ? $valor : '<span class="text-gray-300">—</span>') . '</dd></div>';
$si     = fn (bool $b) => $b
    ? '<span class="w-5 h-5 rounded-full bg-emerald-100 text-emerald-600 inline-flex items-center justify-center"><i class="fas fa-check text-[10px]"></i></span>'
    : '<span class="w-5 h-5 rounded-full bg-gray-100 text-gray-400 inline-flex items-center justify-center"><i class="fas fa-xmark text-[10px]"></i></span>';
$campo  = 'w-full border border-gray-200 rounded-lg px-3 py-2 text-sm bg-white focus:ring-2 focus:ring-sky-300 focus:border-sky-400 focus:outline-none';
?>
<?php $this->section('content'); ?>

<style>
    .pd { font-family:"Ubuntu","Inter",sans-serif; }
    .pd-fila { display:grid; grid-template-columns:42% 1fr; gap:1rem; padding:.55rem .75rem; font-size:.9rem; }
    .pd-fila:nth-child(odd) { background:#f5f5f5; }
    .pd-fila dt { text-align:right; color:#555; }
    .pd-fila dd { font-weight:700; color:#222; margin:0; word-break:break-word; }
    .pd-tabla { width:100%; border-collapse:collapse; font-size:.9rem; }
    .pd-tabla th { background:#14532d; color:#fff; text-align:center; padding:.55rem .75rem; border:1px solid #14532d; font-weight:700; }
    .pd-tabla td { border:1px solid #ddd; padding:.5rem .75rem; }
    .pd-tabla tr:nth-child(even) td { background:#fafafa; }
    .pd-h3 { font-weight:700; color:#333; margin:1.25rem 0 .5rem; font-size:1rem; }
    .pd-h3:first-child { margin-top:0; }
</style>

<div class="w-full pd">
<div class="bg-white border border-gray-200 rounded-md overflow-hidden mb-4">
    <?= view('inventario/_tabs_producto', ['productoId' => $id, 'activa' => 'detalle']) ?>

    <!-- Título -->
    <div class="flex items-center justify-between gap-3 px-4 py-2.5 border-b border-gray-200" style="background:#f9f9f9">
        <h1 class="flex items-center gap-2 font-bold text-lg min-w-0" style="color:#14532d"><i class="far fa-file-lines"></i><span class="truncate"><?= esc($producto->nombre) ?></span>
            <?php if ($producto->estado !== 'activo'): ?><span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-gray-200 text-gray-600">Inactivo</span><?php endif; ?></h1>
        <div class="flex items-center gap-1 shrink-0 print:hidden">
            <a href="/inventario" title="Lista de productos" class="w-8 h-8 rounded flex items-center justify-center text-gray-500 hover:bg-gray-200"><i class="fas fa-list"></i></a>
            <a href="/inventario/kardex?producto_id=<?= $id ?>" title="Kardex: entradas, salidas y traslados" class="w-8 h-8 rounded flex items-center justify-center text-gray-500 hover:bg-gray-200"><i class="fas fa-clock-rotate-left"></i></a>
            <a href="/m/etiquetas?p=<?= (int) $id ?>:1" target="_blank" title="Etiqueta con código de barras y precio (58 mm)" class="w-8 h-8 rounded flex items-center justify-center text-gray-500 hover:bg-gray-200"><i class="fas fa-tag"></i></a>
            <?php if (\App\Libraries\Auth::can('productos.editar')): ?>
            <a href="/inventario/<?= $id ?>/precios" title="Precio" class="w-8 h-8 rounded flex items-center justify-center text-gray-500 hover:bg-gray-200"><i class="fas fa-dollar-sign"></i></a>
            <?php endif; ?>
            <button type="button" onclick="window.print()" title="Imprimir" class="w-8 h-8 rounded flex items-center justify-center text-gray-500 hover:bg-gray-200"><i class="fas fa-print"></i></button>
            <a href="/inventario/<?= $id ?>/editar" title="Editar producto" class="ml-1 inline-flex items-center gap-1.5 px-3 h-8 rounded text-sm font-semibold text-white" style="background:#14532d"><i class="fas fa-pen-to-square"></i> Editar</a>
        </div>
    </div>
    <div class="px-4 py-2.5 border-b border-gray-200 text-sm text-gray-700" style="background:#f5f5f5">Detalles de Producto</div>

    <div class="grid grid-cols-1 lg:grid-cols-[250px_minmax(0,1fr)_minmax(0,1.05fr)] gap-x-6 gap-y-4 p-4">

        <!-- Izquierda: foto y cantidades por almacén -->
        <div>
            <?php if (!empty($producto->imagen_principal)): ?>
            <button type="button" data-ampliar data-src="/assets/uploads/<?= esc($producto->imagen_principal, 'attr') ?>" data-titulo="<?= esc($producto->nombre, 'attr') ?>" data-codigo="<?= esc($producto->codigo, 'attr') ?>"
                    class="inline-block border border-gray-200 p-1 rounded cursor-zoom-in bg-white" title="Ver en grande">
                <img src="/assets/uploads/<?= esc($producto->imagen_principal, 'attr') ?>" alt="<?= esc($producto->nombre, 'attr') ?>" class="max-w-[230px] max-h-[230px] object-contain">
            </button>
            <?php else: ?>
            <div class="inline-flex flex-col items-center justify-center w-40 h-32 border border-dashed border-gray-300 rounded text-gray-300"><i class="fas fa-camera text-3xl mb-1"></i><span class="text-xs">Sin foto</span></div>
            <?php endif; ?>

        </div>

        <!-- Centro: cantidades por almacén y presentaciones -->
        <div>
            <h3 class="pd-h3">Cantidades en Almacén</h3>
            <table class="pd-tabla">
                <thead><tr>
                    <th>Nombre de Almacén</th>
                    <th>Cantidad (Estantes)</th>
                    <?php if (ver_costos()): ?><th>Costo promedio</th><?php endif; ?>
                </tr></thead>
                <tbody>
                <?php foreach (($inventarios ?? []) as $inv): $esAqui = $aqui && (int) $inv['deposito_id'] === (int) $aqui['deposito_id']; ?>
                    <tr>
                        <td><?= esc($inv['deposito_nombre'] ?? 'N/A') ?><?= $esAqui ? ' <span class="text-[10px] font-bold uppercase" style="color:#14532d">aquí</span>' : '' ?>
                            <?php if ($vInv = \App\Libraries\InventarioService::estadoVencimiento($inv['fecha_vencimiento'] ?? null)): ?>
                            <div class="text-[11px] <?= $vInv['nivel'] === 'vencido' ? 'text-red-600' : ($vInv['nivel'] === 'pronto' ? 'text-orange-600' : 'text-gray-400') ?>"><i class="fas fa-hourglass-half mr-1"></i><?= esc($vInv['texto']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td><b class="<?= (float) $inv['existencia'] <= 0 ? 'text-red-600' : '' ?>"><?= $num($inv['existencia']) ?></b>
                            <span class="text-gray-500 text-xs"><?= esc(\App\Libraries\ProductoService::abreviatura($producto->unidad_medida ?? 'und')) ?></span>
                            <?= !empty($inv['ubicacion']) ? ' (' . esc($inv['ubicacion']) . ')' : '' ?>
                            <?php if ($dInv = \App\Libraries\ProductoService::desglose((float) $inv['existencia'], $unidades ?? [], $producto->unidad_medida ?? 'und')): ?><div class="text-xs font-medium" style="color:#14532d"><?= esc($dInv) ?></div><?php endif; ?>
                        </td>
                        <?php if (ver_costos()): ?><td><?= number_format((float) ($inv['costo_promedio'] ?? 0), 4) ?></td><?php endif; ?>
                    </tr>
                <?php endforeach; ?>
                <?php if (empty($inventarios)): ?>
                    <tr><td colspan="<?= ver_costos() ? 3 : 2 ?>" class="text-center text-gray-400">Sin inventario registrado</td></tr>
                <?php else: ?>
                    <tr><td class="text-right font-bold">Total</td><td colspan="<?= ver_costos() ? 2 : 1 ?>"><b><?= $num($stockTot) ?></b></td></tr>
                <?php endif; ?>
                </tbody>
            </table>

            <?php if (!empty($unidades)): ?>
            <h3 class="pd-h3">Presentaciones</h3>
            <table class="pd-tabla">
                <thead><tr><th>Presentación</th><th>Equivale a</th><th>Precio</th></tr></thead>
                <tbody>
                <?php foreach ($unidades as $u): $pu = (float) $u['precio_a'] > 0 ? (float) $u['precio_a'] : $precio * (float) $u['factor_conversion']; ?>
                    <tr><td><?= esc($u['nombre']) ?></td><td><?= $num($u['factor_conversion']) ?> <?= esc(\App\Libraries\ProductoService::abreviatura($producto->unidad_medida ?? 'und')) ?></td><td><b><?= $dinero($pu) ?></b></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </div>

        <!-- Derecha: código de barras, QR y datos -->
        <div>
            <div class="flex flex-nowrap items-center justify-between gap-4 px-3 py-2">
                <span class="text-sm text-gray-700 shrink-0">Código de barras &amp; QR-Code</span>
                <svg id="codigo-barras" data-valor="<?= esc($codigoBarra, 'attr') ?>" class="h-16 w-auto min-w-0 max-w-[52%]"></svg>
                <div id="codigo-qr" data-valor="<?= esc((string) $producto->codigo, 'attr') ?>" class="w-16 h-16 shrink-0"></div>
            </div>
            <dl>
                <div class="pd-fila"><dt>Tipo</dt><dd>Estándar</dd></div>
                <div class="pd-fila"><dt>Nombre</dt><dd><?= esc($producto->nombre) ?></dd></div>
                <div class="pd-fila"><dt>Código</dt><dd><?= esc($producto->codigo) ?></dd></div>
                <?php if (!empty($producto->codigo_barras)): ?><div class="pd-fila"><dt>Código de barras</dt><dd class="font-mono"><?= esc($producto->codigo_barras) ?></dd></div><?php endif; ?>
                <div class="pd-fila"><dt>Marca</dt><dd><?= esc((string) ($producto->marca ?? '')) ?></dd></div>
                <div class="pd-fila"><dt>Categoría</dt><dd><?= esc((string) ($categoria->nombre ?? '')) ?></dd></div>
                <div class="pd-fila"><dt>Unidad</dt><dd><?= esc(\App\Libraries\ProductoService::abreviatura($producto->unidad_medida ?? 'und')) ?></dd></div>
                <?php if (ver_costos()): ?>
                <div class="pd-fila"><dt>Costo promedio</dt><dd><?= $costo > 0 ? $dinero($costo) : '<span class="text-amber-600">Falta</span>' ?></dd></div>
                <?php if (!empty($ultimoCosto)): ?><div class="pd-fila"><dt>Último costo</dt><dd><?= $dinero($ultimoCosto['ultimo_costo']) ?> <span class="font-normal text-xs text-gray-500"><?= $ultimoCosto['fecha_actualizacion_costo'] ? date('d/m/Y', strtotime($ultimoCosto['fecha_actualizacion_costo'])) : '' ?></span></dd></div><?php endif; ?>
                <?php endif; ?>
                <div class="pd-fila"><dt>Precio</dt><dd><?= $precio > 0 ? $dinero($precio) : '<span class="text-amber-600">Sin precio</span>' ?></dd></div>
                <?php if (ver_costos() && $precio > 0 && $costo > 0): ?>
                <div class="pd-fila"><dt>Margen</dt><dd class="<?= $precio < $costo ? 'text-red-600' : 'text-emerald-600' ?>"><?= $dinero($precio - $costo) ?> (<?= number_format(($precio - $costo) * 100 / $precio, 1) ?>%)</dd></div>
                <?php endif; ?>
                <?php if ($aqui): ?>
                <div class="pd-fila"><dt>Stock mínimo</dt><dd><?= $num($aqui['minimo'] ?? 0) ?> <span class="font-normal text-xs text-gray-500">en <?= esc($aqui['deposito_nombre'] ?? '') ?></span></dd></div>
                <?php endif; ?>
                <?php $vAqui = \App\Libraries\InventarioService::estadoVencimiento($aqui['fecha_vencimiento'] ?? null); ?>
                <?php if ($vAqui): ?><div class="pd-fila"><dt>Vence</dt><dd class="<?= $vAqui['nivel'] === 'vencido' ? 'text-red-600' : ($vAqui['nivel'] === 'pronto' ? 'text-orange-600' : '') ?>"><?= esc($vAqui['texto']) ?></dd></div><?php endif; ?>
                <div class="pd-fila"><dt>Proveedor</dt><dd><?= esc((string) ($proveedor->nombre ?? '')) ?><?= !empty($producto->supplier_part_no) ? ' <span class="font-normal text-gray-500">(ref. ' . esc($producto->supplier_part_no) . ')</span>' : '' ?></dd></div>
                <?php if (!empty($producto->descripcion)): ?><div class="pd-fila"><dt>Descripción</dt><dd class="font-normal"><?= esc($producto->descripcion) ?></dd></div><?php endif; ?>
                <div class="pd-fila"><dt>Maneja lotes / vencimiento</dt><dd><?= !empty($producto->maneja_lotes) || !empty($producto->controla_vencimiento) ? 'Sí' : 'No' ?></dd></div>
            </dl>
        </div>
    </div>
</div>

<?php if (ver_costos() && !empty($historialCostos)): ?>
<!-- Historial de costos de este producto en la tienda -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm mb-4 print:hidden">
    <div class="border-b border-gray-100 px-4 sm:px-6 py-3 flex items-center justify-between">
        <h2 class="text-sm font-semibold text-gray-900">Historial de costos</h2>
        <a href="/reportes/costos?q=<?= urlencode((string) $producto->codigo) ?>" class="text-xs font-semibold text-sky-600">Ver reporte →</a>
    </div>
    <div class="overflow-x-auto">
    <table class="w-full text-sm">
        <thead class="bg-gray-50 text-xs uppercase text-gray-500"><tr>
            <th class="px-4 py-2 text-left">Fecha</th><th class="px-4 py-2 text-left">Origen</th>
            <th class="px-4 py-2 text-right">Anterior</th><th class="px-4 py-2 text-right">Nuevo</th><th class="px-4 py-2 text-right">Variación</th>
        </tr></thead>
        <tbody class="divide-y divide-gray-50">
        <?php foreach ($historialCostos as $h):
            $dif = $h['costo_anterior'] !== null ? (float) $h['costo_nuevo'] - (float) $h['costo_anterior'] : null; ?>
            <tr>
                <td class="px-4 py-2 text-gray-600 whitespace-nowrap"><?= date('d/m/Y', strtotime($h['fecha'])) ?></td>
                <td class="px-4 py-2 text-xs text-gray-600"><?= ['compra' => 'Compra', 'stock' => 'Ingreso manual', 'manual' => 'Cambio de costo', 'traslado' => 'Traslado'][$h['origen']] ?? esc($h['origen']) ?>
                    <?php if ($h['compra']): ?><a href="/compras/<?= (int) $h['compra_id'] ?>" class="font-mono text-sky-600"><?= esc($h['compra']) ?></a><?php endif; ?>
                    <?php if ($h['proveedor']): ?><span class="text-gray-400">· <?= esc($h['proveedor']) ?></span><?php endif; ?></td>
                <td class="px-4 py-2 text-right font-mono text-gray-500"><?= $h['costo_anterior'] !== null ? '$' . number_format((float) $h['costo_anterior'], 4) : '—' ?></td>
                <td class="px-4 py-2 text-right font-mono font-semibold">$<?= number_format((float) $h['costo_nuevo'], 4) ?></td>
                <td class="px-4 py-2 text-right font-mono text-xs <?= $dif !== null && $dif > 0.00005 ? 'text-red-600' : ($dif !== null && $dif < -0.00005 ? 'text-emerald-600' : 'text-gray-400') ?>">
                    <?= $dif === null ? '—' : (abs($dif) < 0.00005 ? 'igual' : ($dif > 0 ? '▲ ' : '▼ ') . '$' . number_format(abs($dif), 2) . ($h['costo_anterior'] > 0 ? ' (' . number_format(abs($dif) * 100 / (float) $h['costo_anterior'], 1) . '%)' : '')) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php endif; ?>

<?php if (\App\Libraries\Auth::can('inventario.ajustar') && empty($producto->maneja_lotes) && !empty($deposito_actual['deposito_id'])): ?>
<?php $hayAqui = (float) ($aqui['existencia'] ?? 0); $umAqui = \App\Libraries\ProductoService::abreviatura($producto->unidad_medida ?? 'und'); ?>
<!-- "Hay ahora": se escribe lo contado y el kardex recibe la diferencia (solo el depósito activo) -->
<div id="hay-ahora" class="bg-white rounded-2xl border border-gray-100 shadow-sm mb-4 print:hidden">
    <div class="border-b border-gray-100 px-4 sm:px-6 py-3">
        <h2 class="text-sm font-semibold text-gray-900">Hay ahora <span class="font-normal text-gray-400">(en <?= esc($deposito_actual['nombre'] ?? '') ?>: escribe cuántos contaste)</span></h2>
    </div>
    <form id="hay-form" class="p-4 sm:p-6 grid sm:grid-cols-5 gap-4 items-end">
        <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-gray-500 mb-1">¿Cuántos hay? *</label>
            <div class="flex gap-2">
                <input type="number" id="hay-cantidad" min="0" step="any" required placeholder="0" class="<?= $campo ?> !text-lg font-bold min-w-[7rem] flex-1">
                <?php if (!empty($unidades)): ?>
                <select id="hay-factor" class="<?= $campo ?> !w-auto" title="En qué contaste">
                    <option value="1"><?= esc($umAqui) ?></option>
                    <?php foreach ($unidades as $u): ?>
                        <option value="<?= (float) $u['factor_conversion'] ?>"><?= esc($u['nombre']) ?> ×<?= $num($u['factor_conversion']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Motivo <span class="font-normal text-gray-400">(opcional)</span></label>
            <input type="text" id="hay-motivo" maxlength="200" class="<?= $campo ?>">
        </div>
        <button type="submit" id="hay-guardar" class="inline-flex items-center justify-center gap-1.5 px-5 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold hover:bg-emerald-700 shadow-sm disabled:opacity-50">
            <i class="fas fa-check"></i> Guardar
        </button>
        <p id="hay-resumen" class="sm:col-span-5 text-base font-bold text-gray-800"></p>
    </form>
</div>
<script>
(function () {
    const form = document.getElementById('hay-form');
    const cantidad = document.getElementById('hay-cantidad');
    const factor = document.getElementById('hay-factor');
    const resumen = document.getElementById('hay-resumen');
    const boton = document.getElementById('hay-guardar');
    const unidad = <?= json_encode($umAqui) ?>;
    let hay = <?= json_encode($hayAqui) ?>;
    const fmt = n => n.toLocaleString('en-US', { maximumFractionDigits: 2 });
    const base = () => Math.round((parseFloat(cantidad.value) || 0) * (factor ? parseFloat(factor.value) : 1) * 100) / 100;

    function pintar() {
        if (cantidad.value === '') { resumen.textContent = ''; return; }
        const n = base();
        const dif = Math.round((n - hay) * 100) / 100;
        resumen.textContent = (factor && parseFloat(factor.value) > 1 ? '= ' + fmt(n) + ' ' + unidad + '. ' : '')
            + 'El sistema dice ' + fmt(hay) + ' → va a quedar ' + fmt(n) + ' (' + (dif > 0 ? '+' : (dif < 0 ? '−' : '')) + fmt(Math.abs(dif)) + ')';
    }
    cantidad.addEventListener('input', pintar);
    if (factor) factor.addEventListener('change', pintar);

    form.addEventListener('submit', async function (ev) {
        ev.preventDefault();
        if (boton.disabled || cantidad.value === '') return;
        boton.disabled = true;
        const n = base();
        const dif = Math.round((n - hay) * 100) / 100;
        if (dif !== 0 && Math.abs(dif) > hay / 2
            && !await Dialogo.confirmar('Es un cambio grande.\n\nEl sistema dice ' + fmt(hay) + ' y va a quedar ' + fmt(n) + '.\n\n¿Contaste bien?', { ok: 'Sí, guardar' })) {
            boton.disabled = false;
            return;
        }
        try {
            const r = await fetch('/m/api/movimiento', {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>' },
                body: JSON.stringify({ producto_id: <?= $id ?>, tipo: 'hay', cantidad: n, esperado: hay,
                    deposito_id: <?= (int) $deposito_actual['deposito_id'] ?>, motivo: document.getElementById('hay-motivo').value.trim() }),
            });
            const d = await r.json().catch(() => ({ error: 'La sesión expiró: recarga la página.' }));
            if (r.ok && !d.error) { location.reload(); return; }
            if (d.existencia !== undefined) { hay = Number(d.existencia); pintar(); } // cambió mientras contaba
            alert(d.error || 'No se pudo guardar.');
        } catch (e) {
            alert('Sin conexión. Revisa tu internet e intenta de nuevo.');
        }
        boton.disabled = false;
    });
})();
</script>
<?php endif; ?>

<!-- Agregar stock (mismo formulario de siempre) -->
<div id="agregar-stock" class="bg-white rounded-2xl border border-gray-100 shadow-sm mb-4 print:hidden">
    <div class="border-b border-gray-100 px-4 sm:px-6 py-3"><h2 class="text-sm font-semibold text-gray-900">Agregar stock</h2></div>
    <form action="/inventario/<?= $id ?>/stock" method="POST" class="p-4 sm:p-6 grid sm:grid-cols-5 gap-4 items-end"
          <?php if (ver_costos()): ?>onsubmit="return avisoCostoStock(event)"<?php endif; ?>>
        <?= csrf_field() ?>
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Depósito *</label>
            <select name="deposito_id" required class="<?= $campo ?>">
                <?php foreach (($inventarios ?? []) as $inv): ?>
                    <option value="<?= $inv['deposito_id'] ?>" <?= ((int) ($deposito_actual['deposito_id'] ?? 0)) === (int) $inv['deposito_id'] ? 'selected' : '' ?>><?= esc($inv['deposito_nombre'] ?? 'Depósito ' . $inv['deposito_id']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Cantidad *</label>
            <div class="flex gap-2">
                <input type="number" name="cantidad" min="0.01" step="any" required placeholder="0" class="<?= $campo ?> !text-lg font-bold min-w-[7rem] flex-1">
                <?php if (!empty($unidades)): ?>
                <select name="unidad_id" class="<?= $campo ?> !w-auto" title="En qué se cuenta lo que entra">
                    <option value=""><?= esc(\App\Libraries\ProductoService::abreviatura($producto->unidad_medida ?? 'und')) ?></option>
                    <?php foreach ($unidades as $u): ?>
                        <option value="<?= (int) $u['unidad_id'] ?>" data-factor="<?= (float) $u['factor_conversion'] ?>"><?= esc($u['nombre']) ?> ×<?= $num($u['factor_conversion']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>
        </div>
        <?php if (ver_costos()): ?>
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Costo <span class="font-normal text-gray-400">(opcional<?= !empty($unidades) ? ', de lo elegido: unidad, caja…' : '' ?>)</span></label>
            <input type="number" name="costo" step="any" min="0" placeholder="<?= $costo > 0 ? number_format($costo, 2) : '0.00' ?>" class="<?= $campo ?>">
        </div>
        <?php else: ?>
        <div></div>
        <?php endif; ?>
        <button type="submit" class="inline-flex items-center justify-center gap-1.5 px-5 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600 shadow-sm">
            <i class="fas fa-plus"></i> Agregar stock
        </button>
    </form>
</div>
<?php if (ver_costos()): ?>
<?= view('partials/aviso_costo') ?>
<script>
// El costo escrito es de la presentación elegida: se lleva a la unidad antes de comparar con el precio
function avisoCostoStock(ev) {
    const f = ev.target;
    const uSel = f.querySelector('[name=unidad_id]');
    const factor = uSel ? (parseFloat(uSel.options[uSel.selectedIndex].dataset.factor) || 1) : 1;
    return avisoCostoMayor(ev, (parseFloat(f.querySelector('[name=costo]').value) || 0) / factor, <?= json_encode($precio) ?>);
}
</script>
<?php endif; ?>

<?php if (\App\Libraries\Auth::can('inventario.ajustar') && empty($producto->maneja_lotes)): ?>
<!-- Sacar stock sin venta: consumo de ayudantes / dueño, uso local, merma -->
<div id="sacar-stock" class="bg-white rounded-2xl border border-gray-100 shadow-sm mb-4 print:hidden">
    <div class="border-b border-gray-100 px-4 sm:px-6 py-3">
        <h2 class="text-sm font-semibold text-gray-900">Sacar stock <span class="font-normal text-gray-400">(consumo, uso local, merma — no es venta, no toca la caja)</span></h2>
    </div>
    <form action="/inventario/<?= $id ?>/salida" method="POST" class="p-4 sm:p-6 grid sm:grid-cols-6 gap-4 items-end"
          onsubmit="return confirmarSalidaStock(this, event)">
        <?= csrf_field() ?>
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Depósito *</label>
            <select name="deposito_id" required class="<?= $campo ?>">
                <?php foreach (($inventarios ?? []) as $inv): ?>
                    <option value="<?= $inv['deposito_id'] ?>" data-existencia="<?= (float) $inv['existencia'] ?>" <?= ((int) ($deposito_actual['deposito_id'] ?? 0)) === (int) $inv['deposito_id'] ? 'selected' : '' ?>><?= esc($inv['deposito_nombre'] ?? 'Depósito ' . $inv['deposito_id']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="block text-xs font-semibold text-gray-500 mb-1">Cantidad *</label>
            <div class="flex gap-2">
                <input type="number" name="cantidad" min="0.01" step="any" required placeholder="0" class="<?= $campo ?> !text-lg font-bold min-w-[7rem] flex-1">
                <?php if (!empty($unidades)): ?>
                <select name="unidad_id" class="<?= $campo ?> !w-auto">
                    <option value="" data-factor="1"><?= esc(\App\Libraries\ProductoService::abreviatura($producto->unidad_medida ?? 'und')) ?></option>
                    <?php foreach ($unidades as $u): ?>
                        <option value="<?= (int) $u['unidad_id'] ?>" data-factor="<?= (float) $u['factor_conversion'] ?>"><?= esc($u['nombre']) ?> ×<?= $num($u['factor_conversion']) ?></option>
                    <?php endforeach; ?>
                </select>
                <?php endif; ?>
            </div>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Motivo *</label>
            <select name="motivo" required class="<?= $campo ?>">
                <?php foreach (\App\Controllers\ProductoController::MOTIVOS_SALIDA as $m): ?>
                    <option value="<?= esc($m) ?>"><?= esc($m) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="block text-xs font-semibold text-gray-500 mb-1">Detalle <span class="font-normal text-gray-400">(opcional)</span></label>
            <input type="text" name="detalle" maxlength="200" placeholder="Ej: refresco para ayudantes" class="<?= $campo ?>">
        </div>
        <button type="submit" class="inline-flex items-center justify-center gap-1.5 px-5 py-2 bg-rose-500 text-white rounded-lg text-sm font-semibold hover:bg-rose-600 shadow-sm">
            <i class="fas fa-minus"></i> Sacar stock
        </button>
    </form>
</div>
<script>
// Confirma con el número exacto y lo que queda: 631 en vez de 63 de guineo pasó sin verse (2026-11-17)
function confirmarSalidaStock(f, ev) {
    const cant = parseFloat(f.cantidad.value) || 0;
    const uSel = f.unidad_id ? f.unidad_id.options[f.unidad_id.selectedIndex] : null;
    const factor = uSel ? (parseFloat(uSel.dataset.factor) || 1) : 1;
    const dSel = f.deposito_id.options[f.deposito_id.selectedIndex];
    const hay = parseFloat(dSel.dataset.existencia) || 0;
    const base = cant * factor;
    const fmt = n => n.toLocaleString('es-PA', {maximumFractionDigits: 2});
    const unidad = <?= json_encode(\App\Libraries\ProductoService::abreviatura($producto->unidad_medida ?? 'und')) ?>;
    let msg = 'Vas a SACAR ' + fmt(cant) + ' ' + (uSel && uSel.value ? uSel.text.split(' ×')[0] : unidad)
        + (factor !== 1 ? ' (= ' + fmt(base) + ' ' + unidad + ')' : '')
        + '\nde ' + <?= json_encode((string) ($producto->nombre ?? '')) ?> + ' en ' + dSel.text.trim() + '.'
        + '\n\nHay ' + fmt(hay) + ' → quedarán ' + fmt(hay - base) + ' ' + unidad + '.';
    if (hay > 0 && base > hay * 0.3) msg += '\n\n⚠ Es mucho (' + Math.round(base / hay * 100) + '% del stock). Revisa que el número esté bien.';
    return Dialogo.enviar(ev, msg + '\n\n¿Es correcto?', {ok: 'Sí, sacar', peligro: true});
}
</script>
<?php endif; ?>

</div>

<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jsbarcode/3.11.6/JsBarcode.all.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
(function () {
    const barra = document.getElementById('codigo-barras');
    const qr = document.getElementById('codigo-qr');
    try {
        if (window.JsBarcode && barra.dataset.valor) {
            JsBarcode(barra, barra.dataset.valor, { format: 'CODE128', width: 1.6, height: 48, margin: 4, fontSize: 12, textMargin: 2, fontOptions: 'bold' });
        }
    } catch (e) { barra.remove(); }
    try {
        if (window.QRCode && qr.dataset.valor) {
            new QRCode(qr, { text: qr.dataset.valor, width: 64, height: 64, correctLevel: QRCode.CorrectLevel.M });
        }
    } catch (e) { qr.remove(); }
})();
</script>
<?php $this->endSection(); ?>
