<?php
/**
 * Layout de la PWA móvil (/m) — diseño tomado de la app arango
 * (header con degradado, tarjetas, barra inferior y botón central de vender).
 *
 * Variables: $page_title, $headerTitle, $activeTab ('inicio'|'inventario'|'vender'|'clientes'|'mas')
 */
use App\Libraries\Auth;
$headerTitle = $headerTitle ?? ($page_title ?? 'Distribuidora');
$activeTab   = $activeTab ?? '';
$navClase    = fn (string $tab) => $tab === $activeTab ? 'navbtn active' : 'navbtn';
$rolEtiquetas = ['superadmin' => 'Propietario', 'superuser' => 'Propietario', 'admin' => 'Administrador', 'gerente' => 'Gerente', 'encargado' => 'Encargado', 'supervisor' => 'Supervisor',
                 'cajero' => 'Cajero', 'vendedor' => 'Vendedor', 'comprador' => 'Comprador', 'auditor' => 'Auditor'];
$rolTexto    = $rolEtiquetas[Auth::rol()] ?? ucfirst((string) Auth::rol());
$tiendaNombre = $sucursal_actual['nombre'] ?? ($deposito_actual['nombre'] ?? '');
$tiendaAzul   = tienda_azul($sucursal_actual ?? null);
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, viewport-fit=cover">
<meta name="theme-color" content="<?= $tiendaAzul ? '#0A2F66' : '#0A4D2A' ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="csrf-token" content="<?= esc($csrf_token) ?>">
<title><?= esc($page_title ?? 'Distribuidora') ?></title>

<link rel="manifest" href="/m/manifest.webmanifest">
<link rel="icon" href="/movil/icons/icon-192.png?v=2">
<link rel="apple-touch-icon" href="/movil/icons/icon-192.png?v=2">

<script src="https://cdn.tailwindcss.com"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=IBM+Plex+Mono:wght@400;500;600&family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="/movil/app.css?v=10">
<?= !empty($embebido) ? $this->renderSection('extra_css') : '' ?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>
<body class="pb-24<?= !empty($embebido) ? ' web-embebido' : '' ?><?= $tiendaAzul ? ' tienda-azul' : '' ?>">

<header class="header-grad pt-6 <?= !empty($heroHeader) ? 'pb-14' : 'pb-6' ?> px-5 rounded-b-[30px] safe-top">
  <div class="flex items-center gap-3">
    <?php if (!empty($embebido)): ?>
      <button type="button" onclick="if (history.length > 1) history.back(); else location.href='/m/mas'" class="hdr-btn" aria-label="Volver"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M15 6l-6 6 6 6"/></svg></button>
    <?php else: ?>
      <a href="/m/mas" class="hdr-avatar"><img src="/assets/img/logo-simbolo.png?v=2" alt=""></a>
    <?php endif; ?>
    <a href="/m/mas" class="min-w-0 flex-1 block">
      <h1 class="font-head text-white text-lg font-bold truncate leading-tight"><?= esc($headerTitle) ?>
        <svg class="inline -mt-0.5" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5"><path d="M6 9l6 6 6-6"/></svg></h1>
      <p class="text-xs text-white/75 truncate"><?= esc($rolTexto) ?><?= $tiendaNombre !== '' ? ' · ' . esc($tiendaNombre) : '' ?></p>
    </a>
    <?php if (Auth::can('productos.ver') || Auth::can('inventario.ver')): ?>
      <a href="/m/inventario?buscar=1" class="hdr-btn" aria-label="Buscar producto"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"/><path d="M21 21l-4.3-4.3"/></svg></a>
    <?php endif; ?>
  </div>
</header>

<main class="<?= !empty($embebido) ? 'px-3 pt-4 overflow-x-hidden' : 'px-5 ' . (!empty($heroHeader) ? '-mt-10' : '-mt-4') ?>">
  <?php foreach (['danger' => 'toast-error', 'warning' => 'toast-error', 'success' => 'toast-ok', 'info' => 'toast-ok'] as $tipo => $clase): ?>
    <?php foreach ($flash[$tipo] ?? [] as $mensaje): ?>
      <div class="rounded-xl p-3 mb-3 text-sm" style="<?= $clase === 'toast-error' ? 'background:var(--red-light); color:var(--red)' : 'background:var(--green-light); color:var(--green)' ?>"><?= esc($mensaje) ?></div>
    <?php endforeach; ?>
  <?php endforeach; ?>

  <?= $this->renderSection('content') ?>
</main>

<div class="navbar">
  <?php if (Auth::can('dashboard.ver')): ?>
    <a href="/m/" class="<?= $navClase('inicio') ?>">
      <span class="navico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 12l9-9 9 9M5 10v10h14V10"/></svg></span>
      <span class="text-[10px]">Inicio</span>
      <span class="navline"></span>
    </a>
  <?php endif; ?>
  <?php if (Auth::can('productos.ver') || Auth::can('inventario.ver')): ?>
    <a href="/m/inventario" class="<?= $navClase('inventario') ?>">
      <span class="navico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 7l9-4 9 4-9 4-9-4zM3 7v10l9 4 9-4V7"/></svg></span>
      <span class="text-[10px]">Inventario</span>
      <span class="navline"></span>
    </a>
  <?php endif; ?>
  <?php if (Auth::can('compras.comprar') && !Auth::can('pos.usar')): ?>
    <a href="/m/comprar" class="<?= $navClase('comprar') ?>">
      <span class="navico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.5 3h2l2.4 12.4a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 2-1.5L21 7H6"/></svg></span>
      <span class="text-[10px]">Comprar</span>
      <span class="navline"></span>
    </a>
  <?php endif; ?>
  <div class="w-20"></div>
  <?php if (Auth::can('clientes.ver')): ?>
    <a href="/m/clientes" class="<?= $navClase('clientes') ?>">
      <span class="navico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-6 8-6s8 2 8 6"/></svg></span>
      <span class="text-[10px]">Clientes</span>
      <span class="navline"></span>
    </a>
  <?php endif; ?>
  <a href="/m/mas" class="<?= $navClase('mas') ?>">
    <span class="navico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="5" cy="12" r="1.5"/><circle cx="12" cy="12" r="1.5"/><circle cx="19" cy="12" r="1.5"/></svg></span>
    <span class="text-[10px]">Más</span>
    <span class="navline"></span>
  </a>
</div>

<?php if (Auth::can('pos.usar')): ?>
  <a href="/m/vender" class="fab-center" title="Vender">
    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2"><circle cx="9" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.5 3h2l2.4 12.4a2 2 0 0 0 2 1.6h8.2a2 2 0 0 0 2-1.6L21 8H6"/></svg>
  </a>
<?php endif; ?>

<div id="sheet-backdrop" class="sheet-backdrop" onclick="cerrarSheets()"></div>

<?php if (!empty($embebido)): ?>
<script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<?php endif; ?>
<script src="/assets/js/dialogos.js?v=1"></script>
<script src="/movil/app.js?v=6"></script>
<script>
// Seguro contra caché vieja: si llegó un app.js anterior (le falta desglose), actualiza el service worker y recarga una vez
(function () {
  if (typeof desglose === 'function') return;
  try { if (sessionStorage.getItem('movil_recarga')) return; sessionStorage.setItem('movil_recarga', '1'); } catch (e) { return; }
  const recargar = function () { setTimeout(function () { location.reload(); }, 800); };
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.getRegistration('/m/').then(function (r) { return r ? r.update() : null; }).then(recargar, recargar);
  } else {
    recargar();
  }
})();
</script>
<?= $this->renderSection('extra_js') ?>
</body>
</html>
