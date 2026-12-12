<?php
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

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

$nama_owner = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Owner";

/* =========================
   AMBIL DATA TRANSAKSI
========================= */

$query = "SELECT * FROM transactions
          ORDER BY transaction_date DESC, id DESC";

$result = mysqli_query($koneksi, $query);

if (!$result) {
    die(
        "Gagal mengambil data transaksi: " .
        htmlspecialchars(
            mysqli_error($koneksi),
            ENT_QUOTES,
            "UTF-8"
        )
    );
}

/* =========================
   HITUNG RINGKASAN
========================= */

$total_transaksi = mysqli_num_rows($result);
$total_paid = 0;
$total_pending = 0;
$total_cancelled = 0;

while ($row = mysqli_fetch_assoc($result)) {

    $status = strtolower(
        trim((string) ($row["status"] ?? ""))
    );

    if ($status === "paid") {
        $total_paid++;
    } elseif ($status === "pending") {
        $total_pending++;
    } elseif ($status === "cancelled") {
        $total_cancelled++;
    }
}

mysqli_data_seek($result, 0);

/* Persentase untuk visualisasi bar proporsi */
$persen_paid = $total_transaksi > 0 ? round(($total_paid / $total_transaksi) * 100, 1) : 0;
$persen_pending = $total_transaksi > 0 ? round(($total_pending / $total_transaksi) * 100, 1) : 0;
$persen_cancelled = $total_transaksi > 0 ? round(($total_cancelled / $total_transaksi) * 100, 1) : 0;

/* =========================
   FUNGSI BANTU
========================= */

function formatRupiah($angka)
{
    return "Rp" . number_format(
        (float) $angka,
        0,
        ",",
        "."
    );
}

function aman($teks)
{
    return htmlspecialchars(
        (string) ($teks ?? "-"),
        ENT_QUOTES,
        "UTF-8"
    );
}

function formatTanggal($tanggal)
{
    if (empty($tanggal)) {
        return "-";
    }

    $timestamp = strtotime($tanggal);

    if ($timestamp === false) {
        return aman($tanggal);
    }

    return date("d/m/Y H:i", $timestamp);
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Riwayat Transaksi - Owner Sousrica</title>

    <link rel="stylesheet" href="../assets/css/sidebar.css">
<link rel="stylesheet" href="../assets/css/owner_transaksi.css">

</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<main class="main">
<div class="container-inner">

    <div class="topbar">
        <div class="page-title">
            <h1>Riwayat Transaksi</h1>
            <p>
                Pantau seluruh aktivitas transaksi restoran Sousrica.
            </p>
        </div>

        <div class="owner-badge">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                <circle cx="12" cy="7" r="4"></circle>
            </svg>
            <span>Owner: <?= aman($nama_owner); ?></span>
        </div>
    </div>

    <section class="overview-panel">
        <div class="overview-grid">

            <div class="metric-hero">
                <div class="metric-hero-top">
                    <span class="metric-hero-label">Total Transaksi</span>
                    <div class="metric-hero-icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M6 2h9l4 4v16H6z"/>
                            <path d="M15 2v5h5"/>
                            <path d="M9 13h6"/>
                            <path d="M9 17h6"/>
                        </svg>
                    </div>
                </div>

                <div class="metric-hero-value">
                    <?= number_format($total_transaksi, 0, ",", "."); ?>
                </div>

                <div class="metric-hero-sub">
                    Akumulasi seluruh riwayat transaksi tercatat
                </div>
            </div>

            <div class="metric-segment seg-paid">
                <div class="segment-header">
                    <span class="segment-title">
                        <i class="segment-dot"></i>
                        Transaksi Berhasil
                    </span>
                    <span class="segment-pct"><?= $persen_paid; ?>%</span>
                </div>

                <div class="segment-number">
                    <?= number_format($total_paid, 0, ",", "."); ?>
                </div>

                <div class="segment-bar-track">
                    <div class="segment-bar-fill" style="width: <?= $persen_paid; ?>%;"></div>
                </div>
            </div>

            <div class="metric-segment seg-pending">
                <div class="segment-header">
                    <span class="segment-title">
                        <i class="segment-dot"></i>
                        Transaksi Pending
                    </span>
                    <span class="segment-pct"><?= $persen_pending; ?>%</span>
                </div>

                <div class="segment-number">
                    <?= number_format($total_pending, 0, ",", "."); ?>
                </div>

                <div class="segment-bar-track">
                    <div class="segment-bar-fill" style="width: <?= $persen_pending; ?>%;"></div>
                </div>
            </div>

            <div class="metric-segment seg-cancelled">
                <div class="segment-header">
                    <span class="segment-title">
                        <i class="segment-dot"></i>
                        Transaksi Dibatalkan
                    </span>
                    <span class="segment-pct"><?= $persen_cancelled; ?>%</span>
                </div>

                <div class="segment-number">
                    <?= number_format($total_cancelled, 0, ",", "."); ?>
                </div>

                <div class="segment-bar-track">
                    <div class="segment-bar-fill" style="width: <?= $persen_cancelled; ?>%;"></div>
                </div>
            </div>

        </div>
    </section>

    <section class="content-card">

        <div class="content-header">

            <div class="content-header-text">
                <h2>Semua Transaksi</h2>
                <p>
                    Menampilkan riwayat transaksi dari yang terbaru.
                    Owner dapat melihat data tanpa membatalkan transaksi.
                </p>
            </div>

            <?php if ($total_transaksi > 0): ?>
                <div class="table-controls">
                    <div class="filter-pills" id="statusFilterGroup">
                        <button type="button" class="filter-btn active" data-filter="all">Semua</button>
                        <button type="button" class="filter-btn" data-filter="paid">Berhasil</button>
                        <button type="button" class="filter-btn" data-filter="pending">Pending</button>
                        <button type="button" class="filter-btn" data-filter="cancelled">Dibatalkan</button>
                    </div>

                    <div class="search-box">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="text" id="searchInput" placeholder="Cari kode / metode...">
                    </div>
                </div>
            <?php endif; ?>

        </div>

        <div class="table-wrapper">

            <table id="transaksiTable">

                <thead>

                    <tr>
                        <th>No.</th>
                        <th>Kode Transaksi</th>
                        <th>Tanggal</th>
                        <th>Jenis Pesanan</th>
                        <th>Metode Pembayaran</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>

                </thead>

                <tbody>

                    <?php if ($total_transaksi > 0): ?>

                        <?php $no = 1; ?>

                        <?php while ($transaksi = mysqli_fetch_assoc($result)): ?>

                            <?php

                            $status = strtolower(
                                trim(
                                    (string) (
                                        $transaksi["status"] ?? ""
                                    )
                                )
                            );

                            $status_class = match ($status) {
                                "paid" => "status-paid",
                                "pending" => "status-pending",
                                "cancelled" => "status-cancelled",
                                default => "status-other"
                            };

                            $status_label = match ($status) {
                                "paid" => "Berhasil",
                                "pending" => "Pending",
                                "cancelled" => "Dibatalkan",
                                "" => "Tidak diketahui",
                                default => ucfirst($status)
                            };

                            ?>

                            <tr data-status="<?= aman($status); ?>">

                                <td>
                                    <?= $no++; ?>
                                </td>

                                <td>
                                    <span class="transaction-code">
                                        <?= aman(
                                            $transaksi["transaction_code"] ?? "-"
                                        ); ?>
                                    </span>
                                </td>

                                <td>
                                    <?= formatTanggal(
                                        $transaksi["transaction_date"] ?? ""
                                    ); ?>
                                </td>

                                <td>
                                    <?= aman(
                                        $transaksi["order_type"] ?? "-"
                                    ); ?>
                                </td>

                                <td>
                                    <?= aman(
                                        $transaksi["payment_method"] ?? "-"
                                    ); ?>
                                </td>

                                <td class="amount">
                                    <?= formatRupiah(
                                        $transaksi["total"] ?? 0
                                    ); ?>
                                </td>

                                <td>

                                    <span class="status <?= $status_class; ?>">
                                        <?= aman($status_label); ?>
                                    </span>

                                </td>

                                <td>

                                    <a
                                        class="detail-link"
                                        data-id="<?= (int) $transaksi["id"]; ?>"
                                        href="detail_transaksi.php?id=<?= (int) $transaksi["id"]; ?>"
                                    >
                                        <span>Detail</span>
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <polyline points="9 18 15 12 9 6"></polyline>
                                        </svg>
                                    </a>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                        <tr id="noMatchRow" style="display: none;">
                            <td colspan="8" class="empty">
                                <strong>Transaksi tidak ditemukan</strong>
                                Tidak ada transaksi yang cocok dengan filter atau kata kunci pencarian.
                            </td>
                        </tr>

                    <?php else: ?>

                        <tr>

                            <td colspan="8" class="empty">

                                <strong>Belum ada transaksi</strong>

                                Data transaksi akan ditampilkan di sini
                                setelah tersedia.

                            </td>

                        </tr>

                    <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</div>
</main>

<div class="sr-modal-overlay" id="detailModalOverlay" aria-hidden="true">
    <div id="detailModalContent" style="width:100%;display:flex;justify-content:center;"></div>
</div>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/owner_transaksi.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>
</body>
</html>