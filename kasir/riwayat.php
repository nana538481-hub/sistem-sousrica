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
| 2. Validasi filter bulan
|--------------------------------------------------------------------------
| Format yang diterima: YYYY-MM
| Default: bulan sekarang
*/
$bulan_filter = $_GET['bulan'] ?? date('Y-m');

if (
    !is_string($bulan_filter) ||
    !preg_match('/^\d{4}-\d{2}$/', $bulan_filter)
) {
    $bulan_filter = date('Y-m');
}

$bulanValid = DateTime::createFromFormat(
    '!Y-m',
    $bulan_filter
);

if (
    !$bulanValid ||
    $bulanValid->format('Y-m') !== $bulan_filter
) {
    $bulan_filter = date('Y-m');
}

/*
|--------------------------------------------------------------------------
| 3. Ambil riwayat transaksi yang sudah lunas
|--------------------------------------------------------------------------
| Riwayat diambil dari tabel transactions.
| Satu baris mewakili satu transaksi.
| Dine-in dan takeaway sama-sama ditampilkan.
| ID yang digunakan untuk struk adalah transactions.id.
*/
$query_riwayat = "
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
        status
    FROM transactions
    WHERE status = 'paid'
      AND DATE_FORMAT(transaction_date, '%Y-%m') = ?
    ORDER BY transaction_date DESC, id DESC
";

$stmt = $koneksi->prepare($query_riwayat);

$stmt->bind_param("s", $bulan_filter);
$stmt->execute();

$result_riwayat = $stmt->get_result();

/*
|--------------------------------------------------------------------------
| 4. Fungsi helper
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
| 5. Label tampilan
|--------------------------------------------------------------------------
*/
$orderLabels = [
    'dine_in' => 'Dine In',
    'takeaway' => 'Takeaway'
];

$paymentLabels = [
    'cash' => 'Tunai',
    'qris' => 'QR/TF',
    'transfer' => 'QR/TF'
];

?>
<!DOCTYPE html>
<html lang="id">

<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Riwayat Transaksi - Kasir Sous Rica</title>

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/kasir_riwayat.css">

</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<!-- =========================
     KONTEN UTAMA
========================= -->
<div class="main">

    <div class="page-header">

        <h1>
            Riwayat Transaksi
        </h1>

    </div>

    <!-- FILTER BULAN -->
    <form method="GET" class="filter-card">

        <label for="bulan">
            Filter Berdasarkan Bulan:
        </label>

        <input
            type="month"
            id="bulan"
            name="bulan"
            value="<?= e($bulan_filter) ?>"
            required
        >

        <button type="submit" class="btn-filter">
            Tampilkan
        </button>

    </form>

    <!-- TABEL RIWAYAT -->
    <div class="table-card">

        <?php if ($result_riwayat->num_rows > 0): ?>

            <table>

                <thead>
                    <tr>
                        <th>Kode Transaksi</th>
                        <th>Tanggal</th>
                        <th>Pelanggan</th>
                        <th>Jenis Pesanan</th>
                        <th>Meja</th>
                        <th>Metode Pembayaran</th>
                        <th>Total</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>

                <tbody>

                <?php while ($row = $result_riwayat->fetch_assoc()): ?>

                    <?php
                    $tanggal = strtotime($row['transaction_date']);

                    $tanggalText = $tanggal
                        ? date('d/m/Y H:i', $tanggal)
                        : $row['transaction_date'];

                    $orderLabel = $orderLabels[
                        $row['order_type']
                    ] ?? $row['order_type'];

                    $paymentLabel = $paymentLabels[
                        $row['payment_method']
                    ] ?? $row['payment_method'];

                    $nomorMeja = (
                        $row['order_type'] === 'dine_in'
                        && trim((string)$row['table_number']) !== ''
                    )
                        ? 'Meja ' . $row['table_number']
                        : '-';
                    ?>

                    <tr>

                        <td>
                            <strong>
                                <?= e($row['transaction_code']) ?>
                            </strong>
                        </td>

                        <td>
                            <?= e($tanggalText) ?>
                        </td>

                        <td>
                            <?= e($row['customer_name'] ?: '-') ?>
                        </td>

                        <td>
                            <?= e($orderLabel) ?>
                        </td>

                        <td>
                            <?= e($nomorMeja) ?>
                        </td>

                        <td>
                            <?= e($paymentLabel) ?>
                        </td>

                        <td>
                            <strong>
                                <?= rupiah($row['total']) ?>
                            </strong>
                        </td>

                        <td>
                            <span class="badge-lunas">
                                Lunas
                            </span>
                        </td>

                        <td>

                            <!-- Gunakan ID TRANSAKSI, bukan ID SESI -->
                            <a
                                href="struk.php?id=<?= (int)$row['id'] ?>"
                                onclick="bukaStrukPopup(this.href); return false;"
                                class="btn-detail"
                            >
                                Lihat Struk
                            </a>

                        </td>

                    </tr>

                <?php endwhile; ?>

                </tbody>

            </table>

        <?php else: ?>

            <div class="empty-state">

                <h3>
                    Tidak ada riwayat transaksi
                    pada bulan <?= e($bulan_filter) ?>
                </h3>

                <p>
                    Transaksi yang sudah lunas
                    akan muncul di sini secara otomatis.
                </p>

            </div>

        <?php endif; ?>

    </div>

</div>

<!-- =========================
     POPUP MODAL STRUK (BLUR BACKGROUND)
========================= -->
<div id="strukModal" class="struk-modal-overlay" onclick="if (event.target === this) tutupStrukPopup();">
    <div class="struk-modal-box">
        <button type="button" class="struk-modal-close" onclick="tutupStrukPopup()" title="Tutup Struk">×</button>
        <iframe id="strukFrame" class="struk-modal-frame" src=""></iframe>
    </div>
</div>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/kasir_riwayat.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>

</body>
</html>