<?php

// Memuat helper & koneksi database
require_once __DIR__ . '/../includes/bootstrap.php';

// Endpoint ini hanya menerima metode GET
requireRequestMethod('GET');

// Ambil semua kategori dari database, diurutkan berdasarkan id
$conn = getDatabaseConnection();
$result = mysqli_query($conn, 'SELECT id, name, slug FROM categories ORDER BY id');

if (!$result) {
    sendErrorResponse('Gagal mengambil data kategori.', 500);
}

// Masukkan setiap baris kategori ke dalam array $categories
$categories = [];
while ($row = mysqli_fetch_assoc($result)) {
    $row['id'] = (int) $row['id'];
    $categories[] = $row;
}

// Kirim hasilnya sebagai JSON
sendJsonResponse(['categories' => $categories]);
