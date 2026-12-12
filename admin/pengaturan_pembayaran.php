<?php
session_start();

// ============================================================
// PROTEKSI AKSES LANGSUNG, VALIDASI LOGIN ADMIN & SESI 30 MENIT
// ============================================================
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

if (!isset($_SESSION["id"]) || empty($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "admin") {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

if (isset($_SESSION["last_activity"]) && (time() - (int)$_SESSION["last_activity"]) > $batasWaktuSesi) {
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            "",
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }
    session_destroy();
    header("Location: ../login.php?timeout=1");
    exit;
}

$_SESSION["last_activity"] = time();

require_once "../config/koneksi.php";

$namaAdmin = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Administrator";

// Folder penyimpanan gambar QRIS
$folderQRIS = __DIR__ . "/../assets/images/qris/";
$folderQRISWeb = "../assets/images/qris/";

// Buat folder jika belum tersedia
if (!is_dir($folderQRIS)) {
    mkdir($folderQRIS, 0755, true);
}

// Tabel pengaturan pembayaran
mysqli_query($koneksi, "
    CREATE TABLE IF NOT EXISTS payment_settings (
        setting_key VARCHAR(50) PRIMARY KEY,
        setting_value VARCHAR(255) NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP
    )
");

// Ambil gambar QRIS yang sedang digunakan
$qrisAktif = "";

$result = mysqli_query(
    $koneksi,
    "SELECT setting_value
     FROM payment_settings
     WHERE setting_key = 'qris_image'
     LIMIT 1"
);

if ($result && mysqli_num_rows($result) > 0) {
    $row = mysqli_fetch_assoc($result);
    $qrisAktif = $row["setting_value"];
}

$pesan = "";
$jenisPesan = "error";

// Proses unggah QRIS
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (
        !isset($_POST["csrf_token"], $_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $pesan = "Permintaan tidak valid. Silakan muat ulang halaman.";
    } elseif (
        !isset($_FILES["qris_image"]) ||
        $_FILES["qris_image"]["error"] !== UPLOAD_ERR_OK
    ) {
        $pesan = "Pilih gambar QRIS terlebih dahulu.";
    } else {
        $file = $_FILES["qris_image"];
        $maksUkuran = 5 * 1024 * 1024; // Batas ukuran 5 MB

        if ($file["size"] > $maksUkuran) {
            $pesan = "Ukuran gambar maksimal 5 MB.";
        } elseif (!is_uploaded_file($file["tmp_name"])) {
            $pesan = "File unggahan tidak valid.";
        } else {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($file["tmp_name"]);

            $tipeDiizinkan = [
                "image/jpeg" => "jpg",
                "image/png"  => "png",
                "image/webp" => "webp"
            ];

            $infoGambar = @getimagesize($file["tmp_name"]);

            if (
                !isset($tipeDiizinkan[$mime]) ||
                $infoGambar === false ||
                $infoGambar["mime"] !== $mime
            ) {
                $pesan = "Format tidak valid. Gunakan PNG, JPG, atau WebP.";
            } else {
                $ekstensi = $tipeDiizinkan[$mime];
                $namaFile = "qris_" . bin2hex(random_bytes(12)) . "." . $ekstensi;
                $tujuan = $folderQRIS . $namaFile;

                if (move_uploaded_file($file["tmp_name"], $tujuan)) {
                    $stmt = mysqli_prepare(
                        $koneksi,
                        "INSERT INTO payment_settings
                            (setting_key, setting_value)
                         VALUES ('qris_image', ?)
                         ON DUPLICATE KEY UPDATE
                            setting_value = VALUES(setting_value)"
                    );

                    mysqli_stmt_bind_param($stmt, "s", $namaFile);

                    if (mysqli_stmt_execute($stmt)) {
                        // Hapus file QRIS lama jika ada file fisik lama agar server tidak menumpuk sampah gambar
                        if (!empty($qrisAktif) && file_exists($folderQRIS . $qrisAktif)) {
                            @unlink($folderQRIS . $qrisAktif);
                        }

                        $qrisAktif = $namaFile;
                        $pesan = "Gambar QRIS berhasil diperbarui.";
                        $jenisPesan = "success";
                    } else {
                        @unlink($tujuan);
                        $pesan = "Gambar gagal disimpan ke pengaturan database.";
                    }

                    mysqli_stmt_close($stmt);
                } else {
                    $pesan = "Gagal mengunggah gambar. Periksa izin folder.";
                }
            }
        }
    }
}

// Token keamanan formulir
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Pembayaran - Sousrica</title>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_pengaturan_pembayaran.css">
</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <main class="main-content">
        <div class="page-header">
            <div class="page-title">
                <h1>Pengaturan Pembayaran</h1>
                <p>Kelola QRIS dan metode pembayaran operasional restoran Sousrica.</p>
            </div>
        </div>

        <?php if ($pesan !== ""): ?>
            <div class="message <?= $jenisPesan === "success" ? "success" : "error" ?>">
                <?= htmlspecialchars($pesan, ENT_QUOTES, "UTF-8") ?>
            </div>
        <?php endif; ?>

        <!-- LAYOUT UTAMA 2 KOLOM -->
        <div class="payment-layout">
            
            <!-- KOLOM KIRI: FORM & PREVIEW QRIS -->
            <section class="card">
                <h3>QRIS Restoran</h3>

                <p class="description">
                    Gambar QRIS ini akan digunakan untuk pembayaran pelanggan di sistem restoran. 
                    Admin dapat memperbarui gambar apabila terdapat perubahan QRIS resmi.
                </p>

                <div class="preview">
                    <?php if ($qrisAktif !== ""): ?>
                        <img
                            src="<?= htmlspecialchars(
                                $folderQRISWeb . rawurlencode($qrisAktif),
                                ENT_QUOTES,
                                "UTF-8"
                            ) ?>?v=<?= @filemtime(
                                $folderQRIS . $qrisAktif
                            ) ?>"
                            alt="QRIS pembayaran Sousrica"
                        >
                    <?php else: ?>
                        <div class="empty">
                            <div style="font-size: 34px; margin-bottom: 6px;">📷</div>
                            <strong>Belum ada gambar QRIS</strong>
                            <br>
                            Silakan unggah gambar QRIS untuk mulai mengaktifkannya.
                        </div>
                    <?php endif; ?>
                </div>

                <form method="POST" enctype="multipart/form-data">
                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= htmlspecialchars(
                            $_SESSION["csrf_token"],
                            ENT_QUOTES,
                            "UTF-8"
                        ) ?>"
                    >

                    <label for="qris_image">
                        <?= $qrisAktif !== ""
                            ? "Ganti Gambar QRIS"
                            : "Unggah Gambar QRIS Baru" ?>
                    </label>

                    <input
                        type="file"
                        name="qris_image"
                        id="qris_image"
                        accept=".png,.jpg,.jpeg,.webp,image/png,image/jpeg,image/webp"
                        required
                    >

                    <p class="hint">
                        Format yang diizinkan: PNG, JPG, atau WebP. Ukuran file maksimal 5 MB.
                    </p>

                    <button type="submit">
                        Simpan Perubahan QRIS
                    </button>
                </form>
            </section>

            <!-- KOLOM KANAN: PANEL INFORMASI & PANDUAN INTERAKTIF -->
            <div class="info-panel">
                <h3><span></span> Informasi Sistem Pembayaran</h3>
                <p>
                    Pastikan kode QRIS yang diunggah adalah QRIS resmi merchant Sousrica yang valid agar transaksi pembayaran pelanggan dapat diproses secara real-time.
                </p>

                <ul class="info-list">
                    <li class="info-item">
                        <span class="icon"></span>
                        <span><b>Keamanan Data:</b> File gambar lama akan otomatis dihapus oleh server ketika Anda memperbarui dengan QRIS yang baru.</span>
                    </li>
                    <li class="info-item">
                        <span class="icon"></span>
                        <span><b>Akses Pelanggan:</b> QRIS ini akan langsung tampil secara otomatis pada halaman pembayaran kasir dan pesanan pelanggan.</span>
                    </li>
                    <li class="info-item">
                        <span class="icon"></span>
                        <span><b>Rekomendasi Format:</b> Gunakan file beresolusi tinggi (PNG atau JPG) dengan rasio kotak agar hasil pindaian tajam dan akurat.</span>
                    </li>
                </ul>

                <div class="status-badge">
                    <div class="status-dot"></div>
                    <span>Status Gateway QRIS: <?= $qrisAktif !== "" ? "Aktif & Siap Digunakan" : "Menunggu Unggahan QRIS" ?></span>
                </div>
            </div>

        </div>
    </main>

        <script src="../assets/js/sidebar.js"></script>
</body>
</html>