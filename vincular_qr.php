<?php
require_once 'config.php';

if (!isset($_SESSION['reg_secret'], $_SESSION['reg_usuario'], $_SESSION['reg_nombre'])) {
    header('Location: index.php');
    exit;
}

$nombre = $_SESSION['reg_nombre'];
$usuario = $_SESSION['reg_usuario'];
$secret = $_SESSION['reg_secret'];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codigo = trim($_POST['codigo'] ?? '');

    if (verificarTOTP($secret, $codigo)) {
        // Generar código único de contacto
        do {
            $codigoContacto = generarCodigoContacto();
            $stmt = $pdo->prepare("SELECT id FROM usuarios WHERE codigo_contacto = ?");
            $stmt->execute([$codigoContacto]);
        } while ($stmt->fetch());

        $stmt = $pdo->prepare(
            "INSERT INTO usuarios (nombre, usuario, totp_secret, codigo_contacto, verificado)
             VALUES (?, ?, ?, ?, TRUE) RETURNING id"
        );
        $stmt->execute([$nombre, $usuario, $secret, $codigoContacto]);
        $nuevoId = $stmt->fetchColumn();

        session_regenerate_id(true);
        unset($_SESSION['reg_nombre'], $_SESSION['reg_usuario'], $_SESSION['reg_secret']);
        $_SESSION['user_id'] = $nuevoId;
        $_SESSION['nombre'] = $nombre;
        $_SESSION['usuario'] = $usuario;
        $_SESSION['codigo_contacto'] = $codigoContacto;

        header('Location: chat.php');
        exit;
    } else {
        $error = 'Código incorrecto. Escanea el QR e ingresa los 6 dígitos actuales.';
    }
}

$otpUri = "otpauth://totp/CyberChat:" . rawurlencode($usuario) . "?secret=" . $secret . "&issuer=CyberChat";
$qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=190x190&data=" . urlencode($otpUri);
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vincular Microsoft Authenticator</title>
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
            background: radial-gradient(circle at top left, #2435DB 0%, #241571 70%);
            color: #fff; display: flex; justify-content: center; align-items: center; padding: 1rem;
        }
        .card {
            background: rgba(36, 21, 113, 0.9);
            border: 1px solid var(--neon);
            border-radius: 16px; padding: 2rem; max-width: 390px; width: 100%; text-align: center;
            box-shadow: 0 0 25px rgba(10, 255, 255, 0.2);
        }
        h2 { color: var(--neon); margin-top: 0; }
        p { color: var(--ice); font-size: 0.9rem; }
        .qr-frame {
            background: #fff; padding: 12px; border-radius: 12px; display: inline-block;
            margin: 0.8rem 0; border: 3px solid var(--neon);
        }
        .secret-key {
            display: inline-block; background: rgba(16, 10, 56, 0.9);
            color: var(--neon); font-family: monospace; padding: 0.4rem 0.8rem;
            border-radius: 8px; font-size: 0.85rem; margin-bottom: 1.2rem;
            border: 1px solid var(--primary);
        }
        input {
            width: 100%; padding: 0.75rem; margin-bottom: 1rem; border-radius: 10px;
            border: 1px solid var(--neon); background: rgba(16, 10, 56, 0.9);
            color: var(--neon); text-align: center; font-size: 1.5rem; letter-spacing: 6px; font-weight: bold;
        }
        button {
            width: 100%; padding: 0.85rem; background: var(--neon); color: var(--bg-dark);
            border: none; border-radius: 10px; font-weight: bold; font-size: 1rem; cursor: pointer;
        }
        button:hover { background: var(--ice); }
        .error { background: rgba(220, 38, 38, 0.3); border: 1px solid #f87171; color: #fecaca; padding: 0.6rem; border-radius: 8px; margin-bottom: 1rem; font-size: 0.85rem; }
        a { display: inline-block; margin-top: 1rem; color: var(--ice); font-size: 0.85rem; text-decoration: none; }
    </style>
</head>
<body>
<div class="card">
    <h2>Vincular Authenticator</h2>
    <p>Abre <strong>Microsoft Authenticator</strong> y escanea este código QR para tu usuario <strong>@<?= htmlspecialchars($usuario) ?></strong>:</p>

    <?php if ($error): ?>
        <div class="error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <div class="qr-frame">
        <img src="<?= $qrUrl ?>" alt="QR Code">
    </div>
    <br>
    <span class="secret-key">Clave manual: <?= htmlspecialchars($secret) ?></span>

    <form method="POST">
        <input type="text" name="codigo" maxlength="6" pattern="\d{6}" placeholder="000000" required autofocus>
        <button type="submit">Confirmar y Entrar</button>
    </form>
    <a href="index.php">← Cancelar y volver</a>
</div>
</body>
</html>