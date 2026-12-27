<?php
/** Pestaña "Abonos" del cliente: todos sus cobros, más reciente arriba. Recibe $abonos, $anulados y $sucursalActiva. */
$abonos = $abonos ?? [];
$anulados = $anulados ?? [];
$puedeAnular = \App\Libraries\Auth::can('cobros.anular');
$sucursalActiva = (int) ($sucursalActiva ?? 0);
$dinero = fn ($n) => '$' . number_format((float) $n, 2);
$colorForma = ['EFECTIVO' => 'bg-emerald-500', 'YAPPY' => 'bg-sky-500', 'TRANSFERENCIA' => 'bg-indigo-500', 'TARJETA' => 'bg-violet-500', 'CHEQUE' => 'bg-amber-500'];
$etiqueta = fn ($f) => \App\Libraries\CobroService::etiqueta((string) $f);
// Los cobros de SIN_DINERO (devolución de producto, saldo inicial) no son dinero recibido: no suman
$conDinero = array_filter($abonos, fn ($a) => !in_array($a['forma_pago'], \App\Libraries\CobroService::SIN_DINERO, true));
$totalAbonado = array_sum(array_column($conDinero, 'monto'));

/** Líneas "a qué se aplicó" + devuelto al cliente, para escritorio y tarjeta. */
$aplicadoHtml = function (array $ab) use ($sucursalActiva, $dinero): string {
    $h = '';
    $suma = 0.0;
    foreach ($ab['aplicado'] as $a) {
        $suma += (float) $a['monto'];
        $esSaldo = !empty($a['saldo_id']) && empty($a['venta_id']);
        $num = $esSaldo ? ($a['saldo_numero'] ?? 'SA') : ($a['numero_factura'] ?? 'Factura');
        $h .= '<div class="text-xs">';
        if (!$esSaldo && (int) ($a['venta_sucursal'] ?? 0) === $sucursalActiva) {
            $h .= '<a href="/ventas/venta/' . (int) $a['venta_id'] . '" class="text-sky-600 hover:text-sky-700 font-bold">' . esc($num) . '</a>';
        } else {
            $h .= '<span class="font-bold text-gray-700">' . esc($num) . '</span>';
        }
        $h .= ' <span class="text-gray-500">' . $dinero($a['monto']) . '</span>';
        if (!empty($a['de_favor'])) $h .= ' <span class="text-emerald-600">(saldo a favor)</span>';
        $h .= '</div>';
    }
    if ((float) ($ab['a_favor'] ?? 0) > 0.004) {
        $h .= '<div class="text-xs text-emerald-600 font-semibold">Queda a favor ' . $dinero($ab['a_favor']) . '</div>';
    }
    if ((float) ($ab['favor_devuelto'] ?? 0) > 0.004) {
        $h .= '<div class="text-xs text-amber-600 font-semibold">Devuelto del saldo a favor ' . $dinero($ab['favor_devuelto']) . '</div>';
    }
    $resto = round((float) $ab['monto'] - $suma - (float) ($ab['a_favor'] ?? 0) - (float) ($ab['favor_devuelto'] ?? 0), 2);
    if ($resto > 0.004) {
        $h .= '<div class="text-xs text-amber-600 font-semibold">Devuelto al cliente ' . $dinero($resto) . '</div>';
    }
    return $h !== '' ? $h : '<span class="text-xs text-gray-400">—</span>';
};
$comprobanteHtml = fn (array $ab): string => !empty($ab['comprobante'])
    ? '<a href="/m/api/cobro/' . (int) $ab['cobro_id'] . '/comprobante" target="_blank" rel="noopener" class="text-sky-600 hover:text-sky-700" title="Ver comprobante">📎</a>'
    : '<span class="text-gray-300">—</span>';
$botonAnular = fn (array $ab): string => '<button type="button" onclick="abrirAnularAbono(this)" data-abono="'
    . esc(json_encode(\App\Libraries\EstadoCuenta::datosAnular($ab), JSON_UNESCAPED_UNICODE), 'attr')
    . '" class="text-xs text-red-500 hover:text-red-700 font-semibold">Anular</button>';
$anuladoTxt = fn (array $a): string => 'Anulado ' . date('d/m/Y', strtotime($a['anulado_en'])) . ' por ' . ($a['anulo'] ?? '—') . ': ' . $a['motivo'];
?>
<?php if (empty($abonos) && empty($anulados)): ?>
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm px-5 py-10 text-center text-sm text-gray-400">Este cliente no ha hecho abonos</div>
<?php elseif (!empty($abonos)): ?>
<!-- Escritorio -->
<div class="hidden sm:block bg-white rounded-2xl border border-gray-100 shadow-sm overflow-x-auto">
    <table class="w-full text-sm">
        <thead>
            <tr class="text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                <th class="px-5 py-3.5 bg-gray-50/80">Fecha</th>
                <th class="px-5 py-3.5 bg-gray-50/80">Recibo</th>
                <th class="px-5 py-3.5 bg-gray-50/80 text-right">Monto</th>
                <th class="px-5 py-3.5 bg-gray-50/80">Forma de pago</th>
                <th class="px-5 py-3.5 bg-gray-50/80">Aplicado a</th>
                <th class="px-5 py-3.5 bg-gray-50/80">Tienda</th>
                <th class="px-5 py-3.5 bg-gray-50/80">Registró</th>
                <th class="px-5 py-3.5 bg-gray-50/80 text-center">Comprobante</th>
                <?php if ($puedeAnular): ?><th class="px-5 py-3.5 bg-gray-50/80"></th><?php endif; ?>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
            <?php foreach ($abonos as $ab): ?>
            <tr class="hover:bg-sky-50/40 transition-colors align-top">
                <td class="px-5 py-3 text-xs text-gray-500 whitespace-nowrap"><?= esc(date('d/m/Y H:i', strtotime($ab['fecha']))) ?></td>
                <td class="px-5 py-3 font-bold"><?= esc($ab['numero'] ?? '') ?></td>
                <td class="px-5 py-3 text-right font-bold text-emerald-600"><?= $dinero($ab['monto']) ?></td>
                <td class="px-5 py-3">
                    <span class="px-2.5 py-1 rounded-full text-xs font-bold text-white <?= esc($colorForma[$ab['forma_pago']] ?? 'bg-slate-400', 'attr') ?>"><?= esc(in_array($ab['forma_pago'], \App\Libraries\CobroService::SIN_DINERO, true) ? $etiqueta($ab['forma_pago']) : $ab['forma_pago']) ?></span>
                    <?php if (!empty($ab['referencia'])): ?><div class="text-xs text-gray-400 mt-1"><?= esc($ab['referencia']) ?></div><?php endif; ?>
                </td>
                <td class="px-5 py-3"><?= $aplicadoHtml($ab) ?></td>
                <td class="px-5 py-3 text-xs text-gray-500"><?= esc($ab['tienda'] ?? '') ?></td>
                <td class="px-5 py-3 text-xs text-gray-500"><?= esc($ab['registro'] ?? '') ?></td>
                <td class="px-5 py-3 text-center"><?= $comprobanteHtml($ab) ?></td>
                <?php if ($puedeAnular): ?><td class="px-5 py-3 text-right"><?= $botonAnular($ab) ?></td><?php endif; ?>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="bg-gray-50/80 font-bold">
                <td class="px-5 py-3" colspan="2">Total abonado (<?= count($conDinero) ?>)</td>
                <td class="px-5 py-3 text-right text-emerald-600"><?= $dinero($totalAbonado) ?></td>
                <td colspan="<?= $puedeAnular ? 6 : 5 ?>"></td>
            </tr>
        </tfoot>
    </table>
</div>

<!-- Teléfono: una tarjeta por abono -->
<div class="sm:hidden space-y-3">
    <?php foreach ($abonos as $ab): ?>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-4">
        <div class="flex items-start justify-between gap-2">
            <div>
                <div class="font-bold text-gray-800"><?= esc($ab['numero'] ?? '') ?></div>
                <div class="text-xs text-gray-400"><?= esc(date('d/m/Y H:i', strtotime($ab['fecha']))) ?></div>
            </div>
            <div class="text-right">
                <div class="font-bold text-emerald-600"><?= $dinero($ab['monto']) ?></div>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold text-white <?= esc($colorForma[$ab['forma_pago']] ?? 'bg-slate-400', 'attr') ?>"><?= esc(in_array($ab['forma_pago'], \App\Libraries\CobroService::SIN_DINERO, true) ? $etiqueta($ab['forma_pago']) : $ab['forma_pago']) ?></span>
            </div>
        </div>
        <?php if (!empty($ab['referencia'])): ?><div class="text-xs text-gray-400 mt-1">Ref: <?= esc($ab['referencia']) ?></div><?php endif; ?>
        <div class="mt-2"><div class="text-[11px] uppercase text-gray-400 font-bold">Aplicado a</div><?= $aplicadoHtml($ab) ?></div>
        <div class="mt-2 flex items-center justify-between text-xs text-gray-500">
            <span><?= esc($ab['tienda'] ?? '') ?> · <?= esc($ab['registro'] ?? '') ?></span>
            <?= $comprobanteHtml($ab) ?>
        </div>
        <?php if ($puedeAnular): ?><div class="mt-2 text-right"><?= $botonAnular($ab) ?></div><?php endif; ?>
    </div>
    <?php endforeach; ?>
    <div class="bg-gray-50 rounded-2xl border border-gray-100 p-4 flex justify-between font-bold">
        <span>Total abonado (<?= count($conDinero) ?>)</span>
        <span class="text-emerald-600"><?= $dinero($totalAbonado) ?></span>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($anulados)): ?>
<!-- Anulados: solo constancia, no suman ni cuentan -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm mt-4 divide-y divide-gray-50">
    <div class="px-5 py-3 text-xs font-bold text-gray-400 uppercase tracking-wider">Abonos anulados</div>
    <?php foreach ($anulados as $an): ?>
    <div class="px-5 py-3 text-gray-400">
        <div class="flex flex-wrap justify-between gap-2 text-sm line-through">
            <span><b><?= esc($an['numero']) ?></b> · <?= esc(date('d/m/Y H:i', strtotime($an['fecha']))) ?> · <?= esc($an['forma_pago']) ?><?= !empty($an['referencia']) ? ' · ' . esc($an['referencia']) : '' ?> · <?= esc($an['tienda'] ?? '') ?></span>
            <span class="font-bold"><?= $dinero($an['monto']) ?></span>
        </div>
        <div class="text-xs mt-0.5"><?= esc($anuladoTxt($an)) ?></div>
    </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>
