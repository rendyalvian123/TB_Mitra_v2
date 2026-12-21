</main>

<footer class="bg-dark text-white pt-5 pb-4 mt-auto" style="background-color: #0b2545 !important;">
    <div class="container">
        <div class="row g-4 pb-4 border-bottom border-white border-opacity-10">
            <div class="col-lg-4">
                <div class="d-inline-flex align-items-center gap-2 bg-white text-dark rounded-2 px-3 py-2 mb-3">
                    <i class="bi bi-hammer text-primary fs-5"></i>
                    <span class="fw-bold text-primary"><?= htmlspecialchars(STORE_SHORT_NAME) ?></span>
                </div>
                <p class="small text-white-50 mb-0">
                    Bangun Impian Anda Bersama Kami! Menyediakan bahan bangunan dan alat-alat listrik berkualitas dengan pelayanan terpercaya.
                </p>
            </div>

            <div class="col-6 col-lg-2">
    <h6 class="fw-bold mb-3">Informasi</h6>
    <ul class="list-unstyled small d-grid gap-2">
        <li><a href="tentang-kami.php" class="text-white-50 text-decoration-none">Tentang Kami</a></li>
        <li><a href="kontak.php" class="text-white-50 text-decoration-none">Kontak</a></li>
        <li><a href="faq.php" class="text-white-50 text-decoration-none">FAQ</a></li>
        <li><a href="tentang-kami.php#privasi" class="text-white-50 text-decoration-none">Kebijakan Privasi</a></li>
    </ul>
</div>

            <div class="col-6 col-lg-3">
    <h6 class="fw-bold mb-3">Layanan Pelanggan</h6>
    <ul class="list-unstyled small d-grid gap-2">
        <li><a href="faq.php#cara-belanja" class="text-white-50 text-decoration-none">Cara Belanja</a></li>
        <li><a href="faq.php#pengiriman" class="text-white-50 text-decoration-none">Pengiriman</a></li>
        <li><a href="faq.php#pembayaran" class="text-white-50 text-decoration-none">Pembayaran</a></li>
        <li><a href="faq.php#retur" class="text-white-50 text-decoration-none">Pengembalian Barang</a></li>
    </ul>
</div>

            <div class="col-lg-3">
                <h6 class="fw-bold mb-3">Hubungi Kami</h6>
                <ul class="list-unstyled small d-grid gap-2 text-white-50">
                    <li><i class="bi bi-telephone me-2 text-info"></i><?= htmlspecialchars(STORE_PHONE) ?></li>
                    <li><i class="bi bi-envelope me-2 text-info"></i><?= htmlspecialchars(STORE_EMAIL) ?></li>
                    <li><i class="bi bi-geo-alt me-2 text-info"></i><?= htmlspecialchars(STORE_ADDRESS) ?></li>
                </ul>
            </div>
        </div>

        <div class="pt-3 text-center small text-white-50">
            &copy; <?= date('Y') ?> <?= htmlspecialchars(STORE_NAME) ?>. Semua Hak Dilindungi.
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/main.js"></script>
</body>
</html>