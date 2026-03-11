<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET');
header('Access-Control-Allow-Headers: Content-Type');

define('VEHICLES_FILE', __DIR__ . '/data/vehicles.json');
define('CONFIG_FILE',   __DIR__ . '/data/config.json');
define('UPLOADS_DIR',   __DIR__ . '/uploads/');

function readJSON($file) {
    if (!file_exists($file)) return [];
    $content = file_get_contents($file);
    return json_decode($content, true) ?: [];
}

function writeJSON($file, $data) {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function respond($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function verifyUser($userId, $hash) {
    $cfg = readJSON(CONFIG_FILE);
    foreach ($cfg['users'] as $u) {
        if ($u['id'] == $userId && $u['hash'] === $hash) return true;
    }
    return false;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// ── GET VEHICLES ──
if ($action === 'get_vehicles') {
    $v = readJSON(VEHICLES_FILE);
    respond(['ok' => true, 'vehicles' => $v]);
}

// ── GET CONFIG (public: whatsapp only) ──
if ($action === 'get_config') {
    $cfg = readJSON(CONFIG_FILE);
    respond(['ok' => true, 'whats' => $cfg['whats'] ?? '']);
}

// ── LOGIN ──
if ($action === 'login') {
    $body = json_decode(file_get_contents('php://input'), true);
    $userId = intval($body['userId'] ?? 0);
    $hash   = $body['hash'] ?? '';
    if (verifyUser($userId, $hash)) {
        respond(['ok' => true]);
    } else {
        respond(['ok' => false, 'error' => 'Usuário ou senha incorretos.'], 401);
    }
}

// ── ADD VEHICLE ──
if ($action === 'add_vehicle') {
    $userId = intval($_POST['userId'] ?? 0);
    $hash   = $_POST['hash'] ?? '';
    if (!verifyUser($userId, $hash)) respond(['ok' => false, 'error' => 'Não autorizado.'], 401);

    $marca  = trim($_POST['marca']  ?? '');
    $modelo = trim($_POST['modelo'] ?? '');
    if (!$marca || !$modelo) respond(['ok' => false, 'error' => 'Marca e Modelo são obrigatórios.']);

    // Handle photo uploads
    $fotos = [];
    if (!empty($_FILES['fotos'])) {
        $files = $_FILES['fotos'];
        // Normalize to array
        if (!is_array($files['name'])) {
            $files['name']     = [$files['name']];
            $files['tmp_name'] = [$files['tmp_name']];
            $files['type']     = [$files['type']];
            $files['error']    = [$files['error']];
        }
        foreach ($files['name'] as $i => $name) {
            if ($files['error'][$i] !== UPLOAD_ERR_OK) continue;
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            if (!in_array($ext, ['jpg','jpeg','png','webp'])) continue;
            $fname = uniqid('moto_', true) . '.' . $ext;
            $dest  = UPLOADS_DIR . $fname;
            if (move_uploaded_file($files['tmp_name'][$i], $dest)) {
                $fotos[] = 'uploads/' . $fname;
            }
        }
    }

    $vehicles = readJSON(VEHICLES_FILE);
    $vehicle  = [
        'id'      => time() * 1000 + rand(0, 999),
        'condicao'=> $_POST['condicao'] ?? 'usado',
        'marca'   => $marca,
        'modelo'  => $modelo,
        'ano'     => trim($_POST['ano']   ?? ''),
        'km'      => trim($_POST['km']    ?? ''),
        'cor'     => trim($_POST['cor']   ?? ''),
        'motor'   => trim($_POST['motor'] ?? ''),
        'preco'   => preg_replace('/\D/', '', $_POST['preco'] ?? ''),
        'whats'   => trim($_POST['whats'] ?? ''),
        'fotos'   => $fotos,
        'desc'    => trim($_POST['desc']  ?? ''),
    ];
    array_unshift($vehicles, $vehicle);
    writeJSON(VEHICLES_FILE, $vehicles);
    respond(['ok' => true, 'vehicle' => $vehicle]);
}

// ── DELETE VEHICLE ──
if ($action === 'delete_vehicle') {
    $body   = json_decode(file_get_contents('php://input'), true);
    $userId = intval($body['userId'] ?? 0);
    $hash   = $body['hash'] ?? '';
    $id     = $body['id'] ?? 0;
    if (!verifyUser($userId, $hash)) respond(['ok' => false, 'error' => 'Não autorizado.'], 401);

    $vehicles = readJSON(VEHICLES_FILE);
    // Delete associated photos
    foreach ($vehicles as $v) {
        if ($v['id'] == $id) {
            foreach ($v['fotos'] as $foto) {
                $path = __DIR__ . '/' . $foto;
                if (file_exists($path)) unlink($path);
            }
        }
    }
    $vehicles = array_values(array_filter($vehicles, fn($v) => $v['id'] != $id));
    writeJSON(VEHICLES_FILE, $vehicles);
    respond(['ok' => true]);
}

// ── SAVE CONFIG (whatsapp) ──
if ($action === 'save_config') {
    $body   = json_decode(file_get_contents('php://input'), true);
    $userId = intval($body['userId'] ?? 0);
    $hash   = $body['hash'] ?? '';
    if (!verifyUser($userId, $hash)) respond(['ok' => false, 'error' => 'Não autorizado.'], 401);

    $cfg = readJSON(CONFIG_FILE);
    $cfg['whats'] = trim($body['whats'] ?? '');
    writeJSON(CONFIG_FILE, $cfg);
    respond(['ok' => true]);
}

// ── CHANGE PASSWORD ──
if ($action === 'change_password') {
    $body      = json_decode(file_get_contents('php://input'), true);
    $userId    = intval($body['userId'] ?? 0);
    $hash      = $body['hash'] ?? '';
    $targetId  = intval($body['targetId'] ?? 0);
    $newHash   = $body['newHash'] ?? '';
    if (!verifyUser($userId, $hash)) respond(['ok' => false, 'error' => 'Não autorizado.'], 401);
    if (strlen($newHash) !== 64) respond(['ok' => false, 'error' => 'Hash inválido.']);

    $cfg = readJSON(CONFIG_FILE);
    foreach ($cfg['users'] as &$u) {
        if ($u['id'] === $targetId) { $u['hash'] = $newHash; break; }
    }
    writeJSON(CONFIG_FILE, $cfg);
    respond(['ok' => true]);
}

respond(['ok' => false, 'error' => 'Ação desconhecida.'], 400);
