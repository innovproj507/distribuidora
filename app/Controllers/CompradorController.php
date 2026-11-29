<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AuditService;
use App\Libraries\Auth;
use App\Libraries\Comprobantes;
use App\Libraries\Db;
use App\Libraries\PedidoTiendaService;

/**
 * Comprador en la ciudad (celular, /m/comprar): ve los pedidos de las tiendas, marca lo que va
 * comprando con la cantidad y el costo reales y al terminar el pedido queda "comprado", listo
 * para que la tienda lo reciba (el inventario sube en la recepción, no aquí).
 * Permiso: compras.comprar.
 */
class CompradorController extends BaseController
{
    /** GET /m/comprar — pedidos pendientes de comprar (de todas las tiendas). */
    public function lista(): string
    {
        return $this->render('movil.comprar_lista', [
            'page_title'  => 'Comprar pedidos',
            'headerTitle' => 'Comprar pedidos',
            'activeTab'   => 'comprar',
            'pedidos'     => PedidoTiendaService::paraComprar((int) $this->empresaId()),
        ]);
    }

    /** GET /m/comprar/{id} — lista de compras de un pedido para ir marcando. */
    public function pedido(int $id)
    {
        $pedido = PedidoTiendaService::paraMarcar($id, (int) $this->empresaId());
        if (!$pedido) {
            $this->error('Ese pedido ya no está por comprar.');
            return redirect()->to('/m/comprar');
        }
        return $this->render('movil.comprar', [
            'page_title'  => 'Pedido ' . $pedido['numero_factura'],
            'headerTitle' => 'Pedido ' . $pedido['numero_factura'],
            'activeTab'   => 'comprar',
            'pedido'      => $pedido,
            'proveedores' => Db::all("SELECT proveedor_id, nombre FROM proveedores WHERE empresa_id = ? AND estado = 'activo' ORDER BY nombre", [$this->empresaId()]),
        ]);
    }

    /** POST /m/api/comprar/{id}/linea {detalle_id, estado, cantidad, costo} */
    public function marcar(int $id)
    {
        $in = $this->jsonInput();
        try {
            Db::begin();
            $av = PedidoTiendaService::marcarLinea(
                $id, (int) ($in['detalle_id'] ?? 0), (int) ($in['estado'] ?? 0),
                (float) ($in['cantidad'] ?? 0), (float) ($in['costo'] ?? 0), (int) Auth::id(), (int) $this->empresaId()
            );
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            if (!$e instanceof \RuntimeException) log_message('error', 'Comprar pedido: ' . $e->getMessage());
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo guardar. Intenta de nuevo.'], 422);
        }
        return $this->json(['success' => true] + $av);
    }

    /** POST /m/api/comprar/{id}/factura (multipart "foto") — foto de la factura del proveedor (hasta 8 por compra). */
    public function subirFactura(int $id)
    {
        $c = Db::row(
            "SELECT compra_id, comprobantes FROM compras WHERE compra_id = ? AND empresa_id = ? AND origen = 'pedido' AND estado = 'pendiente'
               AND pedido_estado IN ('enviado', 'en_compra', 'comprado')", [$id, $this->empresaId()]);
        if (!$c) return $this->json(['error' => 'Ese pedido ya no admite fotos.'], 404);
        $fotos = json_decode((string) $c['comprobantes'], true) ?: [];
        if (count($fotos) >= 8) return $this->json(['error' => 'Ya hay 8 fotos de esta compra.'], 422);
        try {
            $ruta = Comprobantes::guardar($this->request->getFile('foto'), 'f' . $id);
        } catch (\RuntimeException $e) {
            return $this->json(['error' => $e->getMessage()], 422);
        }
        $fotos[] = $ruta;
        Db::update('compras', ['comprobantes' => json_encode($fotos)], ['compra_id' => $id]);
        AuditService::log('compras.factura_foto', "Foto de factura adjuntada a la compra #{$id}", $id, 'compra', [], $this->empresaId());
        return $this->json(['success' => true, 'total' => count($fotos), 'n' => count($fotos) - 1]);
    }

    /** GET …/compra/{id}/factura/{n} — muestra una foto de factura (quien ve compras o compra). */
    public function verFactura(int $id, int $n)
    {
        $c = Db::row("SELECT comprobantes FROM compras WHERE compra_id = ? AND empresa_id = ?", [$id, $this->empresaId()]);
        $fotos = $c ? (json_decode((string) $c['comprobantes'], true) ?: []) : [];
        $ruta  = $fotos[$n] ?? null;
        $path  = $ruta ? WRITEPATH . 'uploads/comprobantes/' . $ruta : null;
        if (!$path || !is_file($path) || str_contains((string) $ruta, '..')) {
            return $this->response->setStatusCode(404)->setBody('Foto no encontrada.');
        }
        return $this->response->setHeader('Content-Type', mime_content_type($path) ?: 'image/jpeg')
            ->setHeader('Cache-Control', 'private, max-age=86400')->setBody((string) file_get_contents($path));
    }

    /** POST /m/api/comprar/{id}/terminar {proveedor_id?, factura?, faltantes: pasar|descartar} */
    public function terminar(int $id)
    {
        $in = $this->jsonInput();
        $faltantes = ($in['faltantes'] ?? 'pasar') === 'descartar' ? 'descartar' : 'pasar';
        try {
            Db::begin();
            $r = PedidoTiendaService::terminar(
                $id, (int) Auth::id(), (int) $this->empresaId(),
                ((int) ($in['proveedor_id'] ?? 0)) ?: null, trim((string) ($in['factura'] ?? '')), $faltantes
            );
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            if (!$e instanceof \RuntimeException) log_message('error', 'Terminar pedido: ' . $e->getMessage());
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo terminar la compra.'], 422);
        }
        AuditService::log('pedidos.comprado', "Pedido {$r['numero']} comprado ({$r['comprados']} productos, faltaron {$r['faltaron']})", $id, 'compra', [], $this->empresaId());
        return $this->json(['success' => true] + $r);
    }
}
