const keranjang = {};
const PERSEN_SERVICE_CHARGE = 0.03;
const NOMOR_MEJA_AKTIF = document.body.dataset.nomorMeja || "—";
const SESI_MEJA_AKTIF = document.body.dataset.sessionAktif === "1";
const ORDER_AKTIF_SERVER = (document.body.dataset.orderAktif || "").trim();
const STORAGE_KEY_LAST_ORDER = "sousrica_last_order_code";
const STORAGE_KEY_LAST_TABLE = "sousrica_last_order_table";
let kategoriAktif = "semua";

function formatRupiah(angka) {
    return new Intl.NumberFormat("id-ID", {
        style: "currency",
        currency: "IDR",
        minimumFractionDigits: 0
    }).format(angka);
}

function tampilkanKategori(kategori, tombol) {
    kategoriAktif = String(kategori);

    const semuaSection = document.querySelectorAll(".menu-section");

    semuaSection.forEach(function (section) {
        const sectionKategori = section.dataset.categorySection;
        if (kategoriAktif === "semua" || sectionKategori === kategoriAktif) {
            section.style.display = "block";
        } else {
            section.style.display = "none";
        }
    });

    const semuaTombol = document.querySelectorAll(".category-button");
    semuaTombol.forEach(function (item) {
        item.classList.remove("active");
    });

    tombol.classList.add("active");

    cariMenu();

    window.scrollTo({
        top: 0,
        behavior: "smooth"
    });
}

function cariMenu() {
    const input = document.getElementById("searchMenu");
    const keyword = input.value.toLowerCase().trim();

    const semuaSection = document.querySelectorAll(".menu-section");

    semuaSection.forEach(function (section) {
        const sectionKategori = section.dataset.categorySection;
        const sesuaiKategori = kategoriAktif === "semua" || sectionKategori === kategoriAktif;

        if (!sesuaiKategori) {
            section.style.display = "none";
            return;
        }

        const cards = section.querySelectorAll(".menu-card");
        let adaMenu = false;

        cards.forEach(function (card) {
            const nama = card.dataset.name.toLowerCase();
            if (keyword === "" || nama.includes(keyword)) {
                card.style.display = "block";
                adaMenu = true;
            } else {
                card.style.display = "none";
            }
        });

        if (adaMenu) {
            section.style.display = "block";
        } else {
            section.style.display = "none";
        }
    });
}

function tambahKeKeranjang(button) {
    const card = button.closest(".menu-card");
    const id = card.dataset.id;
    const nama = card.querySelector(".menu-name").textContent.trim();
    const harga = Number(card.dataset.price);

    if (!id || !nama || !harga) {
        return;
    }

    if (!keranjang[id]) {
        keranjang[id] = {
            id: id,
            nama: nama,
            harga: harga,
            jumlah: 1
        };
        tampilkanToast(nama + " ditambahkan ke pesanan.");
    } else {
        keranjang[id].jumlah++;
        tampilkanToast(nama + " ditambahkan lagi.");
    }

    renderKeranjang();
    denyutKeranjang();
    terbangKeKeranjang(button);
}

function tambahItemOtomatis(namaMenu, hargaMenu, idCustom) {
    const id = idCustom ? String(idCustom) : "promo-ayce-45k";
    if (!keranjang[id]) {
        keranjang[id] = {
            id: id,
            nama: namaMenu,
            harga: hargaMenu,
            jumlah: 1
        };
    } else {
        keranjang[id].jumlah++;
    }
    renderKeranjang();
    denyutKeranjang();
    terbangKeKeranjang(document.querySelector(".btn-poster-gold"));
    tampilkanToast(namaMenu + " ditambahkan ke pesanan.");
}

function bukaModalPromo() {
    const modal = document.getElementById("promoModalOverlay");
    if (!modal) {
        scrollKeKategoriPromo();
        return;
    }
    modal.classList.add("show");
    document.body.style.overflow = "hidden";
}

function tutupModalPromo() {
    const modal = document.getElementById("promoModalOverlay");
    if (!modal) return;
    modal.classList.remove("show");
    if (
        !document.getElementById("cartPanel").classList.contains("show") &&
        !document.getElementById("confirmOverlay").classList.contains("show")
    ) {
        document.body.style.overflow = "";
    }
}

function pesanMenuPromo(idMenu, namaMenu, hargaMenu, tombol) {
    tambahItemOtomatis(namaMenu, hargaMenu, String(idMenu));
    terbangKeKeranjang(tombol);
    tutupModalPromo();
}

function scrollKeKategoriPromo() {
    const sections = Array.from(document.querySelectorAll(".menu-section"));
    const promoSection = sections.find(function (sec) {
        const judul = (sec.querySelector(".section-title h2")?.textContent || "").toLowerCase();
        return judul.includes("promo") || judul.includes("event") || judul.includes("hari besar");
    }) || document.querySelector(".menu-section");

    if (promoSection) {
        promoSection.scrollIntoView({ behavior: "smooth", block: "start" });
    }
}

function ubahJumlah(id, perubahan) {
    if (!keranjang[id]) {
        return;
    }

    keranjang[id].jumlah += perubahan;

    if (keranjang[id].jumlah <= 0) {
        delete keranjang[id];
    }

    renderKeranjang();
}

function renderKeranjang() {
    const container = document.getElementById("cartItems");
    const countElement = document.getElementById("cartCount");
    const subtotalElement = document.getElementById("cartSubtotal");
    const serviceChargeElement = document.getElementById("cartServiceCharge");
    const totalElement = document.getElementById("cartTotal");
    const buttonKirim = document.getElementById("btnKirimPesanan");

    const items = Object.values(keranjang);

    let jumlahItem = 0;
    let subtotalPesanan = 0;

    if (items.length === 0) {
        container.innerHTML = `
            <div class="cart-empty">
                <div class="cart-empty-icon">
                    <svg viewBox="0 0 24 24">
                        <path d="M3 4h2l2.2 11.2a2 2 0 0 0 2 1.6h7.7a2 2 0 0 0 1.9-1.4L21 8H6"></path>
                        <circle cx="10" cy="20" r="1"></circle>
                        <circle cx="18" cy="20" r="1"></circle>
                    </svg>
                </div>
                <strong>Pesanan masih kosong</strong>
                <span style="margin-top:6px; font-size:12px;">Pilih menu untuk mulai memesan.</span>
            </div>
        `;
        buttonKirim.disabled = true;
    } else {
        container.innerHTML = items.map(function (item) {
            const subtotalItem = item.harga * item.jumlah;
            jumlahItem += item.jumlah;
            subtotalPesanan += subtotalItem;

            return `
                <div class="cart-item">
                    <div class="cart-item-top">
                        <div>
                            <p class="cart-item-name">${escapeHTML(item.nama)}</p>
                            <div class="cart-item-price">${formatRupiah(item.harga)} × ${item.jumlah}</div>
                        </div>
                        <div class="cart-item-subtotal">${formatRupiah(subtotalItem)}</div>
                    </div>
                    <div class="quantity-control">
                        <button type="button" onclick="ubahJumlah('${item.id}', -1)" aria-label="Kurangi">−</button>
                        <span>${item.jumlah}</span>
                        <button type="button" onclick="ubahJumlah('${item.id}', 1)" aria-label="Tambah">+</button>
                    </div>
                </div>
            `;
        }).join("");

        buttonKirim.disabled = false;
    }

    const serviceCharge = Math.round(subtotalPesanan * PERSEN_SERVICE_CHARGE);
    const totalEstimasi = subtotalPesanan + serviceCharge;

    countElement.textContent = jumlahItem;
    subtotalElement.textContent = formatRupiah(subtotalPesanan);
    serviceChargeElement.textContent = formatRupiah(serviceCharge);
    totalElement.textContent = formatRupiah(totalEstimasi);

    perbaruiBadgeKartu();
}

function escapeHTML(text) {
    const div = document.createElement("div");
    div.textContent = text;
    return div.innerHTML;
}

function bukaKeranjang() {
    document.getElementById("cartPanel").classList.add("show");
    document.getElementById("cartOverlay").classList.add("show");
    document.body.style.overflow = "hidden";
}

function tutupKeranjang() {
    document.getElementById("cartPanel").classList.remove("show");
    document.getElementById("cartOverlay").classList.remove("show");
    if (!document.getElementById("confirmOverlay").classList.contains("show")) {
        document.body.style.overflow = "";
    }
}

function bukaKonfirmasiPesanan() {
    const items = Object.values(keranjang);
    if (items.length === 0) {
        tampilkanToast("Pesanan masih kosong.");
        return;
    }

    let jumlahItem = 0;
    let subtotalPesanan = 0;
    items.forEach(function (item) {
        jumlahItem += item.jumlah;
        subtotalPesanan += item.harga * item.jumlah;
    });

    const serviceCharge = Math.round(subtotalPesanan * PERSEN_SERVICE_CHARGE);
    const totalEstimasi = subtotalPesanan + serviceCharge;

    document.getElementById("confirmMeja").textContent =
        NOMOR_MEJA_AKTIF !== "—" ? "MEJA " + NOMOR_MEJA_AKTIF : "Belum dipilih";
    document.getElementById("confirmJumlahItem").textContent = jumlahItem + " item";
    document.getElementById("confirmTotal").textContent = formatRupiah(totalEstimasi);

    const btnPesanModal = document.getElementById("btnKonfirmasiPesan");
    const btnBatalModal = document.getElementById("btnBatalKonfirmasi");
    btnPesanModal.disabled = false;
    btnBatalModal.disabled = false;
    btnPesanModal.textContent = "Pesan";

    document.getElementById("confirmOverlay").classList.add("show");
    document.body.style.overflow = "hidden";
}

function tutupKonfirmasiPesanan() {
    document.getElementById("confirmOverlay").classList.remove("show");
    if (!document.getElementById("cartPanel").classList.contains("show")) {
        document.body.style.overflow = "";
    }
}

/* Tombol Esc menutup pop-up konfirmasi atau keranjang */
document.addEventListener("keydown", function (event) {
    if (event.key === "Escape") {
        const confirmOverlay = document.getElementById("confirmOverlay");
        if (confirmOverlay && confirmOverlay.classList.contains("show")) {
            tutupKonfirmasiPesanan();
            return;
        }
        const promoModalOverlay = document.getElementById("promoModalOverlay");
        if (promoModalOverlay && promoModalOverlay.classList.contains("show")) {
            tutupModalPromo();
            return;
        }
        tutupKeranjang();
    }
});

/* Bersihkan penyimpanan pesanan terakhir jika sesi meja sudah ditutup/selesai */
function bersihkanPesananTerakhir() {
    try {
        localStorage.removeItem(STORAGE_KEY_LAST_ORDER);
        localStorage.removeItem(STORAGE_KEY_LAST_TABLE);
    } catch (e) { }

    const headerLink = document.getElementById("headerLastOrderLink");
    const headerCode = document.getElementById("headerLastOrderCode");
    const cartBox = document.getElementById("cartLastOrderBox");
    const cartLink = document.getElementById("cartLastOrderLink");

    if (headerCode) {
        headerCode.textContent = "";
    }
    if (headerLink) {
        headerLink.removeAttribute("href");
        headerLink.classList.remove("show");
    }
    if (cartLink) {
        cartLink.removeAttribute("href");
        cartLink.textContent = "Lihat Status Pesanan Terakhir";
    }
    if (cartBox) {
        cartBox.classList.remove("show");
    }
}

/* Simpan & tampilkan akses cepat status pesanan terakhir di perangkat */
function simpanPesananTerakhir(orderCode, meja) {
    if (!orderCode) return;
    try {
        localStorage.setItem(STORAGE_KEY_LAST_ORDER, orderCode);
        if (meja && meja !== "—") {
            localStorage.setItem(STORAGE_KEY_LAST_TABLE, meja);
        }
    } catch (e) { }
    muatPesananTerakhir();
}

function buatUrlStatusPesanan(orderCode, meja) {
    const params = new URLSearchParams();
    if (orderCode) {
        params.set("kode", orderCode);
    }
    if (meja && meja !== "—") {
        params.set("meja", meja);
    }
    return "status_pesanan.php?" + params.toString();
}

function muatPesananTerakhir() {
    let lastCode = "";
    let lastTable = "";

    try {
        lastCode = (localStorage.getItem(STORAGE_KEY_LAST_ORDER) || "").trim();
        lastTable = (localStorage.getItem(STORAGE_KEY_LAST_TABLE) || "").trim();
    } catch (e) { }

    const headerLink = document.getElementById("headerLastOrderLink");
    const headerCode = document.getElementById("headerLastOrderCode");
    const cartBox = document.getElementById("cartLastOrderBox");
    const cartLink = document.getElementById("cartLastOrderLink");

    if (NOMOR_MEJA_AKTIF !== "—") {
        if (!SESI_MEJA_AKTIF || ORDER_AKTIF_SERVER === "") {
            if (!lastTable || lastTable === NOMOR_MEJA_AKTIF) {
                bersihkanPesananTerakhir();
            }
            return;
        }

        if (lastTable && lastTable !== NOMOR_MEJA_AKTIF) {
            bersihkanPesananTerakhir();
            return;
        }

        if (!lastCode || lastCode !== ORDER_AKTIF_SERVER) {
            if (lastCode) {
                bersihkanPesananTerakhir();
            }
            return;
        }

        const urlStatus = buatUrlStatusPesanan(lastCode, NOMOR_MEJA_AKTIF);
        if (headerLink && headerCode) {
            headerCode.textContent = lastCode;
            headerLink.href = urlStatus;
            headerLink.classList.add("show");
        }
        if (cartBox && cartLink) {
            cartLink.href = urlStatus;
            cartLink.textContent = "Lihat Status Pesanan Terakhir (" + lastCode + ")";
            cartBox.classList.add("show");
        }
        return;
    }

    if (lastCode) {
        const urlStatus = buatUrlStatusPesanan(lastCode, lastTable);
        if (headerLink && headerCode) {
            headerCode.textContent = lastCode;
            headerLink.href = urlStatus;
            headerLink.classList.add("show");
        }
        if (cartBox && cartLink) {
            cartLink.href = urlStatus;
            cartLink.textContent = "Lihat Status Pesanan Terakhir (" + lastCode + ")";
            cartBox.classList.add("show");
        }
    }
}

/* Efek denyut tombol keranjang saat item ditambah (hanya tampilan) */
function denyutKeranjang() {
    const tombol = document.getElementById("cartButton");
    if (!tombol) {
        return;
    }
    tombol.classList.remove("bump");
    void tombol.offsetWidth;
    tombol.classList.add("bump");
}

/* Lencana jumlah (×2, ×3) pada kartu menu (hanya tampilan, membaca data keranjang) */
function perbaruiBadgeKartu() {
    document.querySelectorAll(".menu-card").forEach(function (card) {
        const item = keranjang[card.dataset.id];
        let badge = card.querySelector(".qty-badge");

        if (item) {
            if (!badge) {
                badge = document.createElement("span");
                badge.className = "qty-badge";
                card.appendChild(badge);
            }
            badge.textContent = "×" + item.jumlah;
            card.classList.add("di-keranjang");
        } else {
            if (badge) {
                badge.remove();
            }
            card.classList.remove("di-keranjang");
        }
    });
}

/* Titik emas terbang dari tombol ke keranjang (hanya tampilan) */
function terbangKeKeranjang(sumber) {
    try {
        const tujuan = document.getElementById("cartButton");

        if (
            !sumber ||
            !tujuan ||
            (window.matchMedia && window.matchMedia("(prefers-reduced-motion: reduce)").matches)
        ) {
            return;
        }

        const a = sumber.getBoundingClientRect();
        const b = tujuan.getBoundingClientRect();

        const titik = document.createElement("div");
        titik.className = "terbang";
        titik.style.left = (a.left + a.width / 2) + "px";
        titik.style.top = (a.top + a.height / 2) + "px";
        document.body.appendChild(titik);

        const dx = (b.left + b.width / 2) - (a.left + a.width / 2);
        const dy = (b.top + b.height / 2) - (a.top + a.height / 2);

        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                titik.style.transform = "translate(" + dx + "px," + dy + "px) scale(.35)";
                titik.style.opacity = "0.25";
            });
        });

        setTimeout(function () {
            titik.remove();
        }, 750);
    } catch (e) { }
}

let toastTimer;

function tampilkanToast(pesan) {
    const toast = document.getElementById("toast");
    toast.textContent = pesan;
    toast.classList.add("show");
    clearTimeout(toastTimer);
    toastTimer = setTimeout(function () {
        toast.classList.remove("show");
    }, 1800);
}

function kirimPesanan() {
    const items = Object.values(keranjang);

    if (items.length === 0) {
        tampilkanToast("Pesanan masih kosong.");
        tutupKonfirmasiPesanan();
        return;
    }

    const buttonKirim = document.getElementById("btnKirimPesanan");
    const btnPesanModal = document.getElementById("btnKonfirmasiPesan");
    const btnBatalModal = document.getElementById("btnBatalKonfirmasi");

    buttonKirim.disabled = true;
    buttonKirim.textContent = "Pesan";

    if (btnPesanModal) {
        btnPesanModal.disabled = true;
        btnPesanModal.textContent = "Pesan";
    }
    if (btnBatalModal) {
        btnBatalModal.disabled = true;
    }

    const formData = new FormData();
    formData.append("aksi", "kirim_pesanan");
    formData.append("nomor_meja", NOMOR_MEJA_AKTIF);
    formData.append("pesanan", JSON.stringify(items));

    fetch(window.location.href, {
        method: "POST",
        body: formData
    })
        .then(function (response) {
            return response.json();
        })
        .then(function (data) {
            if (data.success) {
                Object.keys(keranjang).forEach(function (key) {
                    delete keranjang[key];
                });

                simpanPesananTerakhir(data.order_code, NOMOR_MEJA_AKTIF);
                renderKeranjang();
                tampilkanToast("Pesanan berhasil dikirim. Mengarahkan ke status...");

                const tujuanStatus = buatUrlStatusPesanan(data.order_code, NOMOR_MEJA_AKTIF);

                setTimeout(function () {
                    window.location.href = tujuanStatus;
                }, 1000);
            } else {
                tampilkanToast(data.message || "Pesanan gagal dikirim.");
                buttonKirim.disabled = false;
                buttonKirim.textContent = "Pesan";
                if (btnPesanModal) {
                    btnPesanModal.disabled = false;
                    btnPesanModal.textContent = "Pesan";
                }
                if (btnBatalModal) {
                    btnBatalModal.disabled = false;
                }
            }
        })
        .catch(function (error) {
            console.error(error);
            tampilkanToast("Terjadi kesalahan saat mengirim pesanan.");
            buttonKirim.disabled = false;
            buttonKirim.textContent = "Pesan";
            if (btnPesanModal) {
                btnPesanModal.disabled = false;
                btnPesanModal.textContent = "Pesan";
            }
            if (btnBatalModal) {
                btnBatalModal.disabled = false;
            }
        });
}

renderKeranjang();
muatPesananTerakhir();


/* ==================================================
   EFEK TAMPILAN TAMBAHAN (TIDAK MENYENTUH DATA PESANAN)
================================================== */

/* 1. Bagian menu muncul halus saat di-scroll */
(function () {
    if (!("IntersectionObserver" in window)) {
        return;
    }

    const pengamat = new IntersectionObserver(function (daftar) {
        daftar.forEach(function (entri) {
            if (entri.isIntersecting) {
                entri.target.classList.add("in");
                pengamat.unobserve(entri.target);
            }
        });
    }, { threshold: 0.06 });

    document.querySelectorAll(".menu-section, .info-bar").forEach(function (el) {
        el.classList.add("reveal");
        pengamat.observe(el);
    });
})();

/* 2. Kartu miring halus mengikuti kursor (hanya perangkat dengan mouse) */
(function () {
    if (!window.matchMedia || !window.matchMedia("(hover: hover)").matches) {
        return;
    }

    document.querySelectorAll(".menu-card").forEach(function (card) {
        card.addEventListener("mousemove", function (e) {
            const r = card.getBoundingClientRect();
            const x = (e.clientX - r.left) / r.width - 0.5;
            const y = (e.clientY - r.top) / r.height - 0.5;
            card.style.setProperty("--ry", (x * 7) + "deg");
            card.style.setProperty("--rx", (-y * 7) + "deg");
        });

        card.addEventListener("mouseleave", function () {
            card.style.setProperty("--rx", "0deg");
            card.style.setProperty("--ry", "0deg");
        });
    });
})();

/* 3. Tombol kembali ke atas */
(function () {
    const tombol = document.getElementById("topButton");

    if (!tombol) {
        return;
    }

    window.addEventListener("scroll", function () {
        if (window.scrollY > 600) {
            tombol.classList.add("show");
        } else {
            tombol.classList.remove("show");
        }
    }, { passive: true });
})();