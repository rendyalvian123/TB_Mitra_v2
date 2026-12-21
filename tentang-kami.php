<?php
require_once __DIR__ . '/config/auth.php';

$pdo   = get_db();
$flash = get_flash();

// Ambil informasi toko dari tabel store_settings jika tersedia
$store = null;
try {
    $store = $pdo->query('SELECT * FROM store_settings LIMIT 1')->fetch();
} catch (Throwable $e) {
    $store = null;
}

$storeName        = $store['store_name'] ?? STORE_NAME;
$storeTagline     = $store['tagline'] ?? STORE_TAGLINE;
$aboutText        = $store['about_text'] ?? (
    $storeName . ' adalah toko bahan bangunan dan perlengkapan konstruksi yang hadir untuk memenuhi kebutuhan material Anda, mulai dari bahan dasar hingga perlengkapan bangunan dan alat-alat listrik.'
);
$visionText       = $store['vision_text'] ?? (
    'Menjadi toko bahan bangunan terpercaya dalam menyediakan produk berkualitas dengan harga yang terjangkau serta pelayanan terbaik untuk memenuhi kebutuhan pembangunan masyarakat.'
);
$missionRaw       = $store['mission_text'] ?? (
    "Menyediakan bahan bangunan dan alat listrik yang berkualitas.\n" .
    "Menawarkan harga grosir dan eceran yang bersaing.\n" .
    "Memberikan pelayanan yang ramah dan pengiriman tepat waktu.\n" .
    "Menjaga kepercayaan dan kepuasan pelanggan."
);
$missionItems     = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $missionRaw) ?: [])));
$storePhone       = $store['phone'] ?? STORE_PHONE;
$storeEmail       = $store['email'] ?? STORE_EMAIL;
$storeAddress     = $store['address'] ?? STORE_ADDRESS;
$operationalHours = $store['operational_hours'] ?? 'Senin - Minggu, 08.00 - 20.00 WIB';

$pillars = [
    ['icon' => 'bi-patch-check', 'title' => 'Produk Berkualitas', 'desc' => 'Menyediakan material bangunan dan alat listrik yang terjamin mutunya untuk proyek maupun rumah.'],
    ['icon' => 'bi-cash-coin', 'title' => 'Harga Terjangkau', 'desc' => 'Menawarkan pilihan harga grosir dan eceran yang kompetitif sesuai kebutuhan Anda.'],
    ['icon' => 'bi-headset', 'title' => 'Pelayanan Ramah', 'desc' => 'Tim siap membantu pelanggan memilih material dan menginformasikan ketersediaan barang.'],
    ['icon' => 'bi-grid-1x2', 'title' => 'Pilihan Produk Lengkap', 'desc' => 'Berbagai kebutuhan bahan bangunan dan alat listrik tersedia dalam satu tempat.'],
];

$benefits = [
    ['icon' => 'bi-bag-check', 'title' => 'Belanja Lebih Praktis', 'desc' => 'Cek pilihan produk dan kebutuhan material lebih mudah tanpa harus antre lama.'],
    ['icon' => 'bi-card-list', 'title' => 'Informasi Produk Jelas', 'desc' => 'Memudahkan pelanggan mengetahui detail satuan, stok, dan harga produk.'],
    ['icon' => 'bi-cart-check', 'title' => 'Pemesanan Mudah', 'desc' => 'Alur keranjang, pemilihan alamat, metode pembayaran, hingga riwayat pesanan terstruktur.'],
    ['icon' => 'bi-lightning-charge', 'title' => 'Hemat Waktu', 'desc' => 'Cari kebutuhan bahan bangunan dan perlengkapan listrik dengan lebih cepat.'],
];

$pageTitle = 'Tentang Kami - ' . $storeName;
$activeNav = 'tentang';

require_once __DIR__ . '/includes/header.php';
?>

<!-- Banner Profil Perusahaan -->
<section class="py-5 bg-light border-bottom">
    <div class="container">
        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs mb-4" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4 align-items-center">
            <div class="col-lg-7">
                <span class="badge bg-primary-subtle text-primary fw-semibold px-3 py-2 rounded-pill mb-3">
                    PROFIL PERUSAHAAN &bull; <?= htmlspecialchars(strtoupper($storeName)) ?>
                </span>
                <h1 class="display-6 fw-bold text-dark mb-3">
                    Membangun Bersama untuk Kebutuhan Konstruksi yang Lebih Baik
                </h1>
                <p class="text-secondary mb-4" style="line-height: 1.75;">
                    <?= nl2br(htmlspecialchars($aboutText)) ?>
                </p>

                <div class="d-flex flex-wrap gap-3">
                    <a href="katalog.php" class="btn btn-primary px-4 py-2 fw-semibold">
                        Belanja Sekarang <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                    <a href="kontak.php" class="btn btn-outline-primary px-4 py-2 fw-semibold">
                        Hubungi Kami
                    </a>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card border rounded-4 bg-white shadow-sm p-4">
                    <div class="d-flex align-items-center gap-3 pb-3 mb-3 border-bottom">
                        <div class="rounded-3 bg-primary text-white p-3">
                            <i class="bi bi-building fs-3"></i>
                        </div>
                        <div>
                            <h2 class="h5 fw-bold text-dark mb-0"><?= htmlspecialchars($storeName) ?></h2>
                            <small class="text-secondary fw-semibold"><?= htmlspecialchars($storeTagline) ?></small>
                        </div>
                    </div>

                    <div class="d-grid gap-2 small text-secondary">
                        <div>
                            <i class="bi bi-geo-alt text-primary me-2"></i>
                            <strong class="text-dark">Alamat:</strong> <?= htmlspecialchars($storeAddress) ?>
                        </div>
                        <div>
                            <i class="bi bi-telephone text-primary me-2"></i>
                            <strong class="text-dark">Telepon / WA:</strong> <?= htmlspecialchars($storePhone) ?>
                        </div>
                        <div>
                            <i class="bi bi-envelope text-primary me-2"></i>
                            <strong class="text-dark">Email:</strong> <?= htmlspecialchars($storeEmail) ?>
                        </div>
                        <div>
                            <i class="bi bi-clock text-primary me-2"></i>
                            <strong class="text-dark">Operasional:</strong> <?= htmlspecialchars($operationalHours) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- 4 Pilar Layanan -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-4">
            <?php foreach ($pillars as $p): ?>
                <div class="col">
                    <div class="card h-100 border rounded-4 bg-light p-4">
                        <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center mb-3"
                             style="width: 52px; height: 52px;">
                            <i class="bi <?= htmlspecialchars($p['icon']) ?> fs-4"></i>
                        </div>
                        <h2 class="h6 fw-bold text-dark mb-2"><?= htmlspecialchars($p['title']) ?></h2>
                        <p class="small text-secondary mb-0"><?= htmlspecialchars($p['desc']) ?></p>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Visi & Misi -->
<section class="py-5 bg-light border-top border-bottom">
    <div class="container">
        <div class="text-center mb-4">
            <span class="badge bg-primary-subtle text-primary fw-semibold px-3 py-2 rounded-pill mb-2">
                ARAH &amp; KOMITMEN
            </span>
            <h2 class="h3 fw-bold text-dark mb-0">Visi &amp; Misi</h2>
        </div>

        <div class="row g-4">
            <div class="col-lg-6">
                <div class="card h-100 border rounded-4 bg-white shadow-2xs p-4 p-lg-5">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <span class="badge bg-primary rounded-pill px-3 py-2">VISI</span>
                        <h3 class="h5 fw-bold text-dark mb-0">Visi Kami</h3>
                    </div>
                    <blockquote class="blockquote fst-italic text-secondary mb-0" style="line-height: 1.75;">
                        "<?= htmlspecialchars($visionText) ?>"
                    </blockquote>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card h-100 border rounded-4 bg-white shadow-2xs p-4 p-lg-5">
                    <div class="d-flex align-items-center gap-2 mb-3">
                        <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2">MISI</span>
                        <h3 class="h5 fw-bold text-dark mb-0">Misi Kami</h3>
                    </div>
                    <ol class="list-group list-group-numbered list-group-flush small text-dark">
                        <?php foreach ($missionItems as $m): ?>
                            <?php $cleanM = preg_replace('/^\d+[\.\)]\s*/', '', $m) ?? $m; ?>
                            <li class="list-group-item px-0 py-2 border-0 text-secondary">
                                <?= htmlspecialchars($cleanM) ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Mengapa Memilih Kami -->
<section class="py-5 bg-white">
    <div class="container">
        <div class="row g-4 align-items-center">
            <div class="col-lg-7">
                <h2 class="h3 fw-bold text-dark mb-2">Mengapa Memilih <?= htmlspecialchars($storeName) ?>?</h2>
                <p class="text-secondary small mb-4">
                    Kami memahami bahwa setiap kebutuhan pembangunan dan renovasi memerlukan perencanaan dan material yang tepat.
                </p>

                <div class="row row-cols-1 row-cols-sm-2 g-3">
                    <?php foreach ($benefits as $b): ?>
                        <div class="col">
                            <div class="p-3 rounded-3 bg-light border h-100">
                                <div class="fw-bold text-dark small mb-1">
                                    <i class="bi <?= htmlspecialchars($b['icon']) ?> text-primary me-1"></i>
                                    <?= htmlspecialchars($b['title']) ?>
                                </div>
                                <p class="small text-secondary mb-0"><?= htmlspecialchars($b['desc']) ?></p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card border-0 rounded-4 text-white p-4 p-lg-5 shadow-sm"
                     style="background: linear-gradient(135deg, #1e3a8a 0%, #1d4ed8 100%);">
                    <span class="badge bg-white text-primary fw-semibold align-self-start mb-3 px-3 py-2">
                        SOLUSI KEBUTUHAN BANGUNAN ANDA
                    </span>
                    <h3 class="h4 fw-bold mb-2">Kualitas Tepat, Harga Bersahabat</h3>
                    <p class="small text-white-50 mb-4" style="color: rgba(255,255,255,0.88) !important;">
                        Butuh material untuk proyek renovasi rumah maupun kebutuhan rutin? Cek katalog kami atau hubungi tim toko secara langsung.
                    </p>
                    <a href="katalog.php" class="btn btn-light text-primary fw-semibold px-4 py-2 align-self-start">
                        Belanja Sekarang <i class="bi bi-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- FAQ, Pengiriman & Retur -->
<section id="faq" class="py-5 bg-light border-top">
    <div class="container">
        <h2 class="h4 fw-bold text-dark mb-4">Informasi Layanan, Pengiriman &amp; Kebijakan</h2>
        <div class="row g-4">
            <section id="pembayaran" class="py-5">
    <div class="container">
        <h2 class="h4 fw-bold mb-3">Metode Pembayaran</h2>
        <p>Kami menerima pembayaran melalui:</p>
        <ul>
            <li>Transfer bank (BCA / Mandiri / BRI)</li>
            <li>E-wallet (GoPay / OVO / DANA)</li>
            <li>Bayar di tempat (COD) untuk area tertentu</li>
        </ul>
        <p class="mb-0">Pesanan diproses setelah pembayaran dikonfirmasi.</p>
    </div>
</section>
            <div id="retur" class="col-md-6">
                <div class="card border rounded-4 bg-white p-4 h-100">
                    <h3 class="h6 fw-bold text-dark mb-2">
                        <i class="bi bi-arrow-counterclockwise text-primary me-2"></i>Pengembalian &amp; Kesesuaian Barang
                    </h3>
                    <p class="small text-secondary mb-0">
                        Jika terjadi ketidaksesuaian produk atau kerusakan saat pengiriman, silakan segera hubungi layanan pelanggan kami dengan menyertakan nomor pesanan agar dapat dibantu tindak lanjutnya.
                    </p>
                </div>
            </div>
            <div id="privasi" class="col-md-6">
                <div class="card border rounded-4 bg-white p-4 h-100">
                    <h3 class="h6 fw-bold text-dark mb-2">
                        <i class="bi bi-shield-lock text-primary me-2"></i>Kebijakan Privasi &amp; Data Pelanggan
                    </h3>
                    <p class="small text-secondary mb-0">
                        Data nama, nomor telepon/WhatsApp, dan alamat pengiriman pelanggan digunakan semata-mata untuk keperluan pemrosesan pesanan, pengiriman material, serta layanan pelanggan <?= htmlspecialchars($storeName) ?>.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>