<?php

namespace App\Controllers;

use App\Config\Database;
use App\Helpers\Response;
use App\Helpers\Validator;
use App\Middlewares\AuthMiddleware;

class AuthController
{
    public function register(): void
    {
        $body = Response::getBody();
        $nombre    = trim($body['nombre_completo'] ?? '');
        $usuario   = trim($body['usuario'] ?? '');
        $correo    = trim(strtolower($body['correo'] ?? ''));
        $telefono  = trim($body['telefono'] ?? '');
        $clave     = $body['clave'] ?? '';
        $claveRep  = $body['clave_confirmar'] ?? '';

        if ($nombre === '' || strlen($nombre) < 3) {
            Response::error('Ingresa tu nombre completo.');
        }
        if (!Validator::validUsername($usuario)) {
            Response::error('El usuario debe tener entre 3 y 20 caracteres (letras, números o guion bajo).');
        }
        if (!Validator::validEmail($correo)) {
            Response::error('Ingresa un correo electrónico válido.');
        }
        if (!Validator::validPassword($clave)) {
            Response::error('La clave debe tener al menos 10 caracteres, mayúsculas, minúsculas y números.');
        }
        if ($clave !== $claveRep) {
            Response::error('Las claves no coinciden.');
        }

        $pdo = Database::getConnection();
        $check = $pdo->prepare("SELECT id FROM usuarios WHERE usuario = :u OR correo = :c LIMIT 1");
        $check->execute(['u' => $usuario, 'c' => $correo]);
        if ($check->fetch()) {
            Response::error('El nombre de usuario o el correo ya están registrados.');
        }

        $hash = password_hash($clave, PASSWORD_BCRYPT);
        $stmt = $pdo->prepare("
            INSERT INTO usuarios (nombre_completo, usuario, correo, telefono, clave_hash, rol, ultimo_ingreso)
            VALUES (:nombre, :usuario, :correo, :telefono, :hash, 'cliente', NOW())
        ");
        $stmt->execute([
            'nombre'   => $nombre,
            'usuario'  => $usuario,
            'correo'   => $correo,
            'telefono' => $telefono !== '' ? $telefono : null,
            'hash'     => $hash
        ]);

        $id = (int) $pdo->lastInsertId();
        $user = [
            'id'              => $id,
            'nombre_completo' => $nombre,
            'usuario'         => $usuario,
            'correo'          => $correo,
            'telefono'        => $telefono,
            'direccion'       => '',
            'rol'             => 'cliente'
        ];

        AuthMiddleware::logBitacora($usuario, 'Registro');
        $token = AuthMiddleware::generateToken($user);

        Response::json([
            'ok'      => true,
            'mensaje' => 'Cuenta creada con éxito.',
            'token'   => $token,
            'usuario' => $user
        ], 201);
    }

    public function login(): void
    {
        $body = Response::getBody();
        $identificador = trim($body['identificador'] ?? '');
        $clave         = $body['clave'] ?? '';

        if ($identificador === '' || $clave === '') {
            Response::error('Completa tu usuario/correo y tu clave.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE usuario = :id1 OR correo = :id2 LIMIT 1");
        $stmt->execute(['id1' => $identificador, 'id2' => strtolower($identificador)]);
        $user = $stmt->fetch();

        if (!$user) {
            Response::error('Usuario o clave incorrectos.', 401);
        }

        if (!$user['activo']) {
            Response::error('Esta cuenta está desactivada. Contacta al administrador.', 403);
        }

        if (!empty($user['bloqueado_hasta']) && strtotime($user['bloqueado_hasta']) > time()) {
            Response::error('Cuenta bloqueada temporalmente por intentos fallidos. Intenta en 15 minutos.', 429);
        }

        if (!password_verify($clave, $user['clave_hash'])) {
            $intentos = ((int) $user['intentos_fallidos']) + 1;
            $bloqueo = $intentos >= 5 ? date('Y-m-d H:i:s', time() + 900) : null;
            $upd = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = :i, bloqueado_hasta = :b WHERE id = :id");
            $upd->execute(['i' => $intentos, 'b' => $bloqueo, 'id' => $user['id']]);

            AuthMiddleware::logBitacora($user['usuario'], 'Clave incorrecta');
            Response::error('Usuario o clave incorrectos.', 401);
        }

        $upd = $pdo->prepare("UPDATE usuarios SET intentos_fallidos = 0, bloqueado_hasta = NULL, ultimo_ingreso = NOW() WHERE id = :id");
        $upd->execute(['id' => $user['id']]);

        AuthMiddleware::logBitacora($user['usuario'], 'Ingreso correcto');

        unset($user['clave_hash'], $user['intentos_fallidos'], $user['bloqueado_hasta']);
        $token = AuthMiddleware::generateToken($user);

        Response::json([
            'ok'      => true,
            'mensaje' => 'Bienvenido de vuelta.',
            'token'   => $token,
            'usuario' => $user
        ]);
    }

    public function me(): void
    {
        $user = AuthMiddleware::requireAuth();
        Response::json(['ok' => true, 'usuario' => $user]);
    }

    public function updateProfile(): void
    {
        $user = AuthMiddleware::requireAuth();
        $body = Response::getBody();

        $nombre    = trim($body['nombre_completo'] ?? $user['nombre_completo']);
        $telefono  = trim($body['telefono'] ?? '');
        $direccion = trim($body['direccion'] ?? '');

        if ($nombre === '') {
            Response::error('El nombre completo no puede estar vacío.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("UPDATE usuarios SET nombre_completo = :n, telefono = :t, direccion = :d WHERE id = :id");
        $stmt->execute([
            'n'  => $nombre,
            't'  => $telefono !== '' ? $telefono : null,
            'd'  => $direccion !== '' ? $direccion : null,
            'id' => $user['id']
        ]);

        AuthMiddleware::logBitacora($user['usuario'], 'Actualizó datos de perfil');

        $user['nombre_completo'] = $nombre;
        $user['telefono'] = $telefono;
        $user['direccion'] = $direccion;

        Response::json([
            'ok'      => true,
            'mensaje' => 'Tus datos han sido guardados.',
            'usuario' => $user
        ]);
    }

    public function changePassword(): void
    {
        $user = AuthMiddleware::requireAuth();
        $body = Response::getBody();

        $actual = $body['clave_actual'] ?? '';
        $nueva  = $body['clave_nueva'] ?? '';
        $repite = $body['clave_repite'] ?? '';

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT clave_hash FROM usuarios WHERE id = :id");
        $stmt->execute(['id' => $user['id']]);
        $row = $stmt->fetch();

        if (!$row || !password_verify($actual, $row['clave_hash'])) {
            Response::error('La clave actual no es correcta.');
        }
        if (!Validator::validPassword($nueva)) {
            Response::error('La nueva clave debe tener mínimo 10 caracteres con mayúsculas, minúsculas y números.');
        }
        if ($nueva !== $repite) {
            Response::error('Las claves nuevas no coinciden.');
        }

        $hash = password_hash($nueva, PASSWORD_BCRYPT);
        $upd = $pdo->prepare("UPDATE usuarios SET clave_hash = :h WHERE id = :id");
        $upd->execute(['h' => $hash, 'id' => $user['id']]);

        AuthMiddleware::logBitacora($user['usuario'], 'Clave cambiada desde cuenta');
        Response::json(['ok' => true, 'mensaje' => 'Clave actualizada con éxito.']);
    }

    public function recover(): void
    {
        $body = Response::getBody();
        $correo = trim(strtolower($body['correo'] ?? ''));
        $tipo   = $body['tipo'] ?? 'clave'; // 'clave' o 'usuario'

        if (!Validator::validEmail($correo)) {
            Response::error('Ingresa un correo electrónico válido.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, usuario, correo FROM usuarios WHERE correo = :c LIMIT 1");
        $stmt->execute(['c' => $correo]);
        $user = $stmt->fetch();

        $debugToken = null;
        $usuarioRecordado = null;

        if ($user) {
            if ($tipo === 'usuario') {
                AuthMiddleware::logBitacora($user['usuario'], 'Pidió recordar usuario');
                $usuarioRecordado = $user['usuario'];
            } else {
                $token = bin2hex(random_bytes(24));
                $expira = date('Y-m-d H:i:s', time() + 1800); // 30 min
                $ins = $pdo->prepare("INSERT INTO recuperacion_tokens (usuario_id, token, expira_en) VALUES (:uid, :t, :e)");
                $ins->execute(['uid' => $user['id'], 't' => $token, 'e' => $expira]);

                AuthMiddleware::logBitacora($user['usuario'], 'Pidió restablecer clave');
                $debugToken = $token; // Útil en entorno local sin servidor SMTP
            }
        }

        Response::json([
            'ok'                => true,
            'mensaje'           => $tipo === 'usuario'
                ? 'Si el correo está registrado, enviamos tu nombre de usuario.'
                : 'Si el correo está registrado, te enviamos las instrucciones para restablecer tu clave.',
            'debug_token'       => $debugToken,
            'debug_usuario'     => $usuarioRecordado
        ]);
    }

    public function resetPassword(): void
    {
        $body = Response::getBody();
        $token  = trim($body['token'] ?? '');
        $nueva  = $body['clave_nueva'] ?? '';
        $repite = $body['clave_repite'] ?? '';

        if ($token === '') {
            Response::error('Token de recuperación inválido o ausente.');
        }
        if (!Validator::validPassword($nueva)) {
            Response::error('Mínimo 10 caracteres con mayúsculas, minúsculas y números.');
        }
        if ($nueva !== $repite) {
            Response::error('Las claves no coinciden.');
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("
            SELECT rt.id AS token_id, rt.usuario_id, rt.expira_en, rt.usado, u.usuario
            FROM recuperacion_tokens rt
            INNER JOIN usuarios u ON u.id = rt.usuario_id
            WHERE rt.token = :t LIMIT 1
        ");
        $stmt->execute(['t' => $token]);
        $row = $stmt->fetch();

        if (!$row || $row['usado'] || strtotime($row['expira_en']) < time()) {
            Response::error('El enlace venció o ya fue utilizado. Solicita uno nuevo.');
        }

        $hash = password_hash($nueva, PASSWORD_BCRYPT);
        $pdo->prepare("UPDATE usuarios SET clave_hash = :h WHERE id = :uid")->execute(['h' => $hash, 'uid' => $row['usuario_id']]);
        $pdo->prepare("UPDATE recuperacion_tokens SET usado = 1 WHERE id = :tid")->execute(['tid' => $row['token_id']]);

        AuthMiddleware::logBitacora($row['usuario'], 'Clave restablecida');
        Response::json(['ok' => true, 'mensaje' => 'Tu nueva clave ha sido guardada. Ya puedes ingresar.']);
    }
}