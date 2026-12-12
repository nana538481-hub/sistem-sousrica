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

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

require_once "../config/koneksi.php";

if (!($koneksi instanceof mysqli)) {
    die("Koneksi database tidak tersedia.");
}

/* =========================================================
   FUNGSI BANTU
========================================================= */

/* Escape HTML untuk ditampilkan di halaman */
function e($nilai): string
{
    return htmlspecialchars((string)($nilai ?? ''), ENT_QUOTES, 'UTF-8');
}

/* Ambil input teks (aman jika yang dikirim ternyata bukan string) */
function inputTeks(array $sumber, string $kunci, string $bawaan = ''): string
{
    $nilai = $sumber[$kunci] ?? $bawaan;
    return is_string($nilai) ? trim($nilai) : $bawaan;
}

/* Ambil input angka */
function inputAngka($nilai): float
{
    return is_numeric($nilai) ? (float)$nilai : 0.0;
}

/* Geser tanggal (format Y-m-d) sebanyak $hari hari */
function geserHari(string $tanggal, int $hari): string
{
    $d = new DateTimeImmutable($tanggal);
    $interval = new DateInterval('P' . abs($hari) . 'D');
    $d = $hari >= 0 ? $d->add($interval) : $d->sub($interval);
    return $d->format('Y-m-d');
}

/* Format tanggal (input Y-m-d) */
function formatTgl(string $tanggal, string $format): string
{
    return (new DateTimeImmutable($tanggal))->format($format);
}

/* Siapkan prepared statement; lempar error jika gagal */
function siapkanStmt(mysqli $koneksi, string $sql): mysqli_stmt
{
    $stmt = mysqli_prepare($koneksi, $sql);

    if ($stmt === false) {
        throw new RuntimeException("Gagal menyiapkan query: " . mysqli_error($koneksi));
    }

    return $stmt;
}

/* Jalankan prepared statement; lempar error jika gagal */
function jalankanStmt(mysqli_stmt $stmt): void
{
    if (!mysqli_stmt_execute($stmt)) {
        throw new RuntimeException("Gagal menjalankan query: " . mysqli_stmt_error($stmt));
    }
}

/* Ambil semua baris hasil SELECT dari prepared statement */
function ambilBaris(mysqli_stmt $stmt): array
{
    $hasil = mysqli_stmt_get_result($stmt);

    if ($hasil === false) {
        throw new RuntimeException("Gagal membaca hasil query.");
    }

    $baris = [];

    while ($row = mysqli_fetch_assoc($hasil)) {
        $baris[] = $row;
    }

    mysqli_free_result($hasil);

    return $baris;
}

/* SELECT tanpa parameter */
function ambilSemua(mysqli $koneksi, string $sql): array
{
    $stmt = siapkanStmt($koneksi, $sql);
    jalankanStmt($stmt);
    $baris = ambilBaris($stmt);
    mysqli_stmt_close($stmt);

    return $baris;
}

/* Jumlah baris untuk satu nama barang pada minggu tertentu */
function hitungItemMinggu(mysqli $koneksi, string $mingguMulai, string $namaItem): int
{
    $stmt = siapkanStmt(
        $koneksi,
        "SELECT COUNT(*) AS jumlah
         FROM inventory_weekly_stocks
         WHERE week_start_date = ? AND LOWER(item_name) = LOWER(?)"
    );

    mysqli_stmt_bind_param($stmt, "ss", $mingguMulai, $namaItem);
    jalankanStmt($stmt);

    $baris = ambilBaris($stmt);
    mysqli_stmt_close($stmt);

    return (int)($baris[0]['jumlah'] ?? 0);
}

/* Jumlah seluruh baris pada minggu tertentu */
function hitungBarisMinggu(mysqli $koneksi, string $mingguMulai): int
{
    $stmt = siapkanStmt(
        $koneksi,
        "SELECT COUNT(*) AS jumlah
         FROM inventory_weekly_stocks
         WHERE week_start_date = ?"
    );

    mysqli_stmt_bind_param($stmt, "s", $mingguMulai);
    jalankanStmt($stmt);

    $baris = ambilBaris($stmt);
    mysqli_stmt_close($stmt);

    return (int)($baris[0]['jumlah'] ?? 0);
}

/* =========================================================
   EKSPOR EXCEL
========================================================= */
function eksporStokExcel(
    mysqli $koneksi,
    string $weekStartDate,
    string $weekEndDate,
    string $namaAdmin
): void {
    $stmtExp = siapkanStmt(
        $koneksi,
        "SELECT category, item_name, day_index, in_qty, out_qty, total_qty
         FROM inventory_weekly_stocks
         WHERE week_start_date = ?
         ORDER BY category ASC, id ASC"
    );

    mysqli_stmt_bind_param($stmtExp, "s", $weekStartDate);
    jalankanStmt($stmtExp);
    $barisExp = ambilBaris($stmtExp);
    mysqli_stmt_close($stmtExp);

    $matrixExport = [];

    foreach ($barisExp as $r) {
        $kunci = $r['category'] . '||' . $r['item_name'];

        if (!isset($matrixExport[$kunci])) {
            $matrixExport[$kunci] = [
                'category'  => $r['category'],
                'item_name' => $r['item_name'],
                'days'      => []
            ];
        }

        $dIdx = (int)$r['day_index'];

        $matrixExport[$kunci]['days'][$dIdx] = [
            'in'    => (float)$r['in_qty'],
            'out'   => (float)$r['out_qty'],
            'total' => (float)$r['total_qty']
        ];
    }

    $spreadsheet = new Spreadsheet();
    $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Stok Mingguan Showcase');

    $sheet->setShowGridlines(true);
    $sheet->setPrintGridlines(true);

    $sheet->mergeCells('A1:V1');
    $sheet->setCellValue('A1', 'stok mingguan showcase prasmanan sous rica');
    $sheet->getStyle('A1')->applyFromArray([
        'font' => ['bold' => true, 'size' => 16, 'color' => ['rgb' => '111111']],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical'   => Alignment::VERTICAL_CENTER
        ]
    ]);
    $sheet->getRowDimension(1)->setRowHeight(28);

    $sheet->mergeCells('A2:V2');
    $sheet->setCellValue(
        'A2',
        'Periode: ' . formatTgl($weekStartDate, 'd/m/Y') . ' s/d ' . formatTgl($weekEndDate, 'd/m/Y')
        . '   |   Dicetak oleh: ' . $namaAdmin
    );
    $sheet->getStyle('A2')->applyFromArray([
        'font' => ['italic' => true, 'size' => 10, 'color' => ['rgb' => '555555']],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical'   => Alignment::VERTICAL_CENTER
        ]
    ]);
    $sheet->getRowDimension(2)->setRowHeight(18);

    $sheet->mergeCells('A4:A5');
    $sheet->setCellValue('A4', 'Nama');

    $hariLower = [1 => 'senin', 2 => 'selasa', 3 => 'rabu', 4 => 'kamis', 5 => 'jumat', 6 => 'sabtu', 7 => 'minggu'];
    $colIdx = 2;

    for ($d = 1; $d <= 7; $d++) {
        $cIn    = Coordinate::stringFromColumnIndex($colIdx);
        $cOut   = Coordinate::stringFromColumnIndex($colIdx + 1);
        $cTotal = Coordinate::stringFromColumnIndex($colIdx + 2);

        $tglHari   = formatTgl(geserHari($weekStartDate, $d - 1), 'j/n');
        $labelHari = $hariLower[$d] . ' (' . $tglHari . ')';

        $sheet->mergeCells("{$cIn}4:{$cTotal}4");
        $sheet->setCellValue("{$cIn}4", $labelHari);
        $sheet->setCellValue("{$cIn}5", 'in');
        $sheet->setCellValue("{$cOut}5", 'out');
        $sheet->setCellValue("{$cTotal}5", 'total');

        $colIdx += 3;
    }

    $sheet->getStyle('A4:V5')->applyFromArray([
        'font' => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '111111']],
        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'EFE9E7']],
        'alignment' => [
            'horizontal' => Alignment::HORIZONTAL_CENTER,
            'vertical'   => Alignment::VERTICAL_CENTER
        ]
    ]);
    $sheet->getStyle('A4')->getFont()->setSize(12);
    $sheet->getRowDimension(4)->setRowHeight(21);
    $sheet->getRowDimension(5)->setRowHeight(19);

    $baris = 6;

    foreach ($matrixExport as $itemData) {
        $sheet->setCellValue('A' . $baris, $itemData['item_name']);
        $sheet->getStyle('A' . $baris)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        $sheet->getStyle('A' . $baris)->getAlignment()->setIndent(1);

        $c = 2;

        for ($d = 1; $d <= 7; $d++) {
            $cIn    = Coordinate::stringFromColumnIndex($c);
            $cOut   = Coordinate::stringFromColumnIndex($c + 1);
            $cTotal = Coordinate::stringFromColumnIndex($c + 2);

            $dVal   = $itemData['days'][$d] ?? ['in' => 0, 'out' => 0, 'total' => 0];
            $vIn    = (float)$dVal['in'];
            $vOut   = (float)$dVal['out'];
            $vTotal = (float)$dVal['total'];

            if ($vIn == 0 && $vOut == 0 && $vTotal == 0) {
                $sheet->setCellValue("{$cIn}{$baris}", '');
                $sheet->setCellValue("{$cOut}{$baris}", '');
                $sheet->setCellValue("{$cTotal}{$baris}", '');
            } else {
                $sheet->setCellValue("{$cIn}{$baris}", $vIn > 0 ? $vIn : '-');
                $sheet->setCellValue("{$cOut}{$baris}", $vOut > 0 ? $vOut : '-');
                $sheet->setCellValue("{$cTotal}{$baris}", $vTotal);
            }

            $sheet->getStyle("{$cTotal}{$baris}")->getFont()->setBold(true);
            $c += 3;
        }

        $sheet->getStyle("B{$baris}:V{$baris}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getRowDimension($baris)->setRowHeight(19);
        $baris++;
    }

    for ($extra = 0; $extra < 5; $extra++) {
        $sheet->getRowDimension($baris)->setRowHeight(19);
        $baris++;
    }

    $barisAkhir = $baris - 1;

    $sheet->getStyle("A4:V{$barisAkhir}")->applyFromArray([
        'borders' => [
            'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '333333']],
            'outline'    => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '111111']]
        ],
        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER]
    ]);

    $dayBoundaries = ['A', 'D', 'G', 'J', 'M', 'P', 'S', 'V'];

    foreach ($dayBoundaries as $colBound) {
        $sheet->getStyle("{$colBound}4:{$colBound}{$barisAkhir}")
            ->getBorders()->getRight()->setBorderStyle(Border::BORDER_MEDIUM);
    }

    $sheet->getColumnDimension('A')->setWidth(22);

    for ($colNum = 2; $colNum <= 22; $colNum++) {
        $colLetter = Coordinate::stringFromColumnIndex($colNum);
        $sheet->getColumnDimension($colLetter)->setWidth(5.8);
    }

    $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
    $sheet->getPageSetup()->setPaperSize(PageSetup::PAPERSIZE_A4);
    $sheet->getPageSetup()->setFitToWidth(1);
    $sheet->getPageSetup()->setFitToHeight(1);
    $sheet->getPageMargins()->setTop(0.35);
    $sheet->getPageMargins()->setBottom(0.35);
    $sheet->getPageMargins()->setLeft(0.35);
    $sheet->getPageMargins()->setRight(0.35);

    $namaFile = 'Stok_Mingguan_Showcase_' . $weekStartDate . '.xlsx';

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $namaFile . '"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    $spreadsheet->disconnectWorksheets();
}

/* =========================================================
   DATA DASAR
========================================================= */
$namaAdmin = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Administrator";
$todayStr  = date('Y-m-d');

$rawDate = $todayStr;

if (isset($_GET['week_start']) && is_string($_GET['week_start']) && $_GET['week_start'] !== '') {
    $rawDate = $_GET['week_start'];
}

$dateCheck = DateTime::createFromFormat('!Y-m-d', $rawDate);

if ($dateCheck === false || $dateCheck->format('Y-m-d') !== $rawDate) {
    $dateCheck = new DateTime($todayStr);
}

$tanggalPatokan = $dateCheck->format('Y-m-d');
$hariKePatokan  = (int)$dateCheck->format('N');

$weekStartDate = geserHari($tanggalPatokan, -($hariKePatokan - 1));
$weekEndDate   = geserHari($weekStartDate, 6);
$prevWeekDate  = geserHari($weekStartDate, -7);
$nextWeekDate  = geserHari($weekStartDate, 7);

$daftarHari = [
    1 => 'Senin',
    2 => 'Selasa',
    3 => 'Rabu',
    4 => 'Kamis',
    5 => 'Jumat',
    6 => 'Sabtu',
    7 => 'Minggu'
];

$tanggalMinggu = [];
$tglPendek     = [];

for ($d = 1; $d <= 7; $d++) {
    $tanggalMinggu[$d] = geserHari($weekStartDate, $d - 1);
    $tglPendek[$d]     = formatTgl($tanggalMinggu[$d], 'd/m');
}

$todayDayIndex = 0;

for ($d = 1; $d <= 7; $d++) {
    if ($tanggalMinggu[$d] === $todayStr) {
        $todayDayIndex = $d;
        break;
    }
}

$defaultStartDay = ($todayDayIndex > 0) ? $todayDayIndex : 1;

$pesan      = "";
$jenisPesan = "error";

$aksiGet  = inputTeks($_GET, 'action');
$aksiPost = ($_SERVER["REQUEST_METHOD"] === "POST") ? inputTeks($_POST, 'action') : '';

/* =========================================================
   AUTO-SAVE AJAX
========================================================= */
if ($aksiPost === 'ajax_update_row') {
    header('Content-Type: application/json');

    $cells = json_decode(inputTeks($_POST, 'cells', '[]'), true);

    if (!is_array($cells) || empty($cells)) {
        echo json_encode(['status' => 'error']);
        exit;
    }

    try {
        mysqli_begin_transaction($koneksi);

        $stmtAjax = siapkanStmt(
            $koneksi,
            "UPDATE inventory_weekly_stocks
             SET in_qty = ?, out_qty = ?, total_qty = ?
             WHERE id = ? AND week_start_date = ?"
        );

        $inQty    = 0.0;
        $outQty   = 0.0;
        $totalQty = 0.0;
        $idBaris  = 0;

        mysqli_stmt_bind_param($stmtAjax, "dddis", $inQty, $outQty, $totalQty, $idBaris, $weekStartDate);

        foreach ($cells as $c) {
            if (!is_array($c)) {
                continue;
            }

            $idBaris  = (int)($c['id'] ?? 0);
            $inQty    = inputAngka($c['in_qty'] ?? 0);
            $outQty   = inputAngka($c['out_qty'] ?? 0);
            $totalQty = inputAngka($c['total_qty'] ?? 0);

            if ($idBaris > 0) {
                jalankanStmt($stmtAjax);
            }
        }

        mysqli_stmt_close($stmtAjax);
        mysqli_commit($koneksi);

        echo json_encode(['status' => 'ok']);
    } catch (Exception $e) {
        mysqli_rollback($koneksi);
        echo json_encode(['status' => 'error']);
    }

    exit;
}

/* =========================================================
0. EXPORT EXCEL
========================================================= */
if ($aksiGet === 'export_excel') {
    $fileAutoload = __DIR__ . '/../vendor/autoload.php';

    if (!is_file($fileAutoload)) {
        $pesan = "Ekspor Excel membutuhkan library PhpSpreadsheet. "
               . "Jalankan di folder proyek: composer require phpoffice/phpspreadsheet";
    } else {
        require_once $fileAutoload;

        try {
            eksporStokExcel($koneksi, $weekStartDate, $weekEndDate, (string)$namaAdmin);
            exit;
        } catch (Throwable $e) {
            $pesan = "Gagal membuat file Excel: " . $e->getMessage();
        }
    }
}

/* =========================================================
   0C. SALIN BARANG & SISA STOK MINGGU LALU
========================================================= */
if ($aksiPost === 'copy_from_prev_week') {
    try {
        $stmtPrev = siapkanStmt(
            $koneksi,
            "SELECT category, item_name, day_index, total_qty
             FROM inventory_weekly_stocks
             WHERE week_start_date = ?
             ORDER BY category ASC, id ASC"
        );

        mysqli_stmt_bind_param($stmtPrev, "s", $prevWeekDate);
        jalankanStmt($stmtPrev);
        $barisLalu = ambilBaris($stmtPrev);
        mysqli_stmt_close($stmtPrev);

        $prevItems = [];

        foreach ($barisLalu as $pr) {
            $k = $pr['category'] . '||' . $pr['item_name'];

            if (!isset($prevItems[$k])) {
                $prevItems[$k] = [
                    'category'  => (string)$pr['category'],
                    'item_name' => (string)$pr['item_name'],
                    'last_stok' => 0.0
                ];
            }

            if ((int)$pr['day_index'] === 7 || (float)$pr['total_qty'] > 0) {
                $prevItems[$k]['last_stok'] = max(0.0, (float)$pr['total_qty']);
            }
        }

        if (empty($prevItems)) {
            $pesan = "Tidak ada data barang pada minggu sebelumnya untuk disalin.";
            $jenisPesan = "error";
        } else {
            mysqli_begin_transaction($koneksi);

            try {
                $stmtSalin = siapkanStmt(
                    $koneksi,
                    "INSERT INTO inventory_weekly_stocks
                        (week_start_date, category, item_name, day_index, in_qty, out_qty, total_qty)
                     VALUES (?, ?, ?, ?, ?, ?, ?)"
                );

                $kategoriBind = '';
                $namaBind     = '';
                $hariBind     = 0;
                $inBind       = 0.0;
                $outBind      = 0.0;
                $totBind      = 0.0;

                mysqli_stmt_bind_param(
                    $stmtSalin,
                    "sssiddd",
                    $weekStartDate,
                    $kategoriBind,
                    $namaBind,
                    $hariBind,
                    $inBind,
                    $outBind,
                    $totBind
                );

                $copiedCount = 0;

                foreach ($prevItems as $pItem) {
                    if (hitungItemMinggu($koneksi, $weekStartDate, $pItem['item_name']) === 0) {
                        $kategoriBind = $pItem['category'];
                        $namaBind     = $pItem['item_name'];
                        $sisaAwal     = $pItem['last_stok'];

                        for ($hariBind = 1; $hariBind <= 7; $hariBind++) {
                            $inBind  = ($hariBind === 1) ? $sisaAwal : 0.0;
                            $outBind = 0.0;
                            $totBind = ($hariBind === 1) ? $sisaAwal : 0.0;

                            jalankanStmt($stmtSalin);
                        }

                        $copiedCount++;
                    }
                }

                mysqli_stmt_close($stmtSalin);
                mysqli_commit($koneksi);

                $pesan = "Berhasil menyalin {$copiedCount} barang dari minggu lalu.";
                $jenisPesan = "success";
            } catch (Exception $e) {
                mysqli_rollback($koneksi);
                $pesan = "Gagal menyalin data: " . $e->getMessage();
                $jenisPesan = "error";
            }
        }
    } catch (Exception $e) {
        $pesan = "Gagal membaca data minggu lalu: " . $e->getMessage();
        $jenisPesan = "error";
    }
}

/* =========================================================
1. TAMBAH ITEM MINGGUAN
========================================================= */
if ($aksiPost === 'add_weekly_item') {
    $category  = strtoupper(inputTeks($_POST, 'category', 'SHOWCASE'));
    $item_name = inputTeks($_POST, 'item_name');
    $stok_awal = max(0.0, inputAngka($_POST['stok_awal'] ?? 0));
    $start_day = (int)inputTeks($_POST, 'start_day', (string)$defaultStartDay);

    if ($start_day < 1 || $start_day > 7) {
        $start_day = 1;
    }

    if ($category !== '' && $item_name !== '') {
        try {
            if (hitungItemMinggu($koneksi, $weekStartDate, $item_name) > 0) {
                $pesan = "Item \"{$item_name}\" sudah ada pada tabel minggu ini.";
                $jenisPesan = "error";
            } else {
                mysqli_begin_transaction($koneksi);

                try {
                    $stmtTambah = siapkanStmt(
                        $koneksi,
                        "INSERT INTO inventory_weekly_stocks
                            (week_start_date, category, item_name, day_index, in_qty, out_qty, total_qty)
                         VALUES (?, ?, ?, ?, ?, ?, ?)"
                    );

                    $hariBind = 0;
                    $inVal    = 0.0;
                    $outVal   = 0.0;
                    $totVal   = 0.0;

                    mysqli_stmt_bind_param(
                        $stmtTambah,
                        "sssiddd",
                        $weekStartDate,
                        $category,
                        $item_name,
                        $hariBind,
                        $inVal,
                        $outVal,
                        $totVal
                    );

                    for ($hariBind = 1; $hariBind <= 7; $hariBind++) {
                        $inVal  = ($hariBind === $start_day) ? $stok_awal : 0.0;
                        $outVal = 0.0;
                        $totVal = ($hariBind === $start_day) ? $stok_awal : 0.0;

                        jalankanStmt($stmtTambah);
                    }

                    mysqli_stmt_close($stmtTambah);
                    mysqli_commit($koneksi);

                    $pesan = "Item \"{$item_name}\" berhasil ditambahkan.";
                    $jenisPesan = "success";
                } catch (Exception $e) {
                    mysqli_rollback($koneksi);
                    $pesan = "Gagal menambahkan item: " . $e->getMessage();
                    $jenisPesan = "error";
                }
            }
        } catch (Exception $e) {
            $pesan = "Gagal memeriksa item: " . $e->getMessage();
            $jenisPesan = "error";
        }
    } else {
        $pesan = "Kategori dan Nama Barang wajib diisi.";
        $jenisPesan = "error";
    }
}

/* =========================================================
2. HAPUS ITEM
========================================================= */
if ($aksiGet === 'delete_item') {
    $del_item = inputTeks($_GET, 'item');
    $del_cat  = inputTeks($_GET, 'cat');

    if ($del_item !== '') {
        try {
            $stmtDel = siapkanStmt(
                $koneksi,
                "DELETE FROM inventory_weekly_stocks
                 WHERE week_start_date = ? AND category = ? AND item_name = ?"
            );

            mysqli_stmt_bind_param($stmtDel, "sss", $weekStartDate, $del_cat, $del_item);
            jalankanStmt($stmtDel);
            mysqli_stmt_close($stmtDel);

            header("Location: stok_mingguan.php?week_start=" . urlencode($weekStartDate) . "&status=deleted");
            exit;
        } catch (Exception $e) {
            $pesan = "Gagal menghapus item: " . $e->getMessage();
            $jenisPesan = "error";
        }
    }
}

if (inputTeks($_GET, 'status') === 'deleted') {
    $pesan = "Item berhasil dihapus.";
    $jenisPesan = "success";
}

/* =========================================================
3. UPDATE MASSAL
========================================================= */
if ($aksiPost === 'update_weekly_all') {
    $stocks_data = $_POST['weekly_stocks'] ?? [];

    if (!is_array($stocks_data)) {
        $stocks_data = [];
    }

    try {
        mysqli_begin_transaction($koneksi);

        $stmtMassal = siapkanStmt(
            $koneksi,
            "UPDATE inventory_weekly_stocks
             SET in_qty = ?, out_qty = ?, total_qty = ?
             WHERE id = ? AND week_start_date = ?"
        );

        $inQty    = 0.0;
        $outQty   = 0.0;
        $totalQty = 0.0;
        $idBaris  = 0;

        mysqli_stmt_bind_param($stmtMassal, "dddis", $inQty, $outQty, $totalQty, $idBaris, $weekStartDate);

        foreach ($stocks_data as $id => $val) {
            if (!is_array($val)) {
                continue;
            }

            $idBaris  = (int)$id;
            $inQty    = inputAngka($val['in_qty'] ?? 0);
            $outQty   = inputAngka($val['out_qty'] ?? 0);
            $totalQty = inputAngka($val['total_qty'] ?? 0);

            jalankanStmt($stmtMassal);
        }

        mysqli_stmt_close($stmtMassal);
        mysqli_commit($koneksi);

        $pesan = "Rekap stok berhasil disimpan!";
        $jenisPesan = "success";
    } catch (Exception $e) {
        mysqli_rollback($koneksi);
        $pesan = "Gagal menyimpan: " . $e->getMessage();
        $jenisPesan = "error";
    }
}

/* =========================================================
4. AMBIL DATA MATRIX
========================================================= */
$savedWeeks         = [];
$existingCategories = [];
$weeklyMatrix       = [];
$hasPrevWeekData    = false;

try {
    /* Arsip minggu tersimpan */
    $barisMinggu = ambilSemua(
        $koneksi,
        "SELECT DISTINCT week_start_date
         FROM inventory_weekly_stocks
         ORDER BY week_start_date DESC"
    );

    foreach ($barisMinggu as $wRow) {
        $wStart = (string)$wRow['week_start_date'];
        $wEnd   = geserHari($wStart, 6);

        $savedWeeks[] = [
            'start' => $wStart,
            'label' => 'Senin, ' . formatTgl($wStart, 'd M Y') . ' – Minggu, ' . formatTgl($wEnd, 'd M Y')
        ];
    }

    /* Apakah minggu lalu punya data? */
    $hasPrevWeekData = (hitungBarisMinggu($koneksi, $prevWeekDate) > 0);

    /* Kategori yang sudah ada */
    $barisKategori = ambilSemua(
        $koneksi,
        "SELECT DISTINCT category
         FROM inventory_weekly_stocks
         ORDER BY category ASC"
    );

    foreach ($barisKategori as $rowKat) {
        $existingCategories[] = (string)$rowKat['category'];
    }

    /* Data stok minggu aktif */
    $stmtMingguIni = siapkanStmt(
        $koneksi,
        "SELECT *
         FROM inventory_weekly_stocks
         WHERE week_start_date = ?
         ORDER BY category ASC, id ASC"
    );

    mysqli_stmt_bind_param($stmtMingguIni, "s", $weekStartDate);
    jalankanStmt($stmtMingguIni);
    $barisMingguIni = ambilBaris($stmtMingguIni);
    mysqli_stmt_close($stmtMingguIni);

    foreach ($barisMingguIni as $row) {
        $kategoriItem = (string)$row['category'];
        $namaItem     = (string)$row['item_name'];
        $kunci        = $kategoriItem . '||' . $namaItem;

        if (!isset($weeklyMatrix[$kunci])) {
            $weeklyMatrix[$kunci] = [
                'category'  => $kategoriItem,
                'item_name' => $namaItem,
                'days'      => []
            ];
        }

        $dIdx = (int)$row['day_index'];

        if ($dIdx < 1 || $dIdx > 7) {
            $dIdx = 1;
        }

        $weeklyMatrix[$kunci]['days'][$dIdx] = [
            'id'        => (int)$row['id'],
            'in_qty'    => (float)$row['in_qty'],
            'out_qty'   => (float)$row['out_qty'],
            'total_qty' => (float)$row['total_qty']
        ];
    }

    /* Lengkapi hari yang belum punya baris (supaya selalu 7 hari) */
    if (!empty($weeklyMatrix)) {
        $stmtHariKosong = siapkanStmt(
            $koneksi,
            "INSERT INTO inventory_weekly_stocks
                (week_start_date, category, item_name, day_index, in_qty, out_qty, total_qty)
             VALUES (?, ?, ?, ?, 0, 0, 0)"
        );

        $kategoriBind = '';
        $namaBind     = '';
        $hariBind     = 0;

        mysqli_stmt_bind_param($stmtHariKosong, "sssi", $weekStartDate, $kategoriBind, $namaBind, $hariBind);

        foreach (array_keys($weeklyMatrix) as $kunci) {
            for ($d = 1; $d <= 7; $d++) {
                if (!isset($weeklyMatrix[$kunci]['days'][$d])) {
                    $kategoriBind = $weeklyMatrix[$kunci]['category'];
                    $namaBind     = $weeklyMatrix[$kunci]['item_name'];
                    $hariBind     = $d;

                    jalankanStmt($stmtHariKosong);

                    $weeklyMatrix[$kunci]['days'][$d] = [
                        'id'        => (int)mysqli_insert_id($koneksi),
                        'in_qty'    => 0.0,
                        'out_qty'   => 0.0,
                        'total_qty' => 0.0
                    ];
                }
            }
        }

        mysqli_stmt_close($stmtHariKosong);
    }
} catch (Exception $e) {
    if ($pesan === "") {
        $pesan = "Gagal memuat data stok: " . $e->getMessage();
        $jenisPesan = "error";
    }
}

if (empty($existingCategories)) {
    $existingCategories = ['MINUMAN SHOWCASE', 'BAHAN & SIRUP', 'PERLENGKAPAN'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Stok Mingguan Showcase Prasmanan - Restoran Sousrica</title>
        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_stok_mingguan.css">
</head>
<body data-week-start="<?= e($weekStartDate) ?>">

        <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <div class="main-content">
        <div class="container">
            <a href="manajemen_stok.php" class="btn-kembali">
                <svg viewBox="0 0 24 24" style="width:16px; height:16px; stroke:currentColor; stroke-width:2; fill:none;"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
                Kembali ke Menu Manajemen Stok
            </a>

            <?php if ($pesan !== ""): ?>
                <div class="message <?= $jenisPesan === "success" ? "success" : "error" ?>">
                    <?php if ($jenisPesan === "success"): ?>
                        <svg viewBox="0 0 24 24" style="width:18px; height:18px; stroke:currentColor; stroke-width:2; fill:none;"><path d="M20 6L9 17l-5-5"></path></svg>
                    <?php else: ?>
                        <svg viewBox="0 0 24 24" style="width:18px; height:18px; stroke:currentColor; stroke-width:2; fill:none;"><circle cx="12" cy="12" r="9"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                    <?php endif; ?>
                    <span><?= e($pesan) ?></span>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header-flex">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                    </div>
                    <div>
                        <h3>Tambah Item Showcase Prasmanan (Mingguan)</h3>
                        <p>Periode Minggu Aktif: <strong>Senin, <?= e(formatTgl($weekStartDate, 'd M Y')) ?> – Minggu, <?= e(formatTgl($weekEndDate, 'd M Y')) ?></strong></p>
                    </div>
                </div>

                <form method="POST" action="stok_mingguan.php?week_start=<?= urlencode($weekStartDate) ?>" id="addWeeklyForm" class="grid-weekly">
                    <input type="hidden" name="action" value="add_weekly_item">
                    <input type="hidden" name="category" id="final_category">

                    <div>
                        <label style="display:block; margin-bottom:6px; font-weight:600; font-size:13px; color:#444;">Kategori Barang</label>
                        <select id="category_select" onchange="toggleCategoryInput(this)" style="width:100%;" required>
                            <option value="">-- Pilih Kategori --</option>
                            <?php foreach ($existingCategories as $cat): ?>
                                <option value="<?= e($cat) ?>"><?= e($cat) ?></option>
                            <?php endforeach; ?>
                            <option value="NEW">+ Tambah Kategori Baru...</option>
                        </select>
                        <div id="custom_category_wrapper" style="display:none; margin-top: 6px;">
                            <input type="text" id="custom_category" placeholder="Ketik kategori baru..." style="width:100%;">
                        </div>
                    </div>

                    <div>
                        <label style="display:block; margin-bottom:6px; font-weight:600; font-size:13px; color:#444;">Nama Barang</label>
                        <input type="text" name="item_name" placeholder="Contoh: mineral vit, fanta 390ml" required style="width:100%;">
                    </div>

                    <div>
                        <label style="display:block; margin-bottom:6px; font-weight:600; font-size:13px; color:#444;">Mulai Dicatat Hari</label>
                        <select name="start_day" style="width:100%;">
                            <?php for ($d = 1; $d <= 7; $d++): ?>
                                <option value="<?= $d ?>" <?= $d === $defaultStartDay ? 'selected' : '' ?>>
                                    <?= e($daftarHari[$d]) ?> (<?= e($tglPendek[$d]) ?>)<?= $d === $todayDayIndex ? ' - Hari Ini' : '' ?>
                                </option>
                            <?php endfor; ?>
                        </select>
                    </div>

                    <div>
                        <label style="display:block; margin-bottom:6px; font-weight:600; font-size:13px; color:#444;">Stok Awal</label>
                        <input type="number" step="any" name="stok_awal" value="0" min="0" style="width:100%; padding: 10px; text-align: center;">
                    </div>

                    <div>
                        <button type="submit" class="btn" style="height: 41px; width: 100%;">
                            <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                            Tambah Item
                        </button>
                    </div>
                </form>
            </div>

            <div class="card">
                <div class="card-header-flex">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><polygon points="12 2 2 7 12 12 22 7 12 2"></polygon><polyline points="2 17 12 22 22 17"></polyline><polyline points="2 12 12 17 22 12"></polyline></svg>
                    </div>
                    <div>
                        <h3>Stok Mingguan Showcase Prasmanan Sous Rica (Senin – Minggu)</h3>
                        <p>Jika kolom <strong>In</strong> dikosongkan (0) pada hari Selasa–Minggu, sistem otomatis mengambil sisa <strong>Total</strong> hari sebelumnya sebagai <strong>In</strong> hari tersebut.</p>
                    </div>
                </div>

                <div class="filter-bar">
                    <div class="week-nav-group">
                        <a href="stok_mingguan.php?week_start=<?= urlencode($prevWeekDate) ?>" class="btn-outline">‹ Minggu Lalu</a>
                        <form method="GET" action="stok_mingguan.php" style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin:0;">
                            <input type="date" id="week_start" name="week_start" value="<?= e($weekStartDate) ?>">
                            <button type="submit" class="btn">
                                <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                                Muat Minggu
                            </button>
                        </form>
                        <a href="stok_mingguan.php?week_start=<?= urlencode($nextWeekDate) ?>" class="btn-outline">Minggu Depan ›</a>
                    </div>

                    <div class="week-nav-group">
                        <?php if (!empty($savedWeeks)): ?>
                            <select onchange="if(this.value) window.location.href='stok_mingguan.php?week_start=' + encodeURIComponent(this.value);" style="min-width: 245px;">
                                <option value="">-- Arsip Minggu Tersimpan --</option>
                                <?php foreach ($savedWeeks as $sw): ?>
                                    <option value="<?= e($sw['start']) ?>" <?= $sw['start'] === $weekStartDate ? 'selected' : '' ?>>
                                        <?= e($sw['label']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <a href="stok_mingguan.php" class="btn" style="background: #555;">Minggu Ini</a>
                    </div>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px;">
                    <div style="display:flex; align-items:center; gap:12px; flex-wrap:wrap;">
                        <span style="font-weight: 700; color: #7b1e1e; font-size: 14px;">
                            Periode: Senin, <?= e(formatTgl($weekStartDate, 'd/m/Y')) ?> s/d Minggu, <?= e(formatTgl($weekEndDate, 'd/m/Y')) ?>
                        </span>
                        <span id="autosave-status" class="autosave-indicator">✓ Tersimpan otomatis</span>
                    </div>

                    <div class="export-actions">
                        <?php if ($hasPrevWeekData): ?>
                            <form method="POST" action="stok_mingguan.php?week_start=<?= urlencode($weekStartDate) ?>" style="margin:0;">
                                <input type="hidden" name="action" value="copy_from_prev_week">
                                <button type="submit" class="btn-outline" onclick="return confirm('Salin stok akhir minggu lalu ke hari Senin minggu ini?')">
                                    Salin Barang & Sisa Stok Minggu Lalu
                                </button>
                            </form>
                        <?php endif; ?>

                        <a href="stok_mingguan.php?action=export_excel&week_start=<?= urlencode($weekStartDate) ?>" class="btn" style="background: #198754;">
                            <svg viewBox="0 0 24 24"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
                            Ekspor Excel
                        </a>
                    </div>
                </div>

                <form method="POST" action="stok_mingguan.php?week_start=<?= urlencode($weekStartDate) ?>">
                    <input type="hidden" name="action" value="update_weekly_all">

                    <div class="table-responsive">
                        <table>
                            <thead>
                                <tr>
                                    <th rowspan="2" style="width: 45px;">No</th>
                                    <th rowspan="2" class="sticky-col" style="min-width: 190px; text-align: left; padding-left: 14px;">Nama Barang</th>
                                    <?php for ($d = 1; $d <= 7; $d++): ?>
                                        <?php $isToday = ($d === $todayDayIndex); ?>
                                        <th colspan="3" class="day-end-border <?= $isToday ? 'today-th' : '' ?>">
                                            <?= e($daftarHari[$d]) ?> (<?= e($tglPendek[$d]) ?>)
                                            <?php if ($isToday): ?>
                                                <span class="badge-today">HARI INI</span>
                                            <?php endif; ?>
                                        </th>
                                    <?php endfor; ?>
                                    <th rowspan="2" style="width: 85px;">Aksi</th>
                                </tr>
                                <tr>
                                    <?php for ($d = 1; $d <= 7; $d++): ?>
                                        <th class="sub-th">In</th>
                                        <th class="sub-th">Out</th>
                                        <th class="sub-th-total day-end-border">Total</th>
                                    <?php endfor; ?>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($weeklyMatrix)): ?>
                                    <?php
                                    $no = 1;
                                    $currentCat = '';
                                    foreach ($weeklyMatrix as $itemData):
                                        $cat  = $itemData['category'];
                                        $name = $itemData['item_name'];

                                        if ($cat !== $currentCat):
                                            $currentCat = $cat;
                                    ?>
                                        <tr>
                                            <td colspan="24" class="category-header">Kategori: <?= e($currentCat) ?></td>
                                        </tr>
                                    <?php endif; ?>
                                        <tr>
                                            <td><?= $no++ ?></td>
                                            <td class="sticky-col" style="text-align: left; padding-left: 14px; font-weight: 600; color: #333;"><?= e($name) ?></td>

                                            <?php for ($d = 1; $d <= 7; $d++):
                                                $cell    = $itemData['days'][$d];
                                                $cId     = (int)$cell['id'];
                                                $isToday = ($d === $todayDayIndex);
                                            ?>
                                                <td class="<?= $isToday ? 'today-cell' : '' ?>">
                                                    <input type="number" step="any" class="wk-input wk-in" data-id="<?= $cId ?>" data-day="<?= $d ?>" name="weekly_stocks[<?= $cId ?>][in_qty]" value="<?= $cell['in_qty'] == 0 ? '' : $cell['in_qty'] ?>" placeholder="0">
                                                </td>
                                                <td class="<?= $isToday ? 'today-cell' : '' ?>">
                                                    <input type="number" step="any" class="wk-input wk-out" data-id="<?= $cId ?>" data-day="<?= $d ?>" name="weekly_stocks[<?= $cId ?>][out_qty]" value="<?= $cell['out_qty'] == 0 ? '' : $cell['out_qty'] ?>" placeholder="0">
                                                </td>
                                                <td class="day-end-border <?= $isToday ? 'today-cell' : '' ?>">
                                                    <input type="number" step="any" class="wk-input wk-total input-total" data-id="<?= $cId ?>" data-day="<?= $d ?>" name="weekly_stocks[<?= $cId ?>][total_qty]" value="<?= $cell['total_qty'] == 0 ? '' : $cell['total_qty'] ?>" placeholder="0">
                                                </td>
                                            <?php endfor; ?>

                                            <td>
                                                <a href="stok_mingguan.php?week_start=<?= urlencode($weekStartDate) ?>&action=delete_item&cat=<?= urlencode($cat) ?>&item=<?= urlencode($name) ?>" class="btn-danger" onclick="return confirm('Hapus item ini?')">
                                                    Hapus
                                                </a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="24" style="padding: 40px; color: #777; font-style: italic;">
                                            Belum ada data stok showcase untuk minggu ini. Silakan tambahkan item melalui form <strong>Tambah Item Showcase Prasmanan (Mingguan)</strong> di atas.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <?php if (!empty($weeklyMatrix)): ?>
                        <div style="margin-top: 25px; text-align: right;">
                            <button type="submit" class="btn" style="padding: 13px 30px; font-size: 15px;">
                                <svg viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                                Simpan Perubahan Mingguan (Senin – Minggu)
                            </button>
                        </div>
                    <?php endif; ?>
                </form>
            </div>
        </div>
    </div>

        <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/admin_stok_mingguan.js"></script>
    <script src="../assets/js/session_heartbeat.js"></script>
</body>
</html>