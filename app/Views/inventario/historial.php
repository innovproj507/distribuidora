<?php
/**
 * Historial de un producto (pestañas del producto): ventas, cotizaciones, compras, traslados y ajustes de cantidad.
 * @var string $tipo 'ventas' | 'cotizaciones' | 'compras' | 'traslados' | 'ajustes'
 * @var array $producto $filas $resumen
 * @var int $productoId
 * @var string $desde $hasta
 */
$this->extend('layouts/app');
$this->section('content');

$nombre = (string) ($producto['nombre'] ?? '');
$m      = fn ($v) => '$' . number_format((float) $v, 2);
$n      = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
$pill   = fn (string $txt, string $cls, string $ico) => '<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-bold whitespace-nowrap ' . $cls . '"><i class="fas ' . $ico . ' text-[10px]"></i> ' . $txt . '</span>';
$th     = 'px-4 py-3 text-xs font-bold text-white uppercase tracking-wider';
$textos = [
    'ventas'       => ['Ventas',                'ventas',        'vendidas (sin anuladas ni devueltas)'],
    'cotizaciones' => ['Cotizaciones',          'cotizaciones',  'cotizadas'],
    'compras'      => ['Compras',               'compras',       'compradas (sin canceladas)'],
    'traslados'    => ['Traslados',             'traslados',     'trasladadas'],
    'ajustes'      => ['Ajustes de cantidad',   'ajustes',       'de diferencia neta'],
];
[$tituloTipo, $plural, $detalleUnid] = $textos[$tipo];
$colspan = ['ventas' => 9, 'cotizaciones' => 8, 'compras' => 8, 'traslados' => 7, 'ajustes' => 6][$tipo];
?>
<div class="w-full" style="font-family:'Ubuntu','Inter',sans-serif">
<div class="bg-white border border-gray-200 rounded-md overflow-hidden mb-4">
    <?= view('inventario/_tabs_producto', ['productoId' => $productoId, 'activa' => $tipo]) ?>

    <div class="flex flex-wrap items-center justify-between gap-3 px-4 py-2.5 border-b border-gray-200" style="background:#f9f9f9">
        <h1 class="flex items-center gap-2 font-bold text-lg" style="color:#14532d"><i class="far fa-file-lines"></i><?= esc($nombre) ?></h1>
        <button type="button" onclick="window.print()" class="print:hidden inline-flex items-center gap-1.5 px-3 h-8 border border-gray-300 rounded text-sm text-gray-600 hover:bg-gray-100"><i class="fas fa-print"></i> Imprimir</button>
    </div>
    <div class="px-4 py-2.5 border-b border-gray-200 text-sm text-gray-700" style="background:#f5f5f5"><?= esc($tituloTipo) ?></div>

    <div class="p-4">
        <form method="get" class="flex flex-wrap items-end gap-3 mb-3 print:hidden">
            <div>
                <label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-calendar-day mr-1"></i>Desde</label>
                <input type="date" name="desde" value="<?= esc($desde, 'attr') ?>" class="py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-calendar-day mr-1"></i>Hasta</label>
                <input type="date" name="hasta" value="<?= esc($hasta, 'attr') ?>" class="py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none">
            </div>
            <button type="submit" class="inline-flex items-center gap-1.5 px-4 h-9 text-white rounded text-sm font-semibold" style="background:#14532d"><i class="fas fa-filter"></i> Filtrar</button>
        </form>
        <p class="mb-3 text-sm text-gray-600">
            <b><?= (int) $resumen['movimientos'] ?></b> <?= $plural ?> ·
            <b><?= $n($resumen['unidades']) ?></b> unidades <?= $detalleUnid ?>
            <?php if ($resumen['monto'] !== null): ?> · <b><?= $m($resumen['monto']) ?></b><?php endif; ?>
            <?php if (count($filas) >= 500): ?><span class="text-amber-600">· se muestran las 500 más recientes; usa las fechas para acotar</span><?php endif; ?>
        </p>

        <div class="overflow-x-auto border border-gray-200">
        <table class="w-full text-sm">
            <thead style="background:#14532d">
                <tr class="text-left">
                <?php if ($tipo === 'ventas'): ?>
                    <th class="<?= $th ?>">Fecha</th><th class="<?= $th ?>">Factura</th><th class="<?= $th ?>">Cliente</th><th class="<?= $th ?>">Facturador</th><th class="<?= $th ?>">Depósito</th>
                    <th class="<?= $th ?> text-right">Cantidad</th><th class="<?= $th ?> text-right">Precio</th><th class="<?= $th ?> text-right">Total</th><th class="<?= $th ?> text-center">Estado</th>
                <?php elseif ($tipo === 'cotizaciones'): ?>
                    <th class="<?= $th ?>">Fecha</th><th class="<?= $th ?>">Cotización</th><th class="<?= $th ?>">Cliente</th><th class="<?= $th ?>">Vendedor</th>
                    <th class="<?= $th ?> text-right">Cantidad</th><th class="<?= $th ?> text-right">Precio</th><th class="<?= $th ?> text-right">Total</th><th class="<?= $th ?> text-center">Estado</th>
                <?php elseif ($tipo === 'compras'): ?>
                    <th class="<?= $th ?>">Fecha</th><th class="<?= $th ?>">Compra</th><th class="<?= $th ?>">Proveedor</th><th class="<?= $th ?>">Depósito</th>
                    <th class="<?= $th ?> text-right">Cantidad</th><th class="<?= $th ?> text-right">Costo</th><th class="<?= $th ?> text-right">Total</th><th class="<?= $th ?> text-center">Estado</th>
                <?php elseif ($tipo === 'traslados'): ?>
                    <th class="<?= $th ?>">Fecha</th><th class="<?= $th ?>">Traslado</th><th class="<?= $th ?>">Origen</th><th class="<?= $th ?>">Destino</th>
                    <th class="<?= $th ?> text-right">Cantidad</th><th class="<?= $th ?> text-right">Recibida</th><th class="<?= $th ?> text-center">Estado</th>
                <?php else: ?>
                    <th class="<?= $th ?>">Fecha</th><th class="<?= $th ?>">Depósito</th><th class="<?= $th ?>">Usuario</th><th class="<?= $th ?>">Motivo</th>
                    <th class="<?= $th ?> text-right">Antes → Después</th><th class="<?= $th ?> text-right">Diferencia</th>
                <?php endif; ?>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
            <?php foreach ($filas as $f): ?>
                <?php if ($tipo === 'ventas'): $anulada = $f['estado'] === 'anulada'; ?>
                <tr class="<?= $anulada ? 'opacity-60' : '' ?>">
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= date('d/m/Y H:i', strtotime((string) $f['fecha'])) ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap"><a href="/ventas/venta/<?= (int) $f['venta_id'] ?>" class="font-bold hover:underline" style="color:#14532d"><?= esc($f['numero_factura']) ?></a></td>
                    <td class="px-4 py-2.5 text-gray-800"><?= esc($f['cliente'] ?: 'Consumidor Final') ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= !empty($f['facturador']) ? esc($f['facturador']) : '<span class="text-gray-300">—</span>' ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= esc($f['deposito'] ?? '—') ?></td>
                    <td class="px-4 py-2.5 text-right font-semibold"><?= $n($f['cantidad']) ?><?= (float) $f['cantidad_devuelta'] > 0 ? ' <span class="text-xs text-rose-500" title="Devueltas">(-' . $n($f['cantidad_devuelta']) . ')</span>' : '' ?></td>
                    <td class="px-4 py-2.5 text-right text-gray-600"><?= $m($f['precio']) ?></td>
                    <td class="px-4 py-2.5 text-right font-bold <?= $anulada ? 'line-through text-gray-400' : 'text-gray-900' ?>"><?= $m($f['total_linea']) ?></td>
                    <td class="px-4 py-2.5 text-center"><?php
                        echo match ($f['estado']) {
                            'anulada'   => $pill('Anulada', 'bg-red-100 text-red-600', 'fa-ban'),
                            'pendiente' => $pill('Pendiente', 'bg-amber-100 text-amber-700', 'fa-clock'),
                            default     => $pill('Pagada', 'bg-emerald-100 text-emerald-700', 'fa-check'),
                        }; ?></td>
                </tr>
                <?php elseif ($tipo === 'cotizaciones'): ?>
                <tr>
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= date('d/m/Y H:i', strtotime((string) $f['fecha'])) ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap"><a href="/ventas/cotizaciones/<?= (int) $f['cotizacion_id'] ?>" class="font-bold hover:underline" style="color:#14532d"><?= esc($f['numero']) ?></a></td>
                    <td class="px-4 py-2.5 text-gray-800"><?= esc($f['cliente'] ?: 'Consumidor Final') ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= !empty($f['vendedor']) ? esc($f['vendedor']) : '<span class="text-gray-300">—</span>' ?></td>
                    <td class="px-4 py-2.5 text-right font-semibold"><?= $n($f['cantidad']) ?></td>
                    <td class="px-4 py-2.5 text-right text-gray-600"><?= $m($f['precio']) ?></td>
                    <td class="px-4 py-2.5 text-right font-bold text-gray-900"><?= $m($f['total_linea']) ?></td>
                    <td class="px-4 py-2.5 text-center"><?php
                        echo match ($f['estado']) {
                            'convertida' => $pill('Facturada', 'bg-emerald-100 text-emerald-700', 'fa-check'),
                            'aprobada'   => $pill('Aprobada', 'bg-sky-100 text-sky-700', 'fa-thumbs-up'),
                            'rechazada', 'vencida' => $pill(ucfirst((string) $f['estado']), 'bg-red-100 text-red-600', 'fa-ban'),
                            default      => $pill('Pendiente', 'bg-amber-100 text-amber-700', 'fa-clock'),
                        }; ?></td>
                </tr>
                <?php elseif ($tipo === 'compras'): $cancelada = $f['estado'] === 'cancelada'; ?>
                <tr class="<?= $cancelada ? 'opacity-60' : '' ?>">
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= date('d/m/Y', strtotime((string) $f['fecha_compra'])) ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap"><a href="/compras/<?= (int) $f['compra_id'] ?>" class="font-bold hover:underline" style="color:#14532d"><?= esc($f['numero_factura'] ?: '#' . $f['compra_id']) ?></a><?= !empty($f['numero_factura_proveedor']) ? '<div class="text-xs text-gray-400">Fact. prov. ' . esc($f['numero_factura_proveedor']) . '</div>' : '' ?></td>
                    <td class="px-4 py-2.5 text-gray-800"><?= esc($f['proveedor'] ?: '—') ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= esc($f['deposito'] ?? '—') ?></td>
                    <td class="px-4 py-2.5 text-right font-semibold"><?= $n($f['cantidad']) ?></td>
                    <td class="px-4 py-2.5 text-right text-gray-600"><?= $m($f['costo']) ?></td>
                    <td class="px-4 py-2.5 text-right font-bold <?= $cancelada ? 'line-through text-gray-400' : 'text-gray-900' ?>"><?= $m($f['total_linea']) ?></td>
                    <td class="px-4 py-2.5 text-center"><?php
                        echo match ($f['estado']) {
                            'recibida'              => $pill('Recibida', 'bg-emerald-100 text-emerald-700', 'fa-check'),
                            'parcialmente_recibida' => $pill('Parcial', 'bg-sky-100 text-sky-700', 'fa-circle-half-stroke'),
                            'cancelada'             => $pill('Cancelada', 'bg-red-100 text-red-600', 'fa-ban'),
                            default                 => $pill('Pendiente', 'bg-amber-100 text-amber-700', 'fa-clock'),
                        }; ?></td>
                </tr>
                <?php elseif ($tipo === 'traslados'): ?>
                <tr>
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= date('d/m/Y H:i', strtotime((string) $f['fecha_envio'])) ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap"><a href="/inventario/traslados" class="font-bold hover:underline" style="color:#14532d" title="Abrir la lista de traslados">#<?= (int) $f['traslado_id'] ?></a></td>
                    <td class="px-4 py-2.5 text-gray-800"><?= esc($f['origen']) ?></td>
                    <td class="px-4 py-2.5 text-gray-800"><?= esc($f['destino']) ?></td>
                    <td class="px-4 py-2.5 text-right font-semibold"><?= $n($f['cantidad']) ?></td>
                    <td class="px-4 py-2.5 text-right text-gray-600"><?= $f['cantidad_recibida'] !== null ? $n($f['cantidad_recibida']) : '<span class="text-gray-300">—</span>' ?></td>
                    <td class="px-4 py-2.5 text-center"><?php
                        echo match ($f['estado']) {
                            'recibido'    => $pill('Recibido', 'bg-emerald-100 text-emerald-700', 'fa-check'),
                            'en_transito' => $pill('En tránsito', 'bg-amber-100 text-amber-700', 'fa-truck-moving'),
                            'cancelado'   => $pill('Cancelado', 'bg-red-100 text-red-600', 'fa-ban'),
                            default       => $pill(ucfirst(str_replace('_', ' ', (string) $f['estado'])), 'bg-gray-100 text-gray-600', 'fa-clock'),
                        }; ?></td>
                </tr>
                <?php else: $dif = (float) $f['saldo_nuevo'] - (float) $f['saldo_anterior']; ?>
                <tr>
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= date('d/m/Y H:i', strtotime((string) $f['fecha_registro'])) ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= esc($f['deposito']) ?></td>
                    <td class="px-4 py-2.5 whitespace-nowrap text-gray-600"><?= !empty($f['usuario']) ? esc($f['usuario']) : '<span class="text-gray-300">—</span>' ?></td>
                    <td class="px-4 py-2.5 text-gray-800"><?= esc((string) $f['motivo']) ?></td>
                    <td class="px-4 py-2.5 text-right text-gray-600"><?= $n($f['saldo_anterior']) ?> → <b><?= $n($f['saldo_nuevo']) ?></b></td>
                    <td class="px-4 py-2.5 text-right font-bold <?= $dif < 0 ? 'text-red-600' : 'text-emerald-600' ?>"><?= ($dif > 0 ? '+' : '') . $n($dif) ?></td>
                </tr>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if (!$filas): ?>
                <tr><td colspan="<?= $colspan ?>" class="px-4 py-10 text-center text-sm text-gray-400"><i class="fas fa-inbox text-2xl text-gray-300 block mb-2"></i>Este producto no tiene <?= strtolower($tituloTipo) ?> en este periodo.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
        </div>
    </div>
</div>
</div>
<?php $this->endSection(); ?>
