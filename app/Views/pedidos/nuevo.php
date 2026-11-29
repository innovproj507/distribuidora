<?php
$this->extend('layouts/app');
$this->section('content');
?>
<?= view('pedidos/_form', ['catalogo' => $catalogo, 'usuarioId' => $usuarioId, 'movil' => false, 'base' => '/pedidos', 'api' => '/pedidos/guardar', 'editar' => $editar, 'proveedores' => $proveedores]) ?>
<script src="/assets/js/lector-teclado.js?v=2"></script>
<?php $this->endSection(); ?>
