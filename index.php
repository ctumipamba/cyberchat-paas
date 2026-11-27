<?php
require_once 'config.php';

if (isset($_SESSION['user_id'])) {
    header('Location: chat.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $accion = $_POST['accion'] ?? '';

    if ($accion === 'login') {
        $usuario = strtolower(trim($_POST['usuario'] ?? ''));
        $codigo = trim($_POST['codigo'] ?? '');

        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE usuario = ?");
        $stmt->execute([$usuario]);
        $user = $stmt->fetch();

        if ($user && verificarTOTP($user['totp_secret'], $codigo)) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['nombre'] = $user['nombre'];
            $_SESSION['usuario'] = $user['usuario'];
            $_SESSION['codigo_contacto'] = $user['codigo_contacto'];
            header('Location: chat.php');
            exit;
        } else {
            $error = 'Usuario o código de 6 dígitos incorrecto.';
        }
    }

    if ($accion === 'registro') {
        $nombre = trim($_POST['nombre'] ?? '');
        $usuario = strtolower(trim($_POST['usuario'] ?? ''));

        if ($nombre === '' || $usuario === '') {
            $error = 'Completa tu nombre y usuario.';
        } else {
            $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE usuario = ?");
            $stmt->execute([$usuario]);
            if ($stmt->fetch()) {
                $error = 'Ese nombre de usuario ya está registrado.';
            } else {
                $_SESSION['reg_nombre'] = $nombre;
                $_SESSION['reg_usuario'] = $usuario;
                $_SESSION['reg_secret'] = generarSecretoBase32();
                header('Location: vincular_qr.php');
                exit;
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberChat PaaS - Acceso</title>
    <style>
        :root {
            --bg-dark: #241571;
            --primary: #2435DB;
            --neon: #0AFFFF;
            --ice: #ADFFFF;
        }
        * { box-sizing: border-box; font-family: 'Segoe UI', system-ui, sans-serif; }
        body {
            margin: 0; min-height: 100vh;
            background: radial-gradient(circle at top right, #2435DB 0%, #241571 65%);
            color: #ffffff;
            display: flex; flex-direction: column; justify-content: center; align-items: center; padding: 1.5rem;
        }
        h1 { color: var(--neon); text-shadow: 0 0 12px rgba(10, 255, 255, 0.45); margin-bottom: 1.5rem; letter-spacing: 1px; }
        .grid { display: flex; gap: 1.5rem; flex-wrap: wrap; justify-content: center; max-width: 820px; width: 100%; }
        .card {
            background: rgba(36, 21, 113, 0.85);
            border: 1px solid rgba(10, 255, 255, 0.35);
            box-shadow: 0 12px 30px rgba(0, 0, 0, 0.45);
            border-radius: 16px; padding: 2rem; width: 100%; max-width: 370px;
            backdrop-filter: blur(8px);
        }
        .card h2 { margin-top: 0; color: var(--neon); font-size: 1.3rem; }
        .card p { color: var(--ice); font-size: 0.88rem; margin-bottom: 1.3rem; }
        label { display: block; font-size: 0.85rem; color: var(--ice); margin-bottom: 0.35rem; }
        input {
            width: 100%; padding: 0.75rem; margin-bottom: 1rem; border-radius: 10px;
            border: 1px solid var(--primary); background: rgba(16, 10, 56, 0.8);
            color: #fff; outline: none; transition: 0.2s;
        }
        input:focus { border-color: var(--neon); box-shadow: 0 0 8px rgba(10, 255, 255, 0.4); }
        .otp { text-align: center; font-size: 1.4rem; letter-spacing: 6px; font-weight: bold; color: var(--neon); }
        button {
            width: 100%; padding: 0.85rem; border: none; border-radius: 10px;
            font-weight: bold; font-size: 0.95rem; cursor: pointer; transition: 0.2s;
        }
        .btn-primary { background: var(--primary); color: #fff; border: 1px solid var(--neon); }
        .btn-primary:hover { background: var(--neon); color: var(--bg-dark); }
        .btn-neon { background: var(--neon); color: var(--bg-dark); }
        .btn-neon:hover { background: var(--ice); }
        .alert {
            background: rgba(220, 38, 38, 0.25); border: 1px solid #f87171;
            color: #fecaca; padding: 0.8rem 1.2rem; border-radius: 10px;
            margin-bottom: 1.2rem; max-width: 760px; width: 100%; text-align: center;
        }
    </style>
</head>
<body>

    <h1>CYBERCHAT // PAAS</h1>

    <?php if ($error): ?>
        <div class="alert"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="grid">
        <!-- Iniciar Sesión -->
        <div class="card">
            <h2>Iniciar Sesión</h2>
            <p>Ingresa tu usuario y el código de 6 dígitos de Microsoft Authenticator.</p>
            <form method="POST">
                <input type="hidden" name="accion" value="login">
                <label>Usuario</label>
                <input type="text" name="usuario" placeholder="Ej. paultumi" required>

                <label>Código Authenticator</label>
                <input class="otp" type="text" name="codigo" maxlength="6" pattern="\d{6}" placeholder="000000" required>

                <button type="submit" class="btn-primary">Ingresar al Chat</button>
            </form>
        </div>

        <!-- Crear Cuenta -->
        <div class="card">
            <h2>Crear Cuenta Nueva</h2>
            <p>Registra tu nombre y usuario para generar tu código QR de acceso.</p>
            <form method="POST">
                <input type="hidden" name="accion" value="registro">
                <label>Tu Nombre</label>
                <input type="text" name="nombre" placeholder="Ej. Paul Tumipamba" required>

                <label>Elige un Usuario</label>
                <input type="text" name="usuario" placeholder="Ej. paultumi" required>

                <button type="submit" class="btn-neon">Generar QR de Vinculación</button>
            </form>
        </div>
    </div>

</body>
</html>
