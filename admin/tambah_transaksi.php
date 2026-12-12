<?php
// ============================================================
// 1. PROTEKSI HALAMAN ADMIN & SESSION TIMEOUT 30 MENIT
// ============================================================
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string) $batasWaktuSesi);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (
            isset($_SERVER['HTTPS']) &&
            $_SERVER['HTTPS'] !== 'off'
        ),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

if (
    !isset($_SESSION["id"]) ||
    empty($_SESSION["id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

$waktuSekarang = time();

if (
    isset($_SESSION["last_activity"]) &&
    ($waktuSekarang - (int)$_SESSION["last_activity"]) >= $batasWaktuSesi
) {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            "",
            $waktuSekarang - 42000,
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

$namaAdmin = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Administrator";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Transaksi - Sousrica</title>

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_tambah_transaksi.css">
</head>

<body>

        <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <main class="main-content">

        <div class="page-header">
            <h1>Tambah Transaksi</h1>
            <p>Masukkan data transaksi pelanggan Sousrica.</p>
        </div>

        <div class="form-card">

            <div class="section-title">
                Informasi Pesanan
            </div>

            <div class="form-row">

                <div class="form-group">
                    <label for="order_type">Jenis Pesanan</label>

                    <select id="order_type" name="order_type">
                        <option value="dine_in">Dine In</option>
                        <option value="takeaway">Takeaway</option>
                    </select>
                </div>

                <div class="form-group">
                    <label for="customer_name">Nama Pelanggan</label>

                    <input
                        type="text"
                        id="customer_name"
                        name="customer_name"
                        placeholder="Opsional"
                    >
                </div>

            </div>


            <div class="section-title">
                Detail Pesanan
            </div>

            <div class="table-wrapper">

                <table class="order-table">

                    <thead>
                        <tr>
                            <th>Menu</th>
                            <th>Jumlah</th>
                            <th>Harga</th>
                            <th>Subtotal</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>

                    <tbody id="orderItems">

                        <tr class="order-row">

                            <td>
                                <input
                                    type="text"
                                    name="menu_name[]"
                                    placeholder="Nama menu"
                                >
                            </td>

                            <td>
                                <input
                                    type="number"
                                    name="quantity[]"
                                    value="1"
                                    min="1"
                                >
                            </td>

                            <td>
                                <input
                                    type="number"
                                    name="price[]"
                                    placeholder="0"
                                    min="0"
                                >
                            </td>

                            <td>
                                Rp0
                            </td>

                            <td>
                                <button
                                    type="button"
                                    class="btn-remove"
                                    onclick="hapusBaris(this)"
                                >
                                    Hapus
                                </button>
                            </td>

                        </tr>

                    </tbody>

                </table>

            </div>

            <button
                type="button"
                class="btn-add"
                onclick="tambahMenu()"
            >
                + Tambah Menu
            </button>


            <div class="summary">

                <div class="summary-row">
                    <span>Subtotal</span>
                    <strong>Rp0</strong>
                </div>

                <div class="summary-row">
                    <span>Service Charge</span>
                    <strong>Belum dihitung</strong>
                </div>

                <div class="summary-row">
                    <span>Diskon</span>
                    <strong>Rp0</strong>
                </div>

                <div class="summary-row total">
                    <span>Total</span>
                    <strong>Rp0</strong>
                </div>

            </div>


            <div class="section-title section-title-spaced">
                Pembayaran
            </div>

            <div class="form-row">

                <div class="form-group">
                    <label for="payment_method">Metode Pembayaran</label>

                    <select id="payment_method" name="payment_method">

                        <option value="cash">
                            Cash
                        </option>

                        <option value="qris">
                            QRIS
                        </option>

                        <option value="transfer">
                            Transfer
                        </option>

                    </select>
                </div>

                <div class="form-group">

                    <label for="payment_amount">
                        Jumlah Pembayaran
                    </label>

                    <input
                        type="number"
                        id="payment_amount"
                        name="payment_amount"
                        placeholder="0"
                        min="0"
                    >

                </div>

            </div>


            <div class="button-area">

                <a href="transaksi.php" class="btn btn-secondary">
                    Kembali
                </a>

                <button type="button" class="btn btn-primary">
                    Simpan Transaksi
                </button>

            </div>

        </div>

    </main>

    <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/admin_tambah_transaksi.js"></script>
    <script src="../assets/js/session_heartbeat.js"></script>

</body>
</html>