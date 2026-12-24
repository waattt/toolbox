<?php

require_once('../../vendor/autoload.php');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    return;
}

$app = new \Villermen\Toolbox\Work\WorkApp();

// Not using the Authorization header because Apache doesn't always pass it to PHP.
$profile = $app->getProfileByMcpToken($_SERVER['HTTP_X_TOOLBOX_TOKEN'] ?? '');
if (!$profile) {
    http_response_code(401);
    return;
}

$request = json_decode(file_get_contents('php://input'), true);
if (!is_array($request)) {
    http_response_code(400);
    return;
}

// Notifications don't have an ID and don't get a response.
if (!isset($request['id'])) {
    http_response_code(202);
    return;
}

$server = new \Villermen\Toolbox\Work\McpServer($app, $profile);
header('Content-Type: application/json');
echo json_encode(['jsonrpc' => '2.0', 'id' => $request['id'], ...$server->handleRequest($request)]);
