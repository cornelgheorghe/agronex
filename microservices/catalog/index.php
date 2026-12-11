<?php
header('Content-Type: application/json; charset=utf-8');
$data = require __DIR__.'/data.php';
$key=trim(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),'/');
if (!isset($data[$key])) { http_response_code(404); echo '{}'; return; }
echo json_encode($data[$key], JSON_UNESCAPED_UNICODE);
