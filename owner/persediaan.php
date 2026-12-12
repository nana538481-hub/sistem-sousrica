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

/* =========================================================
   PERSEDIAAN OWNER - SOUSRICA
   Mode baca saja: tidak ada proses INSERT, UPDATE, atau DELETE.
========================================================= */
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

/* =========================================================
   CEK SESSION TIMEOUT 30 MENIT TANPA AKTIVITAS
========================================================= */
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

function e($value): string
{
    return htmlspecialchars((string)($value ?? "-"), ENT_QUOTES, "UTF-8");
}

function angka($value): string
{
    $num = (float)($value ?? 0);
    if (floor($num) == $num) {
        return number_format($num, 0, ",", ".");
    }
    return number_format($num, 2, ",", ".");
}

function namaHariIndex($dayIndex): string
{
    $map = [
        1 => "Senin",
        2 => "Selasa",
        3 => "Rabu",
        4 => "Kamis",
        5 => "Jumat",
        6 => "Sabtu",
        7 => "Minggu",
    ];
    $idx = (int)$dayIndex;
    return $map[$idx] ?? ($idx > 0 ? "Hari ke-" . $idx : "-");
}

function tableExists(mysqli $koneksi, string $table): bool
{
    $stmt = mysqli_prepare(
        $koneksi,
        "SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ? LIMIT 1"
    );
    if (!$stmt) {
        return false;
    }
    mysqli_stmt_bind_param($stmt, "s", $table);
    mysqli_stmt_execute($stmt);
    $res = mysqli_stmt_get_result($stmt);
    $exists = ($res && mysqli_num_rows($res) > 0);
    mysqli_stmt_close($stmt);
    return $exists;
}

function getColumns(mysqli $koneksi, string $table): array
{
    $cols = [];
    if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
        return $cols;
    }
    $res = mysqli_query($koneksi, "SHOW COLUMNS FROM `$table`");
    if ($res) {
        while ($row = mysqli_fetch_assoc($res)) {
            $cols[] = $row["Field"];
        }
    }
    return $cols;
}

function pickCol(array $cols, array $candidates): string
{
    foreach ($candidates as $c) {
        if (in_array($c, $cols, true)) {
            return $c;
        }
    }
    return "";
}

$has_items = tableExists($koneksi, "inventory_items");
$has_daily = tableExists($koneksi, "inventory_daily_stocks");
$has_weekly = tableExists($koneksi, "inventory_weekly_stocks");

$keyword = trim($_GET["q"] ?? "");
$keyword_lower = mb_strtolower($keyword);

/* =========================================================
1. MASTER BAHAN TERDAFTAR (inventory_items)
========================================================= */
$master_items = [];
$total_jenis_bahan = 0;

if ($has_items) {
    $item_cols = getColumns($koneksi, "inventory_items");
    $col_item_cat = pickCol($item_cols, ["category", "kategori"]);
    $col_item_name = pickCol($item_cols, ["item_name", "nama_bahan", "nama"]);
    $col_item_unit = pickCol($item_cols, ["unit", "satuan"]);

    $order_item = $col_item_name !== "" ? "ORDER BY `$col_item_name` ASC" : "";
    $q_items = mysqli_query($koneksi, "SELECT * FROM `inventory_items` $order_item");
    if ($q_items) {
        while ($row = mysqli_fetch_assoc($q_items)) {
            $total_jenis_bahan++;
            $cat = $col_item_cat !== "" ? (string)($row[$col_item_cat] ?? "-") : "-";
            $name = $col_item_name !== "" ? (string)($row[$col_item_name] ?? "-") : "-";
            $unit = $col_item_unit !== "" ? (string)($row[$col_item_unit] ?? "-") : "-";

            if ($keyword_lower !== "") {
                $hay = mb_strtolower($cat . " " . $name . " " . $unit);
                if (mb_strpos($hay, $keyword_lower) === false) {
                    continue;
                }
            }

            $master_items[] = [
                "category" => $cat,
                "item_name" => $name,
                "unit" => $unit
            ];
        }
    }
}

/* =========================================================
2. STOK HARIAN (inventory_daily_stocks)
========================================================= */
$tanggal_terakhir_harian = "-";
$default_tgl_harian = date("Y-m-d");

$col_d_date = "";
$col_d_cat = "";
$col_d_name = "";
$col_d_pagi = "";
$col_d_malam = "";

if ($has_daily) {
    $daily_cols = getColumns($koneksi, "inventory_daily_stocks");
    $col_d_date = pickCol($daily_cols, ["stock_date", "tanggal"]);
    $col_d_cat = pickCol($daily_cols, ["category", "kategori"]);
    $col_d_name = pickCol($daily_cols, ["item_name", "nama_bahan"]);
    $col_d_pagi = pickCol($daily_cols, ["pagi", "stok_pagi"]);
    $col_d_malam = pickCol($daily_cols, ["malam", "stok_malam"]);

    if ($col_d_date !== "") {
        $q_last = mysqli_query($koneksi, "SELECT MAX(`$col_d_date`) AS last_date FROM `inventory_daily_stocks`");
        if ($q_last && ($r_last = mysqli_fetch_assoc($q_last)) && !empty($r_last["last_date"])) {
            $tanggal_terakhir_harian = (string)$r_last["last_date"];
            $default_tgl_harian = $tanggal_terakhir_harian;
        }
    }
}

$tanggal_harian = $_GET["tanggal"] ?? $default_tgl_harian;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal_harian)) {
    $tanggal_harian = $default_tgl_harian;
}

$daily_rows = [];
$jumlah_catatan_harian = 0;

if ($has_daily) {
    $order_d = "ORDER BY " . ($col_d_cat !== "" ? "`$col_d_cat` ASC, " : "") . "id ASC";

    if ($col_d_date !== "") {
        $stmt_d = mysqli_prepare(
            $koneksi,
            "SELECT * FROM `inventory_daily_stocks` WHERE `$col_d_date` = ? $order_d"
        );
        if ($stmt_d) {
            mysqli_stmt_bind_param($stmt_d, "s", $tanggal_harian);
            mysqli_stmt_execute($stmt_d);
            $q_daily = mysqli_stmt_get_result($stmt_d);
        } else {
            $q_daily = false;
        }
    } else {
        $q_daily = mysqli_query($koneksi, "SELECT * FROM `inventory_daily_stocks` $order_d");
    }

    if ($q_daily) {
        while ($row = mysqli_fetch_assoc($q_daily)) {
            $jumlah_catatan_harian++;
            $cat = $col_d_cat !== "" ? (string)($row[$col_d_cat] ?? "-") : "-";
            $name = $col_d_name !== "" ? (string)($row[$col_d_name] ?? "-") : "-";
            $pagi = $col_d_pagi !== "" ? (float)($row[$col_d_pagi] ?? 0) : 0;
            $malam = $col_d_malam !== "" ? (float)($row[$col_d_malam] ?? 0) : 0;

            if ($keyword_lower !== "") {
                $hay = mb_strtolower($cat . " " . $name);
                if (mb_strpos($hay, $keyword_lower) === false) {
                    continue;
                }
            }

            $daily_rows[] = [
                "category" => $cat,
                "item_name" => $name,
                "pagi" => $pagi,
                "malam" => $malam
            ];
        }
    }

    if (isset($stmt_d) && $stmt_d) {
        mysqli_stmt_close($stmt_d);
    }
}

/* =========================================================
3. REKAP STOK MINGGUAN (inventory_weekly_stocks)
========================================================= */
$weekly_periods = [];
$selected_week = trim((string)($_GET["minggu"] ?? ""));
$weekly_rows = [];
$jumlah_catatan_mingguan = 0;

if ($has_weekly) {
    $weekly_cols = getColumns($koneksi, "inventory_weekly_stocks");
    $col_w_start = pickCol($weekly_cols, ["week_start_date", "tanggal_awal", "tanggal"]);
    $col_w_day = pickCol($weekly_cols, ["day_index", "hari_ke", "hari"]);
    $col_w_cat = pickCol($weekly_cols, ["category", "kategori"]);
    $col_w_name = pickCol($weekly_cols, ["item_name", "nama_bahan", "nama_barang"]);
    $col_w_in = pickCol($weekly_cols, ["in_qty", "stok_masuk", "masuk"]);
    $col_w_out = pickCol($weekly_cols, ["out_qty", "stok_keluar", "keluar"]);
    $col_w_tot = pickCol($weekly_cols, ["total_qty", "total", "jumlah"]);

    if ($col_w_start !== "") {
        $q_weeks = mysqli_query(
            $koneksi,
            "SELECT DISTINCT `$col_w_start` AS wdate FROM `inventory_weekly_stocks` WHERE `$col_w_start` IS NOT NULL ORDER BY `$col_w_start` DESC"
        );
        if ($q_weeks) {
            while ($w = mysqli_fetch_assoc($q_weeks)) {
                if (!empty($w["wdate"])) {
                    $weekly_periods[] = (string)$w["wdate"];
                }
            }
        }
    }

    if ($selected_week === "" && !empty($weekly_periods)) {
        $selected_week = $weekly_periods[0];
    }

    $order_parts = [];
    if ($col_w_cat !== "") {
        $order_parts[] = "`$col_w_cat` ASC";
    }
    if ($col_w_name !== "") {
        $order_parts[] = "`$col_w_name` ASC";
    }
    if ($col_w_day !== "") {
        $order_parts[] = "`$col_w_day` ASC";
    }
    $order_parts[] = "id ASC";
    $order_w = "ORDER BY " . implode(", ", $order_parts);

    if ($col_w_start !== "" && $selected_week !== "") {
        $stmt_w = mysqli_prepare(
            $koneksi,
            "SELECT * FROM `inventory_weekly_stocks` WHERE `$col_w_start` = ? $order_w"
        );
        if ($stmt_w) {
            mysqli_stmt_bind_param($stmt_w, "s", $selected_week);
            mysqli_stmt_execute($stmt_w);
            $q_weekly = mysqli_stmt_get_result($stmt_w);
        } else {
            $q_weekly = false;
        }
    } else {
        $q_weekly = mysqli_query($koneksi, "SELECT * FROM `inventory_weekly_stocks` $order_w");
    }

    if ($q_weekly) {
        while ($row = mysqli_fetch_assoc($q_weekly)) {
            $jumlah_catatan_mingguan++;
            $day_raw = $col_w_day !== "" ? ($row[$col_w_day] ?? 0) : 0;
            $hari_label = namaHariIndex($day_raw);
            $cat = $col_w_cat !== "" ? (string)($row[$col_w_cat] ?? "-") : "-";
            $name = $col_w_name !== "" ? (string)($row[$col_w_name] ?? "-") : "-";
            $in_qty = $col_w_in !== "" ? (float)($row[$col_w_in] ?? 0) : 0;
            $out_qty = $col_w_out !== "" ? (float)($row[$col_w_out] ?? 0) : 0;
            $tot_qty = $col_w_tot !== "" && isset($row[$col_w_tot])
                ? (float)$row[$col_w_tot]
                : ($in_qty - $out_qty);

            if ($keyword_lower !== "") {
                $hay = mb_strtolower($hari_label . " " . $cat . " " . $name);
                if (mb_strpos($hay, $keyword_lower) === false) {
                    continue;
                }
            }

            $weekly_rows[] = [
                "week_start" => $col_w_start !== "" ? (string)($row[$col_w_start] ?? "-") : "-",
                "hari" => $hari_label,
                "category" => $cat,
                "item_name" => $name,
                "in_qty" => $in_qty,
                "out_qty" => $out_qty,
                "total_qty" => $tot_qty
            ];
        }
    }

    if (isset($stmt_w) && $stmt_w) {
        mysqli_stmt_close($stmt_w);
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Persediaan Owner - Sousrica</title>

<link rel="stylesheet" href="../assets/css/sidebar.css">
<link rel="stylesheet" href="../assets/css/owner_persediaan.css">
</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<main class="main">
<div class="container-inner">

    <div class="topbar">
        <div class="page-title">
            <h1>Pemantauan Persediaan</h1>
            <p>Pantau master bahan, catatan stok harian (pagi & malam), serta rekap stok mingguan Sousrica.</p>
        </div>

        <div class="date-box" id="current-date"></div>
    </div>

    <div class="readonly-note">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <rect x="4" y="10" width="16" height="11" rx="2"/>
            <path d="M8 10V7a4 4 0 1 1 8 0v3"/>
        </svg>
        Mode Owner: halaman ini bersifat baca saja (<em>read-only</em>) berdasarkan data pencatatan Admin pada <code>inventory_items</code>, <code>inventory_daily_stocks</code>, dan <code>inventory_weekly_stocks</code>.
    </div>

    <div class="summary-grid">
        <div class="summary-card total">
            <span>Total Bahan Terdaftar</span>
            <strong><?=number_format($total_jenis_bahan, 0, ",", ".")?></strong>
            <small>Jumlah jenis bahan pada master <code>inventory_items</code></small>
        </div>

        <div class="summary-card date-card">
            <span>Tanggal Pencatatan Terakhir</span>
            <strong><?=e($tanggal_terakhir_harian)?></strong>
            <small>Tanggal terbaru pada stok harian</small>
        </div>

        <div class="summary-card daily-card">
            <span>Total Catatan Stok Harian</span>
            <strong><?=number_format($jumlah_catatan_harian, 0, ",", ".")?></strong>
            <small>Tanggal dipilih: <?=e($tanggal_harian)?></small>
        </div>

        <div class="summary-card weekly-card">
            <span>Total Catatan Stok Mingguan</span>
            <strong><?=number_format($jumlah_catatan_mingguan, 0, ",", ".")?></strong>
            <small><?=$selected_week !== "" ? "Periode: " . e($selected_week) : "Semua periode mingguan"?></small>
        </div>
    </div>

    <section class="card">
        <div class="toolbar">
            <div>
                <h3>Filter Data Persediaan</h3>
                <div class="section-note">
                    Pilih tanggal stok harian, periode awal minggu stok mingguan, atau cari nama item, hari, maupun kategori.
                </div>
            </div>

            <form method="GET" class="filter-form">
                <div class="form-group">
                    <label for="tanggal">Tanggal Stok Harian</label>
                    <input type="date" id="tanggal" name="tanggal" value="<?=e($tanggal_harian)?>">
                </div>

                <?php if (!empty($weekly_periods)): ?>
                <div class="form-group">
                    <label for="minggu">Periode Minggu</label>
                    <select id="minggu" name="minggu">
                        <?php foreach ($weekly_periods as $wdate): ?>
                            <option value="<?=e($wdate)?>" <?=$selected_week === $wdate ? "selected" : ""?>>
                                <?=e($wdate)?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>

                <div class="form-group">
                    <label for="q">Cari Bahan / Kategori</label>
                    <input type="text" id="q" name="q" placeholder="Contoh: Cucur, Minuman..." value="<?=e($keyword)?>">
                </div>

                <button type="submit" class="btn btn-primary">Terapkan</button>
                <a href="persediaan.php" class="btn btn-reset">Reset</a>
            </form>
        </div>

        <h3 style="margin-bottom:8px; color:#4f1717;">1. Stok Harian (Pagi & Malam) — <?=e($tanggal_harian)?></h3>
        <div class="table-wrap" style="margin-bottom:24px;">
            <table>
                <thead>
                    <tr>
                        <th class="center" style="width:55px;">No</th>
                        <th>Kategori</th>
                        <th>Nama Item</th>
                        <th class="right">Qty Pagi</th>
                        <th class="right">Qty Malam</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$has_daily): ?>
                        <tr><td colspan="5" class="empty">Tabel <code>inventory_daily_stocks</code> belum tersedia.</td></tr>
                    <?php elseif (empty($daily_rows)): ?>
                        <tr><td colspan="5" class="empty">Tidak ada catatan stok harian pada tanggal <?=e($tanggal_harian)?> sesuai filter.</td></tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($daily_rows as $r): ?>
                            <tr>
                                <td class="center"><?=$no++?></td>
                                <td><?=e($r["category"])?></td>
                                <td><strong><?=e($r["item_name"])?></strong></td>
                                <td class="right"><?=angka($r["pagi"])?></td>
                                <td class="right"><strong><?=angka($r["malam"])?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <h3 style="margin-bottom:8px; color:#4f1717;">2. Rekap Stok Mingguan <?=$selected_week !== "" ? "— Periode " . e($selected_week) : ""?></h3>
        <div class="table-wrap" style="margin-bottom:24px;">
            <table>
                <thead>
                    <tr>
                        <th class="center" style="width:55px;">No</th>
                        <th>Periode Minggu</th>
                        <th>Hari</th>
                        <th>Kategori</th>
                        <th>Nama Item</th>
                        <th class="right">Masuk</th>
                        <th class="right">Keluar</th>
                        <th class="right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$has_weekly): ?>
                        <tr><td colspan="8" class="empty">Tabel <code>inventory_weekly_stocks</code> belum tersedia.</td></tr>
                    <?php elseif (empty($weekly_rows)): ?>
                        <tr><td colspan="8" class="empty">Tidak ada catatan rekap stok mingguan sesuai filter.</td></tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($weekly_rows as $w): ?>
                            <tr>
                                <td class="center"><?=$no++?></td>
                                <td><?=e($w["week_start"])?></td>
                                <td><strong><?=e($w["hari"])?></strong></td>
                                <td><?=e($w["category"])?></td>
                                <td><strong><?=e($w["item_name"])?></strong></td>
                                <td class="right"><?=angka($w["in_qty"])?></td>
                                <td class="right"><?=angka($w["out_qty"])?></td>
                                <td class="right"><strong><?=angka($w["total_qty"])?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <h3 style="margin-bottom:8px; color:#4f1717;">3. Master Bahan Terdaftar (<code>inventory_items</code>)</h3>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th class="center" style="width:55px;">No</th>
                        <th>Kategori</th>
                        <th>Nama Bahan</th>
                        <th>Satuan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$has_items): ?>
                        <tr><td colspan="4" class="empty">Tabel <code>inventory_items</code> belum tersedia.</td></tr>
                    <?php elseif (empty($master_items)): ?>
                        <tr><td colspan="4" class="empty">Tidak ada bahan terdaftar di <code>inventory_items</code> yang cocok dengan filter.</td></tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($master_items as $m): ?>
                            <tr>
                                <td class="center"><?=$no++?></td>
                                <td><?=e($m["category"])?></td>
                                <td><strong><?=e($m["item_name"])?></strong></td>
                                <td><?=e($m["unit"])?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

</div>
</main>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/current_date.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>
</body>
</html>