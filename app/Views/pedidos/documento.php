<?php
/**
 * Pedido de compra para imprimir o en PDF (sin montos). Tablas y CSS 2.1: sirve igual en el navegador y en Dompdf.
 * Variables: $pedido (ficha), $empresa, $sucursal, $auto (bool: abre el diálogo de impresión al cargar)
 */
$empresaNombre = $empresa['nombre_comercial'] ?? $empresa['razon_social'] ?? 'Mi Empresa';
$ruc           = trim(($empresa['ruc'] ?? '') . (!empty($empresa['dv']) ? ' DV.' . $empresa['dv'] : ''));
$tienda        = (string) ($sucursal['nombre'] ?? '');
$tel           = (string) ($sucursal['telefono'] ?? $empresa['telefono'] ?? '');
$n             = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
$totalLineas   = count($pedido['items']);
$logo          = FCPATH . 'assets/img/logo.png';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Pedido <?= esc($pedido['numero_factura']) ?></title>
    <style>
        @page { size: letter; margin: 0.5in; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 11px; color: #111; margin: 0; }
        h1 { font-size: 20px; margin: 0; letter-spacing: 1px; }
        p { margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; }
        .tit td { vertical-align: top; }
        .caja { border: 1px solid #14532d; padding: 7px 10px; }
        .lineas th { background: #14532d; color: #fff; text-align: left; padding: 6px 7px; font-size: 10px; text-transform: uppercase; }
        .lineas td { border-bottom: 1px solid #ccc; padding: 7px; vertical-align: middle; }
        .der { text-align: right; } .cen { text-align: center; }
        .casilla { display: inline-block; width: 13px; height: 13px; border: 1px solid #111; }
        .lin { border-bottom: 1px solid #999; height: 16px; }
        .peq { font-size: 9px; color: #555; }
        <?php if (!empty($auto)): ?>@media print { .no-imprimir { display: none; } }<?php endif; ?>
    </style>
</head>
<body>
<?php if (!empty($auto)): ?>
    <div class="no-imprimir" style="text-align:right; margin-bottom:8px">
        <button onclick="window.print()" style="padding:6px 14px">Imprimir</button>
        <button onclick="window.close()" style="padding:6px 14px">Cerrar</button>
    </div>
<?php endif; ?>

<table class="tit">
    <tr>
        <td style="width:60%">
            <?php if (is_file($logo)): ?><img src="data:image/png;base64,<?= base64_encode((string) file_get_contents($logo)) ?>" alt="" style="height:46px"><br><?php endif; ?>
            <b style="font-size:13px"><?= esc($empresaNombre) ?></b>
            <?php if ($ruc !== ''): ?><p>RUC <?= esc($ruc) ?></p><?php endif; ?>
            <?php if ($tienda !== ''): ?><p><?= esc($tienda) ?><?= $tel !== '' ? ' · Tel. ' . esc($tel) : '' ?></p><?php endif; ?>
        </td>
        <td class="der">
            <h1>PEDIDO DE COMPRA</h1>
            <p style="font-size:14px"><b><?= esc($pedido['numero_factura']) ?></b></p>
            <p>Fecha: <?= date('d/m/Y', strtotime((string) $pedido['fecha_registro'])) ?></p>
            <?php if (!empty($pedido['creador'])): ?><p>Lo hizo: <?= esc($pedido['creador']) ?></p><?php endif; ?>
        </td>
    </tr>
</table>

<div class="caja" style="margin:12px 0">
    <table>
        <tr>
            <td><span class="peq">PROVEEDOR</span><br><b style="font-size:14px"><?= esc($pedido['proveedor']) ?></b></td>
            <td class="der"><span class="peq">PRODUCTOS</span><br><b style="font-size:14px"><?= $totalLineas ?></b></td>
        </tr>
    </table>
</div>

<table class="lineas">
    <thead>
        <tr>
            <th style="width:4%">#</th>
            <th style="width:6%" class="cen">Ok</th>
            <th style="width:13%">Código</th>
            <th>Producto</th>
            <th style="width:14%" class="der">Pedido</th>
            <th style="width:13%">Cantidad comprada</th>
            <th style="width:12%">Costo</th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($pedido['items'] as $i => $it): ?>
        <tr>
            <td><?= $i + 1 ?></td>
            <td class="cen"><span class="casilla"></span></td>
            <td><?= esc($it['codigo']) ?></td>
            <td><b><?= esc($it['nombre']) ?></b></td>
            <td class="der"><b><?= $n($it['pedida']) ?></b> <?= esc($it['unidad']) ?></td>
            <td><div class="lin"></div></td>
            <td><div class="lin"></div></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>

<?php $notasDoc = \App\Libraries\PedidoTiendaService::notasUsuario((string) $pedido['notas']); if ($notasDoc !== ''): ?>
    <div class="caja" style="margin-top:12px; border-color:#999">
        <span class="peq">NOTAS</span><br><?= nl2br(esc($notasDoc)) ?>
    </div>
<?php endif; ?>

<table style="margin-top:36px">
    <tr>
        <td style="width:45%"><div class="lin"></div><p class="peq cen">Compró</p></td>
        <td style="width:10%"></td>
        <td style="width:45%"><div class="lin"></div><p class="peq cen">Recibió en tienda</p></td>
    </tr>
</table>

<?php if (!empty($auto)): ?>
<script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
<?php endif; ?>
</body>
</html>
