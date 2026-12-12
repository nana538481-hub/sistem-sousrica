<?php
/*
|--------------------------------------------------------------------------
| KELOLA EVENT PROMO - ADMIN SOUSRICA
|--------------------------------------------------------------------------
*/
session_start();

// ============================================================
// 1. PROTEKSI LOGIN ADMIN & TIMEOUT SESI 30 MENIT
// ============================================================
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

if (!isset($_SESSION["id"]) || ($_SESSION["role"] ?? "") !== "admin") {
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
$pesan = "";
$statusPesan = "success";

// Cek ketersediaan kolom tambahan di tabel event_promos
$adaKolomPoster = false;
$adaKolomMenuIds = false;
$cekKolom = mysqli_query($koneksi, "SHOW COLUMNS FROM event_promos");
if ($cekKolom) {
    while ($kol = mysqli_fetch_assoc($cekKolom)) {
        if (($kol['Field'] ?? '') === 'poster_image') {
            $adaKolomPoster = true;
        }
        if (($kol['Field'] ?? '') === 'menu_ids') {
            $adaKolomMenuIds = true;
        }
    }
}

// Ambil daftar menu aktif untuk dipilih admin sebagai menu promo
$daftarMenuPromo = [];
$queryMenuAktif = mysqli_query(
    $koneksi,
    "SELECT id, nama_menu, harga, foto
     FROM menus
     WHERE status = 'aktif'
     ORDER BY nama_menu ASC"
);
if ($queryMenuAktif) {
    while ($m = mysqli_fetch_assoc($queryMenuAktif)) {
        $daftarMenuPromo[] = $m;
    }
}

// Ambil data event saat ini sebelum proses update (untuk menjaga poster lama jika tidak upload baru)
$resSebelum = mysqli_query($koneksi, "SELECT * FROM event_promos WHERE id = 1 LIMIT 1");
$eventSebelum = $resSebelum ? mysqli_fetch_assoc($resSebelum) : null;

// Proses simpan data saat tombol update ditekan
if (isset($_POST['update_event'])) {

    $judul = trim($_POST['judul_event'] ?? '');
    $deskripsi = trim($_POST['deskripsi_event'] ?? '');
    $badge = trim($_POST['badge_text'] ?? '');
    $status = $_POST['status'] ?? 'nonaktif';

    $menuIdsDipilih = [];
    if (isset($_POST['menu_ids']) && is_array($_POST['menu_ids'])) {
        foreach ($_POST['menu_ids'] as $mid) {
            $idInt = (int) $mid;
            if ($idInt > 0 && !in_array($idInt, $menuIdsDipilih, true)) {
                $menuIdsDipilih[] = $idInt;
            }
        }
    }
    $menuIdsString = implode(',', $menuIdsDipilih);

    if (!in_array($status, ['aktif', 'nonaktif'], true)) {
        $status = 'nonaktif';
    }

    $posterBaru = $eventSebelum['poster_image'] ?? null;
    $uploadError = "";

    if ($adaKolomPoster && isset($_FILES['poster_image']) && ($_FILES['poster_image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $errCode = (int) $_FILES['poster_image']['error'];
        if ($errCode !== UPLOAD_ERR_OK) {
            $uploadError = "Gagal mengunggah gambar poster (kode error: $errCode).";
        } else {
            $tmpName = $_FILES['poster_image']['tmp_name'] ?? '';
            $ukuranFile = (int) ($_FILES['poster_image']['size'] ?? 0);
            $maxUkuran = 4 * 1024 * 1024; // 4 MB

            if ($ukuranFile <= 0 || $ukuranFile > $maxUkuran) {
                $uploadError = "Ukuran gambar poster maksimal 4 MB.";
            } else {
                $infoGambar = @getimagesize($tmpName);
                $mime = $infoGambar['mime'] ?? '';
                $ekstensiMap = [
                    'image/jpeg' => 'jpg',
                    'image/png'  => 'png',
                    'image/webp' => 'webp'
                ];

                if (!isset($ekstensiMap[$mime])) {
                    $uploadError = "Format poster harus JPG, PNG, atau WEBP.";
                } else {
                    $folderUpload = __DIR__ . "/../assets/images/promos";
                    if (!is_dir($folderUpload)) {
                        @mkdir($folderUpload, 0775, true);
                    }

                    $namaFileBaru = "promo_" . date("Ymd_His") . "_" . bin2hex(random_bytes(3)) . "." . $ekstensiMap[$mime];
                    $tujuanFile = $folderUpload . "/" . $namaFileBaru;

                    if (move_uploaded_file($tmpName, $tujuanFile)) {
                        if (!empty($posterBaru)) {
                            $fileLama = $folderUpload . "/" . basename((string) $posterBaru);
                            if (is_file($fileLama)) {
                                @unlink($fileLama);
                            }
                        }
                        $posterBaru = $namaFileBaru;
                    } else {
                        $uploadError = "Gagal menyimpan file poster ke folder ../assets/images/promos/.";
                    }
                }
            }
        }
    }

    if ($uploadError !== "") {
        $pesan = $uploadError;
        $statusPesan = "error";
    } elseif ($judul === "" || $deskripsi === "" || $badge === "") {
        $pesan = "Semua kolom event promo wajib diisi.";
        $statusPesan = "error";
    } else {

        $cek_event = mysqli_query(
            $koneksi,
            "SELECT id FROM event_promos WHERE id = 1"
        );

        if (!$cek_event) {
            $pesan = "Gagal memeriksa data event: " . mysqli_error($koneksi);
            $statusPesan = "error";

        } elseif (mysqli_num_rows($cek_event) == 0) {

            $pesan = "Data event ID 1 tidak ditemukan. Silakan periksa tabel event_promos.";
            $statusPesan = "error";

        } else {

            if ($adaKolomPoster && $adaKolomMenuIds) {
                $stmt_update = mysqli_prepare(
                    $koneksi,
                    "UPDATE event_promos
                     SET judul_event = ?,
                         deskripsi_event = ?,
                         badge_text = ?,
                         poster_image = ?,
                         menu_ids = ?,
                         status = ?
                     WHERE id = 1"
                );

                if ($stmt_update) {
                    mysqli_stmt_bind_param(
                        $stmt_update,
                        "ssssss",
                        $judul,
                        $deskripsi,
                        $badge,
                        $posterBaru,
                        $menuIdsString,
                        $status
                    );

                    if (mysqli_stmt_execute($stmt_update)) {
                        $pesan = "Berhasil! Poster event promo telah diperbarui.";
                        $statusPesan = "success";
                    } else {
                        $pesan = "Gagal memperbarui promo: " . mysqli_stmt_error($stmt_update);
                        $statusPesan = "error";
                    }
                    mysqli_stmt_close($stmt_update);
                } else {
                    $pesan = "Gagal menyiapkan query pembaruan promo: " . mysqli_error($koneksi);
                    $statusPesan = "error";
                }
            } elseif ($adaKolomPoster) {
                $stmt_update = mysqli_prepare(
                    $koneksi,
                    "UPDATE event_promos
                     SET judul_event = ?,
                         deskripsi_event = ?,
                         badge_text = ?,
                         poster_image = ?,
                         status = ?
                     WHERE id = 1"
                );

                if ($stmt_update) {
                    mysqli_stmt_bind_param(
                        $stmt_update,
                        "sssss",
                        $judul,
                        $deskripsi,
                        $badge,
                        $posterBaru,
                        $status
                    );

                    if (mysqli_stmt_execute($stmt_update)) {
                        $pesan = "Berhasil! Poster event promo telah diperbarui.";
                        $statusPesan = "success";
                    } else {
                        $pesan = "Gagal memperbarui promo: " . mysqli_stmt_error($stmt_update);
                        $statusPesan = "error";
                    }
                    mysqli_stmt_close($stmt_update);
                } else {
                    $pesan = "Gagal menyiapkan query pembaruan promo: " . mysqli_error($koneksi);
                    $statusPesan = "error";
                }
            } else {
                $stmt_update = mysqli_prepare(
                    $koneksi,
                    "UPDATE event_promos
                     SET judul_event = ?,
                         deskripsi_event = ?,
                         badge_text = ?,
                         status = ?
                     WHERE id = 1"
                );

                if ($stmt_update) {
                    mysqli_stmt_bind_param(
                        $stmt_update,
                        "ssss",
                        $judul,
                        $deskripsi,
                        $badge,
                        $status
                    );

                    if (mysqli_stmt_execute($stmt_update)) {
                        $pesan = "Berhasil! Poster event promo telah diperbarui.";
                        $statusPesan = "success";
                    } else {
                        $pesan = "Gagal memperbarui promo: " . mysqli_stmt_error($stmt_update);
                        $statusPesan = "error";
                    }
                    mysqli_stmt_close($stmt_update);
                } else {
                    $pesan = "Gagal menyiapkan query pembaruan promo: " . mysqli_error($koneksi);
                    $statusPesan = "error";
                }
            }
        }
    }
}

// Ambil ulang data event terbaru dari database
$result = mysqli_query(
    $koneksi,
    "SELECT * FROM event_promos WHERE id = 1 LIMIT 1"
);

$data_event = $result ? mysqli_fetch_assoc($result) : null;

$selectedMenuIds = [];
if (!empty($data_event['menu_ids'])) {
    foreach (explode(',', (string) $data_event['menu_ids']) as $rawId) {
        $idVal = (int) trim($rawId);
        if ($idVal > 0 && !in_array($idVal, $selectedMenuIds, true)) {
            $selectedMenuIds[] = $idVal;
        }
    }
}

$posterSaatIni = trim((string) ($data_event['poster_image'] ?? ''));
$urlPosterSaatIni = $posterSaatIni !== '' ? '../assets/images/promos/' . rawurlencode(basename($posterSaatIni)) : '';

?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Event Promo - Admin Sousrica</title>

        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_kelola_event.css">
</head>

<body>

        <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <!-- MAIN CONTENT -->
    <div class="main-content">

        <!-- TOPBAR HEADER (SERAGAM DENGAN DASHBOARD & MANAJEMEN STOK) -->
        <div class="topbar">
            <div class="topbar-left">
                <h1>Kelola Event Promo</h1>
                <p>Atur banner promosi dadakan atau hari besar yang tampil di halaman utama pelanggan Sousrica.</p>
            </div>

            <div class="topbar-date">
                <span class="date-label">Hari ini</span>
                <span id="current-date">-</span>
            </div>
        </div>

        <div class="promo-workspace">

            <div class="container">

                <div class="card-header">
                    <div class="card-header-left">
                        <div class="header-icon">
                            <svg viewBox="0 0 24 24">
                                <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z"></path>
                            </svg>
                        </div>

                        <div class="card-header-text">
                            <h2>Pengaturan Banner Poster Event / Hari Besar</h2>
                            <span>Perubahan yang disimpan akan langsung diperbarui pada tampilan menu pelanggan.</span>
                        </div>
                    </div>

                    <?php if ($data_event): ?>
                        <?php $statusSaatIni = ($data_event['status'] ?? 'nonaktif') === 'aktif'; ?>
                        <span class="status-pill <?= $statusSaatIni ? 'is-aktif' : 'is-nonaktif' ?>" id="headerStatusPill">
                            <span class="status-dot-sm"></span>
                            <span id="headerStatusText"><?= $statusSaatIni ? 'Aktif' : 'Nonaktif' ?></span>
                        </span>
                    <?php endif; ?>
                </div>

                <?php if ($pesan !== ""): ?>
                    <div class="alert <?= $statusPesan === 'success' ? 'success' : 'error' ?>">
                        <svg viewBox="0 0 24 24">
                            <?php if ($statusPesan === 'success'): ?>
                                <path d="M20 6L9 17l-5-5"></path>
                            <?php else: ?>
                                <circle cx="12" cy="12" r="10"></circle>
                                <line x1="12" y1="8" x2="12" y2="12"></line>
                                <line x1="12" y1="16" x2="12.01" y2="16"></line>
                            <?php endif; ?>
                        </svg>

                        <span><?= htmlspecialchars($pesan, ENT_QUOTES, 'UTF-8') ?></span>
                    </div>
                <?php endif; ?>

                <?php if ($data_event): ?>

                    <form method="POST" enctype="multipart/form-data" id="formEventPromo">

                        <div class="form-group">
                            <label for="inputBadgeText">
                                <svg viewBox="0 0 24 24"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                                Teks Label / Badge (Contoh: 🎉 EVENT SPESIAL HARI BESAR):
                            </label>

                            <input type="text" name="badge_text" id="inputBadgeText"
                                   value="<?= htmlspecialchars($data_event['badge_text'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                   required>
                        </div>

                        <div class="form-group">
                            <label for="inputJudulEvent">
                                <svg viewBox="0 0 24 24"><path d="M4 7V4h16v3M9 20h6M12 4v16"></path></svg>
                                Judul Event Promo:
                            </label>

                            <input type="text" name="judul_event" id="inputJudulEvent"
                                   value="<?= htmlspecialchars($data_event['judul_event'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                   required>
                        </div>

                        <div class="form-group">
                            <label for="inputDeskripsiEvent">
                                <svg viewBox="0 0 24 24"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line><polyline points="10 9 9 9 8 9"></polyline></svg>
                                Deskripsi / Keterangan Promo:
                            </label>

                            <textarea name="deskripsi_event" id="inputDeskripsiEvent" required><?= htmlspecialchars($data_event['deskripsi_event'] ?? '', ENT_QUOTES, 'UTF-8') ?></textarea>
                        </div>

                        <?php if ($adaKolomPoster): ?>
                            <div class="form-group">
                                <label for="inputPosterImage">
                                    <svg viewBox="0 0 24 24"><rect x="3" y="3" width="18" height="18" rx="2"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
                                    Gambar Poster Event (Opsional, JPG/PNG/WEBP maks 4 MB):
                                </label>

                                <input type="file" name="poster_image" id="inputPosterImage" accept="image/jpeg,image/png,image/webp">
                                <div class="field-hint">
                                    <?= $posterSaatIni !== '' ? 'Poster aktif saat ini: <strong>' . htmlspecialchars($posterSaatIni, ENT_QUOTES, 'UTF-8') . '</strong>. Kosongkan jika tidak ingin mengganti.' : 'Belum ada poster khusus yang diunggah.' ?>
                                </div>
                            </div>
                        <?php endif; ?>

                        <?php if ($adaKolomMenuIds): ?>
                            <div class="form-group">
                                <label>
                                    <svg viewBox="0 0 24 24"><path d="M4 3v7a3 3 0 0 0 6 0V3"></path><path d="M7 3v18"></path><path d="M16 3v18"></path><path d="M16 3c3 2 4 5 4 8h-4"></path></svg>
                                    Pilih Menu Promo (Bisa Lebih dari Satu):
                                </label>

                                <?php if (count($daftarMenuPromo) > 0): ?>
                                    <div class="menu-picker-box" id="menuPickerBox">
                                        <?php foreach ($daftarMenuPromo as $menuItem): ?>
                                            <?php
                                            $mId = (int) $menuItem['id'];
                                            $terpilih = in_array($mId, $selectedMenuIds, true);
                                            $hargaFmt = 'Rp' . number_format((float) ($menuItem['harga'] ?? 0), 0, ',', '.');
                                            ?>
                                            <label class="menu-check-item">
                                                <input
                                                    type="checkbox"
                                                    name="menu_ids[]"
                                                    value="<?= $mId ?>"
                                                    data-nama="<?= htmlspecialchars($menuItem['nama_menu'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                                                    <?= $terpilih ? 'checked' : '' ?>
                                                >
                                                <span><?= htmlspecialchars($menuItem['nama_menu'] ?? '', ENT_QUOTES, 'UTF-8') ?></span>
                                                <span class="menu-check-harga"><?= $hargaFmt ?></span>
                                            </label>
                                        <?php endforeach; ?>
                                    </div>
                                    <div class="field-hint">
                                        Menu yang dicentang akan muncul bersama poster saat pelanggan menekan tombol promo dan bisa langsung masuk ke Pesanan.
                                    </div>
                                <?php else: ?>
                                    <div class="field-hint">Belum ada menu berstatus aktif di tabel menus.</div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <div class="form-group">
                            <label for="selectStatusPromo">
                                <svg viewBox="0 0 24 24"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                Status Tampilan:
                            </label>

                            <select name="status" id="selectStatusPromo">
                                <option value="aktif" <?= ($data_event['status'] ?? '') == 'aktif' ? 'selected' : '' ?>>
                                    Aktif (Tampilkan di Pelanggan)
                                </option>

                                <option value="nonaktif" <?= ($data_event['status'] ?? '') == 'nonaktif' ? 'selected' : '' ?>>
                                    Nonaktif (Sembunyikan)
                                </option>
                            </select>
                        </div>

                        <button type="submit" name="update_event" class="btn-simpan">
                            <svg viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                            Simpan Perubahan Promo
                        </button>

                    </form>

                <?php else: ?>

                    <div class="alert error">
                        <span>
                            Data event promo dengan ID 1 belum ditemukan di database.
                            Silakan periksa tabel event_promos.
                        </span>
                    </div>

                <?php endif; ?>

            </div>

            <?php if ($data_event): ?>
                <div class="preview-card">
                    <div class="preview-top">
                        <span class="preview-label">Live Preview Banner</span>
                        <span class="preview-sub" id="previewVisibilityText">
                            <?= ($data_event['status'] ?? '') === 'aktif' ? 'Ditampilkan ke pelanggan' : 'Sedang disembunyikan' ?>
                        </span>
                    </div>

                    <div class="promo-banner-box <?= ($data_event['status'] ?? '') !== 'aktif' ? 'is-hidden-preview' : '' ?>" id="promoBannerPreview">
                        <div class="promo-badge-chip" id="previewBadge">
                            <?= htmlspecialchars($data_event['badge_text'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div class="promo-banner-title" id="previewJudul">
                            <?= htmlspecialchars($data_event['judul_event'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </div>
                        <div class="promo-banner-desc" id="previewDeskripsi">
                            <?= htmlspecialchars($data_event['deskripsi_event'] ?? '', ENT_QUOTES, 'UTF-8') ?>
                        </div>

                        <div class="preview-poster-wrap" id="previewPosterWrap" style="<?= $urlPosterSaatIni !== '' ? '' : 'display:none;' ?>">
                            <img id="previewPosterImg" src="<?= htmlspecialchars($urlPosterSaatIni, ENT_QUOTES, 'UTF-8') ?>" alt="Preview Poster Event">
                        </div>
                    </div>

                    <?php if ($adaKolomMenuIds): ?>
                        <div class="preview-menu-list">
                            <div class="preview-menu-heading">Menu Promo Terpilih:</div>
                            <div class="preview-menu-tags" id="previewMenuTags"></div>
                        </div>
                    <?php endif; ?>

                    <div class="preview-footer-note">
                        Pratinjau ini memperlihatkan isi teks, poster, dan menu promo secara langsung. Klik <strong>Simpan Perubahan Promo</strong> untuk menyimpan ke database.
                    </div>
                </div>
            <?php endif; ?>

        </div>
    </div>

        <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/admin_kelola_event.js"></script>

</body>
</html>