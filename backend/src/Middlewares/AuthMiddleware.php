<?php

namespace App\Middlewares;

use App\Config\Database;
use App\Helpers\Response;

class AuthMiddleware
{
    public static function generateToken(array $user): string
    {
        $secret = $_ENV['APP_SECRET'] ?? 'arepas_andinas_secret_2026';
        $payload = base64_encode(json_encode([
            'id'  => $user['id'],
            'rol' => $user['rol'],
            'exp' => time() + (60 * 60 * 12) // 12 horas
        ]));
        $sig = hash_hmac('sha256', $payload, $secret);
        return "{$payload}.{$sig}";
    }

    public static function verifyToken(?string $authHeader): ?array
    {
        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }
        $token = substr($authHeader, 7);
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }

        [$payloadB64, $sig] = $parts;
        $secret = $_ENV['APP_SECRET'] ?? 'arepas_andinas_secret_2026';
        if (!hash_equals(hash_hmac('sha256', $payloadB64, $secret), $sig)) {
            return null;
        }

        $data = json_decode(base64_decode($payloadB64), true);
        if (!$data || ($data['exp'] ?? 0) < time()) {
            return null;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, nombre_completo, usuario, correo, telefono, direccion, rol, activo FROM usuarios WHERE id = :id LIMIT 1");
        $stmt->execute(['id' => $data['id']]);
        $user = $stmt->fetch();

        if (!$user || !$user['activo']) {
            return null;
        }

        return $user;
    }

    public static function requireAuth(): array
    {
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $authHeader = $headers['Authorization'] ?? $headers['authorization'] ?? ($_SERVER['HTTP_AUTHORIZATION'] ?? null);
        $user = self::verifyToken($authHeader);

        if (!$user) {
            Response::error('Debes iniciar sesión para continuar.', 401);
        }
        return $user;
    }

    public static function requireAdmin(): array
    {
        $user = self::requireAuth();
        if ($user['rol'] !== 'admin') {
            Response::error('Acceso restringido solo para administradores.', 403);
        }
        return $user;
    }

    public static function logBitacora(string $usuario, string $evento, ?string $detalle = null): void
    {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("INSERT INTO bitacora (usuario, evento, ip, detalle) VALUES (:usuario, :evento, :ip, :detalle)");
        $stmt->execute([
            'usuario' => $usuario,
            'evento'  => $evento,
            'ip'      => Response::getClientIp(),
            'detalle' => $detalle
        ]);
    }
}