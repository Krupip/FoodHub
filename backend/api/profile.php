<?php

// Memuat helper & koneksi database
require_once __DIR__ . '/../includes/bootstrap.php';

// Izinkan hanya GET, POST, PUT, dan PATCH
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'PUT', 'PATCH'], true)) {
    header('Allow: GET, POST, PUT, PATCH');
    sendErrorResponse('Metode HTTP tidak diizinkan.', 405);
}

// Wajib sudah login; ambil ID user dari session
$user = requireLogin();
$conn = getDatabaseConnection();
$userId = (int) $user['id'];

// 1. GET: Ambil data profil user yang sedang login
if ($method === 'GET') {
    $result = mysqli_query($conn, "SELECT id, name, email, role FROM users WHERE id = $userId LIMIT 1");
    $profile = $result ? mysqli_fetch_assoc($result) : null;

    if (!$profile) {
        sendErrorResponse('Pengguna tidak ditemukan.', 404);
    }

    $profile['id'] = (int) $profile['id'];
    sendJsonResponse(['user' => $profile]);
}

// 2. POST / PUT / PATCH: Perbarui nama user
$input = readJsonBody();

if (!isset($input['name']) || !is_string($input['name'])) {
    sendErrorResponse('Nama wajib diisi dengan teks.', 422);
}

$name = trim($input['name']);
if (mb_strlen($name, 'UTF-8') < 3 || mb_strlen($name, 'UTF-8') > 100) {
    sendErrorResponse('Nama harus terdiri dari 3 sampai 100 karakter.', 422);
}

$nameEsc = mysqli_real_escape_string($conn, $name);
$sql = "UPDATE users SET name = '$nameEsc', updated_at = CURRENT_TIMESTAMP WHERE id = $userId";

if (!mysqli_query($conn, $sql)) {
    sendErrorResponse('Gagal memperbarui profil.', 500);
}

// Ambil ulang data profil terbaru untuk dikirim ke frontend
$result = mysqli_query($conn, "SELECT id, name, email, role FROM users WHERE id = $userId LIMIT 1");
$updatedUser = $result ? mysqli_fetch_assoc($result) : null;

if (!$updatedUser) {
    sendErrorResponse('Pengguna tidak ditemukan.', 404);
}

$updatedUser['id'] = (int) $updatedUser['id'];

sendJsonResponse([
    'message' => 'Perubahan profil berhasil disimpan.',
    'user' => $updatedUser,
]);
