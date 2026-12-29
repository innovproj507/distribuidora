<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AuditService;
use App\Libraries\Db;
use App\Libraries\Fila;
use App\Libraries\TrasladoService;

/**
 * Traslados entre depósitos: al enviar sale del origen (traslado_salida) y queda en
 * tránsito; al recibir entra al destino (traslado_entrada).
 * Permisos por ruta: traslados.ver / crear / aprobar (recibir).
 */
class TrasladoController extends BaseController
{
    public function index(): string
    {
        $sucursalId = $this->sucursalId();
        $buscar     = trim((string) ($this->request->getGet('buscar') ?? ''));
        $porPagina  = in_array((int) $this->request->getGet('por_pagina'), [10, 25, 50, 100], true) ? (int) $this->request->getGet('por_pagina') : 25;
        $page       = max(1, (int) ($this->request->getGet('page') ?? 1));
        $offset     = ($page - 1) * $porPagina;

        $where  = '(do.sucursal_id = ? OR dd.sucursal_id = ?)';
        $params = [$sucursalId, $sucursalId];
        if ($buscar !== '') {
            $where .= " AND (CONCAT(ue.first_name, ' ', ue.last_name) LIKE ? OR ue.username LIKE ?)";
            array_push($params, "%{$buscar}%", "%{$buscar}%");
        }

        $from = "FROM traslados t
                 JOIN depositos do ON t.deposito_origen_id = do.deposito_id
                 JOIN depositos dd ON t.deposito_destino_id = dd.deposito_id
                 LEFT JOIN users ue ON t.usuario_envia_id = ue.id";

        $total = (int) Db::value("SELECT COUNT(*) {$from} WHERE {$where}", $params);

        return $this->render('traslados.index', [
            'page_title'    => 'Traslados entre Almacenes',
            'page_subtitle' => 'Mover mercancía de forma controlada',
            'traslados'     => Db::all(
                "SELECT t.*, do.nombre AS origen_nombre, dd.nombre AS destino_nombre,
                        CONCAT(ue.first_name, ' ', ue.last_name) AS usuario_envia_nombre
                 {$from} WHERE {$where}
                 ORDER BY t.traslado_id DESC
                 LIMIT {$porPagina} OFFSET {$offset}",
                $params
            ),
            'stats' => Db::row(
                "SELECT COUNT(*) AS total,
                        SUM(CASE WHEN t.estado = 'en_transito' THEN 1 ELSE 0 END) AS en_transito,
                        SUM(CASE WHEN t.estado = 'recibido' THEN 1 ELSE 0 END) AS recibidos,
                        SUM(CASE WHEN t.estado = 'cancelado' THEN 1 ELSE 0 END) AS cancelados
                 FROM traslados t
                 JOIN depositos do ON t.deposito_origen_id = do.deposito_id
                 JOIN depositos dd ON t.deposito_destino_id = dd.deposito_id
                 WHERE do.sucursal_id = ? OR dd.sucursal_id = ?",
                [$sucursalId, $sucursalId]
            ),
            'buscar'     => $buscar,
            'pagination' => paginacion($total, $page, $porPagina) + ['per_page' => $porPagina],
        ]);
    }

    /** GET /inventario/traslados/{id}/modal — detalle del traslado (productos, cantidades, ubicaciones) como fragmento para la ventana. */
    public function modal(int $id)
    {
        $s = (int) $this->sucursalId();
        $t = Db::row(
            "SELECT t.*, do.nombre AS origen_nombre, dd.nombre AS destino_nombre,
                    TRIM(CONCAT(COALESCE(ue.first_name, ''), ' ', COALESCE(ue.last_name, ''))) AS envia_nombre, ue.username AS envia_usuario,
                    TRIM(CONCAT(COALESCE(ur.first_name, ''), ' ', COALESCE(ur.last_name, ''))) AS recibe_nombre, ur.username AS recibe_usuario
             FROM traslados t
             JOIN depositos do ON t.deposito_origen_id = do.deposito_id
             JOIN depositos dd ON t.deposito_destino_id = dd.deposito_id
             LEFT JOIN users ue ON t.usuario_envia_id = ue.id
             LEFT JOIN users ur ON t.usuario_recibe_id = ur.id
             WHERE t.traslado_id = ? AND (do.sucursal_id = ? OR dd.sucursal_id = ?)",
            [$id, $s, $s]
        );
        if (!$t) {
            return $this->response->setStatusCode(404)->setBody('Traslado no encontrado.');
        }
        $items = Db::all(
            "SELECT d.cantidad, d.cantidad_recibida, d.presentacion, d.factor_presentacion, p.producto_id, p.codigo, p.nombre,
                    COALESCE(io.ubicacion, '') AS ubicacion_origen, COALESCE(id_.ubicacion, '') AS ubicacion_destino
             FROM traslados_detalle d
             JOIN productos p ON p.producto_id = d.producto_id
             LEFT JOIN inventario io  ON io.producto_id = d.producto_id AND io.deposito_id = ?
             LEFT JOIN inventario id_ ON id_.producto_id = d.producto_id AND id_.deposito_id = ?
             WHERE d.traslado_id = ? ORDER BY d.detalle_id",
            [$t['deposito_origen_id'], $t['deposito_destino_id'], $id]
        );
        return $this->response->setBody(view('traslados/modal', ['t' => $t, 'items' => $items]));
    }

    public function crear(): string
    {
        return $this->render('traslados.crear', [
            'page_title'        => 'Nuevo Traslado',
            'page_subtitle'     => 'Selecciona origen y destino',
            'depositos_origen'  => Fila::lista(Db::all("SELECT * FROM depositos WHERE sucursal_id = ? AND estado = 'activo' ORDER BY nombre", [$this->sucursalId()])),
            // El destino puede ser de otra sucursal de la misma empresa
            'depositos_destino' => Fila::lista(Db::all(
                "SELECT d.* FROM depositos d JOIN branches b ON d.sucursal_id = b.sucursal_id
                 WHERE b.empresa_id = ? AND d.estado = 'activo' ORDER BY d.nombre",
                [$this->empresaId()]
            )),
        ]);
    }

    /** POST JSON {origen_id, destino_id, notas, items[{producto_id, cantidad, pres_nombre?, pres_factor?}], confirmar_avisos?} */
    public function guardar()
    {
        $data = $this->jsonInput();

        if (empty($data['confirmar_avisos']) && is_array($data['items'] ?? null)) {
            $avisos = TrasladoService::revisarEnvio($data['items'], (int) ($data['origen_id'] ?? 0), (int) ($data['destino_id'] ?? 0));
            if ($avisos) {
                return $this->json(['error' => 'Revisa estas cantidades', 'avisos' => $avisos], 409);
            }
        }

        try {
            Db::begin();
            $trasladoId = TrasladoService::enviar(
                (int) ($data['origen_id'] ?? 0),
                (int) ($data['destino_id'] ?? 0),
                $data['items'] ?? [],
                (string) ($data['notas'] ?? ''),
                ['empresa_id' => $this->empresaId(), 'sucursal_id' => $this->sucursalId()]
            );
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo registrar el traslado.'], 422);
        }

        AuditService::log('inventario.traslado', "Traslado #{$trasladoId} enviado", $trasladoId, 'traslado', [], $this->empresaId());
        return $this->json(['success' => true, 'traslado_id' => $trasladoId]);
    }

    /** POST {motivo} — cancela un traslado en tránsito y devuelve el stock al origen. */
    public function cancelar(int $id)
    {
        $motivo = trim((string) ($this->jsonInput()['motivo'] ?? $this->request->getPost('motivo') ?? ''));
        try {
            Db::begin();
            TrasladoService::cancelar($id, ['empresa_id' => $this->empresaId(), 'sucursal_id' => $this->sucursalId()], $motivo);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo cancelar el traslado.'], 422);
        }

        AuditService::log('inventario.traslado', "Traslado #{$id} cancelado" . ($motivo !== '' ? ": {$motivo}" : ''), $id, 'traslado', [], $this->empresaId());
        return $this->json(['success' => true]);
    }

    /** POST JSON {recibidas?: {producto_id: cantidad base}, confirmar_avisos?} — sin recibidas = todo lo enviado. */
    public function recibir(int $id)
    {
        $data      = $this->jsonInput();
        $recibidas = null;
        if (is_array($data['recibidas'] ?? null)) {
            $recibidas = [];
            foreach ($data['recibidas'] as $productoId => $cantidad) {
                $recibidas[(int) $productoId] = (float) $cantidad;
            }
        }
        if (empty($data['confirmar_avisos']) && TrasladoService::porRecibir($id, (int) $this->sucursalId())) {
            $avisos = TrasladoService::revisarRecepcion($id, $recibidas);
            if ($avisos) {
                return $this->json(['error' => 'Revisa estas cantidades', 'avisos' => $avisos], 409);
            }
        }

        try {
            Db::begin();
            TrasladoService::recibir($id, ['empresa_id' => $this->empresaId(), 'sucursal_id' => $this->sucursalId()], $recibidas);
            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            return $this->json(['error' => $e instanceof \RuntimeException ? $e->getMessage() : 'No se pudo recibir el traslado.'], 422);
        }

        AuditService::log('inventario.traslado', "Traslado #{$id} recibido", $id, 'traslado', $recibidas === null ? [] : ['recibidas' => $recibidas], $this->empresaId());
        return $this->json(['success' => true]);
    }
}
