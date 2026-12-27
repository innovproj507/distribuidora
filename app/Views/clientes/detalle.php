<?php $this->extend('layouts/app'); ?>
<?php $this->section('content'); ?>

<?php
$favor = (float) ($favor ?? 0);
$puedeCobrar = \App\Libraries\Auth::can('ventas.crear') || \App\Libraries\Auth::can('pos.usar');
$puedeDevolverFavor = $favor > 0 && \App\Libraries\Auth::can('cobros.anular');
?>
<!-- Breadcrumb -->
<div class="flex items-center gap-2 text-sm text-gray-400 mb-3">
    <a href="/clientes" class="hover:text-gray-600 transition-colors">Clientes</a>
    <i class="fas fa-chevron-right text-xs"></i>
    <span class="text-gray-700 font-medium"><?= esc($cliente->nombre) ?></span>
</div>

<!-- Action bar -->
<div class="flex items-center justify-between gap-2 bg-white rounded-2xl border border-gray-100 shadow-sm px-5 py-3 mb-4">
    <div class="flex flex-wrap gap-2">
        <?php if ($puedeCobrar && ($cliente->estado === 'activo' || $favor > 0 || (float) $cliente->saldo_pendiente > 0)): ?>
        <a href="/clientes/cuentas-por-cobrar?cliente=<?= (int) $cliente->cliente_id ?>"
           class="inline-flex items-center gap-1.5 px-4 py-2 bg-emerald-500 text-white rounded-lg text-sm font-semibold hover:bg-emerald-600 transition shadow-sm">
            <i class="fas fa-hand-holding-dollar"></i> Registrar abono o depósito
        </a>
        <?php endif; ?>
        <?php if ($puedeDevolverFavor): ?>
        <button type="button" onclick="document.getElementById('modal-devolver-favor').classList.remove('hidden')"
                class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-emerald-300 text-emerald-700 rounded-lg text-sm font-semibold hover:bg-emerald-50 transition">
            <i class="fas fa-rotate-left"></i> Devolver saldo a favor
        </button>
        <?php endif; ?>
        <a href="/clientes/<?= $cliente->cliente_id ?>/editar"
           class="inline-flex items-center gap-1.5 px-4 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600 transition shadow-sm">
            <i class="fas fa-pen"></i> Editar
        </a>
        <button type="button" onclick="verEstadoCuenta()"
                class="inline-flex items-center gap-1.5 px-4 py-2 text-white rounded-lg text-sm font-semibold transition shadow-sm" style="background:#25D366">
            <i class="fab fa-whatsapp"></i> Estado de cuenta
        </button>
        <a href="/clientes" class="inline-flex items-center gap-1.5 px-4 py-2 bg-white border border-gray-200 text-gray-600 rounded-lg text-sm font-medium hover:bg-gray-50 transition">
            Volver
        </a>
    </div>
    <span class="px-3 py-1.5 rounded-full text-xs font-bold text-white <?= $cliente->estado === 'activo' ? 'bg-emerald-500' : 'bg-slate-400' ?>">
        <?= ucfirst($cliente->estado) ?>
    </span>
</div>

<!-- Document card -->
<div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 mb-4">
    <h2 class="text-3xl font-bold text-gray-900 mb-1"><?= esc($cliente->nombre) ?></h2>
    <p class="text-sm text-gray-400 mb-6">
        <span class="capitalize"><?= esc($cliente->tipo) ?></span>
        <?php if ($cliente->codigo): ?> · <span class="font-mono"><?= esc($cliente->codigo) ?></span><?php endif; ?>
    </p>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-x-16">
        <div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-36 shrink-0">RUC</label>
                <span class="text-sm text-gray-800"><?= esc($cliente->ruc ?: '—') ?></span>
            </div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-36 shrink-0">DV</label>
                <span class="text-sm text-gray-600"><?= esc($cliente->dv ?: '—') ?></span>
            </div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-36 shrink-0">Teléfono</label>
                <span class="text-sm text-gray-600"><?= esc($cliente->telefono ?: '—') ?></span>
            </div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-36 shrink-0">Email</label>
                <span class="text-sm text-gray-600"><?= esc($cliente->email ?: '—') ?></span>
            </div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-36 shrink-0">Dirección</label>
                <span class="text-sm text-gray-600"><?= esc($cliente->direccion ?: '—') ?></span>
            </div>
        </div>
        <div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-36 shrink-0">Límite Crédito</label>
                <span class="text-sm text-gray-800 font-medium">$<?= number_format((float)$cliente->limite_credito, 2) ?></span>
            </div>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-36 shrink-0">Debe (pendiente)</label>
                <span class="text-sm font-semibold <?= (float)$cliente->saldo_pendiente > 0 ? 'text-red-600' : 'text-emerald-600' ?>">
                    $<?= number_format((float)$cliente->saldo_pendiente, 2) ?>
                </span>
            </div>
            <?php if ($favor > 0): ?>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-36 shrink-0">A favor</label>
                <span class="text-sm font-bold text-emerald-600">$<?= number_format($favor, 2) ?></span>
            </div>
            <?php endif; ?>
            <div class="flex items-baseline gap-4 py-2">
                <label class="text-sm font-semibold text-gray-600 w-36 shrink-0">Crédito disponible</label>
                <span class="text-sm text-gray-600">$<?= number_format(max(0, (float)$cliente->limite_credito - (float)$cliente->saldo_pendiente), 2) ?></span>
            </div>
        </div>
    </div>
</div>

<!-- Tabs -->
<div x-data="{ tab: new URLSearchParams(location.search).get('tab') === 'abonos' ? 'abonos' : 'estado' }">
    <div class="flex flex-wrap gap-1 mb-4 bg-white rounded-2xl border border-gray-100 shadow-sm p-1 w-fit max-w-full">
        <button @click="tab='estado'" :class="tab==='estado' ? 'bg-sky-500 text-white shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                class="px-4 py-1.5 rounded-lg text-sm font-semibold transition">
            Estado de cuenta
        </button>
        <button @click="tab='compras'" :class="tab==='compras' ? 'bg-sky-500 text-white shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                class="px-4 py-1.5 rounded-lg text-sm font-semibold transition">
            Historial de Compras
        </button>
        <button @click="tab='abonos'" :class="tab==='abonos' ? 'bg-sky-500 text-white shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                class="px-4 py-1.5 rounded-lg text-sm font-semibold transition">
            Abonos<?php if (!empty($abonos)): ?> (<?= count($abonos) ?>)<?php endif; ?>
        </button>
        <button @click="tab='direcciones'" :class="tab==='direcciones' ? 'bg-sky-500 text-white shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                class="px-4 py-1.5 rounded-lg text-sm font-semibold transition">
            Direcciones
        </button>
        <button @click="tab='saldos'" :class="tab==='saldos' ? 'bg-sky-500 text-white shadow-sm' : 'text-gray-500 hover:text-gray-700'"
                class="px-4 py-1.5 rounded-lg text-sm font-semibold transition">
            Saldos anteriores<?php if (!empty($saldosAnteriores)): ?> (<?= count($saldosAnteriores) ?>)<?php endif; ?>
        </button>
    </div>

    <!-- Estado de cuenta: el cuaderno del cliente (cargo, abono y saldo corrido) -->
    <div x-show="tab==='estado'">
        <?= view('clientes/_cuaderno', ['cuaderno' => $cuaderno, 'sucursalActiva' => (int) ($sucursal_actual['sucursal_id'] ?? 0)]) ?>
    </div>

    <!-- Saldos anteriores (créditos de antes del sistema) -->
    <div x-show="tab==='saldos'" x-cloak>
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden mb-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                        <th class="px-5 py-3.5 bg-gray-50/80">Número</th>
                        <th class="px-5 py-3.5 bg-gray-50/80">Fecha</th>
                        <th class="px-5 py-3.5 bg-gray-50/80">Referencia</th>
                        <th class="px-5 py-3.5 bg-gray-50/80 text-right">Monto</th>
                        <th class="px-5 py-3.5 bg-gray-50/80 text-right">Falta</th>
                        <th class="px-5 py-3.5 bg-gray-50/80">Estado</th>
                        <th class="px-5 py-3.5 bg-gray-50/80"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php foreach (($saldosAnteriores ?? []) as $s):
                        $falta = $s['estado'] === 'pendiente' ? max(0, (float) $s['monto'] - (float) $s['abonado']) : 0;
                        $color = ['pendiente' => 'bg-amber-500', 'pagada' => 'bg-emerald-500', 'anulada' => 'bg-slate-400'][$s['estado']] ?? 'bg-slate-400'; ?>
                    <tr class="<?= $s['estado'] === 'anulada' ? 'text-gray-400 line-through' : '' ?>">
                        <td class="px-5 py-3 font-bold"><?= esc($s['numero']) ?></td>
                        <td class="px-5 py-3 text-xs"><?= date('d/m/Y', strtotime($s['fecha'])) ?></td>
                        <td class="px-5 py-3 text-gray-500"><?= esc($s['referencia'] ?? '') ?></td>
                        <td class="px-5 py-3 text-right font-bold">$<?= number_format((float) $s['monto'], 2) ?></td>
                        <td class="px-5 py-3 text-right <?= $falta > 0 ? 'text-red-600 font-semibold' : '' ?>">$<?= number_format($falta, 2) ?></td>
                        <td class="px-5 py-3"><span class="px-2.5 py-1 rounded-full text-xs font-bold text-white no-underline <?= $color ?>"><?= ucfirst($s['estado']) ?></span></td>
                        <td class="px-5 py-3 text-right">
                            <?php if ($s['estado'] !== 'anulada' && (float) $s['abonado_normal'] <= 0 && \App\Libraries\Auth::can('clientes.eliminar')): ?>
                            <form action="/clientes/saldo-anterior/<?= (int) $s['saldo_id'] ?>/anular" method="POST" onsubmit="return Dialogo.enviar(event, '¿Anular <?= esc($s['numero'], 'js') ?>? Se resta del saldo del cliente.')">
                                <?= csrf_field() ?>
                                <button type="submit" class="text-xs text-red-500 hover:text-red-700 font-semibold">Anular</button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($saldosAnteriores)): ?>
                    <tr><td colspan="7" class="px-5 py-8 text-center text-sm text-gray-400">Sin saldos anteriores</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (\App\Libraries\Auth::can('clientes.editar')): ?>
        <form action="/clientes/<?= $cliente->cliente_id ?>/saldo-anterior" method="POST" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
            <?= csrf_field() ?>
            <h3 class="text-base font-bold text-gray-800 mb-1">Agregar saldo anterior</h3>
            <p class="text-xs text-gray-400 mb-4">Lo que el cliente ya debía antes de usar el sistema. Se cobra con abonos como una factura a crédito; no cuenta como venta. Para muchos clientes a la vez: <a href="/clientes/saldos-anteriores/importar" class="text-sky-600 font-semibold">importar desde Excel</a>.</p>
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                <label class="text-xs font-semibold text-gray-600">Monto
                    <input type="number" name="monto" step="0.01" min="0.01" required class="mt-1 w-full rounded-lg border-gray-200 text-sm">
                </label>
                <label class="text-xs font-semibold text-gray-600">Fecha de la deuda
                    <input type="date" name="fecha" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>" required class="mt-1 w-full rounded-lg border-gray-200 text-sm">
                </label>
                <label class="text-xs font-semibold text-gray-600 sm:col-span-2">Referencia (factura vieja, cuaderno…)
                    <input type="text" name="referencia" maxlength="100" class="mt-1 w-full rounded-lg border-gray-200 text-sm">
                </label>
                <label class="text-xs font-semibold text-gray-600 sm:col-span-4">Notas
                    <input type="text" name="notas" maxlength="500" class="mt-1 w-full rounded-lg border-gray-200 text-sm">
                </label>
            </div>
            <button type="submit" class="mt-4 inline-flex items-center gap-1.5 px-4 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600 transition shadow-sm">
                <i class="fas fa-plus"></i> Agregar saldo anterior
            </button>
        </form>
        <?php endif; ?>
    </div>

    <!-- Historial de compras -->
    <div x-show="tab==='compras'" x-cloak>
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm overflow-hidden">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left text-xs font-bold text-gray-500 uppercase tracking-wider">
                        <th class="px-5 py-3.5 bg-gray-50/80">Factura</th>
                        <th class="px-5 py-3.5 bg-gray-50/80 text-right">Total</th>
                        <th class="px-5 py-3.5 bg-gray-50/80">Estado</th>
                        <th class="px-5 py-3.5 bg-gray-50/80">Fecha</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-50">
                    <?php foreach (($ventas ?? []) as $v): ?>
                    <tr class="hover:bg-sky-50/40 transition-colors">
                        <td class="px-5 py-3.5">
                            <a href="/ventas/venta/<?= $v['venta_id'] ?>" class="text-sky-600 hover:text-sky-700 font-bold">
                                <?= esc($v['numero_factura']) ?>
                            </a>
                        </td>
                        <td class="px-5 py-3.5 text-right font-bold text-gray-800">$<?= number_format((float)$v['total'], 2) ?></td>
                        <td class="px-5 py-3.5">
                            <span class="px-2.5 py-1 rounded-full text-xs font-bold text-white <?= $v['estado'] === 'pagada' ? 'bg-emerald-500' : 'bg-slate-400' ?>">
                                <?= ucfirst($v['estado']) ?>
                            </span>
                        </td>
                        <td class="px-5 py-3.5 text-gray-400 text-xs"><?= date('d/m/Y', strtotime($v['fecha'])) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($ventas)): ?>
                    <tr><td colspan="4" class="px-5 py-10 text-center text-sm text-gray-400">Sin compras registradas</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Abonos del cliente -->
    <div x-show="tab==='abonos'" x-cloak>
        <?= view('clientes/_abonos', ['abonos' => $abonos ?? [], 'anulados' => $anulados ?? [], 'sucursalActiva' => (int) ($sucursal_actual['sucursal_id'] ?? 0)]) ?>
    </div>

    <!-- Direcciones -->
    <div x-show="tab==='direcciones'" x-cloak>
        <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
            <?php foreach (($direcciones ?? []) as $dir): ?>
            <div class="py-3 border-b border-gray-50 last:border-0">
                <p class="text-sm text-gray-800"><?= esc($dir->direccion) ?></p>
                <?php if ($dir->ciudad || $dir->provincia): ?>
                <p class="text-xs text-gray-400 mt-0.5"><i class="fas fa-location-dot text-xs mr-1"></i><?= esc(implode(', ', array_filter([$dir->ciudad, $dir->provincia]))) ?></p>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
            <?php if (empty($direcciones)): ?>
            <p class="text-sm text-gray-400 mb-4">No hay direcciones registradas.</p>
            <?php endif; ?>
            <form action="/clientes/<?= $cliente->cliente_id ?>/direccion" method="POST" class="mt-4 pt-4 border-t border-gray-50">
                <?= csrf_field() ?>
                <div class="flex items-baseline gap-4 py-2">
                    <label class="text-sm font-semibold text-gray-600 w-28 shrink-0">Dirección</label>
                    <input type="text" name="direccion" required placeholder="Nueva dirección"
                           class="flex-1 py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none">
                </div>
                <div class="flex items-baseline gap-4 py-2 mb-4">
                    <label class="text-sm font-semibold text-gray-600 w-28 shrink-0">Ciudad</label>
                    <input type="text" name="ciudad" placeholder="Ciudad / provincia"
                           class="flex-1 py-1.5 px-0 text-sm bg-transparent border-0 border-b border-gray-200 focus:border-sky-400 focus:ring-0 outline-none">
                </div>
                <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-2 bg-sky-500 text-white rounded-lg text-sm font-semibold hover:bg-sky-600 transition shadow-sm">
                    <i class="fas fa-plus"></i> Agregar Dirección
                </button>
            </form>
        </div>
    </div>
</div>

<?php if (\App\Libraries\Auth::can('cobros.anular')) echo view('clientes/_anular_abono'); ?>

<?php if ($puedeDevolverFavor): ?>
<div id="modal-devolver-favor" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6">
        <h3 class="text-lg font-bold text-gray-800 mb-1">Devolver saldo a favor</h3>
        <p class="text-sm text-gray-500 mb-4">Tiene <b class="text-emerald-600">$<?= number_format($favor, 2) ?></b> a favor.</p>
        <form action="/clientes/<?= (int) $cliente->cliente_id ?>/devolver-favor" method="POST"
              onsubmit="if (this.dataset.enviado) return false; this.dataset.enviado = 1; return true;">
            <?= csrf_field() ?>
            <label class="block text-sm font-medium text-gray-700 mb-3">Monto
                <input type="number" name="monto" step="0.01" min="0.01" max="<?= number_format($favor, 2, '.', '') ?>" value="<?= number_format($favor, 2, '.', '') ?>" required
                       class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </label>
            <label class="block text-sm font-medium text-gray-700 mb-3">¿Cómo se le devuelve?
                <select name="forma_pago" class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
                    <option value="EFECTIVO">Efectivo (sale de tu caja)</option>
                    <option value="YAPPY">Yappy</option>
                    <option value="TRANSFERENCIA">Transferencia</option>
                </select>
            </label>
            <label class="block text-sm font-medium text-gray-700 mb-4">Motivo
                <input type="text" name="motivo" minlength="3" maxlength="255" required class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg text-sm">
            </label>
            <div class="flex gap-3 justify-end">
                <button type="button" onclick="document.getElementById('modal-devolver-favor').classList.add('hidden')" class="px-4 py-2 border border-gray-300 rounded-lg text-sm text-gray-600 hover:bg-gray-50">Cancelar</button>
                <button type="submit" class="px-4 py-2 bg-emerald-600 text-white rounded-lg text-sm font-semibold hover:bg-emerald-700">Devolver</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- Estado de cuenta por WhatsApp: vista previa del mensaje antes de enviarlo -->
<div id="modal-estado" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div class="bg-white rounded-2xl shadow-xl w-full max-w-md p-6">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-lg font-bold text-gray-800"><i class="fab fa-whatsapp mr-1" style="color:#25D366"></i> Estado de cuenta</h3>
            <button type="button" onclick="document.getElementById('modal-estado').classList.add('hidden')" class="text-gray-400 hover:text-gray-600"><i class="fas fa-times"></i></button>
        </div>
        <p id="estado-tel" class="text-xs text-gray-500 mb-2"></p>
        <pre id="estado-texto" class="whitespace-pre-wrap text-sm bg-[#e7fbe6] border border-green-100 rounded-xl p-4 max-h-[55vh] overflow-y-auto font-sans text-gray-800">Cargando…</pre>
        <div class="flex gap-2 mt-4">
            <button type="button" onclick="copiarEstado()" class="flex-1 py-2.5 bg-gray-100 text-gray-700 rounded-lg text-sm font-semibold hover:bg-gray-200"><i class="far fa-copy mr-1"></i> Copiar</button>
            <a id="estado-enviar" href="#" target="_blank" rel="noopener" class="flex-[2] py-2.5 text-center text-white rounded-lg text-sm font-semibold" style="background:#25D366"><i class="fab fa-whatsapp mr-1"></i> Abrir WhatsApp</a>
        </div>
    </div>
</div>

<?php $this->endSection(); ?>

<?php $this->section('extra_js'); ?>
<script>
    let estadoTexto = '';
    async function verEstadoCuenta() {
        const modal = document.getElementById('modal-estado');
        document.getElementById('estado-texto').textContent = 'Cargando…';
        modal.classList.remove('hidden');
        try {
            const r = await fetch('/m/api/cliente/<?= (int) $cliente->cliente_id ?>/estado-cuenta', { credentials: 'same-origin', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
            const d = await r.json();
            if (!r.ok) throw new Error(d.error || 'No se pudo armar el estado de cuenta');
            estadoTexto = d.texto;
            document.getElementById('estado-texto').textContent = d.texto;
            document.getElementById('estado-tel').textContent = d.telefono ? 'Se enviará al +' + d.telefono : 'El cliente no tiene teléfono válido: WhatsApp te dejará elegir el contacto.';
            document.getElementById('estado-enviar').href = d.url;
        } catch (e) {
            document.getElementById('estado-texto').textContent = e.message;
        }
    }
    function copiarEstado() {
        if (!estadoTexto) return;
        (navigator.clipboard ? navigator.clipboard.writeText(estadoTexto) : Promise.reject()).then(
            () => alert('Mensaje copiado. Pégalo en el chat del cliente.'),
            () => Dialogo.pedir('Copia el mensaje:', estadoTexto)
        );
    }
</script>
<?php $this->endSection(); ?>
