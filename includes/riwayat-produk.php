<?php
/**
 * Helper riwayat produk (log perubahan produk & stok).
 * Dipakai oleh admin/produk.php dan pelanggan/checkout.php.
 * Tabel `riwayat_produk` dibuat otomatis jika belum ada.
 */

function pastikan_tabel_riwayat_produk(PDO $pdo): void
{
    if (!empty($_SESSION['tabel_riwayat_produk_ok'])) {
        return;
    }
    try {
        // Catatan: DDL menyebabkan commit implisit di MySQL, jadi JANGAN dipanggil di dalam transaksi.
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS riwayat_produk (
                id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                produk_id     INT UNSIGNED NOT NULL,
                sku           VARCHAR(50)  NULL,
                nama_produk   VARCHAR(255) NULL,
                aksi          VARCHAR(30)  NOT NULL,
                stok_sebelum  INT NULL,
                stok_sesudah  INT NULL,
                perubahan_stok INT NULL,
                perubahan     TEXT NULL,
                catatan       VARCHAR(255) NULL,
                user_id       INT UNSIGNED NULL,
                nama_user     VARCHAR(100) NULL,
                dibuat_pada   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_riwayat_produk (produk_id, id),
                INDEX idx_riwayat_waktu (dibuat_pada)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $_SESSION['tabel_riwayat_produk_ok'] = true;
    } catch (Throwable $e) {
        error_log('Gagal membuat tabel riwayat_produk: ' . $e->getMessage());
    }
}

/**
 * Catat satu baris riwayat. Tidak pernah melempar error agar proses utama tidak terganggu.
 *
 * Kunci $d: produk_id, sku, nama_produk, aksi, stok_sebelum, stok_sesudah, perubahan (array), catatan
 */
function catat_riwayat_produk(PDO $pdo, array $d): bool
{
    try {
        $sebelum = isset($d['stok_sebelum']) ? (int) $d['stok_sebelum'] : null;
        $sesudah = isset($d['stok_sesudah']) ? (int) $d['stok_sesudah'] : null;
        $selisih = ($sebelum !== null && $sesudah !== null) ? $sesudah - $sebelum : null;
        $perubahan = !empty($d['perubahan'])
            ? json_encode(array_values($d['perubahan']), JSON_UNESCAPED_UNICODE)
            : null;

        $stmt = $pdo->prepare(
            'INSERT INTO riwayat_produk
                (produk_id, sku, nama_produk, aksi, stok_sebelum, stok_sesudah, perubahan_stok,
                 perubahan, catatan, user_id, nama_user)
             VALUES
                (:pid, :sku, :nama, :aksi, :sb, :ss, :sel, :per, :cat, :uid, :unama)'
        );
        $catatan = isset($d['catatan']) ? trim((string) $d['catatan']) : '';
        return $stmt->execute([
            ':pid'   => (int) $d['produk_id'],
            ':sku'   => $d['sku'] ?? null,
            ':nama'  => $d['nama_produk'] ?? null,
            ':aksi'  => (string) $d['aksi'],
            ':sb'    => $sebelum,
            ':ss'    => $sesudah,
            ':sel'   => $selisih,
            ':per'   => $perubahan,
            ':cat'   => $catatan !== '' ? mb_substr($catatan, 0, 255) : null,
            ':uid'   => !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null,
            ':unama' => isset($_SESSION['user_name']) ? mb_substr((string) $_SESSION['user_name'], 0, 100) : null,
        ]);
    } catch (Throwable $e) {
        error_log('Gagal mencatat riwayat produk: ' . $e->getMessage());
        return false;
    }
}

/** Label, warna badge Bootstrap, dan ikon untuk tiap jenis aksi. */
function label_aksi_riwayat(string $aksi): array
{
    return match ($aksi) {
        'dibuat'        => ['Produk Dibuat',     'success',   'bi-plus-circle'],
        'diubah'        => ['Data Diubah',       'primary',   'bi-pencil-square'],
        'stok_tambah'   => ['Stok Ditambah',     'success',   'bi-box-arrow-in-down'],
        'stok_kurang'   => ['Stok Dikurangi',    'danger',    'bi-box-arrow-up'],
        'terjual'       => ['Terjual (Pesanan)', 'warning',   'bi-cart-check'],
        'dinonaktifkan' => ['Dinonaktifkan',     'secondary', 'bi-slash-circle'],
        'dihapus'       => ['Dihapus',           'dark',      'bi-trash'],
        default         => [ucfirst(str_replace('_', ' ', $aksi)), 'secondary', 'bi-dot'],
    };
}

function format_nilai_riwayat(mixed $v, string $tipe, array $kategori = []): string
{
    if ($v === null || $v === '') {
        return '-';
    }
    switch ($tipe) {
        case 'rupiah':
            return function_exists('format_rupiah')
                ? format_rupiah((float) $v)
                : 'Rp ' . number_format((float) $v, 0, ',', '.');
        case 'desimal':
            return rtrim(rtrim(number_format((float) $v, 2, ',', '.'), '0'), ',');
        case 'bool':
            return ((int) $v) ? 'Ya' : 'Tidak';
        case 'kategori':
            return $kategori[(int) $v] ?? ('#' . (int) $v);
        case 'angka':
            return (string) (int) $v;
        case 'status':
            return ucfirst((string) $v);
        default:
            return mb_strimwidth(trim((string) $v), 0, 60, '…');
    }
}

/**
 * Bandingkan data produk lama & baru, kembalikan daftar kolom yang berubah:
 * [['label' => 'Harga Satuan', 'lama' => 'Rp 20.000', 'baru' => 'Rp 25.000'], ...]
 *
 * @param array $kategori peta id => nama kategori
 */
function bandingkan_data_produk(array $lama, array $baru, array $kategori = []): array
{
    $definisi = [
        'category_id'       => ['Kategori', 'kategori'],
        'sku'               => ['SKU', 'teks'],
        'name'              => ['Nama Produk', 'teks'],
        'description'       => ['Deskripsi', 'teks'],
        'price'             => ['Harga Satuan', 'rupiah'],
        'wholesale_price'   => ['Harga Grosir', 'rupiah'],
        'wholesale_min_qty' => ['Min. Qty Grosir', 'angka'],
        'unit'              => ['Satuan', 'teks'],
        'weight_kg'         => ['Berat per Satuan (kg)', 'desimal'],
        'stock'             => ['Stok', 'angka'],
        'min_stock'         => ['Batas Stok Menipis', 'angka'],
        'rack_code'         => ['Kode Rak', 'teks'],
        'is_featured'       => ['Produk Pilihan Beranda', 'bool'],
        'status'            => ['Status', 'status'],
    ];
    $numerik = ['angka', 'rupiah', 'desimal', 'bool', 'kategori'];
    $hasil   = [];

    foreach ($definisi as $kolom => [$label, $tipe]) {
        $a = $lama[$kolom] ?? null;
        $b = $baru[$kolom] ?? null;
        $a = ($a === '') ? null : $a;
        $b = ($b === '') ? null : $b;

        if (in_array($tipe, $numerik, true)) {
            $beda = ($a === null) !== ($b === null)
                || ($a !== null && abs((float) $a - (float) $b) > 0.00001);
        } else {
            $beda = trim((string) $a) !== trim((string) $b);
        }

        if ($beda) {
            $hasil[] = [
                'label' => $label,
                'lama'  => format_nilai_riwayat($a, $tipe, $kategori),
                'baru'  => format_nilai_riwayat($b, $tipe, $kategori),
            ];
        }
    }
    return $hasil;
}
