<?php

// Memuat helper & koneksi database
require_once __DIR__ . '/../../includes/bootstrap.php';

// Hanya menerima metode POST dan wajib login sebagai admin
requireRequestMethod('POST');
requireAdmin();

// Pastikan ada file foto yang dikirim pada field 'image'
if (!isset($_FILES['image']) || !is_array($_FILES['image'])) {
    sendErrorResponse('File foto wajib dipilih.', 422);
}

$file = $_FILES['image'];
$error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;

// Cek apakah terjadi error saat proses upload oleh PHP
if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
    sendErrorResponse('Ukuran file foto melebihi batas maksimal (maksimal 5 MB).', 422);
}

if ($error === UPLOAD_ERR_NO_FILE) {
    sendErrorResponse('Tidak ada file foto yang dipilih.', 422);
}

if ($error !== UPLOAD_ERR_OK) {
    sendErrorResponse('Terjadi kesalahan saat mengunggah file foto.', 500);
}

// Validasi ukuran file maksimal 5 MB
$maxBytes = 5 * 1024 * 1024;
if ((int) $file['size'] > $maxBytes) {
    sendErrorResponse('Ukuran file foto terlalu besar. Maksimal 5 MB.', 422);
}

// Validasi ekstensi file yang diperbolehkan (hanya jpg, jpeg, png, webp)
$ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
$allowedExt = ['jpg', 'jpeg', 'png', 'webp'];
if (!in_array($ext, $allowedExt, true)) {
    sendErrorResponse('Format file tidak didukung. Harap unggah foto berformat JPG, PNG, atau WebP.', 422);
}

// Pastikan folder tujuan frontend/img/uploads sudah ada; jika belum, buat otomatis
$uploadDir = __DIR__ . '/../../../frontend/img/uploads';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// Buat nama file unik agar tidak menimpa file foto resep lain
$safeFilename = 'resep_' . date('Ymd_His') . '_' . rand(1000, 9999) . '.' . $ext;
$targetPath = $uploadDir . DIRECTORY_SEPARATOR . $safeFilename;

// Pindahkan file dari folder sementara (tmp) ke folder tujuan
if (!move_uploaded_file($file['tmp_name'], $targetPath)) {
    sendErrorResponse('Gagal menyimpan file foto ke server.', 500);
}

// Kembalikan path relatif gambar agar bisa disimpan ke database oleh admin/recipes.php
sendJsonResponse([
    'message' => 'Foto berhasil diunggah.',
    'image_path' => 'img/uploads/' . $safeFilename,
], 201);
