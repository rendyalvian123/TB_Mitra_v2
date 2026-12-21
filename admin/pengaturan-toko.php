<?php
require_once __DIR__ . '/../config/auth.php';
require_role('admin');

$pdo = get_db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Token keamanan tidak valid. Silakan coba lagi.');
        header('Location: pengaturan-toko.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? 'save_settings');

    if ($action === 'mark_replied') {
        $msgId = (int) ($_POST['message_id'] ?? 0);
        if ($msgId > 0) {
            $stmtMsg = $pdo->prepare('UPDATE contact_messages SET status = "dibalas" WHERE id = :id');
            $stmtMsg->execute([':id' => $msgId]);
            set_flash('success', 'Status pesan kontak ditandai sebagai sudah ditindaklanjuti/dibalas.');
        }
        header('Location: pengaturan-toko.php#pesan-kontak');
        exit;
    }

    if ($action === 'delete_message') {
        $msgId = (int) ($_POST['message_id'] ?? 0);
        if ($msgId > 0) {
            $pdo->prepare('DELETE FROM contact_messages WHERE id = :id')->execute([':id' => $msgId]);
            set_flash('info', 'Pesan kontak dihapus.');
        }
        header('Location: pengaturan-toko.php#pesan-kontak');
        exit;
    }

    // Simpan pengaturan informasi website, alamat, kontak, dan pembayaran
    $storeName        = trim((string) ($_POST['store_name'] ?? STORE_NAME));
    $tagline          = trim((string) ($_POST['tagline'] ?? STORE_TAGLINE));
    $aboutText        = trim((string) ($_POST['about_text'] ?? ''));
    $visionText       = trim((string) ($_POST['vision_text'] ?? ''));
    $missionText      = trim((string) ($_POST['mission_text'] ?? ''));
    $phone            = trim((string) ($_POST['phone'] ?? STORE_PHONE));
    $email            = strtolower(trim((string) ($_POST['email'] ?? STORE_EMAIL)));
    $address          = trim((string) ($_POST['address'] ?? STORE_ADDRESS));
    $operationalHours = trim((string) ($_POST['operational_hours'] ?? 'Senin - Minggu, 08.00 - 20.00 WIB'));
    $shippingSchedule = trim((string) ($_POST['shipping_schedule'] ?? 'Armada pengiriman beroperasi setiap hari sesuai jadwal ritase toko'));
    $defaultShipping  = max(0.0, (float) ($_POST['default_shipping_cost'] ?? 15000));
    $shippingPerKm    = max(0.0, (float) ($_POST['shipping_cost_per_km'] ?? 2000));
    $storeLatRaw      = $_POST['store_latitude']  ?? '';
    $storeLngRaw      = $_POST['store_longitude'] ?? '';
    $bcaAccountNo     = trim((string) ($_POST['bca_account_number'] ?? '1234567890'));
    $bcaAccountName   = trim((string) ($_POST['bca_account_holder'] ?? 'Toko Bangunan Mitra'));
    $qrisInfo         = trim((string) ($_POST['qris_info'] ?? 'Scan kode QRIS resmi Toko Bangunan Mitra saat konfirmasi pembayaran'));

    if ($storeName === '' || $phone === '' || $email === '' || $address === '') {
        set_flash('danger', 'Nama toko, nomor telepon/WhatsApp, email, dan alamat toko wajib diisi.');
        header('Location: pengaturan-toko.php');
        exit;
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('danger', 'Format email toko tidak valid.');
        header('Location: pengaturan-toko.php');
        exit;
    }

    if (
        !is_numeric($storeLatRaw) || !is_numeric($storeLngRaw) ||
        (float) $storeLatRaw < -90  || (float) $storeLatRaw > 90 ||
        (float) $storeLngRaw < -180 || (float) $storeLngRaw > 180
    ) {
        set_flash('danger', 'Koordinat lokasi toko tidak valid. Pilih titik toko di peta atau isi latitude/longitude dengan benar.');
        header('Location: pengaturan-toko.php');
        exit;
    }
    $storeLat = round((float) $storeLatRaw, 7);
    $storeLng = round((float) $storeLngRaw, 7);

    try {
        $existingId = (int) $pdo->query('SELECT id FROM store_settings ORDER BY id ASC LIMIT 1')->fetchColumn();

        if ($existingId > 0) {
            $stmtUpd = $pdo->prepare(
                'UPDATE store_settings
                 SET store_name = :sname, tagline = :tag, about_text = :about,
                     vision_text = :vis, mission_text = :mis,
                     phone = :phone, email = :email, address = :addr,
                     operational_hours = :op_hours, shipping_schedule = :ship_sched,
                     default_shipping_cost = :ship_cost,
                     shipping_cost_per_km = :ship_km,
                     store_latitude = :store_lat, store_longitude = :store_lng,
                     bca_account_number = :bca_no, bca_account_holder = :bca_holder,
                     qris_info = :qris
                 WHERE id = :id'
            );
            $stmtUpd->execute([
                ':sname'      => $storeName,
                ':tag'        => $tagline !== '' ? $tagline : STORE_TAGLINE,
                ':about'      => $aboutText !== '' ? $aboutText : null,
                ':vis'        => $visionText !== '' ? $visionText : null,
                ':mis'        => $missionText !== '' ? $missionText : null,
                ':phone'      => $phone,
                ':email'      => $email,
                ':addr'       => $address,
                ':op_hours'   => $operationalHours !== '' ? $operationalHours : 'Senin - Minggu, 08.00 - 20.00 WIB',
                ':ship_sched' => $shippingSchedule !== '' ? $shippingSchedule : null,
                ':ship_cost'  => $defaultShipping,
                ':ship_km'    => $shippingPerKm,
                ':store_lat'  => $storeLat,
                ':store_lng'  => $storeLng,
                ':bca_no'     => $bcaAccountNo !== '' ? $bcaAccountNo : '1234567890',
                ':bca_holder' => $bcaAccountName !== '' ? $bcaAccountName : $storeName,
                ':qris'       => $qrisInfo !== '' ? $qrisInfo : 'Scan kode QRIS resmi toko',
                ':id'         => $existingId,
            ]);
        } else {
            $stmtIns = $pdo->prepare(
                'INSERT INTO store_settings (
                    store_name, tagline, about_text, vision_text, mission_text,
                    phone, email, address, operational_hours, shipping_schedule,
                    default_shipping_cost, shipping_cost_per_km, store_latitude, store_longitude,
                    bca_account_number, bca_account_holder, qris_info
                 ) VALUES (
                    :sname, :tag, :about, :vis, :mis,
                    :phone, :email, :addr, :op_hours, :ship_sched,
                    :ship_cost, :ship_km, :store_lat, :store_lng,
                    :bca_no, :bca_holder, :qris
                 )'
            );
            $stmtIns->execute([
                ':sname'      => $storeName,
                ':tag'        => $tagline !== '' ? $tagline : STORE_TAGLINE,
                ':about'      => $aboutText !== '' ? $aboutText : null,
                ':vis'        => $visionText !== '' ? $visionText : null,
                ':mis'        => $missionText !== '' ? $missionText : null,
                ':phone'      => $phone,
                ':email'      => $email,
                ':addr'       => $address,
                ':op_hours'   => $operationalHours !== '' ? $operationalHours : 'Senin - Minggu, 08.00 - 20.00 WIB',
                ':ship_sched' => $shippingSchedule !== '' ? $shippingSchedule : null,
                ':ship_cost'  => $defaultShipping,
                ':ship_km'    => $shippingPerKm,
                ':store_lat'  => $storeLat,
                ':store_lng'  => $storeLng,
                ':bca_no'     => $bcaAccountNo !== '' ? $bcaAccountNo : '1234567890',
                ':bca_holder' => $bcaAccountName !== '' ? $bcaAccountName : $storeName,
                ':qris'       => $qrisInfo !== '' ? $qrisInfo : 'Scan kode QRIS resmi toko',
            ]);
        }

        set_flash('success', 'Informasi website, alamat, kontak, dan pengaturan toko berhasil disimpan.');
    } catch (Throwable $e) {
        error_log('Store settings save error: ' . $e->getMessage());
        set_flash('danger', 'Gagal menyimpan pengaturan toko.');
    }

    header('Location: pengaturan-toko.php');
    exit;
}

$store = $pdo->query('SELECT * FROM store_settings ORDER BY id ASC LIMIT 1')->fetch() ?: [
    'store_name'            => STORE_NAME,
    'tagline'               => STORE_TAGLINE,
    'about_text'            => '',
    'vision_text'           => '',
    'mission_text'          => '',
    'phone'                 => STORE_PHONE,
    'email'                 => STORE_EMAIL,
    'address'               => STORE_ADDRESS,
    'operational_hours'     => 'Senin - Minggu, 08.00 - 20.00 WIB',
    'shipping_schedule'     => 'Armada pengiriman beroperasi setiap hari sesuai jadwal ritase toko',
    'default_shipping_cost' => 15000,
    'shipping_cost_per_km'  => 2000,
    'store_latitude'        => -6.3233381,
    'store_longitude'       => 106.7937450,
    'bca_account_number'    => '1234567890',
    'bca_account_holder'    => STORE_NAME,
    'qris_info'             => 'Scan kode QRIS resmi Toko Bangunan Mitra saat konfirmasi pembayaran',
];

// Jaga-jaga bila kolom baru bernilai kosong
$store['shipping_cost_per_km'] = $store['shipping_cost_per_km'] ?? 2000;
$store['store_latitude']       = $store['store_latitude']  ?? -6.3233381;
$store['store_longitude']      = $store['store_longitude'] ?? 106.7937450;

$messages = $pdo->query('SELECT * FROM contact_messages ORDER BY created_at DESC LIMIT 20')->fetchAll();

$flash     = get_flash();
$pageTitle = 'Pengaturan Info Toko - Admin ' . STORE_NAME;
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

<!-- Topbar Admin -->
<header class="sticky-top bg-white border-bottom shadow-2xs">
    <nav class="navbar navbar-expand-lg py-3">
        <div class="container-fluid px-lg-4">
            <a class="navbar-brand d-flex align-items-center gap-2" href="dashboard.php">
                <span class="bg-primary text-white fw-bold rounded-2 px-2 py-1">
                    <i class="bi bi-shield-lock"></i>
                </span>
                <span class="lh-1">
                    <span class="fw-bold text-primary d-block fs-6">Admin Panel</span>
                    <span class="text-secondary fw-semibold" style="font-size: 0.72rem;"><?= htmlspecialchars(STORE_NAME) ?></span>
                </span>
            </a>

            <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#adminNavSet">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="adminNavSet">
                <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-1 small fw-semibold">
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="dashboard.php"><i class="bi bi-speedometer2 me-1"></i> Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="produk.php"><i class="bi bi-box-seam me-1"></i> Produk</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="kategori.php"><i class="bi bi-tags me-1"></i> Kategori</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="pesanan.php"><i class="bi bi-receipt me-1"></i> Pesanan</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 text-secondary" href="laporan.php"><i class="bi bi-bar-chart-line me-1"></i> Laporan</a></li>
                    <li class="nav-item"><a class="nav-link px-3 rounded-3 active bg-primary-subtle text-primary" href="pengaturan-toko.php"><i class="bi bi-gear me-1"></i> Info Toko</a></li>
                </ul>

                <div class="d-flex align-items-center gap-2">
                    <a href="../index.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-globe me-1"></i> Web Toko</a>
                    <a href="../logout.php" class="btn btn-outline-danger btn-sm fw-semibold"><i class="bi bi-box-arrow-right me-1"></i> Logout</a>
                </div>
            </div>
        </div>
    </nav>
</header>

<main class="flex-grow-1 py-4">
    <div class="container-fluid px-lg-4">

        <div class="mb-4">
            <h1 class="h3 fw-bold text-dark mb-1">Kelola Informasi Website, Alamat &amp; Kontak</h1>
            <p class="small text-muted mb-0">
                Perubahan data di bawah ini akan tercermin pada halaman Tentang Kami, Kontak, dan Checkout pelanggan
            </p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs mb-4" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <form action="pengaturan-toko.php" method="POST" class="d-grid gap-4 mb-5">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
            <input type="hidden" name="action" value="save_settings">

            <!-- 1. Identitas & Profil Website -->
            <div class="card border rounded-4 bg-white shadow-2xs p-4">
                <h2 class="h6 fw-bold text-dark mb-3">
                    <i class="bi bi-shop text-primary me-2"></i>Identitas &amp; Profil Website
                </h2>
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Nama Toko *</label>
                        <input type="text" name="store_name" class="form-control"
                               value="<?= htmlspecialchars((string) $store['store_name']) ?>" required>
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Tagline Website</label>
                        <input type="text" name="tagline" class="form-control"
                               value="<?= htmlspecialchars((string) $store['tagline']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Tentang Kami (Profil Singkat)</label>
                        <textarea name="about_text" rows="3" class="form-control"><?= htmlspecialchars((string) ($store['about_text'] ?? '')) ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Visi</label>
                        <textarea name="vision_text" rows="3" class="form-control"><?= htmlspecialchars((string) ($store['vision_text'] ?? '')) ?></textarea>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Misi (satu poin per baris)</label>
                        <textarea name="mission_text" rows="3" class="form-control"><?= htmlspecialchars((string) ($store['mission_text'] ?? '')) ?></textarea>
                    </div>
                </div>
            </div>

            <!-- 2. Alamat, Kontak & Operasional -->
            <div class="card border rounded-4 bg-white shadow-2xs p-4">
                <h2 class="h6 fw-bold text-dark mb-3">
                    <i class="bi bi-geo-alt text-primary me-2"></i>Alamat, Kontak &amp; Jadwal Pengiriman
                </h2>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Telepon / WhatsApp *</label>
                        <input type="text" name="phone" class="form-control"
                               value="<?= htmlspecialchars((string) $store['phone']) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Email Resmi *</label>
                        <input type="email" name="email" class="form-control"
                               value="<?= htmlspecialchars((string) $store['email']) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Jam Operasional</label>
                        <input type="text" name="operational_hours" class="form-control"
                               value="<?= htmlspecialchars((string) $store['operational_hours']) ?>">
                    </div>
                    <div class="col-md-7">
                        <label class="form-label small fw-semibold">Alamat Lengkap Toko *</label>
                        <input type="text" name="address" class="form-control"
                               value="<?= htmlspecialchars((string) $store['address']) ?>" required>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Jadwal Pengiriman Armada</label>
                        <input type="text" name="shipping_schedule" class="form-control"
                               value="<?= htmlspecialchars((string) ($store['shipping_schedule'] ?? '')) ?>">
                    </div>
                </div>
            </div>

            <!-- 2b. Lokasi Toko (titik awal hitung ongkir per km) -->
            <div class="card border rounded-4 bg-white shadow-2xs p-4">
                <h2 class="h6 fw-bold text-dark mb-1">
                    <i class="bi bi-pin-map text-primary me-2"></i>Lokasi Toko di Peta
                </h2>
                <p class="small text-muted mb-3">
                    Titik ini menjadi awal perhitungan jarak pengiriman. Klik peta atau geser pin untuk memindahkan lokasi toko.
                </p>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Latitude *</label>
                        <input type="text" name="store_latitude" id="storeLat" class="form-control"
                               value="<?= htmlspecialchars((string) $store['store_latitude']) ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Longitude *</label>
                        <input type="text" name="store_longitude" id="storeLng" class="form-control"
                               value="<?= htmlspecialchars((string) $store['store_longitude']) ?>" required>
                    </div>
                    <div class="col-md-6 d-flex align-items-end">
                        <button type="button" class="btn btn-outline-primary btn-sm fw-semibold" id="btnStoreLocate">
                            <i class="bi bi-crosshair me-1"></i> Gunakan Lokasi Saya Sekarang
                        </button>
                    </div>
                    <div class="col-12">
                        <div id="storeMap" class="rounded-3 border" style="height: 320px;"></div>
                    </div>
                </div>
            </div>

            <!-- 3. Ongkir & Metode Pembayaran (Cash, QRIS, Transfer BCA) -->
            <div class="card border rounded-4 bg-white shadow-2xs p-4">
                <h2 class="h6 fw-bold text-dark mb-3">
                    <i class="bi bi-wallet2 text-primary me-2"></i>Ongkos Kirim &amp; Rekening Pembayaran
                </h2>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Ongkir Minimum (Rp)</label>
                        <input type="number" name="default_shipping_cost" class="form-control" min="0" step="500"
                               value="<?= (float) $store['default_shipping_cost'] ?>">
                        <div class="form-text">Ongkir tidak akan lebih murah dari ini.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Tarif per Kilometer (Rp/km)</label>
                        <input type="number" name="shipping_cost_per_km" class="form-control" min="0" step="100"
                               value="<?= (float) $store['shipping_cost_per_km'] ?>">
                        <div class="form-text">Jarak dibulatkan ke atas per km.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">No. Rekening Transfer BCA</label>
                        <input type="text" name="bca_account_number" class="form-control"
                               value="<?= htmlspecialchars((string) $store['bca_account_number']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Atas Nama Rekening BCA</label>
                        <input type="text" name="bca_account_holder" class="form-control"
                               value="<?= htmlspecialchars((string) $store['bca_account_holder']) ?>">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Informasi Pembayaran QRIS &amp; Cash</label>
                        <input type="text" name="qris_info" class="form-control"
                               value="<?= htmlspecialchars((string) $store['qris_info']) ?>">
                    </div>
                </div>
            </div>

            <div class="d-flex justify-content-end">
                <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                    <i class="bi bi-check2-circle me-1"></i> Simpan Pengaturan Toko
                </button>
            </div>
        </form>

        <!-- Pesan Masuk dari Halaman Kontak -->
        <div id="pesan-kontak" class="card border rounded-4 bg-white shadow-2xs overflow-hidden">
            <div class="card-header bg-white border-bottom p-4 d-flex justify-content-between align-items-center">
                <h2 class="h6 fw-bold text-dark mb-0">
                    <i class="bi bi-chat-dots text-primary me-2"></i>Pesan Masuk dari Halaman Kontak
                </h2>
                <span class="badge bg-primary-subtle text-primary"><?= count($messages) ?> Pesan</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="bg-light text-secondary">
                        <tr>
                            <th class="ps-4 py-3">Pengirim</th>
                            <th class="py-3">Kontak</th>
                            <th class="py-3">Pesan</th>
                            <th class="py-3">Waktu</th>
                            <th class="py-3 text-center">Status</th>
                            <th class="pe-4 py-3 text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($messages)): ?>
                            <tr>
                                <td colspan="6" class="text-center py-5 text-muted">Belum ada pesan masuk dari pengunjung atau pelanggan.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($messages as $m): ?>
                                <tr>
                                    <td class="ps-4 py-3 fw-bold text-dark"><?= htmlspecialchars((string) $m['sender_name']) ?></td>
                                    <td class="py-3">
                                        <div><?= htmlspecialchars((string) $m['sender_email']) ?></div>
                                        <?php if (!empty($m['sender_phone'])): ?>
                                            <div class="text-muted" style="font-size: 0.75rem;"><?= htmlspecialchars((string) $m['sender_phone']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="py-3" style="max-width: 360px;"><?= nl2br(htmlspecialchars((string) $m['message'])) ?></td>
                                    <td class="py-3 text-muted text-nowrap"><?= date('d M Y, H:i', strtotime((string) $m['created_at'])) ?></td>
                                    <td class="py-3 text-center">
                                        <?php if ($m['status'] === 'dibalas'): ?>
                                            <span class="badge bg-success-subtle text-success">Dibalas</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-dark">Baru</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="pe-4 py-3 text-end text-nowrap">
                                        <?php if ($m['status'] !== 'dibalas'): ?>
                                            <form action="pengaturan-toko.php" method="POST" class="d-inline">
                                                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="mark_replied">
                                                <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
                                                <button type="submit" class="btn btn-outline-primary btn-sm">Tandai Dibalas</button>
                                            </form>
                                        <?php endif; ?>
                                        <form action="pengaturan-toko.php" method="POST" class="d-inline"
                                              onsubmit="return confirm('Hapus pesan ini?');">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete_message">
                                            <input type="hidden" name="message_id" value="<?= (int) $m['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</main>

<footer class="bg-white border-top py-3 mt-auto">
    <div class="container-fluid px-lg-4 d-flex flex-wrap justify-content-between align-items-center small text-muted">
        <span>&copy; <?= date('Y') ?> <?= htmlspecialchars(STORE_NAME) ?> &bull; Admin Panel</span>
        <span>Hak Akses: Administrator</span>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.js"></script>
<script>
(function () {
    var latInput = document.getElementById('storeLat');
    var lngInput = document.getElementById('storeLng');
    var lat = parseFloat(latInput.value);
    var lng = parseFloat(lngInput.value);
    if (isNaN(lat) || isNaN(lng)) { lat = -6.3233381; lng = 106.7937450; }

    var map = L.map('storeMap').setView([lat, lng], 17);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap'
    }).addTo(map);

    var marker = L.marker([lat, lng], { draggable: true }).addTo(map);

    function setPoint(la, ln, pan) {
        latInput.value = la.toFixed(7);
        lngInput.value = ln.toFixed(7);
        marker.setLatLng([la, ln]);
        if (pan) { map.setView([la, ln], Math.max(map.getZoom(), 17)); }
    }

    map.on('click', function (e) { setPoint(e.latlng.lat, e.latlng.lng, false); });
    marker.on('dragend', function () {
        var pos = marker.getLatLng();
        setPoint(pos.lat, pos.lng, false);
    });

    function syncFromInputs() {
        var la = parseFloat(latInput.value), ln = parseFloat(lngInput.value);
        if (!isNaN(la) && !isNaN(ln) && Math.abs(la) <= 90 && Math.abs(ln) <= 180) {
            marker.setLatLng([la, ln]);
            map.setView([la, ln], map.getZoom());
        }
    }
    latInput.addEventListener('change', syncFromInputs);
    lngInput.addEventListener('change', syncFromInputs);

    document.getElementById('btnStoreLocate').addEventListener('click', function () {
        if (!navigator.geolocation) { alert('Browser tidak mendukung deteksi lokasi.'); return; }
        navigator.geolocation.getCurrentPosition(function (pos) {
            setPoint(pos.coords.latitude, pos.coords.longitude, true);
        }, function () {
            alert('Lokasi tidak dapat dideteksi. Silakan klik peta untuk menandai lokasi toko.');
        });
    });
})();
</script>
</body>
</html>