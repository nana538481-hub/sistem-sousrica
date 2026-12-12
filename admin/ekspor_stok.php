<?php
/*
|--------------------------------------------------------------------------
| PROTEKSI HALAMAN ADMIN + SESSION TIMEOUT 30 MENIT
|--------------------------------------------------------------------------
| Halaman hanya dapat diakses oleh pengguna yang sudah login
| dan memiliki role admin.
*/

$batas_waktu_inaktif = 1800; // 30 menit

if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.gc_maxlifetime', (string) $batas_waktu_inaktif);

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

// Pastikan pengguna sudah login.
if (!isset($_SESSION["id"])) {
    header("Location: ../login.php");
    exit;
}

// Pastikan pengguna memiliki role admin.
if (
    !isset($_SESSION["role"]) ||
    $_SESSION["role"] !== "admin"
) {
    header("Location: ../login.php");
    exit;
}

// Periksa batas waktu aktivitas terakhir.
$waktu_sekarang = time();

if (
    isset($_SESSION["last_activity"]) &&
    ($waktu_sekarang - (int) $_SESSION["last_activity"]) >= $batas_waktu_inaktif
) {
    // Hapus seluruh data session.
    $_SESSION = [];

    // Hapus cookie session.
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            $waktu_sekarang - 42000,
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

// Perbarui aktivitas terakhir pengguna.
$_SESSION["last_activity"] = $waktu_sekarang;

require_once "../config/koneksi.php";
require_once "../vendor/autoload.php";

$tanggal = $_GET["tanggal"] ?? date("Y-m-d");

// Ambil data dari database
$query = mysqli_prepare($koneksi, "SELECT lokasi, nama_barang, jumlah FROM stok_mingguan WHERE tanggal=? ORDER BY id ASC");
mysqli_stmt_bind_param($query, "s", $tanggal);
mysqli_stmt_execute($query);
$result = mysqli_stmt_get_result($query);

$dataStok = [];
while ($row = mysqli_fetch_assoc($result)) {
    $dataStok[$row["lokasi"]][] = $row;
}
mysqli_stmt_close($query);

// Buat Spreadsheet baru
$spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
$sheet = $spreadsheet->getActiveSheet();
$sheet->setTitle('Stok Mingguan');

// 1. Judul Utama di atas
$sheet->setCellValue('A1', 'stok bahan makanan mingguan  ' . date('d F Y', strtotime($tanggal)));
$sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

// Urutan layout kolom horizontal persis Excel Sousrica
// Setiap blok lokasi membutuhkan 3 kolom (Contoh: A, B, C untuk Dapur Belakang; D, E, F untuk Freezer Belakang, dst.)
$blokLokasi = [
    "Dapur Belakang"        => 'A',
    "TOTAL (Dapur Belakang)" => 'D', // Tabel khusus TOTAL di bawah dapur belakang
    "Freezer Belakang"      => 'G',
    "Bumbu Dapur Belakang"  => 'J',
    "Dapur Depan"           => 'M',
    "Freezer Depan"         => 'P',
    "Packingan"             => 'S',
    "Showcase"              => 'V'
];

foreach ($blokLokasi as $namaLokasi => $startCol) {
    if (!isset($dataStok[$namaLokasi])) continue;

    $colNo     = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($startCol);
    $colNama   = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colNo + 1);
    $colTotal  = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($colNo + 2);

    $headerRow = 3;

    // Jika ini adalah tabel TOTAL (khusus tanpa kolom nomor)
    if ($namaLokasi === "TOTAL (Dapur Belakang)") {
        $sheet->mergeCells("{$colNama}{$headerRow}:{$colTotal}{$headerRow}");
        $sheet->setCellValue("{$colNama}{$headerRow}", "TOTAL");
        $sheet->getStyle("{$colNama}{$headerRow}:{$colTotal}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '000000']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ]);

        $subRow = 4;
        foreach ($dataStok[$namaLokasi] as $item) {
            $sheet->setCellValue("{$colNama}{$subRow}", $item['nama_barang']);
            $sheet->setCellValue("{$colTotal}{$subRow}", $item['jumlah']);

            $sheet->getStyle("{$colNama}{$subRow}:{$colTotal}{$subRow}")->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
            ]);
            $subRow++;
        }
    }
    else {
        // Header Lokasi Standar (Merge 3 kolom ke samping)
        $sheet->mergeCells("{$startCol}{$headerRow}:{$colTotal}{$headerRow}");
        $sheet->setCellValue("{$startCol}{$headerRow}", strtoupper($namaLokasi));
        $sheet->getStyle("{$startCol}{$headerRow}:{$colTotal}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => '7B1E1E']],
            'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ]);

        // Sub Header Kolom (nama | total)
        $subHeaderRow = 4;
        $sheet->setCellValue("{$startCol}{$subHeaderRow}", 'nama');
        $sheet->setCellValue("{$colNama}{$subHeaderRow}", 'total');
        // Kosongkan kolom pertama untuk nomor/hiasan jika diperlukan, atau jadikan label nama & total
        $sheet->mergeCells("{$colNama}{$subHeaderRow}:{$colTotal}{$subHeaderRow}");

        // Agar persis seperti gambar excel: kolom 1 (nama), kolom 2-3 (total)
        $sheet->setCellValue("{$startCol}{$subHeaderRow}", 'nama');
        $sheet->setCellValue("{$colNama}{$subHeaderRow}", 'total');

        $sheet->getStyle("{$startCol}{$subHeaderRow}:{$colTotal}{$subHeaderRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']],
            'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
        ]);

        $subRow = 5;
        foreach ($dataStok[$namaLokasi] as $item) {
            $sheet->setCellValue("{$startCol}{$subRow}", $item['nama_barang']);
            $sheet->setCellValue("{$colNama}{$subRow}", $item['jumlah']);

            // Border tipis sel
            $sheet->getStyle("{$startCol}{$subRow}:{$colTotal}{$subRow}")->applyFromArray([
                'borders' => ['allBorders' => ['borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN]]
            ]);
            $subRow++;
        }
    }
}

// Output file download Excel
$filename = "Stok_Bahan_Makanan_Mingguan_" . $tanggal . ".xlsx";
header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Cache-Control: max-age=0');

$writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
$writer->save('php://output');
exit;