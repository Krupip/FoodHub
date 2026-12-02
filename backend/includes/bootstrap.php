<?php

// File "gerbang pembuka" yang dimuat oleh semua file API agar semua helper langsung tersedia
require_once __DIR__ . '/../config/database.php'; // Koneksi database mysqli
require_once __DIR__ . '/response.php';           // Fungsi pengirim jawaban JSON
require_once __DIR__ . '/validation.php';         // Fungsi pemeriksa input & method HTTP
require_once __DIR__ . '/auth.php';               // Fungsi sesi login & cek hak akses
