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

function aman($teks): string
{
    return htmlspecialchars((string)($teks ?? "-"), ENT_QUOTES, "UTF-8");
}

function formatRupiah($angka): string
{
    return "Rp" . number_format((float)$angka, 0, ",", ".");
}

function formatTanggal($tanggal): string
{
    if (empty($tanggal)) {
        return "-";
    }
    $ts = strtotime((string)$tanggal);
    if ($ts === false) {
        return aman($tanggal);
    }
    return date("d/m/Y H:i", $ts);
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

/* =========================
   FILTER TANGGAL & TIPE
========================= */

$tgl_awal = $_GET["dari"] ?? date("Y-m-01");
$tgl_akhir = $_GET["sampai"] ?? date("Y-m-d");
$tipe_filter = $_GET["tipe"] ?? "semua";

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_awal)) {
    $tgl_awal = date("Y-m-01");
}
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl_akhir)) {
    $tgl_akhir = date("Y-m-d");
}
if ($tgl_awal > $tgl_akhir) {
    [$tgl_awal, $tgl_akhir] = [$tgl_akhir, $tgl_awal];
}
if (!in_array($tipe_filter, ["semua", "pendapatan", "pengeluaran"], true)) {
    $tipe_filter = "semua";
}

$riwayat_arus_kas = [];
$total_pendapatan = 0.0;
$total_pengeluaran = 0.0;
$jumlah_trx_paid = 0;
$jumlah_item_keluar = 0;

/* =========================
1. AMBIL PENDAPATAN (TRANSACTIONS PAID)
========================= */

if (tableExists($koneksi, "transactions")) {
    $stmt_trx = mysqli_prepare(
        $koneksi,
        "SELECT id, transaction_code, transaction_date, order_type, payment_method, total, status
         FROM transactions
         WHERE LOWER(TRIM(status)) = 'paid'
           AND DATE(transaction_date) BETWEEN ? AND ?
         ORDER BY transaction_date DESC, id DESC"
    );

    if ($stmt_trx) {
        mysqli_stmt_bind_param($stmt_trx, "ss", $tgl_awal, $tgl_akhir);
        mysqli_stmt_execute($stmt_trx);
        $res_trx = mysqli_stmt_get_result($stmt_trx);

        while ($r = mysqli_fetch_assoc($res_trx)) {
            $nominal = (float)($r["total"] ?? 0);
            $tgl_raw = (string)($r["transaction_date"] ?? "");
            $kode = (string)($r["transaction_code"] ?? "-");
            $metode = (string)($r["payment_method"] ?? "-");
            $jenis = trim((string)($r["order_type"] ?? ""));

            $total_pendapatan += $nominal;
            $jumlah_trx_paid++;

            $keterangan = "Transaksi Lunas (" . $kode . ")";
            if ($jenis !== "") {
                $keterangan .= " - " . $jenis;
            }

            $riwayat_arus_kas[] = [
                "tanggal_raw" => $tgl_raw,
                "tanggal_sort" => $tgl_raw !== "" ? (strtotime($tgl_raw) ?: 0) : 0,
                "id_sort" => (int)($r["id"] ?? 0),
                "tipe" => "pendapatan",
                "label_tipe" => "Pendapatan",
                "keterangan" => $keterangan,
                "sumber" => $metode !== "" ? $metode : "-",
                "nominal" => $nominal
            ];
        }

        mysqli_stmt_close($stmt_trx);
    }
}

/* =========================
2. AMBIL PENGELUARAN (DAILY_EXPENSES)
========================= */

if (tableExists($koneksi, "daily_expenses")) {
    $stmt_exp = mysqli_prepare(
        $koneksi,
        "SELECT id, tanggal, kategori, keterangan, jumlah
         FROM daily_expenses
         WHERE DATE(tanggal) BETWEEN ? AND ?
         ORDER BY tanggal DESC, id DESC"
    );

    if ($stmt_exp) {
        mysqli_stmt_bind_param($stmt_exp, "ss", $tgl_awal, $tgl_akhir);
        mysqli_stmt_execute($stmt_exp);
        $res_exp = mysqli_stmt_get_result($stmt_exp);

        while ($e_row = mysqli_fetch_assoc($res_exp)) {
            $nominal = (float)($e_row["jumlah"] ?? 0);
            $tgl_raw = (string)($e_row["tanggal"] ?? "");
            $ket = trim((string)($e_row["keterangan"] ?? ""));
            $kat = trim((string)($e_row["kategori"] ?? ""));

            $total_pengeluaran += $nominal;
            $jumlah_item_keluar++;

            $riwayat_arus_kas[] = [
                "tanggal_raw" => $tgl_raw,
                "tanggal_sort" => $tgl_raw !== "" ? (strtotime($tgl_raw) ?: 0) : 0,
                "id_sort" => (int)($e_row["id"] ?? 0),
                "tipe" => "pengeluaran",
                "label_tipe" => "Pengeluaran",
                "keterangan" => $ket !== "" ? $ket : "Pengeluaran Operasional",
                "sumber" => $kat !== "" ? $kat : "Operasional",
                "nominal" => $nominal
            ];
        }

        mysqli_stmt_close($stmt_exp);
    }
}

/* =========================
   SORTING & FILTER TIPE TAMPILAN
========================= */

usort($riwayat_arus_kas, function ($a, $b) {
    if ($b["tanggal_sort"] !== $a["tanggal_sort"]) {
        return $b["tanggal_sort"] <=> $a["tanggal_sort"];
    }
    return $b["id_sort"] <=> $a["id_sort"];
});

$data_tampil = array_values(array_filter($riwayat_arus_kas, function ($item) use ($tipe_filter) {
    if ($tipe_filter === "semua") {
        return true;
    }
    return $item["tipe"] === $tipe_filter;
}));

$selisih_kas = $total_pendapatan - $total_pengeluaran;

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pendapatan & Pengeluaran - Owner Sousrica</title>

    <link rel="stylesheet" href="../assets/css/sidebar.css">
<link rel="stylesheet" href="../assets/css/owner_pendapatan_pengeluaran.css">

</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<main class="main">
<div class="container-inner">

    <div class="topbar">
        <div class="page-title">
            <h1>Pendapatan & Pengeluaran</h1>
            <p>Pantau arus kas masuk dari transaksi lunas dan pengeluaran operasional Sousrica.</p>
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

    <div class="readonly-note">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
            <rect x="4" y="10" width="16" height="11" rx="2"/>
            <path d="M8 10V7a4 4 0 1 1 8 0v3"/>
        </svg>
        <span>Mode Owner: tampilan pemantauan arus kas bersifat baca saja (<em>read-only</em>) berdasarkan rentang tanggal yang dipilih.</span>
    </div>

    <section class="filter-card">
        <form method="GET" class="filter-form">
            <div class="form-group">
                <label for="dari">Dari Tanggal</label>
                <input type="date" id="dari" name="dari" value="<?= aman($tgl_awal); ?>">
            </div>

            <div class="form-group">
                <label for="sampai">Sampai Tanggal</label>
                <input type="date" id="sampai" name="sampai" value="<?= aman($tgl_akhir); ?>">
            </div>

            <div class="form-group">
                <label for="tipe">Jenis Arus Kas</label>
                <select id="tipe" name="tipe">
                    <option value="semua" <?= $tipe_filter === "semua" ? "selected" : ""; ?>>Semua</option>
                    <option value="pendapatan" <?= $tipe_filter === "pendapatan" ? "selected" : ""; ?>>Pendapatan</option>
                    <option value="pengeluaran" <?= $tipe_filter === "pengeluaran" ? "selected" : ""; ?>>Pengeluaran</option>
                </select>
            </div>

            <button type="submit" class="btn btn-primary">Terapkan</button>
            <a href="pendapatan_pengeluaran.php" class="btn btn-reset">Reset</a>
        </form>
    </section>

    <div class="summary-grid">
        <div class="kpi-card income">
            <span class="kpi-label">Total Pendapatan (Paid)</span>
            <strong class="kpi-value"><?= formatRupiah($total_pendapatan); ?></strong>
            <span class="kpi-sub"><?= number_format($jumlah_trx_paid, 0, ",", "."); ?> transaksi lunas</span>
        </div>

        <div class="kpi-card expense">
            <span class="kpi-label">Total Pengeluaran</span>
            <strong class="kpi-value"><?= formatRupiah($total_pengeluaran); ?></strong>
            <span class="kpi-sub"><?= number_format($jumlah_item_keluar, 0, ",", "."); ?> catatan pengeluaran</span>
        </div>

        <div class="kpi-card net">
            <span class="kpi-label">Selisih Arus Kas</span>
            <strong class="kpi-value"><?= ($selisih_kas < 0 ? "-" : "") . formatRupiah(abs($selisih_kas)); ?></strong>
            <span class="kpi-sub">Pendapatan dikurangi pengeluaran</span>
        </div>

        <div class="kpi-card count">
            <span class="kpi-label">Baris Ditampilkan</span>
            <strong class="kpi-value"><?= number_format(count($data_tampil), 0, ",", "."); ?></strong>
            <span class="kpi-sub">Periode <?= aman($tgl_awal); ?> s.d. <?= aman($tgl_akhir); ?></span>
        </div>
    </div>

    <section class="content-card">
        <div class="content-header">
            <h2>Riwayat Pendapatan & Pengeluaran</h2>
            <p>Menampilkan gabungan pemasukan transaksi lunas dan pengeluaran operasional sesuai filter.</p>
        </div>

        <div class="table-wrapper">
            <table>
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>Tanggal</th>
                        <th>Jenis</th>
                        <th>Keterangan</th>
                        <th>Metode / Kategori</th>
                        <th class="right">Nominal</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($data_tampil)): ?>
                        <tr>
                            <td colspan="6" class="empty">
                                <strong>Belum ada data arus kas pada periode ini</strong><br>
                                Coba ubah rentang tanggal atau pilih jenis arus kas lain.
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php $no = 1; foreach ($data_tampil as $row): ?>
                            <?php $is_in = ($row["tipe"] === "pendapatan"); ?>
                            <tr>
                                <td><?= $no++; ?></td>
                                <td><?= formatTanggal($row["tanggal_raw"]); ?></td>
                                <td>
                                    <span class="badge <?= $is_in ? "badge-pendapatan" : "badge-pengeluaran"; ?>">
                                        <?= aman($row["label_tipe"]); ?>
                                    </span>
                                </td>
                                <td><?= aman($row["keterangan"]); ?></td>
                                <td><?= aman($row["sumber"]); ?></td>
                                <td class="right <?= $is_in ? "nominal-in" : "nominal-out"; ?>">
                                    <?= ($is_in ? "+" : "-") . formatRupiah($row["nominal"]); ?>
                                </td>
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