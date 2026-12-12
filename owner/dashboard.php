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

/* =========================
   CEK LOGIN & ROLE OWNER
========================= */

if (
    !isset($_SESSION["id"]) ||
    empty($_SESSION["id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "owner"
) {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

/* =========================
   CEK SESSION TIMEOUT 30 MENIT TANPA AKTIVITAS
========================= */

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

$nama_owner = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Owner";
$hari_ini = date("Y-m-d");

function tableExists(mysqli $koneksi, string $table): bool {
    $safe = mysqli_real_escape_string($koneksi, $table);
    $res = mysqli_query($koneksi, "SHOW TABLES LIKE '$safe'");
    return ($res && mysqli_num_rows($res) > 0);
}

function getColumns(mysqli $koneksi, string $table): array {
    $cols = [];
    $res = mysqli_query($koneksi, "SHOW COLUMNS FROM `$table`");
    if ($res) {
        while ($c = mysqli_fetch_assoc($res)) {
            $cols[] = $c["Field"];
        }
    }
    return $cols;
}

/* =========================
   QUERY RINGKASAN KPI HARI INI
========================= */

$transaksi_hari_ini = 0;
$pendapatan_hari_ini = 0;
$pengeluaran_hari_ini = 0;
$total_bahan_terdaftar = 0;
$catatan_stok_terakhir_tgl = "-";
$jumlah_catatan_stok_terakhir = 0;

// 1. Transaksi & Pendapatan Kasir Hari Ini (paid)
if (tableExists($koneksi, "transactions")) {
    $trx_cols = getColumns($koneksi, "transactions");

    $col_total = "";
    foreach (["total", "total_amount", "grand_total", "total_harga", "total_bayar", "amount", "subtotal"] as $kandidat) {
        if (in_array($kandidat, $trx_cols, true)) {
            $col_total = $kandidat;
            break;
        }
    }

    $col_tgl = "";
    foreach (["transaction_date", "created_at", "paid_at", "tanggal", "updated_at"] as $kandidat_tgl) {
        if (in_array($kandidat_tgl, $trx_cols, true)) {
            $col_tgl = $kandidat_tgl;
            break;
        }
    }

    $where_status = in_array("status", $trx_cols, true) ? "status = 'paid'" : "1=1";
    $where_tgl = ($col_tgl !== "") ? "AND DATE(`$col_tgl`) = '$hari_ini'" : "";
    $select_sum = ($col_total !== "") ? "COALESCE(SUM(`$col_total`), 0)" : "0";

    $q_trx = mysqli_query($koneksi, "
        SELECT 
            COUNT(*) AS jml_trx,
            $select_sum AS total_bayar
        FROM `transactions`
        WHERE $where_status
          $where_tgl
    ");
    if ($q_trx && $row_trx = mysqli_fetch_assoc($q_trx)) {
        $transaksi_hari_ini = (int)$row_trx["jml_trx"];
        $pendapatan_hari_ini = (float)$row_trx["total_bayar"];
    }
}

// 2. Pengeluaran Hari Ini dari daily_expenses
if (tableExists($koneksi, "daily_expenses")) {
    $q_exp = mysqli_query($koneksi, "
        SELECT COALESCE(SUM(jumlah), 0) AS total_keluar
        FROM daily_expenses
        WHERE tanggal = '$hari_ini'
    ");
    if ($q_exp && $row_exp = mysqli_fetch_assoc($q_exp)) {
        $pengeluaran_hari_ini = (float)$row_exp["total_keluar"];
    }
}

// 3. Indikator Persediaan (sesuai pemetaan: inventory_items & inventory_daily_stocks)
if (tableExists($koneksi, "inventory_items")) {
    $q_items = mysqli_query($koneksi, "SELECT COUNT(*) AS jml_bahan FROM `inventory_items`");
    if ($q_items && $row_items = mysqli_fetch_assoc($q_items)) {
        $total_bahan_terdaftar = (int)$row_items["jml_bahan"];
    }
}

if (tableExists($koneksi, "inventory_daily_stocks")) {
    $q_last_stock = mysqli_query($koneksi, "SELECT MAX(stock_date) AS last_tgl FROM `inventory_daily_stocks`");
    if ($q_last_stock && $row_last = mysqli_fetch_assoc($q_last_stock)) {
        if (!empty($row_last["last_tgl"])) {
            $catatan_stok_terakhir_tgl = (string)$row_last["last_tgl"];
            $tgl_safe = mysqli_real_escape_string($koneksi, $catatan_stok_terakhir_tgl);
            $q_cnt_stock = mysqli_query($koneksi, "SELECT COUNT(*) AS jml_catatan FROM `inventory_daily_stocks` WHERE stock_date = '$tgl_safe'");
            if ($q_cnt_stock && $row_cnt = mysqli_fetch_assoc($q_cnt_stock)) {
                $jumlah_catatan_stok_terakhir = (int)$row_cnt["jml_catatan"];
            }
        }
    }
}

/* =========================
   QUERY TOP-N MENU TERLARIS
   (Berdasarkan transaction_details & transactions berstatus 'paid')
========================= */
$top_menus = [];
if (tableExists($koneksi, "transaction_details") && tableExists($koneksi, "transactions")) {
    $sql_top_menu = "
        SELECT 
            td.menu_name AS nama_menu,
            SUM(td.quantity) AS total_terjual,
            SUM(td.subtotal) AS total_pendapatan
        FROM transaction_details td
        JOIN transactions t ON td.transaction_id = t.id
        WHERE t.status = 'paid'
        GROUP BY td.menu_name
        ORDER BY total_terjual DESC
        LIMIT 5
    ";

    $result_top = mysqli_query($koneksi, $sql_top_menu);
    if ($result_top) {
        while ($row = mysqli_fetch_assoc($result_top)) {
            $top_menus[] = $row;
        }
    }
}

$max_terjual = 0;
$total_porsi_top = 0;
$total_omzet_top = 0;
if (!empty($top_menus)) {
    foreach ($top_menus as $item) {
        $qty = (int)$item['total_terjual'];
        if ($qty > $max_terjual) {
            $max_terjual = $qty;
        }
        $total_porsi_top += $qty;
        $total_omzet_top += (float)$item['total_pendapatan'];
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Dashboard Owner - Sousrica</title>

    <link rel="stylesheet" href="../assets/css/sidebar.css">
<link rel="stylesheet" href="../assets/css/owner_dashboard.css">

</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<main class="main">
<div class="container-inner">

    <div class="topbar">
        <div class="page-title">
            <h1>Dashboard Owner</h1>
            <p>
                Selamat datang kembali, <?= htmlspecialchars($nama_owner, ENT_QUOTES, 'UTF-8'); ?>
            </p>
        </div>

        <div class="date-box">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                <line x1="16" y1="2" x2="16" y2="6"></line>
                <line x1="8" y1="2" x2="8" y2="6"></line>
                <line x1="3" y1="10" x2="21" y2="10"></line>
            </svg>
            <span id="current-date"></span>
        </div>
    </div>

    <section class="banner">
        <div class="banner-content">
            <span class="banner-tag">Panel Eksekutif Owner</span>
            <h2>Selamat Datang di Sousrica</h2>
            <p>
                Pantau informasi operasional restoran melalui
                satu sistem yang terintegrasi.
            </p>
        </div>
    </section>

    <div class="section-head">
        <div>
            <h2 class="section-title">Ringkasan Operasional</h2>
            <p class="section-desc">Ikhtisar aktivitas transaksi, keuangan, dan persediaan</p>
        </div>
    </div>

    <div class="summary-grid">

        <div class="kpi-card kpi-trx">
            <div class="kpi-top">
                <div class="kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                        <path d="M6 2h9l4 4v16H6z"/>
                        <path d="M15 2v5h5"/>
                        <path d="M9 13h6"/>
                        <path d="M9 17h6"/>
                    </svg>
                </div>
                <span class="kpi-pill">Hari Ini</span>
            </div>

            <div class="kpi-body">
                <span>Transaksi Hari Ini</span>
                <strong><?= number_format($transaksi_hari_ini, 0, ',', '.'); ?></strong>
            </div>

            <div class="kpi-footer">
                <i class="kpi-dot"></i>
                Total pesanan selesai diproses
            </div>
        </div>

        <div class="kpi-card kpi-income">
            <div class="kpi-top">
                <div class="kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                        <rect x="3" y="5" width="18" height="14" rx="2"/>
                        <path d="M3 10h18"/>
                        <circle cx="12" cy="15" r="2"/>
                    </svg>
                </div>
                <span class="kpi-pill">Pemasukan</span>
            </div>

            <div class="kpi-body">
                <span>Pendapatan Hari Ini</span>
                <strong>Rp<?= number_format($pendapatan_hari_ini, 0, ',', '.'); ?></strong>
            </div>

            <div class="kpi-footer">
                <i class="kpi-dot"></i>
                Akumulasi pembayaran lunas
            </div>
        </div>

        <div class="kpi-card kpi-expense">
            <div class="kpi-top">
                <div class="kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                        <path d="M4 7h16"/>
                        <path d="M10 11v6"/>
                        <path d="M14 11v6"/>
                        <path d="M6 7l1 14h10l1-14"/>
                        <path d="M9 7V4h6v3"/>
                    </svg>
                </div>
                <span class="kpi-pill">Operasional</span>
            </div>

            <div class="kpi-body">
                <span>Pengeluaran Hari Ini</span>
                <strong>Rp<?= number_format($pengeluaran_hari_ini, 0, ',', '.'); ?></strong>
            </div>

            <div class="kpi-footer">
                <i class="kpi-dot"></i>
                Catatan belanja & biaya keluar
            </div>
        </div>

        <div class="kpi-card kpi-stock">
            <div class="kpi-top">
                <div class="kpi-icon">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9">
                        <path d="M4 7l8-4 8 4-8 4-8-4z"/>
                        <path d="M4 7v10l8 4 8-4V7"/>
                        <path d="M12 11v10"/>
                    </svg>
                </div>
                <span class="kpi-pill">Persediaan</span>
            </div>

            <div class="kpi-body">
                <span>Bahan Terdaftar</span>
                <strong><?= number_format($total_bahan_terdaftar, 0, ',', '.'); ?></strong>
            </div>

            <div class="kpi-footer">
                <i class="kpi-dot"></i>
                Stok harian terakhir: <?= htmlspecialchars($catatan_stok_terakhir_tgl, ENT_QUOTES, 'UTF-8'); ?> (<?= number_format($jumlah_catatan_stok_terakhir, 0, ',', '.'); ?> catatan)
            </div>
        </div>

    </div>

    <div class="top-menu-panel">
        <div class="top-panel-header">
            <div class="top-panel-title">
                <div class="trophy-badge">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"></path>
                        <path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"></path>
                        <path d="M4 22h16"></path>
                        <path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"></path>
                        <path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"></path>
                        <path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"></path>
                    </svg>
                </div>
                <div>
                    <h3>Top 5 Menu Makanan & Minuman Terlaris</h3>
                    <p>Peringkat berdasarkan jumlah porsi terjual pada transaksi berstatus lunas (paid)</p>
                </div>
            </div>

            <?php if (!empty($top_menus)): ?>
                <div class="top-panel-stats">
                    <div class="mini-stat">
                        Total Top 5: <strong><?= number_format($total_porsi_top, 0, ',', '.'); ?> porsi</strong>
                    </div>
                    <div class="mini-stat">
                        Kontribusi Omzet: <strong>Rp<?= number_format($total_omzet_top, 0, ',', '.'); ?></strong>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <?php if (empty($top_menus)): ?>
            <div class="empty-top">
                <div class="empty-top-icon">🍽️</div>
                <strong>Belum Ada Data Menu Terlaris</strong>
                Belum ada data transaksi yang lunas (paid) untuk menampilkan menu terlaris.
            </div>
        <?php else: ?>
            <div class="leaderboard-list">
                <?php $rank = 1; foreach ($top_menus as $menu): ?>
                    <?php
                        $terjual = (int)$menu['total_terjual'];
                        $persen = $max_terjual > 0 ? round(($terjual / $max_terjual) * 100) : 0;
                        $kontribusi = $total_porsi_top > 0 ? round(($terjual / $total_porsi_top) * 100, 1) : 0;
                        $rankClass = $rank <= 3 ? ' rank-' . $rank : '';
                        $firstClass = $rank === 1 ? ' is-first' : '';
                    ?>
                    <div class="leader-item<?= $firstClass; ?>">
                        <div class="rank-medal<?= $rankClass; ?>">
                            #<?= $rank; ?>
                        </div>

                        <div class="leader-menu-info">
                            <div class="leader-menu-name">
                                <span><?= htmlspecialchars($menu['nama_menu'], ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($rank === 1): ?>
                                    <span class="best-tag">★ Paling Laris</span>
                                <?php endif; ?>
                            </div>
                            <div class="leader-menu-sub">
                                Menyumbang <?= $kontribusi; ?>% dari total porsi Top 5
                            </div>
                        </div>

                        <div class="leader-bar-area">
                            <div class="leader-bar-top">
                                <span>Volume Penjualan</span>
                                <strong><?= number_format($terjual, 0, ',', '.'); ?> porsi</strong>
                            </div>
                            <div class="leader-track">
                                <div class="leader-fill" style="width: <?= $persen; ?>%;"></div>
                            </div>
                        </div>

                        <div class="leader-revenue">
                            <span>Total Pendapatan</span>
                            <strong>Rp<?= number_format($menu['total_pendapatan'], 0, ',', '.'); ?></strong>
                        </div>
                    </div>
                    <?php $rank++; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

</div>
</main>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/current_date.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>
</body>
</html>