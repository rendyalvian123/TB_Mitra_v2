/**
 * Main JavaScript - Toko Bangunan Mitra (TB Mitra)
 * Menangani interaksi UI, tambah produk ke keranjang via AJAX,
 * pembaruan badge jumlah item keranjang, serta validasi form dasar.
 */
document.addEventListener('DOMContentLoaded', function () {
    initAddToCartForms();
    initAutoDismissAlerts();
    initCheckoutCardHighlight();
});

/**
 * Menampilkan notifikasi toast/alert mengambang di pojok kanan bawah
 */
function showToastNotification(message, type = 'success') {
    let container = document.getElementById('tbToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'tbToastContainer';
        container.className = 'toast-container position-fixed bottom-0 end-0 p-3';
        container.style.zIndex = '1080';
        document.body.appendChild(container);
    }

    const bgClass = {
        success: 'text-bg-primary',
        warning: 'text-bg-warning',
        danger: 'text-bg-danger',
        info: 'text-bg-secondary',
    }[type] || 'text-bg-primary';

    const toastEl = document.createElement('div');
    toastEl.className = `toast align-items-center ${bgClass} border-0 shadow`;
    toastEl.setAttribute('role', 'alert');
    toastEl.setAttribute('aria-live', 'assertive');
    toastEl.setAttribute('aria-atomic', 'true');

    toastEl.innerHTML = `
        <div class="d-flex">
            <div class="toast-body small fw-semibold"></div>
            <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button>
        </div>
    `;
    toastEl.querySelector('.toast-body').textContent = message;

    container.appendChild(toastEl);

    if (window.bootstrap && typeof window.bootstrap.Toast === 'function') {
        const toastInstance = new window.bootstrap.Toast(toastEl, { delay: 3200 });
        toastInstance.show();
        toastEl.addEventListener('hidden.bs.toast', () => toastEl.remove());
    } else {
        setTimeout(() => toastEl.remove(), 3200);
    }
}

/**
 * Memperbarui angka badge jumlah item keranjang di header
 */
function updateHeaderCartBadge(totalItems) {
    const badge = document.getElementById('cartBadge');
    if (!badge) return;

    const count = parseInt(totalItems, 10) || 0;
    badge.textContent = count;
    badge.classList.remove('d-none');
}

/**
 * Menangani submit form ".add-to-cart-form" secara asynchronous (AJAX)
 * Jika server merespons butuh login (Pengunjung), otomatis arahkan ke login.php
 */
function initAddToCartForms() {
    const forms = document.querySelectorAll('.add-to-cart-form');
    if (!forms.length) return;

    forms.forEach((form) => {
        form.addEventListener('submit', async function (event) {
            event.preventDefault();

            const submitBtn = form.querySelector('button[type="submit"]');
            const originalHtml = submitBtn ? submitBtn.innerHTML : '';

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Menambahkan...';
            }

            try {
                const formData = new FormData(form);
                const response = await fetch(form.getAttribute('action') || 'api/cart-add.php', {
                    method: 'POST',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    body: formData,
                });

                const data = await response.json();

                if (data.redirect) {
                    window.location.href = data.redirect;
                    return;
                }

                if (response.ok && data.ok) {
                    if (typeof data.cart_count !== 'undefined') {
                        updateHeaderCartBadge(data.cart_count);
                    }
                    showToastNotification(data.message || 'Produk berhasil ditambahkan ke keranjang.', 'success');
                } else {
                    showToastNotification(data.message || 'Gagal menambahkan produk ke keranjang.', 'warning');
                }
            } catch (err) {
                // Fallback ke submit normal jika terjadi gangguan fetch
                form.submit();
                return;
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = originalHtml;
                }
            }
        });
    });
}

/**
 * Menutup otomatis alert notifikasi setelah 5 detik
 */
function initAutoDismissAlerts() {
    const alerts = document.querySelectorAll('.alert.alert-dismissible');
    alerts.forEach((alertEl) => {
        setTimeout(() => {
            if (window.bootstrap && typeof window.bootstrap.Alert === 'function') {
                const bsAlert = window.bootstrap.Alert.getOrCreateInstance(alertEl);
                bsAlert.close();
            } else {
                alertEl.remove();
            }
        }, 5000);
    });
}

/**
 * Menandai kartu pilihan alamat & metode pembayaran yang aktif pada halaman checkout
 */
function initCheckoutCardHighlight() {
    const paymentRadios = document.querySelectorAll('.payment-radio');
    if (!paymentRadios.length) return;

    const refreshStyles = () => {
        paymentRadios.forEach((radio) => {
            const cardLabel = radio.closest('label');
            if (!cardLabel) return;
            if (radio.checked) {
                cardLabel.classList.add('border-primary', 'bg-primary-subtle');
                cardLabel.classList.remove('bg-white');
            } else {
                cardLabel.classList.remove('border-primary', 'bg-primary-subtle');
                cardLabel.classList.add('bg-white');
            }
        });
    };

    paymentRadios.forEach((radio) => radio.addEventListener('change', refreshStyles));
    refreshStyles();
}