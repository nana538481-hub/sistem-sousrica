<?php
/*
|--------------------------------------------------------------------------
| PROTEKSI HALAMAN ADMIN + SESSION TIMEOUT 30 MENIT
|--------------------------------------------------------------------------
| Halaman ini hanya dapat diakses oleh pengguna dengan role admin.
| Session berakhir setelah 30 menit tanpa aktivitas.
*/

$batas_waktu_inaktif = 1800; // 30 menit

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string) $batas_waktu_inaktif);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
}

// Pastikan pengguna sudah login.
if (!isset($_SESSION["id"])) {
    header("Location: ../login.php");
    exit;
}

// Halaman ini khusus role admin.
if (!isset($_SESSION["role"]) || $_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

// Periksa batas waktu berdasarkan aktivitas terakhir.
$waktu_sekarang = time();

if (
    isset($_SESSION["last_activity"]) &&
    ($waktu_sekarang - (int) $_SESSION["last_activity"]) > $batas_waktu_inaktif
) {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            $waktu_sekarang - 42000,
            $params["path"],
            $params["domain"] ?? '',
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();

    header("Location: ../login.php?timeout=1");
    exit;
}

// Perbarui waktu aktivitas terakhir.
$_SESSION["last_activity"] = $waktu_sekarang;

// Heartbeat aktivitas dari JavaScript.
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_SERVER["HTTP_X_SESSION_ACTIVITY"]) &&
    $_SERVER["HTTP_X_SESSION_ACTIVITY"] === "1"
) {
    http_response_code(204);
    exit;
}

require_once "../config/koneksi.php";

$namaAdmin = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Administrator";


/*
|--------------------------------------------------------------------------
| Mengambil ID transaksi dari URL
|--------------------------------------------------------------------------
*/

if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    die("ID transaksi tidak valid.");
}

$transaction_id = (int) $_GET["id"];

if ($transaction_id <= 0) {
    die("ID transaksi tidak valid.");
}


/*
|--------------------------------------------------------------------------
| Mengambil data transaksi utama
|--------------------------------------------------------------------------
*/

$stmt_transaction = mysqli_prepare(
    $koneksi,
    "SELECT *
     FROM transactions
     WHERE id = ?"
);

if (!$stmt_transaction) {
    die("Gagal menyiapkan query transaksi.");
}

mysqli_stmt_bind_param($stmt_transaction, "i", $transaction_id);
mysqli_stmt_execute($stmt_transaction);
$result_transaction = mysqli_stmt_get_result($stmt_transaction);

if (!$result_transaction || mysqli_num_rows($result_transaction) === 0) {
    mysqli_stmt_close($stmt_transaction);
    die("Transaksi tidak ditemukan.");
}

$transaction = mysqli_fetch_assoc($result_transaction);
mysqli_stmt_close($stmt_transaction);


/*
|--------------------------------------------------------------------------
| Mengambil detail menu transaksi
|--------------------------------------------------------------------------
*/

$stmt_details = mysqli_prepare(
    $koneksi,
    "SELECT *
     FROM transaction_details
     WHERE transaction_id = ?
     ORDER BY id ASC"
);

$result_details = false;
if ($stmt_details) {
    mysqli_stmt_bind_param($stmt_details, "i", $transaction_id);
    mysqli_stmt_execute($stmt_details);
    $result_details = mysqli_stmt_get_result($stmt_details);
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

    <title>
        Detail Transaksi - Sous Rica
    </title>

        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_detail_transaksi.css">

</head>

<body>

            <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <div class="main-content">

        <!-- =========================
             TOP BAR
        ========================= -->

        <div class="top-bar">

            <div class="top-title">

                <div class="top-icon">

                    <!-- Receipt Icon -->

                    <svg
                        viewBox="0 0 24 24"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="1.8"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    >

                        <path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"></path>

                        <path d="M9 7h6"></path>

                        <path d="M9 11h6"></path>

                        <path d="M9 15h4"></path>

                    </svg>

                </div>

                <div>

                    <h2>Detail Transaksi</h2>

                    <span>
                        Sistem Informasi Manajemen Operasional Restoran Sousrica
                    </span>

                </div>

            </div>

            <a
                href="transaksi.php"
                class="btn-back"
            >

                <!-- Arrow Left Icon -->

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.8"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                >

                    <path d="M19 12H5"></path>

                    <path d="M12 19l-7-7 7-7"></path>

                </svg>

                Kembali ke Transaksi

            </a>

        </div>

        <!-- =========================
             MAIN CONTENT
        ========================= -->

        <div class="container">

            <div class="page-header">

                <h1>
                    Detail Transaksi
                </h1>

                <p>
                    Informasi lengkap transaksi restoran Sous Rica
                </p>

            </div>

            <!-- =========================
                 INFORMASI TRANSAKSI
            ========================= -->

            <div class="card">

                <div class="card-title">

                    <div class="card-title-icon">

                        <!-- Info Icon -->

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >

                            <circle
                                cx="12"
                                cy="12"
                                r="9"
                            ></circle>

                            <path d="M12 10v6"></path>

                            <path d="M12 7h.01"></path>

                        </svg>

                    </div>

                    <h3>
                        Informasi Transaksi
                    </h3>

                </div>

                <div class="transaction-info">

                    <!-- KODE -->

                    <div class="info-item">

                        <span>
                            Kode Transaksi
                        </span>

                        <strong class="info-code">

                            <?= htmlspecialchars(
                                $transaction["transaction_code"] ?? "-"
                            ); ?>

                        </strong>

                    </div>

                    <!-- TANGGAL -->

                    <div class="info-item">

                        <span>
                            Tanggal
                        </span>

                        <strong>

                            <?= !empty($transaction["transaction_date"])
                                ? date(
                                    "d M Y H:i",
                                    strtotime(
                                        $transaction["transaction_date"]
                                    )
                                )
                                : "-"; ?>

                        </strong>

                    </div>

                    <!-- JENIS ORDER -->

                    <div class="info-item">

                        <span>
                            Jenis Order
                        </span>

                        <strong>

                            <?= ($transaction["order_type"] ?? "") === "dine_in"
                                ? "Dine In"
                                : "Takeaway"; ?>

                        </strong>

                    </div>

                    <!-- PEMBAYARAN -->

                    <div class="info-item">

                        <span>
                            Pembayaran
                        </span>

                        <strong>

                            <?= strtoupper(
                                $transaction["payment_method"] ?? "-"
                            ); ?>

                        </strong>

                    </div>

                    <!-- STATUS -->

                    <div class="info-item">

                        <span>
                            Status
                        </span>

                        <?php if (
                            ($transaction["status"] ?? "") === "paid"
                        ): ?>

                            <span class="status status-paid">
                                Paid
                            </span>

                        <?php elseif (
                            ($transaction["status"] ?? "") === "pending"
                        ): ?>

                            <span class="status status-pending">
                                Pending
                            </span>

                        <?php else: ?>

                            <span class="status status-cancelled">
                                Cancelled
                            </span>

                        <?php endif; ?>

                    </div>

                    <!-- CUSTOMER -->

                    <div class="info-item">

                        <span>
                            Nama Pelanggan
                        </span>

                        <strong>

                            <?= !empty(
                                $transaction["customer_name"]
                            )
                                ? htmlspecialchars(
                                    $transaction["customer_name"]
                                )
                                : "-"; ?>

                        </strong>

                    </div>

                </div>

            </div>

            <!-- =========================
                 DETAIL MENU
            ========================= -->

            <div class="card">

                <div class="card-title">

                    <div class="card-title-icon">

                        <!-- Menu Icon -->

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >

                            <path d="M4 4h16v16H4z"></path>

                            <path d="M8 8h8"></path>

                            <path d="M8 12h8"></path>

                            <path d="M8 16h5"></path>

                        </svg>

                    </div>

                    <h3>
                        Detail Pesanan
                    </h3>

                </div>

                <div class="table-wrapper">

                    <table>

                        <thead>

                            <tr>

                                <th>
                                    Menu
                                </th>

                                <th class="number">
                                    Jumlah
                                </th>

                                <th class="number">
                                    Harga
                                </th>

                                <th class="number">
                                    Subtotal
                                </th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php

                            if ($result_details && mysqli_num_rows($result_details) > 0):

                                while (
                                    $detail =
                                    mysqli_fetch_assoc(
                                        $result_details
                                    )
                                ):

                            ?>

                                <tr>

                                    <td class="menu-name">

                                        <?= htmlspecialchars(
                                            $detail["menu_name"] ?? "-"
                                        ); ?>

                                    </td>

                                    <td class="number">

                                        <?= (int) ($detail["quantity"] ?? 0); ?>

                                    </td>

                                    <td class="number">

                                        Rp <?= number_format(
                                            (float) ($detail["price"] ?? 0),
                                            0,
                                            ",",
                                            "."
                                        ); ?>

                                    </td>

                                    <td class="number">

                                        Rp <?= number_format(
                                            (float) ($detail["subtotal"] ?? 0),
                                            0,
                                            ",",
                                            "."
                                        ); ?>

                                    </td>

                                </tr>

                            <?php

                                endwhile;

                            else:

                            ?>

                                <tr>

                                    <td
                                        colspan="4"
                                        class="empty-detail"
                                    >

                                        <div class="empty-icon">

                                            <!-- Receipt Icon -->

                                            <svg
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="1.8"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                            >

                                                <path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"></path>

                                                <path d="M9 7h6"></path>

                                                <path d="M9 11h6"></path>

                                                <path d="M9 15h4"></path>

                                            </svg>

                                        </div>

                                        <strong>
                                            Belum ada detail pesanan
                                        </strong>

                                        <span>
                                            Tidak ada item menu pada transaksi ini.
                                        </span>

                                    </td>

                                </tr>

                            <?php endif; ?>

                            <?php
                            if ($stmt_details) {
                                mysqli_stmt_close($stmt_details);
                            }
                            ?>

                        </tbody>

                    </table>

                </div>

                <!-- =========================
                     RINGKASAN
                ========================= -->

                <div class="summary">

                    <div class="summary-row">

                        <span>
                            Subtotal
                        </span>

                        <strong>

                            Rp <?= number_format(
                                (float) ($transaction["subtotal"] ?? 0),
                                0,
                                ",",
                                "."
                            ); ?>

                        </strong>

                    </div>

                    <div class="summary-row">

                        <span>
                            Service Charge
                        </span>

                        <strong>

                            Rp <?= number_format(
                                (float) ($transaction["service_charge"] ?? 0),
                                0,
                                ",",
                                "."
                            ); ?>

                        </strong>

                    </div>

                    <div class="summary-row">

                        <span>
                            Pajak
                        </span>

                        <strong>

                            Rp <?= number_format(
                                (float) ($transaction["tax"] ?? 0),
                                0,
                                ",",
                                "."
                            ); ?>

                        </strong>

                    </div>

                    <div class="summary-row">

                        <span>
                            Diskon
                        </span>

                        <strong>

                            Rp <?= number_format(
                                (float) ($transaction["discount"] ?? 0),
                                0,
                                ",",
                                "."
                            ); ?>

                        </strong>

                    </div>

                    <div class="summary-row total">

                        <span>
                            Total
                        </span>

                        <strong>

                            Rp <?= number_format(
                                (float) ($transaction["total"] ?? 0),
                                0,
                                ",",
                                "."
                            ); ?>

                        </strong>

                    </div>

                    <!-- PAYMENT INFO -->

                    <div class="payment-section">

                        <div class="payment-row">

                            <span>
                                Dibayar
                            </span>

                            <strong>

                                Rp <?= number_format(
                                    (float) ($transaction["payment_amount"] ?? 0),
                                    0,
                                    ",",
                                    "."
                                ); ?>

                            </strong>

                        </div>

                        <div class="payment-row">

                            <span>
                                Kembalian
                            </span>

                            <strong>

                                Rp <?= number_format(
                                    (float) ($transaction["change_amount"] ?? 0),
                                    0,
                                    ",",
                                    "."
                                ); ?>

                            </strong>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

        <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/session_heartbeat.js"></script>

</body>

</html>