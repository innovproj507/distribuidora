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
 */
final class GastoService
{
    public const TIPOS = [
        'salario'         => ['Pago de quincena',               'fa-user-check',        'bg-emerald-50 text-emerald-700'],
        'adelanto'        => ['Adelanto / vale',                'fa-hand-holding-dollar','bg-amber-50 text-amber-700'],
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
        if (!isset(self::TIPOS[$tipo]) || $tipo === 'salario') {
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

    /** Anula un gasto (gerente). Si salió de una caja abierta, devuelve el dinero con una entrada. */
    public static function anular(int $gastoId, int $empresaId, string $motivo): array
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
        $forma = strtoupper(trim((string) $d['forma_pago']));
        if (!in_array($forma, self::FORMAS, true)) {
            throw new \RuntimeException('Forma de pago no válida.');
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
