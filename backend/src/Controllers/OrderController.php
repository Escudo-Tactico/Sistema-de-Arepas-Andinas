<?php

namespace App\Controllers;

use App\Config\Database;
use App\Helpers\Response;
use App\Middlewares\AuthMiddleware;
use Throwable;

class OrderController
{
    public function create(): void
    {
        $user = AuthMiddleware::requireAuth();
        $body = Response::getBody();

        $tipoEntrega = ($body['tipo_entrega'] ?? 'retiro') === 'domicilio' ? 'domicilio' : 'retiro';
        $direccion   = trim($body['direccion_entrega'] ?? '');
        $telefono    = trim($body['telefono_contacto'] ?? '');
        $notas       = trim($body['notas'] ?? '');
        $items       = $body['items'] ?? [];

        if (!is_array($items) || count($items) === 0) {
            Response::error('Tu carrito está vacío.');
        }
        if ($tipoEntrega === 'domicilio' && $direccion === '') {
            Response::error('Indica la dirección de entrega para el envío a domicilio.');
        }
        if ($telefono === '') {
            Response::error('Indica un teléfono de contacto.');
        }

        $pdo = Database::getConnection();

        try {
            $pdo->beginTransaction();

            $total = 0.0;
            $lineas = [];

            $stmtProd = $pdo->prepare("SELECT id, nombre, precio, disponible FROM productos WHERE id = :id LIMIT 1");

            foreach ($items as $item) {
                $prodId = (int) ($item['id'] ?? 0);
                $cant   = (int) ($item['cantidad'] ?? 0);
                if ($prodId <= 0 || $cant <= 0) {
                    continue;
                }

                $stmtProd->execute(['id' => $prodId]);
                $prod = $stmtProd->fetch();
                if (!$prod || !$prod['disponible']) {
                    throw new \RuntimeException('Uno de los productos seleccionados ya no está disponible.');
                }

                $precio = (float) $prod['precio'];
                $total += $precio * $cant;
                $lineas[] = [
                    'producto_id'     => $prodId,
                    'cantidad'        => $cant,
                    'precio_unitario' => $precio
                ];
            }

            if (count($lineas) === 0) {
                throw new \RuntimeException('No hay productos válidos en el pedido.');
            }

            $stmtOrder = $pdo->prepare("
                INSERT INTO pedidos (usuario_id, tipo_entrega, direccion_entrega, telefono_contacto, notas, total, estado)
                VALUES (:uid, :tipo, :dir, :tel, :notas, :total, 'pendiente')
            ");
            $stmtOrder->execute([
                'uid'   => $user['id'],
                'tipo'  => $tipoEntrega,
                'dir'   => $tipoEntrega === 'domicilio' ? $direccion : null,
                'tel'   => $telefono,
                'notas' => $notas !== '' ? $notas : null,
                'total' => round($total, 2)
            ]);

            $pedidoId = (int) $pdo->lastInsertId();

            $stmtItem = $pdo->prepare("
                INSERT INTO pedido_items (pedido_id, producto_id, cantidad, precio_unitario)
                VALUES (:pid, :prod, :cant, :precio)
            ");
            foreach ($lineas as $linea) {
                $stmtItem->execute([
                    'pid'    => $pedidoId,
                    'prod'   => $linea['producto_id'],
                    'cant'   => $linea['cantidad'],
                    'precio' => $linea['precio_unitario']
                ]);
            }

            $pdo->commit();
            AuthMiddleware::logBitacora($user['usuario'], 'Pedido creado', "pedido {$pedidoId}");

            Response::json([
                'ok'        => true,
                'mensaje'   => 'Pedido recibido con éxito.',
                'pedido_id' => $pedidoId,
                'total'     => round($total, 2)
            ], 201);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            Response::error($e->getMessage());
        }
    }

    public function myOrders(): void
    {
        $user = AuthMiddleware::requireAuth();
        $pdo = Database::getConnection();

        $stmt = $pdo->prepare("
            SELECT id, tipo_entrega, direccion_entrega, telefono_contacto, notas, total, estado, creado_en
            FROM pedidos
            WHERE usuario_id = :uid
            ORDER BY id DESC
        ");
        $stmt->execute(['uid' => $user['id']]);
        $pedidos = $stmt->fetchAll();

        $stmtItems = $pdo->prepare("
            SELECT pi.cantidad, pi.precio_unitario, p.nombre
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

    public function cancel(): void
    {
        $user = AuthMiddleware::requireAuth();
        $body = Response::getBody();
        $pedidoId = (int) ($body['pedido_id'] ?? 0);

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, estado FROM pedidos WHERE id = :pid AND usuario_id = :uid LIMIT 1");
        $stmt->execute(['pid' => $pedidoId, 'uid' => $user['id']]);
        $pedido = $stmt->fetch();

        if (!$pedido) {
            Response::error('Pedido no encontrado.', 404);
        }
        if ($pedido['estado'] !== 'pendiente') {
            Response::error('Solo puedes cancelar pedidos que aún estén pendientes.');
        }

        $pdo->prepare("UPDATE pedidos SET estado = 'cancelado' WHERE id = :pid")->execute(['pid' => $pedidoId]);
        AuthMiddleware::logBitacora($user['usuario'], 'Pedido cancelado', "pedido {$pedidoId}");

        Response::json(['ok' => true, 'mensaje' => "Pedido #{$pedidoId} cancelado."]);
    }
}