<?php

/**
 * Helpers globales de la aplicación (autocargados en Config\Autoload::$helpers).
 */

if (!function_exists('vista_movil')) {
    /**
     * ¿Se está usando un teléfono? Entonces las pantallas web se dibujan dentro del marco de la
     * app móvil (encabezado + barra inferior). Se desactiva con la cookie vista_web (?web=1).
     */
    function vista_movil(): bool
    {
        if (!empty($_COOKIE['vista_web'])) {
            return false;
        }
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        return preg_match('/iPhone|iPod|Android.+Mobile|Windows Phone|BlackBerry|Opera Mini/i', $ua) === 1;
    }
}

if (!function_exists('ver_costos')) {
    /**
     * ¿El usuario puede ver costos, márgenes, ganancia y valor del inventario a costo?
     * (costos.ver: superadmin, gerente, supervisor, auditor; nunca encargado/vendedor/cajero).
     */
    function ver_costos(): bool
    {
        return \App\Libraries\Auth::can('costos.ver');
    }
}

if (!function_exists('tienda_azul')) {
    /** El color de la interfaz dice la tienda: Rio Sidra (prefijo S) azul; las demás, verde. */
    function tienda_azul(?array $sucursal): bool
    {
        return strtoupper(trim((string) ($sucursal['prefijo'] ?? ''))) === 'S';
    }
}

if (!function_exists('flash')) {
    /**
     * Agrega un mensaje flash para el siguiente request.
     * Tipos: success | danger | warning | info (los layouts leen $flash[tipo]).
     */
    function flash(string $tipo, string $mensaje): void
    {
        $mensajes = session()->get('_flash') ?? [];
        $mensajes[$tipo][] = $mensaje;
        session()->set('_flash', $mensajes);
    }
}

if (!function_exists('flash_consumir')) {
    /** Devuelve y limpia los mensajes flash pendientes. */
    function flash_consumir(): array
    {
        $mensajes = session()->get('_flash') ?? [];
        session()->remove('_flash');
        return $mensajes;
    }
}

if (!function_exists('paginacion')) {
    /** Datos que espera la vista partials/pagination. */
    function paginacion(int $total, int $pagina, int $porPagina): array
    {
        $paginas = (int) ceil($total / max(1, $porPagina));
        return [
            'total'         => $total,
            'current_page'  => $pagina,
            'total_pages'   => $paginas,
            'has_previous'  => $pagina > 1,
            'has_next'      => $pagina < $paginas,
            'previous_page' => $pagina - 1,
            'next_page'     => $pagina + 1,
        ];
    }
}

if (!function_exists('is_active')) {
    /** True si la URL actual empieza con $patron (para resaltar menús). */
    function is_active(string $patron): bool
    {
        $actual = '/' . trim(service('request')->getUri()->getPath(), '/');
        if ($patron === '/') {
            return $actual === '/';
        }
        return str_starts_with($actual, rtrim($patron, '*'));
    }
}

if (!function_exists('tasa_itbms')) {
    /** Tasa de ITBMS de las ventas (variable ITBMS_RATE del .env; 0 = el negocio no cobra ITBMS). */
    function tasa_itbms(): float
    {
        return max(0.0, (float) env('ITBMS_RATE', 0.07));
    }
}
