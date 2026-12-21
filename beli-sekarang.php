<?php
require_once __DIR__ . '/config/auth.php';

// Lokasi halaman checkout (relatif terhadap folder beli-sekarang.php).
// checkout.php memakai ../config/auth.php, jadi berada di subfolder - sesuaikan nama foldernya.
const URL_CHECKOUT = 'pelanggan/checkout.php';

$pdo = get_db();

$productId = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
$qty       = isset($_GET['qty']) && ctype_digit((string) $_GET['qty']) ? max(1, (int) $_GET['qty']) : 1;

if ($productId <= 0) {
    header('Location: katalog.php');
    exit;
}

// Belum login -> ke login, lalu kembali ke sini otomatis
if (!is_logged_in()) {
    header('Location: login.php?redirect=' . urlencode('beli-sekarang.php?id=' . $productId . '&qty=' . $qty));
    exit;
}

if (current_user_role() !== 'pelanggan') {
    set_flash('warning', 'Hanya akun pelanggan yang dapat melakukan pembelian.');
    header('Location: katalog.php');
    exit;
}

$stmt = $pdo->prepare('SELECT id, stock, status FROM products WHERE id = :id LIMIT 1');
$stmt->execute([':id' => $productId]);
$prod = $stmt->fetch();

if (!$prod || $prod['status'] !== 'aktif' || (int) $prod['stock'] <= 0) {
    set_flash('warning', 'Produk tidak tersedia atau stok sedang habis.');
    header('Location: katalog.php');
    exit;
}

$qty = min($qty, (int) $prod['stock']);

// Simpan di session saja; keranjang pelanggan tidak diubah.
// checkout.php?mode=beli_sekarang akan membaca data ini dan hanya memproses 1 produk.
$_SESSION['beli_sekarang'] = ['product_id' => $productId, 'qty' => $qty];

header('Location: ' . URL_CHECKOUT . '?mode=beli_sekarang');
exit;
