<?php
// Simpan sebagai: includes/review-helpers.php

if (!function_exists('mask_reviewer_name')) {
    /** Samarkan nama pembeli demi privasi, contoh: "Budi Santoso" => "B**i S*****o" */
    function mask_reviewer_name(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return 'Pelanggan';
        }
        $out = [];
        foreach (preg_split('/\s+/', $name) as $word) {
            $len = mb_strlen($word);
            if ($len <= 2) {
                $out[] = mb_substr($word, 0, 1) . '*';
            } else {
                $out[] = mb_substr($word, 0, 1) . str_repeat('*', min($len - 2, 6)) . mb_substr($word, -1);
            }
        }
        return implode(' ', $out);
    }
}

if (!function_exists('render_stars')) {
    /** Render bintang (Bootstrap Icons) untuk rating 0-5, mendukung setengah bintang. */
    function render_stars(float $rating): string
    {
        $html = '<span class="text-warning" role="img" aria-label="Rating '
              . number_format($rating, 1) . ' dari 5">';
        for ($i = 1; $i <= 5; $i++) {
            if ($rating >= $i) {
                $html .= '<i class="bi bi-star-fill"></i>';
            } elseif ($rating >= $i - 0.5) {
                $html .= '<i class="bi bi-star-half"></i>';
            } else {
                $html .= '<i class="bi bi-star"></i>';
            }
        }
        return $html . '</span>';
    }
}

if (!function_exists('review_user_name_column')) {
    /** Deteksi otomatis kolom nama di tabel users (hasilnya aman: hanya dari daftar kandidat). */
    function review_user_name_column(PDO $pdo): string
    {
        static $col = null;
        if ($col !== null) {
            return $col;
        }
        $existing = [];
        foreach ($pdo->query('SHOW COLUMNS FROM users')->fetchAll() as $row) {
            $existing[] = $row['Field'];
        }
        foreach (['full_name', 'nama_lengkap', 'nama', 'name', 'username', 'email'] as $cand) {
            if (in_array($cand, $existing, true)) {
                return $col = $cand;
            }
        }
        return $col = 'id';
    }
}