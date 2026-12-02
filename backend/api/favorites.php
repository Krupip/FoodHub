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

// 1. GET: Ambil daftar resep favorit user (hanya field yang dipakai kartu resep frontend)
if ($method === 'GET') {
    $sql = "SELECT v.id, v.title, v.image_path, v.cook_time_minutes, v.difficulty
            FROM favorites f
            JOIN v_recipe_cards v ON v.id = f.recipe_id
            WHERE f.user_id = $userId AND v.is_published = 1
            ORDER BY f.created_at DESC, f.recipe_id DESC";
    $result = mysqli_query($conn, $sql);

    if (!$result) {
        sendErrorResponse('Gagal mengambil resep favorit.', 500);
    }

    $recipes = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $recipes[] = [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'image_path' => $row['image_path'],
            'cook_time_minutes' => (int) $row['cook_time_minutes'],
            'difficulty' => $row['difficulty'],
        ];
    }

    sendJsonResponse(['recipes' => $recipes]);
}

// 2. POST: Tambah resep ke daftar favorit
if ($method === 'POST') {
    $input = readJsonBody();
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

    // INSERT IGNORE agar tidak error jika user menekan simpan dua kali
    mysqli_query($conn, "INSERT IGNORE INTO favorites (user_id, recipe_id) VALUES ($userId, $recipeId)");

    sendJsonResponse([
        'message' => 'Resep berhasil disimpan ke favorit.',
        'is_favorite' => true,
    ]);
}

// 3. DELETE: Hapus resep dari daftar favorit (parameter ?recipe_id=... di URL)
$recipeId = readQueryInt('recipe_id', 1, 4294967295);
if ($recipeId === null) {
    sendErrorResponse('Parameter recipe_id wajib diisi dengan bilangan bulat positif.', 422);
}

mysqli_query($conn, "DELETE FROM favorites WHERE user_id = $userId AND recipe_id = $recipeId");

sendJsonResponse([
    'message' => 'Resep berhasil dihapus dari favorit.',
    'is_favorite' => false,
]);
