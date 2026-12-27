<?php

/**
 * PWA móvil bajo /m. Los assets viven en public/movil/ (no en public/m/: el servidor
 * serviría esa carpeta real en vez de enrutar /m). El service worker y el manifest se
 * sirven por PHP desde /m para que el alcance (scope) sea /m/.
 *
 * @var CodeIgniter\Router\RouteCollection $routes
 */

$routes->get('m/login', 'MovilController::login');
$routes->get('m/sw.js', 'MovilController::serviceWorker');
$routes->get('m/manifest.webmanifest', 'MovilController::manifest');

$routes->group('m', ['filter' => ['movilauth', 'sucursal']], static function ($routes) {
    $routes->get('/', 'MovilController::inicio');
    $routes->get('vender', 'MovilController::vender');
    $routes->get('inventario', 'MovilController::inventario');
    $routes->get('productos/nuevo', 'MovilController::nuevoProducto');
    $routes->post('productos/nuevo', 'MovilController::crearProducto');
    $routes->get('productos/(:num)', 'MovilController::producto/$1');
    $routes->get('productos/(:num)/editar', 'MovilController::editarProducto/$1');
    $routes->post('productos/(:num)/editar', 'MovilController::guardarProducto/$1');
    $routes->get('clientes', 'MovilController::clientes');
    $routes->get('compras', 'MovilController::compras');
    $routes->get('ventas', 'MovilController::ventas');
    $routes->get('cotizaciones', 'MovilController::cotizaciones');
    $routes->get('cobrar', 'MovilController::cobrar');
    $routes->get('alertas', 'MovilController::alertas');
    $routes->get('mas', 'MovilController::mas');
    $routes->get('impresora', 'MovilController::impresora');
    $routes->get('codigos', 'MovilController::codigos');
    $routes->get('etiquetas', 'CodigoBarrasController::etiquetasPagina');
    $routes->get('caja', 'MovilController::caja');
    $routes->get('compras/(:num)', 'MovilController::compra/$1');
    $routes->post('api/compra/(:num)/recibir', 'MovilApiController::recibirCompra/$1');
    $routes->post('api/compra/(:num)/reparto', 'MovilApiController::repartoCompra/$1');
    $routes->get('api/cliente/(:num)/pendientes', 'MovilApiController::clientePendientes/$1');
    $routes->get('api/cliente/(:num)/historial', 'MovilApiController::clienteHistorial/$1');
    $routes->get('api/cliente/(:num)/cuaderno', 'MovilApiController::clienteCuaderno/$1');
    $routes->get('api/cliente/(:num)/estado-cuenta', 'MovilApiController::estadoCuenta/$1');
    $routes->post('api/cobro', 'MovilApiController::crearCobro');
    $routes->post('api/cliente/(:num)/devolver-favor', 'MovilApiController::devolverFavor/$1', ['filter' => 'permiso:cobros.anular']);
    $routes->post('api/cobro/(:num)/anular', 'MovilApiController::anularCobro/$1', ['filter' => 'permiso:cobros.anular']);
    $routes->post('api/cobro/(:num)/comprobante', 'MovilApiController::subirComprobanteCobro/$1');
    $routes->get('api/cobro/(:num)/comprobante', 'MovilApiController::verComprobanteCobro/$1');
    $routes->post('api/producto/(:num)/presentacion', 'MovilApiController::agregarPresentacion/$1');
    $routes->post('api/presentacion/(:num)/eliminar', 'MovilApiController::quitarPresentacion/$1');
    $routes->get('conteos', 'MovilController::conteos');
    $routes->get('conteos/(:num)', 'MovilController::conteo/$1');
    $routes->post('api/conteo', 'MovilApiController::crearConteo');
    $routes->post('api/conteo/(:num)/linea', 'MovilApiController::anotarConteo/$1');
    $routes->post('api/conteo/(:num)/aplicar', 'MovilApiController::aplicarConteo/$1');
    $routes->post('api/conteo/(:num)/cancelar', 'MovilApiController::cancelarConteo/$1');
    $routes->get('pedido', 'MovilController::pedido'); // enlace viejo → /m/pedidos
    $routes->get('pedidos', 'PedidoController::movilLista');
    $routes->get('pedidos/nuevo', 'PedidoController::movilNuevo');
    $routes->get('pedidos/(:num)', 'PedidoController::movilVer/$1');
    $routes->get('pedidos/(:num)/editar', 'PedidoController::movilEditar/$1');
    $routes->get('pedidos/(:num)/imprimir', 'PedidoController::imprimir/$1');
    $routes->get('pedidos/(:num)/pdf', 'PedidoController::pdf/$1');
    $routes->post('api/pedidos/config', 'PedidoController::config');
    $routes->post('api/pedidos/guardar', 'PedidoController::guardar');
    $routes->post('api/pedidos/(:num)/anular', 'PedidoController::anular/$1');
    $routes->post('api/pedidos/(:num)/linea/(:num)/quitar', 'PedidoController::quitarLinea/$1/$2');
    // Comprador en la ciudad: lista de compras de los pedidos de las tiendas
    $routes->get('comprar', 'CompradorController::lista', ['filter' => 'permiso:compras.comprar']);
    $routes->get('comprar/(:num)', 'CompradorController::pedido/$1', ['filter' => 'permiso:compras.comprar']);
    $routes->post('api/comprar/(:num)/linea', 'CompradorController::marcar/$1', ['filter' => 'permiso:compras.comprar']);
    $routes->post('api/comprar/(:num)/terminar', 'CompradorController::terminar/$1', ['filter' => 'permiso:compras.comprar']);
    $routes->post('api/comprar/(:num)/factura', 'CompradorController::subirFactura/$1', ['filter' => 'permiso:compras.comprar']);
    $routes->get('api/compra/(:num)/factura/(:num)', 'CompradorController::verFactura/$1/$2', ['filter' => 'permiso:compras.ver,compras.comprar']);
    $routes->get('traslados', 'MovilController::traslados');
    $routes->get('traslados/nuevo', 'MovilController::trasladoNuevo', ['filter' => 'permiso:traslados.crear']);
    $routes->get('api/traslado/(:num)', 'MovilApiController::traslado/$1');
    $routes->post('api/traslado', 'MovilApiController::enviarTraslado');
    $routes->post('api/traslado/(:num)/recibir', 'MovilApiController::recibirTraslado/$1');
    $routes->post('api/traslado/(:num)/cancelar', 'MovilApiController::cancelarTraslado/$1');
    $routes->get('api/venta/(:num)', 'MovilApiController::venta/$1');
    // Devolver un producto / agregar uno olvidado (mismos servicios que el detalle web)
    $routes->post('api/venta/(:num)/devolver', 'VentaController::devolver/$1', ['filter' => 'permiso:ventas.anular']);
    $routes->post('api/venta/(:num)/agregar', 'VentaController::agregarProducto/$1', ['filter' => 'permiso:ventas.anular']);
    $routes->get('venta/(:num)/ticket', 'MovilApiController::ticket/$1');
    $routes->post('api/venta/(:num)/comprobante', 'MovilApiController::subirComprobante/$1');
    $routes->get('api/venta/(:num)/comprobante', 'MovilApiController::verComprobante/$1');
    $routes->post('api/alerta/(:num)/resolver', 'MovilApiController::resolverAlerta/$1');
    $routes->post('logout', 'MovilController::logout');
    $routes->get('logout', static fn () => redirect()->to('/m/mas'));

    $routes->get('api/productos', 'MovilApiController::productos');
    $routes->post('api/movimiento', 'MovilApiController::movimiento');
    $routes->post('api/vencimiento', 'MovilApiController::vencimiento');
});
