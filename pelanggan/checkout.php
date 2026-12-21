<?php
require_once __DIR__ . '/../config/auth.php';
require_role('pelanggan');

$pdo    = get_db();
$userId = (int) $_SESSION['user_id'];

// Mode "Beli Sekarang": checkout hanya untuk 1 produk (dari beli-sekarang.php), keranjang tidak disentuh.
// Mode aktif hanya jika URL ?mode=beli_sekarang (GET) atau field mode=beli_sekarang (POST); selain itu dibatalkan.
$beliSekarang = null;
if (!empty($_SESSION['beli_sekarang']) && (
        ($_GET['mode'] ?? '') === 'beli_sekarang' ||
        ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['mode'] ?? '') === 'beli_sekarang')
    )) {
    $beliSekarang = $_SESSION['beli_sekarang'];
} else {
    unset($_SESSION['beli_sekarang']);
}
$urlSendiri = 'checkout.php' . ($beliSekarang ? '?mode=beli_sekarang' : '');
$queryMode      = $beliSekarang ? 'mode=beli_sekarang&' : '';
$urlKembali   = $beliSekarang ? '../produk-detail.php?id=' . (int) $beliSekarang['product_id'] : 'keranjang.php';
$labelKembali = $beliSekarang ? 'Kembali ke Produk' : 'Kembali ke Keranjang';

// Ambil pengaturan toko (ongkir default, nomor rekening BCA, info QRIS)
$storeSettings = $pdo->query('SELECT * FROM store_settings LIMIT 1')->fetch() ?: [
    'default_shipping_cost' => 15000,
    'bca_account_number'    => '1234567890',
    'bca_account_holder'    => 'Toko Bangunan Mitra',
    'qris_info'             => 'Scan kode QRIS resmi Toko Bangunan Mitra saat konfirmasi pembayaran',
];

// Nilai default pengaturan ongkir per kilometer (bisa diubah di tabel store_settings)
// default_shipping_cost  = ongkir MINIMUM
// shipping_cost_per_km   = tarif per kilometer
// store_latitude/longitude = koordinat toko (titik awal pengantaran)
$storeSettings['default_shipping_cost'] = $storeSettings['default_shipping_cost'] ?? 15000;
$storeSettings['shipping_cost_per_km']  = $storeSettings['shipping_cost_per_km']  ?? 2000;
// Biaya berat dihitung proporsional: tarif = shipping_cost_per_weight_step / weight_step_kg per kg
// Contoh default (Rp8.000 per 5 kg = Rp1.600/kg): 0,32 kg = Rp600, 2 kg = Rp3.200, 5 kg = Rp8.000, 12 kg = Rp19.200.
$storeSettings['weight_step_kg']                = $storeSettings['weight_step_kg']                ?? 5;
$storeSettings['shipping_cost_per_weight_step'] = $storeSettings['shipping_cost_per_weight_step'] ?? 8000;
// Lokasi default toko: TB. Mitra, Jl. Pangkalan Jati 2 No.8a, Cinere, Depok.
// Koordinat diambil dari titik pin Google Maps toko.
const STORE_DEFAULT_LAT = -6.3233381;
const STORE_DEFAULT_LNG = 106.7937450;
$storeSettings['store_latitude']        = $storeSettings['store_latitude']        ?? STORE_DEFAULT_LAT;
$storeSettings['store_longitude']       = $storeSettings['store_longitude']       ?? STORE_DEFAULT_LNG;

/** Jarak garis lurus (km) antara dua koordinat, rumus Haversine. */
function haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2
       + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 6371.0 * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/** Berat satu produk (kg). Mendukung nama kolom: weight / berat / weight_kg / berat_kg. */
function product_weight_kg(array $row): float
{
    foreach (['weight', 'berat', 'weight_kg', 'berat_kg'] as $col) {
        if (isset($row[$col]) && is_numeric($row[$col]) && (float) $row[$col] > 0) {
            return (float) $row[$col];
        }
    }
    return 0.0;
}

/**
 * Biaya berat proporsional terhadap berat total (bukan per kelipatan penuh).
 * Tarif per kg = shipping_cost_per_weight_step / weight_step_kg, hasil dibulatkan ke atas per Rp100.
 * Contoh (step 5 kg, tarif Rp8.000 => Rp1.600/kg): 0,32 kg = 600, 2 kg = 3.200, 5 kg = 8.000, 12 kg = 19.200.
 */
function calculate_weight_fee(array $settings, float $totalWeightKg): array
{
    $step  = max(0.1, (float) $settings['weight_step_kg']);
    $rate  = (float) $settings['shipping_cost_per_weight_step'];
    // round() mencegah error floating point (mis. 15.0000001 / 5 jadi 4 langkah)
    $steps = $totalWeightKg > 0 ? (int) ceil(round($totalWeightKg / $step, 6)) : 0;
    $cost  = $totalWeightKg > 0
        ? ceil(round(($totalWeightKg / $step) * $rate, 4) / 100) * 100
        : 0.0;

    return [
        'weight_kg' => round($totalWeightKg, 3),
        'steps'     => $steps,
        'cost'      => (float) $cost,
    ];
}

/**
 * Hitung ongkir = ongkir jarak (toko -> alamat) + biaya berat.
 * Ongkir jarak: dibulatkan ke atas per kilometer, max(minimum, km x tarif/km).
 * Jika alamat belum punya titik koordinat, ongkir jarak memakai minimum.
 */
function calculate_shipping(array $settings, ?array $address, float $totalWeightKg = 0.0): array
{
    $minCost = (float) $settings['default_shipping_cost'];
    $perKm   = (float) $settings['shipping_cost_per_km'];
    $weight  = calculate_weight_fee($settings, $totalWeightKg);

    $lat = $address['latitude']  ?? null;
    $lng = $address['longitude'] ?? null;

    if ($address === null || $lat === null || $lat === '' || $lng === null || $lng === '') {
        $km = null;
        $billedKm = null;
        $distanceCost = $minCost;
    } else {
        $kmRaw = haversine_km(
            (float) $settings['store_latitude'], (float) $settings['store_longitude'],
            (float) $lat, (float) $lng
        );
        $km           = round($kmRaw, 1);
        $billedKm     = max(1, (int) ceil($kmRaw));
        $distanceCost = max($minCost, $billedKm * $perKm);
    }

    return [
        'km'            => $km,
        'billed_km'     => $billedKm,
        'distance_cost' => $distanceCost,
        'weight_kg'     => $weight['weight_kg'],
        'weight_steps'  => $weight['steps'],
        'weight_cost'   => $weight['cost'],
        'cost'          => $distanceCost + $weight['cost'],
    ];
}

// Tangani penambahan alamat baru dari halaman checkout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'add_address') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid.');
        header('Location: ' . $urlSendiri);
        exit;
    }

    $label         = trim($_POST['label'] ?? 'Alamat Proyek / Rumah');
    $recipientName = trim($_POST['recipient_name'] ?? '');
    $recipientPhone = trim($_POST['recipient_phone'] ?? '');
    $addressDetail = trim($_POST['address_detail'] ?? '');
    $city          = trim($_POST['city'] ?? '');
    $postalCode    = trim($_POST['postal_code'] ?? '');
    $isDefault     = !empty($_POST['is_default']) ? 1 : 0;
    $latRaw        = $_POST['latitude']  ?? '';
    $lngRaw        = $_POST['longitude'] ?? '';

    if (
        !is_numeric($latRaw) || !is_numeric($lngRaw) ||
        (float) $latRaw < -90  || (float) $latRaw > 90 ||
        (float) $lngRaw < -180 || (float) $lngRaw > 180
    ) {
        set_flash('danger', 'Titik lokasi pengiriman wajib dipilih di peta agar ongkir bisa dihitung.');
        header('Location: ' . $urlSendiri);
        exit;
    }
    $latitude  = round((float) $latRaw, 7);
    $longitude = round((float) $lngRaw, 7);

    if ($recipientName === '' || $recipientPhone === '' || $addressDetail === '' || $city === '') {
        set_flash('danger', 'Nama penerima, nomor HP, detail alamat, dan kota wajib diisi.');
        header('Location: ' . $urlSendiri);
        exit;
    }

    if ($isDefault === 1) {
        $pdo->prepare('UPDATE user_addresses SET is_default = 0 WHERE user_id = :uid')->execute([':uid' => $userId]);
    }

    $stmtNewAddr = $pdo->prepare(
        'INSERT INTO user_addresses (user_id, label, recipient_name, recipient_phone, address_detail, city, postal_code, latitude, longitude, is_default)
         VALUES (:uid, :label, :rname, :rphone, :addr, :city, :postal, :lat, :lng, :def)'
    );
    $stmtNewAddr->execute([
        ':uid'    => $userId,
        ':label'  => $label !== '' ? $label : 'Alamat Baru',
        ':rname'  => $recipientName,
        ':rphone' => $recipientPhone,
        ':addr'   => $addressDetail,
        ':city'   => $city,
        ':postal' => $postalCode !== '' ? $postalCode : null,
        ':lat'    => $latitude,
        ':lng'    => $longitude,
        ':def'    => $isDefault,
    ]);

    set_flash('success', 'Alamat pengiriman baru berhasil ditambahkan.');
    header('Location: checkout.php?' . $queryMode . 'address_id=' . (int) $pdo->lastInsertId());
    exit;
}

// Tangani penghapusan alamat dari halaman checkout
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'delete_address') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid.');
        header('Location: ' . $urlSendiri);
        exit;
    }

    $deleteId = (int) ($_POST['delete_address_id'] ?? 0);

    $stmtOwn = $pdo->prepare('SELECT id, is_default FROM user_addresses WHERE id = :id AND user_id = :uid LIMIT 1');
    $stmtOwn->execute([':id' => $deleteId, ':uid' => $userId]);
    $ownAddress = $stmtOwn->fetch();

    if (!$ownAddress) {
        set_flash('danger', 'Alamat tidak ditemukan.');
        header('Location: ' . $urlSendiri);
        exit;
    }

    try {
        $pdo->beginTransaction();

        // Pesanan lama tetap menyimpan salinan teks alamatnya, jadi referensi id boleh dilepas
        $pdo->prepare('UPDATE orders SET address_id = NULL WHERE address_id = :aid AND user_id = :uid')
            ->execute([':aid' => $deleteId, ':uid' => $userId]);

        $pdo->prepare('DELETE FROM user_addresses WHERE id = :id AND user_id = :uid')
            ->execute([':id' => $deleteId, ':uid' => $userId]);

        // Jika yang dihapus adalah alamat utama, jadikan alamat terbaru yang tersisa sebagai utama
        if ((int) $ownAddress['is_default'] === 1) {
            $pdo->prepare('UPDATE user_addresses SET is_default = 1 WHERE user_id = :uid ORDER BY id DESC LIMIT 1')
                ->execute([':uid' => $userId]);
        }

        $pdo->commit();
        set_flash('success', 'Alamat pengiriman berhasil dihapus.');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Delete address error: ' . $e->getMessage());
        set_flash('danger', 'Alamat gagal dihapus. Silakan coba lagi.');
    }

    header('Location: ' . $urlSendiri);
    exit;
}

// Ambil isi keranjang
if ($beliSekarang) {
    // Beli Sekarang: hanya satu produk, jumlah dari beli-sekarang.php
    $stmtCart = $pdo->prepare(
        'SELECT p.*, :qty AS qty, p.id AS product_id
         FROM products p
         WHERE p.id = :pid
         LIMIT 1'
    );
    $stmtCart->execute([
        ':qty' => (int) $beliSekarang['qty'],
        ':pid' => (int) $beliSekarang['product_id'],
    ]);
} else {
    $stmtCart = $pdo->prepare(
        'SELECT p.*, ci.qty, p.id AS product_id, p.sku, p.name, p.unit, p.price,
                p.wholesale_price, p.wholesale_min_qty, p.stock, p.status, p.image
         FROM cart_items ci
         INNER JOIN products p ON p.id = ci.product_id
         WHERE ci.user_id = :uid
         ORDER BY ci.created_at DESC'
    );
    $stmtCart->execute([':uid' => $userId]);
}
$cartRows = $stmtCart->fetchAll();

if (empty($cartRows)) {
    unset($_SESSION['beli_sekarang']);
    set_flash('warning', $beliSekarang ? 'Produk tidak ditemukan.' : 'Keranjang belanja Anda kosong. Silakan pilih produk terlebih dahulu.');
    header('Location: ../katalog.php');
    exit;
}

$checkoutItems = [];
$subtotal      = 0.0;
$totalQty      = 0;
$totalWeight   = 0.0;

foreach ($cartRows as $row) {
    $qty   = (int) $row['qty'];
    $stock = (int) $row['stock'];

    if ($row['status'] !== 'aktif' || $stock < $qty || $qty <= 0) {
        set_flash('warning', 'Stok untuk "' . $row['name'] . '" telah berubah. Silakan periksa kembali keranjang Anda.');
        header('Location: ' . ($beliSekarang ? '../katalog.php' : 'keranjang.php'));
        exit;
    }

    $unitPrice = (float) $row['price'];
    if (
        !empty($row['wholesale_price']) &&
        !empty($row['wholesale_min_qty']) &&
        $qty >= (int) $row['wholesale_min_qty']
    ) {
        $unitPrice = (float) $row['wholesale_price'];
    }

    $lineSubtotal = $unitPrice * $qty;
    $subtotal    += $lineSubtotal;
    $totalQty    += $qty;

    $lineWeight   = product_weight_kg($row) * $qty;
    $totalWeight += $lineWeight;
    $row['line_weight'] = $lineWeight;

    $row['unit_price']    = $unitPrice;
    $row['line_subtotal'] = $lineSubtotal;
    $checkoutItems[]      = $row;
}

// Biaya berat (sama untuk semua alamat)
$weightInfo = calculate_weight_fee($storeSettings, $totalWeight);

// Ambil daftar alamat pelanggan
$stmtAddresses = $pdo->prepare(
    'SELECT * FROM user_addresses WHERE user_id = :uid ORDER BY is_default DESC, id DESC'
);
$stmtAddresses->execute([':uid' => $userId]);
$addresses = $stmtAddresses->fetchAll();

$selectedAddressId = isset($_GET['address_id']) && ctype_digit((string) $_GET['address_id'])
    ? (int) $_GET['address_id']
    : (!empty($addresses) ? (int) $addresses[0]['id'] : 0);

// Hitung ongkir untuk setiap alamat (jarak toko -> alamat)
$shippingByAddress = [];
foreach ($addresses as $a) {
    $shippingByAddress[(int) $a['id']] = calculate_shipping($storeSettings, $a, $totalWeight);
}
$currentShipping = $shippingByAddress[$selectedAddressId] ?? calculate_shipping($storeSettings, null, $totalWeight);
$shippingCost    = $currentShipping['cost'];
$grandTotal      = $subtotal + $shippingCost;

// Tangani aksi "Pesan Sekarang"
$errorMsg = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'place_order') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Token keamanan tidak valid. Silakan muat ulang halaman.';
    } else {
        $addressId     = (int) ($_POST['address_id'] ?? 0);
        $paymentMethod = (string) ($_POST['payment_method'] ?? '');
        $notes         = trim((string) ($_POST['notes'] ?? ''));
        $deliveryMethod = (string) ($_POST['delivery_method'] ?? 'delivery');
        if (!in_array($deliveryMethod, ['delivery', 'pickup'], true)) {
            $deliveryMethod = 'delivery';
        }
        // Ambil sendiri di toko = tanpa ongkir. Ongkir kirim dihitung ulang di server dari jarak alamat.
        $orderShipping = 0.0;
        $orderDistance = null;
        $orderWeightKg   = round($totalWeight, 3);
        $orderWeightCost = 0.0;

        $allowedPayments = ['cash', 'qris', 'transfer_bca'];
        if (!in_array($paymentMethod, $allowedPayments, true)) {
            $errorMsg = 'Silakan pilih metode pembayaran yang valid (Cash, QRIS, atau Transfer BCA).';
        } elseif ($deliveryMethod === 'delivery' && $addressId <= 0) {
            $errorMsg = 'Silakan pilih atau tambahkan alamat pengiriman terlebih dahulu.';
        } else {
            // Validasi kepemilikan alamat
            $pickedAddress = false;
            if ($deliveryMethod === 'delivery') {
                $stmtPickAddr = $pdo->prepare('SELECT * FROM user_addresses WHERE id = :aid AND user_id = :uid LIMIT 1');
                $stmtPickAddr->execute([':aid' => $addressId, ':uid' => $userId]);
                $pickedAddress = $stmtPickAddr->fetch();
            }

            if ($deliveryMethod === 'delivery' && !$pickedAddress) {
                $errorMsg = 'Alamat pengiriman tidak ditemukan.';
            } else {
                if ($deliveryMethod === 'delivery') {
                    $calc          = calculate_shipping($storeSettings, $pickedAddress, $totalWeight);
                    $orderShipping = (float) $calc['cost'];
                    $orderDistance = $calc['km'];
                    $orderWeightCost = (float) $calc['weight_cost'];
                }

                try {
                    $pdo->beginTransaction();

                    // Kunci baris produk untuk memastikan stok aman saat transaksi bersamaan
                    $stmtLock = $pdo->prepare(
                        'SELECT id, sku, name, price, wholesale_price, wholesale_min_qty, stock, status
                         FROM products WHERE id = :pid FOR UPDATE'
                    );

                    $verifiedItems = [];
                    $finalSubtotal = 0.0;

                    foreach ($checkoutItems as $ci) {
                        $stmtLock->execute([':pid' => (int) $ci['product_id']]);
                        $prodLock = $stmtLock->fetch();

                        if (!$prodLock || $prodLock['status'] !== 'aktif' || (int) $prodLock['stock'] < (int) $ci['qty']) {
                            throw new RuntimeException('Stok produk "' . $ci['name'] . '" tidak mencukupi.');
                        }

                        $qty = (int) $ci['qty'];
                        $price = (float) $prodLock['price'];
                        if (
                            !empty($prodLock['wholesale_price']) &&
                            !empty($prodLock['wholesale_min_qty']) &&
                            $qty >= (int) $prodLock['wholesale_min_qty']
                        ) {
                            $price = (float) $prodLock['wholesale_price'];
                        }

                        $lineTotal = $price * $qty;
                        $finalSubtotal += $lineTotal;

                        $verifiedItems[] = [
                            'product_id'   => (int) $prodLock['id'],
                            'product_name' => (string) $prodLock['name'],
                            'product_sku'  => (string) $prodLock['sku'],
                            'unit_price'   => $price,
                            'qty'          => $qty,
                            'subtotal'     => $lineTotal,
                        ];
                    }

                    $finalTotal   = $finalSubtotal + $orderShipping;
                    $invoiceCode  = 'INV' . date('YmdHis') . random_int(10, 99);
                    $paymentState = ($paymentMethod === 'cash') ? 'belum_bayar' : 'menunggu_verifikasi';

                    if ($deliveryMethod === 'delivery') {
                        $shipAddressId = (int) $pickedAddress['id'];
                        $shipRecipient = $pickedAddress['recipient_name'];
                        $shipPhone     = $pickedAddress['recipient_phone'];
                        $shipCity      = $pickedAddress['city'];
                        $fullAddressText = $pickedAddress['address_detail']
                            . (!empty($pickedAddress['postal_code']) ? ' (' . $pickedAddress['postal_code'] . ')' : '');
                    } else {
                        // Ambil sendiri: tidak butuh alamat pengiriman
                        $shipAddressId = null;
                        $shipRecipient = (string) ($_SESSION['user_name'] ?? 'Pelanggan');
                        $shipPhone     = (string) ($_SESSION['user_phone'] ?? '-');
                        $shipCity      = '-';
                        $fullAddressText = 'Diambil sendiri di toko';
                    }

                    $stmtOrder = $pdo->prepare(
                        'INSERT INTO orders (
                            invoice_code, user_id, address_id,
                            shipping_recipient, shipping_phone, shipping_address, shipping_city,
                            delivery_method, payment_method, payment_status, order_status,
                            subtotal, shipping_cost, shipping_distance_km, total_weight_kg, shipping_weight_cost, total_amount, notes
                         ) VALUES (
                            :inv, :uid, :aid,
                            :rec, :phone, :addr, :city,
                            :dmethod, :pmethod, :pstatus, "menunggu_konfirmasi",
                            :sub, :ship, :dist, :wkg, :wcost, :tot, :notes
                         )'
                    );
                    $stmtOrder->execute([
                        ':inv'     => $invoiceCode,
                        ':uid'     => $userId,
                        ':aid'     => $shipAddressId,
                        ':rec'     => $shipRecipient,
                        ':phone'   => $shipPhone,
                        ':addr'    => $fullAddressText,
                        ':city'    => $shipCity,
                        ':dmethod' => $deliveryMethod,
                        ':pmethod' => $paymentMethod,
                        ':pstatus' => $paymentState,
                        ':sub'     => $finalSubtotal,
                        ':ship'    => $orderShipping,
                        ':dist'    => $orderDistance,
                        ':wkg'     => $orderWeightKg,
                        ':wcost'   => $orderWeightCost,
                        ':tot'     => $finalTotal,
                        ':notes'   => $notes !== '' ? $notes : null,
                    ]);

                    $orderId = (int) $pdo->lastInsertId();

                    $stmtOrderItem = $pdo->prepare(
                        'INSERT INTO order_items (order_id, product_id, product_name, product_sku, unit_price, qty, subtotal)
                         VALUES (:oid, :pid, :pname, :psku, :uprice, :qty, :sub)'
                    );
                    $stmtDecStock = $pdo->prepare(
                        'UPDATE products SET stock = stock - :qty WHERE id = :pid'
                    );

                    foreach ($verifiedItems as $vi) {
                        $stmtOrderItem->execute([
                            ':oid'    => $orderId,
                            ':pid'    => $vi['product_id'],
                            ':pname'  => $vi['product_name'],
                            ':psku'   => $vi['product_sku'],
                            ':uprice' => $vi['unit_price'],
                            ':qty'    => $vi['qty'],
                            ':sub'    => $vi['subtotal'],
                        ]);

                        $stmtDecStock->execute([
                            ':qty' => $vi['qty'],
                            ':pid' => $vi['product_id'],
                        ]);
                    }

                    // Kosongkan keranjang belanja pelanggan (kecuali mode Beli Sekarang: keranjang dibiarkan utuh)
                    if (!$beliSekarang) {
                        $pdo->prepare('DELETE FROM cart_items WHERE user_id = :uid')->execute([':uid' => $userId]);
                        $_SESSION['cart'] = [];
                    }

                    $pdo->commit();
                    unset($_SESSION['beli_sekarang']);

                    set_flash('success', 'Pesanan #' . $invoiceCode . ' berhasil dibuat! Silakan pantau statusnya di halaman Pesanan Saya.');
                    header('Location: pesanan.php?highlight=' . urlencode($invoiceCode));
                    exit;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errorMsg = $e instanceof RuntimeException
                        ? $e->getMessage()
                        : 'Terjadi kesalahan saat memproses pesanan. Silakan coba lagi.';
                }
            }
        }
    }
}

$selectedDelivery = (($_POST['delivery_method'] ?? 'delivery') === 'pickup') ? 'pickup' : 'delivery';
$flash     = get_flash();
$pageTitle = 'Checkout & Konfirmasi Pesanan - ' . STORE_NAME;
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body class="bg-light text-dark d-flex flex-column min-vh-100">

<header class="sticky-top bg-white border-bottom shadow-2xs">
    <nav class="navbar navbar-expand-lg py-3">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="../index.php">
                <span class="brand-badge bg-primary text-white fw-bold rounded-2 px-2 py-1">
                    <i class="bi bi-hammer"></i>
                </span>
                <span class="lh-1">
                    <span class="fw-bold text-primary d-block fs-5"><?= htmlspecialchars(STORE_SHORT_NAME) ?></span>
                    <span class="text-secondary fw-semibold" style="font-size: 0.65rem; letter-spacing: 0.4px;">
                        <?= htmlspecialchars(STORE_TAGLINE) ?>
                    </span>
                </span>
            </a>

            <div class="d-flex align-items-center gap-3 ms-auto">
                <a href="<?= htmlspecialchars($urlKembali) ?>" class="btn btn-outline-secondary btn-sm fw-semibold">
                    <i class="bi bi-arrow-left me-1"></i> <?= htmlspecialchars($labelKembali) ?>
                </a>
                <a href="akun.php" class="btn btn-outline-primary rounded-circle d-flex align-items-center justify-content-center"
                   style="width: 40px; height: 40px;" title="Akun Saya">
                    <i class="bi bi-person fs-5"></i>
                </a>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1 py-4 py-lg-5">
    <div class="container">
        <div class="mb-4">
            <h1 class="h3 fw-bold text-dark mb-1">Checkout Pesanan</h1>
            <p class="small text-muted mb-0">Pilih cara pengambilan, lengkapi alamat (jika dikirim), dan pilih metode pembayaran sebelum konfirmasi pesanan</p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <?php if ($errorMsg): ?>
            <div class="alert alert-danger alert-dismissible fade show shadow-2xs" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($errorMsg) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <form action="checkout.php" method="POST" id="checkoutForm">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="form_action" value="place_order">
            <?php if ($beliSekarang): ?><input type="hidden" name="mode" value="beli_sekarang"><?php endif; ?>

            <div class="row g-4">
                <!-- Kolom Kiri: Alamat Pengiriman & Metode Pembayaran -->
                <div class="col-lg-7">
                    <!-- 1. Metode Pengambilan -->
                    <div class="card border rounded-4 bg-white shadow-2xs p-4 mb-4">
                        <h2 class="h5 fw-bold text-dark mb-3">
                            <i class="bi bi-truck text-primary me-2"></i>Metode Pengambilan
                        </h2>
                        <div class="row g-3">
                            <div class="col-sm-6">
                                <label class="border rounded-3 p-3 d-flex align-items-start gap-3 bg-white h-100 delivery-option">
                                    <input type="radio" name="delivery_method" value="delivery"
                                           class="form-check-input mt-1 delivery-radio" <?= $selectedDelivery === 'delivery' ? 'checked' : '' ?>>
                                    <div>
                                        <div class="fw-bold text-dark"><i class="bi bi-truck text-primary me-1"></i> Dikirim</div>
                                        <p class="small text-muted mb-0 mt-1">
                                            Barang diantar ke alamat Anda. Ongkos kirim dihitung per kilometer
                                            (<?= format_rupiah($storeSettings['shipping_cost_per_km']) ?>/km, minimum <?= format_rupiah($storeSettings['default_shipping_cost']) ?>), ditambah biaya berat sebesar
                                            <?= format_rupiah($storeSettings['shipping_cost_per_weight_step']) ?> per <?= rtrim(rtrim(number_format((float) $storeSettings['weight_step_kg'], 1, ',', '.'), '0'), ',') ?> kg (dihitung sesuai berat).
                                        </p>
                                    </div>
                                </label>
                            </div>
                            <div class="col-sm-6">
                                <label class="border rounded-3 p-3 d-flex align-items-start gap-3 bg-white h-100 delivery-option">
                                    <input type="radio" name="delivery_method" value="pickup"
                                           class="form-check-input mt-1 delivery-radio" <?= $selectedDelivery === 'pickup' ? 'checked' : '' ?>>
                                    <div>
                                        <div class="fw-bold text-dark"><i class="bi bi-shop text-primary me-1"></i> Ambil Sendiri</div>
                                        <p class="small text-muted mb-0 mt-1">
                                            Ambil langsung di toko. Gratis ongkos kirim, tidak perlu alamat.
                                        </p>
                                    </div>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Alamat Pengiriman -->
                    <div class="card border rounded-4 bg-white shadow-2xs p-4 mb-4" id="addressSection">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <h2 class="h5 fw-bold text-dark mb-0">
                                <i class="bi bi-geo-alt text-primary me-2"></i>Alamat Pengiriman
                            </h2>
                            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold"
                                    data-bs-toggle="modal" data-bs-target="#modalAddAddress">
                                <i class="bi bi-plus-lg me-1"></i> Alamat Baru
                            </button>
                        </div>

                        <?php if (empty($addresses)): ?>
                            <div class="p-4 rounded-3 bg-light border text-center">
                                <p class="small text-muted mb-3">Belum ada alamat pengiriman tersimpan di akun Anda.</p>
                                <button type="button" class="btn btn-primary btn-sm fw-semibold"
                                        data-bs-toggle="modal" data-bs-target="#modalAddAddress">
                                    + Tambah Alamat Pengiriman
                                </button>
                            </div>
                        <?php else: ?>
                            <div class="d-grid gap-3">
                                <?php foreach ($addresses as $addr): ?>
                                    <?php $checked = ((int) $addr['id'] === $selectedAddressId); ?>
                                    <?php $ship = $shippingByAddress[(int) $addr['id']]; ?>
                                    <label class="border rounded-3 p-3 d-flex align-items-start gap-3 cursor-pointer address-option <?= $checked ? 'border-primary bg-primary-subtle' : 'bg-white' ?>">
                                        <input type="radio" name="address_id" value="<?= (int) $addr['id'] ?>"
                                               class="form-check-input mt-1 address-radio" <?= $checked ? 'checked' : '' ?> required>
                                        <div class="flex-grow-1">
                                            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                                <span class="fw-bold text-dark"><?= htmlspecialchars($addr['label']) ?></span>
                                                <?php if ((int) $addr['is_default'] === 1): ?>
                                                    <span class="badge bg-primary text-white">Utama</span>
                                                <?php endif; ?>
                                            </div>
                                            <div class="small fw-semibold text-dark">
                                                <?= htmlspecialchars($addr['recipient_name']) ?> &bull; <?= htmlspecialchars($addr['recipient_phone']) ?>
                                            </div>
                                            <div class="small text-secondary mt-1">
                                                <?= htmlspecialchars($addr['address_detail']) ?>, <?= htmlspecialchars($addr['city']) ?>
                                                <?= !empty($addr['postal_code']) ? ' ' . htmlspecialchars($addr['postal_code']) : '' ?>
                                            </div>
                                            <div class="small mt-2">
                                                <?php if ($ship['km'] !== null): ?>
                                                    <span class="badge text-bg-light border">
                                                        <i class="bi bi-signpost-2 me-1"></i><?= number_format($ship['km'], 1, ',', '.') ?> km
                                                    </span>
                                                    <span class="fw-semibold text-primary ms-1">Ongkir <?= format_rupiah($ship['cost']) ?></span>
                                                <?php else: ?>
                                                    <span class="text-warning-emphasis">
                                                        <i class="bi bi-exclamation-circle me-1"></i>Titik lokasi belum diatur, dikenakan ongkir minimum <?= format_rupiah($ship['cost']) ?>.
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <button type="submit" form="formDeleteAddress" name="delete_address_id"
                                                value="<?= (int) $addr['id'] ?>"
                                                class="btn btn-outline-danger btn-sm flex-shrink-0 btn-delete-address"
                                                title="Hapus alamat ini"
                                                data-label="<?= htmlspecialchars($addr['label'], ENT_QUOTES) ?>">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <!-- 3. Metode Pembayaran (Cash, QRIS, Transfer BCA) -->
                    <div class="card border rounded-4 bg-white shadow-2xs p-4 mb-4">
                        <h2 class="h5 fw-bold text-dark mb-3">
                            <i class="bi bi-wallet2 text-primary me-2"></i>Metode Pembayaran
                        </h2>

                        <div class="d-grid gap-3">
                            <!-- Cash -->
                            <label class="border rounded-3 p-3 d-flex align-items-start gap-3 bg-white">
                                <input type="radio" name="payment_method" value="cash" class="form-check-input mt-1 payment-radio" checked required>
                                <div class="flex-grow-1">
                                    <div class="fw-bold text-dark">
                                        <i class="bi bi-cash-stack text-primary me-1"></i> Cash (Bayar di Tempat / Toko)
                                    </div>
                                    <p class="small text-muted mb-0 mt-1">
                                        Pembayaran tunai langsung saat barang diterima di lokasi atau saat pengambilan di toko.
                                    </p>
                                </div>
                            </label>

                            <!-- QRIS -->
                            <label class="border rounded-3 p-3 d-flex align-items-start gap-3 bg-white">
                                <input type="radio" name="payment_method" value="qris" class="form-check-input mt-1 payment-radio" required>
                                <div class="flex-grow-1">
                                    <div class="fw-bold text-dark">
                                        <i class="bi bi-qr-code-scan text-primary me-1"></i> QRIS
                                    </div>
                                    <p class="small text-muted mb-0 mt-1">
                                        <?= htmlspecialchars($storeSettings['qris_info']) ?>
                                    </p>
                                </div>
                            </label>

                            <!-- Transfer BCA -->
                            <label class="border rounded-3 p-3 d-flex align-items-start gap-3 bg-white">
                                <input type="radio" name="payment_method" value="transfer_bca" class="form-check-input mt-1 payment-radio" required>
                                <div class="flex-grow-1">
                                    <div class="fw-bold text-dark">
                                        <i class="bi bi-bank text-primary me-1"></i> Transfer BCA
                                    </div>
                                    <p class="small text-muted mb-0 mt-1">
                                        No. Rekening BCA: <strong class="text-dark"><?= htmlspecialchars($storeSettings['bca_account_number']) ?></strong>
                                        a.n. <strong class="text-dark"><?= htmlspecialchars($storeSettings['bca_account_holder']) ?></strong>
                                    </p>
                                </div>
                            </label>
                        </div>

                        <div class="mt-4">
                            <label for="notes" class="form-label small fw-semibold text-dark">
                                Catatan Pengiriman / Proyek (Opsional)
                            </label>
                            <textarea id="notes" name="notes" rows="2" class="form-control"
                                      placeholder="Contoh: Kirim pagi hari, titip ke mandor proyek di gerbang depan..."></textarea>
                        </div>
                    </div>
                </div>

                <!-- Kolom Kanan: Ringkasan Pesanan & Tombol Pesan Sekarang -->
                <div class="col-lg-5">
                    <div class="card border rounded-4 bg-white shadow-2xs p-4 sticky-lg-top" style="top: 88px;">
                        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                            <h2 class="h5 fw-bold text-dark mb-0">Ringkasan Pesanan</h2>
                            <a href="<?= htmlspecialchars($urlKembali) ?>" class="small text-decoration-none fw-semibold text-primary">Ubah</a>
                        </div>

                        <div class="d-grid gap-3 mb-3 pb-3 border-bottom" style="max-height: 290px; overflow-y: auto;">
                            <?php foreach ($checkoutItems as $item): ?>
                                <div class="d-flex justify-content-between align-items-start gap-2">
                                    <div>
                                        <div class="fw-semibold text-dark small"><?= htmlspecialchars($item['name']) ?></div>
                                        <div class="text-muted" style="font-size: 0.8rem;">
                                            <?= (int) $item['qty'] ?> x <?= format_rupiah($item['unit_price']) ?> (<?= htmlspecialchars($item['unit']) ?>)<?php if ($item['line_weight'] > 0): ?> &bull; <?= rtrim(rtrim(number_format($item['line_weight'], 2, ',', '.'), '0'), ',') ?> kg<?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="fw-semibold text-dark small text-nowrap">
                                        <?= format_rupiah($item['line_subtotal']) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>

                        <div class="d-grid gap-2 small mb-3 pb-3 border-bottom">
                            <div class="d-flex justify-content-between text-secondary">
                                <span>Subtotal (<?= (int) $totalQty ?> item)</span>
                                <span class="fw-semibold text-dark"><?= format_rupiah($subtotal) ?></span>
                            </div>
                            <div class="d-flex justify-content-between text-secondary">
                                <span id="shippingLabel">Ongkos Kirim Jarak</span>
                                <span class="fw-semibold text-dark" id="shippingValue"><?= format_rupiah($currentShipping['distance_cost']) ?></span>
                            </div>
                            <div class="d-flex justify-content-between text-secondary <?= $weightInfo['weight_kg'] > 0 ? '' : 'd-none' ?>" id="weightRow">
                                <span id="weightLabel">Biaya Berat (<?= rtrim(rtrim(number_format($weightInfo['weight_kg'], 2, ',', '.'), '0'), ',') ?> kg)</span>
                                <span class="fw-semibold text-dark" id="weightValue"><?= format_rupiah($weightInfo['cost']) ?></span>
                            </div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center mb-4">
                            <span class="fw-bold text-dark">Total Pembayaran</span>
                            <span class="fs-4 fw-bold text-primary" id="grandTotalValue"><?= format_rupiah($grandTotal) ?></span>
                        </div>

                        <div class="form-check mb-4">
                            <input class="form-check-input" type="checkbox" id="confirmOrderCheck" required>
                            <label class="form-check-label small text-secondary" for="confirmOrderCheck">
                                Saya telah memeriksa daftar produk, alamat pengiriman, dan metode pembayaran dengan benar.
                            </label>
                        </div>

                        <button type="submit" class="btn btn-primary btn-lg w-100 fw-semibold" id="btnPlaceOrder">
                            Pesan Sekarang <i class="bi bi-arrow-right ms-1"></i>
                        </button>
                    </div>
                </div>
            </div>
        </form>

        <!-- Form hapus alamat (terpisah dari form checkout; tombol di kartu alamat memakai atribut form=...) -->
        <form action="checkout.php" method="POST" id="formDeleteAddress" class="d-none">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="form_action" value="delete_address">
            <?php if ($beliSekarang): ?><input type="hidden" name="mode" value="beli_sekarang"><?php endif; ?>
        </form>
    </div>
</main>

<!-- Modal Tambah Alamat Baru -->
<div class="modal fade" id="modalAddAddress" tabindex="-1" aria-labelledby="modalAddAddressLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="checkout.php" method="POST" id="formAddAddress">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                <input type="hidden" name="form_action" value="add_address">
                <?php if ($beliSekarang): ?><input type="hidden" name="mode" value="beli_sekarang"><?php endif; ?>

                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold" id="modalAddAddressLabel">Tambah Alamat Pengiriman</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body d-grid gap-3">
                    <div>
                        <label class="form-label small fw-semibold">Label Alamat</label>
                        <input type="text" name="label" class="form-control" placeholder="Contoh: Rumah, Proyek Cluster Melati" required>
                    </div>
                    <div class="row g-2">
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold">Nama Penerima *</label>
                            <input type="text" name="recipient_name" class="form-control"
                                   value="<?= htmlspecialchars($_SESSION['user_name'] ?? '') ?>" required>
                        </div>
                        <div class="col-sm-6">
                            <label class="form-label small fw-semibold">No. HP / WhatsApp *</label>
                            <input type="text" name="recipient_phone" class="form-control"
                                   value="<?= htmlspecialchars($_SESSION['user_phone'] ?? '') ?>" required>
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold">Alamat Lengkap &amp; Patokan *</label>
                        <textarea name="address_detail" rows="2" class="form-control"
                                  placeholder="Nama jalan, nomor rumah/kavling, RT/RW, patokan lokasi" required></textarea>
                    </div>
                    <div class="row g-2">
                        <div class="col-sm-8">
                            <label class="form-label small fw-semibold">Kota / Kabupaten *</label>
                            <input type="text" name="city" class="form-control" placeholder="Contoh: Kota Depok" required>
                        </div>
                        <div class="col-sm-4">
                            <label class="form-label small fw-semibold">Kode Pos</label>
                            <input type="text" name="postal_code" class="form-control" placeholder="16513">
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold">Titik Lokasi Pengiriman *</label>
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" id="btnLocateMe">
                                <i class="bi bi-crosshair me-1"></i> Gunakan Lokasi Saya
                            </button>
                            <span class="small text-muted">atau klik peta untuk menandai lokasi pengantaran</span>
                        </div>
                        <div id="addrMap" class="rounded-3 border" style="height: 260px;"></div>
                        <input type="hidden" name="latitude" id="addrLat">
                        <input type="hidden" name="longitude" id="addrLng">
                        <div class="form-text" id="addrMapInfo">Belum ada titik dipilih.</div>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_default" id="setDefaultAddr" value="1">
                        <label class="form-check-label small" for="setDefaultAddr">Jadikan sebagai alamat utama</label>
                    </div>
                </div>

                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Simpan Alamat</button>
                </div>
            </form>
        </div>
    </div>
</div>

<footer class="text-white py-4 mt-auto" style="background-color: #0b2545;">
    <div class="container text-center small text-white-50">
        &copy; <?= date('Y') ?> <?= htmlspecialchars(STORE_NAME) ?>. Semua Hak Dilindungi.
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
(function () {
    var subtotal      = <?= json_encode((float) $subtotal) ?>;
    var minShipping   = <?= json_encode((float) $storeSettings['default_shipping_cost']) ?>;
    var perKm         = <?= json_encode((float) $storeSettings['shipping_cost_per_km']) ?>;
    var storeLat      = <?= json_encode((float) $storeSettings['store_latitude']) ?>;
    var storeLng      = <?= json_encode((float) $storeSettings['store_longitude']) ?>;
    var shippingMap   = <?= json_encode($shippingByAddress, JSON_FORCE_OBJECT) ?>;
    var hasAddress    = <?= empty($addresses) ? 'false' : 'true' ?>;
    var weightCost    = <?= json_encode((float) $weightInfo['cost']) ?>;
    var totalWeight   = <?= json_encode((float) $weightInfo['weight_kg']) ?>;

    var addressSection = document.getElementById('addressSection');
    var addressRadios  = document.querySelectorAll('input[name="address_id"]');
    var shippingLabel  = document.getElementById('shippingLabel');
    var shippingValue  = document.getElementById('shippingValue');
    var weightRow      = document.getElementById('weightRow');
    var weightLabel    = document.getElementById('weightLabel');
    var weightValue    = document.getElementById('weightValue');
    var grandTotal     = document.getElementById('grandTotalValue');
    var btnOrder       = document.getElementById('btnPlaceOrder');

    function rupiah(n) {
        return 'Rp ' + Math.round(n).toLocaleString('id-ID');
    }

    function fmtKg(n) {
        return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 2 });
    }

    function currentShipping() {
        var r = document.querySelector('input[name="address_id"]:checked');
        if (r && shippingMap[r.value]) { return shippingMap[r.value]; }
        return {
            km: null, distance_cost: minShipping, weight_kg: totalWeight,
            weight_cost: weightCost, cost: minShipping + weightCost
        };
    }

    function applyDelivery() {
        var pickup = document.querySelector('input[name="delivery_method"]:checked').value === 'pickup';
        var ship   = currentShipping();
        var cost   = pickup ? 0 : ship.cost;

        addressSection.classList.toggle('d-none', pickup);
        addressRadios.forEach(function (r) { r.disabled = pickup; });

        if (pickup) {
            shippingLabel.textContent = 'Ongkos Kirim (Ambil di Toko)';
            shippingValue.textContent = 'Gratis';
            weightRow.classList.add('d-none');
        } else {
            shippingLabel.textContent = ship.km !== null
                ? 'Ongkos Kirim Jarak (' + Number(ship.km).toLocaleString('id-ID') + ' km)'
                : 'Ongkos Kirim Jarak';
            shippingValue.textContent = rupiah(ship.distance_cost);
            weightRow.classList.toggle('d-none', !(ship.weight_kg > 0));
            weightLabel.textContent = 'Biaya Berat (' + fmtKg(ship.weight_kg) + ' kg)';
            weightValue.textContent = rupiah(ship.weight_cost);
        }
        grandTotal.textContent = rupiah(subtotal + cost);

        btnOrder.disabled = !pickup && !hasAddress;

        document.querySelectorAll('.delivery-option').forEach(function (el) {
            var on = el.querySelector('input').checked;
            el.classList.toggle('border-primary', on);
            el.classList.toggle('bg-primary-subtle', on);
        });
        document.querySelectorAll('.address-option').forEach(function (el) {
            var on = el.querySelector('input').checked;
            el.classList.toggle('border-primary', on);
            el.classList.toggle('bg-primary-subtle', on);
            el.classList.toggle('bg-white', !on);
        });
    }

    document.querySelectorAll('.delivery-radio, .address-radio').forEach(function (r) {
        r.addEventListener('change', applyDelivery);
    });
    applyDelivery();

    // Konfirmasi sebelum menghapus alamat
    document.querySelectorAll('.btn-delete-address').forEach(function (btn) {
        btn.addEventListener('click', function (e) {
            if (!confirm('Hapus alamat "' + btn.getAttribute('data-label') + '"?')) {
                e.preventDefault();
            }
        });
    });

    // ---------- Peta pemilih lokasi (modal Alamat Baru) ----------
    var modalEl = document.getElementById('modalAddAddress');
    var latInput = document.getElementById('addrLat');
    var lngInput = document.getElementById('addrLng');
    var mapInfo  = document.getElementById('addrMapInfo');
    var map = null, marker = null;

    function haversine(lat1, lng1, lat2, lng2) {
        var toRad = Math.PI / 180;
        var dLat = (lat2 - lat1) * toRad, dLng = (lng2 - lng1) * toRad;
        var a = Math.sin(dLat / 2) * Math.sin(dLat / 2) +
                Math.cos(lat1 * toRad) * Math.cos(lat2 * toRad) *
                Math.sin(dLng / 2) * Math.sin(dLng / 2);
        return 6371 * 2 * Math.atan2(Math.sqrt(a), Math.sqrt(1 - a));
    }

    function setPoint(lat, lng, pan) {
        latInput.value = lat.toFixed(7);
        lngInput.value = lng.toFixed(7);
        if (!marker) { marker = L.marker([lat, lng]).addTo(map); }
        else { marker.setLatLng([lat, lng]); }
        if (pan) { map.setView([lat, lng], Math.max(map.getZoom(), 15)); }

        var km     = haversine(storeLat, storeLng, lat, lng);
        var billed = Math.max(1, Math.ceil(km));
        var cost   = Math.max(minShipping, billed * perKm) + weightCost;
        mapInfo.textContent = 'Jarak dari toko ± ' + km.toFixed(1).replace('.', ',') +
                              ' km → perkiraan ongkir ' + rupiah(cost) +
                              (weightCost > 0 ? ' (sudah termasuk biaya berat)' : '');
    }

    modalEl.addEventListener('shown.bs.modal', function () {
        if (!map) {
            map = L.map('addrMap').setView([storeLat, storeLng], 13);
            L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19,
                attribution: '&copy; OpenStreetMap'
            }).addTo(map);
            L.circleMarker([storeLat, storeLng], {
                radius: 8, color: '#0d6efd', fillColor: '#0d6efd', fillOpacity: 0.9
            }).addTo(map).bindTooltip('Lokasi Toko');
            map.on('click', function (e) { setPoint(e.latlng.lat, e.latlng.lng, false); });
        }
        setTimeout(function () { map.invalidateSize(); }, 50);
    });

    document.getElementById('btnLocateMe').addEventListener('click', function () {
        if (!navigator.geolocation) { alert('Browser Anda tidak mendukung deteksi lokasi.'); return; }
        navigator.geolocation.getCurrentPosition(function (pos) {
            setPoint(pos.coords.latitude, pos.coords.longitude, true);
        }, function () {
            alert('Lokasi tidak dapat dideteksi. Silakan klik peta untuk menandai lokasi pengantaran.');
        });
    });

    document.getElementById('formAddAddress').addEventListener('submit', function (e) {
        if (!latInput.value || !lngInput.value) {
            e.preventDefault();
            mapInfo.textContent = 'Titik lokasi wajib dipilih di peta.';
            mapInfo.classList.add('text-danger');
        }
    });
})();
</script>
</body>
</html>
