<?php
return [
    'label'        => 'Ventas',
    'version'      => '1.0.0',
    'icon'         => 'fas fa-cash-register',
    'color'        => 'emerald',
    'hex'          => '#10b981',
    'description'  => 'Punto de venta (POS), historial de ventas, facturación y cotizaciones a clientes.',
    'category'     => 'Ventas',
    'depends'      => ['core', 'inventario', 'clientes'],
    'auto_install' => false,
    'menu_order'   => 5,
    'menu' => [
        ['type' => 'section', 'label' => 'Ventas'],
        ['type' => 'link', 'label' => 'Punto de Venta',    'icon' => 'fas fa-cash-register',  'href' => '/ventas/pos'],
        ['type' => 'link', 'label' => 'Nueva venta',       'icon' => 'fas fa-file-invoice-dollar', 'href' => '/ventas/nueva', 'permission' => 'ventas.crear'],
        ['type' => 'link', 'label' => 'Historial Ventas',  'icon' => 'fas fa-shopping-cart',  'href' => '/ventas'],
        ['type' => 'link', 'label' => 'Mi Caja',           'icon' => 'fas fa-cash-register',  'href' => '/caja',   'permission' => 'caja.usar'],
        ['type' => 'link', 'label' => 'Cajas (arqueos)',   'icon' => 'fas fa-scale-balanced', 'href' => '/cajas',  'permission' => 'cajas.ver'],
        ['type' => 'section', 'label' => 'Cotizaciones'],
        ['type' => 'link', 'label' => 'Lista de cotizaciones', 'icon' => 'fas fa-file-invoice',  'href' => '/ventas/cotizaciones'],
        ['type' => 'link', 'label' => 'Nueva cotización',      'icon' => 'fas fa-plus-circle',   'href' => '/ventas/cotizaciones/nueva', 'permission' => 'cotizaciones.crear'],
    ],
];
