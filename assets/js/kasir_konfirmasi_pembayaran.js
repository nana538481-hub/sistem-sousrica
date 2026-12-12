"use strict";

let cart = [];
let subtotal = 0;
let serviceCharge = 0;
let total = 0;

let notificationAction = null;
let pembayaranSedangDiproses = false;
let pembayaranBerhasil = false;

const __payEl = document.getElementById('pembayaranData');
const __payData = __payEl ? JSON.parse(__payEl.textContent || '{}') : {};
const sessionMode = __payData.sessionMode ?? 'manual';
const sessionCart = __payData.sessionCart ?? [];
const sessionTable = __payData.sessionTable ?? '';
const sessionError = __payData.sessionError ?? '';
const currentSessionId = __payData.currentSessionId ?? null;
const subtotalDariServer = __payData.subtotalDariServer ?? 0;

document.addEventListener("DOMContentLoaded", function () {
    const orderType = document.getElementById("orderType");
    const tableNumber = document.getElementById("tableNumber");
    const sessionNotice = document.getElementById("sessionNotice");

    if (sessionMode === "invalid") {
        if (sessionNotice && sessionError) {
            sessionNotice.textContent = sessionError;
            sessionNotice.hidden = false;
        }

        tampilkanKeranjangKosong(
            sessionError || "Sesi meja tidak valid."
        );

        tampilkanNotifikasi(
            "error",
            "Sesi Meja Tidak Valid",
            sessionError || "Sesi meja tidak valid."
        );

        return;
    }

    if (sessionMode === "valid") {
        cart = Array.isArray(sessionCart) ? sessionCart : [];

        orderType.value = "dine_in";
        orderType.disabled = true;

        tableNumber.value = sessionTable;
        tableNumber.readOnly = true;

        document.getElementById("tableGroup").style.display = "block";

        subtotal = Number(subtotalDariServer) || 0;

        renderCart();
        ubahMetodePembayaran();

        return;
    }

    const savedCart = sessionStorage.getItem("cartSousrica");

    if (!savedCart) {
        tampilkanKeranjangKosong(
            "Tidak ada pesanan. Silakan kembali ke halaman transaksi."
        );

        return;
    }

    try {
        cart = JSON.parse(savedCart);

        if (!Array.isArray(cart) || cart.length === 0) {
            throw new Error("Keranjang kosong atau tidak valid.");
        }

        renderCart();
        ubahJenisPesanan();
        ubahMetodePembayaran();
    } catch (error) {
        console.error("Gagal membaca keranjang:", error);

        tampilkanKeranjangKosong(
            "Data pesanan tidak valid. Silakan kembali ke halaman transaksi."
        );
    }
});

function formatRupiah(angka) {
    const nilai = Number(angka);

    return "Rp" + (
        Number.isFinite(nilai) ? nilai : 0
    ).toLocaleString("id-ID", {
        maximumFractionDigits: 0
    });
}

function tampilkanKeranjangKosong(pesan) {
    cart = [];
    subtotal = 0;

    const container = document.getElementById("cartContainer");
    container.replaceChildren();

    const empty = document.createElement("div");
    empty.className = "empty";
    empty.textContent = pesan;

    container.appendChild(empty);

    document.getElementById("payButton").disabled = true;

    perbaruiRingkasan();
}

function renderCart() {
    const container = document.getElementById("cartContainer");
    container.replaceChildren();

    let hitungSubtotal = 0;
    let jumlahItemValid = 0;

    if (!Array.isArray(cart) || cart.length === 0) {
        tampilkanKeranjangKosong("Tidak ada detail pesanan.");
        return;
    }

    cart.forEach(function (item) {
        const nama = String(
            item.nama ?? item.menu_name ?? item.menuName ?? "Menu"
        );

        const harga = Number(item.harga ?? item.price ?? 0);
        const jumlah = Number(item.jumlah ?? item.quantity ?? 0);

        if (
            !Number.isFinite(harga) ||
            !Number.isFinite(jumlah) ||
            harga < 0 ||
            jumlah <= 0
        ) {
            console.warn("Item pesanan tidak valid:", item);
            return;
        }

        const itemSubtotal = harga * jumlah;

        hitungSubtotal += itemSubtotal;
        jumlahItemValid++;

        const row = document.createElement("div");
        row.className = "item";

        const info = document.createElement("div");
        info.className = "item-info";

        const name = document.createElement("strong");
        name.textContent = nama;

        const detail = document.createElement("span");
        detail.textContent = jumlah + " × " + formatRupiah(harga);

        const amount = document.createElement("strong");
        amount.textContent = formatRupiah(itemSubtotal);

        info.append(name, detail);
        row.append(info, amount);

        container.appendChild(row);
    });

    if (jumlahItemValid === 0) {
        tampilkanKeranjangKosong("Detail pesanan tidak valid.");
        return;
    }

    subtotal = sessionMode === "valid"
        ? Number(subtotalDariServer)
        : hitungSubtotal;

    perbaruiRingkasan();

    document.getElementById("payButton").disabled = false;
}

function perbaruiRingkasan() {
    serviceCharge = Math.round(subtotal * 0.03);
    total = subtotal + serviceCharge;

    document.getElementById("subtotal").textContent =
        formatRupiah(subtotal);

    document.getElementById("serviceChargeDisplay").textContent =
        formatRupiah(serviceCharge);

    document.getElementById("totalDisplay").textContent =
        formatRupiah(total);

    document.getElementById("qrisTotalNominal").textContent = formatRupiah(total);
    document.getElementById("qrisModalNominal").textContent = formatRupiah(total);

    hitungKembalian();
}

function bukaModalQris() {
    document.getElementById("qrisModal").classList.add("show");
}

function tutupModalQrisLangsung() {
    document.getElementById("qrisModal").classList.remove("show");
}

function tutupModalQris(event) {
    if (event.target.id === "qrisModal") {
        document.getElementById("qrisModal").classList.remove("show");
    }
}

function ubahJenisPesanan() {
    if (sessionMode === "valid") {
        document.getElementById("orderType").value = "dine_in";
        return;
    }

    const orderType = document.getElementById("orderType").value;
    const tableGroup = document.getElementById("tableGroup");
    const tableNumber = document.getElementById("tableNumber");

    if (orderType === "dine_in") {
        tableGroup.style.display = "block";
    } else {
        tableGroup.style.display = "none";
        tableNumber.value = "";
    }
}

function ubahMetodePembayaran() {
    const selected = document.querySelector(
        'input[name="paymentMethod"]:checked'
    );

    const amountInput = document.getElementById("paymentAmount");
    const qrisBox = document.getElementById("qrisBox");

    if (!selected) {
        return;
    }

    if (selected.value === "qris") {
        qrisBox.classList.add("show");
    } else {
        qrisBox.classList.remove("show");
    }

    if (selected.value === "cash") {
        amountInput.disabled = false;
        amountInput.value = "";
        amountInput.placeholder = "Masukkan jumlah uang tunai";
    } else {
        amountInput.disabled = true;
        amountInput.value = String(total);
        amountInput.placeholder = "Sesuai total transaksi";
    }

    hitungKembalian();
}

function hitungKembalian() {
    const selected = document.querySelector(
        'input[name="paymentMethod"]:checked'
    );

    const input = document.getElementById("paymentAmount");

    const uangDibayar = selected && selected.value !== "cash"
        ? total
        : Number(input.value || 0);

    const kembalian = Math.max(0, uangDibayar - total);

    document.getElementById("changeAmount").textContent =
        formatRupiah(kembalian);
}

function tampilkanNotifikasi(
    tipe,
    judul,
    pesan,
    kode = "",
    aksi = null
) {
    const icon = document.getElementById("notificationIcon");

    icon.className = "notification-icon " + tipe;

    icon.textContent = tipe === "success"
        ? "✓"
        : (tipe === "error" ? "×" : "!");

    document.getElementById("notificationTitle").textContent = judul;

    document.getElementById("notificationMessage").textContent =
        pesan || "";

    const codeBox = document.getElementById("transactionCodeBox");

    codeBox.hidden = !kode;

    document.getElementById("transactionCode").textContent =
        kode || "";

    notificationAction = aksi;

    document.getElementById("notificationModal")
        .classList.add("show");
}

function tutupNotifikasi() {
    document.getElementById("notificationModal")
        .classList.remove("show");

    const action = notificationAction;
    notificationAction = null;

    if (typeof action === "function") {
        action();
    }
}

async function prosesPembayaran() {
    if (pembayaranSedangDiproses || pembayaranBerhasil) {
        return;
    }

    if (
        !Array.isArray(cart) ||
        cart.length === 0 ||
        total <= 0
    ) {
        tampilkanNotifikasi(
            "warning",
            "Pesanan Kosong",
            "Tidak ada pesanan yang dapat diproses."
        );

        return;
    }

    const orderType = document.getElementById("orderType").value;
    const tableNumber = document.getElementById("tableNumber").value.trim();
    const customerName = document.getElementById("customerName").value.trim();

    const selected = document.querySelector(
        'input[name="paymentMethod"]:checked'
    );

    if (!selected) {
        tampilkanNotifikasi(
            "warning",
            "Metode Pembayaran",
            "Pilih metode pembayaran terlebih dahulu."
        );

        return;
    }

    if (orderType === "dine_in" && tableNumber === "") {
        tampilkanNotifikasi(
            "warning",
            "Nomor Meja Belum Diisi",
            "Isi nomor meja terlebih dahulu."
        );

        return;
    }

    const paymentMethod = selected.value;

    const paymentAmount = paymentMethod === "cash"
        ? Number(document.getElementById("paymentAmount").value || 0)
        : total;

    if (
        !Number.isFinite(paymentAmount) ||
        paymentAmount < total
    ) {
        tampilkanNotifikasi(
            "warning",
            "Pembayaran Kurang",
            "Jumlah pembayaran belum mencukupi total " +
                formatRupiah(total) + "."
        );

        return;
    }

    const changeAmount = paymentMethod === "cash"
        ? paymentAmount - total
        : 0;

    const transactionData = {
        session_id: currentSessionId,
        customer_name: customerName,
        order_type: orderType,
        table_number: orderType === "dine_in" ? tableNumber : null,
        payment_method: paymentMethod,
        subtotal: subtotal,
        service_charge: serviceCharge,
        tax: 0,
        discount: 0,
        total: total,
        payment_amount: paymentAmount,
        change_amount: changeAmount,
        items: cart
    };

    pembayaranSedangDiproses = true;

    const button = document.getElementById("payButton");

    button.disabled = true;
    button.textContent = "Memproses...";

    try {
        const response = await fetch("proses_pembayaran.php", {
            method: "POST",
            headers: {
                "Content-Type": "application/json"
            },
            body: JSON.stringify(transactionData)
        });

        const text = await response.text();

        let data;

        try {
            data = JSON.parse(text);
        } catch (error) {
            console.error("Respons server:", text);

            throw new Error(
                "Respons server tidak valid. Periksa proses_pembayaran.php."
            );
        }

        if (!response.ok || !data.success) {
            if (data && data.redirect) {
                tampilkanNotifikasi(
                    "error",
                    "Sesi Berakhir",
                    data.message || "Sesi login kasir tidak valid.",
                    "",
                    function () {
                        window.location.href = data.redirect;
                    }
                );
                return;
            }

            throw new Error(
                data.message || "Pembayaran gagal diproses."
            );
        }

        pembayaranBerhasil = true;

        button.disabled = true;
        button.textContent = "Transaksi Tersimpan";

        const statusTransaksi = String(data.status || "").toLowerCase();
        const transaksiId = Number(data.transaction_id || 0);
        const kodeTransaksi = data.transaction_code || "";

        if (statusTransaksi === "paid") {
            tampilkanNotifikasi(
                "success",
                "Pembayaran Berhasil",
                "Pembayaran telah dicatat. Silakan cetak struk transaksi.",
                kodeTransaksi,
                function () {
                    if (currentSessionId === null) {
                        sessionStorage.removeItem("cartSousrica");
                        sessionStorage.removeItem("cartSousricaServiceCharge");
                        sessionStorage.removeItem("cartSousricaTotal");
                    }

                    if (transaksiId > 0) {
                        window.location.href =
                            "struk.php?id=" + encodeURIComponent(transaksiId);
                    } else {
                        window.location.href = "transaksi.php";
                    }
                }
            );
        } else {
            tampilkanNotifikasi(
                "warning",
                "Menunggu Konfirmasi Pembayaran",
                "Transaksi sudah disimpan, tetapi pembayaran belum dikonfirmasi. Transaksi belum dianggap lunas.",
                kodeTransaksi,
                function () {
                    window.location.href = "transaksi.php";
                }
            );
        }

    } catch (error) {
        console.error("Kesalahan pembayaran:", error);

        tampilkanNotifikasi(
            "error",
            "Terjadi Kesalahan",
            error.message || "Pembayaran gagal diproses."
        );

    } finally {
        pembayaranSedangDiproses = false;

        if (!pembayaranBerhasil) {
            button.disabled = cart.length === 0 || total <= 0;
            button.textContent = "Bayar";
        }
    }
}
