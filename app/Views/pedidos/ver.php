<?php
$this->extend('layouts/app');
$this->section('content');
?>
<?= view('pedidos/_ver', ['pedido' => $pedido, 'movil' => false, 'base' => '/pedidos']) ?>
<?php $this->endSection(); ?>
