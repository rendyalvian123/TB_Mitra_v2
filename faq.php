<?php
require_once __DIR__ . '/config/auth.php';

$pdo = get_db();

// Ambil informasi toko dari tabel store_settings jika tersedia
$store = null;
try {
    $store = $pdo->query('SELECT * FROM store_settings LIMIT 1')->fetch();
} catch (Throwable $e) {
    $store = null;
}

$storeName        = $store['store_name'] ?? STORE_NAME;
$storePhone       = $store['phone'] ?? STORE_PHONE;
$storeEmail       = $store['email'] ?? STORE_EMAIL;
$storeAddress     = $store['address'] ?? STORE_ADDRESS;
$operationalHours = $store['operational_hours'] ?? 'Senin - Minggu, 08.00 - 20.00 WIB';
$shippingSchedule = $store['shipping_schedule'] ?? 'Armada pengiriman beroperasi setiap hari sesuai jadwal ritase toko';

// Nomor WhatsApp format internasional (0895... -> 62895...)
$waNumber = preg_replace('/\D+/', '', $storePhone) ?? '';
if (str_starts_with($waNumber, '0')) {
    $waNumber = '62' . substr($waNumber, 1);
}

/*
 * Daftar FAQ. Edit teks di sini sesuai kebijakan toko yang sebenarnya.
 * id    = anchor untuk link footer (faq.php#pembayaran, dst.)
 * items = pasangan [pertanyaan, jawaban] (teks biasa, otomatis di-escape)
 */
$faqGroups = [
    [
        'id'    => 'cara-belanja',
        'icon'  => 'bi-bag-check',
        'title' => 'Cara Belanja',
        'items' => [
            [
                'Bagaimana cara belanja di website ' . $storeName . '?',
                'Buka menu Katalog, pilih produk yang dibutuhkan, lalu tambahkan ke keranjang. Setelah itu masuk ke keranjang, lanjutkan ke Checkout, pilih alamat pengiriman dan metode pembayaran, lalu konfirmasi pesanan. Seluruh pesanan akan tercatat di riwayat pesanan akunmu.',
            ],
            [
                'Apakah saya harus punya akun untuk berbelanja?',
                'Kamu bebas melihat katalog dan harga tanpa akun. Namun untuk menyimpan produk di keranjang dan melakukan checkout, kamu perlu masuk atau mendaftar sebagai pelanggan. Pendaftaran gratis dan hanya butuh beberapa menit.',
            ],
            [
                'Apakah bisa memesan lewat telepon atau WhatsApp?',
                'Bisa. Kamu dapat menghubungi kami di ' . $storePhone . ' pada jam operasional (' . $operationalHours . ') untuk menanyakan produk atau memesan langsung dengan bantuan tim toko.',
            ],
            [
                'Bagaimana cara mengecek status pesanan saya?',
                'Masuk ke akunmu, lalu buka menu Akun Saya untuk melihat riwayat dan status pesanan. Jika ada hal yang kurang jelas, hubungi kami dengan menyebutkan nomor pesanan.',
            ],
        ],
    ],
    [
        'id'    => 'produk',
        'icon'  => 'bi-box-seam',
        'title' => 'Produk & Stok',
        'items' => [
            [
                'Produk apa saja yang dijual di ' . $storeName . '?',
                'Kami menyediakan bahan bangunan dan alat-alat listrik, mulai dari material dasar konstruksi, perlengkapan bangunan, hingga kebutuhan kelistrikan untuk rumah maupun proyek. Daftar lengkapnya ada di halaman Katalog.',
            ],
            [
                'Apakah stok di website sama dengan stok di toko?',
                'Stok di katalog kami perbarui sesuai ketersediaan barang. Karena toko juga melayani pembeli langsung, stok bisa berubah sewaktu-waktu. Untuk jumlah besar, sebaiknya konfirmasi dulu ke tim kami agar pesananmu aman.',
            ],
            [
                'Kenapa produk tidak bisa ditambahkan ke keranjang?',
                'Biasanya karena stok produk sedang habis atau produk sedang tidak aktif. Silakan cek lagi beberapa waktu kemudian, atau hubungi kami untuk menanyakan jadwal ketersediaan barang.',
            ],
            [
                'Apakah ada harga grosir?',
                'Ya, kami menawarkan harga grosir dan eceran yang bersaing. Untuk pembelian dalam jumlah besar atau kebutuhan proyek, hubungi kami agar mendapat penawaran terbaik.',
            ],
            [
                'Saya bingung menghitung kebutuhan material. Bisa dibantu?',
                'Tentu. Ceritakan kebutuhan pembangunan atau renovasimu kepada tim kami, kami bantu memilih jenis material dan memperkirakan jumlahnya. Kamu bisa datang langsung ke toko atau menghubungi kami lewat telepon/WhatsApp.',
            ],
        ],
    ],
    [
        'id'    => 'pembayaran',
        'icon'  => 'bi-credit-card',
        'title' => 'Pembayaran',
        'items' => [
            [
                'Metode pembayaran apa saja yang tersedia?',
                'Metode pembayaran yang tersedia ditampilkan pada halaman Checkout, dan bisa kamu pilih sesuai kenyamananmu. Jika butuh metode lain, silakan tanyakan ke tim kami sebelum memesan.',
            ],
            [
                'Kapan pesanan saya diproses?',
                'Pesanan diproses setelah pembayaran dikonfirmasi oleh tim toko. Pastikan data pesanan dan alamat sudah benar sebelum melakukan pembayaran.',
            ],
            [
                'Apakah harga di website sudah termasuk ongkos kirim?',
                'Harga produk di katalog belum tentu sudah termasuk ongkos kirim. Biaya pengiriman bergantung pada jarak, jumlah, dan jenis barang. Informasi detailnya akan dikonfirmasi saat pesanan diproses, atau bisa ditanyakan lebih dulu ke tim kami.',
            ],
            [
                'Saya sudah bayar tapi status pesanan belum berubah, bagaimana?',
                'Mohon tunggu sebentar karena konfirmasi pembayaran dilakukan oleh tim toko pada jam operasional. Jika belum berubah, hubungi kami dengan menyertakan nomor pesanan dan bukti pembayaran.',
            ],
        ],
    ],
    [
        'id'    => 'pengiriman',
        'icon'  => 'bi-truck',
        'title' => 'Pengiriman',
        'items' => [
            [
                'Bagaimana jadwal pengiriman?',
                $shippingSchedule . '. Jam buka toko: ' . $operationalHours . '.',
            ],
            [
                'Area mana saja yang dilayani pengiriman?',
                'Kami melayani pengiriman terutama untuk area Kota Depok dan sekitarnya. Untuk lokasi di luar area tersebut, silakan hubungi kami terlebih dahulu agar bisa dicek kemungkinannya.',
            ],
            [
                'Apakah barang berat atau dalam jumlah besar bisa dikirim?',
                'Bisa. Material seperti semen, pasir, atau besi dikirim menggunakan armada yang sesuai. Beri tahu kami jumlah dan lokasi pengiriman, lalu tim kami akan mengatur armada dan jadwalnya.',
            ],
            [
                'Bisa ambil sendiri di toko?',
                'Bisa. Kamu dapat mengambil pesanan langsung di ' . $storeAddress . ' pada jam operasional. Sebaiknya hubungi kami dulu agar barang sudah disiapkan saat kamu tiba.',
            ],
        ],
    ],
    [
        'id'    => 'retur',
        'icon'  => 'bi-arrow-counterclockwise',
        'title' => 'Pengembalian Barang',
        'items' => [
            [
                'Bagaimana jika barang yang diterima tidak sesuai atau rusak?',
                'Segera hubungi layanan pelanggan kami dengan menyertakan nomor pesanan, dan sebaiknya lampirkan foto barang. Tim kami akan membantu menindaklanjutinya.',
            ],
            [
                'Kapan sebaiknya saya memeriksa barang?',
                'Periksa jenis, jumlah, dan kondisi barang saat barang tiba, sebaiknya di depan petugas pengiriman. Semakin cepat dilaporkan, semakin mudah kami membantu menyelesaikan masalahnya.',
            ],
            [
                'Apakah barang yang sudah dibeli bisa ditukar?',
                'Penukaran bergantung pada jenis dan kondisi barang. Barang yang masih utuh dan belum dipakai umumnya lebih mudah diproses. Silakan hubungi kami untuk pengecekan kasus per kasus.',
            ],
        ],
    ],
    [
        'id'    => 'privasi',
        'icon'  => 'bi-shield-lock',
        'title' => 'Akun & Privasi',
        'items' => [
            [
                'Untuk apa data saya digunakan?',
                'Data nama, nomor telepon/WhatsApp, dan alamat pengiriman hanya digunakan untuk memproses pesanan, mengirim material, dan layanan pelanggan ' . $storeName . '.',
            ],
            [
                'Apakah kata sandi saya aman?',
                'Kata sandi disimpan dalam bentuk terenkripsi (hash), sehingga tidak bisa dibaca oleh siapa pun, termasuk admin. Jangan bagikan kata sandimu kepada orang lain.',
            ],
            [
                'Saya lupa kata sandi atau akun saya nonaktif, harus bagaimana?',
                'Silakan hubungi admin toko lewat halaman Kontak atau telepon/WhatsApp agar akunmu dapat dibantu.',
            ],
        ],
    ],
];

$totalQuestions = 0;
foreach ($faqGroups as $g) {
    $totalQuestions += count($g['items']);
}

$pageTitle = 'FAQ - Pertanyaan yang Sering Diajukan - ' . $storeName;
$activeNav = 'faq';

require_once __DIR__ . '/includes/header.php';
?>

<style>
    .faq-group { scroll-margin-top: 100px; }
    .faq-group .accordion-button:not(.collapsed) { background-color: var(--bs-primary-bg-subtle); color: var(--bs-primary); box-shadow: none; }
    .faq-group .accordion-button:focus { box-shadow: none; }
    .faq-quicklink { transition: background-color .15s, border-color .15s; }
    .faq-quicklink:hover { background-color: var(--bs-primary-bg-subtle) !important; border-color: var(--bs-primary) !important; }
</style>

<!-- Banner & Pencarian -->
<section class="py-5 bg-light border-bottom">
    <div class="container">
        <div class="text-center mx-auto" style="max-width: 680px;">
            <span class="badge bg-primary-subtle text-primary fw-semibold px-3 py-2 rounded-pill mb-3">
                PUSAT BANTUAN &bull; <?= htmlspecialchars(strtoupper($storeName)) ?>
            </span>
            <h1 class="display-6 fw-bold text-dark mb-2">Pertanyaan yang Sering Diajukan</h1>
            <p class="text-secondary mb-4">
                Temukan jawaban seputar belanja bahan bangunan, pembayaran, pengiriman, dan layanan <?= htmlspecialchars($storeName) ?>.
            </p>

            <div class="input-group input-group-lg shadow-sm">
                <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-secondary"></i></span>
                <input type="search" id="faqSearch" class="form-control border-start-0"
                       placeholder="Cari pertanyaan, contoh: pengiriman, harga grosir..." autocomplete="off">
            </div>
            <div id="faqSearchInfo" class="small text-secondary mt-2" aria-live="polite">
                <?= (int) $totalQuestions ?> pertanyaan tersedia
            </div>
        </div>
    </div>
</section>

<!-- Pintasan Kategori -->
<section class="py-4 bg-white border-bottom">
    <div class="container">
        <div class="row row-cols-2 row-cols-md-3 row-cols-lg-6 g-3">
            <?php foreach ($faqGroups as $g): ?>
                <div class="col">
                    <a href="#<?= htmlspecialchars($g['id']) ?>"
                       class="faq-quicklink d-flex flex-column align-items-center text-center gap-2 p-3 rounded-4 border bg-light text-decoration-none h-100">
                        <i class="bi <?= htmlspecialchars($g['icon']) ?> fs-3 text-primary"></i>
                        <span class="small fw-semibold text-dark"><?= htmlspecialchars($g['title']) ?></span>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>

<!-- Daftar FAQ -->
<section class="py-5 bg-white">
    <div class="container" style="max-width: 920px;">

        <?php foreach ($faqGroups as $gi => $g): ?>
            <div id="<?= htmlspecialchars($g['id']) ?>" class="faq-group mb-5" data-group>
                <div class="d-flex align-items-center gap-3 mb-3">
                    <div class="rounded-3 bg-primary-subtle text-primary d-flex align-items-center justify-content-center"
                         style="width: 46px; height: 46px;">
                        <i class="bi <?= htmlspecialchars($g['icon']) ?> fs-4"></i>
                    </div>
                    <h2 class="h4 fw-bold text-dark mb-0"><?= htmlspecialchars($g['title']) ?></h2>
                </div>

                <div class="accordion border rounded-4 overflow-hidden" id="accordion-<?= htmlspecialchars($g['id']) ?>">
                    <?php foreach ($g['items'] as $ii => $item): ?>
                        <?php $itemId = 'faq-' . $gi . '-' . $ii; ?>
                        <div class="accordion-item border-0 border-bottom" data-faq-item>
                            <h3 class="accordion-header">
                                <button class="accordion-button collapsed fw-semibold" type="button"
                                        data-bs-toggle="collapse" data-bs-target="#<?= $itemId ?>"
                                        aria-expanded="false" aria-controls="<?= $itemId ?>">
                                    <?= htmlspecialchars($item[0]) ?>
                                </button>
                            </h3>
                            <div id="<?= $itemId ?>" class="accordion-collapse collapse"
                                 data-bs-parent="#accordion-<?= htmlspecialchars($g['id']) ?>">
                                <div class="accordion-body small text-secondary" style="line-height: 1.75;">
                                    <?= nl2br(htmlspecialchars($item[1])) ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endforeach; ?>

        <!-- Tampil jika pencarian tidak ada hasil -->
        <div id="faqEmpty" class="text-center py-5 d-none">
            <i class="bi bi-search fs-1 text-secondary"></i>
            <h2 class="h5 fw-bold text-dark mt-3">Pertanyaan tidak ditemukan</h2>
            <p class="small text-secondary mb-0">Coba kata kunci lain, atau tanyakan langsung ke tim kami di bawah.</p>
        </div>
    </div>
</section>

<!-- Ajakan Hubungi Kami -->
<section class="pb-5 bg-white">
    <div class="container" style="max-width: 920px;">
        <div class="card border-0 rounded-4 text-white p-4 p-lg-5 shadow-sm"
             style="background: linear-gradient(135deg, #1e3a8a 0%, #1d4ed8 100%);">
            <div class="row g-4 align-items-center">
                <div class="col-lg-7">
                    <h2 class="h4 fw-bold mb-2">Pertanyaanmu belum terjawab?</h2>
                    <p class="small mb-0" style="color: rgba(255,255,255,0.88);">
                        Tim <?= htmlspecialchars($storeName) ?> siap membantu pada <?= htmlspecialchars($operationalHours) ?>.
                    </p>
                </div>
                <div class="col-lg-5 d-flex flex-wrap gap-2 justify-content-lg-end">
                    <?php if ($waNumber !== ''): ?>
                        <a href="https://wa.me/<?= htmlspecialchars($waNumber) ?>" target="_blank" rel="noopener"
                           class="btn btn-light text-primary fw-semibold px-4">
                            <i class="bi bi-whatsapp me-1"></i> WhatsApp
                        </a>
                    <?php endif; ?>
                    <a href="kontak.php" class="btn btn-outline-light fw-semibold px-4">
                        <i class="bi bi-envelope me-1"></i> Kirim Pesan
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<script>
(function () {
    var input   = document.getElementById('faqSearch');
    var info    = document.getElementById('faqSearchInfo');
    var empty   = document.getElementById('faqEmpty');
    var groups  = document.querySelectorAll('[data-group]');
    var items   = document.querySelectorAll('[data-faq-item]');
    var total   = items.length;

    if (!input) return;

    input.addEventListener('input', function () {
        var q = input.value.trim().toLowerCase();
        var visible = 0;

        items.forEach(function (item) {
            var text = item.textContent.toLowerCase();
            var match = q === '' || text.indexOf(q) !== -1;
            var panel = item.querySelector('.accordion-collapse');
            var btn   = item.querySelector('.accordion-button');

            item.classList.toggle('d-none', !match);
            if (match) visible++;

            // Saat mencari, buka jawaban yang cocok; saat kosong, tutup semua
            if (q !== '' && match) {
                panel.classList.add('show');
                btn.classList.remove('collapsed');
                btn.setAttribute('aria-expanded', 'true');
            } else {
                panel.classList.remove('show');
                btn.classList.add('collapsed');
                btn.setAttribute('aria-expanded', 'false');
            }
        });

        // Sembunyikan kategori yang semua pertanyaannya tersaring
        groups.forEach(function (group) {
            var hasVisible = group.querySelector('[data-faq-item]:not(.d-none)') !== null;
            group.classList.toggle('d-none', !hasVisible);
        });

        empty.classList.toggle('d-none', visible !== 0);
        info.textContent = q === ''
            ? total + ' pertanyaan tersedia'
            : visible + ' pertanyaan ditemukan';
    });
})();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>