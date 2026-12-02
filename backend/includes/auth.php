<?php

// Memulai session PHP jika belum aktif (agar $_SESSION bisa dipakai)
function startUserSession()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

// Mengecek siapa user yang sedang login saat ini; mengembalikan array user atau null jika tamu
function getAuthenticatedUser()
{
    startUserSession();

    $userId = $_SESSION['user_id'] ?? null;

    // Jika session kosong, cek cookie remember sederhana (jika user sebelumnya centang "Ingat saya")
    if (!$userId && isset($_COOKIE['remember_user_id']) && ctype_digit($_COOKIE['remember_user_id'])) {
        $userId = (int) $_COOKIE['remember_user_id'];
        $_SESSION['user_id'] = $userId;
    }

    if (!$userId || (int) $userId <= 0) {
        return null;
    }

    // Ambil data terbaru user dari database berdasarkan user_id di session
    $conn = getDatabaseConnection();
    $id = (int) $userId;
    $result = mysqli_query($conn, "SELECT id, name, email, role FROM users WHERE id = $id LIMIT 1");

    if (!$result) {
        return null;
    }

    $user = mysqli_fetch_assoc($result);
    if (!$user) {
        // Jika akun sudah dihapus dari database, kosongkan session
        $_SESSION = [];
        return null;
    }

    $user['id'] = (int) $user['id'];
    return $user;
}

// Penjaga pintu untuk halaman/API yang wajib login (jika belum login -> tolak 401)
function requireLogin()
{
    $user = getAuthenticatedUser();
    if ($user === null) {
        sendErrorResponse('Silakan masuk terlebih dahulu.', 401);
    }
    return $user;
}

// Penjaga pintu khusus admin (wajib login DAN role harus 'admin', jika bukan -> tolak 403)
function requireAdmin()
{
    $user = requireLogin();
    if ($user['role'] !== 'admin') {
        sendErrorResponse('Akses hanya diizinkan untuk admin.', 403);
    }
    return $user;
}
