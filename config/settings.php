<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('STORE_NAME', 'Toko Bangunan Mitra');
define('STORE_SHORT_NAME', 'TB. MITRA');
define('STORE_TAGLINE', 'JUAL BAHAN BANGUNAN & ALAT-ALAT LISTRIK');
define('STORE_PHONE', '0895-3275-11919');
define('STORE_EMAIL', 'mitra@tokobangunan.id');
define('STORE_ADDRESS', 'Jl. Pangkalan Jati 2 No. 8a, Kota Depok');
define('LOW_STOCK_THRESHOLD', 10);

function format_rupiah(int|float $amount): string
{
    return 'Rp ' . number_format((float) $amount, 0, ',', '.');
}

function is_logged_in(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['user_role']);
}

function current_user_role(): string
{
    return $_SESSION['user_role'] ?? 'pengunjung';
}

function get_cart_count(): int
{
    if (!is_logged_in() || current_user_role() !== 'pelanggan') {
        return 0;
    }

    if (empty($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
        return 0;
    }

    $total = 0;
    foreach ($_SESSION['cart'] as $qty) {
        $total += (int) $qty;
    }

    return $total;
}