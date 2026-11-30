<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>

<?php $s = $stats ?? []; ?>

<!-- Barra de filtros -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-3 mb-4">
    <form method="get" id="search-form" class="flex flex-wrap items-end gap-3">

        <div class="flex-1 min-w-48">
            <label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-magnifying-glass mr-1"></i>Buscar</label>
            <div class="relative">
                <i class="fas fa-search absolute left-0 top-2 text-gray-400 text-xs"></i>
                <input type="text" name="buscar" id="search-input"
                    value="<?= esc($_GET['buscar'] ?? '') ?>"
                    placeholder="Nombre o descripción..."
                    class="w-full pl-5 py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none">
                <div id="search-spinner" class="absolute right-0 top-2 hidden">
                    <i class="fas fa-spinner fa-spin text-sky-500 text-xs"></i>
                </div>
            </div>
        </div>

        <div class="min-w-44">
            <label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-sitemap mr-1"></i>Categoría padre</label>
            <select name="padre_id" onchange="this.form.submit()"
                class="w-full py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none appearance-none">
                <option value="">Todas</option>
                <option value="0" <?= (($_GET['padre_id'] ?? '') === '0') ? 'selected' : '' ?>>Sin padre (raíz)</option>
                <?php foreach (($todasCategorias ?? []) as $cat): ?>
                <option value="<?= $cat['categoria_id'] ?>"
                    <?= (($_GET['padre_id'] ?? '') == $cat['categoria_id']) ? 'selected' : '' ?>>
                    <?= esc($cat['nombre']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="min-w-28">
            <label class="block text-xs font-semibold text-gray-500 mb-1"><i class="fas fa-list-ol mr-1"></i>Por página</label>
            <select name="por_pagina" onchange="this.form.submit()"
                class="w-full py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none appearance-none">
                <?php foreach ([10, 25, 50, 100] as $n): ?>
                <option value="<?= $n ?>" <?= (($pagination['per_page'] ?? 25) == $n) ? 'selected' : '' ?>><?= $n ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="flex gap-2">
            <?php if (!empty($_GET['buscar']) || (isset($_GET['padre_id']) && $_GET['padre_id'] !== '')): ?>
            <a href="/inventario/categorias"
                class="inline-flex items-center gap-1.5 px-3 py-2 border border-gray-200 text-gray-500 rounded-lg text-sm hover:bg-gray-50 transition"
                title="Quitar los filtros">
                <i class="fas fa-xmark"></i> Limpiar
            </a>
            <?php endif; ?>
            <a href="/inventario/categorias/nueva"
                class="inline-flex items-center gap-1.5 px-4 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600 transition shadow-sm">
                <i class="fas fa-plus"></i> Nueva Categoría
            </a>
        </div>
    </form>
</div>

<!-- Tabla -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">

    <div class="px-4 py-2.5 bg-gray-50 border-b border-gray-100 flex items-center justify-between">
        <span class="text-xs font-medium text-gray-500">
            <?= number_format($pagination['total'] ?? 0) ?> resultado(s)
            <?php if (!empty($_GET['buscar']) || (isset($_GET['padre_id']) && $_GET['padre_id'] !== '')): ?>
            <span class="ml-1 text-sky-500">— filtrado</span>
            <?php endif; ?>
        </span>
        <span class="text-xs text-gray-400">
            Pág. <?= $pagination['current_page'] ?? 1 ?> / <?= $pagination['total_pages'] ?? 1 ?>
        </span>
    </div>

    <table class="w-full text-sm">
        <thead>
            <tr class="border-b border-gray-100 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">
                <th class="px-4 py-3 bg-white"><i class="fas fa-tag mr-1"></i>Categoría</th>
                <th class="px-4 py-3 bg-white"><i class="fas fa-align-left mr-1"></i>Descripción</th>
                <th class="px-4 py-3 bg-white"><i class="fas fa-sitemap mr-1"></i>Padre</th>
                <th class="px-4 py-3 bg-white text-center"><i class="fas fa-box mr-1"></i>Productos</th>
                <th class="px-4 py-3 bg-white text-center"><i class="fas fa-code-branch mr-1"></i>Sub.</th>
                <th class="px-4 py-3 bg-white text-center">Acciones</th>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-50">
            <?php foreach (($categorias ?? []) as $cat): ?>
            <?php
                $totalProd  = (int)($cat['total_productos'] ?? 0);
                $totalSubs  = (int)($cat['total_subcategorias'] ?? 0);
                $esPadre    = empty($cat['padre_id']);
            ?>
            <tr class="hover:bg-sky-50/40 transition-colors group">

                <!-- Nombre con ícono -->
                <td class="px-4 py-3">
                    <div class="flex items-center gap-3">
                        <div class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0
                            <?= $esPadre ? 'bg-red-50 text-red-500' : 'bg-sky-50 text-sky-600' ?>">
                            <i class="fas <?= $esPadre ? 'fa-sitemap' : 'fa-tag' ?> text-xs"></i>
                        </div>
                        <div>
                            <p class="font-semibold text-gray-800 group-hover:text-sky-700 transition-colors">
                                <?= esc($cat['nombre']) ?>
                            </p>
                            <?php if ($esPadre): ?>
                            <span class="text-xs text-red-500 font-medium" title="Categoría raíz (principal)"><i class="fas fa-crown"></i> Categoría raíz</span>
                            <?php else: ?>
                            <span class="text-xs text-gray-400" title="Nivel <?= (int)($cat['nivel'] ?? 2) ?>"><i class="fas fa-layer-group"></i> Nivel <?= (int)($cat['nivel'] ?? 2) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </td>

                <!-- Descripción -->
                <td class="px-4 py-3 text-gray-500 text-xs max-w-xs">
                    <?php if (!empty($cat['descripcion'])): ?>
                        <span class="line-clamp-2"><?= esc($cat['descripcion']) ?></span>
                    <?php else: ?>
                        <span class="text-gray-300">—</span>
                    <?php endif; ?>
                </td>

                <!-- Padre -->
                <td class="px-4 py-3">
                    <?php if (!empty($cat['padre_nombre'])): ?>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-red-50 text-red-600 text-xs font-medium" title="Categoría padre">
                        <i class="fas fa-turn-up" style="font-size:9px"></i>
                        <?= esc($cat['padre_nombre']) ?>
                    </span>
                    <?php else: ?>
                    <span class="text-gray-300 text-xs">—</span>
                    <?php endif; ?>
                </td>

                <!-- Productos -->
                <td class="px-4 py-3 text-center">
                    <?php if ($totalProd > 0): ?>
                    <span class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 min-w-[2rem]" title="<?= (int) $totalProd ?> productos" aria-label="<?= (int) $totalProd ?> productos">
                        <i class="fas fa-box text-[10px]"></i><?= $totalProd ?>
                    </span>
                    <?php else: ?>
                    <span class="text-gray-300 text-xs">0</span>
                    <?php endif; ?>
                </td>

                <!-- Subcategorías -->
                <td class="px-4 py-3 text-center">
                    <?php if ($totalSubs > 0): ?>
                    <span class="inline-flex items-center justify-center gap-1 px-2 py-0.5 rounded-full text-xs font-semibold bg-sky-50 text-sky-700 min-w-[2rem]" title="<?= (int) $totalSubs ?> subcategorías" aria-label="<?= (int) $totalSubs ?> subcategorías">
                        <i class="fas fa-sitemap text-[10px]"></i><?= $totalSubs ?>
                    </span>
                    <?php else: ?>
                    <span class="text-gray-300 text-xs">—</span>
                    <?php endif; ?>
                </td>

                <!-- Acciones -->
                <td class="px-4 py-3 text-center">
                    <div class="flex items-center justify-center gap-1.5">
                        <a href="/inventario/categorias/<?= $cat['categoria_id'] ?>/editar"
                            class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 hover:bg-amber-500 hover:text-white transition-colors flex items-center justify-center" title="Editar categoría" aria-label="Editar categoría">
                            <i class="fas fa-pen text-xs"></i>
                        </a>
                        <form action="/inventario/categorias/<?= $cat['categoria_id'] ?>/eliminar"
                            method="POST" class="inline"
                            onsubmit="return Dialogo.enviar(event, '¿Eliminar «<?= esc(addslashes($cat['nombre'])) ?>»?<?= ($totalProd > 0 || $totalSubs > 0) ? '\n\nTiene productos o subcategorías asociadas.' : '' ?>')">
                            <?= csrf_field() ?>
                            <button type="submit"
                                class="w-8 h-8 rounded-lg flex items-center justify-center transition-colors <?= ($totalProd > 0 || $totalSubs > 0) ? 'bg-gray-100 text-gray-300 cursor-not-allowed' : 'bg-slate-100 text-slate-400 hover:bg-red-500 hover:text-white' ?>"
                                title="<?= ($totalProd > 0 || $totalSubs > 0) ? 'No se puede: tiene productos o subcategorías' : 'Eliminar categoría' ?>" aria-label="<?= ($totalProd > 0 || $totalSubs > 0) ? 'No se puede eliminar: tiene elementos asociados' : 'Eliminar categoría' ?>">
                                <i class="fas fa-trash text-xs"></i>
                            </button>
                        </form>
                    </div>
                </td>
            </tr>
            <?php endforeach; ?>

            <?php if (empty($categorias)): ?>
            <tr>
                <td colspan="6" class="px-4 py-16 text-center">
                    <div class="inline-flex flex-col items-center gap-2">
                        <div class="w-14 h-14 rounded-full bg-gray-100 flex items-center justify-center">
                            <i class="fas fa-tags text-gray-300 text-2xl"></i>
                        </div>
                        <p class="text-sm font-medium text-gray-400">No se encontraron categorías</p>
                        <?php if (empty($_GET['buscar']) && empty($_GET['padre_id'])): ?>
                        <a href="/inventario/categorias/nueva"
                            class="mt-1 text-sky-500 hover:underline text-sm font-medium">
                            Crear la primera categoría
                        </a>
                        <?php else: ?>
                        <a href="/inventario/categorias" class="mt-1 text-gray-400 hover:text-sky-500 text-xs">
                            Limpiar filtros
                        </a>
                        <?php endif; ?>
                    </div>
                </td>
            </tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>

<?php if (($pagination['total_pages'] ?? 1) > 1): ?>
<div class="mt-4">
    <?php echo view('partials/pagination', ['pagination' => $pagination ?? []]); ?>
</div>
<?php endif; ?>

<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script>
    let searchTimeout;
    const searchInput = document.getElementById('search-input');
    if (searchInput) {
        searchInput.addEventListener('input', function (e) {
            clearTimeout(searchTimeout);
            const spinner = document.getElementById('search-spinner');
            if (e.target.value.length >= 2 || e.target.value.length === 0) {
                spinner.classList.remove('hidden');
                searchTimeout = setTimeout(() => {
                    buscarSinRecargar(document.getElementById('search-form'));
                }, 500);
            }
        });
    }
</script>
<?php $this->endSection(); ?>
