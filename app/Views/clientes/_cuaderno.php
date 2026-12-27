<?php
/** Cuaderno del cliente (EstadoCuenta::cuaderno). En teléfono cada movimiento va en bloque, sin scroll lateral. */
$dinero   = fn (float $n): string => ($n < -0.004 ? '−$' : '$') . number_format(abs($n), 2);
$verVenta = \App\Libraries\Auth::can('ventas.ver');
$saldoTxt = fn (float $n): string => $n < -0.004 ? 'a favor $' . number_format(-$n, 2) : $dinero($n);
$columnas = 'sm:grid sm:grid-cols-[6rem_minmax(0,1fr)_6rem_6rem_7rem] sm:gap-3';
?>
<?php if (abs($cuaderno['diferencia']) > 0.004): ?>
<div class="rounded-2xl border border-amber-200 bg-amber-50 text-amber-800 text-sm p-4 mb-3">
    <b>El saldo no cuadra.</b> Estos movimientos suman <?= $saldoTxt($cuaderno['saldo']) ?> y la ficha del cliente dice
    <?= $saldoTxt($cuaderno['saldo_cliente']) ?> (diferencia <?= $dinero($cuaderno['diferencia']) ?>).
</div>
<?php endif; ?>

<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-4 text-sm">
    <div class="hidden <?= $columnas ?> px-5 py-3 bg-gray-50/80 text-xs font-bold text-gray-500 uppercase tracking-wider">
        <span>Fecha</span><span>Concepto</span><span class="text-right">Cargo</span><span class="text-right">Abono</span><span class="text-right">Saldo</span>
    </div>
    <div class="divide-y divide-gray-100">
        <?php foreach ($cuaderno['filas'] as $f): $esAbono = $f['abono'] > 0; ?>
        <div class="px-4 sm:px-5 py-3 <?= $columnas ?> <?= $esAbono ? 'bg-emerald-50/50' : '' ?>">
            <div class="text-xs text-gray-400 sm:pt-0.5"><?= date('d/m/Y', strtotime($f['fecha'])) ?></div>
            <div class="min-w-0">
                <p class="font-semibold text-gray-800 break-words">
                    <?= esc($f['concepto']) ?>
                    <?php if ($f['venta_id'] && $verVenta && $f['sucursal_id'] === $sucursalActiva): ?>
                    <a href="/ventas/venta/<?= (int) $f['venta_id'] ?>" class="text-sky-600 hover:text-sky-700 font-bold"><?= esc($f['numero']) ?></a>
                    <?php else: ?>
                    <span class="font-mono text-xs text-gray-500"><?= esc($f['numero']) ?></span>
                    <?php endif; ?>
                </p>
                <?php if ($f['tienda'] || $f['detalle'] !== ''): ?>
                <p class="text-xs text-gray-400"><?= esc(implode(' · ', array_filter([$f['tienda'], $f['detalle']]))) ?></p>
                <?php endif; ?>
                <?php foreach ($f['items'] as $i): ?>
                <p class="flex justify-between gap-2 text-xs text-gray-600 mt-0.5">
                    <span class="min-w-0 break-words"><?= (float) $i['cantidad'] ?> <?= esc(mb_strtolower($i['unidad'])) ?> <?= esc($i['nombre']) ?></span>
                    <span class="font-mono shrink-0"><?= $dinero($i['importe']) ?></span>
                </p>
                <?php endforeach; ?>
            </div>
            <div class="<?= $esAbono ? 'hidden sm:block' : 'flex justify-between mt-2 sm:mt-0 sm:block' ?> sm:text-right">
                <?php if (!$esAbono): ?><span class="sm:hidden text-xs text-gray-400">Cargo</span><span class="font-semibold text-gray-800"><?= $dinero($f['cargo']) ?></span><?php endif; ?>
            </div>
            <div class="<?= $esAbono ? 'flex justify-between mt-2 sm:mt-0 sm:block' : 'hidden sm:block' ?> sm:text-right">
                <?php if ($esAbono): ?><span class="sm:hidden text-xs text-gray-400">Abono</span><span class="font-semibold text-emerald-600"><?= $dinero($f['abono']) ?></span><?php endif; ?>
            </div>
            <div class="flex justify-between sm:block sm:text-right">
                <span class="sm:hidden text-xs text-gray-400">Saldo</span><span class="font-bold <?= $f['saldo'] < -0.004 ? 'text-emerald-600' : 'text-gray-900' ?>"><?= $saldoTxt($f['saldo']) ?></span>
            </div>
        </div>
        <?php endforeach; ?>
        <?php if (empty($cuaderno['filas'])): ?>
        <div class="px-5 py-10 text-center text-gray-400">Sin movimientos a crédito</div>
        <?php endif; ?>
    </div>
    <div class="px-4 sm:px-5 py-4 border-t-2 border-gray-200 bg-gray-50 flex flex-wrap items-end justify-between gap-2">
        <p class="text-xs text-gray-500">Cargos <?= $dinero($cuaderno['cargos']) ?> · Abonos <?= $dinero($cuaderno['abonos']) ?></p>
        <p class="text-right ml-auto">
            <span class="block text-xs font-bold text-gray-500 uppercase"><?= $cuaderno['saldo'] < -0.004 ? 'Saldo a favor' : 'Debe' ?></span>
            <span class="text-3xl font-bold <?= $cuaderno['saldo'] > 0.004 ? 'text-red-600' : 'text-emerald-600' ?>"><?= $dinero(abs($cuaderno['saldo'])) ?></span>
        </p>
    </div>
</div>
