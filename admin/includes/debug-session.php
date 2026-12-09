<?php
session_start();
header('Content-Type: application/json');

echo json_encode([
    'session_status' => session_status(),
    'session_id' => session_id(),
    'session_data' => $_SESSION,
    'session_name' => session_name()
]);
?>