<?php

// Memuat helper & koneksi database
require_once __DIR__ . '/../../includes/bootstrap.php';

// Wajib login sebagai admin dan hanya menerima metode GET
requireAdmin();
requireRequestMethod('GET');

$conn = getDatabaseConnection();

// Hitung masing-masing angka statistik untuk dasbor admin
$resTotal = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM recipes');
$resPub   = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM recipes WHERE is_published = 1');
$resHid   = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM recipes WHERE is_published = 0');
$resUsers = mysqli_query($conn, 'SELECT COUNT(*) AS total FROM users');

if (!$resTotal || !$resPub || !$resHid || !$resUsers) {
    sendErrorResponse('Gagal mengambil statistik dasbor.', 500);
}

// Ambil angka hasil hitungan (COUNT) dan ubah ke integer
$stats = [
    'total_recipes'     => (int) mysqli_fetch_assoc($resTotal)['total'],
    'published_recipes' => (int) mysqli_fetch_assoc($resPub)['total'],
    'hidden_recipes'    => (int) mysqli_fetch_assoc($resHid)['total'],
    'total_users'       => (int) mysqli_fetch_assoc($resUsers)['total'],
];

// Kirim data statistik ke frontend
sendJsonResponse(['stats' => $stats]);
