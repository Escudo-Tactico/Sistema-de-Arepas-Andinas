<?php

namespace App\Controllers;

use App\Config\Database;
use App\Helpers\Response;

class CatalogController
{
    public function index(): void
    {
        $pdo = Database::getConnection();
        $categoria = $_GET['categoria'] ?? 'todo';
        $soloFavoritas = isset($_GET['favoritas']) && $_GET['favoritas'] === '1';

        $sql = "SELECT id, slug, nombre, descripcion, categoria, precio, ilustracion, disponible, favorita FROM productos WHERE disponible = 1";
        $params = [];

        if ($soloFavoritas) {
            $sql .= " AND favorita = 1";
        } elseif (in_array($categoria, ['arepa', 'bebida', 'extra'], true)) {
            $sql .= " AND categoria = :cat";
            $params['cat'] = $categoria;
        }

        $sql .= " ORDER BY favorita DESC, id ASC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        Response::json([
            'ok'        => true,
            'productos' => $stmt->fetchAll()
        ]);
    }
}