<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Si se entra desde un teléfono a la raíz (/) o a /login, manda directo a la app móvil
 * (/m o /m/login) sin tener que escribir /m. Solo teléfonos (las tablets y "sitio de escritorio"
 * siguen en la web). Para quedarse en la web desde el celular: enlace con ?web=1 (guarda una cookie
 * 30 días); ?movil=1 la quita.
 */
class MovilAutoFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtolower($request->getMethod()) !== 'get' || !method_exists($request, 'getUri')) {
            return null;
        }
        $ruta = trim($request->getUri()->getPath(), '/');
        if ($ruta !== '' && $ruta !== 'login') {
            return null;
        }
        if ($request->getHeaderLine('X-Requested-With') === 'XMLHttpRequest') {
            return null;
        }

        $destinoWeb = '/' . $ruta;
        if ($request->getGet('web') === '1') {
            return redirect()->to($destinoWeb)->setCookie('vista_web', '1', 30 * 86400);
        }
        if ($request->getGet('movil') === '1') {
            return redirect()->to($destinoWeb)->deleteCookie('vista_web');
        }
        if (!empty($_COOKIE['vista_web'])) {
            return null;
        }

        $ua = $request->getHeaderLine('User-Agent');
        // iPhone/iPod y Android con "Mobile" (los Android sin "Mobile" son tablets)
        if (preg_match('/iPhone|iPod|Android.+Mobile|Windows Phone|BlackBerry|Opera Mini/i', $ua) !== 1) {
            return null;
        }

        return redirect()->to($ruta === 'login' ? '/m/login' : '/m');
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        return null;
    }
}
