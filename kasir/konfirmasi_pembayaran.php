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
    !isset($_SESSION['id']) ||
    empty($_SESSION['id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'kasir'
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
    isset($_SESSION['last_activity']) &&
    ($waktuSekarang - (int) $_SESSION['last_activity']) >= $batasWaktuSesi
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

$_SESSION['last_activity'] = $waktuSekarang;

// Endpoint heartbeat untuk memperbarui aktivitas session dari klien
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_SERVER["HTTP_X_SESSION_ACTIVITY"]) &&
    $_SERVER["HTTP_X_SESSION_ACTIVITY"] === "1"
) {
    http_response_code(204);
    exit;
}

$session_id = isset($_GET['session_id']) ? (int) $_GET['session_id'] : 0;

$session_cart = [];
$session_table = '';
$session_valid = false;
$session_error = '';
$subtotal_server = 0;

// Ambil data gambar QRIS aktif dari pengaturan admin
$qrisGambarAktif = '';
$qresQuery = mysqli_query($koneksi, "SELECT setting_value FROM payment_settings WHERE setting_key = 'qris_image' LIMIT 1");
if ($qresQuery && mysqli_num_rows($qresQuery) > 0) {
    $qresRow = mysqli_fetch_assoc($qresQuery);
    $qrisGambarAktif = $qresRow['setting_value'];
}
$folderQRISWeb = "../assets/images/qris/";

if ($session_id > 0) {
    // Periksa apakah sesi meja sudah memiliki transaksi lunas.
    $stmt = $koneksi->prepare(
        "SELECT COUNT(*) AS jumlah
         FROM transactions
         WHERE session_id = ? AND status = 'paid'"
    );

    if (!$stmt) {
        die("Gagal memeriksa transaksi.");
    }

    $stmt->bind_param("i", $session_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $paid = $result->fetch_assoc();
    $stmt->close();

    if ((int) $paid['jumlah'] > 0) {
        $session_error = 'Sesi meja ini sudah dibayar. Silakan kembali ke halaman transaksi.';
    } else {
        $stmt = $koneksi->prepare(
            "SELECT id, table_number
             FROM table_sessions
             WHERE id = ? AND status = 'open'
             LIMIT 1"
        );

        if (!$stmt) {
            die("Gagal memeriksa sesi meja.");
        }

        $stmt->bind_param("i", $session_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $session_data = $result->fetch_assoc();
        $stmt->close();

        if (!$session_data) {
            $session_error = 'Sesi meja tidak ditemukan atau sudah ditutup.';
        } else {
            $session_table = $session_data['table_number'];

            $stmt = $koneksi->prepare(
                "SELECT id, status
                 FROM orders
                 WHERE session_id = ?
                   AND status <> 'cancelled'
                 ORDER BY id ASC"
            );

            if (!$stmt) {
                die("Gagal mengambil pesanan.");
            }

            $stmt->bind_param("i", $session_id);
            $stmt->execute();
            $result = $stmt->get_result();

            $order_ids = [];
            $semua_siap = true;

            while ($order = $result->fetch_assoc()) {
                $order_ids[] = (int) $order['id'];

                if (!in_array($order['status'], ['ready', 'served'], true)) {
                    $semua_siap = false;
                }
            }

            $stmt->close();

            if (empty($order_ids)) {
                $session_error = 'Belum ada pesanan aktif untuk sesi meja ini.';
            } elseif (!$semua_siap) {
                $session_error = 'Masih ada pesanan yang belum siap. Pembayaran belum dapat diproses.';
            } else {
                $placeholders = implode(',', array_fill(0, count($order_ids), '?'));
                $types = str_repeat('i', count($order_ids));

                $sql = "
                    SELECT
                        menu_name,
                        price,
                        SUM(quantity) AS quantity,
                        MIN(id) AS first_id
                    FROM order_details
                    WHERE order_id IN ($placeholders)
                    GROUP BY menu_name, price
                    ORDER BY first_id ASC
                ";

                $stmt = $koneksi->prepare($sql);

                if (!$stmt) {
                    die("Gagal mengambil detail pesanan.");
                }

                $stmt->bind_param($types, ...$order_ids);
                $stmt->execute();
                $result = $stmt->get_result();

                while ($detail = $result->fetch_assoc()) {
                    $harga = (float) $detail['price'];
                    $jumlah = (int) $detail['quantity'];

                    $session_cart[] = [
                        'nama'   => $detail['menu_name'],
                        'harga'  => $harga,
                        'jumlah' => $jumlah
                    ];

                    $subtotal_server += ($harga * $jumlah);
                }

                $stmt->close();

                if (!empty($session_cart)) {
                    $session_valid = true;
                } else {
                    $session_error = 'Detail pesanan kosong. Periksa data order_details.';
                }
            }
        }
    }
}

$session_mode = $session_id > 0
    ? ($session_valid ? 'valid' : 'invalid')
    : 'new';

function jsonUntukJS($value)
{
    return json_encode(
        $value,
        JSON_UNESCAPED_UNICODE |
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_QUOT |
        JSON_HEX_AMP
    );
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pembayaran - Sousrica</title>

<link rel="stylesheet" href="../assets/css/kasir_konfirmasi_pembayaran.css">
</head>

<body>
<div class="header">
    <h2>Pembayaran Transaksi</h2>
</div>

<div class="container">
    <a href="transaksi.php" class="back">← Kembali ke Transaksi</a>

    <div id="sessionNotice" class="notice" hidden></div>

    <div class="grid">
        <div class="card">
            <h3>Detail Pesanan</h3>

            <div id="cartContainer">
                <div class="empty">Memuat pesanan...</div>
            </div>

            <div class="summary">
                <div class="summary-row">
                    <span>Subtotal</span>
                    <strong id="subtotal">Rp0</strong>
                </div>

                <div class="summary-row">
                    <span>Biaya Layanan (3%)</span>
                    <strong id="serviceChargeDisplay">Rp0</strong>
                </div>

                <div class="summary-row total">
                    <span>Total</span>
                    <strong id="totalDisplay">Rp0</strong>
                </div>
            </div>
        </div>

        <div class="card">
            <h3>Informasi Pembayaran</h3>

            <div class="form-group">
                <label for="orderType">Jenis Pesanan</label>
                <select id="orderType" onchange="ubahJenisPesanan()">
                    <option value="dine_in">Dine In</option>
                    <option value="takeaway">Takeaway</option>
                </select>
            </div>

            <div class="form-group" id="tableGroup">
                <label for="tableNumber">Nomor Meja</label>
                <input
                    type="text"
                    id="tableNumber"
                    placeholder="Contoh: Meja 1"
                >
            </div>

            <div class="form-group">
                <label for="customerName">Nama Pelanggan</label>
                <input
                    type="text"
                    id="customerName"
                    placeholder="Opsional"
                    maxlength="100"
                >
            </div>

            <div class="form-group">
                <label>Metode Pembayaran</label>

                <div class="payment-method">
                    <label class="payment-option">
                        <input
                            type="radio"
                            name="paymentMethod"
                            value="cash"
                            checked
                            onchange="ubahMetodePembayaran()"
                        >
                        Cash
                    </label>

                    <label class="payment-option">
                        <input
                            type="radio"
                            name="paymentMethod"
                            value="qris"
                            onchange="ubahMetodePembayaran()"
                        >
                        QR/TF
                    </label>
                </div>
            </div>

            <!-- Area Tampil QRIS Restoran di Kasir dengan Fitur Klik & Nominal -->
            <div class="qris-box" id="qrisBox">
                <strong style="color: #7b1e1e;">Scan QRIS Sousrica</strong>
                <?php if (!empty($qrisGambarAktif)): ?>
                    <div class="qris-img-container" onclick="bukaModalQris()">
                        <img src="<?= htmlspecialchars($folderQRISWeb . $qrisGambarAktif, ENT_QUOTES, 'UTF-8') ?>" alt="QRIS Sousrica" id="qrisImageSource">
                        <div class="qris-zoom-hint">🔍 Klik untuk memperbesar QRIS</div>
                    </div>

                    <!-- Kotak Nominal Pembayaran di Bawah QRIS -->
                    <div class="qris-amount-display">
                        <span>Total Tagihan Pembayaran:</span>
                        <strong id="qrisTotalNominal">Rp0</strong>
                    </div>

                    <p>Minta pelanggan memindai QR code di atas, lalu konfirmasi pembayaran setelah berhasil.</p>
                <?php else: ?>
                    <p style="color: #a52828; margin-top: 8px;">Gambar QRIS belum diatur oleh Admin. Silakan unggah melalui halaman Pengaturan Pembayaran Admin.</p>
                <?php endif; ?>
            </div>

            <div class="form-group" style="margin-top: 15px;">
                <label for="paymentAmount">Jumlah Bayar</label>
                <input
                    type="number"
                    id="paymentAmount"
                    min="0"
                    step="1"
                    placeholder="Masukkan jumlah pembayaran"
                    oninput="hitungKembalian()"
                >
            </div>

            <div class="change-box">
                <span>Kembalian</span>
                <span id="changeAmount">Rp0</span>
            </div>

            <button
                type="button"
                class="btn-bayar"
                id="payButton"
                onclick="prosesPembayaran()"
                disabled
            >
                Bayar
            </button>
        </div>
    </div>
</div>

<!-- Modal Pop-up QRIS Diperbesar (Zoom) -->
<div class="qris-modal-overlay" id="qrisModal" onclick="tutupModalQris(event)">
    <div class="qris-modal-content">
        <h3 style="color: #7b1e1e; margin-bottom: 5px;">QRIS Sousrica</h3>
        <p style="font-size: 13px; color: #666;">Silakan scan kode di bawah ini</p>
        <img src="<?= htmlspecialchars($folderQRISWeb . $qrisGambarAktif, ENT_QUOTES, 'UTF-8') ?>" alt="QRIS Zoom">
        <div style="background: #f8eeee; padding: 10px; border-radius: 8px; margin-bottom: 15px;">
            <span style="font-size: 12px; color: #666;">Jumlah Tagihan:</span>
            <strong id="qrisModalNominal" style="font-size: 20px; color: #7b1e1e;">Rp0</strong>
        </div>
        <button type="button" class="btn-close-modal" onclick="tutupModalQrisLangsung()">Tutup</button>
    </div>
</div>

<div class="modal-overlay" id="notificationModal">
    <div class="notification-modal">
        <div class="notification-icon" id="notificationIcon">!</div>

        <h3 id="notificationTitle">Informasi</h3>

        <div
            class="notification-message"
            id="notificationMessage"
        ></div>

        <div class="transaction-code-box" id="transactionCodeBox" hidden>
            <span class="transaction-code-label">Kode Transaksi</span>
            <span class="transaction-code" id="transactionCode"></span>
        </div>

        <button
            type="button"
            class="notification-button"
            id="notificationButton"
            onclick="tutupNotifikasi()"
        >
            Selesai
        </button>
    </div>
</div>

<script id="pembayaranData" type="application/json"><?= json_encode([
    'sessionMode' => $session_mode,
    'sessionCart' => $session_cart,
    'sessionTable' => $session_table,
    'sessionError' => $session_error,
    'currentSessionId' => $session_id > 0 ? (int) $session_id : null,
    'subtotalDariServer' => (float) $subtotal_server
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
<script src="../assets/js/kasir_konfirmasi_pembayaran.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>
</body>
</html>