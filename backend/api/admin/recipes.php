<?php

// Memuat file bootstrap (koneksi database, fungsi JSON, validasi, dan cek login)
require_once __DIR__ . '/../../includes/bootstrap.php';

// Pastikan yang mengakses halaman ini sudah login sebagai admin
requireAdmin();

// Ambil koneksi database mysqli
$conn = getDatabaseConnection();

// Cek metode HTTP yang dikirim frontend (GET, POST, PUT, PATCH, atau DELETE)
$method = $_SERVER['REQUEST_METHOD'];

// 1. GET: Ambil 1 resep (jika ada ?id=) atau semua resep (dijalankan ketika admin menekan tombol edit)
if ($method === 'GET') {
    if (isset($_GET['id'])) {
        // Ubah parameter id dari URL menjadi angka bulat
        $id = (int) $_GET['id'];

        // Cari data utama resep berdasarkan id
        $res = mysqli_query($conn, "SELECT * FROM recipes WHERE id = $id");
        $row = mysqli_fetch_assoc($res);
        if (!$row) {
            sendErrorResponse('Resep tidak ditemukan.', 404);
        }

        // Ambil kategori dari tabel categories join dengan recipe_categories
        $categories = [];
        $qCat = mysqli_query($conn, "SELECT c.name FROM recipe_categories rc JOIN categories c ON c.id = rc.category_id WHERE rc.recipe_id = $id");
        while ($c = mysqli_fetch_assoc($qCat)) {
            $categories[] = $c['name'];
        }

        // Ambil bahan-bahan resep berurutan sesuai sort_order
        $ingredients = [];
        $qIng = mysqli_query($conn, "SELECT name, quantity, unit FROM recipe_ingredients WHERE recipe_id = $id ORDER BY sort_order, id");
        while ($i = mysqli_fetch_assoc($qIng)) {
            // Jika takaran bukan NULL (secukupnya), ubah jadi angka desimal (float)
            if ($i['quantity'] !== null) {
                $i['quantity'] = (float) $i['quantity'];
            }
            $ingredients[] = $i;
        }

        // Ambil langkah memasak berurutan sesuai step_number
        $steps = [];
        $qStep = mysqli_query($conn, "SELECT instruction FROM recipe_steps WHERE recipe_id = $id ORDER BY step_number");
        while ($s = mysqli_fetch_assoc($qStep)) {
            $steps[] = $s['instruction'];
        }

        // Kirim data detail resep yang dipakai form Edit
        sendJsonResponse([
            'recipe' => [
                'id' => (int) $row['id'],
                'title' => $row['title'],
                'region' => $row['region'],
                'story' => $row['story'],
                'image_path' => $row['image_path'],
                'cook_time_minutes' => (int) $row['cook_time_minutes'],
                'difficulty' => $row['difficulty'],
                'servings' => (int) $row['servings'],
                'is_published' => (bool) $row['is_published'],
                'categories' => $categories,
                'ingredients' => $ingredients,
                'steps' => $steps,
            ],
        ]);
    }

    // Jika tidak ada ?id=, tampilkan semua resep (Dijalankan jika belum menekan apapun)
    $search = trim($_GET['q'] ?? ($_GET['search'] ?? ''));
    $where = '';
    // Jika GET search nya tidak kosong, maka dimasukkan ke variabel where untuk filter pencarian nanti
    if ($search !== '') {
        // Amankan tanda kutip pada kata kunci agar query SQL tidak error
        $searchEsc = mysqli_real_escape_string($conn, $search);
        $where = "WHERE title LIKE '%$searchEsc%' OR region LIKE '%$searchEsc%'";
    }

    // Menjalankan query berdasarkan filter pencarian (menggunakan view v_recipe_cards)
    $sql = "SELECT id, title, image_path, cook_time_minutes, is_published, categories FROM v_recipe_cards $where ORDER BY created_at DESC";
    $res = mysqli_query($conn, $sql);

    // Kumpulkan semua baris hasil query ke dalam array $recipes
    $recipes = [];
    while ($row = mysqli_fetch_assoc($res)) {
        // Di view v_recipe_cards, kategori berbentuk teks dipisah koma -> pecah jadi array
        $cats = [];
        if (!empty($row['categories'])) {
            $cats = explode(', ', $row['categories']);
        }

        $recipes[] = [
            'id' => (int) $row['id'],
            'title' => $row['title'],
            'image_path' => $row['image_path'],
            'cook_time_minutes' => (int) $row['cook_time_minutes'],
            'is_published' => (bool) $row['is_published'],
            'categories' => $cats,
        ];
    }

    // Kirim daftar resep ke frontend
    sendJsonResponse(['recipes' => $recipes]);
}

// 2. PATCH: Ubah status tayang / sembunyi (tombol Tayang/Tarik di tabel admin)
elseif ($method === 'PATCH') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        sendErrorResponse('ID resep tidak valid.', 422);
    }

    // Baca data JSON yang dikirim frontend, pastikan is_published bertipe boolean (true/false)
    $input = readJsonBody();
    if (!isset($input['is_published']) || !is_bool($input['is_published'])) {
        sendErrorResponse('is_published harus berupa true atau false.', 422);
    }

    // Cek apakah resepnya ada di database
    $cek = mysqli_query($conn, "SELECT id FROM recipes WHERE id = $id");
    if (mysqli_num_rows($cek) === 0) {
        sendErrorResponse('Resep tidak ditemukan.', 404);
    }

    // Di database, is_published disimpan sebagai angka 1 (tayang) atau 0 (sembunyi)
    $isPublished = $input['is_published'];
    $status = $isPublished ? 1 : 0;
    mysqli_query($conn, "UPDATE recipes SET is_published = $status WHERE id = $id");

    $pesan = $isPublished ? 'Resep berhasil ditayangkan.' : 'Resep berhasil disembunyikan.';
    sendJsonResponse([
        'message' => $pesan,
        'is_published' => $isPublished,
    ]);
}

// 3. DELETE: Hapus resep (tombol Hapus di tabel admin)
elseif ($method === 'DELETE') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id <= 0) {
        sendErrorResponse('ID resep tidak valid.', 422);
    }

    // Cek apakah resep yang mau dihapus memang ada
    $cek = mysqli_query($conn, "SELECT id FROM recipes WHERE id = $id");
    if (mysqli_num_rows($cek) === 0) {
        sendErrorResponse('Resep tidak ditemukan.', 404);
    }

    // Hapus resep (kategori, bahan, langkah, favorit, & ulasan terkait otomatis ikut terhapus oleh database)
    mysqli_query($conn, "DELETE FROM recipes WHERE id = $id");
    sendJsonResponse(['message' => 'Resep berhasil dihapus.']);
}

// 4. POST (Tambah resep baru) atau PUT (Edit resep yang sudah ada)
elseif ($method === 'POST' || $method === 'PUT') {
    $isUpdate = ($method === 'PUT');
    $updateId = 0;

    // Jika sedang Edit (PUT), wajib ada ?id= di URL dan resepnya harus ada di database
    if ($isUpdate) {
        $updateId = (int) ($_GET['id'] ?? 0);
        if ($updateId <= 0) {
            sendErrorResponse('ID resep tidak valid.', 422);
        }

        $cek = mysqli_query($conn, "SELECT id FROM recipes WHERE id = $updateId");
        if (mysqli_num_rows($cek) === 0) {
            sendErrorResponse('Resep tidak ditemukan.', 404);
        }
    }

    // Baca data JSON dari form tambah/edit resep
    $input = readJsonBody();

    // --- Validasi semua input dari form ---
    $title = trim($input['title'] ?? '');
    if (strlen($title) < 3 || strlen($title) > 150) {
        sendErrorResponse('Judul resep wajib diisi (3-150 karakter).', 422);
    }

    $story = trim($input['story'] ?? '');
    if ($story === '') {
        sendErrorResponse('Deskripsi/cerita resep wajib diisi.', 422);
    }

    // Jika asal daerah dikosongkan, isi default 'Nusantara'
    $region = trim($input['region'] ?? '');
    if ($region === '') {
        $region = 'Nusantara';
    }
    if (strlen($region) > 60) {
        sendErrorResponse('Asal daerah maksimal 60 karakter.', 422);
    }

    $cookTime = (int) ($input['cook_time_minutes'] ?? 30);
    if ($cookTime < 1 || $cookTime > 65535) {
        sendErrorResponse('Waktu memasak harus antara 1 sampai 65535 menit.', 422);
    }

    $difficulty = strtolower(trim($input['difficulty'] ?? 'sedang'));
    if ($difficulty !== 'mudah' && $difficulty !== 'sedang' && $difficulty !== 'sulit') {
        sendErrorResponse('Tingkat kesulitan harus mudah, sedang, atau sulit.', 422);
    }

    $servings = (int) ($input['servings'] ?? 2);
    if ($servings < 1 || $servings > 255) {
        sendErrorResponse('Porsi harus antara 1 sampai 255.', 422);
    }

    $imagePath = trim($input['image_path'] ?? '');
    if (strlen($imagePath) > 255) {
        sendErrorResponse('Path gambar maksimal 255 karakter.', 422);
    }

    $isPublished = true;
    if (isset($input['is_published'])) {
        $isPublished = (bool) $input['is_published'];
    }
    $pubInt = $isPublished ? 1 : 0;

    // Buat slug sederhana dari judul (contoh: "Soto Ayam" -> "soto-ayam")
    $slug = strtolower(str_replace(' ', '-', $title));
    $slugEsc = mysqli_real_escape_string($conn, $slug);
    // Jika slug sudah dipakai resep lain, tambahkan timestamp di belakangnya agar unik
    $cekSlug = mysqli_query($conn, "SELECT id FROM recipes WHERE slug = '$slugEsc' AND id != $updateId");
    if (mysqli_num_rows($cekSlug) > 0) {
        $slug = $slug . '-' . time();
        $slugEsc = mysqli_real_escape_string($conn, $slug);
    }

    // Siapkan nilai yang aman untuk dimasukkan ke query SQL
    $titleEsc = mysqli_real_escape_string($conn, $title);
    $regionEsc = mysqli_real_escape_string($conn, $region);
    $storyEsc = mysqli_real_escape_string($conn, $story);
    $imageSql = ($imagePath !== '') ? "'" . mysqli_real_escape_string($conn, $imagePath) . "'" : 'NULL';

    // Simpan data utama ke tabel recipes (UPDATE jika edit, INSERT jika tambah baru)
    if ($isUpdate) {
        $sql = "UPDATE recipes SET
                title = '$titleEsc', slug = '$slugEsc', region = '$regionEsc', story = '$storyEsc',
                image_path = $imageSql, cook_time_minutes = $cookTime, difficulty = '$difficulty',
                servings = $servings, is_published = $pubInt
                WHERE id = $updateId";
        mysqli_query($conn, $sql);
        $recipeId = $updateId;
    } else {
        $sql = "INSERT INTO recipes (title, slug, region, story, image_path, cook_time_minutes, difficulty, servings, is_published)
                VALUES ('$titleEsc', '$slugEsc', '$regionEsc', '$storyEsc', $imageSql, $cookTime, '$difficulty', $servings, $pubInt)";
        mysqli_query($conn, $sql);
        // Ambil ID resep yang baru saja dibuat oleh MySQL
        $recipeId = (int) mysqli_insert_id($conn);
    }

    // Simpan kategori: hapus kategori lama resep ini, lalu masukkan yang baru
    mysqli_query($conn, "DELETE FROM recipe_categories WHERE recipe_id = $recipeId");
    $categories = $input['categories'] ?? [];
    foreach ($categories as $cat) {
        $catName = mysqli_real_escape_string($conn, trim($cat));
        if ($catName === '') {
            continue;
        }
        $qCat = mysqli_query($conn, "SELECT id FROM categories WHERE name = '$catName' OR slug = '$catName' LIMIT 1");
        if ($rowCat = mysqli_fetch_assoc($qCat)) {
            $catId = (int) $rowCat['id'];
            mysqli_query($conn, "INSERT IGNORE INTO recipe_categories (recipe_id, category_id) VALUES ($recipeId, $catId)");
        }
    }

    // Simpan bahan-bahan: hapus bahan lama, lalu masukkan satu per satu sesuai urutan ($no)
    mysqli_query($conn, "DELETE FROM recipe_ingredients WHERE recipe_id = $recipeId");
    $ingredients = $input['ingredients'] ?? [];
    $no = 1;
    foreach ($ingredients as $ing) {
        $ingName = trim($ing['name'] ?? '');
        if ($ingName === '') {
            continue;
        }
        $ingNameEsc = mysqli_real_escape_string($conn, $ingName);

        // Jika takaran berupa angka, simpan angkanya; jika kosong, simpan NULL (secukupnya)
        $qtySql = 'NULL';
        if (isset($ing['quantity']) && is_numeric($ing['quantity'])) {
            $qtySql = (float) $ing['quantity'];
        }

        // Jika satuan ada isinya, simpan teksnya; jika kosong, simpan NULL
        $unitSql = 'NULL';
        $unit = trim($ing['unit'] ?? '');
        if ($unit !== '') {
            $unitSql = "'" . mysqli_real_escape_string($conn, $unit) . "'";
        }

        mysqli_query(
            $conn,
            "INSERT INTO recipe_ingredients (recipe_id, name, quantity, unit, sort_order)
             VALUES ($recipeId, '$ingNameEsc', $qtySql, $unitSql, $no)"
        );
        $no++;
    }

    // Simpan langkah memasak: hapus langkah lama, lalu masukkan satu per satu sesuai nomor urut ($stepNo)
    mysqli_query($conn, "DELETE FROM recipe_steps WHERE recipe_id = $recipeId");
    $steps = $input['steps'] ?? [];
    $stepNo = 1;
    foreach ($steps as $step) {
        $teks = trim($step);
        if ($teks === '') {
            continue;
        }
        $teksEsc = mysqli_real_escape_string($conn, $teks);
        mysqli_query(
            $conn,
            "INSERT INTO recipe_steps (recipe_id, step_number, instruction)
             VALUES ($recipeId, $stepNo, '$teksEsc')"
        );
        $stepNo++;
    }

    // Kirim respons sukses (201 untuk tambah baru, 200 untuk edit)
    $pesan = $isUpdate ? 'Resep berhasil diperbarui.' : 'Resep berhasil ditambahkan.';
    $status = $isUpdate ? 200 : 201;

    sendJsonResponse([
        'message' => $pesan,
        'recipe' => [
            'id' => $recipeId,
            'title' => $title,
            'slug' => $slug,
            'region' => $region,
            'is_published' => $isPublished,
        ],
    ], $status);
}

// 5. Jika method selain GET, POST, PUT, PATCH, DELETE -> tolak dengan status 405
else {
    sendErrorResponse('Metode HTTP tidak diizinkan.', 405);
}
