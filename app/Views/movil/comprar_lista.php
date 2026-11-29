<?php
/** Pedidos por comprar (comprador en la ciudad). Variable: $pedidos */
$this->extend('layouts/movil');
?>
<?php $this->section('content'); ?>

<p class="text-xs mb-3" style="color:var(--ink-soft)">Pedidos de las tiendas que faltan por comprar. Abre uno y ve marcando lo que compras.</p>

<div class="flex flex-col gap-2 pb-4">
  <?php if (empty($pedidos)): ?>
    <div class="card text-center py-8">
      <p class="text-3xl mb-2">🎉</p>
      <p class="text-sm font-medium">No hay pedidos por comprar</p>
      <p class="text-xs mt-1" style="color:var(--ink-soft)">Cuando una tienda mande un pedido aparece aquí.</p>
    </div>
  <?php endif; ?>
  <?php foreach ($pedidos as $p):
      $total = (int) $p['lineas']; $hechos = (int) $p['comprados'] + (int) $p['no_encontrados'];
      $pct = $total > 0 ? (int) round($hechos * 100 / $total) : 0;
      $enCurso = $p['pedido_estado'] === 'en_compra'; ?>
    <a href="/m/comprar/<?= (int) $p['compra_id'] ?>" class="card !p-3 block">
      <div class="flex items-center gap-3">
        <div class="badge-icon text-lg" style="background:var(--orange-light)">🛒</div>
        <div class="flex-1 min-w-0">
          <p class="text-sm font-semibold truncate">🚚 <?= esc($p['proveedor']) ?></p>
          <p class="text-xs truncate" style="color:var(--ink-soft)">🏪 <?= esc($p['tienda']) ?> · <?= esc($p['numero_factura']) ?> · <?= date('d/m/Y', strtotime((string) $p['fecha_registro'])) ?></p>
        </div>
        <div class="text-right flex-shrink-0">
          <span class="text-[10px] px-1.5 py-0.5 rounded" style="background:<?= $enCurso ? 'var(--amber-light)' : 'var(--orange-light)' ?>; color:<?= $enCurso ? 'var(--amber-dark)' : 'var(--orange)' ?>"><?= $enCurso ? 'Comprando' : 'Nuevo' ?></span>
        </div>
      </div>
      <div class="mt-2.5">
        <div class="flex justify-between text-[11px] mb-1" style="color:var(--ink-soft)"><span><?= $hechos ?> de <?= $total ?> productos</span><span><?= $pct ?>%</span></div>
        <div class="h-1.5 rounded-full" style="background:var(--line)"><div class="h-1.5 rounded-full" style="width:<?= $pct ?>%; background:var(--green)"></div></div>
      </div>
    </a>
  <?php endforeach; ?>
</div>

<?php $this->endSection(); ?>
