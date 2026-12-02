<?php

// Mengirim data array PHP sebagai teks JSON ke frontend, lalu menghentikan skrip
function sendJsonResponse($data, $statusCode = 200)
{
    http_response_code($statusCode); // Atur kode status HTTP (200 = OK, 201 = Created, dll.)
    header('Content-Type: application/json; charset=utf-8'); // Beri tahu browser isinya JSON
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// Jalan pintas untuk mengirim pesan error dengan format seragam {"error": "..."}
function sendErrorResponse($message, $statusCode = 400)
{
    sendJsonResponse(['error' => $message], $statusCode);
}
