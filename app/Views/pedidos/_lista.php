<?php
/**
 * Lista de pedidos de compra (web y celular).
 * Variables: $pedidos, $conteos, $filtro, $buscar, $movil (bool), $base ('/pedidos' | '/m/pedidos')
 */
use App\Libraries\PedidoTiendaService as S;

$filtros = ['todos' => 'Todos', 'nuevo' => 'Por comprar', 'en_compra' => 'Comprando', 'comprado' => 'Por recibir', 'recibido' => 'Recibidos', 'anulado' => 'Anulados'];
?>
<div class="<?= $movil ? 'pb-4 m-compacto' : '' ?>">

  <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
    <form method="get" class="flex items-center gap-2 flex-1 min-w-[12rem] max-w-md">
      <?php if ($filtro !== 'todos'): ?><input type="hidden" name="estado" value="<?= esc($filtro) ?>"><?php endif; ?>
      <div class="relative flex-1">
        <i class="fas fa-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 text-xs"></i>
        <input type="search" name="buscar" value="<?= esc($buscar) ?>" placeholder="Buscar por número o proveedor…" class="w-full pl-8 pr-3 py-2 text-sm bg-white border border-gray-200 rounded-xl focus:outline-none focus:ring-2 focus:ring-emerald-500">
      </div>
    </form>
    <a href="<?= $base ?>/nuevo" class="inline-flex items-center gap-1.5 px-4 py-2 text-white rounded-xl text-sm font-semibold shadow-sm" style="background:#14532d"><i class="fas fa-plus"></i> Nuevo pedido</a>
  </div>

  <div class="flex gap-2 overflow-x-auto text-xs font-semibold mb-4 -mx-1 px-1 pb-1">
    <?php foreach ($filtros as $k => $t): $on = $filtro === $k; ?>
      <a href="<?= $base ?>?estado=<?= $k ?><?= $buscar !== '' ? '&buscar=' . urlencode($buscar) : '' ?>"
         class="px-3 py-1.5 rounded-full border whitespace-nowrap <?= $on ? 'text-white border-transparent' : 'bg-white border-gray-200 text-gray-600 hover:bg-gray-50' ?>" <?= $on ? 'style="background:#14532d"' : '' ?>>
        <?= $t ?> <span class="<?= $on ? 'opacity-80' : 'text-gray-400' ?>"><?= (int) ($conteos[$k] ?? 0) ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <?php if (!$pedidos): ?>
    <div class="bg-white rounded-2xl border border-dashed border-gray-300 p-10 text-center">
      <i class="fas fa-clipboard-list text-4xl text-gray-300 mb-3"></i>
      <p class="font-semibold text-gray-700">No hay pedidos<?= $filtro !== 'todos' ? ' en este estado' : ' todavía' ?></p>
      <p class="text-sm text-gray-400 mt-1">Crea uno con “Nuevo pedido”: se arma como una factura, sin montos, y el comprador lo ve y compra.</p>
    </div>
  <?php else: ?>
    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
      <div class="divide-y divide-gray-100">
      <?php foreach ($pedidos as $p):
          [, $txt, $cls] = S::etiquetaEstado($p);
          $total = (int) $p['lineas']; $hechos = (int) $p['comprados'];
          $pct = $total > 0 ? (int) round($hechos * 100 / $total) : 0;
          $fotos = count(json_decode((string) ($p['comprobantes'] ?? ''), true) ?: []); ?>
        <a href="<?= $base ?>/<?= (int) $p['compra_id'] ?>" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-4 py-3 hover:bg-gray-50">
          <div class="w-9 h-9 rounded-lg flex items-center justify-center shrink-0 text-white" style="background:#14532d"><i class="fas fa-clipboard-list text-sm"></i></div>
          <div class="flex-1 min-w-[10rem]">
            <p class="font-semibold text-gray-900 text-sm"><i class="fas fa-truck text-gray-400 mr-1"></i><?= esc($p['proveedor']) ?></p>
            <p class="text-xs text-gray-500"><span class="font-mono"><?= esc($p['numero_factura']) ?></span> · <?= date('d/m/Y H:i', strtotime((string) $p['fecha_registro'])) ?><?= $p['creador'] ? ' · ' . esc($p['creador']) : '' ?></p>
          </div>
          <div class="w-40 hidden sm:block">
            <div class="flex justify-between text-[11px] text-gray-500 mb-1"><span><?= $hechos ?> de <?= $total ?></span><span><?= $pct ?>%</span></div>
            <div class="h-1.5 rounded-full bg-gray-100"><div class="h-1.5 rounded-full" style="width:<?= $pct ?>%; background:#2e9e4f"></div></div>
          </div>
          <div class="text-right shrink-0 flex flex-col items-end gap-1">
            <span class="text-[11px] px-2 py-0.5 rounded-full font-semibold <?= $cls ?>"><?= esc($txt) ?></span>
            <span class="text-[11px] text-gray-400"><?= $total ?> productos<?= $fotos ? ' · 📎 ' . $fotos : '' ?><?= $p['comprador'] ? ' · ' . esc($p['comprador']) : '' ?></span>
          </div>
        </a>
      <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>
</div>
