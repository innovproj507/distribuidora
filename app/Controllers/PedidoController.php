<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\Auth;
use App\Libraries\AuditService;
use App\Libraries\CompraService;
use App\Libraries\Db;
use App\Libraries\PedidoPdf;
use App\Libraries\PedidoTiendaService;

/**
 * Pedidos de compra (internos): se arman como una factura sin montos, quedan por proveedor y el
 * comprador los ve y los compra (CompradorController). Misma pantalla en la web (/pedidos) y en
 * el celular (/m/pedidos). Permiso: pedidos.crear.
 */
class PedidoController extends BaseController
{
    private const FILTROS = ['todos', 'nuevo', 'en_compra', 'comprado', 'recibido', 'anulado'];

    // ── Web ──────────────────────────────────────────────────────────────────────────────────
    public function index()
    {
        return $this->render('pedidos.index', $this->datosLista() + ['page_title' => 'Pedidos', 'page_subtitle' => 'Lo que hay que comprar']);
    }

    public function nuevo()
    {
        return $this->render('pedidos.nuevo', $this->datosNuevo() + ['page_title' => 'Nuevo pedido', 'page_subtitle' => 'Lista de compra por proveedor']);
    }

    public function editar(int $id)
    {
        $e = PedidoTiendaService::paraEditar($id, (int) $this->empresaId(), (int) $this->sucursalId());
        if (!$e) {
            $this->error('Ese pedido ya no se puede editar (ya está comprado, recibido o anulado).');
            return redirect()->to('/pedidos');
        }
        return $this->render('pedidos.nuevo', $this->datosNuevo($e) + ['page_title' => 'Editar pedido ' . $e['numero'], 'page_subtitle' => $e['proveedor']]);
    }

    public function ver(int $id)
    {
        $p = PedidoTiendaService::ficha($id, (int) $this->empresaId(), (int) $this->sucursalId());
        if (!$p) {
            $this->error('Pedido no encontrado en esta sucursal.');
            return redirect()->to('/pedidos');
        }
        return $this->render('pedidos.ver', $this->datosEnvio($p) + ['pedido' => $p, 'movil' => false, 'base' => '/pedidos', 'page_title' => 'Pedido ' . $p['numero_factura'], 'page_subtitle' => $p['proveedor']]);
    }

    // ── Celular ──────────────────────────────────────────────────────────────────────────────
    public function movilLista()
    {
        if (!Auth::can('pedidos.crear')) return redirect()->to('/m/mas');
        return $this->render('movil.pedidos', $this->datosLista() + ['page_title' => 'Pedidos', 'headerTitle' => 'Pedidos', 'activeTab' => 'mas']);
    }

    public function movilNuevo()
    {
        if (!Auth::can('pedidos.crear')) return redirect()->to('/m/mas');
        return $this->render('movil.pedido_nuevo', $this->datosNuevo() + ['page_title' => 'Nuevo pedido', 'headerTitle' => 'Nuevo pedido', 'activeTab' => 'mas']);
    }

    public function movilEditar(int $id)
    {
        if (!Auth::can('pedidos.crear')) return redirect()->to('/m/mas');
        $e = PedidoTiendaService::paraEditar($id, (int) $this->empresaId(), (int) $this->sucursalId());
        if (!$e) {
            $this->error('Ese pedido ya no se puede editar.');
            return redirect()->to('/m/pedidos');
        }
        return $this->render('movil.pedido_nuevo', $this->datosNuevo($e) + ['page_title' => 'Editar pedido', 'headerTitle' => 'Editar pedido', 'activeTab' => 'mas']);
    }

    public function movilVer(int $id)
    {
        if (!Auth::can('pedidos.crear')) return redirect()->to('/m/mas');
        $p = PedidoTiendaService::ficha($id, (int) $this->empresaId(), (int) $this->sucursalId());
        if (!$p) {
            $this->error('Pedido no encontrado en esta sucursal.');
            return redirect()->to('/m/pedidos');
        }
        return $this->render('movil.pedido_ver', $this->datosEnvio($p) + ['pedido' => $p, 'movil' => true, 'base' => '/m/pedidos', 'page_title' => 'Pedido ' . $p['numero_factura'], 'headerTitle' => 'Pedido ' . $p['numero_factura'], 'activeTab' => 'mas']);
    }

    /** Para mandar el pedido: texto de WhatsApp, enlace al comprador y si se puede cambiar el número. */
    private function datosEnvio(array $p): array
    {
        $dest  = PedidoTiendaService::destinatario((int) $this->empresaId());
        $tienda = (string) ($this->session->get('sucursal_actual')['nombre'] ?? '');
        $texto = PedidoTiendaService::textoWhatsapp($p, $tienda);
        return [
            'destinatario' => $dest,
            'waUrl'        => 'https://wa.me/' . $dest['wa'] . '?text=' . rawurlencode($texto),
            'puedeConfig'  => Auth::can('compras.crear') || Auth::can('usuarios.gestionar'),
        ];
    }

    /** @return array{0: array, 1: array} empresa y sucursal para el encabezado del documento */
    private function empresaYSucursal(): array
    {
        return [
            Db::row("SELECT * FROM companies WHERE empresa_id = ?", [$this->empresaId()]) ?? [],
            Db::row("SELECT * FROM branches WHERE sucursal_id = ?", [$this->sucursalId()]) ?? [],
        ];
    }

    /** GET …/pedidos/{id}/imprimir — hoja limpia (con casillas para ir marcando) que abre el diálogo de impresión. */
    public function imprimir(int $id)
    {
        $p = PedidoTiendaService::ficha($id, (int) $this->empresaId(), (int) $this->sucursalId());
        if (!$p) return $this->response->setStatusCode(404)->setBody('Pedido no encontrado en esta sucursal.');
        [$empresa, $sucursal] = $this->empresaYSucursal();
        return $this->response->setBody(view('pedidos/documento', ['pedido' => $p, 'empresa' => $empresa, 'sucursal' => $sucursal, 'auto' => true]));
    }

    /** GET …/pedidos/{id}/pdf — descarga el pedido en PDF. */
    public function pdf(int $id)
    {
        $p = PedidoTiendaService::ficha($id, (int) $this->empresaId(), (int) $this->sucursalId());
        if (!$p) return $this->response->setStatusCode(404)->setBody('Pedido no encontrado en esta sucursal.');
        [$empresa, $sucursal] = $this->empresaYSucursal();
        return $this->response
            ->setHeader('Content-Type', 'application/pdf')
            ->setHeader('Content-Disposition', 'attachment; filename="' . PedidoPdf::nombreArchivo($p) . '"')
            ->setHeader('Cache-Control', 'no-cache, no-store, must-revalidate')
            ->setBody(PedidoPdf::generar($p, $empresa, $sucursal));
    }

    /** POST /pedidos/config {contacto, telefono} — a quién se le manda el pedido por WhatsApp. */
    public function config()
    {
        if (!Auth::can('compras.crear') && !Auth::can('usuarios.gestionar')) {
            return $this->json(['error' => 'Solo el dueño o el gerente cambian a quién va el pedido.'], 403);
        }
        $in  = $this->jsonInput();
        $con = mb_substr(trim((string) ($in['contacto'] ?? '')), 0, 80);
        $tel = mb_substr(trim((string) ($in['telefono'] ?? '')), 0, 30);
        if ($tel !== '' && \App\Libraries\EstadoCuenta::telefonoWhatsapp($tel) === '') {
            return $this->json(['error' => 'El número no parece válido. Ej.: 6589-8898 o +507 6589-8898.'], 422);
        }
        Db::update('companies', ['pedido_contacto' => $con ?: null, 'pedido_telefono' => $tel ?: null], ['empresa_id' => $this->empresaId()]);
        AuditService::log('pedidos.config', "Pedidos se envían a {$con} ({$tel})", (int) $this->empresaId(), 'companies', [], $this->empresaId());
        return $this->json(['success' => true] + PedidoTiendaService::destinatario((int) $this->empresaId()));
    }

    // ── Datos y acciones compartidas ─────────────────────────────────────────────────────────
    private function datosLista(): array
    {
        $empresa  = (int) $this->empresaId();
        $sucursal = (int) $this->sucursalId();
        $filtro   = (string) ($this->request->getGet('estado') ?? 'todos');
        if (!in_array($filtro, self::FILTROS, true)) $filtro = 'todos';
        $buscar = trim((string) ($this->request->getGet('buscar') ?? ''));
        return [
            'pedidos'  => PedidoTiendaService::lista($empresa, $sucursal, $filtro, $buscar),
            'conteos'  => PedidoTiendaService::conteos($empresa, $sucursal),
            'filtro'   => $filtro,
            'buscar'   => $buscar,
            'puedeAnular' => Auth::can('compras.crear'),
        ];
    }

    private function datosNuevo(?array $editar = null): array
    {
        return [
            'catalogo'    => PedidoTiendaService::catalogo((int) $this->empresaId(), (int) $this->sucursalId()),
            'usuarioId'   => (int) Auth::id(),
            'editar'      => $editar,
            'proveedores' => Db::all("SELECT proveedor_id, nombre FROM proveedores WHERE empresa_id = ? AND estado = 'activo' ORDER BY nombre", [$this->empresaId()]),
        ];
    }

    /** POST /pedidos/guardar (o /m/api/pedidos/guardar) {lineas, nuevos, notas} → un pedido por proveedor. */
    public function guardar()
    {
        if (!Auth::can('pedidos.crear')) return $this->json(['error' => 'Sin permiso para hacer pedidos.'], 403);
        $in = $this->jsonInput();
        $editarId = (int) ($in['editar_id'] ?? 0);
        if ($editarId > 0) {
            try {
                Db::begin();
                $r = PedidoTiendaService::actualizar($editarId, ((int) ($in['proveedor_id'] ?? 0)) ?: null, (array) ($in['lineas'] ?? []), (array) ($in['nuevos'] ?? []), (string) ($in['notas'] ?? ''),
                    ['empresa_id' => $this->empresaId(), 'sucursal_id' => $this->sucursalId(), 'deposito_id' => $this->depositoId()]);
                Db::commit();
            } catch (\Throwable $e) {
                Db::rollback();
                if (!$e instanceof \RuntimeException) log_message('error', 'Editar pedido: ' . $e->getMessage());
                return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo guardar el pedido.'], 422);
            }
            AuditService::log('pedidos.editar', "Pedido #{$editarId} editado ({$r['lineas']} productos)", $editarId, 'compra', [], $this->empresaId());
            return $this->json(['success' => true, 'compra_id' => $editarId, 'omitidas' => $r['omitidas']]);
        }
        try {
            Db::begin();
            $r = PedidoTiendaService::crear(
                (array) ($in['lineas'] ?? []),
                (array) ($in['nuevos'] ?? []),
                (string) ($in['notas'] ?? ''),
                '',
                ['empresa_id' => $this->empresaId(), 'sucursal_id' => $this->sucursalId(), 'deposito_id' => $this->depositoId()],
                ((int) ($in['proveedor_id'] ?? 0)) ?: null
            );
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            log_message('error', 'Pedido: ' . $e->getMessage());
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo guardar el pedido.'], 422);
        }
        AuditService::log('pedidos.crear', "Pedido {$r['numero']} creado (" . count((array) ($in['lineas'] ?? [])) . ' productos)', $r['compra_id'], 'compra', [], $this->empresaId());
        return $this->json(['success' => true, 'compra_id' => $r['compra_id'], 'numero' => $r['numero'], 'compras' => $r['compras']]);
    }

    /** POST /pedidos/{id}/linea/{detalle}/quitar — quita un producto que todavía no se compró. */
    public function quitarLinea(int $id, int $detalle)
    {
        try {
            Db::begin();
            PedidoTiendaService::quitarLinea($id, $detalle, (int) $this->empresaId(), (int) $this->sucursalId());
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo quitar el producto.'], 422);
        }
        AuditService::log('pedidos.quitar_linea', "Producto quitado del pedido #{$id}", $id, 'compra', [], $this->empresaId());
        return $this->json(['success' => true]);
    }

    /** POST /pedidos/{id}/anular {motivo} — solo mientras la mercancía no se ha recibido. */
    public function anular(int $id)
    {
        if (!Auth::can('compras.crear')) return $this->json(['error' => 'Solo el gerente anula pedidos.'], 403);
        $p = Db::row("SELECT compra_id FROM compras WHERE compra_id = ? AND empresa_id = ? AND sucursal_id = ? AND origen = 'pedido'", [$id, $this->empresaId(), $this->sucursalId()]);
        if (!$p) return $this->json(['error' => 'Pedido no encontrado en esta sucursal.'], 404);
        $in = $this->jsonInput();
        try {
            Db::begin();
            $r = CompraService::anularPendiente($id, trim((string) ($in['motivo'] ?? '')) ?: 'Pedido anulado', ['empresa_id' => $this->empresaId()]);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException || $e instanceof \DomainException ? $e->getMessage() : 'No se pudo anular el pedido.'], 422);
        }
        AuditService::log('pedidos.anular', "Pedido #{$id} anulado", $id, 'compra', [], $this->empresaId());
        return $this->json(['success' => true]);
    }
}
