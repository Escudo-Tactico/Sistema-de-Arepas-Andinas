<?php

namespace App\Controllers;

use App\Config\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middlewares\AuthMiddleware;

class AdminController
{
    public function summary(): void
    {
        AuthMiddleware::requireAdmin();
        $pdo = Database::getConnection();

        $clientes = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'cliente'")->fetchColumn();
        $totales  = (int) $pdo->query("SELECT COUNT(*) FROM pedidos")->fetchColumn();
        $abiertos = (int) $pdo->query("SELECT COUNT(*) FROM pedidos WHERE estado IN ('pendiente', 'preparando', 'listo')")->fetchColumn();
        $ventas   = (float) $pdo->query("SELECT COALESCE(SUM(total), 0) FROM pedidos WHERE estado != 'cancelado'")->fetchColumn();

        $topStmt = $pdo->query("
            SELECT p.nombre, SUM(pi.cantidad) AS vendidos
            FROM pedido_items pi
            INNER JOIN pedidos ped ON ped.id = pi.pedido_id
            INNER JOIN productos p ON p.id = pi.producto_id
            WHERE ped.estado != 'cancelado'
            GROUP BY p.id, p.nombre
            ORDER BY vendidos DESC
            LIMIT 6
        ");

        Response::json([
            'ok' => true,
            'metricas' => [
                'clientes_registrados' => $clientes,
                'pedidos_totales'      => $totales,
                'pedidos_abiertos'     => $abiertos,
                'ventas_totales'       => round($ventas, 2)
            ],
            'mas_vendidos' => $topStmt->fetchAll()
        ]);
    }

    public function orders(): void
    {
        AuthMiddleware::requireAdmin();
        $pdo = Database::getConnection();
        $estado = $_GET['estado'] ?? 'todos';

        $sql = "
            SELECT p.id, p.tipo_entrega, p.direccion_entrega, p.telefono_contacto, p.notas, p.total, p.estado, p.creado_en,
                   u.nombre_completo, u.usuario
            FROM pedidos p
            INNER JOIN usuarios u ON u.id = p.usuario_id
        ";
        $params = [];
        if (in_array($estado, ['pendiente', 'preparando', 'listo', 'entregado', 'cancelado'], true)) {
            $sql .= " WHERE p.estado = :estado";
            $params['estado'] = $estado;
        }
        $sql .= " ORDER BY p.id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $pedidos = $stmt->fetchAll();

        $stmtItems = $pdo->prepare("
            SELECT pi.cantidad, p.nombre
            FROM pedido_items pi
            INNER JOIN productos p ON p.id = pi.producto_id
            WHERE pi.pedido_id = :pid
        ");

        foreach ($pedidos as &$pedido) {
            $stmtItems->execute(['pid' => $pedido['id']]);
            $pedido['items'] = $stmtItems->fetchAll();
        }

        Response::json(['ok' => true, 'pedidos' => $pedidos]);
    }

    public function updateOrderStatus(): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $body = Response::getBody();
        $pedidoId = (int) ($body['pedido_id'] ?? 0);
        $estado   = $body['estado'] ?? '';

        if (!in_array($estado, ['pendiente', 'preparando', 'listo', 'entregado', 'cancelado'], true)) {
            Response::error('Estado de pedido no válido.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("UPDATE pedidos SET estado = :estado WHERE id = :id");
        $stmt->execute(['estado' => $estado, 'id' => $pedidoId]);

        AuthMiddleware::logBitacora($admin['usuario'], 'Admin: estado de pedido', "pedido {$pedidoId} -> {$estado}");
        Response::json(['ok' => true, 'mensaje' => "Pedido #{$pedidoId} actualizado"]);
    }

    public function products(): void
    {
        AuthMiddleware::requireAdmin();
        $pdo = Database::getConnection();
        $stmt = $pdo->query("SELECT * FROM productos ORDER BY id ASC");
        Response::json(['ok' => true, 'productos' => $stmt->fetchAll()]);
    }

    public function saveProduct(): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $body = Response::getBody();

        $id          = (int) ($body['id'] ?? 0);
        $nombre      = trim($body['nombre'] ?? '');
        $slug        = trim($body['slug'] ?? '') !== '' ? Validator::slugify($body['slug']) : Validator::slugify($nombre);
        $descripcion = trim($body['descripcion'] ?? '');
        $categoria   = in_array($body['categoria'] ?? '', ['arepa', 'bebida', 'extra'], true) ? $body['categoria'] : 'arepa';
        $precio      = (float) ($body['precio'] ?? 0);
        $ilustracion = trim($body['ilustracion'] ?? 'arepa-queso');
        $disponible  = !empty($body['disponible']) ? 1 : 0;
        $favorita    = !empty($body['favorita']) ? 1 : 0;

        if ($nombre === '' || $descripcion === '' || $precio <= 0) {
            Response::error('Completa nombre, descripción y un precio mayor a 0.');
        }

        $pdo = Database::getConnection();

        if ($id > 0) {
            $stmt = $pdo->prepare("
                UPDATE productos
                SET slug = :slug, nombre = :nombre, descripcion = :desc, categoria = :cat,
                    precio = :precio, ilustracion = :ilus, disponible = :disp, favorita = :fav
                WHERE id = :id
            ");
            $stmt->execute([
                'slug'   => $slug,
                'nombre' => $nombre,
                'desc'   => $descripcion,
                'cat'    => $categoria,
                'precio' => $precio,
                'ilus'   => $ilustracion,
                'disp'   => $disponible,
                'fav'    => $favorita,
                'id'     => $id
            ]);
            AuthMiddleware::logBitacora($admin['usuario'], 'Admin: producto editado', $slug);
            Response::json(['ok' => true, 'mensaje' => 'Producto actualizado']);
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO productos (slug, nombre, descripcion, categoria, precio, ilustracion, disponible, favorita)
                VALUES (:slug, :nombre, :desc, :cat, :precio, :ilus, :disp, :fav)
            ");
            $stmt->execute([
                'slug'   => $slug,
                'nombre' => $nombre,
                'desc'   => $descripcion,
                'cat'    => $categoria,
                'precio' => $precio,
                'ilus'   => $ilustracion,
                'disp'   => $disponible,
                'fav'    => $favorita
            ]);
            AuthMiddleware::logBitacora($admin['usuario'], 'Admin: producto creado', $slug);
            Response::json(['ok' => true, 'mensaje' => 'Producto creado'], 201);
        }
    }

    public function users(): void
    {
        AuthMiddleware::requireAdmin();
        $pdo = Database::getConnection();
        $stmt = $pdo->query("
            SELECT id, nombre_completo, usuario, correo, rol, activo, correo_verificado, ultimo_ingreso
            FROM usuarios
            ORDER BY id DESC
        ");
        Response::json(['ok' => true, 'usuarios' => $stmt->fetchAll()]);
    }

    public function updateUser(): void
    {
        $admin = AuthMiddleware::requireAdmin();
        $body = Response::getBody();
        $targetId = (int) ($body['usuario_id'] ?? 0);
        $accion   = $body['accion'] ?? '';

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, usuario, rol, activo FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $targetId]);
        $target = $stmt->fetch();

        if (!$target) {
            Response::error('Usuario no encontrado.', 404);
        }

        if ($accion === 'toggle_activo') {
            $nuevoEstado = $target['activo'] ? 0 : 1;
            $pdo->prepare("UPDATE usuarios SET activo = :a WHERE id = :id")->execute(['a' => $nuevoEstado, 'id' => $targetId]);
            AuthMiddleware::logBitacora($admin['usuario'], $nuevoEstado ? 'Admin: activó usuario' : 'Admin: desactivó usuario', $target['usuario']);
            Response::json(['ok' => true, 'mensaje' => $nuevoEstado ? 'Usuario activado' : 'Usuario desactivado']);
        } elseif ($accion === 'toggle_rol') {
            $nuevoRol = $target['rol'] === 'admin' ? 'cliente' : 'admin';
            $pdo->prepare("UPDATE usuarios SET rol = :r WHERE id = :id")->execute(['r' => $nuevoRol, 'id' => $targetId]);
            AuthMiddleware::logBitacora($admin['usuario'], 'Admin: cambió rol', "{$target['usuario']} -> {$nuevoRol}");
            Response::json(['ok' => true, 'mensaje' => "Rol actualizado a {$nuevoRol}"]);
        } else {
            Response::error('Acción no válida.');
        }
    }

    public function auditLog(): void
    {
        AuthMiddleware::requireAdmin();
        $pdo = Database::getConnection();
        $stmt = $pdo->query("
            SELECT id, creado_en AS fecha, usuario, evento, ip, detalle
            FROM bitacora
            ORDER BY id DESC
            LIMIT 100
        ");
        Response::json(['ok' => true, 'eventos' => $stmt->fetchAll()]);
    }
}