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

$roleSession = strtolower(trim((string) ($_SESSION["role"] ?? "")));

if (!isset($_SESSION["id"]) || empty($_SESSION["id"]) || $roleSession !== "dapur") {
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
            $params["path"] ?: "/",
            $params["domain"] ?? "",
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();
    header("Location: ../login.php?timeout=1");
    exit;
}

// Perbarui waktu aktivitas setiap ada interaksi/request dalam batas 30 menit
$_SESSION["last_activity"] = $waktuSekarang;

// Endpoint heartbeat untuk memperbarui aktivitas session dari klien
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_SERVER["HTTP_X_SESSION_ACTIVITY"]) &&
    $_SERVER["HTTP_X_SESSION_ACTIVITY"] === "1"
) {
    $_SESSION["last_activity"] = time();
    header("Content-Type: application/json; charset=UTF-8");
    header("Cache-Control: no-store, no-cache, must-revalidate");
    http_response_code(200);
    echo json_encode(["ok" => true, "ts" => $_SESSION["last_activity"]]);
    exit;
}

$nama_dapur = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Petugas Dapur";

/*
|--------------------------------------------------------------------------
| PROSES PERUBAHAN STATUS PESANAN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $_SESSION["last_activity"] = time();

    $order_id = isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0;
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($order_id > 0) {

        if ($aksi === 'proses') {

            $query = "
                UPDATE orders
                SET status = 'processing'
                WHERE id = ?
                AND status = 'confirmed'
            ";

            $stmt = mysqli_prepare($koneksi, $query);
            mysqli_stmt_bind_param($stmt, "i", $order_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);

        } elseif ($aksi === 'siap') {

            $query = "
                UPDATE orders
                SET status = 'ready'
                WHERE id = ?
                AND status = 'processing'
            ";

            $stmt = mysqli_prepare($koneksi, $query);
            mysqli_stmt_bind_param($stmt, "i", $order_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    header("Location: pesanan.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| AMBIL PESANAN UNTUK DAPUR
|--------------------------------------------------------------------------
|
| Dapur hanya perlu melihat:
| - confirmed
| - processing
|
| Pesanan ready tidak ditampilkan lagi di daftar kerja dapur.
|--------------------------------------------------------------------------
*/

$query_orders = "
    SELECT
        id,
        order_code,
        table_number,
        order_date,
        status,
        notes
    FROM orders
    WHERE status IN ('confirmed', 'processing')
    ORDER BY order_date ASC
";

$result_orders = mysqli_query($koneksi, $query_orders);


/*
|--------------------------------------------------------------------------
| FUNGSI DETAIL PESANAN
|--------------------------------------------------------------------------
*/

function getOrderDetails($koneksi, $order_id)
{
    $query = "
        SELECT
            menu_name,
            quantity,
            notes
        FROM order_details
        WHERE order_id = ?
        ORDER BY id ASC
    ";

    $stmt = mysqli_prepare($koneksi, $query);
    mysqli_stmt_bind_param($stmt, "i", $order_id);
    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    $details = [];

    while ($row = mysqli_fetch_assoc($result)) {
        $details[] = $row;
    }

    mysqli_stmt_close($stmt);

    return $details;
}

function getKitchenOrderMeta($table_number, $notes)
{
    $tableClean = trim((string) $table_number);
    $notesClean = trim((string) $notes);

    $isTakeaway = (
        stripos($tableClean, 'take away') !== false ||
        stripos($tableClean, 'takeaway') !== false ||
        stripos($notesClean, 'take away') !== false ||
        stripos($notesClean, 'takeaway') !== false
    );

    if ($isTakeaway) {
        return [
            'type' => 'takeaway',
            'badge_text' => 'TAKE AWAY • PERLU DIBUNGKUS'
        ];
    }

    $mejaLabel = '';
    if ($tableClean !== '' && strcasecmp($tableClean, 'dine in') !== 0 && strcasecmp($tableClean, 'dine_in') !== 0) {
        if (stripos($tableClean, 'meja') === 0) {
            $mejaLabel = $tableClean;
        } else {
            $mejaLabel = 'Meja ' . $tableClean;
        }
    }

    $badgeText = $mejaLabel !== ''
        ? 'DINE IN • ' . $mejaLabel
        : 'DINE IN';

    return [
        'type' => 'dine_in',
        'badge_text' => $badgeText
    ];
}

function filterDisplayItemNote($notes)
{
    $clean = trim((string) $notes);
    if ($clean === '') {
        return '';
    }

    $normalized = preg_replace('/\s+/', ' ', strtolower($clean));
    if (
        $normalized === 'take away - bungkus' ||
        $normalized === 'takeaway - bungkus' ||
        $normalized === 'take away' ||
        $normalized === 'takeaway'
    ) {
        return '';
    }

    return $clean;
}

function filterDisplayOrderNote($notes)
{
    $clean = trim((string) $notes);
    if ($clean === '') {
        return '';
    }

    $parts = explode('|', $clean);
    $keptParts = [];

    foreach ($parts as $part) {
        $partTrim = trim($part);
        if ($partTrim === '') {
            continue;
        }

        $partNorm = preg_replace('/\s+/', ' ', strtolower($partTrim));
        if (
            strpos($partNorm, 'take away - pesanan perlu dibungkus') === 0 ||
            strpos($partNorm, 'takeaway - pesanan perlu dibungkus') === 0 ||
            strpos($partNorm, 'dine in -') === 0
        ) {
            continue;
        }

        $keptParts[] = $partTrim;
    }

    return implode(' | ', $keptParts);
}


/*
|--------------------------------------------------------------------------
| JUMLAH PESANAN
|--------------------------------------------------------------------------
*/

$query_count = "
    SELECT
        SUM(status = 'confirmed') AS confirmed,
        SUM(status = 'processing') AS processing,
        SUM(status = 'ready') AS ready
    FROM orders
";

$result_count = mysqli_query($koneksi, $query_count);
$count = mysqli_fetch_assoc($result_count);

$confirmed_count = (int) ($count['confirmed'] ?? 0);
$processing_count = (int) ($count['processing'] ?? 0);
$ready_count = (int) ($count['ready'] ?? 0);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Pesanan Dapur - Sousrica</title>

    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/dapur_pesanan.css">
</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <main class="container">


        <!-- =========================================================
             HEADER
        ========================================================== -->

        <div class="page-header">

            <h1>Pesanan Dapur</h1>

            <p>
                Kelola pesanan yang telah dikonfirmasi oleh kasir.
            </p>

        </div>


        <!-- =========================================================
             SUMMARY
        ========================================================== -->

        <div class="summary">

            <div class="summary-card confirmed">

                <div class="label">
                    Menunggu Diproses
                </div>

                <div class="number">
                    <?= $confirmed_count; ?>
                </div>

            </div>


            <div class="summary-card processing">

                <div class="label">
                    Sedang Diproses
                </div>

                <div class="number">
                    <?= $processing_count; ?>
                </div>

            </div>


            <div class="summary-card ready">

                <div class="label">
                    Siap Disajikan
                </div>

                <div class="number">
                    <?= $ready_count; ?>
                </div>

            </div>

        </div>


        <!-- =========================================================
             ORDER LIST
        ========================================================== -->

        <div class="order-list">

            <?php if ($result_orders && mysqli_num_rows($result_orders) > 0): ?>

                <?php while ($order = mysqli_fetch_assoc($result_orders)): ?>

                    <?php

                    $order_id = (int) $order['id'];

                    $details = getOrderDetails(
                        $koneksi,
                        $order_id
                    );

                    $orderMeta = getKitchenOrderMeta(
                        $order['table_number'] ?? '',
                        $order['notes'] ?? ''
                    );

                    $displayOrderNote = filterDisplayOrderNote(
                        $order['notes'] ?? ''
                    );

                    ?>

                    <div class="order-card">


                        <!-- HEADER PESANAN -->

                        <div class="order-top">

                            <div class="order-info">

                                <h2>
                                    <?= htmlspecialchars(
                                        $order['order_code']
                                    ); ?>
                                </h2>

                                <p>
                                    Waktu:
                                    <?= date(
                                        'd/m/Y H:i',
                                        strtotime(
                                            $order['order_date']
                                        )
                                    ); ?>
                                </p>

                                <span class="table-number order-type-<?= htmlspecialchars($orderMeta['type']); ?>">
                                    <?= htmlspecialchars(
                                        $orderMeta['badge_text']
                                    ); ?>
                                </span>

                            </div>


                            <div>

                                <?php if ($order['status'] === 'confirmed'): ?>

                                    <span class="status status-confirmed">
                                        Dikonfirmasi
                                    </span>

                                <?php elseif ($order['status'] === 'processing'): ?>

                                    <span class="status status-processing">
                                        Sedang Diproses
                                    </span>

                                <?php endif; ?>

                            </div>

                        </div>


                        <!-- DETAIL -->

                        <div class="order-detail">

                            <div class="order-detail-title">
                                Pesanan
                            </div>


                            <?php foreach ($details as $detail): ?>

                                <?php
                                $displayItemNote = filterDisplayItemNote(
                                    $detail['notes'] ?? ''
                                );
                                ?>

                                <div class="menu-item">

                                    <span class="menu-name">

                                        <?= htmlspecialchars(
                                            $detail['menu_name']
                                        ); ?>

                                        <span class="menu-qty">
                                            ×
                                            <?= (int) $detail['quantity']; ?>
                                        </span>

                                    </span>


                                    <?php if ($displayItemNote !== ''): ?>

                                        <div class="item-note">

                                            Catatan:
                                            <?= htmlspecialchars(
                                                $displayItemNote
                                            ); ?>

                                        </div>

                                    <?php endif; ?>

                                </div>

                            <?php endforeach; ?>

                        </div>


                        <!-- CATATAN PESANAN -->

                        <?php if ($displayOrderNote !== ''): ?>

                            <div class="order-note">

                                <strong>
                                    Catatan Pesanan:
                                </strong>

                                <br>

                                <?= nl2br(
                                    htmlspecialchars(
                                        $displayOrderNote
                                    )
                                ); ?>

                            </div>

                        <?php endif; ?>


                        <!-- ACTION -->

                        <?php if ($order['status'] === 'confirmed'): ?>

                            <div class="order-action">

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="order_id"
                                        value="<?= $order_id; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="aksi"
                                        value="proses"
                                    >

                                    <button
                                        type="submit"
                                        class="btn-process"
                                    >
                                        Mulai Diproses
                                    </button>

                                </form>

                            </div>

                        <?php elseif ($order['status'] === 'processing'): ?>

                            <div class="order-action">

                                <form method="POST">

                                    <input
                                        type="hidden"
                                        name="order_id"
                                        value="<?= $order_id; ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="aksi"
                                        value="siap"
                                    >

                                    <button
                                        type="submit"
                                        class="btn-ready"
                                    >
                                        Pesanan Siap
                                    </button>

                                </form>

                            </div>

                        <?php endif; ?>

                    </div>

                <?php endwhile; ?>

            <?php else: ?>

                <div class="empty">

                    <div class="empty-icon">
                        👨‍🍳
                    </div>

                    <h3>
                        Tidak Ada Pesanan
                    </h3>

                    <p>
                        Pesanan yang telah dikonfirmasi oleh kasir
                        akan muncul di halaman ini.
                    </p>

                </div>

            <?php endif; ?>

        </div>

    </main>

    <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/session_heartbeat.js"></script>

</body>

</html>