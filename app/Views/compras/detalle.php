<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>

<?php
$est = $compra['estado'] ?? '';
$hayParcial = in_array($est, ['pendiente', 'parcialmente_recibida']);

$pipelineStates = [
    ['label' => 'Pendiente',        'key' => 'pendiente'],
    ['label' => 'Parcial',          'key' => 'parcialmente_recibida'],
    ['label' => 'Recibida',         'key' => 'recibida'],
];
$cancelada = $est === 'cancelada';
?>

<!-- Breadcrumb -->
<div class="flex items-center gap-2 text-sm text-gray-400 mb-3">
    <a href="/compras" class="hover:text-gray-600 transition-colors">Compras</a>
    <i class="fas fa-chevron-right text-xs"></i>
    <span class="text-gray-700 font-medium"><?= esc($compra['numero_factura'] ?? '') ?></span>
</div>

<!-- Action bar -->
<div class="flex items-center justify-between bg-white rounded-2xl border border-gray-100 shadow-sm px-4 py-2.5 mb-4">
    <div class="flex gap-2">
        <?php if ($hayParcial): ?>
        <a href="/compras/<?= $compra['compra_id'] ?>/recibir"
           class="inline-flex items-center gap-1.5 px-4 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600 transition shadow-sm">
            <i class="fas fa-truck-loading"></i> Registrar Recepción
        </a>
        <?php endif; ?>
        <?php if (($compra['estado'] ?? '') === 'pendiente' && \App\Libraries\Auth::can('compras.crear')
                  && array_sum(array_map(fn ($d) => (float) $d['cantidad_recibida'], $detalles ?? [])) <= 0): ?>
        <a href="/compras/<?= (int) $compra['compra_id'] ?>/editar"
           class="inline-flex items-center gap-1.5 px-4 py-2 bg-amber-500 text-white rounded-lg text-sm font-semibold hover:bg-amber-600 transition shadow-sm">
            <i class="fas fa-pen"></i> Editar / agregar productos
        </a>
        <button type="button" onclick="document.getElementById('modal-anular-compra').classList.remove('hidden')"
                class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-red-200 text-red-600 rounded-lg text-sm font-semibold hover:bg-red-50 transition">
            <i class="fas fa-ban"></i> Anular compra
        </button>
        <?php endif; ?>
        <a href="/compras" class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-gray-200 text-gray-600 rounded-lg text-sm font-medium hover:bg-gray-50 transition">
            Volver
        </a>
    </div>

    <?php if ($cancelada): ?>
    <span class="px-3 py-1.5 rounded-full text-xs font-bold bg-red-500 text-white">Cancelada</span>
    <?php else: ?>
    <!-- Pipeline -->
    <div class="flex items-stretch text-xs font-semibold select-none">
        <?php foreach ($pipelineStates as $i => $stage):
            $isActive = $est === $stage['key'];
            $isPast = ($est === 'recibida' && $stage['key'] !== 'recibida') || ($est === 'parcialmente_recibida' && $stage['key'] === 'pendiente');
            $bgActive = $isActive || $isPast ? 'bg-sky-500 text-white' : 'bg-gray-100 text-gray-400';
            $bgArrow  = $isActive || $isPast ? 'bg-sky-500' : 'bg-gray-100';
            $isFirst = $i === 0;
            $isLast  = $i === count($pipelineStates) - 1;
        ?>
        <div class="flex items-center <?= $bgActive ?> <?= $isFirst ? 'pl-4 rounded-l-lg' : 'pl-7' ?> <?= $isLast ? 'pr-5 rounded-r-lg' : 'pr-6' ?> py-2 relative">
            <?= $stage['label'] ?>
            <?php if (!$isLast): ?>
            <span class="absolute right-0 top-0 h-full w-3 overflow-hidden translate-x-2.5 z-10">
                <span class="block w-6 h-6 <?= $bgArrow ?> rotate-45 origin-top-left mt-0.5 ml-0.5"></span>
            </span>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Document card -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 mb-4">
    <h2 class="text-3xl font-bold text-gray-900 mb-6">Compra #<?= esc($compra['numero_factura'] ?? '') ?></h2>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-x-16">
        <div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-44 shrink-0">Proveedor</label>
                <span class="text-sm text-gray-800"><?= esc($compra['proveedor_nombre'] ?? 'N/A') ?></span>
            </div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-44 shrink-0">Depósito</label>
                <span class="text-sm text-gray-600"><?= esc($compra['deposito_nombre'] ?? 'N/A') ?></span>
            </div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-44 shrink-0">Factura del proveedor</label>
                <?php if (!empty($compra['numero_factura_proveedor'])): ?>
                <span class="text-sm text-gray-600 font-mono"><?= esc($compra['numero_factura_proveedor']) ?></span>
                <?php else: ?>
                <span class="text-sm text-amber-600">Sin factura (el proveedor no dio)</span>
                <?php endif; ?>
            </div>
        </div>
        <div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-44 shrink-0">Fecha</label>
                <span class="text-sm text-gray-600"><?= $compra['fecha_compra'] ?? '' ?></span>
            </div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-44 shrink-0">Registrado por</label>
                <span class="text-sm text-gray-600"><?= esc($compra['usuario_nombre'] ?? 'N/A') ?></span>
            </div>
            <?php if (!empty($compra['notas'])): ?>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-44 shrink-0">Notas</label>
                <span class="text-sm text-gray-600"><?= esc($compra['notas']) ?></span>
            </div>
            <?php endif; ?>
            <?php $fotosFactura = json_decode((string) ($compra['comprobantes'] ?? ''), true) ?: []; if ($fotosFactura): ?>
            <div class="flex items-start gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-44 shrink-0">Fotos de la factura</label>
                <div class="flex flex-wrap gap-2">
                    <?php foreach ($fotosFactura as $i => $f): ?>
                    <a href="/compras/<?= (int) $compra['compra_id'] ?>/factura/<?= (int) $i ?>" target="_blank" title="Abrir la foto"><img src="/compras/<?= (int) $compra['compra_id'] ?>/factura/<?= (int) $i ?>" alt="Factura <?= $i + 1 ?>" class="w-20 h-20 rounded-lg object-cover border border-gray-200"></a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Items table -->
<?php if (!empty($detalles)): ?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-gray-50/80 border-b border-gray-100">
                <tr class="text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                    <th class="px-4 py-3">Código</th>
                    <th class="px-4 py-3">Producto</th>
                    <th class="px-4 py-3 text-right">Pedido</th>
                    <th class="px-4 py-3 text-right">Recibido</th>
                    <?php if ($hayParcial): ?>
                    <th class="px-4 py-3 text-right text-amber-600">Pendiente</th>
                    <?php endif; ?>
                    <?php if (ver_costos()): ?>
                    <th class="px-4 py-3 text-right">Costo Unit.</th>
                    <th class="px-4 py-3 text-right">Total</th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-50">
                <?php foreach ($detalles as $d):
                    $pendiente = (float)($d['cantidad_pendiente'] ?? 0);
                ?>
                <tr class="hover:bg-gray-50/50 transition-colors <?= $pendiente > 0 ? 'bg-amber-50/40' : '' ?>">
                    <td class="px-4 py-3 font-mono text-xs text-gray-400"><?= esc($d['producto_codigo'] ?? '—') ?></td>
                    <td class="px-4 py-3 font-medium text-gray-800"><?= esc($d['producto_nombre'] ?? '—') ?></td>
                    <td class="px-4 py-3 text-right"><?= number_format((float)($d['cantidad'] ?? 0), 2) ?>
                        <?php if ((float) ($d['factor_presentacion'] ?? 1) > 1): $fp = (float) $d['factor_presentacion']; $np = (float) $d['cantidad'] / $fp; ?>
                        <div class="text-[11px] text-amber-700 font-semibold"><?= rtrim(rtrim(number_format($np, 2, '.', ''), '0'), '.') ?> <?= esc(mb_strtolower((string) $d['presentacion'])) ?> × <?= rtrim(rtrim(number_format($fp, 2, '.', ''), '0'), '.') ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="px-4 py-3 text-right font-medium <?= (float)$d['cantidad_recibida'] > 0 ? 'text-emerald-700' : 'text-gray-400' ?>">
                        <?= number_format((float)($d['cantidad_recibida'] ?? 0), 2) ?>
                    </td>
                    <?php if ($hayParcial): ?>
                    <td class="px-4 py-3 text-right font-medium <?= $pendiente > 0 ? 'text-amber-700' : 'text-gray-400' ?>">
                        <?= $pendiente > 0 ? number_format($pendiente, 2) : '—' ?>
                    </td>
                    <?php endif; ?>
                    <?php if (ver_costos()): ?>
                    <td class="px-4 py-3 text-right text-gray-600">$<?= number_format((float)($d['costo'] ?? 0), 2) ?></td>
                    <td class="px-4 py-3 text-right font-semibold text-gray-800">$<?= number_format((float)($d['total_linea'] ?? 0), 2) ?>
                        <?php if ((float) ($d['itbms'] ?? 0) > 0): ?><div class="text-[11px] font-normal text-sky-600">+ ITBMS $<?= number_format((float) $d['itbms'], 2) ?></div><?php endif; ?>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if (ver_costos()): ?>
            <tfoot class="bg-gray-50 border-t-2 border-gray-100">
                <?php $cols = $hayParcial ? 6 : 5; ?>
                <tr><td colspan="<?= $cols ?>" class="px-4 py-2 text-right text-xs text-gray-500">Subtotal</td><td class="px-4 py-2 text-right font-medium text-sm">$<?= number_format((float)($compra['monto_subtotal'] ?? 0), 2) ?></td></tr>
                <tr><td colspan="<?= $cols ?>" class="px-4 py-2 text-right text-xs text-gray-500">ITBMS</td><td class="px-4 py-2 text-right font-medium text-sm">$<?= number_format((float)($compra['monto_itbms'] ?? 0), 2) ?></td></tr>
                <tr><td colspan="<?= $cols ?>" class="px-4 py-3 text-right font-bold text-gray-800">Total</td><td class="px-4 py-3 text-right font-bold text-xl text-gray-900">$<?= number_format((float)($compra['monto_total'] ?? 0), 2) ?></td></tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if (($compra['estado'] ?? '') === 'pendiente' && \App\Libraries\Auth::can('compras.crear')): ?>
<!-- Anular una orden pendiente sin nada recibido -->
<div id="modal-anular-compra" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <form method="POST" action="/compras/<?= (int) $compra['compra_id'] ?>/anular" class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6"
          onsubmit="return Dialogo.enviar(event, '¿Anular la compra <?= esc($compra['numero_factura'], 'js') ?>? No se puede deshacer.')">
        <?= csrf_field() ?>
        <h3 class="text-lg font-bold text-gray-800 mb-1">Anular compra <?= esc($compra['numero_factura']) ?></h3>
        <p class="text-sm text-gray-500 mb-4">Queda como <b>anulada</b> con el motivo. No entró nada al inventario, así que el stock no cambia.</p>
        <label class="block text-sm font-medium text-gray-700 mb-1">Motivo</label>
        <select name="motivo" class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm mb-2"
                onchange="document.getElementById('anular-otro').classList.toggle('hidden', this.value !== 'otro')">
            <option value="Compra duplicada">Compra duplicada (se registró dos veces)</option>
            <option value="Se registró por error">Se registró por error</option>
            <option value="El proveedor no entregó">El proveedor no entregó</option>
            <option value="otro">Otro motivo…</option>
        </select>
        <input type="text" name="motivo_otro" id="anular-otro" maxlength="200" placeholder="Escribe el motivo" class="hidden w-full px-3 py-2 border border-gray-300 rounded-lg text-sm mb-2">
        <div class="flex gap-3 justify-end mt-3">
            <button type="button" onclick="document.getElementById('modal-anular-compra').classList.add('hidden')" class="px-4 py-2 border border-gray-300 rounded-lg text-sm text-gray-600 hover:bg-gray-50">Cancelar</button>
            <button type="submit" class="px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-semibold hover:bg-red-700"><i class="fas fa-ban mr-1"></i>Anular compra</button>
        </div>
    </form>
</div>
<?php endif; ?>

<?php $this->endSection(); ?>
