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

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

/*
|--------------------------------------------------------------------------
| 1. Validasi sesi & role kasir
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

/*
|--------------------------------------------------------------------------
| 2. Validasi ID transaksi
|--------------------------------------------------------------------------
*/
$transactionId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT
);

if (!$transactionId || $transactionId <= 0) {
    http_response_code(400);
    exit("ID transaksi tidak valid.");
}

$isPopup = isset($_GET['popup']) && $_GET['popup'] === '1';

/*
|--------------------------------------------------------------------------
| 3. Ambil data transaksi
|--------------------------------------------------------------------------
*/
$stmt = $koneksi->prepare("
    SELECT
        id,
        transaction_code,
        transaction_date,
        customer_name,
        order_type,
        table_number,
        payment_method,
        subtotal,
        service_charge,
        tax,
        discount,
        total,
        payment_amount,
        change_amount,
        status
    FROM transactions
    WHERE id = ?
    LIMIT 1
");

$stmt->bind_param("i", $transactionId);
$stmt->execute();

$transaction = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$transaction) {
    http_response_code(404);
    exit("Transaksi tidak ditemukan.");
}

/*
|--------------------------------------------------------------------------
| 4. Ambil detail menu transaksi
|--------------------------------------------------------------------------
*/
$stmt = $koneksi->prepare("
    SELECT
        menu_name,
        quantity,
        price,
        subtotal
    FROM transaction_details
    WHERE transaction_id = ?
    ORDER BY id ASC
");

$stmt->bind_param("i", $transactionId);
$stmt->execute();

$result = $stmt->get_result();

$items = [];

while ($item = $result->fetch_assoc()) {
    $items[] = $item;
}

$stmt->close();

if (!$items) {
    http_response_code(404);
    exit("Detail menu untuk transaksi ini tidak ditemukan.");
}

/*
|--------------------------------------------------------------------------
| 5. Fungsi helper
|--------------------------------------------------------------------------
*/
function e($value)
{
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function rupiah($value)
{
    return 'Rp' . number_format(
        (float)$value,
        0,
        ',',
        '.'
    );
}

/*
|--------------------------------------------------------------------------
| 6. Format tanggal transaksi
|--------------------------------------------------------------------------
*/
$date = strtotime($transaction['transaction_date']);

$dateText = $date
    ? date('d-m-Y H:i:s', $date)
    : (string)$transaction['transaction_date'];

/*
|--------------------------------------------------------------------------
| 7. Label tampilan
|--------------------------------------------------------------------------
| QRIS dan transfer lama ditampilkan sebagai QR/TF.
| Nilai database tetap tidak diubah.
*/
$paymentLabels = [
    'cash'     => 'Tunai',
    'qris'     => 'QR/TF',
    'transfer' => 'QR/TF'
];

$orderLabels = [
    'dine_in'  => 'Dine In',
    'takeaway' => 'Takeaway'
];

$statusLabels = [
    'paid'      => 'LUNAS',
    'pending'   => 'BELUM LUNAS',
    'cancelled' => 'DIBATALKAN'
];

/*
|--------------------------------------------------------------------------
| 8. Status transaksi
|--------------------------------------------------------------------------
*/
$isPaid = $transaction['status'] === 'paid';

$paymentLabel = $paymentLabels[
    $transaction['payment_method']
] ?? $transaction['payment_method'];

$orderLabel = $orderLabels[
    $transaction['order_type']
] ?? $transaction['order_type'];

$statusLabel = $statusLabels[
    $transaction['status']
] ?? strtoupper($transaction['status']);

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">

<title>
    Struk <?= e($transaction['transaction_code']) ?> - Sousrica
</title>

<link rel="stylesheet" href="../assets/css/kasir_struk.css">
</head>

<body class="<?= $isPopup ? 'is-popup' : '' ?>">

<!-- =========================
     TOMBOL AKSI
========================= -->
<div class="actions">

    <?php if ($isPaid): ?>
        <button
            type="button"
            onclick="if (window.parent && typeof window.parent.cetakStrukPopup === 'function') { window.parent.cetakStrukPopup(); } else { window.print(); }"
        >
            Cetak Struk
        </button>
    <?php endif; ?>

    <?php if ($isPopup): ?>
        <button
            type="button"
            class="secondary"
            onclick="if (window.parent && typeof window.parent.tutupStrukPopup === 'function') { window.parent.tutupStrukPopup(); } else { window.close(); }"
        >
            Tutup
        </button>
    <?php else: ?>
        <a
            class="secondary"
            href="riwayat.php"
        >
            Kembali
        </a>
    <?php endif; ?>

</div>

<!-- =========================
     STRUK TRANSAKSI
========================= -->
<main class="receipt">

    <!-- HEADER -->
    <header class="center">

        <h1 class="restaurant-name">
            SOUS RICA
        </h1>

        <p class="subtitle">
            BUKTI TRANSAKSI
        </p>

    </header>

    <hr class="rule">

    <!-- INFORMASI TRANSAKSI -->
    <div class="meta-row">
        <span>Kode transaksi</span>
        <span>
            <?= e($transaction['transaction_code']) ?>
        </span>
    </div>

    <div class="meta-row">
        <span>Tanggal</span>
        <span>
            <?= e($dateText) ?>
        </span>
    </div>

    <?php if (trim((string)$transaction['customer_name']) !== ''): ?>

        <div class="meta-row">
            <span>Pelanggan</span>
            <span>
                <?= e($transaction['customer_name']) ?>
            </span>
        </div>

    <?php endif; ?>

    <div class="meta-row">
        <span>Jenis pesanan</span>
        <span>
            <?= e($orderLabel) ?>
        </span>
    </div>

    <?php if (
        $transaction['order_type'] === 'dine_in' &&
        trim((string)$transaction['table_number']) !== ''
    ): ?>

        <div class="meta-row">
            <span>Nomor meja</span>
            <span>
                <?= e($transaction['table_number']) ?>
            </span>
        </div>

    <?php endif; ?>

    <hr class="rule">

    <!-- RINCIAN PESANAN -->
    <div class="section-title">
        RINCIAN PESANAN
    </div>

    <?php foreach ($items as $item): ?>

        <section class="item">

            <div class="item-name">
                <?= e($item['menu_name']) ?>
            </div>

            <div class="item-detail">

                <span>
                    <?= (int)$item['quantity'] ?>
                    ×
                    <?= rupiah($item['price']) ?>
                </span>

                <span>
                    <?= rupiah($item['subtotal']) ?>
                </span>

            </div>

        </section>

    <?php endforeach; ?>

    <hr class="rule">

    <!-- RINCIAN PEMBAYARAN -->
    <div class="summary-row">

        <span>Subtotal</span>

        <span>
            <?= rupiah($transaction['subtotal']) ?>
        </span>

    </div>

    <div class="summary-row">

        <span>Service Charge 3%</span>

        <span>
            <?= rupiah($transaction['service_charge']) ?>
        </span>

    </div>

    <?php if ((float)$transaction['tax'] != 0.0): ?>

        <div class="summary-row">

            <span>Pajak</span>

            <span>
                <?= rupiah($transaction['tax']) ?>
            </span>

        </div>

    <?php endif; ?>

    <?php if ((float)$transaction['discount'] != 0.0): ?>

        <div class="summary-row">

            <span>Diskon</span>

            <span>
                -<?= rupiah($transaction['discount']) ?>
            </span>

        </div>

    <?php endif; ?>

    <div class="summary-row total">

        <span>TOTAL</span>

        <span>
            <?= rupiah($transaction['total']) ?>
        </span>

    </div>

    <hr class="rule">

    <!-- METODE PEMBAYARAN -->
    <div class="meta-row">

        <span>Metode pembayaran</span>

        <span>
            <?= e($paymentLabel) ?>
        </span>

    </div>

    <?php if (
        $isPaid &&
        $transaction['payment_method'] === 'cash'
    ): ?>

        <div class="summary-row">

            <span>Uang diterima</span>

            <span>
                <?= rupiah($transaction['payment_amount']) ?>
            </span>

        </div>

        <div class="summary-row">

            <span>Kembalian</span>

            <span>
                <?= rupiah($transaction['change_amount']) ?>
            </span>

        </div>

    <?php endif; ?>

    <!-- STATUS TRANSAKSI -->
    <div class="status <?= $isPaid ? 'paid' : 'pending' ?>">

        <?= e($statusLabel) ?>

    </div>

    <!-- FOOTER -->
    <footer class="center thanks">

        <strong>
            Terima kasih atas kunjungan Anda.
        </strong>

        <br>

        Semoga Anda menikmati hidangan kami.

    </footer>

</main>

<!-- =========================================================
     SESSION TIMEOUT 30 MENIT + HEARTBEAT AKTIVITAS
========================================================= -->
<script src="../assets/js/session_heartbeat.js"></script>

</body>
</html>