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

$session_id = isset($_GET['session_id']) ? (int) $_GET['session_id'] : 0;

if ($session_id <= 0) {
    header("Location: meja_aktif.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Ambil informasi session
|--------------------------------------------------------------------------
*/
$sql_session = "
    SELECT
        id,
        session_code,
        table_number,
        opened_at,
        status
    FROM table_sessions
    WHERE id = ?
      AND status = 'open'
    LIMIT 1
";

$stmt_session = mysqli_prepare($koneksi, $sql_session);
mysqli_stmt_bind_param($stmt_session, "i", $session_id);
mysqli_stmt_execute($stmt_session);

$result_session = mysqli_stmt_get_result($stmt_session);
$session = mysqli_fetch_assoc($result_session);

mysqli_stmt_close($stmt_session);

if (!$session) {
    header("Location: meja_aktif.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| Ambil semua pesanan dalam session
|--------------------------------------------------------------------------
*/
$sql_orders = "
    SELECT
        o.id,
        o.order_code,
        o.order_date,
        o.status,
        o.payment_status
    FROM orders o
    WHERE o.session_id = ?
      AND o.status != 'cancelled'
    ORDER BY o.order_date ASC, o.id ASC
";

$stmt_orders = mysqli_prepare($koneksi, $sql_orders);
mysqli_stmt_bind_param($stmt_orders, "i", $session_id);
mysqli_stmt_execute($stmt_orders);

$result_orders = mysqli_stmt_get_result($stmt_orders);

$orders = [];

while ($row = mysqli_fetch_assoc($result_orders)) {
    $orders[] = $row;
}

mysqli_stmt_close($stmt_orders);

/*
|--------------------------------------------------------------------------
| Ambil detail menu seluruh order
|--------------------------------------------------------------------------
*/
$order_ids = [];

foreach ($orders as $order) {
    $order_ids[] = (int) $order['id'];
}

$details_by_order = [];

if (!empty($order_ids)) {

    $placeholders = implode(',', array_fill(0, count($order_ids), '?'));
    $types = str_repeat('i', count($order_ids));

    $sql_details = "
        SELECT
            id,
            order_id,
            menu_name,
            quantity,
            price,
            subtotal,
            notes
        FROM order_details
        WHERE order_id IN ($placeholders)
        ORDER BY id ASC
    ";

    $stmt_details = mysqli_prepare($koneksi, $sql_details);

    mysqli_stmt_bind_param(
        $stmt_details,
        $types,
        ...$order_ids
    );

    mysqli_stmt_execute($stmt_details);

    $result_details = mysqli_stmt_get_result($stmt_details);

    while ($detail = mysqli_fetch_assoc($result_details)) {

        $order_id = (int) $detail['order_id'];

        if (!isset($details_by_order[$order_id])) {
            $details_by_order[$order_id] = [];
        }

        $details_by_order[$order_id][] = $detail;
    }

    mysqli_stmt_close($stmt_details);
}

/*
|--------------------------------------------------------------------------
| Hitung subtotal seluruh session
|--------------------------------------------------------------------------
*/
$subtotal_session = 0;

foreach ($details_by_order as $order_details) {
    foreach ($order_details as $detail) {
        $subtotal_session += (float) $detail['subtotal'];
    }
}

/*
|--------------------------------------------------------------------------
| Service Charge Sousrica = 3%
|--------------------------------------------------------------------------
*/
$service_charge = $subtotal_session * 0.03;

$tax = 0;

$total_session = $subtotal_session + $service_charge;

/*
|--------------------------------------------------------------------------
| Tentukan apakah semua pesanan sudah siap
|--------------------------------------------------------------------------
*/
$semua_siap = true;

foreach ($orders as $order) {

    if (
        $order['status'] !== 'ready' &&
        $order['status'] !== 'served'
    ) {
        $semua_siap = false;
        break;
    }
}

$status_meja = $semua_siap
    ? "Siap Dibayar"
    : "Masih Diproses";

$status_class = $semua_siap
    ? "status-siap"
    : "status-proses";
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>
        Detail Meja <?= htmlspecialchars($session['table_number']); ?> - Sousrica
    </title>

        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/kasir_detail_meja.css">
</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<div class="main">

    <div class="header">
        <h1>
            Detail Meja <?= htmlspecialchars($session['table_number']); ?>
        </h1>

        <p>
            Semua pesanan dalam satu session dine-in.
        </p>
    </div>

    <div class="container">

        <a href="meja_aktif.php" class="back">
            ← Kembali ke Meja Aktif
        </a>

        <div class="session-info">

            <div class="session-top">

                <div>
                    <h2>
                        Session #<?= (int) $session['id']; ?>
                    </h2>

                    <div class="session-meta">
                        Kode:
                        <?= htmlspecialchars($session['session_code']); ?>
                        <br>

                        Dibuka:
                        <?= htmlspecialchars($session['opened_at']); ?>
                    </div>
                </div>

                <span class="status <?= $status_class ?>">
                    <?= $status_meja ?>
                </span>

            </div>

        </div>

        <?php if (empty($orders)): ?>

            <div class="empty">
                <h2>Belum Ada Pesanan</h2>
                <p>Session ini belum memiliki pesanan.</p>
            </div>

        <?php else: ?>

            <?php foreach ($orders as $index => $order): ?>

                <div class="order-card">

                    <div class="order-header">

                        <div>
                            <h3>
                                Pesanan <?= $index + 1; ?>
                            </h3>

                            <div class="order-date">
                                <?= htmlspecialchars($order['order_code']); ?>
                                <br>
                                <?= htmlspecialchars($order['order_date']); ?>
                            </div>
                        </div>

                        <?php
                            if ($order['status'] === 'ready') {
                                $status_order = "READY";
                                $status_order_class = "ready";
                            } elseif ($order['status'] === 'served') {
                                $status_order = "SUDAH DISAJIKAN";
                                $status_order_class = "ready";
                            } elseif ($order['status'] === 'processing') {
                                $status_order = "DIPROSES";
                                $status_order_class = "processing";
                            } elseif ($order['status'] === 'confirmed') {
                                $status_order = "DIKONFIRMASI";
                                $status_order_class = "processing";
                            } else {
                                $status_order = "MENUNGGU";
                                $status_order_class = "processing";
                            }
                        ?>

                        <div class="order-status <?= $status_order_class ?>">
                            <?= $status_order ?>
                        </div>

                    </div>

                    <?php
                        $order_id = (int) $order['id'];
                        $order_details = $details_by_order[$order_id] ?? [];
                    ?>

                    <?php if (empty($order_details)): ?>

                        <p>Tidak ada detail menu.</p>

                    <?php else: ?>

                        <?php foreach ($order_details as $detail): ?>

                            <div class="menu-row">

                                <div>
                                    <div class="menu-name">
                                        <?= htmlspecialchars($detail['menu_name']); ?>
                                    </div>

                                    <div class="menu-qty">
                                        <?= (int) $detail['quantity']; ?> ×
                                        Rp <?= number_format(
                                            (float) $detail['price'],
                                            0,
                                            ',',
                                            '.'
                                        ); ?>
                                    </div>
                                </div>

                                <div class="menu-price">
                                    Rp <?= number_format(
                                        (float) $detail['subtotal'],
                                        0,
                                        ',',
                                        '.'
                                    ); ?>
                                </div>

                            </div>

                        <?php endforeach; ?>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

            <div class="summary">

                <h2>Ringkasan Pembayaran</h2>

                <div class="summary-row">
                    <span>Subtotal</span>
                    <strong>
                        Rp <?= number_format(
                            $subtotal_session,
                            0,
                            ',',
                            '.'
                        ); ?>
                    </strong>
                </div>

                <div class="summary-row">
                    <span>Service Charge (3%)</span>
                    <strong>
                        Rp <?= number_format(
                            $service_charge,
                            0,
                            ',',
                            '.'
                        ); ?>
                    </strong>
                </div>

                <div class="summary-row">
                    <span>Pajak</span>
                    <strong>
                        Rp 0
                    </strong>
                </div>

                <div class="summary-row summary-total">
                    <span>Total</span>
                    <strong>
                        Rp <?= number_format(
                            $total_session,
                            0,
                            ',',
                            '.'
                        ); ?>
                    </strong>
                </div>

                <?php if ($semua_siap): ?>

                    <a
                        href="pembayaran.php?session_id=<?= (int) $session['id']; ?>"
                        class="btn-bayar"
                    >
                        💳 Lanjut ke Pembayaran
                    </a>

                <?php else: ?>

                    <div class="warning">
                        ⚠️ Pesanan masih diproses.
                        Pembayaran belum dapat dilakukan sampai semua pesanan siap.
                    </div>

                <?php endif; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>

</body>
</html>