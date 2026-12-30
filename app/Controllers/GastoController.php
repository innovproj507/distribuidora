<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Libraries\AuditService;
use App\Libraries\Auth;
use App\Libraries\CajaService;
use App\Libraries\CobroService;
use App\Libraries\Db;
use App\Libraries\GastoService;
use CodeIgniter\Database\Exceptions\DatabaseException;

/**
 * Gastos y pago de colaboradores (web). Lógica en GastoService.
 *  /gastos                 lista del mes con totales por tipo (y resultado del mes con costos.ver)
 *  /gastos/nuevo           gasto, adelanto o pago por día/viaje (varias personas; se paga o queda guardado)
 *  /gastos/pagar           pago de quincena (sueldo − adelantos)
 *  /gastos/colaboradores   lista, alta/edición (gastos.gestionar), ficha con su historial y entregar lo guardado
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
        $datos = $this->datosFormulario();

        // Pago por día o viaje: las personas que cobran así, con lo que tienen guardado y deben
        $gestionar = $datos['gestionar'];
        $cuentas   = [];
        if ($gestionar) {
            foreach (CobroService::clientesConSaldos((int) $this->empresaId()) as $cl) {
                $cuentas[(int) $cl['cliente_id']] = $cl;
            }
        }
        $personas = [];
        $ligadas  = [];
        foreach (Db::all("SELECT cliente_id FROM colaboradores WHERE empresa_id = ? AND cliente_id IS NOT NULL", [$this->empresaId()]) as $r) {
            $ligadas[(int) $r['cliente_id']] = true;
        }
        foreach ($datos['colabsLista'] as $c) {
            if (!(int) $c['por_dia']) continue;
            $cl = $c['cliente_id'] ? ($cuentas[(int) $c['cliente_id']] ?? null) : null;
            $personas[] = [
                'id' => (string) $c['colaborador_id'], 'nombre' => $c['nombre'], 'tienda' => (string) $c['sucursal'],
                'cuenta' => $cl !== null, 'favor' => $cl ? (float) $cl['favor'] : 0, 'debe' => $cl ? (float) $cl['saldo_pendiente'] : 0,
            ];
        }
        $clientes = [];
        foreach ($cuentas as $id => $cl) {
            if ($cl['estado'] === 'activo' && !isset($ligadas[$id])) {
                $clientes[] = ['id' => (string) $id, 'nombre' => $cl['nombre'], 'debe' => (float) $cl['saldo_pendiente']];
            }
        }

        return $this->render('gastos.nuevo', $datos + [
            'personas'      => $personas,
            'clientes'      => $clientes,
            'jornal'        => GastoService::JORNAL,
            'page_title'    => 'Registrar gasto',
            'page_subtitle' => 'Adelanto, pago por viaje, transporte, luz, compras menores…',
            'tipoInicial'   => (string) ($this->request->getGet('tipo') ?? ''),
            'colabInicial'  => (int) ($this->request->getGet('colaborador') ?? 0),
        ]);
    }

    public function guardar()
    {
        if (in_array((string) $this->request->getPost('tipo'), GastoService::JORNAL, true)) {
            return $this->guardarPersonal();
        }
        $hecho = $this->enTransaccion(fn () => GastoService::registrar(
            (array) $this->request->getPost(), (int) $this->empresaId(), (int) $this->sucursalId(),
            Auth::can('gastos.gestionar'), $this->request->getFile('foto')
        ));
        if ($hecho === null) {
            return redirect()->back()->withInput();
        }
        $id = (int) $hecho['r'];
        $g  = Db::row("SELECT * FROM gastos WHERE gasto_id = ?", [$id]);
        AuditService::log('gastos.crear', GastoService::numero($id) . ': ' . GastoService::nombreTipo($g['tipo']) . ' $' . number_format((float) $g['monto'], 2) . ' (' . $g['forma_pago'] . ($g['caja_id'] ? ', caja #' . $g['caja_id'] : '') . ')', $id, 'gasto', [], $this->empresaId());
        $this->success('Gasto ' . GastoService::numero($id) . ' registrado' . ($g['caja_id'] ? ' y descontado de tu caja.' : '.'));
        return redirect()->to($this->request->getPost('otro') ? '/gastos/nuevo?tipo=' . $g['tipo'] : '/gastos');
    }

    /** Pago por día o viaje a una o varias personas (ver GastoService::pagarPersonal). */
    private function guardarPersonal()
    {
        $hecho = $this->enTransaccion(fn () => GastoService::pagarPersonal(
            (array) $this->request->getPost(), (int) $this->empresaId(), (int) $this->sucursalId(),
            Auth::can('gastos.gestionar'), $this->request->getFile('foto'), $this->sucursalesIds()
        ));
        if ($hecho === null) {
            return redirect()->back()->withInput();
        }

        $m = fn (float $v): string => '$' . number_format($v, 2);
        $pagado = $guardado = $deuda = 0.0;
        $pagados = $guardados = $deudas = [];
        foreach ($hecho['r'] as $h) {
            $numero = GastoService::numero($h['gasto_id']);
            AuditService::log('gastos.crear', $numero . ': ' . GastoService::nombreTipo($h['trabajo']) . ' – ' . $h['persona'] . ' ' . $m($h['monto'])
                . ($h['guardado'] ? ' (quedó guardado)' : ' (' . $h['forma_pago'] . ($h['caja_id'] ? ', caja #' . $h['caja_id'] : '') . ')'),
                $h['gasto_id'], 'gasto', [], $this->empresaId());
            if ($h['guardado']) {
                $guardado += $h['monto'];
                $guardados[] = $h['persona'] . ' ' . $m($h['monto']);
            } else {
                $pagado += $h['monto'];
                $pagados[] = $h['persona'] . ' ' . $m($h['monto']);
            }
            if ($h['bajo_deuda'] > 0) {
                $deudas[] = $h['persona'] . ' ' . $m($h['bajo_deuda']);
            }
        }
        $partes = [];
        if ($pagados) $partes[] = 'Pagado ' . $m($pagado) . ' (' . implode(', ', $pagados) . ').';
        if ($guardados) $partes[] = 'Guardado ' . $m($guardado) . ' (' . implode(', ', $guardados) . ').';
        if ($deudas) $partes[] = 'Como debían, lo guardado bajó su deuda: ' . implode(', ', $deudas) . '.';
        $this->success(implode(' ', $partes));

        return redirect()->to($this->request->getPost('otro') ? '/gastos/nuevo?tipo=' . $this->request->getPost('tipo') : '/gastos');
    }

    /** POST /gastos/colaboradores/{id}/entregar {monto, forma_pago, de_caja, nota} — entrega (parte de) lo guardado. */
    public function entregar(int $id)
    {
        $c = $this->colaboradorVisible($id);
        if (!$c || !$c['cliente_id']) {
            $this->error('Ese colaborador no tiene nada guardado.');
            return redirect()->to('/gastos/colaboradores');
        }
        $forma = strtoupper((string) $this->request->getPost('forma_pago'));
        $nota  = trim((string) $this->request->getPost('nota'));
        $hecho = $this->enTransaccion(fn () => CobroService::devolverFavor(
            (int) $c['cliente_id'],
            (float) str_replace(',', '.', (string) $this->request->getPost('monto')),
            $forma,
            'Pago guardado entregado a ' . $c['nombre'] . ($nota !== '' ? '. ' . $nota : ''),
            [
                'empresa_id'  => (int) $this->empresaId(),
                'sucursal_id' => (int) $this->sucursalId(),
                'fuera_caja'  => $forma === 'EFECTIVO' && $this->request->getPost('de_caja') === '0',
            ]
        ));
        if ($hecho !== null) {
            $r = $hecho['r'];
            $this->success('Se le entregaron $' . number_format($r['monto'], 2) . ' a ' . $c['nombre'] . ' (' . CobroService::etiqueta($r['forma_pago']) . '). Le queda guardado $' . number_format($r['favor'], 2) . '.');
        }
        return redirect()->to('/gastos/colaboradores/' . $id);
    }

    public function pagar(): string
    {
        $colabs = array_values(array_filter($this->listaColaboradores(true), fn ($c) => !(int) $c['por_dia']));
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
        $hecho = $this->enTransaccion(function () use ($c, $post) {
            if (!$c) {
                throw new \RuntimeException('Elige el colaborador.');
            }
            return GastoService::pagarQuincena($post, (int) $this->empresaId(), (int) $this->sucursalId(), Auth::can('gastos.gestionar'), $this->request->getFile('foto'));
        });
        if ($hecho === null) {
            return redirect()->back()->withInput();
        }
        $id = (int) $hecho['r'];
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
        // El cliente del saldo guardado se lee antes de abrir la transacción (ver CobroService::anular)
        $cobroId   = (int) Db::value("SELECT cobro_id FROM gastos WHERE gasto_id = ?", [$id]);
        $clienteId = $cobroId ? CobroService::clienteDeCobro($cobroId) : null;
        $hecho = $this->enTransaccion(fn () => GastoService::anular(
            $id, (int) $this->empresaId(), (string) $this->request->getPost('motivo'), $this->sucursalesIds(), $clienteId
        ));
        if ($hecho === null) {
            return redirect()->back();
        }
        $g = $hecho['r'];
        AuditService::log('gastos.anular', GastoService::numero($id) . ' anulado ($' . number_format((float) $g['monto'], 2) . '): ' . $this->request->getPost('motivo'), $id, 'gasto', ['gasto' => $g], $this->empresaId());
        $this->success('Gasto ' . GastoService::numero($id) . ' anulado' . ($g['caja_movimiento_id'] ? '; el dinero volvió a la caja #' . $g['caja_id'] . '.' : ($g['cobro_id'] ? '; se quitó de lo guardado.' : '.')));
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
            $c['guardado']  = $c['cliente_id'] ? CobroService::favor((int) $c['cliente_id'], (int) $this->empresaId()) : 0.0;
            $c['trabajo']   = (int) $c['por_dia'] ? GastoService::trabajoDe($c) : '';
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
        // Lo guardado: la cuenta de cliente ligada, su saldo a favor y cómo se fue moviendo
        $cliente     = $c['cliente_id']
            ? Db::row("SELECT cliente_id, nombre, saldo_pendiente FROM clientes WHERE cliente_id = ? AND empresa_id = ?", [$c['cliente_id'], $this->empresaId()])
            : null;
        $favor       = $cliente ? CobroService::favor((int) $cliente['cliente_id'], (int) $this->empresaId()) : 0.0;
        $movimientos = [];
        if ($cliente) {
            $p = [$cliente['cliente_id'], $this->empresaId()];
            foreach (Db::all("SELECT fecha, monto, notas FROM cobros WHERE cliente_id = ? AND empresa_id = ? AND forma_pago = 'PAGO GUARDADO' ORDER BY fecha DESC LIMIT 30", $p) as $r) {
                $movimientos[] = ['fecha' => $r['fecha'], 'que' => 'Guardado', 'detalle' => (string) $r['notas'], 'monto' => (float) $r['monto']];
            }
            foreach (Db::all("SELECT fecha, monto, forma_pago, motivo FROM favor_devoluciones WHERE cliente_id = ? AND empresa_id = ? ORDER BY fecha DESC LIMIT 30", $p) as $r) {
                $movimientos[] = ['fecha' => $r['fecha'], 'que' => 'Entregado', 'detalle' => CobroService::etiqueta($r['forma_pago']) . ' · ' . $r['motivo'], 'monto' => -(float) $r['monto']];
            }
            foreach (Db::all(
                "SELECT COALESCE(v.fecha, s.fecha) AS fecha, cv.monto, COALESCE(v.numero_factura, s.numero) AS numero
                 FROM cobros_ventas cv JOIN cobros c ON c.cobro_id = cv.cobro_id
                 LEFT JOIN ventas v ON v.venta_id = cv.venta_id LEFT JOIN saldos_anteriores s ON s.saldo_id = cv.saldo_id
                 WHERE c.cliente_id = ? AND c.empresa_id = ? AND (cv.de_favor = 1 OR c.forma_pago = 'PAGO GUARDADO') ORDER BY COALESCE(v.fecha, s.fecha) DESC LIMIT 30", $p
            ) as $r) {
                $movimientos[] = ['fecha' => $r['fecha'], 'que' => 'Usado', 'detalle' => 'En ' . $r['numero'], 'monto' => -(float) $r['monto']];
            }
            usort($movimientos, fn ($a, $b) => strcmp((string) $b['fecha'], (string) $a['fecha']));
        }

        return $this->render('gastos.colaborador', [
            'page_title'    => $c['nombre'],
            'cliente'       => $cliente,
            'favor'         => $favor,
            'movimientos'   => array_slice($movimientos, 0, 30),
            'trabajo'       => (int) $c['por_dia'] ? GastoService::trabajoDe($c) : '',
            'caja'          => CajaService::abierta((int) Auth::id(), (int) $this->sucursalId()),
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
        $porDia = $this->request->getPost('por_dia') ? 1 : 0;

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
            'por_dia'          => $porDia,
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

    /**
     * Ejecuta $fn en una transacción: o se guarda todo o no se guarda nada. Devuelve ['r' => resultado], o null
     * con el aviso ya puesto. Dentro de una transacción CI4 no lanza excepción si falla una consulta, por eso se
     * revisa transStatus() antes del commit (y antes de mostrar un mensaje que pudo salir de esa falla).
     */
    private function enTransaccion(callable $fn): ?array
    {
        $generico = 'No se pudo guardar; no se registró nada.';
        try {
            Db::begin();
            $r = $fn();
            if (Db::conn()->transStatus() === false) {
                Db::rollback();
                log_message('error', 'Gastos: falló una consulta dentro de la transacción.');
                $this->error($generico);
                return null;
            }
            Db::commit();
            return ['r' => $r];
        } catch (\Throwable $e) {
            $fallo = Db::conn()->transStatus() === false;
            Db::rollback();
            if (!$fallo && $e instanceof \RuntimeException && !$e instanceof DatabaseException) {
                $this->error($e->getMessage());
            } else {
                log_message('error', 'Gastos: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
                $this->error($generico);
            }
            return null;
        }
    }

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
