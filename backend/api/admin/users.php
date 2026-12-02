<?php

// Memuat helper & koneksi database
require_once __DIR__ . '/../../includes/bootstrap.php';

// Wajib login sebagai admin; simpan data admin yang sedang login di $admin
$admin = requireAdmin();

// Izinkan hanya metode GET, POST, dan DELETE
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
    header('Allow: GET, POST, DELETE');
    sendErrorResponse('Metode HTTP tidak diizinkan.', 405);
}

$conn = getDatabaseConnection();

// 1. GET: Ambil daftar semua pengguna untuk tabel Kelola Pengguna
if ($method === 'GET') {
    $result = mysqli_query($conn, 'SELECT id, name, email, role, created_at FROM users ORDER BY id ASC');
    if (!$result) {
        sendErrorResponse('Gagal mengambil daftar pengguna.', 500);
    }

    $users = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $row['id'] = (int) $row['id'];
        $users[] = $row;
    }

    sendJsonResponse(['users' => $users]);
}

// 2. POST: Admin menambahkan pengguna baru (role selalu 'member')
if ($method === 'POST') {
    $input = readJsonBody();

    // Ambil & rapikan input nama, email, dan password
    $name = isset($input['name']) && is_string($input['name']) ? trim($input['name']) : '';
    $email = isset($input['email']) && is_string($input['email']) ? strtolower(trim($input['email'])) : '';
    $password = isset($input['password']) && is_string($input['password']) ? $input['password'] : '';

    // Validasi panjang nama, format email, dan panjang password
    if (mb_strlen($name, 'UTF-8') < 3 || mb_strlen($name, 'UTF-8') > 100) {
        sendErrorResponse('Nama harus terdiri dari 3 hingga 100 karakter.', 422);
    }
    if ($email === '' || strlen($email) > 150 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        sendErrorResponse('Format email tidak valid.', 422);
    }
    if (strlen($password) < 8 || strlen($password) > 72) {
        sendErrorResponse('Kata sandi harus terdiri dari 8 hingga 72 karakter.', 422);
    }

    // Cek apakah email sudah dipakai akun lain
    $emailEsc = mysqli_real_escape_string($conn, $email);
    $cek = mysqli_query($conn, "SELECT id FROM users WHERE email = '$emailEsc' LIMIT 1");
    if ($cek && mysqli_num_rows($cek) > 0) {
        sendErrorResponse('Email sudah terdaftar.', 409);
    }

    // Hash password lalu simpan ke tabel users
    $nameEsc = mysqli_real_escape_string($conn, $name);
    $hashEsc = mysqli_real_escape_string($conn, password_hash($password, PASSWORD_DEFAULT));

    $sql = "INSERT INTO users (name, email, password_hash, role) VALUES ('$nameEsc', '$emailEsc', '$hashEsc', 'member')";
    if (!mysqli_query($conn, $sql)) {
        sendErrorResponse('Gagal menambahkan pengguna.', 500);
    }

    $newId = (int) mysqli_insert_id($conn);

    sendJsonResponse([
        'user' => [
            'id' => $newId,
            'name' => $name,
            'email' => $email,
            'role' => 'member',
        ],
    ], 201);
}

// 3. DELETE: Hapus pengguna berdasarkan ?id=... di URL
$id = readQueryInt('id', 1, 4294967295);
if ($id === null) {
    sendErrorResponse('Parameter id wajib diisi dengan bilangan bulat positif.', 422);
}

// Cegah admin menghapus akunnya sendiri
if ($id === (int) $admin['id']) {
    sendErrorResponse('Tidak dapat menghapus akun admin sendiri.', 403);
}

// Cek apakah target user ada dan bukan admin lain
$resTarget = mysqli_query($conn, "SELECT role FROM users WHERE id = $id LIMIT 1");
$target = $resTarget ? mysqli_fetch_assoc($resTarget) : null;

if (!$target) {
    sendErrorResponse('Pengguna tidak ditemukan.', 404);
}
if ($target['role'] === 'admin') {
    sendErrorResponse('Tidak dapat menghapus akun admin lain.', 403);
}

mysqli_query($conn, "DELETE FROM users WHERE id = $id");

sendJsonResponse(['message' => 'Pengguna berhasil dihapus.']);
