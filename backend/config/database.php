<?php

// Mematikan error otomatis mysqli agar bisa kita cek manual memakai if (!$conn)
mysqli_report(MYSQLI_REPORT_OFF);

// Fungsi untuk membuka koneksi ke database MySQL (hanya dibuka 1 kali per request)
function getDatabaseConnection()
{
    // static agar koneksi disimpan sementara dan tidak membuka koneksi berulang kali
    static $conn = null;

    if ($conn !== null) {
        return $conn;
    }

    // Pakai database.local.php jika ada; kalau tidak ada, pakai database.example.php
    $configPath = __DIR__ . '/database.local.php';
    if (!file_exists($configPath)) {
        $configPath = __DIR__ . '/database.example.php';
    }

    // Ambil isi array konfigurasi (host, username, password, database, port)
    $config = require $configPath;

    // Hubungkan PHP ke MySQL menggunakan mysqli_connect
    $conn = @mysqli_connect(
        $config['host'],
        $config['username'],
        $config['password'],
        $config['database'],
        $config['port']
    );

    // Jika koneksi gagal, langsung kirim pesan error JSON dan hentikan skrip
    if (!$conn) {
        http_response_code(500);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Koneksi database gagal: ' . mysqli_connect_error()]);
        exit;
    }

    // Atur karakter ke utf8mb4 agar mendukung semua huruf dan emoji
    mysqli_set_charset($conn, 'utf8mb4');
    return $conn;
}
