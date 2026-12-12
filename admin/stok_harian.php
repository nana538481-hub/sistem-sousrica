<?php
// ============================================================
// 1. PROTEKSI HALAMAN ADMIN & SESSION TIMEOUT 30 MENIT
// ============================================================
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string) $batasWaktuSesi);

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => (
            isset($_SERVER['HTTPS']) &&
            $_SERVER['HTTPS'] !== 'off'
        ),
        'httponly' => true,
        'samesite' => 'Lax'
    ]);

    session_start();
}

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
            $params["domain"] ?? '',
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

require_once "../config/koneksi.php";

$namaAdmin = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Administrator";

// Tanggal aktif
$tanggalPilih = isset($_GET['tanggal']) && !empty($_GET['tanggal'])
    ? $_GET['tanggal']
    : date('Y-m-d');

// Default rentang export 4 hari berturut-turut (sesuai 1 lembar kertas isi 4 blok hari)
$defaultExportAkhir = date('Y-m-d', strtotime($tanggalPilih . ' +3 days'));

$pesan = "";
$jenisPesan = "error";

/* =========================================================
   AUTO-SAVE AJAX (OTOMATIS SIMPAN SAAT KOLOM DIUBAH)
========================================================= */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action']) && $_POST['action'] === 'ajax_update_single') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? 0);
    $pagi = (int)($_POST['pagi'] ?? 0);
    $malam = (int)($_POST['malam'] ?? 0);

    if ($id > 0) {
        $stmt = mysqli_prepare(
            $koneksi,
            "UPDATE inventory_daily_stocks SET pagi = ?, malam = ? WHERE id = ? AND stock_date = ?"
        );
        mysqli_stmt_bind_param($stmt, "iiis", $pagi, $malam, $id, $tanggalPilih);
        $ok = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        echo json_encode(['status' => $ok ? 'ok' : 'error']);
    } else {
        echo json_encode(['status' => 'error']);
    }
    exit;
}

/* =========================================================
0. EXPORT LAPORAN STOK HARIAN KE EXCEL
   Format Grid 2 Kolom (4 Hari per Lembar A4) Sesuai Formulir Fisik
========================================================= */
if (isset($_GET['action']) && $_GET['action'] === 'export_excel') {

    $tglMulai = $_GET['tgl_mulai'] ?? ($_GET['tanggal'] ?? date('Y-m-d'));
    $tglAkhir = $_GET['tgl_akhir'] ?? date('Y-m-d', strtotime($tglMulai . ' +3 days'));

    $objMulai = DateTime::createFromFormat('!Y-m-d', $tglMulai);
    $objAkhir = DateTime::createFromFormat('!Y-m-d', $tglAkhir);

    if (!$objMulai || $objMulai->format('Y-m-d') !== $tglMulai || !$objAkhir || $objAkhir->format('Y-m-d') !== $tglAkhir) {
        exit("Format rentang tanggal tidak valid.");
    }

    if ($objMulai > $objAkhir) {
        $temp = $objMulai;
        $objMulai = $objAkhir;
        $objAkhir = $temp;
        $tglMulai = $objMulai->format('Y-m-d');
        $tglAkhir = $objAkhir->format('Y-m-d');
    }

    // Batasi maksimal 14 hari per sekali cetak agar file tetap ringan & rapi
    $selisihHari = (int)$objMulai->diff($objAkhir)->days;
    if ($selisihHari > 13) {
        $objAkhir = clone $objMulai;
        $objAkhir->modify('+13 days');
        $tglAkhir = $objAkhir->format('Y-m-d');
    }

    require_once __DIR__ . '/../vendor/autoload.php';

    // Ambil seluruh data pada rentang tanggal terpilih
    $stmt_export = mysqli_prepare(
        $koneksi,
        "SELECT stock_date, category, item_name, pagi, malam
         FROM inventory_daily_stocks
         WHERE stock_date BETWEEN ? AND ?
         ORDER BY stock_date ASC, category DESC, id ASC"
    );
    mysqli_stmt_bind_param($stmt_export, "ss", $tglMulai, $tglAkhir);
    mysqli_stmt_execute($stmt_export);
    $result_export = mysqli_stmt_get_result($stmt_export);

    // Kelompokkan data berdasarkan tanggal -> kategori -> daftar item
    $dataPerTanggal = [];
    while ($row = mysqli_fetch_assoc($result_export)) {
        $tgl = $row['stock_date'];
        $kat = strtoupper(trim($row['category']));
        $dataPerTanggal[$tgl][$kat][] = $row;
    }
    mysqli_stmt_close($stmt_export);

    // Susun daftar semua tanggal dalam rentang (meski datanya kosong tetap dibuatkan kotaknya seperti formulir fisik)
    $daftarTanggal = [];
    $cursor = clone $objMulai;
    while ($cursor <= $objAkhir) {
        $daftarTanggal[] = $cursor->format('Y-m-d');
        $cursor->modify('+1 day');
    }

    // Inisialisasi Spreadsheet
    $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
    $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Stok Harian');

    // Aktifkan kotak-kotak (gridlines) bawaan Excel di seluruh lembaran
    $sheet->setShowGridlines(true);
    $sheet->setPrintGridlines(true);

    // Fungsi bantu menggambar 1 blok formulir hari (Kiri: kolom A,B,C | Kanan: kolom E,F,G)
    $gambarBlokHari = function ($sheet, $startCol, $startRow, $tanggalStr, $dataHari) {
        $col1 = $startCol; // Nama Item (A atau E)
        $col2 = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($startCol) + 1
        ); // PAGI (B atau F)
        $col3 = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($startCol) + 2
        ); // MALAM (C atau G)

        $r = $startRow;
        $tglFormatted = date('d / m / y', strtotime($tanggalStr));

        // Baris Judul Tanggal (Contoh: Tanggal : 10 / 11 / 24)
        $sheet->mergeCells("{$col1}{$r}:{$col3}{$r}");
        $sheet->setCellValue("{$col1}{$r}", "Tanggal : " . $tglFormatted);
        $sheet->getStyle("{$col1}{$r}")->applyFromArray([
            'font' => ['bold' => true, 'size' => 11, 'color' => ['rgb' => '7B1E1E']],
            'alignment' => [
                'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT,
                'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
            ]
        ]);
        $sheet->getRowDimension($r)->setRowHeight(22);
        $r++;

        // Jika tanggal ini belum ada datanya di DB, tampilkan tabel kosong (bukan item bawaan)
        if (empty($dataHari)) {
            $tabelStartRow = $r;
            $rNext = $r + 1;

            $sheet->mergeCells("{$col1}{$r}:{$col1}{$rNext}");
            $sheet->setCellValue("{$col1}{$r}", "ITEM / KATEGORI");

            $sheet->mergeCells("{$col2}{$r}:{$col3}{$r}");
            $sheet->setCellValue("{$col2}{$r}", "QUANTITY");

            $sheet->setCellValue("{$col2}{$rNext}", "PAGI");
            $sheet->setCellValue("{$col3}{$rNext}", "MALAM");

            $sheet->getStyle("{$col1}{$r}:{$col3}{$rNext}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '222222']],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3ECEA']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ]);
            $sheet->getRowDimension($r)->setRowHeight(19);
            $sheet->getRowDimension($rNext)->setRowHeight(19);

            $r += 2;

            // 1 baris kosong dengan keterangan bahwa tanggal ini belum ada pencatatan
            $sheet->mergeCells("{$col1}{$r}:{$col3}{$r}");
            $sheet->setCellValue("{$col1}{$r}", "(Tidak ada data tercatat)");
            $sheet->getStyle("{$col1}{$r}")->applyFromArray([
                'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '888888']],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ]);
            $sheet->getRowDimension($r)->setRowHeight(24);

            $sheet->getStyle("{$col1}{$tabelStartRow}:{$col3}{$r}")->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => '333333']
                    ],
                    'outline' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM,
                        'color' => ['rgb' => '222222']
                    ]
                ]
            ]);

            return $r + 2;
        }

        // Gambar tabel per kategori (persis seperti foto formulir fisik)
        foreach ($dataHari as $kategori => $items) {
            $tabelStartRow = $r;
            $rNext = $r + 1;

            // Header 2 tingkat: [KATEGORI (rowspan 2)] | [QUANTITY (colspan 2) -> PAGI | MALAM]
            $sheet->mergeCells("{$col1}{$r}:{$col1}{$rNext}");
            $sheet->setCellValue("{$col1}{$r}", strtoupper($kategori));

            $sheet->mergeCells("{$col2}{$r}:{$col3}{$r}");
            $sheet->setCellValue("{$col2}{$r}", "QUANTITY");

            $sheet->setCellValue("{$col2}{$rNext}", "PAGI");
            $sheet->setCellValue("{$col3}{$rNext}", "MALAM");

            $sheet->getStyle("{$col1}{$r}:{$col3}{$rNext}")->applyFromArray([
                'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '222222']],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => 'F3ECEA']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ]);
            $sheet->getStyle("{$col1}{$r}")->getFont()->setSize(12);
            $sheet->getRowDimension($r)->setRowHeight(19);
            $sheet->getRowDimension($rNext)->setRowHeight(19);

            $r += 2;

            // Isi item per baris
            foreach ($items as $it) {
                $sheet->setCellValue("{$col1}{$r}", $it['item_name']);
                $sheet->setCellValue("{$col2}{$r}", $it['pagi'] !== '' ? (int)$it['pagi'] : '');
                $sheet->setCellValue("{$col3}{$r}", $it['malam'] !== '' ? (int)$it['malam'] : '');

                $sheet->getStyle("{$col1}{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT);
                $sheet->getStyle("{$col1}{$r}")->getAlignment()->setIndent(1);
                $sheet->getStyle("{$col2}{$r}:{$col3}{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
                $sheet->getRowDimension($r)->setRowHeight(19);
                $r++;
            }

            $tabelEndRow = $r - 1;

            // Beri border hitam rapi pada seluruh kotak kategori ini
            $sheet->getStyle("{$col1}{$tabelStartRow}:{$col3}{$tabelEndRow}")->applyFromArray([
                'borders' => [
                    'allBorders' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                        'color' => ['rgb' => '333333']
                    ],
                    'outline' => [
                        'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_MEDIUM,
                        'color' => ['rgb' => '222222']
                    ]
                ],
                'alignment' => [
                    'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ]);

            // Jarak 1 baris kosong antar tabel kategori (misal antara MINUMAN dan KUE)
            $r++;
        }

        return $r; // Mengembalikan baris akhir setelah blok selesai digambar
    };

    // Susun blok hari secara berpasangan: Kiri (Kolom A) & Kanan (Kolom E)
    $currentRow = 2;
    $jumlahHari = count($daftarTanggal);

    for ($i = 0; $i < $jumlahHari; $i += 2) {
        $tglKiri = $daftarTanggal[$i];
        $endRowKiri = $gambarBlokHari($sheet, 'A', $currentRow, $tglKiri, $dataPerTanggal[$tglKiri] ?? []);

        $endRowKanan = $endRowKiri;
        if (isset($daftarTanggal[$i + 1])) {
            $tglKanan = $daftarTanggal[$i + 1];
            $endRowKanan = $gambarBlokHari($sheet, 'E', $currentRow, $tglKanan, $dataPerTanggal[$tglKanan] ?? []);
        }

        // Lanjut ke pasangan blok berikutnya di bawahnya
        $currentRow = max($endRowKiri, $endRowKanan) + 1;
    }

    // Atur lebar kolom agar muat 2 tabel berdampingan dalam 1 halaman kertas A4 Portrait
    $sheet->getColumnDimension('A')->setWidth(22);
    $sheet->getColumnDimension('B')->setWidth(11);
    $sheet->getColumnDimension('C')->setWidth(11);
    $sheet->getColumnDimension('D')->setWidth(4);  // Spasi pemisah tengah kiri-kanan
    $sheet->getColumnDimension('E')->setWidth(22);
    $sheet->getColumnDimension('F')->setWidth(11);
    $sheet->getColumnDimension('G')->setWidth(11);

    // Pengaturan cetak A4 Portrait pas 1 halaman lebar
    $sheet->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_PORTRAIT);
    $sheet->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(0);
    $sheet->getPageMargins()->setTop(0.4);
    $sheet->getPageMargins()->setBottom(0.4);
    $sheet->getPageMargins()->setLeft(0.4);
    $sheet->getPageMargins()->setRight(0.4);

    // Download file Excel
    $namaFile = 'Stok_Harian_Sousrica_' . $tglMulai . '_sd_' . $tglAkhir . '.xlsx';

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $namaFile . '"');
    header('Cache-Control: max-age=0');

    $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
    $writer->save('php://output');

    $spreadsheet->disconnectWorksheets();
    exit;
}


/* =========================================================
1. PROSES TAMBAH ITEM STOK HARIAN
========================================================= */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action']) && $_POST['action'] === 'add_daily_item') {

    $category = strtoupper(trim($_POST['category'] ?? ''));
    $item_name = trim($_POST['item_name'] ?? '');
    $pagi = (int)($_POST['pagi'] ?? 0);
    $malam = (int)($_POST['malam'] ?? 0);

    if (!empty($category) && !empty($item_name)) {

        $stmt = mysqli_prepare(
            $koneksi,
            "INSERT INTO inventory_daily_stocks
            (stock_date, category, item_name, pagi, malam)
            VALUES (?, ?, ?, ?, ?)"
        );

        mysqli_stmt_bind_param(
            $stmt,
            "sssii",
            $tanggalPilih,
            $category,
            $item_name,
            $pagi,
            $malam
        );

        if (mysqli_stmt_execute($stmt)) {
            $pesan = "Item berhasil ditambahkan ke pencatatan tanggal " . $tanggalPilih;
            $jenisPesan = "success";
        } else {
            $pesan = "Gagal menambahkan item.";
        }

        mysqli_stmt_close($stmt);

    } else {
        $pesan = "Kategori dan Nama Barang wajib diisi.";
    }
}

/* =========================================================
2. PROSES HAPUS ITEM STOK HARIAN
========================================================= */
if (isset($_GET['action']) && $_GET['action'] === 'delete_item') {

    $delete_id = (int)($_GET['id'] ?? 0);

    $stmt_del = mysqli_prepare(
        $koneksi,
        "DELETE FROM inventory_daily_stocks WHERE id = ?"
    );

    mysqli_stmt_bind_param($stmt_del, "i", $delete_id);

    if (mysqli_stmt_execute($stmt_del)) {
        mysqli_stmt_close($stmt_del);

        header("Location: stok_harian.php?tanggal=" . urlencode($tanggalPilih) . "&status=deleted");
        exit;
    }

    mysqli_stmt_close($stmt_del);
}

/* Notifikasi hapus */
if (isset($_GET['status']) && $_GET['status'] === 'deleted') {
    $pesan = "Item berhasil dihapus dari tanggal ini.";
    $jenisPesan = "success";
}

/* =========================================================
3. PROSES UPDATE / SIMPAN PERUBAHAN STOK
========================================================= */
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['action']) && $_POST['action'] === 'update_all') {

    $stocks_data = $_POST['stocks'] ?? [];

    mysqli_begin_transaction($koneksi);

    try {

        foreach ($stocks_data as $id => $val) {

            $id = (int)$id;
            $pagi = (int)($val['pagi'] ?? 0);
            $malam = (int)($val['malam'] ?? 0);

            $stmt = mysqli_prepare(
                $koneksi,
                "UPDATE inventory_daily_stocks
                 SET pagi = ?, malam = ?
                 WHERE id = ? AND stock_date = ?"
            );

            mysqli_stmt_bind_param(
                $stmt,
                "iiis",
                $pagi,
                $malam,
                $id,
                $tanggalPilih
            );

            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }

        mysqli_commit($koneksi);

        $pesan = "Perubahan stok tanggal " . $tanggalPilih . " berhasil disimpan!";
        $jenisPesan = "success";

    } catch (Exception $e) {

        mysqli_rollback($koneksi);

        $pesan = "Gagal memperbarui stok.";
        $jenisPesan = "error";
    }
}

/* =========================================================
4. AMBIL DAFTAR KATEGORI
========================================================= */
$catResult = mysqli_query(
    $koneksi,
    "SELECT DISTINCT category
     FROM inventory_daily_stocks
     ORDER BY category ASC"
);

$existingCategories = [];

while ($row = mysqli_fetch_assoc($catResult)) {
    $existingCategories[] = $row['category'];
}

/* =========================================================
5. AMBIL DATA STOK HARIAN TANGGAL TERPILIH
========================================================= */
$dailyStocks = [];

$res_stock = mysqli_prepare(
    $koneksi,
    "SELECT *
     FROM inventory_daily_stocks
     WHERE stock_date = ?
     ORDER BY category DESC, id ASC"
);

mysqli_stmt_bind_param($res_stock, "s", $tanggalPilih);
mysqli_stmt_execute($res_stock);

$resultStock = mysqli_stmt_get_result($res_stock);

while ($row = mysqli_fetch_assoc($resultStock)) {
    $dailyStocks[] = $row;
}

mysqli_stmt_close($res_stock);
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pencatatan Stok Harian (Pagi & Malam) - Sousrica</title>

        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_stok_harian.css">
</head>
<body data-tanggal="<?= htmlspecialchars($tanggalPilih, ENT_QUOTES, 'UTF-8') ?>">

        <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <div class="main-content">
        <div class="container">

            <!-- Tombol Kembali ke halaman index Manajemen Stok -->
            <a href="manajemen_stok.php" class="btn-kembali">
                <svg viewBox="0 0 24 24" style="width:16px; height:16px; stroke:currentColor; stroke-width:2; fill:none;"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                Kembali ke Menu Manajemen Stok
            </a>

            <?php if ($pesan !== ""): ?>
                <div class="message <?= $jenisPesan === "success" ? "success" : "error" ?>">
                    <?php if ($jenisPesan === "success"): ?>
                        <svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"></path></svg>
                    <?php else: ?>
                        <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                    <?php endif; ?>
                    <span><?= htmlspecialchars($pesan, ENT_QUOTES, "UTF-8") ?></span>
                </div>
            <?php endif; ?>

            <!-- FORM TAMBAH ITEM -->
            <div class="card">
                <div class="card-header-flex">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                    </div>
                    <div>
                        <h3>Tambah Item Barang Harian</h3>
                        <p>Pencatatan inventori untuk tanggal: <strong><?= date('d F Y', strtotime($tanggalPilih)) ?></strong></p>
                    </div>
                </div>

                <form method="POST" id="addItemForm" class="grid-form">
                    <input type="hidden" name="action" value="add_daily_item">
                    <input type="hidden" name="category" id="final_category">

                    <div>
                        <label style="display:block; margin-bottom:6px; font-weight:600; font-size:13px; color:#444;">Kategori Barang</label>

                        <select id="category_select" onchange="toggleCategoryInput(this)" style="width:100%; margin-bottom:6px;" required>
                            <option value="">-- Pilih Kategori --</option>

                            <?php foreach ($existingCategories as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($cat) ?></option>
                            <?php endforeach; ?>

                            <option value="NEW">+ Tambah Kategori Baru...</option>
                        </select>

                        <div id="custom_category_wrapper" style="display:none; margin-top:6px;">
                            <input type="text" id="custom_category" placeholder="Ketik kategori baru..." style="width:100%;">
                        </div>
                    </div>

                    <div>
                        <label style="display:block; margin-bottom:6px; font-weight:600; font-size:13px; color:#444;">Nama Barang</label>
                        <input type="text" name="item_name" placeholder="Contoh: Air Mineral, Cucur" required style="width:100%;">
                    </div>

                    <div>
                        <label style="display:block; margin-bottom:6px; font-weight:600; font-size:13px; color:#444;">Qty Pagi</label>
                        <input type="number" name="pagi" value="0" min="0" style="width:100%;">
                    </div>

                    <div>
                        <label style="display:block; margin-bottom:6px; font-weight:600; font-size:13px; color:#444;">Qty Malam</label>
                        <input type="number" name="malam" value="0" min="0" style="width:100%;">
                    </div>

                    <div>
                        <button type="submit" class="btn" style="height:44px; width:100%;">
                            <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                            Tambah
                        </button>
                    </div>
                </form>
            </div>

            <!-- TABEL STOK -->
            <div class="card">
                <div class="card-header-flex">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect><path d="M9 14h6"></path><path d="M9 10h6"></path><path d="M9 18h6"></path></svg>
                    </div>
                    <div>
                        <h3>Formulir Cek Fisik Sesi Pagi & Malam</h3>
                        <p>Kelola dan perbarui jumlah stok inventori harian restoran (Minuman & Kue)</p>
                    </div>
                </div>

                <!-- FILTER TANGGAL INPUT HARIAN -->
                <form method="GET" action="stok_harian.php" class="filter-bar">
                    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                        <label for="tanggal" style="font-weight:600; font-size:13px; color:#444;">Tanggal Pencatatan:</label>
                        <input type="date" id="tanggal" name="tanggal" value="<?= htmlspecialchars($tanggalPilih) ?>">
                        <button type="submit" class="btn" style="padding:10px 16px;">
                            <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                            Muat Tanggal
                        </button>
                    </div>

                    <a href="stok_harian.php" class="btn" style="background:#555; box-shadow:0 4px 12px rgba(85,85,85,0.2);">Hari Ini</a>
                </form>

                <!-- BAR EXPORT EXCEL MULTI-HARI (4 HARI DALAM 1 LEMBAR SESUAI FORMULIR KERTAS) -->
                <form method="GET" action="stok_harian.php" class="export-box">
                    <input type="hidden" name="action" value="export_excel">
                    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                        <span style="font-size:13px; font-weight:700; color:#1d6f42;">Cetak / Export Excel:</span>
                        <input type="date" name="tgl_mulai" value="<?= htmlspecialchars($tanggalPilih) ?>" required style="padding:8px 12px; font-size:13px;">
                        <span style="font-size:13px; color:#555;">s/d</span>
                        <input type="date" name="tgl_akhir" value="<?= htmlspecialchars($defaultExportAkhir) ?>" required style="padding:8px 12px; font-size:13px;">
                    </div>
                    <button type="submit" class="btn" style="background:#198754; box-shadow:0 4px 12px rgba(25,135,84,0.25);">
                        <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                        Export Excel
                    </button>
                </form>

                <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px; margin-bottom:15px;">
                    <div style="display:flex; align-items:center; gap:12px;">
                        <span style="font-weight:600; color:#7b1e1e; font-size:14px;">
                            Menampilkan Data Stok untuk Tanggal: <?= date('d F Y', strtotime($tanggalPilih)) ?>
                        </span>
                        <span id="autosave-status" class="autosave-indicator">✓ Perubahan tersimpan otomatis</span>
                    </div>
                </div>

                <form method="POST">
                    <input type="hidden" name="action" value="update_all">

                    <table>
                        <thead>
                            <tr>
                                <th style="width:60px;">No</th>
                                <th>Nama Item</th>
                                <th style="width:160px;">Quantity Pagi</th>
                                <th style="width:160px;">Quantity Malam</th>
                                <th style="width:110px;">Aksi</th>
                            </tr>
                        </thead>

                        <tbody>
                        <?php if (!empty($dailyStocks)): ?>

                            <?php
                            $no = 1;
                            $currentCat = '';

                            foreach ($dailyStocks as $row):

                                $rowId = $row['id'];
                                $cat = $row['category'];
                                $name = $row['item_name'];
                                $valPagi = $row['pagi'];
                                $valMalam = $row['malam'];

                                if ($cat !== $currentCat):
                                    $currentCat = $cat;
                            ?>

                                <tr>
                                    <td colspan="5" class="category-header">
                                        Kategori: <?= htmlspecialchars($currentCat) ?>
                                    </td>
                                </tr>

                            <?php endif; ?>

                                <tr data-row-id="<?= $rowId ?>">
                                    <td><?= $no++ ?></td>

                                    <td style="text-align:left; padding-left:20px; font-weight:600; color:#333;">
                                        <?= htmlspecialchars($name) ?>
                                    </td>

                                    <td>
                                        <input type="hidden" name="stocks[<?= $rowId ?>][id]" value="<?= $rowId ?>">
                                        <input type="number" class="stock-input-pagi" data-id="<?= $rowId ?>" name="stocks[<?= $rowId ?>][pagi]" value="<?= $valPagi ?>" min="0">
                                    </td>

                                    <td>
                                        <input type="number" class="stock-input-malam" data-id="<?= $rowId ?>" name="stocks[<?= $rowId ?>][malam]" value="<?= $valMalam ?>" min="0">
                                    </td>

                                    <td>
                                        <a
                                            href="stok_harian.php?tanggal=<?= urlencode($tanggalPilih) ?>&action=delete_item&id=<?= $rowId ?>"
                                            class="btn-danger"
                                            onclick="return confirm('Yakin ingin menghapus item ini dari tanggal <?= htmlspecialchars($tanggalPilih) ?>?')"
                                        >
                                            <svg viewBox="0 0 24 24" style="width:14px; height:14px; stroke:currentColor; stroke-width:2; fill:none;"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                                            Hapus
                                        </a>
                                    </td>
                                </tr>

                            <?php endforeach; ?>

                        <?php else: ?>

                            <tr>
                                <td colspan="5" style="padding:40px; color:#777; font-style:italic;">
                                    Belum ada data stok tercatat untuk tanggal ini. Silakan tambahkan item melalui form di atas.
                                </td>
                            </tr>

                        <?php endif; ?>
                        </tbody>
                    </table>

                    <?php if (!empty($dailyStocks)): ?>
                        <div style="margin-top:25px; text-align:right;">
                            <button type="submit" class="btn" style="padding:13px 30px; font-size:15px;">
                                <svg viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                                Simpan Perubahan Tanggal (<?= date('d/m/Y', strtotime($tanggalPilih)) ?>)
                            </button>
                        </div>
                    <?php endif; ?>

                </form>
            </div>

        </div>
    </div>

        <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/admin_stok_harian.js"></script>
    <script src="../assets/js/session_heartbeat.js"></script>
</body>
</html>