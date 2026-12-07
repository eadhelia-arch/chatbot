<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }

require_once __DIR__ . '/funcs.php';
$cfg = require __DIR__ . '/config.php';
date_default_timezone_set($cfg['timezone']);

$out = ['timestamp' => date('Y-m-d H:i:s'), 'message' => 'Undefined', 'input' => null, 'response' => null, 'source' => null];
$method = $_SERVER['REQUEST_METHOD'];
$p = $method === 'POST' ? $_POST : $_GET;

if (!in_array($method, ['GET', 'POST'], true)) {
    http_response_code(405);
    $out['message'] = 'Method not allowed. Use GET or POST.';
} elseif (!isset($p['key'], $p['input']) || !is_string($p['key']) || !is_string($p['input'])) {
    http_response_code(400);
    $out['message'] = "Missing required parameters: 'key' and 'input'.";
} elseif (!hash_equals($cfg['api_key'], $p['key'])) {
    http_response_code(401);
    $out['message'] = 'API Key is not valid.';
} elseif (trim($p['input']) === '' || mb_strlen($p['input']) > 500) {
    http_response_code(400);
    $out['message'] = 'Input must be 1-500 characters.';
} else {
    $qna = load_data($cfg['data_file']);
    if ($qna === false) {
        http_response_code(500);
        $out['message'] = 'Failed to load knowledge base.';
    } else {
        $sid = (isset($p['sid']) && is_string($p['sid']) && preg_match('/^[A-Za-z0-9_-]{8,64}$/', $p['sid'])) ? $p['sid'] : null;
        $state = $sid ? load_state($sid) : [];
        $r = get_reply($p['input'], $qna, $state, $cfg);
        if ($sid) save_state($sid, $state);
        $out['message'] = 'OK';
        $out['input'] = $p['input'];
        $out['response'] = $r['response'];
        $out['source'] = $r['source'];
    }
}

header('Content-Type: application/json; charset=utf-8');
echo json_encode($out, JSON_UNESCAPED_UNICODE);
