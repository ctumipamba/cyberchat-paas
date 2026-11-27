<?php
require_once 'config.php';

if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

$mi_id = $_SESSION['user_id'];
$mensaje_alerta = '';

// 1. Endpoint API: Cargar historial de chat
if (isset($_GET['action']) && $_GET['action'] === 'mensajes' && isset($_GET['contacto_id'])) {
    header('Content-Type: application/json');
    $cid = (int)$_GET['contacto_id'];
    $stmt = $pdo->prepare(
        "SELECT id, remitente_id, destinatario_id, contenido,
                TO_CHAR(enviado_en AT TIME ZONE 'America/Guayaquil', 'HH24:MI') AS hora
         FROM mensajes
         WHERE (remitente_id = ? AND destinatario_id = ?)
            OR (remitente_id = ? AND destinatario_id = ?)
         ORDER BY id ASC LIMIT 100"
    );
    $stmt->execute([$mi_id, $cid, $cid, $mi_id]);
    echo json_encode($stmt->fetchAll());
    exit;
}

// 2. Endpoint API: Enviar mensaje (Supabase Realtime lo transmite por WebSocket)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action']) && $_GET['action'] === 'enviar') {
    header('Content-Type: application/json');
    $data = json_decode(file_get_contents('php://input'), true);
    $dest_id = (int)($data['destinatario_id'] ?? 0);
    $contenido = trim($data['contenido'] ?? '');

    if ($dest_id > 0 && $contenido !== '') {
        $stmt = $pdo->prepare("INSERT INTO mensajes (remitente_id, destinatario_id, contenido) VALUES (?, ?, ?)");
        $stmt->execute([$mi_id, $dest_id, $contenido]);
        echo json_encode(['ok' => true]);
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Datos inválidos']);
    }
    exit;
}

// 3. Acción Formulario: Añadir contacto mediante su código único
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['codigo_contacto'])) {
    $codigo = strtoupper(str_replace('#', '', trim($_POST['codigo_contacto'])));
    $stmt = $pdo->prepare("SELECT id, nombre FROM usuarios WHERE codigo_contacto = ?");
    $stmt->execute([$codigo]);
    $amigo = $stmt->fetch();

    if (!$amigo) {
        $mensaje_alerta = "No se encontró ningún usuario con el código #$codigo.";
    } elseif ($amigo['id'] == $mi_id) {
        $mensaje_alerta = "No puedes agregarte a ti mismo.";
    } else {
        $pdo->prepare("INSERT INTO contactos (usuario_id, contacto_id) VALUES (?, ?) ON CONFLICT DO NOTHING")->execute([$mi_id, $amigo['id']]);
        $pdo->prepare("INSERT INTO contactos (usuario_id, contacto_id) VALUES (?, ?) ON CONFLICT DO NOTHING")->execute([$amigo['id'], $mi_id]);
        $mensaje_alerta = "¡" . $amigo['nombre'] . " añadido a tus contactos!";
    }
}

// Listar contactos del usuario
$stmt = $pdo->prepare(
    "SELECT u.id, u.nombre, u.usuario, u.codigo_contacto
     FROM contactos c
     JOIN usuarios u ON c.contacto_id = u.id
     WHERE c.usuario_id = ?
     ORDER BY u.nombre ASC"
);
$stmt->execute([$mi_id]);
$contactos = $stmt->fetchAll();

$supabase_url = getenv('SUPABASE_URL');
$supabase_key = getenv('SUPABASE_ANON_KEY');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CyberChat Realtime</title>
    <script src="https://cdn.jsdelivr.net/npm/@supabase/supabase-js@2"></script>
    <style>
        :root {
            --bg-dark: #241571;
            --primary: #2435DB;
            --neon: #0AFFFF;
            --ice: #ADFFFF;
        }
        * { box-sizing: border-box; margin: 0; padding: 0; font-family: 'Segoe UI', system-ui, sans-serif; }
        body { background: var(--bg-dark); color: #fff; height: 100vh; display: flex; flex-direction: column; }

        /* Barra Superior con Código Único en la esquina derecha */
        header {
            background: rgba(20, 11, 70, 0.95);
            border-bottom: 1px solid var(--neon);
            padding: 0.85rem 1.5rem;
            display: flex; justify-content: space-between; align-items: center;
        }
        .brand { font-weight: bold; font-size: 1.15rem; color: var(--neon); letter-spacing: 1px; }
        .top-right { display: flex; align-items: center; gap: 1rem; }
        .user-name { color: var(--ice); font-size: 0.95rem; }
        .my-code {
            background: var(--primary);
            border: 1px solid var(--neon);
            color: var(--neon);
            padding: 0.4rem 0.9rem;
            border-radius: 20px;
            font-family: monospace;
            font-weight: bold;
            font-size: 0.95rem;
            cursor: pointer;
            box-shadow: 0 0 10px rgba(10, 255, 255, 0.3);
            transition: 0.2s;
        }
        .my-code:hover { background: var(--neon); color: var(--bg-dark); }
        .logout-btn { color: #ff7b7b; text-decoration: none; font-size: 0.85rem; font-weight: bold; }

        /* Contenedor Principal */
        .layout { display: flex; flex: 1; overflow: hidden; }

        /* Sidebar Izquierdo */
        .sidebar {
            width: 310px;
            background: rgba(28, 17, 94, 0.95);
            border-right: 1px solid rgba(10, 255, 255, 0.3);
            display: flex; flex-direction: column; padding: 1rem;
        }
        .add-box { display: flex; gap: 0.5rem; margin-bottom: 1rem; }
        .add-box input {
            flex: 1; padding: 0.6rem; border-radius: 8px;
            border: 1px solid var(--primary); background: rgba(15, 8, 54, 0.9);
            color: var(--neon); text-transform: uppercase; font-family: monospace; outline: none;
        }
        .add-box input:focus { border-color: var(--neon); }
        .add-box button {
            padding: 0 1rem; background: var(--neon); color: var(--bg-dark);
            border: none; border-radius: 8px; font-weight: bold; font-size: 1.2rem; cursor: pointer;
        }
        .toast {
            background: rgba(36, 53, 219, 0.5); border: 1px solid var(--neon);
            color: var(--ice); padding: 0.5rem; border-radius: 8px;
            font-size: 0.82rem; text-align: center; margin-bottom: 0.8rem;
        }
        .contacts { flex: 1; overflow-y: auto; }
        .contact-card {
            padding: 0.8rem; border-radius: 10px; cursor: pointer;
            margin-bottom: 0.5rem; border: 1px solid transparent; transition: 0.2s;
        }
        .contact-card:hover { background: rgba(36, 53, 219, 0.35); }
        .contact-card.active {
            background: var(--primary);
            border-color: var(--neon);
            box-shadow: 0 0 12px rgba(10, 255, 255, 0.25);
        }
        .c-name { font-weight: bold; font-size: 0.95rem; color: #fff; }
        .c-meta { font-size: 0.8rem; color: var(--ice); margin-top: 2px; }

        /* Área de Chat */
        .chat-panel {
            flex: 1; display: flex; flex-direction: column;
            background: radial-gradient(circle at center, #291a82 0%, #241571 100%);
        }
        .chat-top {
            padding: 1rem 1.5rem; background: rgba(20, 11, 70, 0.7);
            border-bottom: 1px solid rgba(10, 255, 255, 0.25);
            font-weight: bold; color: var(--neon);
        }
        .messages-feed {
            flex: 1; padding: 1.2rem; overflow-y: auto;
            display: flex; flex-direction: column; gap: 0.7rem;
        }
        .bubble {
            max-width: 70%; padding: 0.7rem 1rem; border-radius: 14px;
            font-size: 0.95rem; line-height: 1.4; position: relative;
        }
        .bubble.mine {
            align-self: flex-end;
            background: var(--primary);
            border: 1px solid var(--neon);
            color: #fff;
            border-bottom-right-radius: 2px;
        }
        .bubble.theirs {
            align-self: flex-start;
            background: rgba(15, 8, 54, 0.85);
            border: 1px solid rgba(173, 255, 255, 0.3);
            color: var(--ice);
            border-bottom-left-radius: 2px;
        }
        .time { display: block; font-size: 0.7rem; opacity: 0.75; margin-top: 0.3rem; text-align: right; }

        .input-bar {
            padding: 1rem; background: rgba(20, 11, 70, 0.9);
            border-top: 1px solid rgba(10, 255, 255, 0.25);
            display: flex; gap: 0.7rem;
        }
        .input-bar input {
            flex: 1; padding: 0.8rem 1rem; border-radius: 10px;
            border: 1px solid var(--primary); background: rgba(15, 8, 54, 0.9);
            color: #fff; outline: none;
        }
        .input-bar input:focus { border-color: var(--neon); }
        .input-bar button {
            padding: 0 1.4rem; background: var(--neon); color: var(--bg-dark);
            border: none; border-radius: 10px; font-weight: bold; cursor: pointer;
        }
        .input-bar button:hover { background: var(--ice); }
    </style>
</head>
<body>

<header>
    <div class="brand">CYBERCHAT // REALTIME</div>
    <div class="top-right">
        <span class="user-name"><?= htmlspecialchars($_SESSION['nombre']) ?></span>
        <div class="my-code" onclick="copiarMiCodigo()" title="Clic para copiar tu código">
            Tu código: #<?= htmlspecialchars($_SESSION['codigo_contacto']) ?>
        </div>
        <a href="chat.php?logout=1" class="logout-btn">Salir</a>
    </div>
</header>

<div class="layout">
    <aside class="sidebar">
        <?php if ($mensaje_alerta): ?>
            <div class="toast"><?= htmlspecialchars($mensaje_alerta) ?></div>
        <?php endif; ?>

        <form class="add-box" method="POST">
            <input type="text" name="codigo_contacto" placeholder="Código (ej. A7X-92B)" required>
            <button type="submit" title="Añadir contacto">+</button>
        </form>

        <div class="contacts">
            <?php if (empty($contactos)): ?>
                <p style="color: var(--ice); opacity: 0.7; font-size: 0.85rem; text-align: center; margin-top: 2rem;">
                    Sin contactos aún.<br>Comparte tu código de arriba o añade uno aquí.
                </p>
            <?php else: ?>
                <?php foreach ($contactos as $c): ?>
                    <div class="contact-card" id="contacto-<?= $c['id'] ?>" onclick="abrirChat(<?= $c['id'] ?>, '<?= htmlspecialchars($c['nombre'], ENT_QUOTES) ?>')">
                        <div class="c-name"><?= htmlspecialchars($c['nombre']) ?></div>
                        <div class="c-meta">@<?= htmlspecialchars($c['usuario']) ?> · #<?= htmlspecialchars($c['codigo_contacto']) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </aside>

    <main class="chat-panel">
        <div class="chat-top" id="chatHeader">Selecciona un contacto para iniciar</div>
        <div class="messages-feed" id="feed"></div>
        <form class="input-bar" id="formMensaje" style="display:none;" onsubmit="enviarMensaje(event)">
            <input type="text" id="textoMensaje" placeholder="Escribe un mensaje en tiempo real..." autocomplete="off" required>
            <button type="submit">Enviar</button>
        </form>
    </main>
</div>

<script>
    const MI_ID = <?= (int)$mi_id ?>;
    let contactoActivo = null;

    // Cliente Supabase Realtime (WebSockets)
    const sb = window.supabase.createClient("<?= htmlspecialchars($supabase_url) ?>", "<?= htmlspecialchars($supabase_key) ?>");

    sb.channel('chat-realtime')
      .on('postgres_changes', { event: 'INSERT', schema: 'public', table: 'mensajes' }, (payload) => {
          const m = payload.new;
          const esEstaSala =
              (m.remitente_id === MI_ID && m.destinatario_id === contactoActivo) ||
              (m.remitente_id === contactoActivo && m.destinatario_id === MI_ID);

          if (esEstaSala) {
              const hora = new Date(m.enviado_en).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
              pintarBurbuja(m.remitente_id === MI_ID, m.contenido, hora);
          }
      })
      .subscribe();

    function copiarMiCodigo() {
        navigator.clipboard.writeText("<?= htmlspecialchars($_SESSION['codigo_contacto']) ?>");
        alert("Código #<?= htmlspecialchars($_SESSION['codigo_contacto']) ?> copiado al portapapeles");
    }

    async function abrirChat(id, nombre) {
        contactoActivo = id;
        document.querySelectorAll('.contact-card').forEach(el => el.classList.remove('active'));
        document.getElementById('contacto-' + id).classList.add('active');
        document.getElementById('chatHeader').innerText = "Chat con " + nombre;
        document.getElementById('formMensaje').style.display = "flex";

        const feed = document.getElementById('feed');
        feed.innerHTML = "<p style='color:var(--ice); text-align:center;'>Cargando historial...</p>";

        const res = await fetch(`chat.php?action=mensajes&contacto_id=${id}`);
        const mensajes = await res.json();
        feed.innerHTML = "";
        mensajes.forEach(m => pintarBurbuja(m.remitente_id == MI_ID, m.contenido, m.hora));
    }

    function pintarBurbuja(esMio, texto, hora) {
        const feed = document.getElementById('feed');
        const div = document.createElement('div');
        div.className = 'bubble ' + (esMio ? 'mine' : 'theirs');
        div.innerHTML = `${escaparHtml(texto)}<span class="time">${hora}</span>`;
        feed.appendChild(div);
        feed.scrollTop = feed.scrollHeight;
    }

    async function enviarMensaje(e) {
        e.preventDefault();
        const input = document.getElementById('textoMensaje');
        const texto = input.value.trim();
        if (!texto || !contactoActivo) return;

        input.value = "";
        await fetch('chat.php?action=enviar', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ destinatario_id: contactoActivo, contenido: texto })
        });
    }

    function escaparHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }
</script>

</body>
</html>