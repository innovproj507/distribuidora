<?php
use App\Libraries\Auth;
use App\Libraries\ModuleManager;

$currentUri = $_SERVER['REQUEST_URI'] ?? '/';

// Teléfono: la pantalla web se muestra dentro del marco de la app móvil (mismas secciones content/extra_js)
if (vista_movil()) {
    $embebido    = true;
    $activeTab   = 'mas';
    $headerTitle = $page_title ?? 'Sistema';
    include APPPATH . 'Views/layouts/movil.php';
    return;
}

// Href del ítem de menú que mejor coincide con la URL actual (el más largo que calce),
// para que rutas anidadas como "/ventas" y "/ventas/cotizaciones" no se marquen ambas
// como activas a la vez — gana la más específica.
function mejorHrefActivo(array $menu, string $current): ?string {
    $mejor = null;
    foreach ($menu as $item) {
        if (($item['type'] ?? '') === 'section') continue;
        $href = $item['href'] ?? null;
        if (!$href) continue;
        $coincide = ($current === $href)
                 || ($href !== '/' && (str_starts_with($current, $href . '/') || str_starts_with($current, $href . '?')));
        if ($coincide && ($mejor === null || strlen($href) > strlen($mejor))) {
            $mejor = $href;
        }
    }
    return $mejor;
}

// Menú lateral estilo clásico: fondo negro, ítems sueltos y grupos que se abren con flecha (como el sistema anterior).
// Cada "section" del manifest se vuelve un grupo; la sección "Principal" queda como ítems sueltos arriba.
function menuItemVisible(array $item): bool {
    if (($item['type'] ?? '') === 'section') return false;
    if (!empty($item['permission']) && !\App\Libraries\Auth::can($item['permission'])) return false;
    if (!empty($item['superuser']) && !\App\Libraries\Auth::isSuperuser()) return false;
    return true;
}

/** @return array<int, array{label:string, items:array}> grupos en orden; label '' = ítems sueltos */
function menuAgrupado(array $menu): array {
    $grupos = []; $actual = null;
    foreach ($menu as $item) {
        if (($item['type'] ?? '') === 'section') {
            $actual = count($grupos);
            $grupos[] = ['label' => (string) ($item['label'] ?? ''), 'items' => []];
            continue;
        }
        if ($actual === null) { $actual = count($grupos); $grupos[] = ['label' => '', 'items' => []]; }
        if (menuItemVisible($item)) $grupos[$actual]['items'][] = $item;
    }
    return array_values(array_filter($grupos, fn ($g) => $g['items']));
}

function menuIconoGrupo(string $label): string {
    return [
        'Inventario' => 'fas fa-barcode', 'Ventas' => 'fas fa-heart', 'Clientes' => 'fas fa-users',
        'Reportes' => 'fas fa-chart-bar', 'Gastos' => 'fas fa-money-bill-transfer', 'Administración' => 'fas fa-cog', 'Mantenimiento' => 'fas fa-wrench',
    ][$label] ?? 'fas fa-folder';
}

function menuEnlace(array $item, ?string $mejorHref, bool $hijo): string {
    $href     = (string) ($item['href'] ?? '#');
    $activo   = $href === $mejorHref;
    $labelEsc = htmlspecialchars((string) ($item['label'] ?? ''));
    $icon     = (string) ($item['icon'] ?? 'fas fa-circle');
    $cls      = 'sb-link' . ($hijo ? ' sb-hijo' : '') . ($activo ? ' sb-activo' : '');
    return "<a href=\"{$href}\" class=\"{$cls}\" title=\"{$labelEsc}\"><i class=\"{$icon} sb-ico\"></i><span class=\"sb-texto truncate\">{$labelEsc}</span></a>";
}

function renderMenuLateral(array $menu, ?string $mejorHref): string {
    $html = '';
    foreach (menuAgrupado($menu) as $g) {
        if ($g['label'] === '' || $g['label'] === 'Principal') {
            foreach ($g['items'] as $it) $html .= menuEnlace($it, $mejorHref, false);
            continue;
        }
        $abierto  = false;
        foreach ($g['items'] as $it) { if (($it['href'] ?? null) === $mejorHref) $abierto = true; }
        $labelEsc = htmlspecialchars($g['label']);
        $ico      = (string) ($g['items'][0]['icon'] ?? 'fas fa-folder');   // el ícono que ya tenía el primer ítem del grupo
        $html .= '<div x-data="{ open: ' . ($abierto ? 'true' : 'false') . ' }">'
              . "<button type=\"button\" class=\"sb-link sb-grupo\" title=\"{$labelEsc}\" @click=\"sidebarCollapsed ? (toggleSidebar(), open = true) : open = !open\">"
              . "<i class=\"{$ico} sb-ico\"></i><span class=\"sb-texto truncate flex-1 text-left\">{$labelEsc}</span>"
              . "<i class=\"fas sb-flecha\" :class=\"open ? 'fa-angle-up' : 'fa-angle-down'\"></i></button>"
              . '<div x-show="open" class="sb-sub">';
        foreach ($g['items'] as $it) $html .= menuEnlace($it, $mejorHref, true);
        $html .= '</div></div>';
    }
    return $html;
}

// Migas de pan simples a partir del título/subtítulo de la página (patrón de la referencia:
// el título grande y la ruta viven dentro del contenido, no en la barra superior).
$breadcrumbLabel = $page_title ?? 'Sistema POS';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= esc($page_title ?? 'Sistema POS') ?></title>
    <link rel="icon" type="image/png" href="/assets/img/favicon.png?v=2">
    <link rel="apple-touch-icon" href="/assets/img/apple-touch-icon.png?v=2">
    <script src="/assets/js/dialogos.js?v=2"></script>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.x.x/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script>
        function sidebarState() {
            return {
                sidebarCollapsed: false,
                init: function() {
                    try { this.sidebarCollapsed = localStorage.getItem('sidebarCollapsed') === '1'; } catch (e) {}
                },
                toggleSidebar: function() {
                    this.sidebarCollapsed = !this.sidebarCollapsed;
                    try { localStorage.setItem('sidebarCollapsed', this.sidebarCollapsed ? '1' : '0'); } catch (e) {}
                }
            };
        }
    </script>
    <style>
        @import url("https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Ubuntu:wght@400;500;700&display=swap");
        body { font-family: "Inter", sans-serif; background: #f1f5f9; }
        .form-input, .form-select, .form-textarea { width:100%; padding:.5rem .75rem; border:1px solid #d1d5db; border-radius:.5rem; transition:all .2s; outline:none; }
        .form-input:focus, .form-select:focus, .form-textarea:focus { box-shadow:0 0 0 2px #0EA5E9; border-color:transparent; }
        .form-input:disabled, .form-select:disabled { background-color:#f3f4f6; cursor:not-allowed; }
        .form-checkbox { height:1rem; width:1rem; color:#0EA5E9; border-color:#d1d5db; border-radius:.25rem; }
        .form-textarea { resize:none; }
        .form-label { display:block; font-size:.875rem; font-weight:500; color:#374151; margin-bottom:.25rem; }
        .form-help { font-size:.75rem; color:#6b7280; margin-top:.25rem; }
        .form-error { font-size:.75rem; color:#EF4444; margin-top:.25rem; }
        .form-group { margin-bottom:1rem; }
        .errorlist { list-style:none; margin-top:.25rem; font-size:.75rem; color:#EF4444; }
        .nav-section { font-size:0.65rem; font-weight:700; letter-spacing:.1em; text-transform:uppercase; color:#64748b; padding:0 .75rem; margin:1.25rem 0 .4rem; }
        .nav-section:first-child { margin-top:.5rem; }
        [x-cloak] { display:none !important; }

        /* Color por tienda: verde Rio Tigre (base), azul Rio Sidra (ver tienda_azul()) */
        body { --sb-fondo:#0a3320; --sb-titulo:#072516; --sb-borde:#14472f; --sb-hover:#0f4a2e; --sb-icono:#a7d7b5; --sb-flecha:#86c79a; --sb-sub-fondo:#16603f; --sb-sub-borde:#227a52; --sb-sub-hover:#1d7149; --sb-activo-texto:#0a3320; --fila-hover:#eaf5ee; }
        body.tienda-azul { --sb-fondo:#0b2a55; --sb-titulo:#071d3d; --sb-borde:#1b4278; --sb-hover:#123a70; --sb-icono:#a9c8f0; --sb-flecha:#86aee0; --sb-sub-fondo:#1a4f94; --sb-sub-borde:#2c66b3; --sb-sub-hover:#225da8; --sb-activo-texto:#0b2a55; --fila-hover:#eaf1fb; }

        /* ── Menú lateral estilo clásico (negro, grupos con flecha, ítem activo azul) ── */
        aside.sb { background:var(--sb-fondo); border-right:0; font-family:"Ubuntu","Inter",sans-serif; }
        .sb-titulo { padding:.85rem 1.1rem .75rem; background:var(--sb-titulo); }
        .sb-titulo p.sb-nombre { color:#fff; font-weight:700; font-size:1.05rem; line-height:1.2; }
        .sb-link { display:flex; align-items:center; gap:0; width:100%; min-height:2.5rem; padding:.55rem 1.1rem; color:#e5e7eb; font-size:.875rem; background:var(--sb-fondo); border:0; border-top:1px solid var(--sb-borde); cursor:pointer; text-decoration:none; transition:background .15s, color .15s; }
        .sb-link:hover { background:var(--sb-hover); color:#fff; }
        .sb-ico { width:2rem; flex-shrink:0; text-align:left; color:var(--sb-icono); font-size:.95rem; }
        .sb-flecha { margin-left:auto; color:var(--sb-flecha); font-size:.9rem; }
        .sb-sub { background:var(--sb-sub-fondo); border-left:4px solid #f97316; }
        .sb-sub .sb-link { background:var(--sb-sub-fondo); border-top:1px solid var(--sb-sub-borde); padding-left:1.6rem; color:#e5e7eb; font-size:.84rem; }
        .sb-sub .sb-link:hover { background:var(--sb-sub-hover); }
        .sb-link.sb-activo, .sb-sub .sb-link.sb-activo { background:#f4a95c; color:var(--sb-activo-texto); font-weight:700; }
        .sb-link.sb-activo .sb-ico { color:var(--sb-activo-texto); }
        /* Menú contraído: una sola clase en el aside decide todo (sin depender de varios x-show) */
        .sb-colapsado .sb-texto, .sb-colapsado .sb-flecha, .sb-colapsado .sb-sub, .sb-colapsado .sb-nombre-bloque { display:none !important; }
        .sb-colapsado .sb-link { justify-content:center; padding-left:0; padding-right:0; }
        .sb-colapsado .sb-ico { width:auto; text-align:center; }
        .sb-logo-min { display:none; }
        .sb-colapsado .sb-logo-min { display:flex; justify-content:center; }

        /* Filas alternas blanco / celeste en todas las tablas. :where() no suma especificidad,
           así que las filas con color propio (rosado sin stock, amarillo, seleccionada) lo conservan. */
        :where(main table > tbody > tr:nth-child(even)) { background-color:#f4f6f8; }
        :where(main table > tbody > tr:nth-child(odd))  { background-color:#ffffff; }
        main table > tbody > tr { border-top:1px solid #e5e9ee !important; }   /* línea entre filas celeste más oscuro */
        :where(main table > tbody > tr:hover) { background-color:var(--fila-hover); }   /* al pasar el cursor: un toque de verde */
    </style>
    <?= $this->renderSection('extra_css') ?>
</head>

<body class="min-h-screen flex<?= tienda_azul($sucursal_actual ?? null) ? ' tienda-azul' : '' ?>" style="background:#f1f5f9;" x-data="sidebarState()" x-init="init()">

    <!-- ══ SIDEBAR ══ -->
    <aside class="sb flex flex-col flex-shrink-0 overflow-y-auto overflow-x-hidden z-40 transition-all duration-200" :class="sidebarCollapsed ? 'w-20 sb-colapsado' : 'w-64'">

        <!-- Empresa -->
        <div class="sb-titulo">
            <div class="sb-logo-min">
                <div class="w-10 h-10 rounded-lg bg-white flex items-center justify-center p-1">
                    <img src="/assets/img/logo-simbolo.png?v=2" alt="Inversiones Arango" class="w-full h-full object-contain">
                </div>
            </div>
            <div class="sb-nombre-bloque min-w-0">
                <p class="sb-nombre truncate" title="<?= esc($empresa_actual['nombre_comercial'] ?? 'Sistema POS') ?>"><?= esc($empresa_actual['nombre_comercial'] ?? 'Sistema POS') ?></p>
                <?php if (!empty($sucursal_actual)): ?>
                <p class="text-xs text-gray-400 leading-none truncate mt-1"><?= esc($sucursal_actual['nombre']) ?> <span class="text-gray-600 font-mono">· v<?= APP_VERSION ?></span></p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Navegación dinámica (construida desde módulos instalados) -->
        <?php $menuItems = ModuleManager::getMenu(); $mejorHref = mejorHrefActivo($menuItems, $currentUri); ?>
        <nav class="flex-1 pb-4">
            <?= renderMenuLateral($menuItems, $mejorHref) ?>
        </nav>
    </aside>

    <!-- ══ CONTENIDO PRINCIPAL ══ -->
    <div class="flex-1 overflow-auto flex flex-col min-w-0">

        <!-- Barra superior: minimalista, buscador + accesos rápidos + usuario -->
        <header class="bg-white border-b border-gray-100 flex-shrink-0 sticky top-0 z-30">
            <div class="px-6 py-2.5 flex items-center justify-between gap-4">

                <button type="button" @click="toggleSidebar()" title="Contraer/expandir menú"
                        class="w-9 h-9 flex items-center justify-center rounded-lg text-gray-400 hover:bg-gray-50 hover:text-sky-500 transition-colors shrink-0">
                    <i class="fas fa-bars text-sm"></i>
                </button>

                <!-- Accesos rápidos (colores fuertes) -->
                <div class="hidden lg:flex items-center gap-2">
                    <a href="/ventas/nueva" class="flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 text-white rounded-lg text-xs font-bold hover:bg-blue-700 transition shadow-sm shadow-blue-600/30">
                        <i class="fas fa-plus"></i> FACTURA
                    </a>
                    <a href="/clientes/nuevo" class="flex items-center gap-1.5 px-3 py-1.5 bg-emerald-600 text-white rounded-lg text-xs font-bold hover:bg-emerald-700 transition shadow-sm shadow-emerald-600/30">
                        <i class="fas fa-user-plus"></i> CLIENTE
                    </a>
                    <a href="/ventas/pos" class="flex items-center gap-1.5 px-3 py-1.5 bg-slate-800 text-white rounded-lg text-xs font-bold hover:bg-slate-900 transition shadow-sm shadow-slate-800/30">
                        <i class="fas fa-cash-register"></i> POS
                    </a>
                    <?php if (\App\Libraries\Auth::can('productos.ver')): ?>
                    <a href="/inventario" class="flex items-center gap-1.5 px-3 py-1.5 bg-orange-500 text-white rounded-lg text-xs font-bold hover:bg-orange-600 transition shadow-sm shadow-orange-500/30">
                        <i class="fas fa-box"></i> PRODUCTOS
                    </a>
                    <?php endif; ?>
                </div>

                <div class="flex-1"></div>

                <div class="flex items-center gap-2.5">
                    <!-- Caja del usuario -->
                    <?php if (isset($exigir_caja)): ?>
                    <a href="/caja" title="<?= !empty($caja_actual) ? 'Caja abierta: entradas/salidas y cierre' : 'Abrir caja' ?>"
                       class="hidden sm:flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold border transition-colors <?= !empty($caja_actual) ? 'text-emerald-700 bg-emerald-50 border-emerald-100 hover:bg-emerald-100' : 'text-amber-700 bg-amber-50 border-amber-100 hover:bg-amber-100' ?>">
                        <i class="fas fa-cash-register"></i> <?= !empty($caja_actual) ? 'Caja abierta' : 'Abrir caja' ?>
                    </a>
                    <?php endif; ?>
                    <!-- Sucursal / depósito activos -->
                    <?php if (!empty($sucursal_actual)):
                        $sucursalesSel = $sucursales_disponibles ?? [];
                        $depositosSel  = $depositos_disponibles ?? [];
                        $puedeCambiar  = count($sucursalesSel) > 1 || count($depositosSel) > 1;
                    ?>
                    <div class="relative">
                        <button type="button"
                                class="flex items-center gap-2 px-3 py-1.5 rounded-lg border border-gray-200 text-left hover:border-sky-300 hover:bg-sky-50 transition-colors <?= $puedeCambiar ? '' : 'cursor-default' ?>"
                                <?php if ($puedeCambiar): ?>onclick="let d=document.getElementById('depositosDropdown');if(d)d.classList.toggle('hidden');event.stopPropagation();"<?php endif; ?>
                                title="Sucursal y depósito activos">
                            <i class="fas fa-store text-sky-500 text-sm"></i>
                            <span class="hidden md:block leading-tight max-w-[12rem]">
                                <span class="block text-xs font-semibold text-gray-800 truncate"><?= esc($sucursal_actual['nombre']) ?></span>
                                <span class="block text-[0.65rem] text-gray-400 truncate"><?= esc($deposito_actual['nombre'] ?? 'Sin depósito') ?></span>
                            </span>
                            <?php if ($puedeCambiar): ?><i class="fas fa-chevron-down text-[10px] text-gray-400"></i><?php endif; ?>
                        </button>
                        <?php if ($puedeCambiar): ?>
                        <div id="depositosDropdown" class="hidden absolute top-full right-0 mt-2 w-72 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 overflow-hidden" onclick="event.stopPropagation();">
                            <?php if (count($sucursalesSel) > 1): ?>
                            <div class="px-4 py-2 border-b border-gray-50 bg-sky-50">
                                <h3 class="text-[11px] font-bold text-sky-700 uppercase tracking-wider">Sucursal</h3>
                            </div>
                            <form method="POST" action="/sucursales/cambiar" class="py-1">
                                <?= csrf_field() ?>
                                <?php foreach ($sucursalesSel as $suc): $esActual = (int) $suc['sucursal_id'] === (int) $sucursal_actual['sucursal_id']; ?>
                                <button type="submit" name="sucursal_id" value="<?= (int) $suc['sucursal_id'] ?>"
                                        class="w-full flex items-start gap-2 px-4 py-2 text-left hover:bg-gray-50 <?= $esActual ? 'bg-sky-50/50' : '' ?>">
                                    <i class="fas <?= $esActual ? 'fa-circle-check text-sky-500' : 'fa-store text-gray-300' ?> text-xs mt-1"></i>
                                    <span class="min-w-0">
                                        <span class="block text-sm font-medium text-gray-800 truncate"><?= esc($suc['nombre']) ?></span>
                                        <?php if (!empty($suc['direccion'])): ?>
                                        <span class="block text-[11px] text-gray-400 truncate"><?= esc($suc['direccion']) ?></span>
                                        <?php endif; ?>
                                    </span>
                                </button>
                                <?php endforeach; ?>
                            </form>
                            <?php endif; ?>
                            <?php if (count($depositosSel) > 1): ?>
                            <div class="px-4 py-2 border-y border-gray-50 bg-gray-50">
                                <h3 class="text-[11px] font-bold text-gray-500 uppercase tracking-wider">Depósito</h3>
                            </div>
                            <form method="POST" action="/sucursales/cambiar-deposito" class="py-1">
                                <?= csrf_field() ?>
                                <?php foreach ($depositosSel as $dep): $esActual = (int) $dep['deposito_id'] === (int) ($deposito_actual['deposito_id'] ?? 0); ?>
                                <button type="submit" name="deposito_id" value="<?= (int) $dep['deposito_id'] ?>"
                                        class="w-full flex items-center gap-2 px-4 py-2 text-left text-sm hover:bg-gray-50 <?= $esActual ? 'bg-sky-50/50 font-semibold' : '' ?>">
                                    <i class="fas <?= $esActual ? 'fa-circle-check text-sky-500' : 'fa-warehouse text-gray-300' ?> text-xs"></i>
                                    <?= esc($dep['nombre']) ?>
                                </button>
                                <?php endforeach; ?>
                            </form>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>

                    <!-- Notificaciones -->
                    <div class="relative">
                        <button type="button" class="relative w-9 h-9 flex items-center justify-center rounded-lg bg-amber-50 text-amber-500 hover:bg-amber-500 hover:text-white transition-colors" onclick="let n=document.getElementById('notifDropdown');if(n)n.classList.toggle('hidden');event.stopPropagation();">
                            <i class="fas fa-bell text-sm"></i>
                            <span id="notifBadge" class="hidden absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 bg-rose-500 text-white text-[10px] font-bold rounded-full border-2 border-white flex items-center justify-center"></span>
                        </button>
                        <div id="notifDropdown" class="hidden absolute top-full right-0 mt-2 w-80 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 overflow-hidden">
                            <div class="px-4 py-3 border-b border-gray-50 bg-amber-50">
                                <h3 class="text-xs font-bold text-amber-700 uppercase tracking-wider">Notificaciones · <?= esc($sucursal_actual['nombre'] ?? '') ?></h3>
                            </div>
                            <div id="notifLista">
                                <div class="px-4 py-8 text-center text-gray-400 text-sm">
                                    <i class="fas fa-bell-slash text-2xl mb-2 block"></i>
                                    No hay notificaciones
                                </div>
                            </div>
                        </div>
                        <script>
                        // Avisos en vivo de la tienda activa (traslados, compras, stock, vencimientos, cajas, créditos)
                        (function () {
                            fetch('/api/notificaciones', { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })
                                .then(function (r) { return r.ok ? r.json() : null; })
                                .then(function (d) {
                                    if (!d || !d.avisos || !d.avisos.length) return;
                                    var badge = document.getElementById('notifBadge');
                                    badge.textContent = d.avisos.length > 9 ? '9+' : d.avisos.length;
                                    badge.classList.remove('hidden');
                                    var esc = function (s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
                                    document.getElementById('notifLista').innerHTML = d.avisos.map(function (a) {
                                        return '<a href="' + esc(a.url) + '" class="flex items-center gap-3 px-4 py-3 border-b border-gray-50 hover:bg-gray-50">'
                                            + '<span class="w-8 h-8 rounded-lg bg-' + esc(a.color) + '-100 text-' + esc(a.color) + '-600 flex items-center justify-center shrink-0"><i class="fas ' + esc(a.icono) + ' text-xs"></i></span>'
                                            + '<span class="text-sm text-gray-700"><b class="text-gray-900">' + Number(a.n) + '</b> ' + esc(a.texto) + '</span></a>';
                                    }).join('');
                                })
                                .catch(function () {});
                        })();
                        </script>
                    </div>

                    <!-- Usuario -->
                    <div class="flex items-center gap-2 pl-2.5 border-l border-gray-100">
                        <div class="w-8 h-8 rounded-full bg-sky-500 flex items-center justify-center text-white font-bold text-xs shadow-sm shadow-sky-500/40">
                            <?= strtoupper(substr($auth['name'] ?? 'U', 0, 1)) ?>
                        </div>
                        <div class="hidden sm:block">
                            <p class="text-xs font-semibold text-gray-800 leading-none"><?= esc($auth['name'] ?? 'Usuario') ?></p>
                            <p class="text-[0.65rem] text-gray-400 mt-0.5"><?= ($auth['isSuperuser'] ?? false) ? 'Administrador' : 'Vendedor' ?></p>
                        </div>
                        <a href="/usuarios/perfil" class="w-7 h-7 rounded-lg flex items-center justify-center text-blue-500 bg-blue-50 hover:bg-blue-500 hover:text-white transition-colors ml-1" title="Mi Perfil">
                            <i class="fas fa-user-cog text-xs"></i>
                        </a>
                        <a href="/auth/2fa/setup" class="w-7 h-7 rounded-lg flex items-center justify-center text-green-600 bg-green-50 hover:bg-green-600 hover:text-white transition-colors" title="Verificación en dos pasos">
                            <i class="fas fa-shield-halved text-xs"></i>
                        </a>
                        <form method="POST" action="/logout" class="inline-flex">
                            <?= csrf_field() ?>
                            <button type="submit" class="w-7 h-7 rounded-lg flex items-center justify-center text-red-500 bg-red-50 hover:bg-red-500 hover:text-white transition-colors" title="Cerrar Sesión">
                                <i class="fas fa-sign-out-alt text-xs"></i>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <!-- Flash Messages -->
        <?php if (!empty($flash)): ?>
        <div class="px-6 pt-4 space-y-2">
            <?php foreach ($flash as $type => $messages): ?>
                <?php
                $colors = [
                    'success' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                    'danger'  => 'bg-red-50 text-red-800 border-red-200',
                    'warning' => 'bg-amber-50 text-amber-800 border-amber-200',
                    'info'    => 'bg-sky-50 text-sky-800 border-sky-200',
                ];
                $colorClass = $colors[$type] ?? $colors['info'];
                ?>
                <?php foreach ($messages as $msg): ?>
                <div class="border rounded-lg px-4 py-3 text-sm flex items-center gap-2 <?= $colorClass ?>">
                    <i class="fas fa-info-circle"></i>
                    <span><?= esc($msg) ?></span>
                </div>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <!-- Encabezado de página: título grande + migas de pan (dentro del contenido, como la referencia) -->
        <div class="px-6 pt-5 pb-1 flex items-center justify-between flex-wrap gap-2">
            <div>
                <h1 class="text-xl font-extrabold text-gray-800"><?= esc($page_title ?? 'Sistema POS') ?></h1>
                <div class="flex items-center gap-1.5 text-xs text-gray-400 mt-0.5">
                    <i class="fas fa-home"></i>
                    <i class="fas fa-chevron-right text-[9px]"></i>
                    <span><?= esc($page_subtitle ?? 'Sistema de punto de venta e inventario') ?></span>
                    <?php if (!empty($page_volver['url'])): ?>
                    <a href="<?= esc($page_volver['url'], 'attr') ?>" class="ml-3 inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-sky-50 text-sky-600 font-semibold hover:bg-sky-100 transition"><i class="fas fa-arrow-left text-[10px]"></i> <?= esc($page_volver['texto'] ?? 'Volver') ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Contenido -->
        <main class="px-6 py-4 flex-1">
            <?= $this->renderSection('content') ?>
        </main>
    </div>

    <script>
        document.addEventListener('click', function() {
            document.querySelectorAll('#depositosDropdown, #notifDropdown').forEach(function(el) {
                el.classList.add('hidden');
            });
        });
    </script>
    <script>
        /**
         * Búsqueda en vivo sin recargar la página: pide la misma URL con los campos del
         * formulario y reemplaza solo el contenido que está antes y después del bloque del
         * formulario (tarjetas, tabla, paginación). El cuadro de búsqueda no se toca, así que
         * conserva el foco y lo que se siga escribiendo.
         */
        (function () {
            let pendiente = null;
            window.buscarSinRecargar = function (form) {
                const url = new URL(form.getAttribute('action') || location.pathname, location.href);
                url.search = new URLSearchParams(new FormData(form)).toString();

                if (pendiente) pendiente.abort();
                pendiente = new AbortController();
                const spinner = form.querySelector('#search-spinner');

                fetch(url, { signal: pendiente.signal, credentials: 'same-origin' })
                    .then(function (r) {
                        if (r.redirected && !r.url.startsWith(url.origin + url.pathname)) { location.href = r.url; throw new Error('redirect'); }
                        return r.text();
                    })
                    .then(function (html) {
                        const nuevo = new DOMParser().parseFromString(html, 'text/html');
                        const main = document.querySelector('main');
                        const mainNuevo = nuevo.querySelector('main');
                        const formNuevo = form.id ? nuevo.getElementById(form.id) : null;
                        if (!main || !mainNuevo || !formNuevo) { form.submit(); return; }

                        const bloque = Array.from(main.children).find(function (c) { return c.contains(form); });
                        const bloqueNuevo = Array.from(mainNuevo.children).find(function (c) { return c.contains(formNuevo); });
                        const hijosNuevos = Array.from(mainNuevo.children);
                        const iNuevo = hijosNuevos.indexOf(bloqueNuevo);

                        // Quita lo que rodea al bloque del formulario y pone lo nuevo en su lugar
                        Array.from(main.children).forEach(function (c) { if (c !== bloque) c.remove(); });
                        hijosNuevos.slice(0, iNuevo).forEach(function (c) { main.insertBefore(document.importNode(c, true), bloque); });
                        hijosNuevos.slice(iNuevo + 1).forEach(function (c) { main.appendChild(document.importNode(c, true)); });

                        history.replaceState(null, '', url);
                    })
                    .catch(function (e) { if (e.name !== 'AbortError' && e.message !== 'redirect') form.submit(); })
                    .finally(function () { if (spinner) spinner.classList.add('hidden'); });
            };
        })();
    </script>
    <style>
        tr.fila-click { cursor: pointer; }
        /* El botón "ver" (ojo) de las listas ya no se muestra: lo reemplaza el clic en la fila (sigue en la página para que la fila sepa a dónde ir) */
        tbody tr a:has(> i.fa-eye), tbody tr button:has(> i.fa-eye) { display: none !important; }
    </style>
    <script>
        /**
         * Fila clicable en todas las listas: un clic en cualquier parte de la fila hace lo mismo que su botón
         * "ver" (el ojo); si la fila no tiene ojo, lo que hace su lápiz (editar). Ctrl/clic central abre en
         * otra pestaña. No actúa sobre enlaces, botones o campos de la fila, ni si se está seleccionando texto.
         */
        (function () {
            function accionDe(tr) {
                if (!tr || tr.closest('thead') || tr.closest('[data-sin-fila-click]')) return null;
                const icono = tr.querySelector('a i.fa-eye, button i.fa-eye') ||
                              tr.querySelector('a i.fa-pen, a i.fa-pencil, a i.fa-pencil-alt, a i.fa-edit, a i.fa-pen-to-square, button i.fa-pen, button i.fa-pencil, button i.fa-pencil-alt, button i.fa-edit, button i.fa-pen-to-square');
                const el = icono ? icono.closest('a, button') : null;
                return el && !el.disabled ? el : null;
            }
            const interactivo = 'a, button, input, select, textarea, label, summary, [onclick], [data-no-fila]';
            document.addEventListener('mouseover', function (e) {
                const tr = e.target.closest && e.target.closest('tbody tr');
                if (tr && !tr.dataset.filaVista) { tr.dataset.filaVista = '1'; if (accionDe(tr)) tr.classList.add('fila-click'); }
            });
            function abrir(e) {
                const tr = e.target.closest && e.target.closest('tbody tr');
                if (!tr || e.target.closest(interactivo) || (window.getSelection && String(window.getSelection()).length)) return;
                const el = accionDe(tr);
                if (!el) return;
                const nueva = e.ctrlKey || e.metaKey || e.button === 1;
                if (el.tagName === 'A' && el.getAttribute('href') && el.getAttribute('href') !== '#') {
                    if (nueva || el.target === '_blank') window.open(el.href, '_blank'); else location.href = el.href;
                } else if (e.button === 0) {
                    el.click();
                }
            }
            document.addEventListener('click', abrir);
            document.addEventListener('auxclick', function (e) { if (e.button === 1) abrir(e); });
        })();
    </script>
    <?= view('partials/visor_foto') ?>
    <?= $this->renderSection('extra_js') ?>
</body>
</html>
