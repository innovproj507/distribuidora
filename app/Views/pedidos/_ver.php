<?php
/**
 * Pedido de compra (web y celular): cabecera, líneas pedido vs comprado, fotos de factura y anular.
 * Variables: $pedido (ficha), $movil (bool), $base ('/pedidos' | '/m/pedidos'), $puedeAnular
 */
use App\Libraries\PedidoTiendaService as S;

[, $txt, $cls] = S::etiquetaEstado($pedido);
$n   = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ','), '0'), '.');
$ver = ver_costos();
$puedeAnular = \App\Libraries\Auth::can('compras.crear') && in_array($pedido['estado'], ['pendiente'], true);
$editable    = $pedido['estado'] === 'pendiente' && in_array((string) ($pedido['pedido_estado'] ?? 'enviado'), ['enviado', 'en_compra'], true);
$api = $movil ? '/m/api/pedidos' : '/pedidos';
$fotoUrl = fn (int $i) => $movil ? "/m/api/compra/{$pedido['compra_id']}/factura/{$i}" : "/compras/{$pedido['compra_id']}/factura/{$i}";
$compraUrl = ($movil ? '/m/compras/' : '/compras/') . (int) $pedido['compra_id'];
?>
<div class="<?= $movil ? 'pb-4 m-compacto' : '' ?>">
  <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
    <a href="<?= $base ?>" class="text-sm text-gray-500 hover:text-gray-800"><i class="fas fa-arrow-left mr-1"></i>Pedidos</a>
    <div class="barra-acciones flex gap-2 print:hidden">
      <?php if ($pedido['estado'] === 'pendiente' && ($pedido['pedido_estado'] ?? '') === 'comprado'): ?>
        <a href="<?= $compraUrl ?><?= $movil ? '' : '/recibir' ?>" class="px-3 py-2 rounded-xl text-sm font-semibold text-white" style="background:#14532d"><i class="fas fa-box-open mr-1"></i>Recibir mercancía</a>
      <?php endif; ?>
      <?php if ($editable): ?><a href="<?= $base ?>/<?= (int) $pedido['compra_id'] ?>/editar" class="px-3 py-2 rounded-xl text-sm font-semibold text-white" style="background:#ea580c"><i class="fas fa-pen-to-square mr-1"></i>Editar</a><?php endif; ?>
      <a href="<?= esc($waUrl, 'attr') ?>" target="_blank" rel="noopener" class="px-3 py-2 rounded-xl text-sm font-semibold text-white" style="background:#25D366" title="<?= $destinatario['wa'] !== '' ? 'Se manda a ' . esc($destinatario['contacto'] ?: $destinatario['telefono'], 'attr') : 'WhatsApp te pedirá el contacto' ?>"><i class="fab fa-whatsapp mr-1"></i>WhatsApp</a>
      <a href="<?= $base ?>/<?= (int) $pedido['compra_id'] ?>/imprimir" target="_blank" class="px-3 py-2 rounded-xl text-sm border border-gray-200 text-gray-600 bg-white hover:bg-gray-50"><i class="fas fa-print mr-1"></i>Imprimir</a>
      <a href="<?= $base ?>/<?= (int) $pedido['compra_id'] ?>/pdf" class="px-3 py-2 rounded-xl text-sm border border-gray-200 text-gray-600 bg-white hover:bg-gray-50"><i class="fas fa-file-pdf mr-1 text-rose-500"></i>PDF</a>
      <?php if ($puedeAnular): ?><button type="button" onclick="anularPedido()" class="px-3 py-2 rounded-xl text-sm bg-rose-50 text-rose-700 font-semibold"><i class="fas fa-ban mr-1"></i>Anular</button><?php endif; ?>
    </div>
  </div>

  <div class="print:hidden mb-3 text-xs text-gray-500 flex flex-wrap items-center gap-2">
    <i class="fab fa-whatsapp text-[#25D366]"></i>
    <?php if ($destinatario['wa'] !== ''): ?>WhatsApp va a <b class="text-gray-700"><?= esc($destinatario['contacto'] ?: 'el comprador') ?></b> · <?= esc($destinatario['telefono']) ?>
    <?php else: ?><span class="text-amber-700">Sin número del comprador: WhatsApp te pedirá el contacto.</span><?php endif; ?>
    <?php if ($puedeConfig): ?><button type="button" onclick="cambiarComprador()" class="underline text-gray-600 hover:text-gray-900">Cambiar</button><?php endif; ?>
  </div>

  <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-4">
    <div class="px-4 py-3 flex flex-wrap items-center justify-between gap-3 border-b border-gray-100" style="background:#f9fafb">
      <div>
        <p class="text-lg font-bold text-gray-900"><i class="fas fa-truck text-gray-400 mr-1.5"></i><?= esc($pedido['proveedor']) ?></p>
        <p class="text-xs text-gray-500"><span class="font-mono"><?= esc($pedido['numero_factura']) ?></span> · <?= date('d/m/Y H:i', strtotime((string) $pedido['fecha_registro'])) ?><?= $pedido['creador'] ? ' · hizo: ' . esc($pedido['creador']) : '' ?></p>
      </div>
      <span class="text-xs px-3 py-1 rounded-full font-bold <?= $cls ?>"><?= esc($txt) ?></span>
    </div>

    <?php if ($pedido['comprador'] || $pedido['fecha_comprado']): ?>
      <div class="px-4 py-2 text-xs text-gray-500 border-b border-gray-100">
        Compró: <b class="text-gray-700"><?= esc($pedido['comprador'] ?? '—') ?></b><?= $pedido['fecha_comprado'] ? ' · ' . date('d/m/Y H:i', strtotime((string) $pedido['fecha_comprado'])) : '' ?>
        <?php if (!empty($pedido['numero_factura_proveedor'])): ?> · Factura del proveedor: <b class="text-gray-700"><?= esc($pedido['numero_factura_proveedor']) ?></b><?php endif; ?>
      </div>
    <?php endif; ?>

    <div class="overflow-x-auto">
    <table class="w-full text-sm">
      <thead style="background:#14532d">
        <tr class="text-white text-xs uppercase tracking-wider">
          <th class="px-3 py-2.5 text-left w-10">#</th>
          <th class="px-3 py-2.5 text-left">Producto</th>
          <th class="px-3 py-2.5 text-right">Pedido</th>
          <th class="px-3 py-2.5 text-right">Comprado</th>
          <?php if ($ver): ?><th class="px-3 py-2.5 text-right">Costo</th><th class="px-3 py-2.5 text-right">Total</th><?php endif; ?>
          <th class="px-3 py-2.5 text-center">Estado</th>
          <?php if ($editable): ?><th class="px-2 py-2.5 w-8 print:hidden"></th><?php endif; ?>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($pedido['items'] as $i => $it): ?>
        <tr>
          <td class="px-3 py-2 text-gray-400"><?= $i + 1 ?></td>
          <td class="px-3 py-2"><span class="font-mono text-xs text-gray-500"><?= esc($it['codigo']) ?></span> <span class="font-medium text-gray-900"><?= esc($it['nombre']) ?></span></td>
          <td class="px-3 py-2 text-right font-semibold"><?= $n($it['pedida']) ?> <span class="text-xs font-normal text-gray-400"><?= esc($it['unidad']) ?></span>
            <?php if ($it['factor'] > 1): ?><div class="text-[11px] font-normal text-gray-400">= <?= $n($it['pedida'] * $it['factor']) ?> <?= esc($it['um']) ?></div><?php endif; ?></td>
          <td class="px-3 py-2 text-right"><?= $it['comprada'] !== null ? '<b class="text-emerald-700">' . $n($it['comprada']) . '</b>' . ($it['factor'] > 1 ? '<div class="text-[11px] font-normal text-gray-400">= ' . $n($it['comprada'] * $it['factor']) . ' ' . esc($it['um']) . '</div>' : '') : '<span class="text-gray-300">—</span>' ?></td>
          <?php if ($ver): ?>
            <td class="px-3 py-2 text-right text-gray-600"><?= $it['estado'] === 1 ? '$' . number_format($it['costo'], 2) : '<span class="text-gray-300">—</span>' ?></td>
            <td class="px-3 py-2 text-right font-semibold"><?= $it['estado'] === 1 ? '$' . number_format($it['total'], 2) : '<span class="text-gray-300">—</span>' ?></td>
          <?php endif; ?>
          <td class="px-3 py-2 text-center">
            <?php if ($it['estado'] === 1): ?><span class="text-[11px] px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-semibold">Comprado</span>
            <?php elseif ($it['estado'] === 2): ?><span class="text-[11px] px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-semibold">No hallado</span>
            <?php else: ?><span class="text-[11px] px-2 py-0.5 rounded-full bg-gray-100 text-gray-500 font-semibold">Falta</span><?php endif; ?>
          </td>
          <?php if ($editable): ?>
          <td class="px-2 py-2 text-center print:hidden">
            <?php if ($it['estado'] !== 1 && count($pedido['items']) > 1): ?>
              <button type="button" onclick="quitarLinea(<?= (int) $it['id'] ?>)" class="text-gray-300 hover:text-rose-500" title="Quitar este producto del pedido"><i class="fas fa-xmark"></i></button>
            <?php endif; ?>
          </td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
      <?php if ($ver && (int) $pedido['comprados'] > 0): ?>
      <?php $totalComprado = array_sum(array_map(fn ($x) => $x['estado'] === 1 ? $x['total'] : 0, $pedido['items'])); ?>
      <tfoot><tr class="bg-gray-50"><td colspan="4" class="px-3 py-2.5 text-right font-bold text-gray-700">Total comprado</td><td class="px-3 py-2.5 text-right"></td><td class="px-3 py-2.5 text-right font-bold text-gray-900">$<?= number_format($totalComprado, 2) ?></td><td colspan="<?= $editable ? 2 : 1 ?>"></td></tr></tfoot>
      <?php endif; ?>
    </table>
    </div>

    <?php $notasVer = \App\Libraries\PedidoTiendaService::notasUsuario((string) $pedido['notas']); if ($notasVer !== ''): ?>
      <div class="px-4 py-3 border-t border-gray-100 text-xs text-gray-500 whitespace-pre-line"><b class="text-gray-700">Notas:</b> <?= esc($notasVer) ?></div>
    <?php endif; ?>

    <?php if ($pedido['fotos']): ?>
      <div class="px-4 py-3 border-t border-gray-100">
        <p class="text-xs font-semibold text-gray-600 mb-2"><i class="fas fa-camera mr-1"></i>Fotos de la factura del proveedor</p>
        <div class="flex flex-wrap gap-2">
          <?php foreach ($pedido['fotos'] as $i => $f): ?>
            <a href="<?= $fotoUrl((int) $i) ?>" target="_blank"><img src="<?= $fotoUrl((int) $i) ?>" alt="Factura <?= $i + 1 ?>" class="w-20 h-20 rounded-lg object-cover border border-gray-200"></a>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
  </div>
</div>

<?php if ($puedeConfig): ?>
<script>
async function cambiarComprador() {
  const contacto = await Dialogo.pedir('Nombre de quien compra (ej. Danelio):', <?= json_encode((string) $destinatario['contacto'], JSON_UNESCAPED_UNICODE) ?>);
  if (contacto === null) return;
  const telefono = await Dialogo.pedir('WhatsApp de quien compra (ej. 6589-8898):', <?= json_encode((string) $destinatario['telefono']) ?>);
  if (telefono === null) return;
  try {
    const r = await fetch('<?= $movil ? '/m/api/pedidos/config' : '/pedidos/config' ?>', {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: JSON.stringify({contacto, telefono})});
    const j = await r.json().catch(() => null);
    if (!r.ok || !j || j.error) throw new Error(j && j.error ? j.error : 'No se pudo guardar.');
    location.reload();
  } catch (e) { alert(e.message); }
}
</script>
<?php endif; ?>
<?php if ($editable): ?>
<script>
async function quitarLinea(id) {
  if (!await Dialogo.confirmar('¿Quitar este producto del pedido?')) return;
  try {
    const r = await fetch('<?= $api ?>/<?= (int) $pedido['compra_id'] ?>/linea/' + id + '/quitar', {method: 'POST', headers: {'X-CSRF-TOKEN': '<?= csrf_hash() ?>', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}});
    const j = await r.json().catch(() => null);
    if (!r.ok || !j || j.error) throw new Error(j && j.error ? j.error : 'No se pudo quitar.');
    location.reload();
  } catch (e) { alert(e.message); }
}
</script>
<?php endif; ?>
<?php if ($puedeAnular): ?>
<script>
async function anularPedido() {
  const motivo = await Dialogo.pedir('¿Por qué se anula el pedido <?= esc($pedido['numero_factura'], 'js') ?>?', 'Se hizo por error');
  if (motivo === null) return;
  try {
    const r = await fetch('<?= $api ?>/<?= (int) $pedido['compra_id'] ?>/anular', {method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-TOKEN': '<?= csrf_hash() ?>', 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, body: JSON.stringify({motivo})});
    const j = await r.json().catch(() => null);
    if (!r.ok || !j || j.error) throw new Error(j && j.error ? j.error : 'No se pudo anular.');
    location.href = '<?= $base ?>';
  } catch (e) { alert(e.message); }
}
</script>
<?php endif; ?>
