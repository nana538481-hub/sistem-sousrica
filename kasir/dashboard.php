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

/*
|--------------------------------------------------------------------------
| CEK LOGIN & ROLE KASIR
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["id"]) ||
    empty($_SESSION["id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "kasir"
) {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| CEK SESSION TIMEOUT 30 MENIT TANPA AKTIVITAS
|--------------------------------------------------------------------------
*/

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

$nama_kasir = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Kasir";

/*
|--------------------------------------------------------------------------
| HITUNG JUMLAH PESANAN UNTUK SUMMARY CARDS
|--------------------------------------------------------------------------
*/

$jumlah_pending = 0;
$jumlah_confirmed = 0;
$jumlah_processing = 0;
$jumlah_ready = 0;
$jumlah_served = 0;

$q_pending = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM orders WHERE status = 'pending'");
if ($q_pending) {
    $jumlah_pending = (int) mysqli_fetch_assoc($q_pending)["total"];
}

$q_confirmed = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM orders WHERE status = 'confirmed'");
if ($q_confirmed) {
    $jumlah_confirmed = (int) mysqli_fetch_assoc($q_confirmed)["total"];
}

$q_processing = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM orders WHERE status = 'processing'");
if ($q_processing) {
    $jumlah_processing = (int) mysqli_fetch_assoc($q_processing)["total"];
}

$q_ready = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM orders WHERE status = 'ready'");
if ($q_ready) {
    $jumlah_ready = (int) mysqli_fetch_assoc($q_ready)["total"];
}

$q_served = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM orders WHERE status = 'served'");
if ($q_served) {
    $jumlah_served = (int) mysqli_fetch_assoc($q_served)["total"];
}

/*
|--------------------------------------------------------------------------
| PESANAN TERBARU (5 Teratas)
|--------------------------------------------------------------------------
*/

$pesanan_terbaru = mysqli_query(
    $koneksi,
    "SELECT
        id,
        order_code,
        table_number,
        created_at,
        status
     FROM orders
     ORDER BY id DESC
     LIMIT 5"
);

$label_status = [
    'pending'    => 'Menunggu',
    'confirmed'  => 'Dikonfirmasi',
    'processing' => 'Diproses',
    'ready'      => 'Siap',
    'served'     => 'Selesai',
    'cancelled'  => 'Dibatalkan'
];

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Kasir - Sous Rica</title>

        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/kasir_dashboard.css">

</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<div class="main">
    <div class="topbar">
        <div class="welcome">
            <h1>Dashboard Kasir</h1>
            <p>Selamat datang, <?= htmlspecialchars($nama_kasir) ?>. Kelola pesanan dan transaksi restoran dari halaman ini.</p>
        </div>

        <div class="topbar-right">
            <div class="user-info">
                Login sebagai: <strong>Kasir</strong>
            </div>

            <div class="topbar-date">
                <span class="date-label">Hari ini</span>
                <span id="current-date">-</span>
            </div>
        </div>
    </div>

    <div class="cards">
        <div class="card card-pending">
            <div class="card-header">
                <div class="card-title">Menunggu</div>
                <div class="card-icon">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><polyline points="12 7 12 12 15 14"></polyline></svg>
                </div>
            </div>
            <div class="card-number"><?= $jumlah_pending ?></div>
        </div>

        <div class="card card-confirmed">
            <div class="card-header">
                <div class="card-title">Dikonfirmasi</div>
                <div class="card-icon">
                    <svg viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                </div>
            </div>
            <div class="card-number"><?= $jumlah_confirmed ?></div>
        </div>

        <div class="card card-processing">
            <div class="card-header">
                <div class="card-title">Diproses</div>
                <div class="card-icon">
                    <svg viewBox="0 0 24 24"><path d="M12 2v4"></path><path d="M12 18v4"></path><path d="M4.93 4.93l2.83 2.83"></path><path d="M16.24 16.24l2.83 2.83"></path><path d="M2 12h4"></path><path d="M18 12h4"></path></svg>
                </div>
            </div>
            <div class="card-number"><?= $jumlah_processing ?></div>
        </div>

        <div class="card card-ready">
            <div class="card-header">
                <div class="card-title">Siap</div>
                <div class="card-icon">
                    <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                </div>
            </div>
            <div class="card-number"><?= $jumlah_ready ?></div>
        </div>

        <div class="card card-served">
            <div class="card-header">
                <div class="card-title">Selesai</div>
                <div class="card-icon">
                    <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                </div>
            </div>
            <div class="card-number"><?= $jumlah_served ?></div>
        </div>
    </div>

    <div class="content-grid">
        <div class="panel">

            <div class="panel-header">
                <h2>Pesanan Terbaru</h2>
                <a href="pesanan.php">Lihat Semua</a>
            </div>

            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Meja / Tipe</th>
                            <th>Waktu</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if ($pesanan_terbaru && mysqli_num_rows($pesanan_terbaru) > 0): ?>
                        <?php while ($pesanan = mysqli_fetch_assoc($pesanan_terbaru)): ?>
                            <?php
                                $meja_display = !empty($pesanan['table_number'])
                                    ? ('Meja ' . htmlspecialchars($pesanan['table_number']))
                                    : 'Takeaway';

                                $waktu_display = !empty($pesanan['created_at'])
                                    ? date("d/m/Y H:i", strtotime($pesanan['created_at']))
                                    : '-';

                                $status = $pesanan["status"];
                                $status_class = "status-" . $status;
                                $status_text = $label_status[$status] ?? ucfirst($status);
                            ?>
                            <tr>
                                <td><strong><?= htmlspecialchars($pesanan["order_code"]) ?></strong></td>
                                <td><?= $meja_display ?></td>
                                <td><?= $waktu_display ?></td>
                                <td>
                                    <span class="status <?= $status_class ?>">
                                        <?= htmlspecialchars($status_text) ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" style="text-align:center; color:#999; padding:30px;">
                                Belum ada pesanan.
                            </td>
                        </tr>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/current_date.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>

</body>
</html>