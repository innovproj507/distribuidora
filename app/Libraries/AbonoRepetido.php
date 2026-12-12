<?php

declare(strict_types=1);

namespace App\Libraries;

/**
 * Hay un abono igual (cliente, tienda, monto y forma de pago) registrado hace muy poco: probablemente se
 * envió dos veces. No es un error definitivo: si es otro pago, se reenvía con confirmar_repetido.
 */
final class AbonoRepetido extends \RuntimeException
{
}
