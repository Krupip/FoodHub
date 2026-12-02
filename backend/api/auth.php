<?php

// Memuat helper & koneksi database
require_once __DIR__ . '/../includes/bootstrap.php';

// Ambil parameter ?action=... dari URL (register, login, me, atau logout)
$action = $_GET['action'] ?? '';

if (!in_array($action, ['register', 'login', 'me', 'logout'], true)) {
    sendErrorResponse('Aksi autentikasi tidak ditemukan.', 404);
}

// 1. Cek user yang sedang login (?action=me)
if ($action === 'me') {
    requireRequestMethod('GET');
    $user = getAuthenticatedUser();
    if ($user !== null) {
        // Header dummy agar frontend api.js tidak error
        header('X-CSRF-Token: ' . str_repeat('0', 64));
    }
    // Kembalikan data user jika login, atau null jika belum login
    sendJsonResponse(['user' => $user]);
}

// 2. Keluar / Logout (?action=logout)
if ($action === 'logout') {
    requireRequestMethod('POST');
    startUserSession();

    // Kosongkan dan hancurkan session login di server
    $_SESSION = [];
    session_destroy();

    // Hapus juga cookie "Ingat saya" jika ada
    if (isset($_COOKIE['remember_user_id'])) {
        setcookie('remember_user_id', '', time() - 3600, '/');
    }

    sendJsonResponse(['message' => 'Berhasil keluar.']);
}

// 3. Login & Register sama-sama memakai method POST dengan body JSON
requireRequestMethod('POST');
$input = readJsonBody();
$conn = getDatabaseConnection();

// Validasi nama (hanya wajib saat register)
$name = '';
if ($action === 'register') {
    if (!isset($input['name']) || !is_string($input['name'])) {
        sendErrorResponse('Nama wajib diisi dengan teks.', 422);
    }
    $name = trim($input['name']);
    if (mb_strlen($name, 'UTF-8') < 3 || mb_strlen($name, 'UTF-8') > 100) {
        sendErrorResponse('Nama harus terdiri dari 3 sampai 100 karakter.', 422);
    }
}

// Validasi email (wajib valid dan maksimal 150 karakter)
if (!isset($input['email']) || !is_string($input['email'])) {
    sendErrorResponse('Email wajib diisi dengan teks.', 422);
}
$email = strtolower(trim($input['email']));
if (strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    sendErrorResponse('Format email tidak valid atau melebihi 150 karakter.', 422);
}

// Validasi kata sandi (register minimal 8 karakter, login minimal 1 karakter)
if (!isset($input['password']) || !is_string($input['password'])) {
    sendErrorResponse('Kata sandi wajib diisi dengan teks.', 422);
}
$password = $input['password'];
$minLength = ($action === 'register') ? 8 : 1;
if (mb_strlen($password, 'UTF-8') < $minLength || strlen($password) > 72) {
    sendErrorResponse("Kata sandi minimal {$minLength} karakter dan maksimal 72 karakter.", 422);
}

// --- Proses Login ---
if ($action === 'login') {
    if (isset($input['remember']) && !is_bool($input['remember'])) {
        sendErrorResponse('Pilihan ingat saya harus berupa boolean.', 422);
    }

    // Cari user berdasarkan email
    $emailEsc = mysqli_real_escape_string($conn, $email);
    $result = mysqli_query($conn, "SELECT id, name, email, password_hash, role FROM users WHERE email = '$emailEsc' LIMIT 1");
    $user = $result ? mysqli_fetch_assoc($result) : null;

    // Cocokkan password input dengan hash yang tersimpan di database
    if (!$user || !password_verify($password, $user['password_hash'])) {
        sendErrorResponse('Email atau kata sandi salah.', 401);
    }

    // Simpan user_id ke dalam session sebagai tanda sudah login
    $userId = (int) $user['id'];
    startUserSession();
    $_SESSION['user_id'] = $userId;

    // Jika centang "Ingat saya", simpan cookie selama 30 hari; jika tidak, hapus cookie lama
    if (!empty($input['remember'])) {
        setcookie('remember_user_id', (string) $userId, time() + 86400 * 30, '/');
    } elseif (isset($_COOKIE['remember_user_id'])) {
        setcookie('remember_user_id', '', time() - 3600, '/');
    }

    // Jangan pernah kirim password_hash ke frontend
    unset($user['password_hash']);
    $user['id'] = $userId;

    header('X-CSRF-Token: ' . str_repeat('0', 64));
    sendJsonResponse(['user' => $user]);
}

// --- Proses Register (Daftar Akun Baru) ---
// Cek apakah email sudah pernah dipakai user lain
$emailEsc = mysqli_real_escape_string($conn, $email);
$cek = mysqli_query($conn, "SELECT id FROM users WHERE email = '$emailEsc' LIMIT 1");
if ($cek && mysqli_num_rows($cek) > 0) {
    sendErrorResponse('Email sudah terdaftar.', 409);
}

// Acak (hash) password sebelum disimpan ke database
$nameEsc = mysqli_real_escape_string($conn, $name);
$passwordHash = password_hash($password, PASSWORD_DEFAULT);
$hashEsc = mysqli_real_escape_string($conn, $passwordHash);

// Simpan user baru dengan role default 'member'
$sql = "INSERT INTO users (name, email, password_hash, role) VALUES ('$nameEsc', '$emailEsc', '$hashEsc', 'member')";
if (!mysqli_query($conn, $sql)) {
    sendErrorResponse('Gagal mendaftarkan akun.', 500);
}

// Ambil ID user baru dan langsung buat session login
$userId = (int) mysqli_insert_id($conn);
startUserSession();
$_SESSION['user_id'] = $userId;

header('X-CSRF-Token: ' . str_repeat('0', 64));
sendJsonResponse([
    'user' => [
        'id' => $userId,
        'name' => $name,
        'email' => $email,
        'role' => 'member',
    ],
], 201);
