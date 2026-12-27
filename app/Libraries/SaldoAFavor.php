<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * El cobro es mayor que lo que debe el cliente: el sobrante quedaría como saldo a favor. No es un error
 * definitivo: si es lo que se quiere, se reenvía con permitir_favor.
 */
final class SaldoAFavor extends \RuntimeException
{
    public function __construct(string $mensaje, public readonly float $aFavor)
    {
        parent::__construct($mensaje);
    }
}
