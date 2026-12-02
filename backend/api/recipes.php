<?php

// Memuat helper & koneksi database
require_once __DIR__ . '/../includes/bootstrap.php';

// Endpoint publik ini hanya menerima metode GET
requireRequestMethod('GET');

$conn = getDatabaseConnection();

// 1. Jika ada parameter ?id=..., tampilkan detail 1 resep (halaman detail-resep.html)
if (isset($_GET['id'])) {
    $id = readQueryInt('id', 1, 4294967295);
    if ($id === null) {
        sendErrorResponse('Parameter id wajib diisi.', 422);
    }

    // Ambil resep yang berstatus tayang (is_published = 1)
    $sql = "SELECT v.*, r.story
            FROM v_recipe_cards v
            JOIN recipes r ON r.id = v.id
            WHERE v.id = $id AND v.is_published = 1
            LIMIT 1";
    $result = mysqli_query($conn, $sql);
    $row = $result ? mysqli_fetch_assoc($result) : null;

    if (!$row) {
        sendErrorResponse('Resep tidak ditemukan.', 404);
    }

    // Ambil daftar bahan resep berurutan sesuai sort_order
    $ingredients = [];
    $resIng = mysqli_query($conn, "SELECT name, quantity, unit FROM recipe_ingredients WHERE recipe_id = $id ORDER BY sort_order, id");
    if ($resIng) {
        while ($ing = mysqli_fetch_assoc($resIng)) {
            $ingredients[] = [
                'name' => $ing['name'],
                'quantity' => $ing['quantity'] === null ? null : (float) $ing['quantity'],
                'unit' => $ing['unit'],
            ];
        }
    }

    // Ambil langkah-langkah memasak berurutan sesuai step_number
    $steps = [];
    $resSteps = mysqli_query($conn, "SELECT instruction FROM recipe_steps WHERE recipe_id = $id ORDER BY step_number");
    if ($resSteps) {
        while ($step = mysqli_fetch_assoc($resSteps)) {
            $steps[] = $step['instruction'];
        }
    }

    // Cek apakah resep ini sudah disimpan ke favorit oleh user yang sedang login
    $isFavorite = false;
    $user = getAuthenticatedUser();
    if ($user !== null) {
        $uid = (int) $user['id'];
        $resFav = mysqli_query($conn, "SELECT 1 FROM favorites WHERE user_id = $uid AND recipe_id = $id LIMIT 1");
        if ($resFav && mysqli_num_rows($resFav) > 0) {
            $isFavorite = true;
        }
    }

    // Pecah teks kategori dari view menjadi array
    $categories = !empty($row['categories']) ? explode(', ', $row['categories']) : [];

    // Kirim data detail resep yang dipakai halaman detail-resep.html
    sendJsonResponse([
        'recipe' => [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'story' => $row['story'],
            'image_path' => $row['image_path'],
            'cook_time_minutes' => (int) $row['cook_time_minutes'],
            'servings' => (int) $row['servings'],
            'avg_rating' => $row['avg_rating'] === null ? null : (float) $row['avg_rating'],
            'categories' => $categories,
            'author' => 'Tim FoodHub',
            'ingredients' => $ingredients,
            'steps' => $steps,
            'is_favorite' => $isFavorite,
        ],
    ]);
}

// 2. Jika tidak ada ?id=..., tampilkan daftar resep + filter (halaman beranda & daftar-resep.html)
// Hanya tampilkan resep yang sudah tayang
$conditions = ['v.is_published = 1'];

// Filter kata kunci pencarian (?q=...) di judul atau nama bahan
$search = readQueryString('q', 100);
if ($search !== null) {
    $searchEsc = mysqli_real_escape_string($conn, $search);
    $conditions[] = "(v.title LIKE '%$searchEsc%' OR EXISTS (
        SELECT 1 FROM recipe_ingredients ri WHERE ri.recipe_id = v.id AND ri.name LIKE '%$searchEsc%'
    ))";
}

// Filter berdasarkan kategori (?category=...)
$category = readQueryString('category', 50);
if ($category !== null) {
    $catEsc = mysqli_real_escape_string($conn, $category);
    $conditions[] = "EXISTS (
        SELECT 1 FROM recipe_categories rc
        JOIN categories c ON c.id = rc.category_id
        WHERE rc.recipe_id = v.id AND (c.name = '$catEsc' OR c.slug = '$catEsc')
    )";
}

// Filter waktu memasak minimal dan maksimal (?min_time=... & ?max_time=...)
$minTime = readQueryInt('min_time', 1, 65535);
$maxTime = readQueryInt('max_time', 1, 65535);
if ($minTime !== null && $maxTime !== null && $minTime > $maxTime) {
    sendErrorResponse('Parameter min_time tidak boleh lebih besar dari max_time.', 422);
}
if ($minTime !== null) {
    $conditions[] = "v.cook_time_minutes >= $minTime";
}
if ($maxTime !== null) {
    $conditions[] = "v.cook_time_minutes <= $maxTime";
}

// Filter tingkat kesulitan (?difficulty=mudah/sedang/sulit)
$difficulty = readQueryString('difficulty', 10);
if ($difficulty !== null) {
    $difficulty = strtolower($difficulty);
    if (!in_array($difficulty, ['mudah', 'sedang', 'sulit'], true)) {
        sendErrorResponse('Parameter difficulty harus mudah, sedang, atau sulit.', 422);
    }
    $conditions[] = "v.difficulty = '$difficulty'";
}

// Daftar pilihan pengurutan (?sort=...)
$sortOptions = [
    'popular' => 'v.favorite_count DESC, v.avg_rating DESC, v.review_count DESC, v.title ASC, v.id ASC',
    'rating'  => 'v.avg_rating DESC, v.review_count DESC, v.title ASC, v.id ASC',
    'newest'  => 'v.created_at DESC, v.id DESC',
    'title'   => 'v.title ASC, v.id ASC',
    'time'    => 'v.cook_time_minutes ASC, v.title ASC, v.id ASC',
];

$sort = readQueryString('sort', 20) ?? 'popular';
if (!isset($sortOptions[$sort])) {
    sendErrorResponse('Parameter sort harus popular, rating, newest, title, atau time.', 422);
}

// Batas jumlah hasil (?limit=...) dan posisi awal (?offset=...)
$limit = readQueryInt('limit', 1, 100) ?? 100;
$offset = readQueryInt('offset', 0, 100000) ?? 0;

// Gabungkan semua syarat filter dengan AND
$where = implode(' AND ', $conditions);

// Ambil daftar resep (hanya field yang dipakai kartu resep frontend)
$orderBy = $sortOptions[$sort];
$sql = "SELECT v.id, v.title, v.image_path, v.cook_time_minutes, v.difficulty
        FROM v_recipe_cards v
        WHERE $where
        ORDER BY $orderBy
        LIMIT $limit OFFSET $offset";
$result = mysqli_query($conn, $sql);

if (!$result) {
    sendErrorResponse('Gagal mengambil daftar resep.', 500);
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
