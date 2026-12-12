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
| PROSES PERUBAHAN STATUS PESANAN
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $order_id = isset($_POST['order_id']) ? (int) $_POST['order_id'] : 0;
    $aksi = isset($_POST['aksi']) ? $_POST['aksi'] : '';

    if ($order_id > 0) {

        if ($aksi === 'konfirmasi') {

            $query_update = "UPDATE orders 
                             SET status = 'confirmed' 
                             WHERE id = ? 
                             AND status = 'pending'";

            $stmt = mysqli_prepare($koneksi, $query_update);

            if ($stmt) {

                mysqli_stmt_bind_param(
                    $stmt,
                    "i",
                    $order_id
                );

                mysqli_stmt_execute($stmt);

                mysqli_stmt_close($stmt);
            }

        } elseif ($aksi === 'batalkan') {

            $query_update = "UPDATE orders 
                             SET status = 'cancelled' 
                             WHERE id = ? 
                             AND status = 'pending'";

            $stmt = mysqli_prepare($koneksi, $query_update);

            if ($stmt) {

                mysqli_stmt_bind_param(
                    $stmt,
                    "i",
                    $order_id
                );

                mysqli_stmt_execute($stmt);

                mysqli_stmt_close($stmt);
            }
        }
    }

    header("Location: pesanan.php");
    exit;
}


/*
|--------------------------------------------------------------------------
| FUNGSI MENGAMBIL DETAIL PESANAN
|--------------------------------------------------------------------------
*/

function getOrderDetails($koneksi, $order_id)
{
    $query = "
        SELECT 
            menu_name,
            quantity,
            price,
            subtotal,
            notes
        FROM order_details
        WHERE order_id = ?
        ORDER BY id ASC
    ";

    $stmt = mysqli_prepare(
        $koneksi,
        $query
    );

    mysqli_stmt_bind_param(
        $stmt,
        "i",
        $order_id
    );

    mysqli_stmt_execute($stmt);

    $result = mysqli_stmt_get_result($stmt);

    $details = [];

    while ($row = mysqli_fetch_assoc($result)) {

        $details[] = $row;
    }

    mysqli_stmt_close($stmt);

    return $details;
}


/*
|--------------------------------------------------------------------------
| HELPER PEMETAAN LABEL STATUS SESI MEJA
|--------------------------------------------------------------------------
*/

function getSessionStatusLabel($session_status)
{
    $normalized = strtolower(trim((string) ($session_status ?? '')));

    if ($normalized === 'open') {
        return 'Aktif';
    }

    if ($normalized === 'closed') {
        return 'Selesai';
    }

    if ($normalized === 'paid') {
        return 'Lunas';
    }

    return 'Tidak Ada';
}


/*
|--------------------------------------------------------------------------
| FUNGSI AMBIL DATA RINGKASAN & DAFTAR PESANAN
|--------------------------------------------------------------------------
*/

function buildOrdersState($koneksi)
{
    $query_orders = "
        SELECT 
            o.id,
            o.session_id,
            o.order_code,
            o.table_number,
            o.order_date,
            o.status,
            o.payment_status,
            o.notes,

            ts.status AS session_status,
            ts.opened_at AS session_opened_at,
            ts.closed_at AS session_closed_at

        FROM orders o

        LEFT JOIN table_sessions ts
            ON ts.id = o.session_id

        ORDER BY 
            CASE 
                WHEN o.status = 'pending' THEN 1
                WHEN o.status = 'confirmed' THEN 2
                WHEN o.status = 'processing' THEN 3
                WHEN o.status = 'ready' THEN 4
                WHEN o.status = 'served' THEN 5
                WHEN o.status = 'cancelled' THEN 6
                ELSE 7
            END,
            o.order_date DESC,
            o.id DESC
    ";

    $result_orders = mysqli_query(
        $koneksi,
        $query_orders
    );

    $query_count = "
        SELECT 
            SUM(status = 'pending') AS pending,
            SUM(status = 'confirmed') AS confirmed,
            SUM(status = 'processing') AS processing,
            SUM(status = 'ready') AS ready,
            SUM(status = 'served') AS served,
            SUM(status = 'cancelled') AS cancelled
        FROM orders
    ";

    $result_count = mysqli_query(
        $koneksi,
        $query_count
    );

    $count = $result_count ? mysqli_fetch_assoc($result_count) : [];

    $pending_count    = (int) ($count['pending'] ?? 0);
    $confirmed_count  = (int) ($count['confirmed'] ?? 0);
    $processing_count = (int) ($count['processing'] ?? 0);
    $ready_count      = (int) ($count['ready'] ?? 0);
    $served_count     = (int) ($count['served'] ?? 0);
    $cancelled_count  = (int) ($count['cancelled'] ?? 0);

    $total_semua_pesanan = $pending_count + $confirmed_count + $processing_count + $ready_count + $served_count + $cancelled_count;

    $orders = [];
    if ($result_orders) {
        while ($row = mysqli_fetch_assoc($result_orders)) {
            $order_id = (int) $row['id'];
            $details = getOrderDetails($koneksi, $order_id);
            $total_harga = 0;
            foreach ($details as $d_item) {
                $total_harga += (float) ($d_item['subtotal'] ?? 0);
            }
            $row['details'] = $details;
            $row['total_harga'] = $total_harga;
            $orders[] = $row;
        }
    }

    return [
        'counts' => [
            'all'        => $total_semua_pesanan,
            'pending'    => $pending_count,
            'confirmed'  => $confirmed_count,
            'processing' => $processing_count,
            'ready'      => $ready_count,
            'served'     => $served_count,
            'cancelled'  => $cancelled_count,
        ],
        'orders' => $orders
    ];
}

function renderOrdersCardsHtml($orders)
{
    if (empty($orders)) {
        return '
            <div class="empty">
                <div class="empty-icon">🛒</div>
                <h3>Belum Ada Pesanan</h3>
                <p>Pesanan pelanggan yang dikirim melalui sistem akan muncul di halaman ini.</p>
            </div>
        ';
    }

    $status_label = [
        'pending'    => 'Menunggu',
        'confirmed'  => 'Dikonfirmasi',
        'processing' => 'Diproses',
        'ready'      => 'Siap',
        'served'     => 'Selesai',
        'cancelled'  => 'Dibatalkan'
    ];

    ob_start();

    foreach ($orders as $order):
        $order_id            = (int) $order['id'];
        $order_code_str      = (string) ($order['order_code'] ?? '');
        $table_num_str       = (string) ($order['table_number'] ?? '');
        $details             = $order['details'] ?? [];
        $total_harga_pesanan = (float) ($order['total_harga'] ?? 0);
        $total_formatted     = 'Rp ' . number_format($total_harga_pesanan, 0, ',', '.');
        $status              = (string) ($order['status'] ?? '');
        $label_status        = $status_label[$status] ?? ucfirst($status);
        $status_class        = 'status-' . preg_replace('/[^a-zA-Z0-9_-]/', '', $status);
        $session_label       = getSessionStatusLabel($order['session_status'] ?? null);
        $formatted_time      = !empty($order['order_date'])
            ? date('d/m/Y H:i', strtotime($order['order_date']))
            : '-';
        ?>
        <div class="order-card" data-status="<?= htmlspecialchars($status, ENT_QUOTES, 'UTF-8'); ?>">

            <div class="order-top">
                <div class="order-info">
                    <h2>
                        <?= htmlspecialchars($order_code_str, ENT_QUOTES, 'UTF-8'); ?>
                    </h2>

                    <div class="order-time">
                        Waktu: <?= htmlspecialchars($formatted_time, ENT_QUOTES, 'UTF-8'); ?>
                    </div>

                    <div class="badge-group">
                        <span class="table-number">
                            Meja <?= htmlspecialchars($table_num_str, ENT_QUOTES, 'UTF-8'); ?>
                        </span>

                        <?php if (!empty($order['session_id'])): ?>
                            <span class="session-number">
                                Session #<?= (int) $order['session_id']; ?> • <?= htmlspecialchars($session_label, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <div>
                    <span class="status <?= htmlspecialchars($status_class, ENT_QUOTES, 'UTF-8'); ?>">
                        <?= htmlspecialchars($label_status, ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                </div>
            </div>

            <div class="order-detail">
                <div class="order-detail-title">
                    Detail Pesanan
                </div>

                <?php if (!empty($details)): ?>
                    <?php foreach ($details as $detail): ?>
                        <div class="menu-item">
                            <div>
                                <span class="menu-name">
                                    <?= htmlspecialchars($detail['menu_name'], ENT_QUOTES, 'UTF-8'); ?>
                                </span>
                                <span class="menu-qty">
                                    × <?= (int) $detail['quantity']; ?>
                                </span>

                                <?php if (!empty($detail['notes'])): ?>
                                    <div class="item-note">
                                        Catatan: <?= htmlspecialchars($detail['notes'], ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <div class="menu-price">
                                Rp <?= number_format((float) $detail['subtotal'], 0, ',', '.'); ?>
                            </div>
                        </div>
                    <?php endforeach; ?>

                    <div class="order-subtotal-row">
                        <span>Total Pesanan</span>
                        <strong><?= htmlspecialchars($total_formatted, ENT_QUOTES, 'UTF-8'); ?></strong>
                    </div>
                <?php else: ?>
                    <p style="color:#999; font-size:13px;">
                        Tidak ada detail menu.
                    </p>
                <?php endif; ?>
            </div>

            <?php if (!empty($order['notes'])): ?>
                <div class="order-note">
                    <strong>Catatan Pesanan:</strong><br>
                    <?= nl2br(htmlspecialchars($order['notes'], ENT_QUOTES, 'UTF-8')); ?>
                </div>
            <?php endif; ?>

            <?php if ($status === 'pending'): ?>
                <div class="order-action">
                    <button
                        type="button"
                        class="btn-cancel"
                        onclick="bukaModalBatal(<?= $order_id; ?>, '<?= htmlspecialchars($order_code_str, ENT_QUOTES, 'UTF-8'); ?>', '<?= htmlspecialchars($table_num_str, ENT_QUOTES, 'UTF-8'); ?>', '<?= htmlspecialchars($total_formatted, ENT_QUOTES, 'UTF-8'); ?>')"
                    >
                        Batalkan
                    </button>

                    <form method="POST">
                        <input type="hidden" name="order_id" value="<?= $order_id; ?>">
                        <input type="hidden" name="aksi" value="konfirmasi">
                        <button type="submit" class="btn-confirm">
                            Konfirmasi Pesanan
                        </button>
                    </form>
                </div>
            <?php endif; ?>

        </div>
        <?php
    endforeach;

    return ob_get_clean();
}

/*
|--------------------------------------------------------------------------
| ENDPOINT POLLING REAL-TIME (GET ?ajax=1)
|--------------------------------------------------------------------------
*/
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['ajax']) && $_GET['ajax'] === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, no-cache, must-revalidate');

    $state = buildOrdersState($koneksi);
    echo json_encode([
        'success' => true,
        'counts'  => $state['counts'],
        'html'    => renderOrdersCardsHtml($state['orders'])
    ]);
    exit;
}

$initial_state        = buildOrdersState($koneksi);
$counts               = $initial_state['counts'];
$pending_count        = $counts['pending'];
$confirmed_count      = $counts['confirmed'];
$processing_count     = $counts['processing'];
$ready_count          = $counts['ready'];
$served_count         = $counts['served'];
$cancelled_count      = $counts['cancelled'];
$total_semua_pesanan  = $counts['all'];
$initial_cards_html   = renderOrdersCardsHtml($initial_state['orders']);
?>
<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Pengelolaan Pesanan - Sousrica</title>


        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/kasir_pesanan.css">

</head>


<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>


<div class="container">


    <!-- HEADER -->

    <div class="page-header">

        <div class="page-title">

            <h1>
                Pengelolaan Pesanan
            </h1>

            <p>
                Kelola pesanan pelanggan yang masuk melalui sistem secara real-time.
            </p>

        </div>

        <div class="header-badge">
            Total Pesanan Tercatat: <strong id="totalPesananBadge"><?= $total_semua_pesanan; ?></strong>
        </div>

    </div>


    <!-- RINGKASAN STATUS -->

    <div class="summary" id="summaryCards">


        <div class="summary-card pending" data-status-card="pending" onclick="filterOrders('pending')" title="Klik untuk filter Menunggu Konfirmasi">

            <div class="summary-top">
                <div class="label">
                    Menunggu Konfirmasi
                </div>
                <div class="summary-icon">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><polyline points="12 7 12 12 15 14"></polyline></svg>
                </div>
            </div>

            <div class="number" id="countPending">
                <?= $pending_count; ?>
            </div>

        </div>


        <div class="summary-card confirmed" data-status-card="confirmed" onclick="filterOrders('confirmed')" title="Klik untuk filter Dikonfirmasi">

            <div class="summary-top">
                <div class="label">
                    Dikonfirmasi
                </div>
                <div class="summary-icon">
                    <svg viewBox="0 0 24 24"><path d="M9 11l3 3L22 4"></path><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path></svg>
                </div>
            </div>

            <div class="number" id="countConfirmed">
                <?= $confirmed_count; ?>
            </div>

        </div>


        <div class="summary-card processing" data-status-card="processing" onclick="filterOrders('processing')" title="Klik untuk filter Diproses">

            <div class="summary-top">
                <div class="label">
                    Diproses
                </div>
                <div class="summary-icon">
                    <svg viewBox="0 0 24 24"><path d="M12 2v4"></path><path d="M12 18v4"></path><path d="M4.93 4.93l2.83 2.83"></path><path d="M16.24 16.24l2.83 2.83"></path><path d="M2 12h4"></path><path d="M18 12h4"></path></svg>
                </div>
            </div>

            <div class="number" id="countProcessing">
                <?= $processing_count; ?>
            </div>

        </div>


        <div class="summary-card ready" data-status-card="ready" onclick="filterOrders('ready')" title="Klik untuk filter Siap">

            <div class="summary-top">
                <div class="label">
                    Siap
                </div>
                <div class="summary-icon">
                    <svg viewBox="0 0 24 24"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                </div>
            </div>

            <div class="number" id="countReady">
                <?= $ready_count; ?>
            </div>

        </div>


        <div class="summary-card served" data-status-card="served" onclick="filterOrders('served')" title="Klik untuk filter Selesai">

            <div class="summary-top">
                <div class="label">
                    Selesai
                </div>
                <div class="summary-icon">
                    <svg viewBox="0 0 24 24"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
                </div>
            </div>

            <div class="number" id="countServed">
                <?= $served_count; ?>
            </div>

        </div>


        <div class="summary-card cancelled" data-status-card="cancelled" onclick="filterOrders('cancelled')" title="Klik untuk filter Dibatalkan">

            <div class="summary-top">
                <div class="label">
                    Dibatalkan
                </div>
                <div class="summary-icon">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><line x1="15" y1="9" x2="9" y2="15"></line><line x1="9" y1="9" x2="15" y2="15"></line></svg>
                </div>
            </div>

            <div class="number" id="countCancelled">
                <?= $cancelled_count; ?>
            </div>

        </div>


    </div>


    <!-- FILTER TABS CEPAT -->
    <div class="filter-bar">
        <div class="filter-tabs" id="filterTabs">
            <button type="button" class="filter-tab active" data-filter="all" onclick="filterOrders('all')">Semua (<?= $total_semua_pesanan; ?>)</button>
            <button type="button" class="filter-tab" data-filter="pending" onclick="filterOrders('pending')">Menunggu (<?= $pending_count; ?>)</button>
            <button type="button" class="filter-tab" data-filter="confirmed" onclick="filterOrders('confirmed')">Dikonfirmasi (<?= $confirmed_count; ?>)</button>
            <button type="button" class="filter-tab" data-filter="processing" onclick="filterOrders('processing')">Diproses (<?= $processing_count; ?>)</button>
            <button type="button" class="filter-tab" data-filter="ready" onclick="filterOrders('ready')">Siap (<?= $ready_count; ?>)</button>
            <button type="button" class="filter-tab" data-filter="served" onclick="filterOrders('served')">Selesai (<?= $served_count; ?>)</button>
            <button type="button" class="filter-tab" data-filter="cancelled" onclick="filterOrders('cancelled')">Dibatalkan (<?= $cancelled_count; ?>)</button>
        </div>
        <div class="filter-hint">Klik kartu status di atas untuk menyaring pesanan • Pembaruan otomatis tiap 5 detik</div>
    </div>


    <!-- DAFTAR PESANAN -->

    <div class="order-list" id="orderList">
        <?= $initial_cards_html; ?>
    </div>


</div>


<!-- MODAL POPUP KONFIRMASI BATALKAN PESANAN -->
<div
    class="cancel-modal-backdrop"
    id="cancelModalBackdrop"
    role="dialog"
    aria-modal="true"
    aria-labelledby="cancelModalTitle"
>
    <div class="cancel-modal-card">
        <div class="cancel-modal-header">
            <div>
                <h3 id="cancelModalTitle">Konfirmasi Pembatalan</h3>
                <p>Pastikan pesanan yang akan dibatalkan sudah sesuai</p>
            </div>
        </div>

        <div class="cancel-modal-body">
            <div class="cancel-order-box">
                <div class="cancel-order-row">
                    <span>Kode Pesanan</span>
                    <strong id="cancelModalCode">-</strong>
                </div>
                <div class="cancel-order-row">
                    <span>Nomor Meja</span>
                    <strong id="cancelModalTable">-</strong>
                </div>
                <div class="cancel-order-row total-row">
                    <span>Total Pesanan</span>
                    <strong id="cancelModalTotal">Rp 0</strong>
                </div>
            </div>
        </div>

        <form method="POST" id="cancelOrderForm" class="cancel-modal-actions">
            <input type="hidden" name="order_id" id="cancelModalOrderId" value="">
            <input type="hidden" name="aksi" value="batalkan">

            <button
                type="button"
                class="btn-modal-keep"
                id="btnTutupModalBatal"
                onclick="tutupModalBatal()"
            >
                Kembali
            </button>

            <button
                type="submit"
                class="btn-modal-confirm-cancel"
                id="btnKonfirmasiBatalSubmit"
            >
                Ya, Batalkan
            </button>
        </form>
    </div>
</div>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/kasir_pesanan.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>

</body>

</html>
