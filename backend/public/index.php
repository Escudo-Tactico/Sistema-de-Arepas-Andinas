<?php

declare(strict_types=1);

// Autoloader PSR-4 simple sin dependencias externas
spl_autoload_register(function (string $class): void {
    $prefix = 'App\\';
    $baseDir = __DIR__ . '/../src/';
    if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
        return;
    }
    $relativeClass = substr($class, strlen($prefix));
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';
    if (file_exists($file)) {
        require $file;
    }
});

// CORS y cabeceras JSON
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

use App\Controllers\AdminController;
use App\Controllers\AuthController;
use App\Controllers\CatalogController;
use App\Controllers\OrderController;
use App\Helpers\Response;

$method = $_SERVER['REQUEST_METHOD'];
$route  = $_GET['route'] ?? '';

if ($route === '') {
    $uriPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';
    $pos = strpos($uriPath, '/api/');
    if ($pos !== false) {
        $route = substr($uriPath, $pos + 5);
    }
}
$route = trim($route, '/');

$auth    = new AuthController();
$catalog = new CatalogController();
$order   = new OrderController();
$admin   = new AdminController();

match ("{$method} {$route}") {
    // Catálogo público
    'GET productos'           => $catalog->index(),

    // Autenticación y cuenta
    'POST auth/registro'      => $auth->register(),
    'POST auth/login'         => $auth->login(),
    'GET auth/me'             => $auth->me(),
    'POST auth/perfil'        => $auth->updateProfile(),
    'POST auth/clave'         => $auth->changePassword(),
    'POST auth/recuperar'     => $auth->recover(),
    'POST auth/restablecer'   => $auth->resetPassword(),

    // Pedidos del cliente
    'POST pedidos'            => $order->create(),
    'GET pedidos/mios'        => $order->myOrders(),
    'POST pedidos/cancelar'   => $order->cancel(),

    // Panel Administrativo
    'GET admin/resumen'       => $admin->summary(),
    'GET admin/pedidos'       => $admin->orders(),
    'POST admin/pedidos'      => $admin->updateOrderStatus(),
    'GET admin/productos'     => $admin->products(),
    'POST admin/productos'    => $admin->saveProduct(),
    'GET admin/usuarios'      => $admin->users(),
    'POST admin/usuarios'     => $admin->updateUser(),
    'GET admin/bitacora'      => $admin->auditLog(),

    default => Response::error("Ruta no encontrada: {$method} /{$route}", 404),
};