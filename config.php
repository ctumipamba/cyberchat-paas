<?php
ob_start();

ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Lax');
if (getenv('APP_ENV') === 'production') {
    ini_set('session.cookie_secure', 1);
}
session_start();

// Conexión a Supabase mediante Session Pooler (IPv4)
$db_url = getenv('DATABASE_URL');
if ($db_url) {
    $parts = parse_url($db_url);
    $host = $parts['host'];
    $port = $parts['port'] ?? 5432;
    $user = $parts['user'];
    $pass = $parts['pass'];
    $dbname = ltrim($parts['path'], '/');
    $dsn = "pgsql:host=$host;port=$port;dbname=$dbname;sslmode=require";
} else {
    // Alternativa si prefieres variables separadas
    $dsn = "pgsql:host=" . getenv('DB_HOST') . ";port=" . (getenv('DB_PORT') ?: '5432') . ";dbname=" . (getenv('DB_NAME') ?: 'postgres') . ";sslmode=require";
    $user = getenv('DB_USER');
    $pass = getenv('DB_PASS');
}

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (PDOException $e) {
    die("Error de conexión a la base de datos: " . $e->getMessage());
}

// ==========================================
// FUNCIONES TOTP NATIVAS (Microsoft/Google Auth)
// ==========================================
function generarSecretoBase32($longitud = 16) {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secreto = '';
    for ($i = 0; $i < $longitud; $i++) {
        $secreto .= $chars[random_int(0, 31)];
    }
    return $secreto;
}

function base32Decode($secret) {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $secret = strtoupper($secret);
    $buffer = 0;
    $bitsLeft = 0;
    $result = '';
    for ($i = 0; $i < strlen($secret); $i++) {
        $val = strpos($chars, $secret[$i]);
        if ($val === false) continue;
        $buffer = ($buffer << 5) | $val;
        $bitsLeft += 5;
        if ($bitsLeft >= 8) {
            $bitsLeft -= 8;
            $result .= chr(($buffer >> $bitsLeft) & 0xFF);
        }
    }
    return $result;
}

function verificarTOTP($secret, $code, $window = 1) {
    if (!preg_match('/^\d{6}$/', $code)) return false;
    $key = base32Decode($secret);
    $timeSlice = floor(time() / 30);

    for ($i = -$window; $i <= $window; $i++) {
        $time = pack('N*', 0) . pack('N*', $timeSlice + $i);
        $hm = hash_hmac('sha1', $time, $key, true);
        $offset = ord(substr($hm, -1)) & 0x0F;
        $hashpart = substr($hm, $offset, 4);
        $value = unpack('N', $hashpart)[1] & 0x7FFFFFFF;
        $modulo = str_pad($value % 1000000, 6, '0', STR_PAD_LEFT);
        if (hash_equals($modulo, $code)) {
            return true;
        }
    }
    return false;
}

function generarCodigoContacto() {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $p1 = ''; $p2 = '';
    for ($i = 0; $i < 3; $i++) {
        $p1 .= $chars[random_int(0, strlen($chars) - 1)];
        $p2 .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return "$p1-$p2";
}