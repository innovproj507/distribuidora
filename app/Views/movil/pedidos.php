<?php
$this->extend('layouts/movil');
$this->section('content');
?>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
<?= view('pedidos/_lista', ['pedidos' => $pedidos, 'conteos' => $conteos, 'filtro' => $filtro, 'buscar' => $buscar, 'movil' => true, 'base' => '/m/pedidos']) ?>
<?php $this->endSection(); ?>
