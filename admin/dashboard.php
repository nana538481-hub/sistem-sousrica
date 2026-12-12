<?php
// Batas waktu sesi: 30 menit tanpa aktivitas.
$batas_waktu_inaktif = 30 * 60;

if (session_status() === PHP_SESSION_NONE) {
    // Cookie berlaku selama sesi browser.
    // Batas tidak aktif dikendalikan melalui timestamp di server.
    ini_set("session.gc_maxlifetime", (string)$batas_waktu_inaktif);

    $parameter_cookie = session_get_cookie_params();

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => $parameter_cookie["path"] ?: "/",
        "domain" => $parameter_cookie["domain"],
        "secure" => (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off"),
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

// Pastikan hanya admin yang sudah login yang bisa mengakses.
if (!isset($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

// Periksa batas waktu tidak aktif di sisi server.
$waktu_sekarang = time();

if (
    isset($_SESSION["last_activity"]) &&
    ($waktu_sekarang - (int)$_SESSION["last_activity"]) > $batas_waktu_inaktif
) {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $parameter_cookie = session_get_cookie_params();

        setcookie(session_name(), "", [
            "expires" => $waktu_sekarang - 42000,
            "path" => $parameter_cookie["path"] ?: "/",
            "domain" => $parameter_cookie["domain"],
            "secure" => $parameter_cookie["secure"],
            "httponly" => $parameter_cookie["httponly"],
            "samesite" => "Lax"
        ]);
    }

    session_destroy();

    if (isset($_GET["heartbeat"])) {
        http_response_code(401);
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode(["status" => "expired"]);
        exit;
    }

    header("Location: ../login.php?timeout=1");
    exit;
}

// Catat waktu aktivitas untuk setiap permintaan yang lolos pemeriksaan.
$_SESSION["last_activity"] = $waktu_sekarang;

// Endpoint heartbeat pada file yang sama.
if (isset($_GET["heartbeat"])) {
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(["status" => "active"]);
    exit;
}

require_once "../config/koneksi.php";

$tanggal_hari_ini = date('Y-m-d');
$namaAdmin = $_SESSION["nama"] ?? "Admin";

// 1. Ambil Total Pesanan Hari Ini (dari tabel orders)
$total_pesanan_hari_ini = 0;
$q_pesanan = mysqli_query($koneksi, "SELECT COUNT(*) AS total FROM orders WHERE DATE(order_date) = '$tanggal_hari_ini' AND status != 'cancelled'");
if ($q_pesanan && ($d_pesanan = mysqli_fetch_assoc($q_pesanan))) {
    $total_pesanan_hari_ini = (int)($d_pesanan['total'] ?? 0);
}

// 2. Ambil Total Pendapatan Hari Ini (dari tabel transactions dengan status paid)
$pendapatan_hari_ini = 0;
$q_pendapatan = mysqli_query($koneksi, "SELECT COALESCE(SUM(total), 0) AS total_rp FROM transactions WHERE DATE(transaction_date) = '$tanggal_hari_ini' AND status = 'paid'");
if ($q_pendapatan && ($d_pendapatan = mysqli_fetch_assoc($q_pendapatan))) {
    $pendapatan_hari_ini = (float)($d_pendapatan['total_rp'] ?? 0);
}

// 3. Ambil Total Pengeluaran Hari Ini (dari tabel daily_expenses)
$pengeluaran_hari_ini = 0;
$q_pengeluaran = mysqli_query($koneksi, "SELECT COALESCE(SUM(jumlah), 0) AS total_keluar FROM daily_expenses WHERE tanggal = '$tanggal_hari_ini'");
if ($q_pengeluaran && ($d_pengeluaran = mysqli_fetch_assoc($q_pengeluaran))) {
    $pengeluaran_hari_ini = (float)($d_pengeluaran['total_keluar'] ?? 0);
}

// 4. Ambil Jumlah Total Item Inventori (dari tabel inventory_items)
$total_stok_item = 0;
$q_stok = mysqli_query($koneksi, "SELECT COUNT(*) AS total_stok FROM inventory_items");
if ($q_stok && ($d_stok = mysqli_fetch_assoc($q_stok))) {
    $total_stok_item = (int)($d_stok['total_stok'] ?? 0);
}

// 5. Ambil 5 Pesanan Terbaru untuk Ditampilkan di Tabel Dashboard
$recent_orders = [];
$q_recent = mysqli_query($koneksi, "SELECT id, order_code, order_type, table_number, order_date, status, payment_status FROM orders ORDER BY order_date DESC, id DESC LIMIT 5");
if ($q_recent) {
    while ($row = mysqli_fetch_assoc($q_recent)) {
        $recent_orders[] = $row;
    }
}

/* 6. Grafik pendapatan 7 hari terakhir (transaksi paid saja) */
$tanggal_mulai_grafik = date('Y-m-d', strtotime('-6 days'));
$grafik_pendapatan = [];
for ($i = 0; $i < 7; $i++) {
    $tgl = date('Y-m-d', strtotime($tanggal_mulai_grafik . " +{$i} days"));
    $grafik_pendapatan[$tgl] = 0;
}

$q_grafik = mysqli_query($koneksi, "
    SELECT DATE(transaction_date) AS tanggal, COALESCE(SUM(total), 0) AS nominal
    FROM transactions
    WHERE transaction_date >= '{$tanggal_mulai_grafik} 00:00:00'
      AND transaction_date < DATE_ADD(CURDATE(), INTERVAL 1 DAY)
      AND status = 'paid'
    GROUP BY DATE(transaction_date)
");

if ($q_grafik) {
    while ($row = mysqli_fetch_assoc($q_grafik)) {
        if (isset($grafik_pendapatan[$row['tanggal']])) {
            $grafik_pendapatan[$row['tanggal']] = (float)$row['nominal'];
        }
    }
}

$label_grafik = [];
$data_grafik = [];
foreach ($grafik_pendapatan as $tgl => $nominal) {
    $label_grafik[] = date('d/m', strtotime($tgl));
    $data_grafik[] = $nominal;
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard Admin - Restoran Sousrica</title>

    <!-- Chart.js untuk Grafik Interaktif -->
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <!-- Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    <!-- Stylesheet Sidebar & Dashboard Admin -->
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_dashboard.css">
</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <main class="main-content">

        <div class="topbar">
            <div class="topbar-left">
                <h1>Dashboard Admin</h1>
                <p>
                    Selamat datang kembali,
                    <strong><?= htmlspecialchars((string)$namaAdmin) ?></strong>.
                </p>
            </div>

            <div class="topbar-date">
                <span class="date-label">Hari ini</span>
                <span id="current-date">-</span>
            </div>
        </div>

        <!-- BANNER -->
        <div class="restaurant-banner">
            <div class="restaurant-banner-content">
                <h2>Selamat Datang di Sousrica</h2>
                <p>Sistem Informasi Manajemen Operasional Restoran Terpusat</p>
            </div>
        </div>

        <!-- STATISTIK KARTU UTAMA -->
        <div class="dashboard-grid">

            <!-- PESANAN HARI INI -->
            <div class="card">
                <div class="card-top">
                    <div>
                        <div class="card-title">Pesanan Hari Ini</div>
                        <div class="card-value"><?= number_format($total_pesanan_hari_ini, 0, ',', '.') ?></div>
                    </div>

                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><rect x="5" y="3" width="14" height="18" rx="2"></rect><path d="M8 7h8"></path><path d="M8 11h8"></path><path d="M8 15h5"></path></svg>
                    </div>
                </div>

                <div class="card-description">Total pesanan aktif tercatat hari ini.</div>
            </div>

            <!-- PENDAPATAN HARI INI -->
            <div class="card">
                <div class="card-top">
                    <div>
                        <div class="card-title">Pendapatan Hari Ini</div>
                        <div class="card-value">Rp<?= number_format($pendapatan_hari_ini, 0, ',', '.') ?></div>
                    </div>

                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><rect x="3" y="6" width="18" height="14" rx="2"></rect><path d="M3 10h18"></path><path d="M16 15h2"></path></svg>
                    </div>
                </div>

                <div class="card-description">Total pemasukan transaksi paid hari ini.</div>
            </div>

            <!-- PENGELUARAN HARI INI -->
            <div class="card">
                <div class="card-top">
                    <div>
                        <div class="card-title">Pengeluaran Hari Ini</div>
                        <div class="card-value">Rp<?= number_format($pengeluaran_hari_ini, 0, ',', '.') ?></div>
                    </div>

                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><path d="M4 7h16"></path><path d="M6 7l1-3h10l1 3"></path><path d="M5 7v13h14V7"></path><path d="M9 11v5"></path><path d="M15 11v5"></path></svg>
                    </div>
                </div>

                <div class="card-description">Total pengeluaran operasional hari ini.</div>
            </div>

            <!-- ITEM INVENTORI -->
            <div class="card">
                <div class="card-top">
                    <div>
                        <div class="card-title">Item Inventori</div>
                        <div class="card-value"><?= number_format($total_stok_item, 0, ',', '.') ?></div>
                    </div>

                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><path d="M3 7l9-4 9 4-9 4-9-4z"></path><path d="M3 7v10l9 4 9-4V7"></path><path d="M12 11v10"></path></svg>
                    </div>
                </div>

                <div class="card-description">Jumlah total item barang terdaftar.</div>
            </div>

        </div>

        <!-- LAYOUT UTAMA: TABEL PESANAN & GRAFIK STATISTIK -->
        <div class="dashboard-content-grid">

            <!-- TABEL AKTIVITAS PESANAN TERBARU -->
            <section class="card-section">
                <h3>Aktivitas Pesanan Terbaru</h3>

                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Kode Pesanan</th>
                                <th>Tipe Pesanan</th>
                                <th>No. Meja</th>
                                <th>Waktu Pesan</th>
                                <th>Status Pesanan</th>
                                <th>Pembayaran</th>
                            </tr>
                        </thead>

                        <tbody>
                            <?php if (empty($recent_orders)): ?>
                                <tr>
                                    <td colspan="6" class="empty-table-cell">
                                        Belum ada data pesanan tercatat di database.
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($recent_orders as $ord): ?>
                                    <?php
                                    $orderType = (string)($ord["order_type"] ?? "");
                                    $statusLabel = [
                                        'pending' => 'Menunggu',
                                        'confirmed' => 'Dikonfirmasi',
                                        'processing' => 'Diproses',
                                        'ready' => 'Siap',
                                        'served' => 'Disajikan',
                                        'cancelled' => 'Dibatalkan'
                                    ];
                                    $statusClass = [
                                        'pending' => 'badge-pending',
                                        'confirmed' => 'badge-confirmed',
                                        'processing' => 'badge-processing',
                                        'ready' => 'badge-ready',
                                        'served' => 'badge-served',
                                        'cancelled' => 'badge-cancelled'
                                    ];
                                    $st = (string)($ord["status"] ?? "pending");
                                    $isPaid = (($ord["payment_status"] ?? '') === 'paid');
                                    ?>
                                    <tr>
                                        <td>
                                            <code><strong><?= htmlspecialchars((string)($ord["order_code"] ?? "")) ?></strong></code>
                                        </td>

                                        <td>
                                            <span class="badge <?= ($orderType === 'dine_in') ? 'badge-dine' : 'badge-take' ?>">
                                                <?= htmlspecialchars(strtoupper(str_replace('_', ' ', $orderType))) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <?= !empty($ord["table_number"]) ? "Meja " . htmlspecialchars((string)$ord["table_number"]) : "-" ?>
                                        </td>

                                        <td>
                                            <?= htmlspecialchars((string)($ord["order_date"] ?? "")) ?>
                                        </td>

                                        <td>
                                            <span class="badge <?= $statusClass[$st] ?? 'badge-pending' ?>">
                                                <?= htmlspecialchars($statusLabel[$st] ?? ucfirst($st)) ?>
                                            </span>
                                        </td>

                                        <td>
                                            <span class="badge <?= $isPaid ? 'badge-served' : 'badge-pending' ?>">
                                                <?= $isPaid ? 'Lunas' : 'Belum Dibayar' ?>
                                            </span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <!-- GRAFIK VISUAL INTERAKTIF -->
            <section class="card-section">
                <h3>Tren Pendapatan 7 Hari</h3>

                <div class="chart-container">
                    <canvas
                        id="sousricaAdminChart"
                        data-labels="<?= htmlspecialchars(json_encode($label_grafik), ENT_QUOTES, 'UTF-8') ?>"
                        data-values="<?= htmlspecialchars(json_encode($data_grafik), ENT_QUOTES, 'UTF-8') ?>"
                    ></canvas>
                </div>
            </section>

        </div>

    </main>

    <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/admin_dashboard.js"></script>

</body>
</html>
