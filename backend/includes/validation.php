<?php

// Memastikan request menggunakan metode HTTP yang benar (misalnya wajib GET atau wajib POST)
function requireRequestMethod($allowedMethod)
{
    $method = $_SERVER['REQUEST_METHOD'] ?? '';
    if ($method !== $allowedMethod) {
        header('Allow: ' . $allowedMethod);
        sendErrorResponse('Metode HTTP tidak diizinkan.', 405);
    }
}

// Membaca parameter teks dari URL (contoh: ?q=soto) dan mengecek panjang maksimalnya
function readQueryString($name, $maxLength)
{
    if (!isset($_GET[$name])) {
        return null;
    }

    $value = $_GET[$name];
    if (!is_string($value)) {
        sendErrorResponse("Parameter {$name} harus berupa teks.", 422);
    }

    $value = trim($value);
    if ($value === '') {
        return null;
    }

    if (mb_strlen($value, 'UTF-8') > $maxLength) {
        sendErrorResponse("Parameter {$name} maksimal {$maxLength} karakter.", 422);
    }

    return $value;
}

// Membaca parameter angka bulat dari URL (contoh: ?id=1) dan mengecek rentang min–max
function readQueryInt($name, $min, $max)
{
    $value = readQueryString($name, 10);
    if ($value === null) {
        return null;
    }

    // ctype_digit memastikan isinya hanya angka 0-9 (tanpa huruf atau tanda minus)
    if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
        sendErrorResponse("Parameter {$name} harus bilangan bulat {$min}–{$max}.", 422);
    }

    return (int) $value;
}

// Membaca isi kiriman JSON dari frontend (php://input) dan mengubahnya menjadi array PHP
function readJsonBody()
{
    $raw = file_get_contents('php://input');
    if (!$raw || trim($raw) === '') {
        sendErrorResponse('Body JSON wajib diisi.', 400);
    }

    $data = json_decode($raw, true);
    if (!is_array($data)) {
        sendErrorResponse('Body JSON tidak valid.', 400);
    }

    return $data;
}
