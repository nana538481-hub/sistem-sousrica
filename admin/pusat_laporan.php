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

date_default_timezone_set('Asia/Jakarta');

// ============================================================
// PROTEKSI LOGIN ADMIN & TIMEOUT SESI 30 MENIT
// ============================================================
if (
    !isset($_SESSION["id"]) ||
    empty($_SESSION["id"]) ||
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

$waktuSekarang = time();

if (
    isset($_SESSION["last_activity"]) &&
    ($waktuSekarang - (int)$_SESSION["last_activity"]) >= $batasWaktuSesi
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

if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_SERVER["HTTP_X_SESSION_ACTIVITY"]) &&
    $_SERVER["HTTP_X_SESSION_ACTIVITY"] === "1"
) {
    http_response_code(204);
    exit;
}

$hari_ini = date('Y-m-d');
$mulai = $_GET['mulai'] ?? date('Y-m-01');
$akhir = $_GET['akhir'] ?? $hari_ini;
$tab = $_GET['tab'] ?? 'all';

$daftar_tab = ['all', 'overview', 'transaksi', 'pengeluaran', 'persediaan', 'keuangan'];
if (!in_array($tab, $daftar_tab, true)) {
    $tab = 'all';
}

function validTanggal($tanggal) {
    if (!is_string($tanggal)) {
        return false;
    }
    $d = DateTime::createFromFormat('Y-m-d', $tanggal);
    return $d && $d->format('Y-m-d') === $tanggal;
}

if (!validTanggal($mulai) || !validTanggal($akhir)) {
    $mulai = date('Y-m-01');
    $akhir = $hari_ini;
}

if ($mulai > $akhir) {
    [$mulai, $akhir] = [$akhir, $mulai];
}

function h($nilai) {
    return htmlspecialchars((string)$nilai, ENT_QUOTES, 'UTF-8');
}

function rupiah($nilai) {
    return 'Rp ' . number_format((float)$nilai, 0, ',', '.');
}

function tanggalIndonesia($tanggal) {
    return $tanggal ? date('d/m/Y', strtotime($tanggal)) : '—';
}

function ambilDataStmt($koneksi, $sql, $types, ...$params) {
    $hasil = [];
    $stmt = mysqli_prepare($koneksi, $sql);
    if (!$stmt) {
        return $hasil;
    }

    if ($types !== "" && !empty($params)) {
        mysqli_stmt_bind_param($stmt, $types, ...$params);
    }

    if (mysqli_stmt_execute($stmt)) {
        $result = mysqli_stmt_get_result($stmt);
        if ($result) {
            while ($row = mysqli_fetch_assoc($result)) {
                $hasil[] = $row;
            }
        }
    }

    mysqli_stmt_close($stmt);
    return $hasil;
}

function ambilSatuStmt($koneksi, $sql, $types, ...$params) {
    $rows = ambilDataStmt($koneksi, $sql, $types, ...$params);
    return $rows[0] ?? [];
}

function ambilSatuLangsung($koneksi, $sql) {
    $query = mysqli_query($koneksi, $sql);
    return $query ? mysqli_fetch_assoc($query) : [];
}

/* =========================
   RINGKASAN TRANSAKSI
========================= */
$data_transaksi = ambilSatuStmt(
    $koneksi,
    "SELECT
        COUNT(*) AS jumlah,
        COALESCE(SUM(total), 0) AS pendapatan
     FROM transactions
     WHERE DATE(transaction_date) BETWEEN ? AND ?
       AND status = 'paid'",
    "ss",
    $mulai,
    $akhir
);

$jumlah_transaksi = (int)($data_transaksi['jumlah'] ?? 0);
$pendapatan = (float)($data_transaksi['pendapatan'] ?? 0);

/* =========================
   RINGKASAN PENGELUARAN
========================= */
$data_pengeluaran = ambilSatuStmt(
    $koneksi,
    "SELECT COALESCE(SUM(jumlah), 0) AS total
     FROM daily_expenses
     WHERE tanggal BETWEEN ? AND ?",
    "ss",
    $mulai,
    $akhir
);

$total_pengeluaran = (float)($data_pengeluaran['total'] ?? 0);
$selisih = $pendapatan - $total_pengeluaran;

/* =========================
   DATA TRANSAKSI
========================= */
$transaksi = ambilDataStmt(
    $koneksi,
    "SELECT
        transaction_code,
        transaction_date,
        customer_name,
        order_type,
        payment_method,
        total
     FROM transactions
     WHERE DATE(transaction_date) BETWEEN ? AND ?
       AND status = 'paid'
     ORDER BY transaction_date DESC",
    "ss",
    $mulai,
    $akhir
);

/* =========================
   DATA PENGELUARAN
========================= */
$pengeluaran = ambilDataStmt(
    $koneksi,
    "SELECT tanggal, kategori, keterangan, jumlah
     FROM daily_expenses
     WHERE tanggal BETWEEN ? AND ?
     ORDER BY tanggal DESC, id DESC",
    "ss",
    $mulai,
    $akhir
);

$kategori_pengeluaran = ambilDataStmt(
    $koneksi,
    "SELECT
        kategori,
        COUNT(*) AS jumlah_catatan,
        SUM(jumlah) AS total
     FROM daily_expenses
     WHERE tanggal BETWEEN ? AND ?
     GROUP BY kategori
     ORDER BY total DESC",
    "ss",
    $mulai,
    $akhir
);

/* =========================
   DATA PERSEDIAAN
========================= */
$stok = ambilDataStmt(
    $koneksi,
    "SELECT s.stock_date, s.category, s.item_name, s.pagi, s.malam
     FROM inventory_daily_stocks s
     INNER JOIN (
         SELECT
             category,
             item_name,
             MAX(stock_date) AS tanggal_terakhir
         FROM inventory_daily_stocks
         WHERE stock_date BETWEEN ? AND ?
         GROUP BY category, item_name
     ) x
     ON x.category = s.category
     AND x.item_name = s.item_name
     AND x.tanggal_terakhir = s.stock_date
     ORDER BY s.category, s.item_name",
    "ss",
    $mulai,
    $akhir
);

$jumlah_bahan = count($stok);
$stok_malam_terisi = 0;

foreach ($stok as $item) {
    if ($item['malam'] !== null && $item['malam'] !== '') {
        $stok_malam_terisi++;
    }
}

/* =========================
   GRAFIK PENDAPATAN
========================= */
$tren = ambilDataStmt(
    $koneksi,
    "SELECT
        DATE(transaction_date) AS tanggal,
        SUM(total) AS total
     FROM transactions
     WHERE DATE(transaction_date) BETWEEN ? AND ?
       AND status = 'paid'
     GROUP BY DATE(transaction_date)
     ORDER BY tanggal",
    "ss",
    $mulai,
    $akhir
);

$label_tren = [];
$nilai_tren = [];

foreach ($tren as $item) {
    $label_tren[] = date('d/m', strtotime($item['tanggal']));
    $nilai_tren[] = (float)$item['total'];
}

/* =========================
   METODE PEMBAYARAN
========================= */
$metode = ambilDataStmt(
    $koneksi,
    "SELECT
        COALESCE(payment_method, 'Tidak ditentukan') AS metode,
        COUNT(*) AS jumlah,
        SUM(total) AS total
     FROM transactions
     WHERE DATE(transaction_date) BETWEEN ? AND ?
       AND status = 'paid'
     GROUP BY payment_method
     ORDER BY total DESC",
    "ss",
    $mulai,
    $akhir
);

/* =========================
   JENIS PESANAN
========================= */
$jenis_pesanan = ambilDataStmt(
    $koneksi,
    "SELECT
        COALESCE(order_type, 'Tidak ditentukan') AS jenis,
        COUNT(*) AS jumlah
     FROM transactions
     WHERE DATE(transaction_date) BETWEEN ? AND ?
       AND status = 'paid'
     GROUP BY order_type",
    "ss",
    $mulai,
    $akhir
);

/* =========================
   INVENTORY MASTER
========================= */
$data_master = ambilSatuLangsung($koneksi, "
    SELECT COUNT(*) AS total
    FROM inventory_items
");

$total_master_bahan = (int)($data_master['total'] ?? 0);
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Pusat Laporan | Sousrica</title>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/exceljs/dist/exceljs.min.js"></script>

<link rel="stylesheet" href="../assets/css/admin_laporan.css">
</head>

<body class="tab-<?=h($tab)?>">

<main class="container">

<a class="back" href="dashboard.php">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
<path d="m15 18-6-6 6-6M9 12h12"/>
</svg>
Kembali ke Dashboard
</a>

<header class="header">
<div>
<div class="eyebrow">SOUSRICA · ADMIN</div>
<h1>Pusat Laporan</h1>
<p>Ringkasan operasional restoran dalam satu ruang kerja.</p>
</div>

<div class="header-mark">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7">
<path d="M3 3v18h18M7 14l4-4 3 3 5-7"/>
</svg>
Report Center
</div>
</header>

<!-- FILTER PERIODE -->

<section class="filter">
<div>
<div class="filter-title">Periode Laporan</div>

<form class="form" method="get">
<input type="hidden" name="tab" value="<?=h($tab)?>">

<div class="field">
<label for="mulai">TANGGAL MULAI</label>
<input type="date" id="mulai" name="mulai" value="<?=h($mulai)?>" required>
</div>

<div class="field">
<label for="akhir">TANGGAL AKHIR</label>
<input type="date" id="akhir" name="akhir" value="<?=h($akhir)?>" required>
</div>

<button class="btn primary" type="submit">Terapkan Periode</button>
</form>
</div>

<div class="presets">
<a class="btn soft-btn" href="?tab=<?=h($tab)?>&mulai=<?=date('Y-m-d',strtotime('-6 days'))?>&akhir=<?=h($hari_ini)?>">7 Hari</a>
<a class="btn soft-btn" href="?tab=<?=h($tab)?>&mulai=<?=date('Y-m-01')?>&akhir=<?=h($hari_ini)?>">Bulan Ini</a>
<a class="btn soft-btn" href="?tab=<?=h($tab)?>&mulai=<?=date('Y-m-01',strtotime('-1 month'))?>&akhir=<?=date('Y-m-t',strtotime('-1 month'))?>">Bulan Lalu</a>
</div>
</section>

<!-- RINGKASAN -->

<section class="metrics">

<div class="metric">
<div class="metric-head">
TRANSAKSI DIBAYAR
<span class="icon-box">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<path d="M7 3h10l3 3v15H4V3zM7 3v6h10V3M8 14h8M8 17h5"/>
</svg>
</span>
</div>
<div class="metric-value"><?=number_format($jumlah_transaksi,0,',','.')?></div>
<div class="metric-note">Status pembayaran: paid</div>
</div>

<div class="metric">
<div class="metric-head">
PENDAPATAN
<span class="icon-box">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<path d="M3 17l6-6 4 4 7-9M15 6h5v5"/>
</svg>
</span>
</div>
<div class="metric-value"><?=rupiah($pendapatan)?></div>
<div class="metric-note">Total transaksi telah dibayar</div>
</div>

<div class="metric">
<div class="metric-head">
PENGELUARAN
<span class="icon-box">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<path d="M3 7h18M5 7l1 14h12l1-14M9 7V4h6v3M10 11v6M14 11v6"/>
</svg>
</span>
</div>
<div class="metric-value red"><?=rupiah($total_pengeluaran)?></div>
<div class="metric-note">Total pengeluaran tercatat</div>
</div>

<div class="metric">
<div class="metric-head">
SELISIH PERIODE
<span class="icon-box">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<path d="M12 2v20M5 7h10a4 4 0 0 1 0 8H5"/>
</svg>
</span>
</div>
<div class="metric-value <?=$selisih>=0?'green':'red'?>"><?=rupiah($selisih)?></div>
<div class="metric-note">Pendapatan dikurangi pengeluaran</div>
</div>

</section>

<!-- NAVIGASI LAPORAN -->

<nav class="nav-reports">

<a class="nav-item <?=$tab==='all'?'active':''?>" href="?tab=all&mulai=<?=h($mulai)?>&akhir=<?=h($akhir)?>">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<rect x="3" y="3" width="7" height="7" rx="1"/>
<rect x="14" y="3" width="7" height="7" rx="1"/>
<rect x="3" y="14" width="7" height="7" rx="1"/>
<rect x="14" y="14" width="7" height="7" rx="1"/>
</svg><span>Semua Laporan</span>
</a>

<a class="nav-item <?=$tab==='overview'?'active':''?>" href="?tab=overview&mulai=<?=h($mulai)?>&akhir=<?=h($akhir)?>">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<rect x="3" y="3" width="7" height="7" rx="1"/>
<rect x="14" y="3" width="7" height="7" rx="1"/>
<rect x="3" y="14" width="7" height="7" rx="1"/>
<rect x="14" y="14" width="7" height="7" rx="1"/>
</svg><span>Ikhtisar</span>
</a>

<a class="nav-item <?=$tab==='transaksi'?'active':''?>" href="?tab=transaksi&mulai=<?=h($mulai)?>&akhir=<?=h($akhir)?>">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<path d="M6 3h9l3 3v15H6zM9 11h6M9 15h6M9 7h3"/>
</svg><span>Transaksi</span>
</a>

<a class="nav-item <?=$tab==='pengeluaran'?'active':''?>" href="?tab=pengeluaran&mulai=<?=h($mulai)?>&akhir=<?=h($akhir)?>">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<path d="M4 7h16l-1 14H5L4 7zM8 7V4h8v3M9 12h6"/>
</svg><span>Pengeluaran</span>
</a>

<a class="nav-item <?=$tab==='persediaan'?'active':''?>" href="?tab=persediaan&mulai=<?=h($mulai)?>&akhir=<?=h($akhir)?>">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<path d="m3 7 9-4 9 4-9 4zM3 7v10l9 4 9-4V7M12 11v10"/>
</svg><span>Persediaan</span>
</a>

<a class="nav-item <?=$tab==='keuangan'?'active':''?>" href="?tab=keuangan&mulai=<?=h($mulai)?>&akhir=<?=h($akhir)?>">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<rect x="2" y="5" width="20" height="14" rx="2"/>
<path d="M2 10h20M6 15h4"/>
</svg><span>Keuangan</span>
</a>

</nav>

<div class="print-header">
<h1 style="color:#781e24;margin:0">SOUSRICA · LAPORAN OPERASIONAL</h1>
<div>Periode <?=tanggalIndonesia($mulai)?> sampai <?=tanggalIndonesia($akhir)?> · Dicetak <?=date('d/m/Y H:i')?></div>
</div>

<!-- IKHTISAR -->

<section class="only-overview">

<div class="section-head">
<h2>Ikhtisar Periode</h2>
<p><?=tanggalIndonesia($mulai)?> — <?=tanggalIndonesia($akhir)?></p>
</div>

<div class="grid-main">

<article class="panel">
<div class="panel-head">
<h3>Tren Pendapatan Harian</h3>
<span class="chip">Transaksi paid</span>
</div>
<div class="chart-area"><canvas id="grafikPendapatan"></canvas></div>
</article>

<article class="panel">
<div class="panel-head">
<h3>Metode Pembayaran</h3>
<span class="chip">Nominal</span>
</div>
<div class="chart-area"><canvas id="grafikMetode"></canvas></div>
</article>

</div>

<div class="grid-three">

<article class="panel">
<div class="panel-head"><h3>Jenis Pesanan</h3><span class="chip">Jumlah</span></div>
<div class="chart-area short"><canvas id="grafikJenis"></canvas></div>
</article>

<article class="panel">
<div class="panel-head"><h3>Pengeluaran per Kategori</h3><span class="chip">Nominal</span></div>
<div class="chart-area short"><canvas id="grafikKategori"></canvas></div>
</article>

<article class="panel">
<div class="panel-head"><h3>Ringkasan Persediaan</h3><span class="chip">Data stok</span></div>

<div style="display:flex;gap:10px;flex-wrap:wrap">
<div style="background:#fbf4f1;padding:15px;border-radius:12px;flex:1">
<strong style="font-size:25px;color:#781e24"><?=$jumlah_bahan?></strong>
<div class="subtle">Bahan tercatat</div>
</div>

<div style="background:#fbf4f1;padding:15px;border-radius:12px;flex:1">
<strong style="font-size:25px;color:#781e24"><?=$stok_malam_terisi?></strong>
<div class="subtle">Stok malam terisi</div>
</div>
</div>

<p class="subtle" style="font-size:12px;margin-top:14px">
Snapshot stok terakhir per bahan pada periode terpilih.
</p>
</article>

</div>
</section>

<!-- LAPORAN TRANSAKSI -->

<section class="only-transaksi">

<div class="section-head">
<h2>Laporan Transaksi</h2>
<p><?=$jumlah_transaksi?> transaksi · <?=rupiah($pendapatan)?></p>
</div>

<div class="panel">
<div class="panel-head">
<h3>Riwayat Transaksi Dibayar</h3>
<span class="chip">Periode terpilih</span>
</div>

<div class="table-wrap">
<table id="tabelTransaksi">
<thead>
<tr>
<th>Kode</th>
<th>Tanggal & Waktu</th>
<th>Pelanggan</th>
<th>Jenis</th>
<th>Metode</th>
<th>Total</th>
</tr>
</thead>
<tbody>

<?php if(!$transaksi): ?>
<tr><td colspan="6" class="empty">Tidak ada transaksi dibayar pada periode ini.</td></tr>
<?php else: foreach($transaksi as $t): ?>

<tr>
<td><b><?=h($t['transaction_code'])?></b></td>
<td><?=date('d/m/Y H:i',strtotime($t['transaction_date']))?></td>
<td><?=h($t['customer_name'] ?: '—')?></td>
<td><?=h($t['order_type'] ?: '—')?></td>
<td><?=h(strtoupper($t['payment_method'] ?: '—'))?></td>
<td class="amount"><?=rupiah($t['total'])?></td>
</tr>

<?php endforeach; endif; ?>

</tbody>
</table>
</div>
</div>
</section>

<!-- LAPORAN PENGELUARAN -->

<section class="only-pengeluaran">

<div class="section-head">
<h2>Laporan Pengeluaran</h2>
<p><?=count($pengeluaran)?> catatan · <?=rupiah($total_pengeluaran)?></p>
</div>

<div class="grid-main">

<article class="panel">
<div class="panel-head"><h3>Rincian Pengeluaran</h3><span class="chip">Catatan harian</span></div>

<div class="table-wrap">
<table id="tabelPengeluaran">
<thead>
<tr><th>Tanggal</th><th>Kategori</th><th>Keterangan</th><th>Jumlah</th></tr>
</thead>
<tbody>

<?php if(!$pengeluaran): ?>
<tr><td colspan="4" class="empty">Belum ada pengeluaran pada periode ini.</td></tr>
<?php else: foreach($pengeluaran as $p): ?>

<tr>
<td><?=tanggalIndonesia($p['tanggal'])?></td>
<td><?=h($p['kategori'])?></td>
<td><?=h($p['keterangan'] ?: '—')?></td>
<td class="amount"><?=rupiah($p['jumlah'])?></td>
</tr>

<?php endforeach; endif; ?>

</tbody>
</table>
</div>
</article>

<article class="panel">
<div class="panel-head"><h3>Rekap Kategori</h3><span class="chip">Akumulasi</span></div>

<div class="table-wrap">
<table>
<thead><tr><th>Kategori</th><th>Catatan</th><th>Total</th></tr></thead>
<tbody>

<?php if(!$kategori_pengeluaran): ?>
<tr><td colspan="3" class="empty">Belum ada data.</td></tr>
<?php else: foreach($kategori_pengeluaran as $p): ?>

<tr>
<td><?=h($p['kategori'])?></td>
<td><?=$p['jumlah_catatan']?></td>
<td class="amount"><?=rupiah($p['total'])?></td>
</tr>

<?php endforeach; endif; ?>

</tbody>
</table>
</div>
</article>

</div>
</section>

<!-- LAPORAN PERSEDIAAN -->

<section class="only-persediaan">

<div class="section-head">
<h2>Laporan Persediaan</h2>
<p><?=$jumlah_bahan?> bahan tercatat</p>
</div>

<div class="panel">
<div class="panel-head">
<h3>Snapshot Stok Bahan Baku</h3>
<span class="chip">inventory_daily_stocks</span>
</div>

<div class="table-wrap">
<table id="tabelPersediaan">
<thead>
<tr>
<th>Kategori</th>
<th>Nama Bahan</th>
<th>Stok Pagi</th>
<th>Stok Malam</th>
<th>Tanggal Catatan</th>
</tr>
</thead>
<tbody>

<?php if(!$stok): ?>
<tr><td colspan="5" class="empty">Belum ada catatan persediaan pada periode ini.</td></tr>
<?php else: foreach($stok as $s): ?>

<tr>
<td><?=h($s['category'])?></td>
<td><b><?=h($s['item_name'])?></b></td>
<td><?=h($s['pagi'] ?? '—')?></td>
<td><?=h($s['malam'] ?? '—')?></td>
<td><?=tanggalIndonesia($s['stock_date'])?></td>
</tr>

<?php endforeach; endif; ?>

</tbody>
</table>
</div>

<p class="subtle" style="font-size:12px;margin-top:12px">
Stok ditampilkan per bahan sesuai satuan masing-masing.
Nilai kg, bks, ikat, buah, dan satuan lainnya tidak dijumlahkan.
</p>
</div>
</section>

<!-- LAPORAN KEUANGAN -->

<section class="only-keuangan">

<div class="section-head">
<h2>Laporan Keuangan</h2>
<p>Ringkasan periode · bukan saldo kas aktual</p>
</div>

<div class="grid-main">

<article class="panel">
<div class="panel-head"><h3>Ringkasan Keuangan</h3><span class="chip">Periode terpilih</span></div>

<div class="table-wrap">
<table>
<tbody>
<tr><th>Pemasukan transaksi paid</th><td class="amount"><?=rupiah($pendapatan)?></td></tr>
<tr><th>Pengeluaran tercatat</th><td class="amount red"><?=rupiah($total_pengeluaran)?></td></tr>
<tr><th>Selisih periode</th><td class="amount <?=$selisih>=0?'green':'red'?>"><?=rupiah($selisih)?></td></tr>
<tr><th>Transaksi dibayar</th><td><?=$jumlah_transaksi?></td></tr>
</tbody>
</table>
</div>

<p class="subtle" style="font-size:12px;margin-top:12px">
Selisih periode = pendapatan transaksi paid − pengeluaran tercatat.
Nilai ini bukan saldo kas atau saldo bank aktual.
</p>
</article>

<article class="panel">
<div class="panel-head"><h3>Rincian Metode Pembayaran</h3><span class="chip">Paid</span></div>

<div class="table-wrap">
<table>
<thead><tr><th>Metode</th><th>Transaksi</th><th>Total</th></tr></thead>
<tbody>

<?php if(!$metode): ?>
<tr><td colspan="3" class="empty">Belum ada data.</td></tr>
<?php else: foreach($metode as $m): ?>

<tr>
<td><?=h(strtoupper($m['metode']))?></td>
<td><?=$m['jumlah']?></td>
<td class="amount"><?=rupiah($m['total'])?></td>
</tr>

<?php endforeach; endif; ?>

</tbody>
</table>
</div>
</article>

</div>
</section>

<!-- ACTIONS -->

<div class="actions">
<span class="subtle">Data diambil dari database sesuai periode terpilih.</span>

<div class="action-group">

<button class="btn soft-btn" onclick="exportExcel()">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<path d="M12 3v12m-5-5 5 5 5-5M4 17v4h16v-4"/>
</svg>
Export Excel (.xlsx)
</button>

<button class="btn primary" onclick="cetakPDF()">
<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
<path d="M6 9V3h12v6M6 18H4V9h16v9h-2M6 14h12v7H6z"/>
</svg>
Cetak / Simpan PDF
</button>

</div>
</div>

</main>

<script id="laporanData" type="application/json"><?= json_encode([
    'labelTren' => $label_tren,
    'nilaiTren' => $nilai_tren,
    'labelMetode' => array_column($metode, 'metode'),
    'nilaiMetode' => array_map('floatval', array_column($metode, 'total')),
    'labelJenis' => array_column($jenis_pesanan, 'jenis'),
    'nilaiJenis' => array_map('intval', array_column($jenis_pesanan, 'jumlah')),
    'labelKategori' => array_column($kategori_pengeluaran, 'kategori'),
    'nilaiKategori' => array_map('floatval', array_column($kategori_pengeluaran, 'total')),
    'tab' => $tab,
    'mulai' => $mulai,
    'akhir' => $akhir,
    'mulaiIndo' => tanggalIndonesia($mulai),
    'akhirIndo' => tanggalIndonesia($akhir),
    'pendapatan' => (float)$pendapatan,
    'total_pengeluaran' => (float)$total_pengeluaran,
    'selisih' => (float)$selisih,
    'jumlah_transaksi' => (int)$jumlah_transaksi,
    'jumlah_bahan' => (int)$jumlah_bahan,
    'stok_malam_terisi' => (int)$stok_malam_terisi
], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?></script>
<script src="../assets/js/admin_laporan.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>

</body>
</html>