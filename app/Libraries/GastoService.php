<?php

declare(strict_types=1);

namespace App\Libraries;

use CodeIgniter\HTTP\Files\UploadedFile;

/**
 * Gastos de la tienda y pago de colaboradores por quincena.
 *
 * - Un gasto en EFECTIVO "de la caja" registra a la vez una salida en caja_movimientos de la caja
 *   abierta del usuario (el arqueo lo descuenta solo). Efectivo "fuera de caja" (bolsillo del dueño)
 *   y Yappy/transferencia/cheque/tarjeta solo quedan anotados.
 * - Adelanto / vale: gasto con colaborador que queda pendiente hasta que el pago de la quincena lo
 *   descuenta (descontado_en). Pago de quincena = sueldo − adelantos marcados (+/− ajuste con nota).
 *   Sumar gastos nunca cuenta doble: el adelanto ya fue un gasto y el pago guarda solo lo neto.
 * - Encargado (gastos.crear sin gastos.gestionar): solo efectivo de su propia caja abierta, con fecha
 *   de hoy. Gerente (gastos.gestionar): cualquier forma de pago y fecha, colaboradores y anular.
 * - Pago por día o viaje (JORNAL: motorista, ayudante, marinero, chofer): pagarPersonal(), un gasto por persona.
 *   "Lo deja guardado" (solo gerente): gasto con forma GUARDADO, sin caja, y un cobro 'PAGO GUARDADO' que
 *   queda como saldo a favor en su cuenta de cliente. El gasto se cuenta una sola vez, el día trabajado.
 */
final class GastoService
{
    public const TIPOS = [
        'salario'         => ['Pago de quincena',               'fa-user-check',        'bg-emerald-50 text-emerald-700'],
        'adelanto'        => ['Adelanto / vale',                'fa-hand-holding-dollar','bg-amber-50 text-amber-700'],
        'motorista'       => ['Motorista',                      'fa-ship',              'bg-cyan-50 text-cyan-700'],
        'ayudante'        => ['Ayudante',                       'fa-people-carry-box',  'bg-teal-50 text-teal-700'],
        'marinero'        => ['Marinero',                       'fa-anchor',            'bg-blue-50 text-blue-700'],
        'chofer'          => ['Chofer',                         'fa-id-card',           'bg-slate-100 text-slate-700'],
        'transporte'      => ['Transporte / flete',             'fa-truck',             'bg-sky-50 text-sky-700'],
        'servicios'       => ['Luz, agua, internet, teléfono',  'fa-bolt',              'bg-yellow-50 text-yellow-700'],
        'alquiler'        => ['Alquiler',                       'fa-house',             'bg-indigo-50 text-indigo-700'],
        'compras_menores' => ['Compras menores (limpieza, bolsas…)', 'fa-basket-shopping', 'bg-pink-50 text-pink-700'],
        'mantenimiento'   => ['Reparación / mantenimiento',     'fa-screwdriver-wrench','bg-orange-50 text-orange-700'],
        'comida'          => ['Comida del personal',            'fa-utensils',          'bg-lime-50 text-lime-700'],
        'impuestos'       => ['Impuestos y trámites',           'fa-landmark',          'bg-violet-50 text-violet-700'],
        'otro'            => ['Otro',                           'fa-receipt',           'bg-gray-100 text-gray-700'],
    ];

    public const FORMAS = ['EFECTIVO', 'YAPPY', 'TRANSFERENCIA', 'CHEQUE', 'TARJETA'];

    /** Trabajos que se pagan por día o viaje. */
    public const JORNAL = ['motorista', 'ayudante', 'marinero', 'chofer'];

    /** forma_pago de un pago que la persona deja guardado. No va en FORMAS: no es una forma de pagar. */
    public const GUARDADO = 'GUARDADO';

    public static function nombreForma(string $forma): string
    {
        return $forma === self::GUARDADO ? 'Guardado (depósito)' : ucfirst(strtolower($forma));
    }

    /** Nombre sin acentos, mayúsculas ni espacios dobles, para reconocer a la misma persona. */
    public static function nombreNormalizado(string $nombre): string
    {
        $t = strtr(mb_strtolower($nombre), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n', 'à' => 'a', 'è' => 'e', 'ì' => 'i', 'ò' => 'o', 'ù' => 'u']);
        return trim((string) preg_replace('/\s+/u', ' ', $t));
    }

    /** Trabajo que se preselecciona al pagarle a un colaborador: su cargo, o lo último que se le pagó. */
    public static function trabajoDe(array $colaborador): string
    {
        $cargo = self::nombreNormalizado((string) ($colaborador['cargo'] ?? ''));
        if (in_array($cargo, self::JORNAL, true)) {
            return $cargo;
        }
        $ultimo = (string) Db::value(
            "SELECT tipo FROM gastos WHERE colaborador_id = ? AND tipo IN ('" . implode("', '", self::JORNAL) . "') AND estado = 'activo' ORDER BY gasto_id DESC LIMIT 1",
            [$colaborador['colaborador_id']]
        );
        return $ultimo !== '' ? $ultimo : 'ayudante';
    }

    public static function numero(int $id): string
    {
        return 'G-' . str_pad((string) $id, 6, '0', STR_PAD_LEFT);
    }

    public static function nombreTipo(string $tipo): string
    {
        return self::TIPOS[$tipo][0] ?? ucfirst($tipo);
    }

    // ── Quincenas ────────────────────────────────────────────────────────────

    /** Quincena de una fecha: '2026-11-1' (del 1 al 15) o '2026-11-2' (del 16 al fin de mes). */
    public static function periodoDe(string $fecha): string
    {
        $t = strtotime($fecha);
        return date('Y-m', $t) . '-' . ((int) date('j', $t) <= 15 ? '1' : '2');
    }

    public static function periodoValido(string $p): bool
    {
        return (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])-[12]$/', $p);
    }

    /** "16 al 30 de noviembre 2026" */
    public static function nombrePeriodo(?string $p): string
    {
        if (!$p || !self::periodoValido($p)) {
            return '';
        }
        [$y, $m, $q] = explode('-', $p);
        $meses = ['', 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
        $fin = (int) date('t', strtotime("{$y}-{$m}-01"));
        return ($q === '1' ? '1 al 15' : "16 al {$fin}") . ' de ' . $meses[(int) $m] . ' ' . $y;
    }

    /** Quincenas para elegir al pagar: las 2 anteriores, la actual y la siguiente. @return array<string,string> */
    public static function periodosParaElegir(): array
    {
        $actual = self::periodoDe(date('Y-m-d'));
        $lista  = [];
        foreach ([-30, -15, 0, 16] as $dias) {
            $p = self::periodoDe(date('Y-m-d', strtotime(($dias >= 0 ? '+' : '') . $dias . ' days', strtotime(substr($actual, 0, 7) . ($actual[8] === '1' ? '-08' : '-23')))));
            $lista[$p] = self::nombrePeriodo($p);
        }
        return $lista;
    }

    // ── Consultas ────────────────────────────────────────────────────────────

    /** Adelantos de un colaborador que aún no se descontaron de ninguna quincena. */
    public static function adelantosPendientes(int $colaboradorId): array
    {
        return Db::all(
            "SELECT gasto_id, fecha, monto, descripcion, forma_pago FROM gastos
             WHERE colaborador_id = ? AND tipo = 'adelanto' AND estado = 'activo' AND descontado_en IS NULL ORDER BY fecha",
            [$colaboradorId]
        );
    }

    public static function colaborador(int $id, int $empresaId): ?array
    {
        return Db::row("SELECT * FROM colaboradores WHERE colaborador_id = ? AND empresa_id = ?", [$id, $empresaId]);
    }

    // ── Registrar ────────────────────────────────────────────────────────────

    /**
     * Registra un gasto (no el pago de quincena: ver pagarQuincena). Lanza RuntimeException.
     *
     * @param array{tipo:string, monto:float|string, forma_pago:string, de_caja?:bool, fecha?:string,
     *              descripcion?:string, referencia?:string, colaborador_id?:int|string} $d
     */
    public static function registrar(array $d, int $empresaId, int $sucursalId, bool $gestionar, ?UploadedFile $foto = null): int
    {
        $tipo = (string) ($d['tipo'] ?? '');
        if (!isset(self::TIPOS[$tipo]) || $tipo === 'salario' || in_array($tipo, self::JORNAL, true)) {
            throw new \RuntimeException('Elige el tipo de gasto.');
        }
        $colaboradorId = (int) ($d['colaborador_id'] ?? 0) ?: null;
        if ($tipo === 'adelanto') {
            $c = $colaboradorId ? self::colaborador($colaboradorId, $empresaId) : null;
            if (!$c || !(int) $c['activo']) {
                throw new \RuntimeException('Elige a qué colaborador se le da el adelanto.');
            }
        }
        $descripcion = trim((string) ($d['descripcion'] ?? ''));
        if ($tipo === 'otro' && $descripcion === '') {
            throw new \RuntimeException('Escribe en qué se gastó.');
        }

        return self::guardar([
            'tipo'           => $tipo,
            'monto'          => (float) ($d['monto'] ?? 0),
            'forma_pago'     => (string) ($d['forma_pago'] ?? 'EFECTIVO'),
            'de_caja'        => !empty($d['de_caja']),
            'fecha'          => (string) ($d['fecha'] ?? ''),
            'descripcion'    => $descripcion,
            'referencia'     => (string) ($d['referencia'] ?? ''),
            'colaborador_id' => $colaboradorId,
        ], $empresaId, $sucursalId, $gestionar, $foto);
    }

    /**
     * Paga (o deja guardado) el trabajo de un día o viaje a varias personas: un gasto por persona.
     * El llamador abre y cierra la transacción. Lanza RuntimeException nombrando a la persona.
     *
     * @param array $d personas[] = {trabajo, colaborador_id | 'nuevo', nombre (si es nuevo), monto, guardar,
     *                 cliente ('nueva' | cliente_id, solo si guarda y no tiene cuenta)}; comunes: forma_pago,
     *                 de_caja, fecha, descripcion, referencia
     * @param int[] $sucursales tiendas visibles para el gerente (sin gestionar solo cuenta la activa)
     * @return array<int, array{gasto_id:int, persona:string, colaborador_id:int, trabajo:string, monto:float,
     *               guardado:bool, forma_pago:string, caja_id:?int, bajo_deuda:float}>
     */
    public static function pagarPersonal(array $d, int $empresaId, int $sucursalId, bool $gestionar, ?UploadedFile $foto = null, array $sucursales = []): array
    {
        $filas = [];
        foreach ((array) ($d['personas'] ?? []) as $f) {
            $f = (array) $f;
            if (trim((string) ($f['colaborador_id'] ?? '')) !== '' || trim((string) ($f['nombre'] ?? '')) !== '' || trim((string) ($f['monto'] ?? '')) !== '') {
                $filas[] = $f;
            }
        }
        if (!$filas) {
            throw new \RuntimeException('Agrega a quién se le paga.');
        }
        if (count($filas) > 20) {
            throw new \RuntimeException('Son demasiadas personas: máximo 20 por vez.');
        }

        $visibles = $gestionar && $sucursales ? array_map('intval', $sucursales) : [$sucursalId];
        $colabs   = [];
        $porNombre = [];
        foreach (Db::all(
            "SELECT c.*, b.nombre AS sucursal FROM colaboradores c LEFT JOIN branches b ON b.sucursal_id = c.sucursal_id
             WHERE c.empresa_id = ? AND c.activo = 1 ORDER BY c.colaborador_id",
            [$empresaId]
        ) as $c) {
            $colabs[(int) $c['colaborador_id']] = $c;
            $porNombre[self::nombreNormalizado((string) $c['nombre'])][] = $c;
        }

        // Primero se revisa todo; después se escribe
        $listas   = [];
        $vistas   = [];
        $cuentas  = [];
        foreach ($filas as $i => $f) {
            $id     = trim((string) ($f['colaborador_id'] ?? ''));
            $nombre = trim((string) preg_replace('/\s+/u', ' ', (string) ($f['nombre'] ?? '')));
            $colab  = null;
            if ($id === 'nuevo') {
                if (preg_match_all('/\p{L}/u', $nombre) < 2) {
                    throw new \RuntimeException('Persona ' . ($i + 1) . ': escribe el nombre.');
                }
                $nombre = mb_substr($nombre, 0, 120);
                $iguales = $porNombre[self::nombreNormalizado($nombre)] ?? [];
                foreach ($iguales as $c) {
                    if ((int) $c['sucursal_id'] === $sucursalId) {
                        $colab = $c;
                        break;
                    }
                }
                if (!$colab && $iguales) {
                    throw new \RuntimeException($nombre . ': ya está como colaborador en ' . ($iguales[0]['sucursal'] ?: 'otra tienda') . '. Elígelo de la lista en vez de crearlo de nuevo.');
                }
            } else {
                $colab = $colabs[(int) $id] ?? null;
                if (!$colab || !in_array((int) $colab['sucursal_id'], $visibles, true)) {
                    throw new \RuntimeException('Persona ' . ($i + 1) . ': elige quién es.');
                }
            }
            if ($colab) {
                $nombre = (string) $colab['nombre'];
            }

            $clave = $colab ? 'c' . $colab['colaborador_id'] : 'n' . self::nombreNormalizado($nombre);
            if (isset($vistas[$clave])) {
                throw new \RuntimeException($nombre . ' está dos veces. Deja una sola fila con el total.');
            }
            $vistas[$clave] = true;

            $trabajo = (string) ($f['trabajo'] ?? '');
            if (!in_array($trabajo, self::JORNAL, true)) {
                throw new \RuntimeException($nombre . ': elige qué trabajo hizo.');
            }
            $texto = str_replace(',', '.', trim((string) ($f['monto'] ?? '')));
            $monto = is_numeric($texto) ? round((float) $texto, 2) : 0.0;
            if ($monto <= 0 || $monto > 100000) {
                throw new \RuntimeException($nombre . ': escribe un monto mayor que cero.');
            }

            $guardar   = !empty($f['guardar']);
            $clienteId = null;
            $crear     = false;
            if ($guardar) {
                if (!$gestionar) {
                    throw new \RuntimeException($nombre . ': solo el gerente puede dejar un pago guardado.');
                }
                if ($colab && $colab['cliente_id']
                    && Db::value("SELECT cliente_id FROM clientes WHERE cliente_id = ? AND empresa_id = ?", [$colab['cliente_id'], $empresaId])) {
                    $clienteId = (int) $colab['cliente_id'];
                } else {
                    $elegido = trim((string) ($f['cliente'] ?? ''));
                    if ($elegido === 'nueva') {
                        $crear = true;
                    } elseif ((int) $elegido > 0) {
                        $clienteId = (int) $elegido;
                        if (!Db::value("SELECT cliente_id FROM clientes WHERE cliente_id = ? AND empresa_id = ? AND estado = 'activo'", [$clienteId, $empresaId])) {
                            throw new \RuntimeException($nombre . ': esa cuenta de cliente no existe o está inactiva.');
                        }
                        $otro = Db::value("SELECT nombre FROM colaboradores WHERE cliente_id = ? AND empresa_id = ? AND colaborador_id <> ? LIMIT 1",
                            [$clienteId, $empresaId, $colab['colaborador_id'] ?? 0]);
                        if ($otro) {
                            throw new \RuntimeException($nombre . ': esa cuenta de cliente ya es de ' . $otro . '.');
                        }
                    } else {
                        throw new \RuntimeException('Elige la cuenta de cliente de ' . $nombre . '.');
                    }
                }
                if ($clienteId) {
                    if (isset($cuentas[$clienteId])) {
                        throw new \RuntimeException($nombre . ' y ' . $cuentas[$clienteId] . ' no pueden usar la misma cuenta de cliente.');
                    }
                    $cuentas[$clienteId] = $nombre;
                }
            }
            $listas[] = compact('colab', 'nombre', 'trabajo', 'monto', 'guardar', 'clienteId', 'crear');
        }

        // La foto del recibo va en el primer pago que se entrega (si todo queda guardado, en el primero)
        $conFoto = 0;
        foreach ($listas as $i => $f) {
            if (!$f['guardar']) {
                $conFoto = $i;
                break;
            }
        }

        $hechos = [];
        foreach ($listas as $i => $f) {
            try {
                $hechos[] = self::pagarUno($f, $d, $empresaId, $sucursalId, $gestionar, $i === $conFoto ? $foto : null);
            } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
                throw $e;
            } catch (\RuntimeException $e) {
                throw new \RuntimeException($f['nombre'] . ': ' . $e->getMessage());
            }
        }
        return $hechos;
    }

    private static function pagarUno(array $f, array $d, int $empresaId, int $sucursalId, bool $gestionar, ?UploadedFile $foto): array
    {
        $colab = $f['colab'];
        if ($colab) {
            $colaboradorId = (int) $colab['colaborador_id'];
        } else {
            $colaboradorId = Db::insert('colaboradores', [
                'empresa_id' => $empresaId, 'sucursal_id' => $sucursalId, 'nombre' => $f['nombre'],
                'cargo' => self::TIPOS[$f['trabajo']][0], 'sueldo_quincenal' => 0, 'por_dia' => 1, 'activo' => 1,
            ]);
            AuditService::log('colaboradores.crear', "{$f['nombre']}: cobra por día o viaje (" . self::TIPOS[$f['trabajo']][0] . ')', $colaboradorId, 'colaborador', [], $empresaId);
        }

        $gastoId = self::guardar([
            'tipo'           => $f['trabajo'],
            'monto'          => $f['monto'],
            'forma_pago'     => (string) ($d['forma_pago'] ?? 'EFECTIVO'),
            'guardado'       => $f['guardar'],
            'de_caja'        => !empty($d['de_caja']),
            'fecha'          => (string) ($d['fecha'] ?? ''),
            'descripcion'    => (string) ($d['descripcion'] ?? ''),
            'referencia'     => $f['guardar'] ? '' : (string) ($d['referencia'] ?? ''),
            'colaborador_id' => $colaboradorId,
        ], $empresaId, $sucursalId, $gestionar, $foto); // el gasto es de la tienda activa: la persona puede ayudar a varias

        $bajoDeuda = 0.0;
        if ($f['guardar']) {
            $clienteId = $f['clienteId'];
            if ($f['crear']) {
                $clienteId = self::crearCuenta($f['nombre'], (string) ($colab['telefono'] ?? ''), $empresaId);
            }
            // Bloquea la cuenta (aplicarFavor lo exige)
            Db::row("SELECT cliente_id FROM clientes WHERE cliente_id = ? AND empresa_id = ? FOR UPDATE", [$clienteId, $empresaId]);
            Db::update('colaboradores', ['cliente_id' => $clienteId], ['colaborador_id' => $colaboradorId]);
            $cobro = CobroService::registrar(
                $clienteId, $f['monto'], 'PAGO GUARDADO', null,
                'Pago guardado ' . self::numero($gastoId) . ': ' . self::nombreTipo($f['trabajo']),
                ['empresa_id' => $empresaId, 'sucursal_id' => $sucursalId, 'sin_dinero' => 'PAGO GUARDADO']
            );
            Db::update('gastos', ['cobro_id' => $cobro['cobro_id']], ['gasto_id' => $gastoId]);
            // Si debía algo, lo guardado baja primero su deuda
            $bajoDeuda = round(array_sum(array_column(CobroService::aplicarFavor($clienteId, $empresaId), 'monto')), 2);
            // Esa parte es un abono normal, no saldo gastado después: así el gasto se puede anular y la deuda vuelve
            Db::update('cobros_ventas', ['de_favor' => 0], ['cobro_id' => $cobro['cobro_id']]);
        }

        $g = Db::row("SELECT forma_pago, caja_id FROM gastos WHERE gasto_id = ?", [$gastoId]);
        return [
            'gasto_id' => $gastoId, 'persona' => $f['nombre'], 'colaborador_id' => $colaboradorId, 'trabajo' => $f['trabajo'],
            'monto' => $f['monto'], 'guardado' => $f['guardar'], 'forma_pago' => (string) ($g['forma_pago'] ?? ''),
            'caja_id' => !empty($g['caja_id']) ? (int) $g['caja_id'] : null, 'bajo_deuda' => $bajoDeuda,
        ];
    }

    /** Cuenta de cliente nueva para un colaborador (sin crédito), con el código automático de clientes. */
    private static function crearCuenta(string $nombre, string $telefono, int $empresaId): int
    {
        $id = Db::insert('clientes', [
            'empresa_id' => $empresaId, 'codigo' => NumeracionService::siguiente('cliente', $empresaId), 'nombre' => $nombre,
            'tipo' => 'natural', 'ruc' => '', 'dv' => '', 'direccion' => '', 'telefono' => $telefono, 'email' => '',
            'limite_credito' => 0, 'dias_credito' => 0, 'itbms' => 7.00, 'estado' => 'activo', 'saldo' => 0,
            'vendedor_id' => Auth::id(), 'fecha_registro' => date('Y-m-d H:i:s'),
        ]);
        AuditService::log('clientes.crear', "Cliente creado: {$nombre} (cuenta de colaborador para guardar su pago)", $id, 'cliente', [], $empresaId);
        return $id;
    }

    /**
     * Paga la quincena de un colaborador: sueldo − adelantos elegidos (+/− ajuste con nota).
     * Marca esos adelantos como descontados. Lanza RuntimeException.
     *
     * @param array{colaborador_id:int|string, periodo:string, adelantos?:array, monto:float|string, nota?:string,
     *              forma_pago:string, de_caja?:bool, fecha?:string, referencia?:string} $d
     */
    public static function pagarQuincena(array $d, int $empresaId, int $sucursalId, bool $gestionar, ?UploadedFile $foto = null): int
    {
        $c = self::colaborador((int) ($d['colaborador_id'] ?? 0), $empresaId);
        if (!$c || !(int) $c['activo']) {
            throw new \RuntimeException('Elige el colaborador.');
        }
        if (!$gestionar && (int) $c['sucursal_id'] !== $sucursalId) {
            throw new \RuntimeException('Ese colaborador es de otra tienda.');
        }
        $periodo = (string) ($d['periodo'] ?? '');
        if (!self::periodoValido($periodo)) {
            throw new \RuntimeException('Elige la quincena que se paga.');
        }
        $ya = Db::value(
            "SELECT gasto_id FROM gastos WHERE colaborador_id = ? AND tipo = 'salario' AND periodo = ? AND estado = 'activo' LIMIT 1",
            [$c['colaborador_id'], $periodo]
        );
        if ($ya) {
            throw new \RuntimeException($c['nombre'] . ' ya tiene pagada la quincena del ' . self::nombrePeriodo($periodo) . ' (' . self::numero((int) $ya) . ').');
        }

        $sueldo     = round((float) $c['sueldo_quincenal'], 2);
        $elegidos   = array_map('intval', (array) ($d['adelantos'] ?? []));
        $pendientes = array_filter(self::adelantosPendientes((int) $c['colaborador_id']), fn ($a) => in_array((int) $a['gasto_id'], $elegidos, true));
        $adelantos  = round(array_sum(array_map(fn ($a) => (float) $a['monto'], $pendientes)), 2);
        $calculado  = round($sueldo - $adelantos, 2);
        $monto      = round((float) ($d['monto'] ?? 0), 2);
        $nota       = trim((string) ($d['nota'] ?? ''));

        if (abs($monto - $calculado) > 0.004 && $nota === '') {
            throw new \RuntimeException('El monto ($' . number_format($monto, 2) . ') no es sueldo − adelantos ($' . number_format($calculado, 2) . '). Escribe en la nota por qué (horas extra, bono, descuento…).');
        }
        if ($monto <= 0 && $adelantos <= 0) {
            throw new \RuntimeException('El monto a pagar debe ser mayor que cero.');
        }

        $desc = 'Quincena ' . self::nombrePeriodo($periodo) . ' · ' . $c['nombre']
              . ($adelantos > 0 ? ' · sueldo $' . number_format($sueldo, 2) . ' − adelantos $' . number_format($adelantos, 2) : '')
              . ($nota !== '' ? ' · ' . $nota : '');

        // Todo cubierto por adelantos: se guarda el pago en $0 (sin caja) para cerrar la quincena
        $id = self::guardar([
            'tipo'           => 'salario',
            'monto'          => $monto,
            'forma_pago'     => (string) ($d['forma_pago'] ?? 'EFECTIVO'),
            'de_caja'        => !empty($d['de_caja']) && $monto > 0,
            'fecha'          => (string) ($d['fecha'] ?? ''),
            'descripcion'    => $desc,
            'referencia'     => (string) ($d['referencia'] ?? ''),
            'colaborador_id' => (int) $c['colaborador_id'],
            'periodo'        => $periodo,
            'sueldo_base'    => $sueldo,
            'adelantos'      => $adelantos,
            'permitir_cero'  => true,
        ], $empresaId, (int) $c['sucursal_id'], $gestionar, $foto, $sucursalId);

        foreach ($pendientes as $a) {
            Db::update('gastos', ['descontado_en' => $id], ['gasto_id' => $a['gasto_id']]);
        }
        return $id;
    }

    /**
     * Anula un gasto (gerente). Si salió de una caja abierta, devuelve el dinero con una entrada; si quedó
     * guardado, quita ese saldo de la cuenta de la persona (no se puede si ya lo usó o se le entregó).
     *
     * @param int[] $sucursales tiendas del usuario
     * @param ?int  $clienteId  CobroService::clienteDeCobro() del gasto, leído antes de abrir la transacción
     */
    public static function anular(int $gastoId, int $empresaId, string $motivo, array $sucursales = [], ?int $clienteId = null): array
    {
        $g = Db::row("SELECT * FROM gastos WHERE gasto_id = ? AND empresa_id = ? FOR UPDATE", [$gastoId, $empresaId]);
        if (!$g || $g['estado'] !== 'activo') {
            throw new \RuntimeException('El gasto no existe o ya está anulado.');
        }
        if (trim($motivo) === '') {
            throw new \RuntimeException('Escribe por qué se anula.');
        }
        if ($g['tipo'] === 'adelanto' && $g['descontado_en']) {
            throw new \RuntimeException('Ese adelanto ya se descontó en el pago ' . self::numero((int) $g['descontado_en']) . '. Anula primero ese pago.');
        }
        if ($g['caja_movimiento_id']) {
            $caja = Db::row("SELECT estado FROM cajas WHERE caja_id = ?", [$g['caja_id']]);
            if (!$caja || $caja['estado'] !== 'abierta') {
                throw new \RuntimeException('El dinero salió de la caja #' . $g['caja_id'] . ', que ya se cerró. Si lo devolvieron, regístralo como entrada en la caja de hoy.');
            }
            CajaService::movimiento((int) $g['caja_id'], 'entrada', (float) $g['monto'], 'Anulación de gasto ' . self::numero($gastoId));
        }
        if ($g['cobro_id']) {
            $cobroId = (int) $g['cobro_id'];
            try {
                CobroService::anular($cobroId, trim($motivo), [
                    'empresa_id'  => $empresaId,
                    'sucursales'  => $sucursales ?: [(int) $g['sucursal_id']],
                    'cliente_id'  => $clienteId ?? CobroService::clienteDeCobro($cobroId),
                    'desde_gasto' => true,
                ]);
            } catch (\CodeIgniter\Database\Exceptions\DatabaseException $e) {
                throw $e;
            } catch (\RuntimeException $e) {
                $co = Db::row("SELECT monto, a_favor FROM cobros WHERE cobro_id = ?", [$cobroId]);
                if ($co && (float) $co['a_favor'] < (float) $co['monto'] - 0.004) {
                    throw new \RuntimeException('No se puede anular ' . self::numero($gastoId) . ': lo guardado ya se usó (en mercancía o para bajar su deuda) o ya se le entregó. ' . $e->getMessage());
                }
                throw new \RuntimeException('No se puede anular ' . self::numero($gastoId) . '. ' . $e->getMessage());
            }
        }
        Db::update('gastos', [
            'estado' => 'anulado', 'anulado_por' => Auth::id(), 'anulado_en' => date('Y-m-d H:i:s'),
            'motivo_anulacion' => mb_substr(trim($motivo), 0, 255),
        ], ['gasto_id' => $gastoId]);
        if ($g['tipo'] === 'salario') {
            Db::query("UPDATE gastos SET descontado_en = NULL WHERE descontado_en = ?", [$gastoId]); // los adelantos vuelven a quedar pendientes
        }
        return $g;
    }

    // ── Interno ──────────────────────────────────────────────────────────────

    private static function guardar(array $d, int $empresaId, int $sucursalId, bool $gestionar, ?UploadedFile $foto, ?int $sucursalUsuario = null): int
    {
        $monto = round((float) $d['monto'], 2);
        if ($monto < 0 || ($monto == 0.0 && empty($d['permitir_cero']))) {
            throw new \RuntimeException('El monto debe ser mayor que cero.');
        }
        // Guardado solo lo marca pagarPersonal(): la forma que llega de la pantalla nunca puede ser GUARDADO
        $guardado = !empty($d['guardado']);
        $forma    = $guardado ? self::GUARDADO : strtoupper(trim((string) $d['forma_pago']));
        if (!$guardado && !in_array($forma, self::FORMAS, true)) {
            throw new \RuntimeException('Forma de pago no válida.');
        }
        if ($guardado && !$gestionar) {
            throw new \RuntimeException('Solo el gerente puede dejar un pago guardado.');
        }
        $deCaja = $forma === 'EFECTIVO' && !empty($d['de_caja']) && $monto > 0;

        // Encargado: solo efectivo de su caja, con fecha de hoy
        if (!$gestionar && $monto > 0 && !$deCaja) {
            throw new \RuntimeException('Solo puedes registrar gastos en efectivo que salen de tu caja. Los pagos por Yappy o banco los registra el gerente.');
        }

        $hoy   = date('Y-m-d');
        $fecha = trim((string) ($d['fecha'] ?? '')) ?: $hoy;
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $fecha > $hoy || $fecha < date('Y-m-d', strtotime('-1 year'))) {
            throw new \RuntimeException('Fecha no válida.');
        }
        if ($deCaja && $fecha !== $hoy) {
            throw new \RuntimeException('Un gasto que sale de la caja abierta es de hoy. Para un día anterior, márcalo como "fuera de la caja".');
        }
        if (!$gestionar && $fecha !== $hoy) {
            throw new \RuntimeException('Solo puedes registrar gastos de hoy.');
        }

        $cajaId = null;
        if ($deCaja) {
            // La caja es la del usuario en SU tienda activa (el colaborador puede ser de otra)
            $caja = CajaService::abierta((int) Auth::id(), $sucursalUsuario ?? $sucursalId);
            if (!$caja) {
                throw new \RuntimeException('Abre tu caja para pagar con su efectivo, o elige "fuera de la caja".');
            }
            $cajaId = (int) $caja['caja_id'];
        }
        if ($foto !== null && $foto->isValid() && !$foto->hasMoved()) {
            Comprobantes::validar($foto);
        } else {
            $foto = null;
        }

        $id = Db::insert('gastos', [
            'empresa_id'            => $empresaId,
            'sucursal_id'           => $sucursalId,
            'fecha'                 => $fecha === $hoy ? date('Y-m-d H:i:s') : $fecha . ' 12:00:00',
            'tipo'                  => $d['tipo'],
            'descripcion'           => mb_substr(trim((string) $d['descripcion']), 0, 255) ?: null,
            'monto'                 => $monto,
            'forma_pago'            => $forma,
            'referencia'            => mb_substr(trim((string) ($d['referencia'] ?? '')), 0, 100) ?: null,
            'caja_id'               => $cajaId,
            'colaborador_id'        => $d['colaborador_id'] ?? null,
            'periodo'               => $d['periodo'] ?? null,
            'sueldo_base'           => $d['sueldo_base'] ?? null,
            'adelantos_descontados' => $d['adelantos'] ?? null,
            'usuario_id'            => Auth::id(),
            'estado'                => 'activo',
        ]);

        if ($cajaId) {
            $nombre = $d['colaborador_id'] ? (string) Db::value("SELECT nombre FROM colaboradores WHERE colaborador_id = ?", [$d['colaborador_id']]) : '';
            $motivo = 'Gasto ' . self::numero($id) . ': ' . self::nombreTipo((string) $d['tipo'])
                    . ($nombre !== '' ? ' – ' . $nombre : (trim((string) $d['descripcion']) !== '' ? ' – ' . trim((string) $d['descripcion']) : ''));
            $movId = CajaService::movimiento($cajaId, 'salida', $monto, mb_substr($motivo, 0, 200));
            Db::update('gastos', ['caja_movimiento_id' => $movId], ['gasto_id' => $id]);
        }
        if ($foto) {
            Db::update('gastos', ['comprobante' => Comprobantes::guardar($foto, 'g' . $id)], ['gasto_id' => $id]);
        }
        return $id;
    }
}
