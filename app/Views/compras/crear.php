<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>
<?php $editar = $editar ?? null; // orden pendiente que se está editando (CompraController::editar) ?>

<div x-data="compraForm()">

    <!-- Breadcrumb -->
    <p class="text-xs text-gray-400 mb-2">
        <a href="/compras" class="hover:text-sky-500 transition-colors">Compras</a>
        <span class="mx-1">/</span>
        <span class="text-gray-600 font-medium"><?= $editar ? 'Editar orden' : 'Nueva Orden' ?></span>
    </p>

    <!-- Borrador recuperado del navegador -->
    <div x-show="borradorRecuperado" x-cloak class="mb-4 flex flex-wrap items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        <i class="fas fa-rotate-left"></i>
        <span class="flex-1">Se recuperó la compra que estabas llenando<span x-show="borradorHora"> (guardada a las <b x-text="borradorHora"></b>)</span>. Revísala y guárdala.</span>
        <button type="button" @click="descartarBorrador()" class="rounded-lg border border-amber-300 bg-white px-3 py-1 font-semibold hover:bg-amber-100">Descartar y empezar de nuevo</button>
    </div>

    <!-- Barra de acciones + pipeline de estado -->
    <div class="flex items-center justify-between mb-4 flex-wrap gap-3">
        <div class="flex items-center gap-2">
            <button @click="saveCompra(false)" :disabled="enviando"
                class="bg-amber-500 hover:bg-amber-600 text-white text-sm font-semibold py-2 px-5 rounded-lg shadow-sm transition-colors flex items-center gap-2 disabled:opacity-50">
                <i class="fas fa-clock text-xs"></i> <span x-text="enviando ? 'Guardando…' : <?= esc(json_encode($editar ? 'Guardar orden' : 'Orden Pendiente'), 'attr') ?>"></span>
            </button>
            <button @click="saveCompra(true)" :disabled="enviando"
                class="bg-sky-500 hover:bg-sky-600 text-white text-sm font-semibold py-2 px-5 rounded-lg shadow-sm transition-colors flex items-center gap-2 disabled:opacity-50">
                <i class="fas fa-save text-xs"></i> <?= $editar ? 'Guardar y recibir' : 'Recibir Ahora' ?>
            </button>
            <a href="<?= $editar ? '/compras/' . (int) $editar['compra_id'] : '/compras' ?>"
                class="text-sm font-medium text-gray-500 hover:text-red-500 py-2 px-4 rounded-lg border border-gray-200 hover:border-red-200 transition-colors">
                Cancelar
            </a>
        </div>

        <!-- Pipeline de estado (estilo Odoo) -->
        <div class="flex items-stretch text-xs font-semibold select-none">
            <div class="flex items-center bg-sky-500 text-white pl-4 pr-6 py-2 rounded-l-lg relative">
                Solicitud
                <span class="absolute right-0 top-0 h-full w-3 overflow-hidden translate-x-2.5 z-10">
                    <span class="block w-6 h-6 bg-sky-500 rotate-45 origin-top-left mt-0.5 ml-0.5"></span>
                </span>
            </div>
            <div class="flex items-center bg-gray-100 text-gray-400 pl-7 pr-5 py-2 rounded-r-lg">
                Recibida
            </div>
        </div>
    </div>

    <!-- Documento principal -->
    <div class="bg-white rounded-2xl shadow-sm border border-gray-100 overflow-hidden">

        <!-- Título grande -->
        <div class="px-8 pt-7 pb-5">
            <p class="text-xs font-semibold text-gray-400 uppercase tracking-widest mb-1"><?= $editar ? 'Orden de compra pendiente' : 'Nueva Orden de Compra' ?></p>
            <h1 class="text-3xl font-bold text-gray-800"><?= $editar ? 'Editar orden' : 'Nueva Compra' ?></h1>
        </div>

        <!-- Campos del encabezado: 2 columnas -->
        <div class="px-8 pb-6 grid grid-cols-1 md:grid-cols-2 gap-x-20 gap-y-5 border-b border-gray-100">

            <!-- Columna izquierda -->
            <div class="space-y-5">
                <div class="flex items-baseline gap-4">
                    <label class="text-sm font-semibold text-gray-700 w-44 shrink-0">Proveedor</label>
                    <div class="flex-1 flex items-center gap-2">
                        <select x-model="compra.proveedor_id"
                            class="flex-1 py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none text-gray-800">
                            <option value="">— Seleccionar —</option>
                            <template x-for="p in proveedores" :key="p.id">
                                <option :value="p.id" x-text="p.nombre"></option>
                            </template>
                        </select>
                        <button type="button" @click="abrirModalProveedor()"
                            class="shrink-0 text-emerald-500 hover:text-emerald-700 transition-colors" title="Crear proveedor nuevo">
                            <i class="fas fa-plus-circle text-lg"></i>
                        </button>
                    </div>
                </div>

                <!-- Modal: Crear proveedor rápido -->
                <div x-show="modalProveedor" class="fixed inset-0 z-50 flex items-center justify-center" x-cloak>
                    <div class="fixed inset-0 bg-gray-900/50" @click="modalProveedor = false"></div>
                    <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 z-10">
                        <div class="p-6">
                            <div class="flex items-center gap-3 mb-5">
                                <div class="w-9 h-9 bg-sky-500 rounded-xl flex items-center justify-center shrink-0 shadow-sm shadow-sky-500/30">
                                    <i class="fas fa-truck text-white text-sm"></i>
                                </div>
                                <div>
                                    <h3 class="text-base font-bold text-gray-900">Nuevo proveedor</h3>
                                    <p class="text-xs text-gray-400">Se creará en el directorio</p>
                                </div>
                            </div>
                            <div class="space-y-3 mb-5">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1">Nombre *</label>
                                    <input type="text" x-model="nuevoProveedor.nombre" @keydown.enter.prevent="crearProveedor()"
                                        placeholder="Ej: Distribuidora Nacional S.A."
                                        class="w-full py-2 px-3 text-sm rounded-lg border border-gray-200 focus:ring-1 focus:ring-sky-400 focus:border-sky-400 outline-none">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1">Teléfono</label>
                                    <input type="text" x-model="nuevoProveedor.telefono" @keydown.enter.prevent="crearProveedor()"
                                        placeholder="+507 000-0000"
                                        class="w-full py-2 px-3 text-sm rounded-lg border border-gray-200 focus:ring-1 focus:ring-sky-400 focus:border-sky-400 outline-none">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1">RUC</label>
                                    <input type="text" x-model="nuevoProveedor.ruc" @keydown.enter.prevent="crearProveedor()"
                                        placeholder="Ej: 888-000-00000"
                                        class="w-full py-2 px-3 text-sm rounded-lg border border-gray-200 focus:ring-1 focus:ring-sky-400 focus:border-sky-400 outline-none font-mono">
                                </div>
                            </div>
                            <div class="flex gap-2">
                                <button type="button" @click="modalProveedor = false"
                                    class="flex-1 py-2 border border-gray-200 text-gray-600 rounded-lg text-sm font-medium hover:bg-gray-50 transition">
                                    Cancelar
                                </button>
                                <button type="button" @click="crearProveedor()" :disabled="creandoProv"
                                    class="flex-1 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600 transition shadow-sm disabled:opacity-50">
                                    <i class="fas fa-plus mr-1"></i>
                                    <span x-text="creandoProv ? 'Creando...' : 'Crear y seleccionar'"></span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="flex items-baseline gap-4">
                    <label class="text-sm font-semibold text-gray-700 w-44 shrink-0">
                        N° de compra
                        <span class="text-gray-400 font-normal text-xs block">automático</span>
                    </label>
                    <span class="flex-1 py-1.5 text-sm font-mono font-semibold text-sky-700"><?= esc($numero_compra ?? '') ?><?= $editar ? '' : ' <span class="text-xs font-sans font-normal text-gray-400">(se confirma al guardar)</span>' ?></span>
                </div>
                <div class="flex items-baseline gap-4">
                    <label class="text-sm font-semibold text-gray-700 w-44 shrink-0">
                        N° factura del proveedor
                        <span class="text-gray-400 font-normal text-xs block">opcional</span>
                    </label>
                    <div class="flex-1">
                        <input type="text" x-model="compra.numero_factura" :disabled="compra.sin_factura" maxlength="100"
                            :placeholder="compra.sin_factura ? 'El proveedor no dio factura' : 'El número que trae la factura del proveedor'"
                            class="w-full py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none text-gray-800 disabled:text-gray-400">
                        <label class="inline-flex items-center gap-1.5 mt-1 text-xs text-gray-500 cursor-pointer">
                            <input type="checkbox" x-model="compra.sin_factura" @change="if (compra.sin_factura) compra.numero_factura = ''" class="rounded border-gray-300">
                            El proveedor no dio factura
                        </label>
                    </div>
                </div>
            </div>

            <!-- Columna derecha -->
            <div class="space-y-5">
                <div class="flex items-baseline gap-4">
                    <label class="text-sm font-semibold text-gray-700 w-44 shrink-0">Fecha de Compra</label>
                    <input type="date" x-model="compra.fecha_compra"
                        class="flex-1 py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none text-gray-800">
                </div>
                <div class="flex items-baseline gap-4">
                    <label class="text-sm font-semibold text-gray-700 w-44 shrink-0">Llegada Prevista</label>
                    <input type="date" x-model="compra.fecha_esperada"
                        class="flex-1 py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none text-gray-800">
                </div>
            </div>
        </div>

        <!-- TABS -->
        <div x-data="{ tab: 'productos' }">

            <!-- Cabeceras de tabs -->
            <div class="flex border-b border-gray-100 px-8">
                <button @click="tab = 'productos'"
                    :class="tab === 'productos' ? 'border-b-2 border-sky-500 text-sky-600 font-semibold' : 'text-gray-500 hover:text-gray-700'"
                    class="text-sm py-3 px-1 mr-8 transition-colors -mb-px">
                    Productos
                </button>
                <button @click="tab = 'notas'"
                    :class="tab === 'notas' ? 'border-b-2 border-sky-500 text-sky-600 font-semibold' : 'text-gray-500 hover:text-gray-700'"
                    class="text-sm py-3 px-1 transition-colors -mb-px">
                    Notas
                </button>
            </div>

            <!-- Tab: Productos -->
            <div x-show="tab === 'productos'" class="px-6 pt-4 pb-2">

                <!-- Buscador de productos -->
                <div class="relative mb-3" @click.away="resultados = []">
                    <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-300 text-sm"></i>
                    <input type="text" x-model="searchQuery" @input.debounce.300ms="buscarProductos()"
                        @keydown.enter.prevent="agregarPorCodigo()"
                        placeholder="Añadir un producto... (o escanea el código)"
                        class="w-full pl-9 pr-4 py-2 text-sm rounded-lg border border-gray-200 focus:ring-1 focus:ring-sky-400 focus:border-sky-400 outline-none bg-gray-50">

                    <!-- Dropdown resultados -->
                    <div x-show="resultados.length > 0 || (searchQuery.length >= 2 && buscado)"
                         class="absolute z-50 left-0 right-0 mt-1 bg-white border border-gray-100 rounded-xl shadow-2xl max-h-80 overflow-y-auto">
                        <template x-for="p in resultados" :key="p.producto_id">
                            <div @click="seleccionarProducto(p)"
                                 class="px-4 py-3 border-b border-gray-50 hover:bg-sky-50 cursor-pointer flex items-center justify-between group">
                                <div class="flex items-center gap-3">
                                    <div class="relative w-11 h-11 shrink-0 overflow-hidden bg-gray-100 rounded-lg flex items-center justify-center group-hover:bg-white">
                                        <i class="fas fa-box text-gray-300 group-hover:text-sky-400 text-xs"></i>
                                        <template x-if="p.imagen_principal">
                                            <img :src="'/assets/uploads/' + encodeURI(p.imagen_principal)" :alt="p.nombre" loading="lazy"
                                                 class="absolute inset-0 w-full h-full object-cover rounded-lg bg-white" @error="$el.style.display='none'">
                                        </template>
                                    </div>
                                    <div>
                                        <div class="text-sm font-semibold text-gray-800" x-text="p.nombre"></div>
                                        <div class="text-xs text-gray-400">
                                            <span class="text-sky-500" x-text="p.codigo"></span>
                                            <span x-show="p.codigo_barras"> · <span x-text="p.codigo_barras"></span></span>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-xs font-bold text-gray-600" x-text="'$' + (parseFloat(p.costo)||0).toFixed(4)"></div>
                                    <div class="text-[10px] text-gray-400 uppercase tracking-wide">Costo</div>
                                </div>
                            </div>
                        </template>

                        <!-- Opción crear nuevo -->
                        <div x-show="searchQuery.length >= 2 && buscado"
                             @click="abrirModalCrear()"
                             class="px-4 py-3 flex items-center gap-3 cursor-pointer hover:bg-emerald-50 border-t border-gray-100 group">
                            <div class="w-8 h-8 bg-emerald-500 rounded-lg flex items-center justify-center shrink-0 shadow-sm shadow-emerald-500/30">
                                <i class="fas fa-plus text-white text-xs"></i>
                            </div>
                            <div>
                                <div class="text-sm font-semibold text-emerald-700">Crear producto nuevo</div>
                                <div class="text-xs text-emerald-500" x-text="'«' + searchQuery + '» no existe — registrar ahora'"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Modal: Crear producto rápido -->
                <div x-show="modalCrear" class="fixed inset-0 z-50 flex items-center justify-center" x-cloak>
                    <div class="fixed inset-0 bg-gray-900/50" @click="modalCrear = false"></div>
                    <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 z-10 max-h-[92vh] overflow-y-auto">
                        <div class="p-6">
                            <div class="flex items-center gap-3 mb-5">
                                <div class="w-9 h-9 bg-emerald-500 rounded-xl flex items-center justify-center shrink-0 shadow-sm shadow-emerald-500/30">
                                    <i class="fas fa-box text-white text-sm"></i>
                                </div>
                                <div>
                                    <h3 class="text-base font-bold text-gray-900">Nuevo producto</h3>
                                    <p class="text-xs text-gray-400">Se creará en el inventario</p>
                                </div>
                            </div>

                            <div class="space-y-3 mb-5">
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1">Nombre *</label>
                                    <input type="text" x-model="nuevoProducto.nombre" @input="parecidos = []" @keydown.enter.prevent="crearProducto()"
                                        placeholder="Ej: Martillo de carpintero"
                                        class="w-full py-2 px-3 text-sm rounded-lg border border-gray-200 focus:ring-1 focus:ring-emerald-400 focus:border-emerald-400 outline-none">
                                </div>
                                <div>
                                    <label class="block text-xs font-semibold text-gray-600 mb-1">Código *</label>
                                    <input type="text" x-model="nuevoProducto.codigo" @keydown.enter.prevent="crearProducto()"
                                        placeholder="Ej: MART-001"
                                        class="w-full py-2 px-3 text-sm rounded-lg border border-gray-200 focus:ring-1 focus:ring-emerald-400 focus:border-emerald-400 outline-none font-mono">
                                </div>
                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-600 mb-1">Costo ($)</label>
                                        <input type="number" step="any" min="0" x-model.number="nuevoProducto.costo"
                                            placeholder="0.00"
                                            class="w-full py-2 px-3 text-sm rounded-lg border border-gray-200 focus:ring-1 focus:ring-emerald-400 focus:border-emerald-400 outline-none">
                                    </div>
                                    <div>
                                        <label class="block text-xs font-semibold text-gray-600 mb-1">Categoría</label>
                                        <select x-model="nuevoProducto.categoria_id"
                                            class="w-full py-2 px-3 text-sm rounded-lg border border-gray-200 focus:ring-1 focus:ring-emerald-400 focus:border-emerald-400 outline-none bg-white">
                                            <option value="">— Sin categoría —</option>
                                            <?php foreach (($categorias ?? []) as $cat): ?>
                                            <option value="<?= $cat['categoria_id'] ?>"><?= htmlspecialchars($cat['nombre']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Error inline -->
                            <div x-show="errorProducto" class="mb-3 flex items-start gap-2 bg-red-50 border border-red-200 text-red-700 rounded-lg px-3 py-2.5">
                                <i class="fas fa-exclamation-circle mt-0.5 shrink-0 text-sm"></i>
                                <span class="text-xs font-medium" x-text="errorProducto"></span>
                            </div>

                            <!-- Antes de crear: productos que ya existen con un nombre parecido -->
                            <div x-show="parecidos.length" class="mb-3 rounded-lg border border-amber-200 bg-amber-50 p-2">
                                <p class="text-xs font-bold text-amber-800 mb-2">Ya existe algo parecido. ¿Es uno de estos?</p>
                                <div class="max-h-56 overflow-y-auto space-y-1.5">
                                    <template x-for="p in parecidos" :key="p.producto_id">
                                        <div class="flex items-center gap-2 bg-white rounded-lg p-2">
                                            <div class="relative w-10 h-10 shrink-0 overflow-hidden bg-gray-100 rounded-lg flex items-center justify-center">
                                                <i class="fas fa-box text-gray-300 text-xs"></i>
                                                <template x-if="p.imagen">
                                                    <img :src="'/assets/uploads/' + encodeURI(p.imagen)" alt="" class="absolute inset-0 w-full h-full object-cover bg-white" @error="$el.style.display='none'">
                                                </template>
                                            </div>
                                            <div class="flex-1 min-w-0">
                                                <div class="text-xs font-semibold text-gray-800" x-text="p.nombre"></div>
                                                <div class="text-[11px] text-gray-400" x-text="p.codigo + ' · hay ' + Number(p.existencia).toLocaleString('en-US', { maximumFractionDigits: 2 })"></div>
                                            </div>
                                            <button type="button" @click="usarExistente(p)" class="shrink-0 text-xs font-semibold text-white bg-sky-500 hover:bg-sky-600 rounded-lg px-2.5 py-1.5">Usar este</button>
                                        </div>
                                    </template>
                                </div>
                            </div>

                            <div class="flex gap-2">
                                <button type="button" @click="modalCrear = false"
                                    class="flex-1 py-2 border border-gray-200 text-gray-600 rounded-lg text-sm font-medium hover:bg-gray-50 transition">
                                    Cancelar
                                </button>
                                <button type="button" @click="crearProducto(parecidos.length > 0)" :disabled="creando"
                                    class="flex-1 py-2 bg-emerald-500 text-white rounded-lg text-sm font-semibold hover:bg-emerald-600 transition shadow-sm disabled:opacity-50">
                                    <i class="fas fa-plus mr-1"></i>
                                    <span x-text="creando ? 'Creando...' : (parecidos.length ? 'No, es otro: crear nuevo' : 'Crear y agregar')"></span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tabla de productos -->
                <div class="overflow-x-auto">
                    <table class="min-w-full">
                        <thead>
                            <tr class="border-b border-gray-100">
                                <th class="py-2.5 pr-4 text-left text-xs font-semibold text-gray-500">Producto</th>
                                <th class="py-2.5 px-3 text-center text-xs font-semibold text-gray-500 w-36">Cantidad</th>
                                <th class="py-2.5 px-3 text-center text-xs font-semibold text-gray-500 w-32">Presentación</th>
                                <th class="py-2.5 px-3 text-center text-xs font-semibold text-gray-500 w-28">Costo</th>
                                <th class="py-2.5 px-3 text-center text-xs font-semibold text-emerald-500 w-20">Margen %</th>
                                <th class="py-2.5 px-3 text-center text-xs font-semibold text-sky-500 w-24">Precio und.</th>
                                <th class="py-2.5 px-3 text-center text-xs font-semibold text-gray-500">Depósito</th>
                                <th class="py-2.5 pl-3 text-right text-xs font-semibold text-gray-500 w-24">Importe</th>
                                <th class="w-8"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50">
                            <template x-for="(item, index) in items" :key="index">
                                <tr class="hover:bg-gray-50/60 transition-colors">
                                    <td class="py-3 pr-4">
                                        <div class="text-sm font-semibold text-gray-800" x-text="item.nombre"></div>
                                        <div class="text-xs text-gray-400" x-text="item.codigo"></div>
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        <input type="number" step="any" x-model.number="item.cantidad" @input="updateTotals()" min="0"
                                            class="w-20 text-center text-sm py-1 bg-gray-50 rounded border-gray-200 focus:border-sky-400 focus:ring-0">
                                        <!-- Lo que de verdad entra al inventario: para no confundir caja con unidad -->
                                        <div class="text-sm text-amber-700 font-bold leading-tight mt-1 mx-auto" style="min-width:8.5rem" x-text="textoEntran(item)"></div>
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        <!-- Como viene en la factura (caja, paca…); el inventario se guarda siempre en unidades -->
                                        <select :value="item.factor || 1" @change="elegirPresentacion(item, $event.target)"
                                                class="text-xs py-1 bg-amber-50 rounded border-amber-200 focus:border-amber-400 focus:ring-0 font-semibold text-amber-800">
                                            <template x-for="u in (item.unidades || [])" :key="u.factor">
                                                <option :value="u.factor" :selected="u.factor == (item.factor || 1)"
                                                        x-text="u.factor > 1 ? u.nombre + ' (' + u.factor + ')' : u.nombre"></option>
                                            </template>
                                            <option value="otra" x-text="esPeso(item) ? 'Saco de… (escribir ' + nombreBase(item).replace('libra', 'lb') + ')' : 'Caja / bulto de…'"></option>
                                        </select>
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        <input type="number" step="any" x-model.number="item.costo" @input="item.costo_escrito = (item.factor || 1) === 1; recalcPrecioA(item); updateTotals()"
                                            class="w-24 text-center text-sm py-1 bg-gray-50 rounded border-gray-200 focus:border-sky-400 focus:ring-0 font-semibold text-sky-600">
                                        <div class="text-[11px] text-gray-400 mt-0.5" x-text="(item.factor || 1) > 1 ? 'por ' + nombrePres(item).toLowerCase() + ' · $' + costoBase(item).toFixed(4) + ' c/u' : 'por ' + nombreBase(item)"></div>
                                        <button type="button" x-show="(item.factor || 1) === 1" @click="abrirCaja(item)"
                                            class="mt-1 inline-flex items-center gap-1 whitespace-nowrap min-h-[28px] px-2 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-semibold text-amber-800 hover:bg-amber-100">
                                            <i class="fas fa-box"></i> ¿Es de la caja?
                                        </button>
                                    </td>
                                    <td class="py-3 px-3 text-center">
                                        <div class="relative inline-flex items-center">
                                            <input type="number" step="0.1" min="0" x-model.number="item.margen_pct" @input="recalcPrecioA(item)"
                                                class="w-16 text-center text-sm py-1 bg-emerald-50 rounded border-emerald-200 focus:border-emerald-400 focus:ring-0 font-semibold text-emerald-700 pr-4">
                                            <span class="absolute right-1.5 text-xs text-emerald-500 pointer-events-none font-bold">%</span>
                                        </div>
                                    </td>
                                    <td class="py-3 px-3 text-center align-top">
                                        <input type="number" step="any" min="0" x-model.number="item.precio_a" @input="item.precio_escrito = true; recalcMargen(item)"
                                            :title="'Precio de 1 ' + nombreBase(item)"
                                            class="w-22 text-center text-sm py-1 bg-sky-50 rounded border-sky-200 focus:border-sky-400 focus:ring-0 font-semibold text-sky-700">
                                        <div class="text-[11px] text-gray-400 mt-0.5" x-text="'por ' + nombreBase(item)"></div>
                                        <button type="button" x-show="(item.factor || 1) === 1" @click="abrirCaja(item)"
                                            class="mt-1 inline-flex items-center gap-1 whitespace-nowrap min-h-[28px] px-2 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-semibold text-amber-800 hover:bg-amber-100">
                                            <i class="fas fa-box"></i> ¿Es de la caja?
                                        </button>
                                        <!-- Precio unitario tan alto como el costo de toda la presentación: casi seguro es el precio del bulto -->
                                        <div x-show="pareceDelBulto(item)" class="mt-1 text-[11px] text-red-600 font-semibold leading-tight">
                                            ¿Es el precio del <span x-text="nombrePres(item).toLowerCase()"></span>?
                                            <button type="button" @click="moverAlBulto(item)" class="block mx-auto mt-0.5 px-2 py-0.5 rounded bg-red-50 border border-red-200 hover:bg-red-100">
                                                Sí, pasarlo al <span x-text="nombrePres(item).toLowerCase()"></span>
                                            </button>
                                        </div>
                                        <!-- Precio de la presentación (bulto, caja…) en esta tienda -->
                                        <div x-show="presSeleccionada(item)" class="mt-1.5 pt-1.5 border-t border-sky-100">
                                            <div class="text-[11px] text-sky-600 font-semibold" x-text="nombrePres(item) + ' $'"></div>
                                            <input type="number" step="any" min="0" x-model.number="item.precio_pres"
                                                :title="'Precio de venta de 1 ' + nombrePres(item).toLowerCase() + ' en esta tienda'"
                                                class="w-22 text-center text-xs py-0.5 bg-white rounded border-sky-200 focus:border-sky-400 focus:ring-0 font-semibold text-sky-700">
                                            <div class="text-[11px]" :class="margenPres(item) === null ? 'text-gray-300' : (margenPres(item) < 0 ? 'text-red-600' : 'text-emerald-600')"
                                                 x-text="margenPres(item) === null ? 'sin precio' : 'margen ' + margenPres(item).toFixed(0) + '%'"></div>
                                        </div>
                                    </td>
                                    <td class="py-3 px-3">
                                        <select x-model="item.deposito_id"
                                            class="text-xs py-1 bg-gray-50 rounded border-gray-200 focus:border-sky-400 focus:ring-0">
                                            <?php foreach ($depositos as $d): ?>
                                            <option value="<?= $d['deposito_id'] ?>"><?= htmlspecialchars($d['nombre']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </td>
                                    <td class="py-3 pl-3 text-right">
                                        <!-- Importe de la fila (como en la factura): al cambiarlo se recalcula el costo unitario exacto -->
                                        <input type="number" step="any" min="0" :value="importe(item).toFixed(2)" @change="fijarImporte(item, $event.target.value)"
                                            title="Escribe el total de la fila de la factura y el costo unitario se calcula solo"
                                            class="w-24 text-right text-sm py-1 bg-gray-50 rounded border-gray-200 focus:border-sky-400 focus:ring-0 font-semibold text-gray-700">
                                        <!-- ITBMS por producto: en la factura del proveedor unos productos lo llevan y otros no -->
                                        <label x-show="compra.con_itbms" class="mt-1 flex items-center justify-end gap-1 text-[11px] cursor-pointer select-none"
                                               :class="item.con_itbms ? 'text-sky-600 font-semibold' : 'text-gray-400'">
                                            <input type="checkbox" x-model="item.con_itbms" @change="updateTotals()" class="rounded border-gray-300 text-sky-500 focus:ring-sky-400 w-3 h-3">
                                            <span x-text="item.con_itbms ? 'ITBMS $' + itbmsLinea(item).toFixed(2) : 'ITBMS'"></span>
                                        </label>
                                    </td>
                                    <td class="py-3 text-center">
                                        <button @click="removeItem(index)" class="text-gray-300 hover:text-red-400 transition-colors text-sm">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </td>
                                </tr>
                            </template>
                            <template x-if="items.length === 0">
                                <tr>
                                    <td colspan="10" class="py-12 text-center text-sm text-gray-400 italic">
                                        <i class="fas fa-shopping-basket text-gray-200 text-2xl block mb-2"></i>
                                        No hay productos en esta orden
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tab: Notas -->
            <div x-show="tab === 'notas'" class="px-8 py-5">
                <textarea x-model="compra.notas" rows="5"
                    placeholder="Defina sus términos, condiciones u observaciones de la compra..."
                    class="w-full text-sm text-gray-700 bg-transparent border-0 resize-none outline-none placeholder-gray-300 focus:ring-0 p-0"></textarea>
            </div>

        </div><!-- /tabs -->

        <!-- Pie del documento: notas rápidas + totales -->
        <div class="px-8 py-5 border-t border-gray-100 flex items-end justify-between gap-8">
            <div class="flex-1 max-w-sm">
                <p class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-1">Términos y condiciones</p>
                <textarea x-model="compra.terminos" rows="2"
                    placeholder="Defina sus términos y condiciones..."
                    class="w-full text-sm text-gray-500 bg-transparent border-0 resize-none outline-none placeholder-gray-300 focus:ring-0 p-0"></textarea>
            </div>

            <div class="text-right space-y-1.5 shrink-0">
                <div class="flex items-center justify-between gap-16 text-sm text-gray-500">
                    <span>Importe base:</span>
                    <span class="font-semibold text-gray-700" x-text="'$' + totals.subtotal.toFixed(2)">$0.00</span>
                </div>
                <label class="flex items-center justify-end gap-2 text-xs text-gray-500 cursor-pointer select-none">
                    <input type="checkbox" x-model="compra.con_itbms" @change="activarItbms()" class="rounded border-gray-300 text-sky-500 focus:ring-sky-400">
                    El proveedor cobra ITBMS
                </label>
                <p class="text-[11px] text-gray-400 max-w-[16rem] ml-auto" x-show="compra.con_itbms">
                    Marca <b>ITBMS</b> debajo del importe solo en los productos que lo llevan en la factura.
                </p>
                <div class="flex items-center justify-between gap-16 text-sm text-gray-500" x-show="compra.con_itbms">
                    <span>ITBMS (7%) <span class="text-xs text-gray-400" x-text="'· ' + items.filter(i => i.con_itbms).length + ' de ' + items.length + ' productos'"></span>:</span>
                    <span class="font-semibold text-gray-700" x-text="'$' + totals.itbms.toFixed(2)">$0.00</span>
                </div>
                <div class="flex items-center justify-between gap-16 pt-2 border-t border-gray-100 text-sm">
                    <span class="font-semibold text-gray-700">Total:</span>
                    <span class="text-xl font-extrabold text-sky-600" x-text="'$' + totals.total.toFixed(2)">$0.00</span>
                </div>
            </div>
        </div>

    </div><!-- /documento -->

    <!-- Modal: la factura trae el costo (y precio) de la caja; se divide y se llena la línea por unidad -->
    <div x-show="caja.abierta" class="fixed inset-0 z-50 flex items-center justify-center" x-cloak
         @keydown.escape.window="caja.abierta && cerrarCaja()">
        <div class="fixed inset-0 bg-gray-900/50" @click="cerrarCaja()"></div>
        <div class="relative bg-white rounded-2xl shadow-xl w-full max-w-sm mx-4 z-10 max-h-[92vh] overflow-y-auto">
            <template x-if="caja.item">
                <div class="p-6">
                    <div class="flex items-center gap-3 mb-3">
                        <div class="w-9 h-9 bg-amber-500 rounded-xl flex items-center justify-center shrink-0">
                            <i class="fas fa-box text-white text-sm"></i>
                        </div>
                        <div class="min-w-0">
                            <h3 class="text-base font-bold text-gray-900">Precio por caja</h3>
                            <p class="text-xs text-gray-500 font-semibold" x-text="caja.item?.nombre"></p>
                        </div>
                    </div>
                    <p class="text-sm text-gray-500 mb-3">Escribe lo que dice la factura y el sistema saca lo de cada <span x-text="caja.item && nombreBase(caja.item)"></span>.</p>

                    <div class="space-y-3 mb-3">
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1" x-text="caja.item && preguntaTrae(nombreBase(caja.item))"></label>
                            <input type="number" step="any" min="0" x-ref="cajaTrae" x-model.number="caja.trae"
                                @focus="$event.target.select()" @keydown.enter.prevent="aplicarCaja()"
                                class="w-full py-2.5 px-3 text-lg font-semibold rounded-lg border border-gray-200 focus:ring-1 focus:ring-amber-400 focus:border-amber-400 outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Costo de la caja $</label>
                            <input type="number" step="any" min="0" x-model.number="caja.costo"
                                @focus="$event.target.select()" @keydown.enter.prevent="aplicarCaja()"
                                class="w-full py-2.5 px-3 text-lg font-semibold rounded-lg border border-gray-200 focus:ring-1 focus:ring-amber-400 focus:border-amber-400 outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-600 mb-1">Precio de venta de la caja $ (opcional)</label>
                            <input type="number" step="any" min="0" x-model.number="caja.precio"
                                @focus="$event.target.select()" @keydown.enter.prevent="aplicarCaja()"
                                class="w-full py-2.5 px-3 text-lg font-semibold rounded-lg border border-gray-200 focus:ring-1 focus:ring-amber-400 focus:border-amber-400 outline-none">
                        </div>
                    </div>

                    <div x-show="calculoCaja().valido" class="mb-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2.5">
                        <p class="text-base font-bold text-emerald-800" x-text="calculoCaja().texto"></p>
                        <p class="text-sm font-semibold text-emerald-700" x-text="calculoCaja().entran"></p>
                    </div>

                    <div x-show="calculoCaja().avisoCajas" class="mb-3 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-800">
                        <p x-text="calculoCaja().avisoCajas"></p>
                        <button type="button" @click="sonCajas()" x-text="calculoCaja().botonCajas"
                            class="mt-1.5 px-3 py-1.5 rounded-lg bg-white border border-amber-300 font-semibold hover:bg-amber-100"></button>
                    </div>

                    <div x-show="calculoCaja().avisoCara" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 font-medium"
                        x-text="calculoCaja().avisoCara"></div>

                    <div class="flex gap-2">
                        <button type="button" @click="cerrarCaja()"
                            class="flex-1 py-2 border border-gray-200 text-gray-600 rounded-lg text-sm font-medium hover:bg-gray-50 transition">
                            Cancelar
                        </button>
                        <button type="button" @click="aplicarCaja()" :disabled="!calculoCaja().valido"
                            class="flex-1 py-2 bg-amber-500 text-white rounded-lg text-sm font-semibold hover:bg-amber-600 transition shadow-sm disabled:opacity-50">
                            Usar estos precios
                        </button>
                    </div>
                </div>
            </template>
        </div>
    </div>

</div><!-- /x-data -->

<script src="/assets/js/lector-teclado.js?v=2"></script>
<script>
function compraForm() {
    return {
        proveedores: <?= json_encode(array_map(fn($p) => ['id' => $p->proveedor_id, 'nombre' => $p->nombre], $proveedores ?? [])) ?>,
        modalProveedor: false,
        creandoProv: false,
        nuevoProveedor: { nombre: '', telefono: '', ruc: '' },

        searchQuery: '',
        resultados: [],
        buscado: false,
        modalCrear: false,
        creando: false,
        errorProducto: '',
        parecidos: [],
        nuevoProducto: { nombre: '', codigo: '', costo: 0, categoria_id: '' },
        // Márgenes por defecto (Configuración → Sistema → Márgenes por Defecto en Compras)
        margenDefaultA: <?= json_encode($margen_precio_a ?? 35) ?>,
        margenDefaultB: <?= json_encode($margen_precio_b ?? 20) ?>,
        margenDefaultC: <?= json_encode($margen_precio_c ?? 10) ?>,
        compraId: <?= $editar ? (int) $editar['compra_id'] : 'null' ?>,
        items: <?= $editar ? json_encode($editar['items'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : '[]' ?>,
        compra: <?= $editar ? json_encode($editar['compra'], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) : "{
            proveedor_id: '',
            numero_factura: '',
            fecha_compra: new Date().toISOString().split('T')[0],
            fecha_esperada: '',
            terminos: '',
            notas: '',
            con_itbms: false,
            sin_factura: false
        }" ?>,
        totals: { subtotal: 0, itbms: 0, total: 0 },
        // Ventana "Precio por caja" (no entra en el borrador; item es la misma línea de items)
        caja: { abierta: false, item: null, trae: '', costo: '', precio: '' },

        // Borrador en el navegador: se guarda en cada cambio y se recupera si la página se recarga,
        // se cierra la sesión o se cambia de tienda antes de guardar (antes se perdía todo lo escrito)
        claveBorrador: 'compra_borrador_<?= (int) \App\Libraries\Auth::id() ?>_<?= (int) ($sucursal_actual['sucursal_id'] ?? 0) ?>_<?= $editar ? (int) $editar['compra_id'] : 'nueva' ?>',
        borradorRecuperado: false,
        borradorHora: '',
        guardando: false,
        enviando: false, // mientras se guarda: bloquea un segundo clic

        init() {
            // Pistola de códigos escaneando con el cursor fuera del buscador
            if (window.LectorTeclado) LectorTeclado.escuchar(c => this.agregarPorCodigo(c));
            this.recuperarBorrador();
            // Líneas sin presentaciones (borradores viejos): solo la unidad base
            this.items.forEach(i => {
                if (!Array.isArray(i.unidades) || !i.unidades.length) i.unidades = [{ nombre: 'Unidad', factor: 1 }];
                i.factor = i.factor || 1;
            });
            // Compras/borradores de antes del ITBMS por producto: el 7% era sobre toda la factura
            if (this.compra.con_itbms && !this.items.some(i => i.con_itbms)) this.items.forEach(i => { i.con_itbms = true; });
            this.updateTotals();
            this.$watch('items', () => this.guardarBorrador());
            this.$watch('compra', () => this.guardarBorrador());
            window.addEventListener('beforeunload', (e) => {
                if (!this.guardando && this.items.length) { e.preventDefault(); e.returnValue = ''; }
            });
        },

        recuperarBorrador() {
            try {
                const b = JSON.parse(localStorage.getItem(this.claveBorrador) || 'null');
                if (!b || !Array.isArray(b.items) || !b.items.length) return;
                this.items  = b.items;
                this.compra = Object.assign({}, this.compra, b.compra || {});
                this.borradorRecuperado = true;
                this.borradorHora = b.hora ? new Date(b.hora).toLocaleString('es-PA', { day: '2-digit', month: '2-digit', hour: '2-digit', minute: '2-digit' }) : '';
            } catch (e) { /* sin almacenamiento disponible */ }
        },

        guardarBorrador() {
            try {
                if (this.items.length) {
                    localStorage.setItem(this.claveBorrador, JSON.stringify({ items: this.items, compra: this.compra, hora: Date.now() }));
                } else {
                    localStorage.removeItem(this.claveBorrador);
                }
            } catch (e) { /* lleno o bloqueado: se sigue sin borrador */ }
        },

        borrarBorrador() {
            try { localStorage.removeItem(this.claveBorrador); } catch (e) {}
        },

        async descartarBorrador() {
            if (!await Dialogo.confirmar('¿Descartar la compra recuperada? Se pierde lo que tenía.')) return;
            this.borrarBorrador();
            this.guardando = true;
            window.location.reload();
        },

        /**
         * Enter en el buscador o pistola de códigos (aunque el cursor esté en otro lado): si el código
         * coincide exacto (la búsqueda devuelve 1), agrega la línea; si no, muestra los resultados.
         */
        async agregarPorCodigo(codigo) {
            const q = String(codigo ?? this.searchQuery).trim();
            if (!q) return;
            try {
                const r = await fetch(`/api/productos/buscar?q=${encodeURIComponent(q)}`);
                const ps = (await r.json()).productos || [];
                if (ps.length === 1) {
                    this.seleccionarProducto(ps[0]);
                    this.buscado = false;
                } else {
                    this.searchQuery = q;
                    this.resultados = ps;
                    this.buscado = true;
                }
            } catch (e) { console.error(e); }
        },

        async buscarProductos() {
            if (this.searchQuery.length < 2) { this.resultados = []; this.buscado = false; return; }
            try {
                const r = await fetch(`/api/productos/buscar?q=${encodeURIComponent(this.searchQuery)}`);
                const d = await r.json();
                this.resultados = d.productos || [];
                this.buscado = true;
            } catch (e) { console.error(e); }
        },

        abrirModalProveedor() {
            this.nuevoProveedor = { nombre: '', telefono: '', ruc: '' };
            this.modalProveedor = true;
            this.$nextTick(() => this.$el.querySelector('[x-model="nuevoProveedor.nombre"]')?.focus());
        },

        async crearProveedor() {
            if (!this.nuevoProveedor.nombre.trim()) return alert('El nombre es requerido.');
            this.creandoProv = true;
            try {
                const r = await fetch('/api/compras/proveedor-rapido', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>' },
                    body: JSON.stringify(this.nuevoProveedor)
                });
                const d = await r.json();
                if (d.success) {
                    this.proveedores.push(d.proveedor);
                    this.compra.proveedor_id = d.proveedor.id;
                    this.modalProveedor = false;
                    this.nuevoProveedor = { nombre: '', telefono: '', ruc: '' };
                } else {
                    alert('Error: ' + d.error);
                }
            } catch (e) {
                alert('Error al crear el proveedor.');
            }
            this.creandoProv = false;
        },

        async abrirModalCrear() {
            const q = this.searchQuery.trim();
            this.nuevoProducto = { nombre: q, codigo: 'Generando...', costo: 0, categoria_id: '' };
            this.errorProducto = '';
            this.parecidos = [];
            this.resultados = [];
            this.buscado = false;
            this.modalCrear = true;

            try {
                const r = await fetch('/api/compras/siguiente-codigo');
                const d = await r.json();
                this.nuevoProducto.codigo = d.codigo || '';
            } catch (e) {
                this.nuevoProducto.codigo = '';
            }
        },

        usarExistente(p) {
            this.seleccionarProducto(p);
            this.parecidos = [];
            this.modalCrear = false;
        },

        async crearProducto(confirmarNuevo = false) {
            if (this.creando) return;
            this.errorProducto = '';
            if (!this.nuevoProducto.nombre.trim()) {
                this.errorProducto = 'El nombre es requerido.'; return;
            }
            if (!this.nuevoProducto.codigo.trim()) {
                this.errorProducto = 'El código es requerido.'; return;
            }
            this.creando = true;
            try {
                const r = await fetch('/api/compras/producto-rapido', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>' },
                    body: JSON.stringify({ ...this.nuevoProducto, confirmar_nuevo: confirmarNuevo })
                });
                const d = await r.json();
                if (d.success) {
                    this.seleccionarProducto(d.producto);
                    this.modalCrear = false;
                    this.errorProducto = '';
                    this.searchQuery = '';
                    this.nuevoProducto = { nombre: '', codigo: '', costo: 0, categoria_id: '' };
                } else if (d.parecidos) {
                    this.parecidos = d.parecidos;
                } else {
                    this.errorProducto = d.error || 'No se pudo crear el producto.';
                }
            } catch (e) {
                this.errorProducto = 'Error de conexión al crear el producto.';
            }
            this.creando = false;
        },

        // Presentaciones de un producto para comprar: la unidad base (factor 1) + caja, paca… (factor > 1)
        presentacionesDe(p) {
            const base = { und: 'Unidad', lb: 'Libra', kg: 'Kg', oz: 'Onza', gal: 'Galón', lt: 'Litro', m: 'Metro', pie: 'Pie', yd: 'Yarda', pulg: 'Pulgada' }[p.unidad_medida || 'und'] || 'Unidad';
            const lista = [{ nombre: base, factor: 1 }];
            (p.unidades || []).forEach(u => {
                const f = parseFloat(u.factor_conversion ?? u.factor) || 0;
                if (f > 1 && !lista.some(x => x.factor === f)) {
                    lista.push({ nombre: u.nombre, factor: f, unidad_id: parseInt(u.unidad_id, 10) || null, precio: parseFloat(u.precio_a ?? u.precio) || 0 });
                }
            });
            return lista.sort((a, b) => a.factor - b.factor);
        },
        /** Presentación elegida en la línea si es una del producto (bulto, caja…), con su unidad_id y precio. */
        presSeleccionada(item) {
            const f = item.factor || 1;
            if (f <= 1) return null;
            return (item.unidades || []).find(u => u.factor == f && u.unidad_id) || null;
        },
        /** Margen del precio de la presentación contra su costo (el costo escrito es por presentación). */
        margenPres(item) {
            const precio = parseFloat(item.precio_pres) || 0;
            const costo  = parseFloat(item.costo) || 0;
            if (!(precio > 0) || !(costo > 0)) return null;
            return (precio / costo - 1) * 100;
        },
        /** El precio por unidad es tan alto como el costo de toda la presentación → lo pusieron por bulto. */
        pareceDelBulto(item) {
            const f = item.factor || 1;
            const precio = parseFloat(item.precio_a) || 0;
            return f > 1 && precio > 0 && (parseFloat(item.costo) || 0) > 0 && precio >= (parseFloat(item.costo) || 0) * 0.8;
        },
        /** "Sí, es del bulto": ese valor pasa a precio del bulto y el de la unidad queda proporcional. */
        moverAlBulto(item) {
            const f = item.factor || 1;
            item.precio_pres = parseFloat(item.precio_a) || 0;
            item.precio_a = Math.round(item.precio_pres / f * 10000) / 10000;
            item.precio_escrito = false;
            this.recalcMargen(item);
        },
        /** Producto que se vende por peso (libra, kg, onza): se compra en sacos. */
        esPeso(item) { return ['libra', 'kg', 'onza'].includes(this.nombreBase(item)); },
        nombreBase(item) { return ((item.unidades || [])[0]?.nombre || 'Unidad').toLowerCase(); },
        nombrePres(item) { return ((item.unidades || []).find(u => u.factor == (item.factor || 1))?.nombre) || 'Unidad'; },
        unidadesBase(item) { return Math.round((parseFloat(item.cantidad) || 0) * (item.factor || 1) * 100) / 100; },
        costoBase(item) { return (parseFloat(item.costo) || 0) / (item.factor || 1); },

        plural(u) {
            if (u === 'kg') return u;
            return u === 'galón' ? 'galones' : u + (/[aeiou]$/.test(u) ? 's' : 'es');
        },
        preguntaTrae(u) {
            const masculino = ['kg', 'galón', 'litro', 'metro', 'pie'].includes(u);
            return (masculino ? '¿Cuántos ' : '¿Cuántas ') + this.plural(u) + ' trae la caja?';
        },

        // ── Precio por caja: la factura trae lo de la caja y la línea se guarda por unidad ──
        abrirCaja(item) {
            const pres = (item.unidades || []).filter(u => u.factor > 1 && u.unidad_id);
            this.caja = {
                abierta: true,
                item: item,
                trae: pres.length === 1 ? pres[0].factor : '',
                // Solo lo escrito a mano: un costo que vino guardado ya es por unidad y no se divide otra vez
                costo: item.costo_escrito ? item.costo : '',
                precio: item.precio_escrito ? item.precio_a : '',
            };
            this.$nextTick(() => requestAnimationFrame(() => this.$refs.cajaTrae?.focus()));
        },
        cerrarCaja() { this.caja.abierta = false; },
        calculoCaja() {
            const item = this.caja.item;
            const trae = parseFloat(this.caja.trae) || 0;
            const costo = parseFloat(this.caja.costo) || 0;
            const precio = parseFloat(this.caja.precio) || 0;
            const r = { valido: false, texto: '', entran: '', avisoCajas: '', botonCajas: '', avisoCara: '' };
            if (!item || !(trae > 1)) return r;

            const base = this.nombreBase(item);
            const cant = parseFloat(item.cantidad) || 0;
            const num = v => v.toLocaleString('en-US', { maximumFractionDigits: 2 });
            const unidades = n => num(n) + ' ' + (n === 1 ? base : this.plural(base));
            const cajas = n => num(n) + (n === 1 ? ' caja' : ' cajas');

            if (costo > 0) {
                r.valido = true;
                r.costo = Math.round(costo / trae * 1e10) / 1e10;
                if (precio > 0) {
                    r.precio = Math.round(precio / trae * 10000) / 10000;
                } else {
                    const prueba = { costo: r.costo, factor: 1, margen_pct: item.margen_pct };
                    this.recalcPrecioA(prueba);
                    r.precio = prueba.precio_a;
                }
                r.texto = 'Cada ' + base + ': cuesta $' + r.costo.toFixed(4) + ' · se vende a $' + r.precio.toFixed(4);
                r.entran = this.textoEntran(item) + ' = ' + cajas(Math.round(cant / trae * 100) / 100) + ' de ' + num(trae);
                const ref = parseFloat(item.costo_ref) || 0;
                if (ref > 0 && r.costo < ref / 4) {
                    r.avisoCara = 'En el sistema, 1 ' + base + ' de este producto cuesta $' + ref.toFixed(2) + ': parece que aquí 1 ' + base
                        + ' ya es la caja completa. Si es así, no dividas: cierra esta ventana y pon cuántas cajas son en Cantidad.';
                }
            }
            if (!r.avisoCara && cant > 0 && cant < trae) {
                r.avisoCajas = 'Pusiste ' + unidades(cant) + ', menos de una caja.';
                r.botonCajas = (cant === 1 ? 'Es ' : 'Son ') + cajas(cant) + ' (' + unidades(Math.round(cant * trae * 100) / 100) + ')';
            }
            return r;
        },
        sonCajas() {
            const item = this.caja.item;
            item.cantidad = Math.round((parseFloat(item.cantidad) || 0) * (parseFloat(this.caja.trae) || 0) * 100) / 100;
            this.updateTotals();
        },
        aplicarCaja() {
            const r = this.calculoCaja();
            if (!r.valido) return;
            const item = this.caja.item;
            item.costo = r.costo;
            if ((parseFloat(this.caja.precio) || 0) > 0) {
                item.precio_a = r.precio;
                this.recalcMargen(item);
            } else {
                this.recalcPrecioA(item);
            }
            item.costo_escrito = false;
            item.precio_escrito = false;
            this.updateTotals();
            this.cerrarCaja();
        },

        /** "Van a entrar 72 unidades": la cantidad convertida a la unidad del inventario. */
        textoEntran(item) {
            const n = this.unidadesBase(item);
            let u = this.nombreBase(item);
            if (n !== 1) u = this.plural(u);
            return (n === 1 ? 'Va a entrar ' : 'Van a entrar ') + n.toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' ' + u;
        },

        // "Caja / bulto de…": presentación escrita a mano para esta compra (no crea nada en el producto)
        async elegirPresentacion(item, select) {
            if (select.value !== 'otra') { this.cambiarPresentacion(item, select.value); return; }
            // Por peso (papas, arroz…): el saco trae N libras; si no, la caja trae N unidades
            const peso = this.esPeso(item);
            const pregunta = peso ? '¿Cuántas ' + this.plural(this.nombreBase(item)) + ' trae cada saco? (Ej.: 100)' : '¿Cuántas unidades trae cada caja o bulto?';
            const texto = String(await Dialogo.pedir(pregunta, '') ?? '').trim();
            // "1,000" = mil; "12,5" = 12.5
            const n = Math.round(Number(/^\d{1,3}(,\d{3})+$/.test(texto) ? texto.replace(/,/g, '') : texto.replace(',', '.')) * 100) / 100;
            if (n > 1) {
                if (!item.unidades.some(u => u.factor == n)) {
                    item.unidades = [...item.unidades, { nombre: peso ? 'Saco' : 'Caja', factor: n }].sort((a, b) => a.factor - b.factor);
                }
                this.cambiarPresentacion(item, n);
            }
            // Cancelado o inválido: el selector vuelve a mostrar la que está puesta
            this.$nextTick(() => { select.value = String(item.factor || 1); });
        },

        // Al cambiar de presentación la cantidad escrita se mantiene (1 → 1 caja) y el costo pasa a ser el de esa presentación
        cambiarPresentacion(item, valor) {
            const nuevo = parseFloat(valor) || 1;
            const base  = this.costoBase(item);
            item.factor = nuevo;
            item.costo  = Math.round(base * nuevo * 1e10) / 1e10;
            const pres = this.presSeleccionada(item);
            item.precio_pres = pres ? pres.precio : 0;
            this.updateTotals();
        },

        seleccionarProducto(p) {
            const exists = this.items.find(i => i.producto_id === p.producto_id);
            if (exists) {
                exists.cantidad++;
            } else {
                const costo = parseFloat(p.costo || 0);
                const margen = this.margenDefaultA;
                const unidades = this.presentacionesDe(p);
                // Por defecto la unidad: con la caja preseleccionada entraron 59,600 plátanos en vez de 596
                this.items.push({
                    producto_id: p.producto_id,
                    nombre: p.nombre,
                    codigo: p.codigo,
                    unidades: unidades,
                    factor: 1,
                    precio_pres: 0,
                    cantidad: 1,
                    costo: costo,
                    costo_ref: costo, // costo actual en la tienda, para avisar si la división sale absurda
                    margen_pct: margen,
                    precio_a: parseFloat(p.precio_a) || parseFloat((costo * (1 + margen / 100)).toFixed(2)),
                    precio_b: parseFloat(p.precio_b) || 0,
                    precio_c: parseFloat(p.precio_c) || 0,
                    deposito_id: <?= $depositos[0]['deposito_id'] ?? 'null' ?>,
                    con_itbms: false
                });
            }
            this.searchQuery = '';
            this.resultados = [];
            this.updateTotals();
        },

        // El precio y el margen son por unidad base: se comparan contra el costo de una unidad
        recalcPrecioA(item) {
            const costo  = this.costoBase(item);
            const margen = parseFloat(item.margen_pct) || 0;
            item.precio_a = parseFloat((costo * (1 + margen / 100)).toFixed(2));
            item.precio_escrito = false; // ya no es lo que se escribió, sino lo calculado
        },

        recalcMargen(item) {
            const costo   = this.costoBase(item);
            const precioA = parseFloat(item.precio_a) || 0;
            if (costo > 0 && precioA > 0) {
                item.margen_pct = parseFloat(((precioA / costo - 1) * 100).toFixed(2));
            }
        },

        // Margen % de Precio 2 / Precio 3 respecto al Costo Unit. (solo lectura, informativo)
        margenDe(item, campo) {
            const costo  = this.costoBase(item);
            const precio = parseFloat(item[campo]) || 0;
            if (costo > 0) {
                return 'Margen ' + ((precio / costo - 1) * 100).toFixed(1) + '%';
            }
            // Sin Costo Unit. registrado (0): no hay con qué calcular el margen real,
            // así que se compara contra Precio 1 para no dejar el dato en blanco.
            const precioA = parseFloat(item.precio_a) || 0;
            if (precioA > 0) {
                const diff = ((precio / precioA - 1) * 100).toFixed(1);
                return 'vs P1 ' + (diff > 0 ? '+' : '') + diff + '%';
            }
            return 'Margen —';
        },

        removeItem(index) {
            this.items.splice(index, 1);
            this.updateTotals();
        },

        // Importe de una fila en centavos, igual que en la factura del proveedor
        importe(item) {
            return Math.round((parseFloat(item.cantidad) || 0) * (parseFloat(item.costo) || 0) * 100) / 100;
        },

        // Se escribe el total de la fila (ej. $25.00 por 24 unidades) y el costo unitario queda exacto (1.0416666667)
        fijarImporte(item, valor) {
            const total = parseFloat(valor);
            const cant  = parseFloat(item.cantidad) || 0;
            if (!(total >= 0) || cant <= 0) return;
            item.costo = Math.round(total / cant * 1e10) / 1e10;
            this.recalcPrecioA(item);
            this.updateTotals();
        },

        // ITBMS 7% de una fila (como en la factura del proveedor, que lo calcula por producto)
        itbmsLinea(item) {
            return this.compra.con_itbms && item.con_itbms ? Math.round(this.importe(item) * 7) / 100 : 0;
        },

        // Al marcar "El proveedor cobra ITBMS" sin ninguna fila marcada se marcan todas; luego se desmarcan las exentas
        activarItbms() {
            if (this.compra.con_itbms && !this.items.some(i => i.con_itbms)) this.items.forEach(i => { i.con_itbms = true; });
            this.updateTotals();
        },

        updateTotals() {
            let sub = 0, itbms = 0;
            // El total es la suma de las filas ya redondeadas, como en la factura (antes podía dar 842.49 con filas que suman 842.50)
            this.items.forEach(i => { sub += this.importe(i); itbms += this.itbmsLinea(i); });
            sub = Math.round(sub * 100) / 100;
            this.totals.subtotal = sub;
            this.totals.itbms    = Math.round(itbms * 100) / 100;
            this.totals.total    = Math.round((sub + this.totals.itbms) * 100) / 100;
        },

        async saveCompra(recibir = true) {
            // Un segundo clic mientras se guarda duplicaba la compra (COMP-S-2026-000029/000030, 16/11)
            if (this.enviando) return;
            if (!this.compra.proveedor_id) return alert('Seleccione un proveedor');
            if (this.items.length === 0)   return alert('Agregue al menos un producto');
            const sospechosos = this.items.filter(i => this.pareceDelBulto(i)).map(i => '• ' + i.nombre + ': $' + i.precio_a + ' por ' + this.nombreBase(i));
            if (sospechosos.length && !await Dialogo.confirmar('Estos precios por UNIDAD son tan altos como el costo de todo el ' + 'bulto/caja:\n\n' + sospechosos.join('\n')
                + '\n\nSi es el precio del bulto, cancela y usa "Sí, pasarlo al bulto". ¿Guardar así de todos modos?')) return;
<?php if (ver_costos()): ?>
            const caros = this.items.filter(i => !this.pareceDelBulto(i) && (parseFloat(i.precio_a) || 0) > 0 && this.costoBase(i) > parseFloat(i.precio_a))
                .map(i => '• ' + i.nombre + ': costo $' + this.costoBase(i).toFixed(4) + ' por ' + this.nombreBase(i) + ', precio de venta $' + parseFloat(i.precio_a).toFixed(2));
            if (caros.length && !await Dialogo.confirmar('El costo es mayor que el precio de venta:\n\n' + caros.join('\n')
                + '\n\n¿Escribiste el costo de la caja o bulto en vez del de la unidad?\n\n¿Guardar así de todos modos?')) return;
<?php endif; ?>

            const accion = this.compraId
                ? (recibir ? 'guardar la orden y pasar a recibirla' : 'guardar los cambios de la orden')
                : (recibir ? 'registrar esta entrada de inventario' : 'guardar como orden pendiente');
            if (!await Dialogo.confirmar('¿Seguro que desea ' + accion + '?')) return;
            if (this.enviando) return;
            this.enviando = true;

            try {
                const cuerpo = {
                        ...this.compra,
                        ...this.totals,
                        // El servidor recibe unidades base: 2 cajas de 12 a $30 → 24 unidades a $2.50
                        items: this.items.map(i => {
                            const f = i.factor || 1;
                            const { unidades, factor, precio_pres, con_itbms, costo_escrito, precio_escrito, costo_ref, ...linea } = i;
                            const pres = this.presSeleccionada(i);
                            return { ...linea, itbms: this.itbmsLinea(i), cantidad: Math.round((parseFloat(i.cantidad) || 0) * f * 100) / 100, costo: Math.round((parseFloat(i.costo) || 0) / f * 1e10) / 1e10,
                                     pres_factor: f, pres_nombre: f > 1 ? this.nombrePres(i) : '',
                                     // Precio de venta del bulto/caja en esta tienda (si se cambió aquí)
                                     pres_unidad_id: pres ? pres.unidad_id : null, pres_precio: pres ? (parseFloat(precio_pres) || 0) : 0 };
                        }),
                        guardar_como_pendiente: !recibir
                };
                // Editando: se guarda la orden (sigue pendiente) y "recibir" lleva a la pantalla de recepción
                const enviar = () => fetch(this.compraId ? `/compras/${this.compraId}/actualizar` : '/compras/guardar', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>' },
                    body: JSON.stringify(cuerpo)
                });
                let res = await enviar();
                let json;
                try {
                    json = await res.json();
                    // Cantidades o costos que no cuadran con lo que se suele comprar: preguntar y reenviar
                    if (res.status === 409 && json.avisos) {
                        if (!await Dialogo.confirmar(json.avisos.map(a => '• ' + a).join('\n\n') + '\n\n¿Está bien así?',
                            { titulo: json.error, ok: 'Sí, está bien', cancelar: 'Revisar' })) {
                            this.enviando = false;
                            return;
                        }
                        cuerpo.confirmar_avisos = true;
                        res = await enviar();
                        json = await res.json();
                    }
                } catch (e) {
                    // La sesión venció (el servidor respondió con la página de login): lo escrito queda en el borrador
                    alert('Tu sesión se cerró. La compra quedó guardada en este navegador: inicia sesión y vuelve a "Nueva compra" para recuperarla.');
                    this.enviando = false;
                    return;
                }
                if (json.success) {
                    this.borrarBorrador();
                    this.guardando = true;
                    window.location.href = this.compraId
                        ? (recibir ? `/compras/${this.compraId}/recibir` : `/compras/${this.compraId}`)
                        : (recibir ? '/compras' : `/compras/${json.compra_id}`);
                } else {
                    alert('Error: ' + json.error);
                    this.enviando = false;
                }
            } catch (e) {
                alert('Ocurrió un error al guardar la compra');
                this.enviando = false;
            }
        }
    }
}
</script>

<?php $this->endSection(); ?>
