<?php
$this->extend('layouts/movil');
$this->section('content');
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<script src="/assets/js/lector-teclado.js?v=2"></script>
<?= view('pedidos/_form', ['catalogo' => $catalogo, 'usuarioId' => $usuarioId, 'movil' => true, 'base' => '/m/pedidos', 'api' => '/m/api/pedidos/guardar', 'editar' => $editar, 'proveedores' => $proveedores]) ?>
<?php $this->endSection(); ?>
