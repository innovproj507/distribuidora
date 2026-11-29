<?php
$this->extend('layouts/app');
$this->section('content');
?>
<?= view('pedidos/_lista', ['pedidos' => $pedidos, 'conteos' => $conteos, 'filtro' => $filtro, 'buscar' => $buscar, 'movil' => false, 'base' => '/pedidos']) ?>
<?php $this->endSection(); ?>
