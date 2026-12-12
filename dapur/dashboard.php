<?php

date_default_timezone_set("Asia/Jakarta");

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
| CEK LOGIN & ROLE DAPUR
|--------------------------------------------------------------------------
*/

if (
    !isset($_SESSION["id"]) ||
    empty($_SESSION["id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "dapur"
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
    header("Content-Type: application/json; charset=UTF-8");
    header("Cache-Control: no-store, no-cache, must-revalidate");
    http_response_code(200);
    echo json_encode(["ok" => true, "ts" => $waktuSekarang]);
    exit;
}

/*
|--------------------------------------------------------------------------
| DATA USER
|--------------------------------------------------------------------------
*/

$nama_dapur = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Petugas Dapur";

/*
|--------------------------------------------------------------------------
| HITUNG JUMLAH PESANAN
|--------------------------------------------------------------------------
*/

$jumlah_confirmed = 0;
$jumlah_processing = 0;
$jumlah_ready = 0;

$query_confirmed = mysqli_query(
    $koneksi,
    "SELECT COUNT(*) AS total
     FROM orders
     WHERE status = 'confirmed'"
);

if ($query_confirmed) {
    $data = mysqli_fetch_assoc($query_confirmed);
    $jumlah_confirmed = (int) $data["total"];
}

$query_processing = mysqli_query(
    $koneksi,
    "SELECT COUNT(*) AS total
     FROM orders
     WHERE status = 'processing'"
);

if ($query_processing) {
    $data = mysqli_fetch_assoc($query_processing);
    $jumlah_processing = (int) $data["total"];
}

$query_ready = mysqli_query(
    $koneksi,
    "SELECT COUNT(*) AS total
     FROM orders
     WHERE status = 'ready'"
);

if ($query_ready) {
    $data = mysqli_fetch_assoc($query_ready);
    $jumlah_ready = (int) $data["total"];
}

/*
|--------------------------------------------------------------------------
| PESANAN TERBARU
|--------------------------------------------------------------------------
*/

$pesanan_terbaru = mysqli_query(
    $koneksi,
    "SELECT
        id,
        order_code,
        table_number,
        order_date,
        status
     FROM orders
     WHERE status IN ('confirmed', 'processing', 'ready')
     ORDER BY id DESC
     LIMIT 5"
);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Dashboard Dapur | Sousrica</title>

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/dapur_dashboard.css">

</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <div class="main">

        <div class="topbar">

            <div class="welcome">

                <h1>Dashboard Dapur</h1>

                <p>
                    Selamat datang,
                    <?= htmlspecialchars($nama_dapur) ?>.
                    Pantau dan kelola pesanan yang masuk ke dapur.
                </p>

            </div>

            <div class="header-right">

                <div class="header-badge">
                    <span class="online-dot"></span>
                    <span>Login sebagai <strong>Dapur</strong></span>
                </div>

            </div>

        </div>

        <div class="page-intro">

            <h2>Selamat bekerja di dapur Sousrica!</h2>

            <p>
                Semua pesanan yang telah dikonfirmasi oleh kasir
                akan ditampilkan pada proses pesanan dapur.
                Pastikan setiap pesanan diproses dengan tepat
                hingga siap disajikan kepada pelanggan.
            </p>

        </div>

        <div class="section-heading">

            <div>
                <h2>Ringkasan Pesanan</h2>
                <p>Jumlah pesanan berdasarkan status proses dapur.</p>
            </div>

        </div>

        <div class="cards">

            <div class="card">

                <div class="card-top">

                    <div class="card-title">
                        Pesanan Dikonfirmasi
                    </div>

                    <div class="card-icon icon-confirmed">
                        ☰
                    </div>

                </div>

                <div class="card-number">
                    <?= $jumlah_confirmed ?>
                </div>

                <div class="card-description">
                    Menunggu untuk mulai diproses
                </div>

            </div>

            <div class="card">

                <div class="card-top">

                    <div class="card-title">
                        Sedang Diproses
                    </div>

                    <div class="card-icon icon-processing">
                        ◷
                    </div>

                </div>

                <div class="card-number">
                    <?= $jumlah_processing ?>
                </div>

                <div class="card-description">
                    Pesanan sedang disiapkan
                </div>

            </div>

            <div class="card">

                <div class="card-top">

                    <div class="card-title">
                        Pesanan Siap
                    </div>

                    <div class="card-icon icon-ready">
                        ✓
                    </div>

                </div>

                <div class="card-number">
                    <?= $jumlah_ready ?>
                </div>

                <div class="card-description">
                    Pesanan selesai diproses dapur
                </div>

            </div>

        </div>

        <div class="panel">

            <div class="panel-header">

                <div>
                    <h2>Pesanan Terbaru</h2>
                    <p>5 pesanan terakhir dalam proses dapur.</p>
                </div>

                <a href="pesanan.php">
                    Lihat Semua →
                </a>

            </div>

            <div class="table-wrapper">

                <table>

                    <thead>

                        <tr>
                            <th>Kode Pesanan</th>
                            <th>Meja</th>
                            <th>Waktu</th>
                            <th>Status</th>
                        </tr>

                    </thead>

                    <tbody>

                    <?php if (
                        $pesanan_terbaru &&
                        mysqli_num_rows($pesanan_terbaru) > 0
                    ): ?>

                        <?php while (
                            $pesanan = mysqli_fetch_assoc($pesanan_terbaru)
                        ): ?>

                            <tr>

                                <td>
                                    <span class="order-code">
                                        <?= htmlspecialchars(
                                            $pesanan["order_code"]
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="table-number">
                                        <?= htmlspecialchars(
                                            $pesanan["table_number"]
                                        ) ?>
                                    </span>
                                </td>

                                <td>
                                    <?= date(
                                        "d/m/Y H:i",
                                        strtotime($pesanan["order_date"])
                                    ) ?>
                                </td>

                                <td>

                                    <?php
                                    $status = $pesanan["status"];
                                    $status_class = "status-" . $status;
                                    ?>

                                    <span class="status <?= htmlspecialchars(
                                        $status_class
                                    ) ?>">

                                        <?php if ($status === "confirmed"): ?>

                                            ● Dikonfirmasi

                                        <?php elseif ($status === "processing"): ?>

                                            ● Diproses

                                        <?php elseif ($status === "ready"): ?>

                                            ✓ Siap

                                        <?php else: ?>

                                            <?= htmlspecialchars(
                                                ucfirst($status)
                                            ) ?>

                                        <?php endif; ?>

                                    </span>

                                </td>

                            </tr>

                        <?php endwhile; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="4" class="empty-state">

                                <span class="empty-icon">🍽️</span>

                                Belum ada pesanan untuk dapur.<br>

                                Pesanan akan muncul setelah
                                dikonfirmasi oleh kasir.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

        <div class="footer">
            Sistem Informasi Manajemen Operasional Restoran Sousrica
        </div>

    </div>

    <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/session_heartbeat.js"></script>

</body>

</html>