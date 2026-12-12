'use strict';

let cart = [];
let toastTimer = null;

const searchMenu = document.getElementById('searchMenu');
const filterKategori = document.getElementById('filterKategori');
const cartItemsElement = document.getElementById('cartItems');
const tombolPembayaran = document.getElementById('btnLanjutPembayaran');
const tombolKosongkan = document.getElementById('btnKosongkan');

function formatRupiah(angka) {
    const nilai = Number(angka) || 0;
    return 'Rp' + Math.round(nilai).toLocaleString('id-ID');
}

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, function(char) {
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return map[char];
    });
}

function tampilkanToast(pesan, jenis = '') {
    const toast = document.getElementById('toast');
    toast.textContent = pesan;
    toast.className = 'toast show' + (jenis ? ' ' + jenis : '');

    clearTimeout(toastTimer);
    toastTimer = setTimeout(function() {
        toast.className = 'toast';
    }, 2600);
}

function hitungSubtotal() {
    return cart.reduce(function(total, item) {
        return total + (Number(item.harga) * Number(item.quantity));
    }, 0);
}

function hitungJumlahItem() {
    return cart.reduce(function(total, item) {
        return total + Number(item.quantity);
    }, 0);
}

function tambahMenu(id, nama, harga) {
    const menuId = Number(id);
    const menuHarga = Number(harga);

    if (!Number.isInteger(menuId) || menuId <= 0 || !Number.isFinite(menuHarga) || menuHarga < 0) {
        tampilkanToast('Data menu tidak valid.', 'error');
        return;
    }

    const item = cart.find(function(menu) {
        return Number(menu.id) === menuId;
    });

    if (item) {
        item.quantity += 1;
    } else {
        cart.push({
            id: menuId,
            nama: String(nama),
            harga: menuHarga,
            quantity: 1
        });
    }

    renderCart();
    tampilkanToast(String(nama) + ' ditambahkan.');
}

function ubahJumlah(id, perubahan) {
    const menuId = Number(id);
    const item = cart.find(function(menu) {
        return Number(menu.id) === menuId;
    });

    if (!item) return;

    item.quantity += Number(perubahan);

    if (item.quantity <= 0) {
        cart = cart.filter(function(menu) {
            return Number(menu.id) !== menuId;
        });
    }

    renderCart();
}

function hapusMenu(id) {
    const menuId = Number(id);
    cart = cart.filter(function(menu) {
        return Number(menu.id) !== menuId;
    });

    renderCart();
    tampilkanToast('Menu dihapus dari keranjang.');
}

function kosongkanKeranjang() {
    if (cart.length === 0) return;
    const yakin = confirm('Kosongkan semua menu dari keranjang?');
    if (!yakin) return;

    cart = [];
    renderCart();
    tampilkanToast('Keranjang berhasil dikosongkan.');
}

function renderCart() {
    if (cart.length === 0) {
        cartItemsElement.innerHTML = `
            <div class="cart-empty">
                <div class="cart-empty-icon">🛒</div>
                <strong>Keranjang masih kosong</strong><br>
                Tekan tombol “Tambah” pada menu.
            </div>
        `;
    } else {
        let html = '';

        cart.forEach(function(item) {
            const jumlah = Number(item.quantity) || 0;
            const harga = Number(item.harga) || 0;
            const subtotalItem = jumlah * harga;
            const id = Number(item.id);

            html += `
                <div class="cart-item">
                    <div class="cart-item-top">
                        <div>
                            <h4 class="cart-item-name">
                                ${escapeHtml(item.nama)}
                            </h4>
                            <div class="cart-item-price">
                                ${formatRupiah(harga)} / item
                            </div>
                        </div>

                        <button
                            type="button"
                            class="remove-item"
                            data-remove-id="${id}"
                            aria-label="Hapus ${escapeHtml(item.nama)}"
                            title="Hapus menu">×</button>
                    </div>

                    <div class="cart-item-bottom">
                        <div class="qty-controls">
                            <button
                                type="button"
                                data-change-id="${id}"
                                data-change="-1"
                                aria-label="Kurangi jumlah">−</button>

                            <span class="qty-number">${jumlah}</span>

                            <button
                                type="button"
                                data-change-id="${id}"
                                data-change="1"
                                aria-label="Tambah jumlah">+</button>
                        </div>

                        <div class="cart-item-subtotal">
                            ${formatRupiah(subtotalItem)}
                        </div>
                    </div>
                </div>
            `;
        });

        cartItemsElement.innerHTML = html;
    }

    const subtotal = hitungSubtotal();
    const serviceCharge = Math.round(subtotal * 0.03);
    const total = subtotal + serviceCharge;
    const jumlahItem = hitungJumlahItem();

    document.getElementById('cartCount').textContent = jumlahItem;
    document.getElementById('cartTotal').textContent = formatRupiah(subtotal);
    document.getElementById('cartServiceCharge').textContent = formatRupiah(serviceCharge);
    document.getElementById('cartGrandTotal').textContent = formatRupiah(total);

    tombolPembayaran.disabled = cart.length === 0;
    tombolKosongkan.disabled = cart.length === 0;
}

function lanjutPembayaran() {
    if (cart.length === 0) {
        tampilkanToast('Tambahkan menu terlebih dahulu.', 'error');
        return;
    }

    const subtotal = hitungSubtotal();
    const serviceCharge = Math.round(subtotal * 0.03);
    const total = subtotal + serviceCharge;

    const cartUntukPembayaran = cart.map(function(item) {
        return {
            id: Number(item.id),
            nama: String(item.nama),
            harga: Number(item.harga),
            quantity: Number(item.quantity)
        };
    });

    try {
        sessionStorage.setItem('cartSousrica', JSON.stringify(cartUntukPembayaran));
        sessionStorage.setItem('cartSousricaServiceCharge', String(serviceCharge));
        sessionStorage.setItem('cartSousricaTotal', String(total));

        window.location.href = 'pembayaran.php';
    } catch (error) {
        console.error('Gagal menyimpan keranjang:', error);
        tampilkanToast('Keranjang gagal disimpan. Periksa pengaturan browser.', 'error');
    }
}

document.querySelectorAll('[data-add-menu]').forEach(function(button) {
    button.addEventListener('click', function() {
        const card = button.closest('[data-menu-card]');
        if (!card) return;

        tambahMenu(
            card.dataset.id,
            card.dataset.name,
            card.dataset.price
        );
    });
});

cartItemsElement.addEventListener('click', function(event) {
    const tombolJumlah = event.target.closest('[data-change-id]');
    if (tombolJumlah) {
        ubahJumlah(tombolJumlah.dataset.changeId, tombolJumlah.dataset.change);
        return;
    }

    const tombolHapus = event.target.closest('[data-remove-id]');
    if (tombolHapus) {
        hapusMenu(tombolHapus.dataset.removeId);
    }
});

tombolPembayaran.addEventListener('click', lanjutPembayaran);
tombolKosongkan.addEventListener('click', kosongkanKeranjang);

function filterMenu() {
    const kataKunci = searchMenu.value.trim().toLocaleLowerCase('id-ID');
    const kategoriDipilih = filterKategori.value;

    const semuaCard = document.querySelectorAll('[data-menu-card]');
    const semuaKategori = document.querySelectorAll('.category-block');

    let jumlahTerlihat = 0;

    semuaCard.forEach(function(card) {
        const nama = (card.dataset.name || '').toLocaleLowerCase('id-ID');
        const kategori = card.dataset.category || '';

        const cocokNama = nama.includes(kataKunci);
        const cocokKategori = kategoriDipilih === '' || kategori === kategoriDipilih;
        const terlihat = cocokNama && cocokKategori;

        card.style.display = terlihat ? '' : 'none';
        if (terlihat) jumlahTerlihat++;
    });

    semuaKategori.forEach(function(section) {
        const adaMenu = Array.from(
            section.querySelectorAll('[data-menu-card]')
        ).some(function(card) {
            return card.style.display !== 'none';
        });

        section.style.display = adaMenu ? '' : 'none';
    });

    document.getElementById('hasilPencarian').textContent = jumlahTerlihat + ' menu ditemukan';
    const noResults = document.getElementById('noResults');
    if (noResults) {
        noResults.hidden = jumlahTerlihat !== 0;
    }
}

searchMenu.addEventListener('input', filterMenu);
filterKategori.addEventListener('change', filterMenu);

const sekarang = new Date();
document.getElementById('tanggalHariIni').textContent =
    sekarang.toLocaleDateString('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric'
    });

renderCart();
