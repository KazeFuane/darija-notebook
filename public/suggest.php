<?php
require __DIR__ . '/../suggestions.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$query = is_string($_GET['q'] ?? null) ? $_GET['q'] : '';
echo json_encode(suggestions($query, localEditor() && isset($_GET['flagged'])), JSON_UNESCAPED_UNICODE);
