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
$judul = "Rekap Stok Mingguan";

$pesan = "";
$error = "";

// ============================================================
// 2. DAFTAR LOKASI STOK
// ============================================================
$daftarLokasi = [
    "Dapur Belakang",
    "Freezer Belakang",
    "Bumbu Dapur Belakang",
    "Dapur Depan",
    "Freezer Depan",
    "Packingan",
    "Showcase"
];

$lokasiTotal = "TOTAL Dapur Belakang";
$pilihanLokasi = array_merge($daftarLokasi, [$lokasiTotal]);

// ============================================================
// 3. FUNGSI ESCAPE HTML
// ============================================================
function h($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

// ============================================================
// 3b. FUNGSI TAMPILAN DAFTAR STOK PER LOKASI
// ============================================================
function tampilkanDaftarStok(
    $namaLokasi,
    $barangList,
    $tanggal,
    $placeholder = "Jumlah stok",
    $pesanKosong = "Belum ada barang. Silakan tambahkan melalui form di atas.",
    $konfirmasi = "Hapus barang ini dari rekap?",
    $isTotal = false
) {
    $jumlahBarang = count($barangList);
    $kelasKartu = $isTotal ? "location-card is-total" : "location-card";
    ?>
    <div class="<?= $kelasKartu ?>">

        <div class="location-header">
            <div class="location-title">
                <span class="location-icon">
                    <svg viewBox="0 0 24 24">
                        <path d="M3 7l9-4 9 4-9 4-9-4z"></path>
                        <path d="M3 7v10l9 4 9-4V7"></path>
                        <path d="M12 11v10"></path>
                    </svg>
                </span>
                <span><?= h($namaLokasi) ?></span>
            </div>

            <span class="location-count">
                <?= (int)$jumlahBarang ?> barang
            </span>
        </div>

        <?php if (empty($barangList)): ?>

            <div class="stok-kosong">
                <svg viewBox="0 0 24 24">
                    <path d="M21 8l-9-5-9 5v8l9 5 9-5V8z"></path>
                    <path d="M3 8l9 5 9-5"></path>
                    <path d="M12 13v8"></path>
                </svg>
                <span><?= h($pesanKosong) ?></span>
            </div>

        <?php else: ?>

            <div class="stok-head">
                <div>No</div>
                <div>Nama Barang</div>
                <div>Jumlah Stok</div>
                <div class="text-right">Aksi</div>
            </div>

            <div class="stok-list">

                <?php foreach ($barangList as $index => $barang): ?>

                    <div class="stok-item">

                        <!-- NOMOR -->
                        <div class="stok-no">
                            <span><?= $index + 1 ?></span>
                        </div>

                        <!-- NAMA BARANG -->
                        <div class="stok-nama">
                            <?= h($barang["nama_barang"]) ?>
                        </div>

                        <!-- JUMLAH STOK -->
                        <div class="stok-jumlah">

                            <input type="text"
                                   class="auto-save-stok"
                                   data-id="<?= (int)$barang["id"] ?>"
                                   value="<?= h($barang["jumlah"]) ?>"
                                   placeholder="<?= h($placeholder) ?>">

                            <span class="save-badge"
                                  id="badge-<?= (int)$barang["id"] ?>">
                                ✓ Tersimpan
                            </span>

                        </div>

                        <!-- HAPUS -->
                        <div class="stok-aksi">

                            <a class="btn-danger"
                               href="rekap_stok.php?tanggal=<?= urlencode($tanggal) ?>&hapus=<?= (int)$barang["id"] ?>"
                               onclick="return confirm('<?= h($konfirmasi) ?>')">
                                Hapus
                            </a>

                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </div>
    <?php
}

// ============================================================
// 4. VALIDASI TANGGAL
// ============================================================
$tanggal = trim($_GET["tanggal"] ?? date("Y-m-d"));

$dateObj = DateTime::createFromFormat("!Y-m-d", $tanggal);

if (!$dateObj || $dateObj->format("Y-m-d") !== $tanggal) {
    $tanggal = date("Y-m-d");
}

// ============================================================
// 5. PASTIKAN TABEL STOK MINGGUAN TERSEDIA
// ============================================================
$cekTabel = mysqli_query($koneksi, "SHOW TABLES LIKE 'stok_mingguan'");

if (!$cekTabel || mysqli_num_rows($cekTabel) === 0) {
    die("Tabel stok_mingguan belum tersedia di database.");
}

// ============================================================
// 5b. EKSPOR KE EXCEL (SESUAI TEMPLATE STOK MINGGUAN)
// ============================================================
if (isset($_GET["ekspor"]) && $_GET["ekspor"] === "excel") {
    $queryEkspor = mysqli_prepare(
        $koneksi,
        "SELECT lokasi, nama_barang, jumlah
         FROM stok_mingguan
         WHERE tanggal=?
         ORDER BY id ASC"
    );

    $dataEkspor = [];
    if ($queryEkspor) {
        mysqli_stmt_bind_param($queryEkspor, "s", $tanggal);
        mysqli_stmt_execute($queryEkspor);
        $resEkspor = mysqli_stmt_get_result($queryEkspor);
        while ($rowEkspor = mysqli_fetch_assoc($resEkspor)) {
            $dataEkspor[$rowEkspor["lokasi"]][] = $rowEkspor;
        }
        mysqli_stmt_close($queryEkspor);
    }

    $bulanIndo = [
        1 => "Januari",
        2 => "Februari",
        3 => "Maret",
        4 => "April",
        5 => "Mei",
        6 => "Juni",
        7 => "Juli",
        8 => "Agustus",
        9 => "September",
        10 => "Oktober",
        11 => "November",
        12 => "Desember"
    ];
    $tsTanggal = strtotime($tanggal);
    $tanggalTeks = date("j", $tsTanggal) . " " . $bulanIndo[(int)date("n", $tsTanggal)] . " " . date("Y", $tsTanggal);

    $blokExcel = [
        [
            'db'    => ['Dapur Belakang'],
            'label' => 'dapur belakang',
            'warna' => 'D9E1F2'
        ],
        [
            'db'    => ['Freezer Belakang', 'Frezzer Belakang'],
            'label' => 'frezzer belakang',
            'warna' => 'D9E1F2'
        ],
        [
            'db'    => ['Bumbu Dapur Belakang'],
            'label' => 'bumbu dapur belakang',
            'warna' => 'D9E1F2'
        ],
        [
            'db'    => ['Dapur Depan'],
            'label' => 'dapur depan',
            'warna' => 'D9E1F2'
        ],
        [
            'db'    => ['Freezer Depan'],
            'label' => 'freezer depan',
            'warna' => 'D9E1F2'
        ],
        [
            'db'    => ['Packingan'],
            'label' => 'packingan',
            'warna' => 'D9E1F2'
        ],
        [
            'db'    => ['Showcase'],
            'label' => 'showcase ',
            'warna' => 'D9E1F2'
        ]
    ];

    $itemsPerKolom = [];
    $maxBarisItem = 0;

    foreach ($blokExcel as $idxBlok => $blok) {
        $items = [];
        foreach ($blok['db'] as $aliasLokasi) {
            if (!empty($dataEkspor[$aliasLokasi])) {
                foreach ($dataEkspor[$aliasLokasi] as $itemRow) {
                    $items[] = $itemRow;
                }
            }
        }
        $itemsPerKolom[$idxBlok] = $items;
        if (count($items) > $maxBarisItem) {
            $maxBarisItem = count($items);
        }
    }

    $itemsTotalEkspor = [];
    foreach (['TOTAL Dapur Belakang', 'TOTAL (Dapur Belakang)', 'TOTAL'] as $aliasTotal) {
        if (!empty($dataEkspor[$aliasTotal])) {
            foreach ($dataEkspor[$aliasTotal] as $totalRow) {
                $itemsTotalEkspor[] = $totalRow;
            }
        }
    }

    $autoloadPath = dirname(__DIR__) . "/vendor/autoload.php";
    if (file_exists($autoloadPath)) {
        require_once $autoloadPath;
    }

    if (class_exists('\PhpOffice\PhpSpreadsheet\Spreadsheet')) {
        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Sheet1');

        $sheet->mergeCells('A1:N2');
        $sheet->setCellValue('A1', 'stok bahan makanan mingguan  ' . $tanggalTeks);
        $sheet->getStyle('A1:N2')->getFont()->setName('Calibri')->setBold(true)->setSize(11);
        $sheet->getStyle('A1:N2')->getAlignment()
            ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
            ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);

        $styleBorderTipis = [
            'borders' => [
                'allBorders' => [
                    'borderStyle' => \PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN,
                    'color' => ['rgb' => '000000']
                ]
            ]
        ];

        $kolomPasangan = [
            ['A', 'B'],
            ['C', 'D'],
            ['E', 'F'],
            ['G', 'H'],
            ['I', 'J'],
            ['K', 'L'],
            ['M', 'N']
        ];

        $barisTerakhirKolomA = 4;

        foreach ($blokExcel as $idxBlok => $blok) {
            [$colNama, $colTotal] = $kolomPasangan[$idxBlok];

            $sheet->mergeCells("{$colNama}3:{$colTotal}3");
            $sheet->setCellValue("{$colNama}3", $blok['label']);
            $sheet->getStyle("{$colNama}3:{$colTotal}3")->applyFromArray([
                'font' => [
                    'name' => 'Calibri',
                    'bold' => true,
                    'size' => 11,
                    'color' => ['rgb' => '000000']
                ],
                'fill' => [
                    'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                    'startColor' => ['rgb' => $blok['warna']]
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ] + $styleBorderTipis);

            $sheet->setCellValue("{$colNama}4", 'nama');
            $sheet->setCellValue("{$colTotal}4", 'total');
            $sheet->getStyle("{$colNama}4:{$colTotal}4")->applyFromArray([
                'font' => [
                    'name' => 'Calibri',
                    'bold' => true,
                    'size' => 11,
                    'color' => ['rgb' => '000000']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ] + $styleBorderTipis);

            $barisData = 5;
            foreach ($itemsPerKolom[$idxBlok] as $itemRow) {
                $rawJumlah = $itemRow['jumlah'];
                $valJumlah = (is_numeric($rawJumlah) && !preg_match('/^0\d+/', (string)$rawJumlah))
                    ? ((float)$rawJumlah == (int)$rawJumlah ? (int)$rawJumlah : (float)$rawJumlah)
                    : $rawJumlah;

                $sheet->setCellValue("{$colNama}{$barisData}", $itemRow['nama_barang']);
                $sheet->setCellValue("{$colTotal}{$barisData}", $valJumlah);

                $sheet->getStyle("{$colNama}{$barisData}")->applyFromArray([
                    'font' => ['name' => 'Calibri', 'size' => 11],
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT]
                ] + $styleBorderTipis);

                $sheet->getStyle("{$colTotal}{$barisData}")->applyFromArray([
                    'font' => ['name' => 'Calibri', 'size' => 11],
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]
                ] + $styleBorderTipis);

                $barisData++;
            }

            if ($colNama === 'A') {
                $barisTerakhirKolomA = max($barisTerakhirKolomA, $barisData - 1);
            }
        }

        if (!empty($itemsTotalEkspor)) {
            $barisHeaderTotal = max($barisTerakhirKolomA + 8, 25);

            $sheet->mergeCells("A{$barisHeaderTotal}:B{$barisHeaderTotal}");
            $sheet->setCellValue("A{$barisHeaderTotal}", "TOTAL");
            $sheet->getStyle("A{$barisHeaderTotal}:B{$barisHeaderTotal}")->applyFromArray([
                'font' => [
                    'name' => 'Calibri',
                    'bold' => true,
                    'size' => 11,
                    'color' => ['rgb' => '000000']
                ],
                'alignment' => [
                    'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                    'vertical'   => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER
                ]
            ] + $styleBorderTipis);

            $barisItemTotal = $barisHeaderTotal + 1;
            foreach ($itemsTotalEkspor as $totalRow) {
                $rawJml = $totalRow['jumlah'];
                $valJml = (is_numeric($rawJml) && !preg_match('/^0\d+/', (string)$rawJml))
                    ? ((float)$rawJml == (int)$rawJml ? (int)$rawJml : (float)$rawJml)
                    : $rawJml;

                $sheet->setCellValue("A{$barisItemTotal}", $totalRow['nama_barang']);
                $sheet->setCellValue("B{$barisItemTotal}", $valJml);

                $sheet->getStyle("A{$barisItemTotal}")->applyFromArray([
                    'font' => ['name' => 'Calibri', 'size' => 11],
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_LEFT]
                ] + $styleBorderTipis);

                $sheet->getStyle("B{$barisItemTotal}")->applyFromArray([
                    'font' => ['name' => 'Calibri', 'size' => 11],
                    'alignment' => ['horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER]
                ] + $styleBorderTipis);

                $barisItemTotal++;
            }
        }

        foreach (range('A', 'N') as $hurufKolom) {
            $sheet->getColumnDimension($hurufKolom)->setAutoSize(true);
        }

        $namaFileExcel = "STOK_MINGGUAN_" . strtoupper(str_replace(' ', '_', $tanggalTeks)) . ".xlsx";
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $namaFileExcel . '"');
        header('Cache-Control: max-age=0');

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);
        $writer->save('php://output');
        exit;
    }

    $namaFileXls = "STOK_MINGGUAN_" . strtoupper(str_replace(' ', '_', $tanggalTeks)) . ".xls";
    header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
    header("Content-Disposition: attachment; filename=\"" . $namaFileXls . "\"");
    header("Cache-Control: max-age=0");

    echo "\xEF\xBB\xBF";
    echo "<html><head><meta charset=\"UTF-8\"><style>";
    echo "body { font-family: Calibri, Arial, sans-serif; font-size: 11pt; }";
    echo "table { border-collapse: collapse; }";
    echo "td, th { border: 0.5pt solid #000000; padding: 3px 6px; font-family: Calibri, Arial, sans-serif; font-size: 11pt; }";
    echo ".no-border { border: none !important; }";
    echo ".judul-utama { border: none !important; font-weight: bold; text-align: center; vertical-align: middle; }";
    echo ".hdr-lokasi { font-weight: bold; text-align: center; vertical-align: middle; color: #000000; }";
    echo ".hdr-sub { font-weight: bold; text-align: center; vertical-align: middle; color: #000000; }";
    echo ".item-nama { text-align: left; }";
    echo ".item-angka { text-align: center; }";
    echo ".item-teks { text-align: center; }";
    echo "</style></head><body><table>";

    for ($r = 0; $r < 2; $r++) {
        echo "<tr>";
        for ($c = 0; $c < 14; $c++) {
            if ($r === 0 && $c === 0) {
                echo "<td rowspan=\"2\" colspan=\"14\" class=\"judul-utama\">" . h("stok bahan makanan mingguan  " . $tanggalTeks) . "</td>";
                break;
            }
            if ($r === 1) {
                break;
            }
        }
        echo "</tr>";
    }

    echo "<tr>";
    foreach ($blokExcel as $blok) {
        echo "<th colspan=\"2\" class=\"hdr-lokasi\" style=\"background-color: #" . $blok['warna'] . ";\">" . h($blok['label']) . "</th>";
    }
    echo "</tr>";

    echo "<tr>";
    foreach ($blokExcel as $blok) {
        echo "<th class=\"hdr-sub\">nama</th><th class=\"hdr-sub\">total</th>";
    }
    echo "</tr>";

    for ($i = 0; $i < $maxBarisItem; $i++) {
        echo "<tr>";
        foreach ($blokExcel as $idxBlok => $blok) {
            $rowItem = $itemsPerKolom[$idxBlok][$i] ?? null;
            if ($rowItem) {
                $rawJml = trim((string)$rowItem['jumlah']);
                $isAngka = ($rawJml !== '' && is_numeric($rawJml) && !preg_match('/^0\d+/', $rawJml));
                $kelasJml = ($rawJml === '') ? 'item-nama' : ($isAngka ? 'item-angka' : 'item-teks');

                echo "<td class=\"item-nama\">" . h($rowItem['nama_barang']) . "</td>";
                echo "<td class=\"" . $kelasJml . "\">" . h($rowItem['jumlah']) . "</td>";
            } else {
                echo "<td class=\"no-border\"></td>";
                echo "<td class=\"no-border\"></td>";
            }
        }
        echo "</tr>";
    }

    if (!empty($itemsTotalEkspor)) {
        $barisSaatIni = 4 + $maxBarisItem;
        $targetBarisTotal = max($barisSaatIni + 8, 25);
        $jumlahBarisKosong = max(0, $targetBarisTotal - $barisSaatIni - 1);

        for ($k = 0; $k < $jumlahBarisKosong; $k++) {
            echo "<tr>";
            for ($c = 0; $c < 14; $c++) {
                echo "<td class=\"no-border\"></td>";
            }
            echo "</tr>";
        }

        echo "<tr>";
        echo "<th colspan=\"2\" class=\"hdr-sub\">TOTAL</th>";
        for ($c = 2; $c < 14; $c++) {
            echo "<td class=\"no-border\"></td>";
        }
        echo "</tr>";

        foreach ($itemsTotalEkspor as $totalRow) {
            $rawJml = trim((string)$totalRow['jumlah']);
            $isAngka = ($rawJml !== '' && is_numeric($rawJml) && !preg_match('/^0\d+/', $rawJml));
            $kelasJml = ($rawJml === '') ? 'item-nama' : ($isAngka ? 'item-angka' : 'item-teks');

            echo "<tr>";
            echo "<td class=\"item-nama\">" . h($totalRow['nama_barang']) . "</td>";
            echo "<td class=\"" . $kelasJml . "\">" . h($totalRow['jumlah']) . "</td>";
            for ($c = 2; $c < 14; $c++) {
                echo "<td class=\"no-border\"></td>";
            }
            echo "</tr>";
        }
    }

    echo "</table></body></html>";
    exit;
}

// ============================================================
// 6. AUTO-SAVE JUMLAH STOK (AJAX)
// ============================================================
if (isset($_POST["ajax_update_stok"])) {
    header("Content-Type: application/json; charset=UTF-8");

    $id = (int)($_POST["id"] ?? 0);
    $jumlah = trim($_POST["jumlah"] ?? "");
    $tglAjax = trim($_POST["tanggal"] ?? "");

    if ($id <= 0 || $tglAjax !== $tanggal) {
        echo json_encode(["status" => "error"]);
        exit;
    }

    $update = mysqli_prepare(
        $koneksi,
        "UPDATE stok_mingguan
         SET jumlah=?
         WHERE id=? AND tanggal=?"
    );

    if (!$update) {
        echo json_encode(["status" => "error"]);
        exit;
    }

    mysqli_stmt_bind_param($update, "sis", $jumlah, $id, $tglAjax);

    $berhasil = mysqli_stmt_execute($update);

    mysqli_stmt_close($update);

    echo json_encode([
        "status" => $berhasil ? "ok" : "error"
    ]);
    exit;
}

// ============================================================
// 7. TAMBAH BARANG MANUAL
// ============================================================
if (isset($_POST["tambah_barang"])) {

    $lokasiBaru = trim($_POST["lokasi"] ?? "");
    $namaBarang = trim($_POST["nama_barang"] ?? "");
    $jumlahBaru = trim($_POST["jumlah_baru"] ?? "");

    if (
        $lokasiBaru !== "" &&
        in_array($lokasiBaru, $pilihanLokasi, true) &&
        $namaBarang !== ""
    ) {

        // Cek barang yang sama pada tanggal dan lokasi yang sama
        $cekAda = mysqli_prepare(
            $koneksi,
            "SELECT id
             FROM stok_mingguan
             WHERE tanggal=?
               AND lokasi=?
               AND LOWER(nama_barang)=LOWER(?)
             LIMIT 1"
        );

        if (!$cekAda) {
            $error = "Gagal memeriksa data barang.";
        } else {

            mysqli_stmt_bind_param(
                $cekAda,
                "sss",
                $tanggal,
                $lokasiBaru,
                $namaBarang
            );

            mysqli_stmt_execute($cekAda);
            mysqli_stmt_bind_result($cekAda, $idExisting);

            $sudahAda = mysqli_stmt_fetch($cekAda);

            mysqli_stmt_close($cekAda);

            if ($sudahAda && $idExisting) {

                // Barang sudah ada, perbarui jumlah
                $update = mysqli_prepare(
                    $koneksi,
                    "UPDATE stok_mingguan
                     SET jumlah=?
                     WHERE id=? AND tanggal=?"
                );

                if ($update) {
                    mysqli_stmt_bind_param(
                        $update,
                        "sis",
                        $jumlahBaru,
                        $idExisting,
                        $tanggal
                    );

                    if (mysqli_stmt_execute($update)) {
                        $pesan = "Barang sudah ada. Jumlah stok berhasil diperbarui.";
                    } else {
                        $error = "Gagal memperbarui jumlah stok.";
                    }

                    mysqli_stmt_close($update);
                } else {
                    $error = "Gagal menyiapkan pembaruan stok.";
                }

            } else {

                // Barang baru
                $insert = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO stok_mingguan
                     (tanggal, lokasi, nama_barang, jumlah)
                     VALUES (?, ?, ?, ?)"
                );

                if ($insert) {
                    mysqli_stmt_bind_param(
                        $insert,
                        "ssss",
                        $tanggal,
                        $lokasiBaru,
                        $namaBarang,
                        $jumlahBaru
                    );

                    if (mysqli_stmt_execute($insert)) {
                        $pesan = "Barang berhasil ditambahkan.";
                    } else {
                        $error = "Barang gagal ditambahkan.";
                    }

                    mysqli_stmt_close($insert);
                } else {
                    $error = "Gagal menyiapkan penambahan barang.";
                }
            }
        }

    } else {
        $error = "Lokasi dan nama barang wajib diisi dengan benar.";
    }
}

// ============================================================
// 8. SIMPAN REKAP STOK (TOMBOL SIMPAN)
// ============================================================
if (isset($_POST["simpan_stok"])) {

    $daftarJumlah = $_POST["jumlah"] ?? [];

    if (is_array($daftarJumlah)) {

        foreach ($daftarJumlah as $id => $jumlah) {

            $id = (int)$id;
            $jumlah = trim((string)$jumlah);

            if ($id <= 0) {
                continue;
            }

            $update = mysqli_prepare(
                $koneksi,
                "UPDATE stok_mingguan
                 SET jumlah=?
                 WHERE id=? AND tanggal=?"
            );

            if ($update) {
                mysqli_stmt_bind_param(
                    $update,
                    "sis",
                    $jumlah,
                    $id,
                    $tanggal
                );

                mysqli_stmt_execute($update);
                mysqli_stmt_close($update);
            }
        }
    }

    $pesan = "Rekap stok berhasil disimpan.";
}

// ============================================================
// 9. HAPUS BARANG
// ============================================================
if (isset($_GET["hapus"])) {

    $idHapus = (int)$_GET["hapus"];

    if ($idHapus > 0) {

        $hapus = mysqli_prepare(
            $koneksi,
            "DELETE FROM stok_mingguan
             WHERE id=? AND tanggal=?"
        );

        if ($hapus) {
            mysqli_stmt_bind_param(
                $hapus,
                "is",
                $idHapus,
                $tanggal
            );

            mysqli_stmt_execute($hapus);
            mysqli_stmt_close($hapus);
        }
    }

    header(
        "Location: rekap_stok.php?tanggal=" .
        urlencode($tanggal)
    );
    exit;
}

// ============================================================
// 10. AMBIL DATA STOK SESUAI TANGGAL
// ============================================================
$dataStok = [];

$query = mysqli_prepare(
    $koneksi,
    "SELECT id, lokasi, nama_barang, jumlah
     FROM stok_mingguan
     WHERE tanggal=?
     ORDER BY id ASC"
);

if ($query) {

    mysqli_stmt_bind_param($query, "s", $tanggal);
    mysqli_stmt_execute($query);

    $result = mysqli_stmt_get_result($query);

    while ($row = mysqli_fetch_assoc($result)) {
        $dataStok[$row["lokasi"]][] = $row;
    }

    mysqli_stmt_close($query);
}

// Pisahkan data TOTAL
$dataTotal = $dataStok[$lokasiTotal] ?? [];

?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title><?= h($judul) ?> - Sousrica</title>

<link rel="stylesheet" href="../assets/css/sidebar.css">
<link rel="stylesheet" href="../assets/css/admin_rekap_stok.css">
</head>

<body data-tanggal="<?= htmlspecialchars($tanggal, ENT_QUOTES, 'UTF-8') ?>">

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <main class="main-content">
        <div class="container">
            <a href="manajemen_stok.php" class="btn-kembali">&larr; Kembali ke Manajemen Stok</a>

            <?php if ($pesan !== ""): ?>
                <div class="alert success"><?= h($pesan) ?></div>
            <?php endif; ?>

            <?php if ($error !== ""): ?>
                <div class="alert error"><?= h($error) ?></div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header-flex">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><path d="M3 7l9-4 9 4-9 4-9-4z"></path><path d="M3 7v10l9 4 9-4V7"></path><path d="M12 11v10"></path></svg>
                    </div>
                    <div>
                        <h3><?= h($judul) ?></h3>
                        <p>Kelola dan perbarui rekap stok berdasarkan lokasi penyimpanan serta ekspor ke Excel.</p>
                    </div>
                </div>

                <form method="GET" action="rekap_stok.php" class="filter-bar">
                    <div>
                        <label for="tanggal_filter">Pilih Tanggal Rekap</label>
                        <input type="date" id="tanggal_filter" name="tanggal" value="<?= h($tanggal) ?>">
                    </div>
                    <button type="submit" class="btn">Tampilkan Tanggal</button>
                </form>
            </div>

            <div class="card">
                <div class="card-header-flex">
                    <div class="card-icon">
                        <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"></line><line x1="5" y1="12" x2="19" y2="12"></line></svg>
                    </div>
                    <div>
                        <h3>Tambah Barang ke Rekap</h3>
                        <p>Tambahkan atau perbarui item barang untuk tanggal <?= h($tanggal) ?>.</p>
                    </div>
                </div>

                <form method="POST" action="rekap_stok.php?tanggal=<?= urlencode($tanggal) ?>" class="form-grid">
                    <div>
                        <label for="lokasi_baru">Lokasi</label>
                        <select id="lokasi_baru" name="lokasi" required>
                            <?php foreach ($pilihanLokasi as $lok): ?>
                                <option value="<?= h($lok) ?>"><?= h($lok) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="nama_barang">Nama Barang</label>
                        <input type="text" id="nama_barang" name="nama_barang" placeholder="Contoh: Ayam Fillet" required>
                    </div>
                    <div>
                        <label for="jumlah_baru">Jumlah Stok</label>
                        <input type="text" id="jumlah_baru" name="jumlah_baru" placeholder="Contoh: 5 kg">
                    </div>
                    <button type="submit" name="tambah_barang" value="1" class="btn">+ Tambah</button>
                </form>
            </div>

            <?php foreach ($daftarLokasi as $lokasi): ?>
                <?php tampilkanDaftarStok($lokasi, $dataStok[$lokasi] ?? [], $tanggal); ?>
            <?php endforeach; ?>

            <?php tampilkanDaftarStok(
                $lokasiTotal,
                $dataTotal,
                $tanggal,
                "Jumlah total",
                "Belum ada ringkasan total untuk tanggal ini.",
                "Hapus item total ini dari rekap?",
                true
            ); ?>

            <div class="export-bottom-area">
                <div class="export-info">
                    <span class="status-dot"></span>
                    <span>Perubahan jumlah stok tersimpan otomatis saat Anda mengetik.</span>
                </div>
                <a href="rekap_stok.php?tanggal=<?= urlencode($tanggal) ?>&ekspor=excel" class="btn btn-excel">
                    Ekspor ke Excel
                </a>
            </div>
        </div>
    </main>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/admin_rekap_stok.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>
</body>
</html>