<?php
require_once __DIR__ . '/config/auth.php';

$pdo   = get_db();
$flash = get_flash();

// Ambil informasi kontak & operasional toko dari tabel store_settings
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

// Tautan Google Maps lokasi toko (dibuka saat kartu "Lokasi Toko" diklik)
$storeMapsUrl = 'https://maps.app.goo.gl/Ru34TavWwNCWyZK37?g_st=aw';

$formError = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? null)) {
        $formError = 'Token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
    } else {
        $senderName  = trim((string) ($_POST['sender_name'] ?? ''));
        $senderEmail = strtolower(trim((string) ($_POST['sender_email'] ?? '')));
        $senderPhone = trim((string) ($_POST['sender_phone'] ?? ''));
        $messageText = trim((string) ($_POST['message'] ?? ''));

        if ($senderName === '' || $senderEmail === '' || $messageText === '') {
            $formError = 'Nama lengkap, alamat email, dan isi pesan wajib diisi.';
        } elseif (!filter_var($senderEmail, FILTER_VALIDATE_EMAIL)) {
            $formError = 'Format alamat email tidak valid.';
        } else {
            try {
                $stmt = $pdo->prepare(
                    'INSERT INTO contact_messages (sender_name, sender_email, sender_phone, message, status)
                     VALUES (:name, :email, :phone, :msg, "baru")'
                );
                $stmt->execute([
                    ':name'  => $senderName,
                    ':email' => $senderEmail,
                    ':phone' => $senderPhone !== '' ? $senderPhone : null,
                    ':msg'   => $messageText,
                ]);

                set_flash('success', 'Pesan Anda telah terkirim! Tim ' . $storeName . ' akan segera menindaklanjuti.');
                header('Location: kontak.php');
                exit;
            } catch (Throwable $e) {
                error_log('Contact message insert error: ' . $e->getMessage());
                $formError = 'Gagal mengirim pesan ke sistem. Silakan coba lagi atau hubungi kontak telepon/WhatsApp toko.';
            }
        }
    }
}

$flash     = $flash ?? get_flash();
$pageTitle = 'Kontak Kami - ' . $storeName;
$activeNav = 'kontak';

require_once __DIR__ . '/includes/header.php';
?>

<style>
    .location-card { transition: border-color .15s ease, box-shadow .15s ease, transform .15s ease; }
    .location-card:hover,
    .location-card:focus-visible { border-color: var(--bs-primary) !important; box-shadow: 0 .5rem 1rem rgba(13, 110, 253, .12) !important; transform: translateY(-2px); }
</style>

<section class="py-4 py-lg-5 bg-light min-vh-75">
    <div class="container">

        <div class="mb-4">
            <span class="badge bg-primary-subtle text-primary fw-semibold px-3 py-2 rounded-pill mb-2">
                LAYANAN PELANGGAN AKTIF
            </span>
            <h1 class="h3 fw-bold text-dark mb-1">Hubungi <?= htmlspecialchars($storeName) ?></h1>
            <p class="small text-muted mb-0">
                Silakan hubungi kami untuk informasi ketersediaan stok, harga bahan bangunan, maupun pemesanan
            </p>
        </div>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?> alert-dismissible fade show shadow-2xs mb-4" role="alert">
                <i class="bi bi-check-circle-fill me-2"></i><?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <?php if ($formError): ?>
            <div class="alert alert-danger alert-dismissible fade show shadow-2xs mb-4" role="alert">
                <i class="bi bi-exclamation-triangle-fill me-2"></i><?= htmlspecialchars($formError) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endif; ?>

        <div class="row g-4">
            <!-- Kolom Kiri: Saluran Kontak & Operasional -->
            <div class="col-lg-5">
                <div class="d-grid gap-3">
                    <div class="card border rounded-4 bg-white shadow-2xs p-4">
                        <div class="d-flex align-items-start gap-3">
                            <div class="rounded-3 bg-primary-subtle text-primary p-3">
                                <i class="bi bi-telephone-inbound fs-4"></i>
                            </div>
                            <div>
                                <div class="small fw-bold text-secondary text-uppercase">Telepon / WhatsApp</div>
                                <div class="fs-5 fw-bold text-dark mt-1"><?= htmlspecialchars($storePhone) ?></div>
                                <div class="small text-muted mt-1"><?= htmlspecialchars($operationalHours) ?></div>
                            </div>
                        </div>
                    </div>

                    <div class="card border rounded-4 bg-white shadow-2xs p-4">
                        <div class="d-flex align-items-start gap-3">
                            <div class="rounded-3 bg-primary-subtle text-primary p-3">
                                <i class="bi bi-envelope-at fs-4"></i>
                            </div>
                            <div>
                                <div class="small fw-bold text-secondary text-uppercase">Email Resmi</div>
                                <div class="fw-bold text-dark mt-1"><?= htmlspecialchars($storeEmail) ?></div>
                                <div class="small text-muted mt-1">Respon pada hari &amp; jam kerja toko</div>
                            </div>
                        </div>
                    </div>

                    <a href="<?= htmlspecialchars($storeMapsUrl) ?>" target="_blank" rel="noopener noreferrer"
                       class="card border rounded-4 bg-white shadow-2xs p-4 text-decoration-none location-card"
                       aria-label="Buka lokasi <?= htmlspecialchars($storeName) ?> di Google Maps">
                        <div class="d-flex align-items-start gap-3">
                            <div class="rounded-3 bg-primary-subtle text-primary p-3">
                                <i class="bi bi-geo-alt fs-4"></i>
                            </div>
                            <div class="flex-grow-1">
                                <div class="small fw-bold text-secondary text-uppercase">Lokasi Toko</div>
                                <div class="fw-bold text-dark mt-1"><?= htmlspecialchars($storeName) ?></div>
                                <div class="small text-secondary mt-1"><?= htmlspecialchars($storeAddress) ?></div>
                                <div class="small fw-semibold text-primary mt-2">
                                    <i class="bi bi-box-arrow-up-right me-1"></i>Buka di Google Maps
                                </div>
                            </div>
                        </div>
                    </a>

                    <div id="pengiriman" class="card border rounded-4 bg-white shadow-2xs p-4">
                        <h2 class="h6 fw-bold text-dark mb-2">
                            <i class="bi bi-truck text-primary me-2"></i>Jam Operasional &amp; Pengiriman
                        </h2>
                        <ul class="list-unstyled small text-secondary d-grid gap-2 mb-0">
                            <li><strong class="text-dark">Jam Buka Toko:</strong> <?= htmlspecialchars($operationalHours) ?></li>
                            <li><strong class="text-dark">Jadwal Pengiriman:</strong> <?= htmlspecialchars($shippingSchedule) ?></li>
                        </ul>
                    </div>
                </div>
            </div>

            <!-- Kolom Kanan: Form Kirim Pesan -->
            <div class="col-lg-7">
                <div class="card border rounded-4 bg-white shadow-2xs p-4 p-lg-5 h-100">
                    <h2 class="h5 fw-bold text-dark mb-1">Kirim Pesan</h2>
                    <p class="small text-muted mb-4">
                        Isi formulir di bawah ini untuk menanyakan produk, penawaran material, atau bantuan pesanan.
                    </p>

                    <form action="kontak.php" method="POST" class="d-grid gap-3">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">

                        <div>
                            <label for="sender_name" class="form-label small fw-semibold text-dark">Nama Lengkap *</label>
                            <input type="text" id="sender_name" name="sender_name" class="form-control"
                                   placeholder="Masukkan nama Anda"
                                   value="<?= htmlspecialchars($_POST['sender_name'] ?? ($_SESSION['user_name'] ?? '')) ?>" required>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="sender_email" class="form-label small fw-semibold text-dark">Email *</label>
                                <input type="email" id="sender_email" name="sender_email" class="form-control"
                                       placeholder="Masukkan email Anda"
                                       value="<?= htmlspecialchars($_POST['sender_email'] ?? ($_SESSION['user_email'] ?? '')) ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="sender_phone" class="form-label small fw-semibold text-dark">No. HP / WhatsApp (Opsional)</label>
                                <input type="text" id="sender_phone" name="sender_phone" class="form-control"
                                       placeholder="08xx-xxxx-xxxx"
                                       value="<?= htmlspecialchars($_POST['sender_phone'] ?? ($_SESSION['user_phone'] ?? '')) ?>">
                            </div>
                        </div>

                        <div>
                            <label for="message" class="form-label small fw-semibold text-dark">Pesan *</label>
                            <textarea id="message" name="message" rows="5" class="form-control"
                                      placeholder="Tulis pesan atau pertanyaan Anda di sini..." required><?= htmlspecialchars($_POST['message'] ?? '') ?></textarea>
                        </div>

                        <div class="pt-2">
                            <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                                <i class="bi bi-send me-1"></i> Kirim Pesan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>