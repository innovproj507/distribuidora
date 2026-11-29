<?php

declare(strict_types=1);

namespace App\Libraries;

use Dompdf\Dompdf;
use Dompdf\Options;

/** Pedido de compra en PDF (sin montos), con Dompdf. Misma plantilla que la versión para imprimir. */
final class PedidoPdf
{
    public static function generar(array $pedido, array $empresa, array $sucursal): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'Helvetica');

        $dompdf = new Dompdf($options);
        $dompdf->setPaper('letter', 'portrait');
        $dompdf->loadHtml(view('pedidos/documento', ['pedido' => $pedido, 'empresa' => $empresa, 'sucursal' => $sucursal, 'auto' => false]));
        $dompdf->render();

        return $dompdf->output();
    }

    public static function nombreArchivo(array $pedido): string
    {
        $numero = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($pedido['numero_factura'] ?? 'pedido')) ?: 'pedido';
        return 'Pedido_' . $numero . '.pdf';
    }
}
