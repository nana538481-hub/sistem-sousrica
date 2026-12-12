<?php
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas
$is_modal_request = isset($_GET["modal"]) && $_GET["modal"] === "1";

if (session_status() === PHP_SESSION_NONE) {
    ini_set("session.gc_maxlifetime", (string) $batasWaktuSesi);

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => (
            isset($_SERVER["HTTPS"]) &&
            $_SERVER["HTTPS"] !== "off"
        ),
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

require_once "../config/koneksi.php";

/* =========================
   CEK LOGIN & ROLE OWNER
========================= */

if (
    !isset($_SESSION["id"]) ||
    empty($_SESSION["id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "owner"
) {
    $_SESSION = [];
    session_destroy();

    if ($is_modal_request) {
        http_response_code(401);
        header("Content-Type: application/json; charset=UTF-8");
        echo json_encode([
            "success" => false,
            "redirect" => "../login.php"
        ]);
        exit;
    }

    header("Location: ../login.php");
    exit;
}

/* =========================
   CEK SESSION TIMEOUT 30 MENIT TANPA AKTIVITAS
========================= */

$waktuSekarang = time();

if (
    isset($_SESSION["last_activity"]) &&
    ($waktuSekarang - (int) $_SESSION["last_activity"]) >= $batasWaktuSesi
) {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            "",
            $waktuSekarang - 42000,
            $params["path"],
            $params["domain"] ?? "",
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    if ($is_modal_request) {
        http_response_code(401);
        header("Content-Type: application/json; charset=UTF-8");
        echo json_encode([
            "success" => false,
            "timeout" => true,
            "redirect" => "../login.php?timeout=1"
        ]);
        exit;
    }

    header("Location: ../login.php?timeout=1");
    exit;
}

$_SESSION["last_activity"] = $waktuSekarang;

// Endpoint heartbeat untuk memperbarui aktivitas session dari klien
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_SERVER["HTTP_X_SESSION_ACTIVITY"]) &&
    $_SERVER["HTTP_X_SESSION_ACTIVITY"] === "1"
) {
    http_response_code(204);
    exit;
}

// Validasi ID transaksi
if (!isset($_GET["id"]) || !ctype_digit($_GET["id"]) || (int) $_GET["id"] < 1) {
    die("ID transaksi tidak valid.");
}

$transaction_id = (int) $_GET["id"];

// Ambil transaksi menggunakan prepared statement
$stmt_trx = mysqli_prepare(
    $koneksi,
    "SELECT * FROM transactions WHERE id = ?"
);

mysqli_stmt_bind_param($stmt_trx, "i", $transaction_id);
mysqli_stmt_execute($stmt_trx);

$result_transaction = mysqli_stmt_get_result($stmt_trx);
$transaction = mysqli_fetch_assoc($result_transaction);

mysqli_stmt_close($stmt_trx);

if (!$transaction) {
    die("Transaksi tidak ditemukan.");
}

// Ambil daftar menu transaksi
$stmt_det = mysqli_prepare(
    $koneksi,
    "SELECT * FROM transaction_details
     WHERE transaction_id = ?
     ORDER BY id ASC"
);

mysqli_stmt_bind_param($stmt_det, "i", $transaction_id);
mysqli_stmt_execute($stmt_det);

$result_details = mysqli_stmt_get_result($stmt_det);

function e($value) {
    return htmlspecialchars((string) ($value ?? "-"), ENT_QUOTES, "UTF-8");
}

function rupiah($value) {
    return "Rp " . number_format((float) ($value ?? 0), 0, ",", ".");
}

function tanggalIndonesia($value) {
    $timestamp = strtotime((string) $value);
    return $timestamp !== false ? date("d-m-Y H:i", $timestamp) : "-";
}

$status = strtolower((string) ($transaction["status"] ?? ""));
$status_label = [
    "paid" => "Lunas",
    "pending" => "Menunggu Pembayaran",
    "cancelled" => "Dibatalkan"
][$status] ?? ucfirst($status ?: "Tidak diketahui");

$order_type = strtolower((string) ($transaction["order_type"] ?? ""));
$order_label = [
    "dine_in" => "Dine In",
    "takeaway" => "Takeaway"
][$order_type] ?? ($transaction["order_type"] ?: "-");

$nama_owner = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Owner";

// Kumpulkan baris item pesanan ke array agar bisa digunakan ulang dengan rapi
$items = [];
if ($result_details && mysqli_num_rows($result_details) > 0) {
    while ($detail = mysqli_fetch_assoc($result_details)) {
        $items[] = $detail;
    }
}

mysqli_stmt_close($stmt_det);

/* =========================================================
   MODE 1: DIPANGGIL SEBAGAI POPUP AJAX DARI transaksi.php
   (?id=95&modal=1) -> Kembalikan hanya isi kartu modal
========================================================= */
if ($is_modal_request):
?>
<div class="sr-modal-card" role="dialog" aria-modal="true" aria-labelledby="srModalTitle">
    <!-- Header Gradasi Khas Sousrica -->
    <div class="sr-modal-header">
        <div class="sr-modal-header-left">
            <div class="sr-modal-badge-row">
                <span class="sr-code-pill"><?= e($transaction["transaction_code"] ?? "-") ?></span>
                <span class="sr-status-pill sr-status-<?= e($status ?: 'other') ?>">
                    <?= e($status_label) ?>
                </span>
            </div>
            <h2 id="srModalTitle">Detail Transaksi</h2>
            <p>Informasi lengkap rincian pesanan & pembayaran pelanggan</p>
        </div>

        <button type="button" class="sr-modal-close" data-close-modal title="Tutup Detail (Esc)" aria-label="Tutup">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
        </button>
    </div>

    <!-- Body Scrollable -->
    <div class="sr-modal-body">
        <!-- Grid Informasi Utama -->
        <div class="sr-info-grid">
            <div class="sr-info-box">
                <div class="sr-info-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                        <line x1="16" y1="2" x2="16" y2="6"></line>
                        <line x1="8" y1="2" x2="8" y2="6"></line>
                        <line x1="3" y1="10" x2="21" y2="10"></line>
                    </svg>
                </div>
                <div>
                    <span>Tanggal Transaksi</span>
                    <strong><?= e(tanggalIndonesia($transaction["transaction_date"] ?? "")) ?></strong>
                </div>
            </div>

            <div class="sr-info-box">
                <div class="sr-info-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                        <circle cx="12" cy="7" r="4"></circle>
                    </svg>
                </div>
                <div>
                    <span>Nama Pelanggan</span>
                    <strong><?= e($transaction["customer_name"] ?? "-") ?></strong>
                </div>
            </div>

            <div class="sr-info-box">
                <div class="sr-info-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"></path>
                        <path d="M7 2v20"></path>
                        <path d="M21 15V2v0a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"></path>
                    </svg>
                </div>
                <div>
                    <span>Jenis Pesanan</span>
                    <strong><?= e($order_label) ?></strong>
                </div>
            </div>

            <div class="sr-info-box">
                <div class="sr-info-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                        <line x1="2" y1="10" x2="22" y2="10"></line>
                    </svg>
                </div>
                <div>
                    <span>Metode Pembayaran</span>
                    <strong><?= e(strtoupper((string) ($transaction["payment_method"] ?? "-"))) ?></strong>
                </div>
            </div>
        </div>

        <!-- Daftar Menu Pesanan -->
        <div class="sr-section-label">
            <span>Daftar Menu Dipesan</span>
            <span class="sr-item-count"><?= count($items) ?> Item</span>
        </div>

        <div class="sr-items-card">
            <table class="sr-items-table">
                <thead>
                    <tr>
                        <th>Nama Menu</th>
                        <th class="right">Qty</th>
                        <th class="right">Harga</th>
                        <th class="right">Subtotal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($items)): ?>
                        <?php foreach ($items as $detail): ?>
                            <tr>
                                <td class="sr-menu-col"><?= e($detail["menu_name"] ?? "-") ?></td>
                                <td class="right"><span class="sr-qty-badge"><?= e($detail["quantity"] ?? 0) ?>x</span></td>
                                <td class="right"><?= rupiah($detail["price"] ?? 0) ?></td>
                                <td class="right sr-sub-col"><?= rupiah($detail["subtotal"] ?? 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="sr-empty-items">
                                Belum ada detail menu pada transaksi ini.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Rincian Tagihan & Pembayaran -->
        <div class="sr-receipt-box">
            <div class="sr-receipt-row">
                <span>Subtotal</span>
                <strong><?= rupiah($transaction["subtotal"] ?? 0) ?></strong>
            </div>
            <div class="sr-receipt-row">
                <span>Biaya Layanan</span>
                <strong><?= rupiah($transaction["service_charge"] ?? 0) ?></strong>
            </div>
            <div class="sr-receipt-row">
                <span>Pajak</span>
                <strong><?= rupiah($transaction["tax"] ?? 0) ?></strong>
            </div>
            <div class="sr-receipt-row">
                <span>Diskon</span>
                <strong>- <?= rupiah($transaction["discount"] ?? 0) ?></strong>
            </div>

            <div class="sr-receipt-divider"></div>

            <div class="sr-receipt-total">
                <span>Total Tagihan</span>
                <strong><?= rupiah($transaction["total"] ?? 0) ?></strong>
            </div>

            <div class="sr-payment-strip">
                <div>
                    <span>Jumlah Dibayar</span>
                    <strong><?= rupiah($transaction["payment_amount"] ?? 0) ?></strong>
                </div>
                <div>
                    <span>Kembalian</span>
                    <strong><?= rupiah($transaction["change_amount"] ?? 0) ?></strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Footer Modal -->
    <div class="sr-modal-footer">
        <p class="sr-modal-note">
            Mode pemantauan Owner • Perubahan atau pembatalan tidak tersedia.
        </p>
        <button type="button" class="sr-btn-close-footer" data-close-modal>
            Tutup Detail
        </button>
    </div>
</div>
<?php
    exit;
endif;

/* =========================================================
   MODE 2: AKSES LANGSUNG KE URL detail_transaksi.php?id=95
   Tampilkan latar belakang riwayat transaksi yang BLUR + Popup
========================================================= */
$bg_transactions = [];
$bg_total = 0;
$bg_paid = 0;
$bg_pending = 0;
$bg_cancelled = 0;

$res_bg = mysqli_query($koneksi, "SELECT * FROM transactions ORDER BY transaction_date DESC, id DESC LIMIT 12");
if ($res_bg) {
    while ($r = mysqli_fetch_assoc($res_bg)) {
        $bg_transactions[] = $r;
    }
}

$res_count = mysqli_query($koneksi, "SELECT status, COUNT(*) AS jml FROM transactions GROUP BY status");
if ($res_count) {
    while ($c = mysqli_fetch_assoc($res_count)) {
        $st = strtolower(trim((string) ($c["status"] ?? "")));
        $jml = (int) $c["jml"];
        $bg_total += $jml;
        if ($st === "paid") $bg_paid = $jml;
        elseif ($st === "pending") $bg_pending = $jml;
        elseif ($st === "cancelled") $bg_cancelled = $jml;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Transaksi <?= e($transaction["transaction_code"] ?? "") ?> - Sousrica</title>

        <link rel="stylesheet" href="../assets/css/owner_detail_transaksi.css">
</head>
<body>

    <!-- Latar Belakang Riwayat Transaksi yang Ter-blur -->
    <div class="blurred-backdrop-page" aria-hidden="true">
        <aside class="bg-sidebar">
            <div class="bg-sidebar-header">
                <div class="bg-logo">
                    <img src="../assets/images/Logo%20Sousrica.png" alt="Logo Sousrica">
                    <div class="bg-sidebar-title">
                        Sistem Informasi Manajemen<br>
                        Operasional Restoran
                    </div>
                </div>
            </div>

            <div class="bg-menu-title">Menu Owner</div>

            <nav class="bg-menu">
                <div class="bg-nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="3" y="3" width="7" height="7" rx="1"/>
                        <rect x="14" y="3" width="7" height="7" rx="1"/>
                        <rect x="3" y="14" width="7" height="7" rx="1"/>
                        <rect x="14" y="14" width="7" height="7" rx="1"/>
                    </svg>
                    <span>Dashboard</span>
                </div>
                <div class="bg-nav-item active">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M6 2h9l4 4v16H6z"/>
                        <path d="M15 2v5h5"/>
                        <path d="M9 13h6"/>
                        <path d="M9 17h6"/>
                    </svg>
                    <span>Transaksi</span>
                </div>
                <div class="bg-nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                        <path d="M3 10h18"/>
                        <path d="M8 15h3"/>
                    </svg>
                    <span>Pendapatan & Pengeluaran</span>
                </div>
                <div class="bg-nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M4 7l8-4 8 4-8 4-8-4z"/>
                        <path d="M4 7v10l8 4 8-4V7"/>
                        <path d="M12 11v10"/>
                    </svg>
                    <span>Persediaan</span>
                </div>
                <div class="bg-nav-item">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                        <path d="M4 19V5"/>
                        <path d="M4 19h17"/>
                        <rect x="7" y="12" width="3" height="4"/>
                        <rect x="12" y="9" width="3" height="7"/>
                        <rect x="17" y="6" width="3" height="10"/>
                    </svg>
                    <span>Laporan</span>
                </div>
            </nav>

            <div class="bg-sidebar-bottom">
                <div class="bg-user-box">
                    <div class="bg-user-name"><?= e($nama_owner) ?></div>
                    <div class="bg-user-role">Owner</div>
                </div>
                <div class="bg-logout">
                    <span>Keluar</span>
                </div>
            </div>
        </aside>

        <div class="bg-main">
            <div class="bg-topbar">
                <div>
                    <h1>Riwayat Transaksi</h1>
                    <p style="font-size:14px;color:#7c6f6c;margin-top:4px;">Pantau seluruh aktivitas transaksi restoran Sousrica.</p>
                </div>
                <div class="bg-badge">Owner: <?= e($nama_owner) ?></div>
            </div>

            <div class="bg-overview">
                <div class="bg-hero">
                    <span style="font-size:12px;opacity:.85;">TOTAL TRANSAKSI</span>
                    <strong><?= number_format($bg_total, 0, ",", ".") ?></strong>
                </div>
                <div class="bg-seg">
                    <span style="font-size:13px;color:#6b5d5a;">Transaksi Berhasil</span>
                    <strong><?= number_format($bg_paid, 0, ",", ".") ?></strong>
                </div>
                <div class="bg-seg">
                    <span style="font-size:13px;color:#6b5d5a;">Transaksi Pending</span>
                    <strong><?= number_format($bg_pending, 0, ",", ".") ?></strong>
                </div>
                <div class="bg-seg">
                    <span style="font-size:13px;color:#6b5d5a;">Transaksi Dibatalkan</span>
                    <strong><?= number_format($bg_cancelled, 0, ",", ".") ?></strong>
                </div>
            </div>

            <div class="bg-table-card">
                <table class="bg-table">
                    <thead>
                        <tr>
                            <th>Kode Transaksi</th>
                            <th>Tanggal</th>
                            <th>Jenis Pesanan</th>
                            <th>Metode</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bg_transactions as $bg): ?>
                            <tr>
                                <td style="font-weight:bold;color:#7b1e1e;"><?= e($bg["transaction_code"] ?? "-") ?></td>
                                <td><?= e(tanggalIndonesia($bg["transaction_date"] ?? "")) ?></td>
                                <td><?= e($bg["order_type"] ?? "-") ?></td>
                                <td><?= e($bg["payment_method"] ?? "-") ?></td>
                                <td style="font-weight:bold;"><?= rupiah($bg["total"] ?? 0) ?></td>
                                <td><?= e($bg["status"] ?? "-") ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Popup Modal Detail Transaksi -->
    <div class="sr-modal-overlay" id="directModalOverlay">
        <div class="sr-modal-card" role="dialog" aria-modal="true" aria-labelledby="srModalTitle">
            <div class="sr-modal-header">
                <div class="sr-modal-header-left">
                    <div class="sr-modal-badge-row">
                        <span class="sr-code-pill"><?= e($transaction["transaction_code"] ?? "-") ?></span>
                        <span class="sr-status-pill sr-status-<?= e($status ?: 'other') ?>">
                            <?= e($status_label) ?>
                        </span>
                    </div>
                    <h2 id="srModalTitle">Detail Transaksi</h2>
                    <p>Informasi lengkap rincian pesanan & pembayaran pelanggan</p>
                </div>

                <a href="transaksi.php" class="sr-modal-close" title="Kembali ke Transaksi (Esc)" aria-label="Tutup">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </a>
            </div>

            <div class="sr-modal-body">
                <div class="sr-info-grid">
                    <div class="sr-info-box">
                        <div class="sr-info-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                <line x1="16" y1="2" x2="16" y2="6"></line>
                                <line x1="8" y1="2" x2="8" y2="6"></line>
                                <line x1="3" y1="10" x2="21" y2="10"></line>
                            </svg>
                        </div>
                        <div>
                            <span>Tanggal Transaksi</span>
                            <strong><?= e(tanggalIndonesia($transaction["transaction_date"] ?? "")) ?></strong>
                        </div>
                    </div>

                    <div class="sr-info-box">
                        <div class="sr-info-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                        </div>
                        <div>
                            <span>Nama Pelanggan</span>
                            <strong><?= e($transaction["customer_name"] ?? "-") ?></strong>
                        </div>
                    </div>

                    <div class="sr-info-box">
                        <div class="sr-info-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M3 2v7c0 1.1.9 2 2 2h4a2 2 0 0 0 2-2V2"></path>
                                <path d="M7 2v20"></path>
                                <path d="M21 15V2v0a5 5 0 0 0-5 5v6c0 1.1.9 2 2 2h3Zm0 0v7"></path>
                            </svg>
                        </div>
                        <div>
                            <span>Jenis Pesanan</span>
                            <strong><?= e($order_label) ?></strong>
                        </div>
                    </div>

                    <div class="sr-info-box">
                        <div class="sr-info-icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                                <line x1="2" y1="10" x2="22" y2="10"></line>
                            </svg>
                        </div>
                        <div>
                            <span>Metode Pembayaran</span>
                            <strong><?= e(strtoupper((string) ($transaction["payment_method"] ?? "-"))) ?></strong>
                        </div>
                    </div>
                </div>

                <div class="sr-section-label">
                    <span>Daftar Menu Dipesan</span>
                    <span class="sr-item-count"><?= count($items) ?> Item</span>
                </div>

                <div class="sr-items-card">
                    <table class="sr-items-table">
                        <thead>
                            <tr>
                                <th>Nama Menu</th>
                                <th class="right">Qty</th>
                                <th class="right">Harga</th>
                                <th class="right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($items)): ?>
                                <?php foreach ($items as $detail): ?>
                                    <tr>
                                        <td class="sr-menu-col"><?= e($detail["menu_name"] ?? "-") ?></td>
                                        <td class="right"><span class="sr-qty-badge"><?= e($detail["quantity"] ?? 0) ?>x</span></td>
                                        <td class="right"><?= rupiah($detail["price"] ?? 0) ?></td>
                                        <td class="right sr-sub-col"><?= rupiah($detail["subtotal"] ?? 0) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="sr-empty-items">
                                        Belum ada detail menu pada transaksi ini.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="sr-receipt-box">
                    <div class="sr-receipt-row">
                        <span>Subtotal</span>
                        <strong><?= rupiah($transaction["subtotal"] ?? 0) ?></strong>
                    </div>
                    <div class="sr-receipt-row">
                        <span>Biaya Layanan</span>
                        <strong><?= rupiah($transaction["service_charge"] ?? 0) ?></strong>
                    </div>
                    <div class="sr-receipt-row">
                        <span>Pajak</span>
                        <strong><?= rupiah($transaction["tax"] ?? 0) ?></strong>
                    </div>
                    <div class="sr-receipt-row">
                        <span>Diskon</span>
                        <strong>- <?= rupiah($transaction["discount"] ?? 0) ?></strong>
                    </div>

                    <div class="sr-receipt-divider"></div>

                    <div class="sr-receipt-total">
                        <span>Total Tagihan</span>
                        <strong><?= rupiah($transaction["total"] ?? 0) ?></strong>
                    </div>

                    <div class="sr-payment-strip">
                        <div>
                            <span>Jumlah Dibayar</span>
                            <strong><?= rupiah($transaction["payment_amount"] ?? 0) ?></strong>
                        </div>
                        <div>
                            <span>Kembalian</span>
                            <strong><?= rupiah($transaction["change_amount"] ?? 0) ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sr-modal-footer">
                <p class="sr-modal-note">
                    Mode pemantauan Owner • Perubahan atau pembatalan tidak tersedia.
                </p>
                <a href="transaksi.php" class="sr-btn-close-footer">
                    Kembali ke Transaksi
                </a>
            </div>
        </div>
    </div>

        <script src="../assets/js/owner_detail_transaksi.js"></script>
    <script src="../assets/js/session_heartbeat.js"></script>
</body>
</html>s