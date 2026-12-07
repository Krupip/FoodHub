<?php

// Memuat helper & koneksi database
require_once __DIR__ . '/../includes/bootstrap.php';

// Izinkan hanya GET, POST, dan DELETE
$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST', 'DELETE'], true)) {
    header('Allow: GET, POST, DELETE');
    sendErrorResponse('Metode HTTP tidak diizinkan.', 405);
}

// Wajib sudah login; ambil ID user dari session
$user = requireLogin();
$conn = getDatabaseConnection();
$userId = (int) $user['id'];

// 1. GET: Ambil semua ulasan untuk resep tertentu (?recipe_id=...)
if ($method === 'GET') {
    $recipeId = readQueryInt('recipe_id', 1, 4294967295);
    if ($recipeId === null) {
        sendErrorResponse('Parameter recipe_id wajib diisi.', 422);
    }

    $reviews = [];
    $sql = "SELECT u.name AS user_name, rv.rating, rv.comment, rv.created_at
            FROM reviews rv
            JOIN users u ON u.id = rv.user_id
            WHERE rv.recipe_id = $recipeId
            ORDER BY rv.created_at DESC, rv.id DESC";
    $result = mysqli_query($conn, $sql);
    if ($result) {
        while ($row = mysqli_fetch_assoc($result)) {
            $reviews[] = [
                'user_name' => $row['user_name'],
                'rating' => (int) $row['rating'],
                'comment' => $row['comment'],
                'created_at' => $row['created_at'],
            ];
        }
    }

    sendJsonResponse(['reviews' => $reviews]);
}

// 2. POST: Kirim ulasan baru atau perbarui ulasan lama (1 user = 1 ulasan per resep)
if ($method === 'POST') {
    $input = readJsonBody();

    // Validasi recipe_id
    $recipeId = $input['recipe_id'] ?? null;
    if (!is_numeric($recipeId) || (int) $recipeId < 1) {
        sendErrorResponse('Parameter recipe_id wajib diisi dengan bilangan bulat positif.', 422);
    }
    $recipeId = (int) $recipeId;

    // Pastikan resep ada dan berstatus tayang
    $cek = mysqli_query($conn, "SELECT id FROM recipes WHERE id = $recipeId AND is_published = 1 LIMIT 1");
    if (!$cek || mysqli_num_rows($cek) === 0) {
        sendErrorResponse('Resep tidak ditemukan atau tidak tersedia.', 404);
    }

    // Validasi rating harus angka 1 sampai 5
    $rating = $input['rating'] ?? null;
    if (!is_numeric($rating) || (int) $rating < 1 || (int) $rating > 5) {
        sendErrorResponse('Rating harus berupa bilangan bulat antara 1 sampai 5.', 422);
    }
    $rating = (int) $rating;

    // Validasi komentar (opsional, maksimal 1000 karakter)
    $commentSql = 'NULL';
    if (isset($input['comment']) && $input['comment'] !== null) {
        if (!is_string($input['comment'])) {
            sendErrorResponse('Komentar ulasan harus berupa teks atau null.', 422);
        }
        $comment = trim($input['comment']);
        if (mb_strlen($comment, 'UTF-8') > 1000) {
            sendErrorResponse('Komentar ulasan maksimal 1000 karakter.', 422);
        }
        if ($comment !== '') {
            $commentEsc = mysqli_real_escape_string($conn, $comment);
            $commentSql = "'$commentEsc'";
        }
    }

    // ON DUPLICATE KEY UPDATE: jika user sudah pernah mengulas resep ini, perbarui ulasan lamanya
    $sql = "INSERT INTO reviews (recipe_id, user_id, rating, comment, created_at)
            VALUES ($recipeId, $userId, $rating, $commentSql, CURRENT_TIMESTAMP)
            ON DUPLICATE KEY UPDATE
              rating = VALUES(rating),
              comment = VALUES(comment),
              created_at = CURRENT_TIMESTAMP";

    if (!mysqli_query($conn, $sql)) {
        sendErrorResponse('Gagal menyimpan ulasan.', 500);
    }

    sendJsonResponse(['message' => 'Ulasan berhasil dikirim.']);
}

// 3. DELETE: Hapus ulasan milik user sendiri pada resep tertentu (?recipe_id=...)
$recipeId = readQueryInt('recipe_id', 1, 4294967295);
if ($recipeId === null) {
    sendErrorResponse('Parameter recipe_id wajib diisi dengan bilangan bulat positif.', 422);
}

mysqli_query($conn, "DELETE FROM reviews WHERE user_id = $userId AND recipe_id = $recipeId");

sendJsonResponse(['message' => 'Ulasan berhasil dihapus.']);
