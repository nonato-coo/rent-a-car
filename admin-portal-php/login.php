<?php
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/src/ApiClient.php';
require_once __DIR__ . '/src/Auth.php';
require_once __DIR__ . '/src/Helpers.php';

if (Auth::estaAutenticado()) {
    header('Location: /index.php');
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $res = ApiClient::post('/login', [
        'email'    => $email,
        'password' => $password,
    ]);

    if ($res['ok'] && is_array($res['data'])) {
        $usuario = $res['data']['usuario'] ?? $res['data'];
        $rol = strtolower(trim((string)($usuario['rol'] ?? '')));

        if ($rol === 'admin') {
            Auth::iniciarSesion($usuario);
            header('Location: /index.php');
            exit;
        } else {
            $error = 'Acceso denegado: este portal es exclusivo para administradores.';
        }
    } else {
        $error = extraerErrorApi($res['data'], 'Credenciales incorrectas.');
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Admin — Rent a Car</title>
    <style>
        body { font-family: Arial, sans-serif; background: #f1f5f9; display: flex; justify-content: center; align-items: center; min-height: 100vh; margin: 0; }
        .login-card { background: #fff; padding: 2rem; border-radius: 8px; box-shadow: 0 4px 12px rgba(0,0,0,0.1); width: 100%; max-width: 380px; }
        h2 { margin-top: 0; color: #0f172a; }
        label { display: block; font-weight: bold; margin-top: 1rem; margin-bottom: 0.3rem; color: #334155; }
        input { width: 100%; padding: 0.65rem; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; }
        button { width: 100%; padding: 0.75rem; background: #2563eb; color: #fff; border: none; border-radius: 4px; font-size: 1rem; font-weight: bold; margin-top: 1.5rem; cursor: pointer; }
        button:hover { background: #1d4ed8; }
        .alert-err { background: #fee2e2; color: #b91c1c; padding: 0.75rem; border-radius: 4px; margin-bottom: 1rem; font-size: 0.9rem; }
    </style>
</head>
<body>
    <div class="login-card">
        <h2>Rent a Car — Admin</h2>
        <?php if ($error !== ''): ?>
            <div class="alert-err"><?= e($error) ?></div>
        <?php endif; ?>
        <form method="POST" action="/login.php">
            <label>Correo electrónico</label>
            <input type="email" name="email" value="<?= e($email) ?>" placeholder="ana@rentacar.com" required>

            <label>Contraseña</label>
            <input type="password" name="password" required>

            <button type="submit">Entrar</button>
        </form>
    </div>
</body>
</html>
