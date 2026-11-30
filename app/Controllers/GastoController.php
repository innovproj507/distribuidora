<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AuditService;
use App\Libraries\Auth;
use App\Libraries\CajaService;
use App\Libraries\Db;
use App\Libraries\GastoService;

/**
 * Gastos y pago de colaboradores (web). Lógica en GastoService.
 *  /gastos                 lista del mes con totales por tipo (y resultado del mes con costos.ver)
 *  /gastos/nuevo           gasto o adelanto
 *  /gastos/pagar           pago de quincena (sueldo − adelantos)
 *  /gastos/colaboradores   lista, alta/edición (gastos.gestionar) y ficha con su historial
 */
class GastoController extends BaseController
{
    public function index(): string
    {
        $desde    = $this->fechaGet('desde', date('Y-m-01'));
        $hasta    = $this->fechaGet('hasta', date('Y-m-d'));
        $tipo     = (string) ($this->request->getGet('tipo') ?? '');
        $estado   = (string) ($this->request->getGet('estado') ?? 'activo');
        [$sucursales, $sucursalSel] = $this->sucursalesFiltro();
        $in = implode(',', array_fill(0, count($sucursales), '?'));

        $where  = "g.empresa_id = ? AND g.sucursal_id IN ({$in}) AND DATE(g.fecha) BETWEEN ? AND ?";
        $params = array_merge([$this->empresaId()], $sucursales, [$desde, $hasta]);
        if (isset(GastoService::TIPOS[$tipo])) {
            $where   .= ' AND g.tipo = ?';
            $params[] = $tipo;
        }
        if ($estado !== 'todos') {
            $where   .= ' AND g.estado = ?';
            $params[] = $estado === 'anulado' ? 'anulado' : 'activo';
        }

        $gastos = Db::all(
            "SELECT g.*, c.nombre AS colaborador, u.username AS usuario, b.nombre AS sucursal
             FROM gastos g LEFT JOIN colaboradores c ON c.colaborador_id = g.colaborador_id
             LEFT JOIN users u ON u.id = g.usuario_id LEFT JOIN branches b ON b.sucursal_id = g.sucursal_id
             WHERE {$where} ORDER BY g.fecha DESC, g.gasto_id DESC LIMIT 500",
            $params
        );

        $porTipo = [];
        foreach ($gastos as $g) {
            if ($g['estado'] !== 'activo') continue;
            $porTipo[$g['tipo']] = round(($porTipo[$g['tipo']] ?? 0) + (float) $g['monto'], 2);
        }
        arsort($porTipo);

        // Resultado del periodo: ventas − costo − gastos (solo quien ve costos)
        $resultado = null;
        if (ver_costos()) {
            $v = Db::row(
                "SELECT COALESCE(SUM(total), 0) AS ventas, COALESCE(SUM(costo), 0) AS costo FROM ventas
                 WHERE empresa_id = ? AND sucursal_id IN ({$in}) AND estado <> 'anulada' AND DATE(fecha) BETWEEN ? AND ?",
                array_merge([$this->empresaId()], $sucursales, [$desde, $hasta])
            );
            $totalGastos = (float) Db::value(
                "SELECT COALESCE(SUM(monto), 0) FROM gastos WHERE empresa_id = ? AND sucursal_id IN ({$in}) AND estado = 'activo' AND DATE(fecha) BETWEEN ? AND ?",
                array_merge([$this->empresaId()], $sucursales, [$desde, $hasta])
            );
            $resultado = [
                'ventas' => (float) $v['ventas'], 'costo' => (float) $v['costo'], 'gastos' => $totalGastos,
                'bruta'  => (float) $v['ventas'] - (float) $v['costo'],
                'neta'   => (float) $v['ventas'] - (float) $v['costo'] - $totalGastos,
            ];
        }

        return $this->render('gastos.lista', [
            'page_title'    => 'Gastos',
            'page_subtitle' => 'Pagos a colaboradores, adelantos y gastos de la tienda',
            'gastos'        => $gastos,
            'porTipo'       => $porTipo,
            'total'         => array_sum($porTipo),
            'resultado'     => $resultado,
            'desde'         => $desde,
            'hasta'         => $hasta,
            'tipo'          => $tipo,
            'estado'        => $estado,
            'sucursalSel'   => $sucursalSel,
            'puedeTodas'    => Auth::can('gastos.gestionar') && count($this->sucursalesIds()) > 1,
            'gestionar'     => Auth::can('gastos.gestionar'),
        ]);
    }

    public function nuevo(): string
    {
        return $this->render('gastos.nuevo', $this->datosFormulario() + [
            'page_title'    => 'Registrar gasto',
            'page_subtitle' => 'Adelanto, transporte, luz, compras menores…',
            'tipoInicial'   => (string) ($this->request->getGet('tipo') ?? ''),
            'colabInicial'  => (int) ($this->request->getGet('colaborador') ?? 0),
        ]);
    }

    public function guardar()
    {
        try {
            Db::begin();
            $id = GastoService::registrar(
                (array) $this->request->getPost(), (int) $this->empresaId(), (int) $this->sucursalId(),
                Auth::can('gastos.gestionar'), $this->request->getFile('foto')
            );
            Db::commit();
        } catch (\RuntimeException $e) {
            Db::rollback();
            $this->error($e->getMessage());
            return redirect()->back()->withInput();
        }
        $g = Db::row("SELECT * FROM gastos WHERE gasto_id = ?", [$id]);
        AuditService::log('gastos.crear', GastoService::numero($id) . ': ' . GastoService::nombreTipo($g['tipo']) . ' $' . number_format((float) $g['monto'], 2) . ' (' . $g['forma_pago'] . ($g['caja_id'] ? ', caja #' . $g['caja_id'] : '') . ')', $id, 'gasto', [], $this->empresaId());
        $this->success('Gasto ' . GastoService::numero($id) . ' registrado' . ($g['caja_id'] ? ' y descontado de tu caja.' : '.'));
        return redirect()->to($this->request->getPost('otro') ? '/gastos/nuevo?tipo=' . $g['tipo'] : '/gastos');
    }

    public function pagar(): string
    {
        $colabs = $this->listaColaboradores(true);
        $ids    = array_map(fn ($c) => (int) $c['colaborador_id'], $colabs);
        $pagadas = [];
        if ($ids) {
            $in = implode(',', $ids);
            foreach (Db::all("SELECT colaborador_id, periodo FROM gastos WHERE tipo = 'salario' AND estado = 'activo' AND colaborador_id IN ({$in})") as $r) {
                $pagadas[(int) $r['colaborador_id']][] = $r['periodo'];
            }
        }
        foreach ($colabs as &$c) {
            $c['adelantos'] = array_map(fn ($a) => [
                'id' => (int) $a['gasto_id'], 'fecha' => date('d/m/Y', strtotime($a['fecha'])), 'monto' => (float) $a['monto'],
                'nota' => (string) ($a['descripcion'] ?? ''), 'numero' => GastoService::numero((int) $a['gasto_id']),
            ], GastoService::adelantosPendientes((int) $c['colaborador_id']));
            $c['pagadas'] = $pagadas[(int) $c['colaborador_id']] ?? [];
        }
        unset($c);

        return $this->render('gastos.pagar', $this->datosFormulario() + [
            'page_title'    => 'Pagar quincena',
            'page_subtitle' => 'Sueldo menos adelantos',
            'colabs'        => $colabs,
            'periodos'      => GastoService::periodosParaElegir(),
            'periodoActual' => GastoService::periodoDe(date('Y-m-d')),
            'colabInicial'  => (int) ($this->request->getGet('colaborador') ?? 0),
        ]);
    }

    public function guardarPago()
    {
        $post = (array) $this->request->getPost();
        $c    = GastoService::colaborador((int) ($post['colaborador_id'] ?? 0), (int) $this->empresaId());
        if ($c && !in_array((int) $c['sucursal_id'], $this->sucursalesIds(), true)) {
            $c = null;
        }
        try {
            if (!$c) {
                throw new \RuntimeException('Elige el colaborador.');
            }
            Db::begin();
            $id = GastoService::pagarQuincena($post, (int) $this->empresaId(), (int) $this->sucursalId(), Auth::can('gastos.gestionar'), $this->request->getFile('foto'));
            Db::commit();
        } catch (\RuntimeException $e) {
            Db::rollback();
            $this->error($e->getMessage());
            return redirect()->back()->withInput();
        }
        $g = Db::row("SELECT * FROM gastos WHERE gasto_id = ?", [$id]);
        AuditService::log('gastos.pagar_quincena', GastoService::numero($id) . ': ' . $g['descripcion'] . ' → pagado $' . number_format((float) $g['monto'], 2) . ' (' . $g['forma_pago'] . ($g['caja_id'] ? ', caja #' . $g['caja_id'] : '') . ')', $id, 'gasto', [], $this->empresaId());
        $this->success('Quincena pagada a ' . $c['nombre'] . ': $' . number_format((float) $g['monto'], 2) . ($g['caja_id'] ? ' (salió de tu caja).' : '.'));
        return redirect()->to('/gastos/colaboradores/' . $c['colaborador_id']);
    }

    public function anular(int $id)
    {
        if (!$this->gastoVisible($id)) {
            $this->error('Gasto no encontrado.');
            return redirect()->to('/gastos');
        }
        try {
            Db::begin();
            $g = GastoService::anular($id, (int) $this->empresaId(), (string) $this->request->getPost('motivo'));
            Db::commit();
        } catch (\RuntimeException $e) {
            Db::rollback();
            $this->error($e->getMessage());
            return redirect()->back();
        }
        AuditService::log('gastos.anular', GastoService::numero($id) . ' anulado ($' . number_format((float) $g['monto'], 2) . '): ' . $this->request->getPost('motivo'), $id, 'gasto', ['gasto' => $g], $this->empresaId());
        $this->success('Gasto ' . GastoService::numero($id) . ' anulado' . ($g['caja_movimiento_id'] ? '; el dinero volvió a la caja #' . $g['caja_id'] . '.' : '.'));
        return redirect()->back();
    }

    public function comprobante(int $id)
    {
        $ruta = $this->gastoVisible($id) ? (string) Db::value("SELECT comprobante FROM gastos WHERE gasto_id = ?", [$id]) : '';
        $file = WRITEPATH . 'uploads/comprobantes/' . $ruta;
        if ($ruta === '' || !is_file($file)) {
            return $this->response->setStatusCode(404)->setBody('No encontrado');
        }
        return $this->response->setHeader('Content-Type', mime_content_type($file) ?: 'image/jpeg')
            ->setHeader('Cache-Control', 'private, max-age=86400')->setBody((string) file_get_contents($file));
    }

    // ── Colaboradores ────────────────────────────────────────────────────────

    public function colaboradores(): string
    {
        $colabs = $this->listaColaboradores(false);
        foreach ($colabs as &$c) {
            $c['adelantos'] = array_sum(array_map(fn ($a) => (float) $a['monto'], GastoService::adelantosPendientes((int) $c['colaborador_id'])));
            $c['ultimo']    = Db::row("SELECT gasto_id, periodo, monto, fecha FROM gastos WHERE colaborador_id = ? AND tipo = 'salario' AND estado = 'activo' ORDER BY periodo DESC, gasto_id DESC LIMIT 1", [$c['colaborador_id']]);
        }
        unset($c);

        return $this->render('gastos.colaboradores', [
            'page_title'    => 'Colaboradores',
            'page_subtitle' => 'Sueldo por quincena y adelantos pendientes',
            'colabs'        => $colabs,
            'sucursales'    => $this->session->get('sucursales_disponibles') ?? [],
            'gestionar'     => Auth::can('gastos.gestionar'),
            'periodoActual' => GastoService::periodoDe(date('Y-m-d')),
        ]);
    }

    public function colaborador(int $id)
    {
        $c = $this->colaboradorVisible($id);
        if (!$c) {
            $this->error('Colaborador no encontrado.');
            return redirect()->to('/gastos/colaboradores');
        }
        return $this->render('gastos.colaborador', [
            'page_title'    => $c['nombre'],
            'page_subtitle' => trim(($c['cargo'] ?: 'Colaborador') . ' · ' . $c['sucursal']),
            'c'             => $c,
            'pendientes'    => GastoService::adelantosPendientes($id),
            'historial'     => Db::all(
                "SELECT g.*, u.username AS usuario FROM gastos g LEFT JOIN users u ON u.id = g.usuario_id
                 WHERE g.colaborador_id = ? ORDER BY g.fecha DESC, g.gasto_id DESC LIMIT 200",
                [$id]
            ),
            'sucursales'    => $this->session->get('sucursales_disponibles') ?? [],
            'gestionar'     => Auth::can('gastos.gestionar'),
        ]);
    }

    public function guardarColaborador()
    {
        $id     = (int) ($this->request->getPost('colaborador_id') ?? 0);
        $nombre = trim((string) $this->request->getPost('nombre'));
        $suc    = (int) ($this->request->getPost('sucursal_id') ?: $this->sucursalId());
        $sueldo = round((float) ($this->request->getPost('sueldo_quincenal') ?? 0), 2);

        if ($nombre === '' || $sueldo < 0 || !in_array($suc, $this->sucursalesIds(), true)) {
            $this->error($nombre === '' ? 'Escribe el nombre.' : 'Revisa la tienda y el sueldo.');
            return redirect()->back()->withInput();
        }
        $datos = [
            'nombre'           => mb_substr($nombre, 0, 120),
            'cargo'            => mb_substr(trim((string) $this->request->getPost('cargo')), 0, 80) ?: null,
            'telefono'         => mb_substr(trim((string) $this->request->getPost('telefono')), 0, 40) ?: null,
            'sucursal_id'      => $suc,
            'sueldo_quincenal' => $sueldo,
            'notas'            => mb_substr(trim((string) $this->request->getPost('notas')), 0, 255) ?: null,
            'activo'           => $this->request->getPost('activo') === '0' ? 0 : 1,
        ];
        if ($id) {
            $antes = $this->colaboradorVisible($id);
            if (!$antes) {
                $this->error('Colaborador no encontrado.');
                return redirect()->to('/gastos/colaboradores');
            }
            Db::update('colaboradores', $datos, ['colaborador_id' => $id]);
            AuditService::log('colaboradores.editar', "{$nombre}: sueldo quincenal $" . number_format((float) $antes['sueldo_quincenal'], 2) . ' → $' . number_format($sueldo, 2) . ($datos['activo'] ? '' : ' (inactivo)'), $id, 'colaborador', [], $this->empresaId());
            $this->success('Colaborador actualizado.');
        } else {
            $id = Db::insert('colaboradores', $datos + ['empresa_id' => $this->empresaId()]);
            AuditService::log('colaboradores.crear', "{$nombre}: sueldo quincenal $" . number_format($sueldo, 2), $id, 'colaborador', [], $this->empresaId());
            $this->success("{$nombre} agregado.");
        }
        return redirect()->to('/gastos/colaboradores/' . $id);
    }

    // ── Auxiliares ───────────────────────────────────────────────────────────

    private function datosFormulario(): array
    {
        $gestionar = Auth::can('gastos.gestionar');
        return [
            'tipos'       => GastoService::TIPOS,
            'formas'      => GastoService::FORMAS,
            'colabsLista' => $this->listaColaboradores(true),
            'caja'        => CajaService::abierta((int) Auth::id(), (int) $this->sucursalId()),
            'gestionar'   => $gestionar,
            'hoy'         => date('Y-m-d'),
        ];
    }

    /** Colaboradores visibles: los de la tienda activa (gerente: todas sus tiendas). */
    private function listaColaboradores(bool $soloActivos): array
    {
        $ids = Auth::can('gastos.gestionar') ? $this->sucursalesIds() : [(int) $this->sucursalId()];
        $in  = implode(',', array_fill(0, count($ids), '?'));
        return Db::all(
            "SELECT c.*, b.nombre AS sucursal FROM colaboradores c LEFT JOIN branches b ON b.sucursal_id = c.sucursal_id
             WHERE c.empresa_id = ? AND c.sucursal_id IN ({$in})" . ($soloActivos ? ' AND c.activo = 1' : '') . "
             ORDER BY c.activo DESC, (c.sucursal_id = ?) DESC, c.nombre",
            array_merge([$this->empresaId()], $ids, [(int) $this->sucursalId()])
        );
    }

    private function colaboradorVisible(int $id): ?array
    {
        foreach ($this->listaColaboradores(false) as $c) {
            if ((int) $c['colaborador_id'] === $id) return $c;
        }
        return null;
    }

    private function gastoVisible(int $id): bool
    {
        $suc = (int) Db::value("SELECT sucursal_id FROM gastos WHERE gasto_id = ? AND empresa_id = ?", [$id, $this->empresaId()]);
        $ids = Auth::can('gastos.gestionar') ? $this->sucursalesIds() : [(int) $this->sucursalId()];
        return $suc && in_array($suc, $ids, true);
    }

    /** @return array{0:int[],1:string} sucursales a consultar y valor del filtro ('' activa, 'todas') */
    private function sucursalesFiltro(): array
    {
        $sel = (string) ($this->request->getGet('sucursal') ?? '');
        if (Auth::can('gastos.gestionar')) {
            if ($sel === 'todas') return [$this->sucursalesIds(), 'todas'];
            if (ctype_digit($sel) && in_array((int) $sel, $this->sucursalesIds(), true)) return [[(int) $sel], $sel];
        }
        return [[(int) $this->sucursalId()], ''];
    }

    /** @return int[] */
    private function sucursalesIds(): array
    {
        return array_map('intval', array_column($this->session->get('sucursales_disponibles') ?? [], 'sucursal_id')) ?: [0];
    }

    private function fechaGet(string $campo, string $defecto): string
    {
        $v = (string) ($this->request->getGet($campo) ?? '');
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : $defecto;
    }
}
