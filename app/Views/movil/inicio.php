<?php
use App\Libraries\Auth;
$this->extend('layouts/movil');

$totalSalud = max(1, array_sum($salud));
$gradosOk   = (int) round(360 * $salud['ok'] / $totalSalud);
$gradosBajo = (int) round(360 * $salud['bajo'] / $totalSalud);
$anillo = sprintf(
    'conic-gradient(var(--green) 0deg %1$ddeg, var(--orange) %1$ddeg %2$ddeg, var(--red) %2$ddeg 360deg)',
    $gradosOk,
    $gradosOk + $gradosBajo
);
$porReabastecer = $salud['bajo'] + $salud['agotado'];

$estadoVenta = [
    'pagada'    => ['Pagada',    'var(--green-light)',  'var(--green)'],
    'pendiente' => ['Crédito',   'var(--orange-light)', 'var(--orange)'],
    'anulada'   => ['Anulada',   'var(--red-light)',    'var(--red)'],
];
?>
<?php $this->section('content'); ?>

<?php
$hoy  = (float) $ventasHoy['total'];
$dif  = $ventasAyer > 0 ? (($hoy - $ventasAyer) / $ventasAyer) * 100 : ($hoy > 0 ? 100 : 0);
$sube = $dif >= 0;
?>
<!-- Resumen del día, montado sobre el encabezado -->
<div class="hero mb-5">
  <div class="flex items-start justify-between gap-3">
    <div>
      <p class="font-head text-base font-semibold">Tu negocio hoy</p>
      <p class="font-mono text-3xl font-semibold mt-1"><?= '$' . number_format($hoy, 2) ?></p>
      <p class="text-xs mt-0.5" style="color:var(--ink-soft)">Ventas hoy · <?= (int) $ventasHoy['cantidad'] ?> venta<?= (int) $ventasHoy['cantidad'] === 1 ? '' : 's' ?></p>
    </div>
    <div class="text-right flex-shrink-0">
      <p class="text-[11px]" style="color:var(--ink-soft)">vs ayer</p>
      <span class="pill <?= $sube ? 'pill-up' : 'pill-down' ?>"><?= $sube ? '↑' : '↓' ?> <?= number_format(abs($dif), 1) ?>%</span>
    </div>
  </div>
  <div class="grid grid-cols-2 gap-3 mt-4 pt-4 border-t" style="border-color:var(--line)">
    <div>
      <p class="font-mono text-lg font-semibold" style="color:var(--navy)"><?= '$' . number_format($ventasMes, 2) ?></p>
      <p class="text-xs" style="color:var(--ink-soft)">Ventas de <?= ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'][(int) date('n') - 1] ?></p>
    </div>
    <?php if (Auth::can('clientes.ver')): ?>
    <a href="/m/cobrar" class="block text-right">
      <p class="font-mono text-lg font-semibold" style="color:var(--orange)"><?= '$' . number_format($porCobrar, 2) ?></p>
      <p class="text-xs" style="color:var(--ink-soft)">Por cobrar →</p>
    </a>
    <?php endif; ?>
  </div>
  <?php if (Auth::can('pos.usar')): ?>
  <a href="/m/vender" class="btn-hero mt-4">
    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.5 3h2l2.4 12.4a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 2-1.6L21 8H6"/></svg>
    Registrar venta
  </a>
  <?php endif; ?>
</div>

<?php if (!empty($trasladosPorRecibir)): ?>
<a href="/m/traslados" class="card block mb-3" style="border:2px solid var(--navy)">
  <div class="flex items-center justify-between gap-3">
    <div>
      <p class="font-head text-base font-semibold leading-snug"><?= $trasladosPorRecibir ?> traslado<?= $trasladosPorRecibir === 1 ? '' : 's' ?> por recibir</p>
      <p class="text-xs mt-1 font-medium" style="color:var(--navy)">Contar y recibir la mercancía →</p>
    </div>
    <div class="w-14 h-14 rounded-2xl flex items-center justify-center text-3xl flex-shrink-0" style="background:var(--navy-light)">🚤</div>
  </div>
</a>
<?php endif; ?>

<?php if ($porReabastecer > 0 && (Auth::can('productos.ver') || Auth::can('inventario.ver'))): ?>
<a href="/m/inventario?stock_bajo=1" class="card block mb-3">
  <div class="flex items-center justify-between gap-3">
    <div>
      <p class="font-head text-base font-semibold leading-snug"><?= $porReabastecer ?> producto<?= $porReabastecer === 1 ? '' : 's' ?> necesita<?= $porReabastecer === 1 ? '' : 'n' ?> reabasto</p>
      <p class="text-xs mt-1 font-medium" style="color:var(--navy)">Revisar stock bajo →</p>
    </div>
    <div class="w-14 h-14 rounded-2xl flex items-center justify-center text-3xl flex-shrink-0" style="background:var(--orange-light)">📦</div>
  </div>
</a>
<?php endif; ?>

<h2 class="font-head text-base font-semibold mb-3 mt-5">Todo lo que puedes hacer</h2>
<div class="grid grid-cols-3 gap-3 mb-5">
  <?php
  // Iconos de línea (mismo trazo en todos), en círculo verde claro
  $ic = [
    'box'   => '<path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"/><path d="M3 8l9 5 9-5M12 13v8"/>',
    'inbox' => '<path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5h13L22 12v6a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-6l3.5-7z"/>',
    'user'  => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/>',
    'cash'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v10M15 9.5c0-1.4-1.3-2-3-2s-3 .8-3 2 1.3 1.8 3 2 3 .8 3 2-1.3 2-3 2-3-.7-3-2"/>',
    'file'  => '<path d="M14 3H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V9l-6-6z"/><path d="M14 3v6h6M8 13h8M8 17h8"/>',
    'wallet'=> '<rect x="3" y="6" width="18" height="14" rx="2"/><path d="M3 10h18M16 15h2"/>',
    'clip'  => '<rect x="6" y="4" width="12" height="17" rx="2"/><path d="M9 4h6v3H9zM9 12h6M9 16h4"/>',
    'check' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 12l3 3 5-6"/>',
    'cart'  => '<circle cx="9" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.5 3h2l2.4 12.4a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 2-1.5L21 7H6"/>',
    'truck' => '<path d="M1 6h13v10H1zM14 10h4l4 3v3h-8"/><circle cx="6" cy="18" r="2"/><circle cx="17" cy="18" r="2"/>',
  ];
  $accesos = [
    ['productos.ver|inventario.ver', '/m/inventario', 'box',    'Productos'],
    ['compras.ver',                  '/m/compras',    'inbox',  'Compras'],
    ['compras.comprar',              '/m/comprar',    'cart',   'Comprar'],
    ['clientes.ver',                 '/m/clientes',   'user',   'Clientes'],
    ['clientes.ver',                 '/m/cobrar',     'cash',   'Por cobrar'],
    ['ventas.ver',                   '/m/ventas',     'file',   'Historial'],
    ['caja.usar',                    '/m/caja',       'wallet', 'Mi caja'],
    ['pedidos.crear',                '/m/pedidos',    'clip',   'Pedidos'],
    ['conteos.crear',                '/m/conteos',    'check',  'Conteos'],
    ['traslados.ver',                '/m/traslados',  'truck',  'Traslados'],
  ];
  foreach ($accesos as [$perm, $url, $icono, $texto]):
      $ok = false;
      foreach (explode('|', $perm) as $pp) { if (Auth::can($pp)) { $ok = true; break; } }
      if (!$ok) continue; ?>
    <a href="<?= $url ?>" class="tile">
      <span class="tile-ico"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round"><?= $ic[$icono] ?></svg></span>
      <span class="t"><?= $texto ?></span>
    </a>
  <?php endforeach; ?>
</div>

<div class="card flex items-center gap-4 mb-6">
  <div class="ring" style="background:<?= $anillo ?>">
    <div class="ring-inner">
      <span class="font-mono text-sm font-semibold"><?= array_sum($salud) ?></span>
      <span class="text-[9px]" style="color:var(--ink-soft)">productos</span>
    </div>
  </div>
  <div class="flex-1 flex flex-col gap-1.5 text-xs">
    <div class="flex items-center justify-between"><span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full" style="background:var(--green)"></span>Stock ok</span><span class="font-mono font-medium"><?= $salud['ok'] ?></span></div>
    <div class="flex items-center justify-between"><span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full" style="background:var(--orange)"></span>Stock bajo</span><span class="font-mono font-medium"><?= $salud['bajo'] ?></span></div>
    <div class="flex items-center justify-between"><span class="flex items-center gap-1.5"><span class="w-2 h-2 rounded-full" style="background:var(--red)"></span>Agotado</span><span class="font-mono font-medium"><?= $salud['agotado'] ?></span></div>
    <?php if (ver_costos()): ?>
      <div class="flex items-center justify-between pt-1.5 mt-0.5 border-t" style="border-color:var(--line)">
        <span style="color:var(--ink-soft)">Valor en inventario</span>
        <span class="font-mono font-medium"><?= '$' . number_format($valorInventario, 2) ?></span>
      </div>
    <?php endif; ?>
  </div>
</div>

<h2 class="font-head text-sm font-semibold mb-2">Últimas ventas</h2>
<div class="flex flex-col gap-2 mb-4">
  <?php if (empty($ultimasVentas)): ?>
    <p class="text-sm" style="color:var(--ink-soft)">Todavía no hay ventas registradas.</p>
  <?php endif; ?>
  <?php foreach ($ultimasVentas as $v): $ev = $estadoVenta[$v['estado']] ?? [ucfirst((string) $v['estado']), 'var(--line)', 'var(--ink-soft)']; ?>
    <a href="/m/ventas?venta=<?= (int) $v['venta_id'] ?>" class="card !p-3 flex items-center gap-3">
      <div class="badge-icon font-semibold" style="background:<?= $ev[1] ?>; color:<?= $ev[2] ?>">$</div>
      <div class="flex-1 min-w-0">
        <p class="text-sm font-medium truncate"><?= esc($v['cliente_nombre'] ?: 'Consumidor final') ?></p>
        <p class="text-xs" style="color:var(--ink-soft)"><?= esc($v['numero_factura']) ?> · <?= date('d/m H:i', strtotime($v['fecha'])) ?> · <?= esc($ev[0]) ?></p>
      </div>
      <p class="font-mono text-sm font-semibold flex-shrink-0"><?= '$' . number_format((float) $v['total'], 2) ?></p>
    </a>
  <?php endforeach; ?>
</div>

<?php $this->endSection(); ?>
