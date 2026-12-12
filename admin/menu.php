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

// Pastikan pengguna sudah login dan memiliki role admin.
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

// Endpoint heartbeat untuk memperbarui aktivitas session.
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
$inisialAdmin = strtoupper(substr($namaAdmin, 0, 1));

$pesan_edit_error = "";
$pesan_edit_sukses = "";
$id_edit_gagal = 0;

/* ================================
   PROSES EDIT MENU (POPUP MODAL)
================================ */
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_POST["aksi_edit_menu"])
) {
    $id_edit = (int) ($_POST["id_menu"] ?? 0);
    $id_edit_gagal = $id_edit;
    $nama_menu_edit = trim($_POST["nama_menu"] ?? "");
    $category_id_edit = (int) ($_POST["category_id"] ?? 0);
    $harga_edit = (float) ($_POST["harga"] ?? 0);
    $status_edit = $_POST["status"] ?? "aktif";

    if ($id_edit <= 0) {
        $pesan_edit_error = "ID menu tidak valid.";
    } elseif ($nama_menu_edit === "" || $category_id_edit <= 0 || $harga_edit < 0) {
        $pesan_edit_error = "Data menu belum lengkap.";
    } else {
        $query_menu_lama = mysqli_query($koneksi, "SELECT * FROM menus WHERE id = $id_edit");
        if (!$query_menu_lama || mysqli_num_rows($query_menu_lama) === 0) {
            $pesan_edit_error = "Data menu tidak ditemukan.";
        } else {
            $menu_lama = mysqli_fetch_assoc($query_menu_lama);
            $foto_lama = $menu_lama["foto"];
            $foto_baru = $foto_lama;
            $file_baru = false;

            if (isset($_FILES["foto"]) && $_FILES["foto"]["error"] !== UPLOAD_ERR_NO_FILE) {
                if ($_FILES["foto"]["error"] !== UPLOAD_ERR_OK) {
                    $pesan_edit_error = "Foto gagal diupload.";
                } else {
                    $nama_file = $_FILES["foto"]["name"];
                    $tmp_file = $_FILES["foto"]["tmp_name"];
                    $ukuran_file = $_FILES["foto"]["size"];

                    $ekstensi = strtolower(pathinfo($nama_file, PATHINFO_EXTENSION));
                    $ekstensi_diizinkan = ["jpg", "jpeg", "png", "webp"];

                    if (!in_array($ekstensi, $ekstensi_diizinkan, true)) {
                        $pesan_edit_error = "Format foto harus JPG, JPEG, PNG, atau WEBP.";
                    } elseif ($ukuran_file > 5 * 1024 * 1024) {
                        $pesan_edit_error = "Ukuran foto maksimal 5 MB.";
                    } else {
                        $folder_upload = "../assets/images/menu/";
                        if (!is_dir($folder_upload)) {
                            mkdir($folder_upload, 0777, true);
                        }

                        $nama_file_baru = uniqid("menu_", true) . "." . $ekstensi;
                        $tujuan_file = $folder_upload . $nama_file_baru;

                        if (move_uploaded_file($tmp_file, $tujuan_file)) {
                            $foto_baru = $nama_file_baru;
                            $file_baru = true;
                        } else {
                            $pesan_edit_error = "Foto gagal disimpan.";
                        }
                    }
                }
            }

            if ($pesan_edit_error === "") {
                $nama_menu_aman = mysqli_real_escape_string($koneksi, $nama_menu_edit);
                $status_aman = mysqli_real_escape_string($koneksi, $status_edit);
                $foto_baru_aman = mysqli_real_escape_string($koneksi, $foto_baru);

                $query_update = mysqli_query(
                    $koneksi,
                    "UPDATE menus SET
                        category_id = $category_id_edit,
                        nama_menu = '$nama_menu_aman',
                        harga = $harga_edit,
                        foto = '$foto_baru_aman',
                        status = '$status_aman'
                     WHERE id = $id_edit"
                );

                if ($query_update) {
                    if ($file_baru && !empty($foto_lama)) {
                        $file_lama_path = "../assets/images/menu/" . $foto_lama;
                        if (file_exists($file_lama_path)) {
                            unlink($file_lama_path);
                        }
                    }

                    $redirect_url = "menu.php?edit_sukses=1";
                    if (isset($_GET["kategori"]) && (int) $_GET["kategori"] > 0) {
                        $redirect_url .= "&kategori=" . (int) $_GET["kategori"];
                    }
                    header("Location: " . $redirect_url);
                    exit;
                } else {
                    if ($file_baru && !empty($foto_baru)) {
                        $file_baru_path = "../assets/images/menu/" . $foto_baru;
                        if (file_exists($file_baru_path)) {
                            unlink($file_baru_path);
                        }
                    }
                    $pesan_edit_error = "Data menu gagal diperbarui.";
                }
            }
        }
    }
}

if (isset($_GET["edit_sukses"]) && $_GET["edit_sukses"] === "1") {
    $pesan_edit_sukses = "Perubahan menu berhasil disimpan.";
}

/* ================================
   PROSES HAPUS MENU
================================ */
if (isset($_GET["hapus"]) && is_numeric($_GET["hapus"])) {
    $id_hapus = (int) $_GET["hapus"];

    // Ambil nama file foto terlebih dahulu untuk dihapus dari folder
    $query_foto = mysqli_query($koneksi, "SELECT foto FROM menus WHERE id = $id_hapus");
    if ($query_foto && mysqli_num_rows($query_foto) > 0) {
        $data_menu_foto = mysqli_fetch_assoc($query_foto);
        $foto_menu = $data_menu_foto["foto"];

        if (!empty($foto_menu)) {
            $path_foto = "../assets/images/menu/" . $foto_menu;
            if (file_exists($path_foto)) {
                unlink($path_foto);
            }
        }
    }

    // Hapus data dari database
    mysqli_query($koneksi, "DELETE FROM menus WHERE id = $id_hapus");

    // Redirect kembali agar bersih dari parameter get
    header("Location: menu.php");
    exit;
}

/* ================================
   AMBIL SEMUA KATEGORI AKTIF
================================ */
$query_kategori = mysqli_query(
    $koneksi,
    "SELECT * FROM categories
     WHERE status = 'aktif'
     ORDER BY nama_kategori ASC"
);

// Ambil kategori untuk dropdown di modal tambah menu & edit menu
$query_dropdown_kategori = mysqli_query(
    $koneksi,
    "SELECT id, nama_kategori FROM categories WHERE status = 'aktif' ORDER BY nama_kategori ASC"
);

$daftar_kategori_edit = [];
$query_edit_kategori = mysqli_query(
    $koneksi,
    "SELECT id, nama_kategori FROM categories WHERE status = 'aktif' ORDER BY nama_kategori ASC"
);
if ($query_edit_kategori) {
    while ($kat_edit_row = mysqli_fetch_assoc($query_edit_kategori)) {
        $daftar_kategori_edit[] = $kat_edit_row;
    }
}


/* ================================
   KATEGORI YANG DIPILIH
================================ */
$kategori_dipilih = isset($_GET["kategori"])
    ? (int) $_GET["kategori"]
    : 0;


/* ================================
   AMBIL SEMUA MENU
================================ */
$query_menu = mysqli_query(
    $koneksi,
    "SELECT
        menus.*,
        categories.nama_kategori
     FROM menus
     INNER JOIN categories
       ON menus.category_id = categories.id
     ORDER BY categories.nama_kategori ASC, menus.nama_menu ASC"
);


/* ================================
   AMBIL NAMA KATEGORI TERPILIH
================================ */
$nama_kategori_dipilih = "Semua Menu";

if ($kategori_dipilih > 0) {

    $query_nama_kategori = mysqli_query(
        $koneksi,
        "SELECT nama_kategori
         FROM categories
         WHERE id = $kategori_dipilih
         AND status = 'aktif'"
    );

    if (
        $query_nama_kategori &&
        mysqli_num_rows($query_nama_kategori) > 0
    ) {

        $data_kategori = mysqli_fetch_assoc($query_nama_kategori);

        $nama_kategori_dipilih =
            $data_kategori["nama_kategori"];
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Kelola Menu - Sousrica</title>

    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_menu.css">
</head>

<body data-reopen-edit-modal="<?= ($pesan_edit_error !== "" && $id_edit_gagal > 0) ? "1" : "0" ?>">

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<main class="main-content">

    <?php if ($pesan_edit_sukses !== ""): ?>
        <div class="banner-sukses">
            <?= htmlspecialchars($pesan_edit_sukses) ?>
        </div>
    <?php endif; ?>

    <!-- =========================
         HEADER
    ========================= -->

    <div class="page-header">

        <div class="header-left">
            <div class="page-title">
                <h1>Kelola Menu</h1>
                <p>
                    Kelola kategori, menu, harga, foto, dan ketersediaan menu Sousrica.
                </p>
            </div>
        </div>

        <div class="header-buttons">
            <!-- TAMBAH KATEGORI (Memicu Popup Modal) -->
            <button
                type="button"
                class="btn btn-category"
                onclick="bukaModalKategori()"
            >
                + Kategori
            </button>

            <!-- TAMBAH MENU (Memicu Popup Modal) -->
            <button
                type="button"
                class="btn btn-menu"
                onclick="bukaModalMenu()"
            >
                + Tambah Menu
            </button>
        </div>

    </div>

    <!-- =========================
         KATEGORI MENU
    ========================= -->

    <section class="category-box">

        <div class="category-title">
            Kategori Menu
        </div>

        <div class="category-list">

            <!-- SEMUA -->
            <a
                href="menu.php"
                class="category-item <?= ($kategori_dipilih === 0) ? 'active' : '' ?>"
            >
                Semua
            </a>

            <!-- KATEGORI DARI DATABASE -->
            <?php if (mysqli_num_rows($query_kategori) > 0): ?>

                <?php while ($kategori = mysqli_fetch_assoc($query_kategori)): ?>

                    <a
                        href="menu.php?kategori=<?= $kategori["id"] ?>"
                        class="category-item <?= ($kategori_dipilih === (int)$kategori["id"]) ? 'active' : '' ?>"
                    >
                        <?= htmlspecialchars($kategori["nama_kategori"]) ?>
                    </a>

                <?php endwhile; ?>

            <?php else: ?>

                <div style="color:#888; font-size:14px;">
                    Belum ada kategori menu.
                </div>

            <?php endif; ?>

        </div>

    </section>

    <!-- =========================
         DAFTAR MENU
    ========================= -->

    <section class="menu-section">

        <div class="menu-section-header">

            <h2>
                <?= htmlspecialchars($nama_kategori_dipilih) ?>
            </h2>

            <div class="menu-count">

                <?php

                /*
                 * Hitung jumlah menu sesuai kategori
                 */

                $jumlah_menu = 0;

                if ($query_menu) {

                    mysqli_data_seek($query_menu, 0);

                    while ($menu_count_data = mysqli_fetch_assoc($query_menu)) {

                        if (
                            $kategori_dipilih === 0 ||
                            (int)$menu_count_data["category_id"] === $kategori_dipilih
                        ) {
                            $jumlah_menu++;
                        }

                    }

                    mysqli_data_seek($query_menu, 0);
                }

                ?>

                <?= $jumlah_menu ?> menu

            </div>

        </div>

        <?php if ($jumlah_menu > 0): ?>

            <div class="menu-grid">

                <?php while ($menu = mysqli_fetch_assoc($query_menu)): ?>

                    <?php

                    /*
                     * Jika kategori tertentu dipilih,
                     * tampilkan hanya menu dari kategori tersebut.
                     */

                    if (
                        $kategori_dipilih > 0 &&
                        (int)$menu["category_id"] !== $kategori_dipilih
                    ) {
                        continue;
                    }

                    ?>

                    <div class="menu-card">

                        <!-- FOTO -->
                        <div class="menu-photo">

                            <?php if (!empty($menu["foto"])): ?>

                                <img
                                    src="../assets/images/menu/<?= htmlspecialchars($menu["foto"]) ?>"
                                    alt="<?= htmlspecialchars($menu["nama_menu"]) ?>"
                                >

                            <?php else: ?>

                                Foto menu

                            <?php endif; ?>

                        </div>

                        <!-- INFORMASI MENU -->
                        <div class="menu-info">

                            <div class="menu-category">
                                <?= htmlspecialchars($menu["nama_kategori"]) ?>
                            </div>

                            <div class="menu-name">
                                <?= htmlspecialchars($menu["nama_menu"]) ?>
                            </div>

                            <div class="menu-price">
                                Rp<?= number_format(
                                    $menu["harga"],
                                    0,
                                    ',',
                                    '.'
                                ) ?>
                            </div>

                            <!-- STATUS MENU -->
                            <?php if ($menu["status"] === "aktif"): ?>

                                <span class="menu-status status-aktif">
                                    Aktif
                                </span>

                            <?php else: ?>

                                <span class="menu-status status-tidak-aktif">
                                    Tidak Aktif
                                </span>

                            <?php endif; ?>

                            <!-- EDIT & HAPUS -->
                            <div class="menu-actions">

                                <button
                                    type="button"
                                    class="btn-edit"
                                    data-id="<?= (int) $menu["id"] ?>"
                                    data-nama="<?= htmlspecialchars($menu["nama_menu"], ENT_QUOTES) ?>"
                                    data-category="<?= (int) $menu["category_id"] ?>"
                                    data-harga="<?= htmlspecialchars((string) $menu["harga"], ENT_QUOTES) ?>"
                                    data-foto="<?= htmlspecialchars($menu["foto"] ?? "", ENT_QUOTES) ?>"
                                    data-status="<?= htmlspecialchars($menu["status"], ENT_QUOTES) ?>"
                                    onclick="bukaModalEditMenuDariTombol(this)"
                                >
                                    Edit
                                </button>

                                <button
                                    type="button"
                                    class="btn-hapus"
                                    onclick="bukaModalHapus(<?= $menu["id"] ?>, '<?= htmlspecialchars($menu["nama_menu"], ENT_QUOTES) ?>')"
                                >
                                    Hapus
                                </button>

                            </div>

                        </div>

                    </div>

                <?php endwhile; ?>

            </div>

        <?php else: ?>

            <div class="empty-state">

                <div class="empty-state-icon">
                    🍽️
                </div>

                <h3>
                    Belum Ada Menu
                </h3>

                <p>
                    Belum ada menu pada kategori ini.
                </p>

            </div>

        <?php endif; ?>

    </section>

</main>

<!-- =========================
     MODAL POPUP EDIT MENU (BLUR)
========================= -->
<div id="modalEditMenu" class="modal-overlay">
    <div class="modal-box modal-box-edit">
        <div class="modal-box-header">
            <h3>Edit Menu</h3>
            <p>Ubah informasi menu, kategori, harga, foto, atau status ketersediaan.</p>
        </div>

        <div id="modalAlertEditMenu" class="modal-alert" <?= $pesan_edit_error !== "" ? 'style="display:block;"' : '' ?>>
            <?= htmlspecialchars($pesan_edit_error) ?>
        </div>

        <form id="formEditMenu" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="aksi_edit_menu" value="1">
            <input type="hidden" id="edit_id_menu_popup" name="id_menu" value="<?= $id_edit_gagal > 0 ? $id_edit_gagal : '' ?>">

            <div class="form-group">
                <label for="edit_nama_menu_popup">Nama Menu</label>
                <input
                    type="text"
                    id="edit_nama_menu_popup"
                    name="nama_menu"
                    value="<?= $id_edit_gagal > 0 ? htmlspecialchars($_POST["nama_menu"] ?? "") : "" ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="edit_category_id_popup">Kategori Menu</label>
                <select id="edit_category_id_popup" name="category_id" required>
                    <option value="">-- Pilih Kategori --</option>
                    <?php foreach ($daftar_kategori_edit as $kat_item): ?>
                        <?php $selected_kat = ($id_edit_gagal > 0 && (int)($_POST["category_id"] ?? 0) === (int)$kat_item["id"]) ? "selected" : ""; ?>
                        <option value="<?= (int) $kat_item["id"] ?>" <?= $selected_kat ?>>
                            <?= htmlspecialchars($kat_item["nama_kategori"]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="edit_harga_popup">Harga (Rp)</label>
                <input
                    type="number"
                    id="edit_harga_popup"
                    name="harga"
                    min="0"
                    step="any"
                    value="<?= $id_edit_gagal > 0 ? htmlspecialchars($_POST["harga"] ?? "") : "" ?>"
                    required
                >
            </div>

            <div class="form-group">
                <label for="edit_foto_popup">Foto Menu</label>
                <input
                    type="file"
                    id="edit_foto_popup"
                    name="foto"
                    accept=".jpg,.jpeg,.png,.webp"
                >
                <div id="editFotoPreviewBox" class="edit-photo-preview-wrap" style="display: none;">
                    <img id="editFotoPreviewImg" src="" alt="Preview Foto Menu">
                    <div id="editFotoPreviewText" class="edit-photo-note">
                        Foto saat ini. Pilih foto baru jika ingin menggantinya (JPG, JPEG, PNG, atau WEBP, maks 5 MB).
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label for="edit_status_popup">Status Menu</label>
                <select id="edit_status_popup" name="status" required>
                    <option value="aktif" <?= ($id_edit_gagal > 0 && ($_POST["status"] ?? "") === "aktif") ? "selected" : "" ?>>Aktif</option>
                    <option value="tidak_aktif" <?= ($id_edit_gagal > 0 && ($_POST["status"] ?? "") === "tidak_aktif") ? "selected" : "" ?>>Tidak Aktif</option>
                </select>
            </div>

            <div class="modal-buttons">
                <button type="button" class="modal-btn modal-btn-batal" onclick="tutupModalEditMenu()">Batal</button>
                <button type="submit" class="modal-btn modal-btn-save" id="btnSimpanEditMenu">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<!-- =========================
     MODAL POPUP TAMBAH KATEGORI
========================= -->
<div id="modalTambahKategori" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-box-header">
            <h3>Tambah Kategori</h3>
            <p>Tambahkan kategori baru untuk mengelompokkan menu Sousrica.</p>
        </div>

        <div id="modalAlertKategori" class="modal-alert"></div>

        <form id="formTambahKategori" onsubmit="kirimKategoriAjax(event)">
            <div class="form-group">
                <label for="nama_kategori_popup">Nama Kategori</label>
                <input
                    type="text"
                    id="nama_kategori_popup"
                    name="nama_kategori"
                    placeholder="Contoh: Minuman Spesial"
                    maxlength="100"
                    required
                >
            </div>

            <div class="modal-buttons">
                <button type="button" class="modal-btn modal-btn-batal" onclick="tutupModalKategori()">Batal</button>
                <button type="submit" class="modal-btn modal-btn-save" id="btnSimpanKategori">Simpan Kategori</button>
            </div>
        </form>
    </div>
</div>

<!-- =========================
     MODAL POPUP TAMBAH MENU
========================= -->
<div id="modalTambahMenu" class="modal-overlay">
    <div class="modal-box">
        <div class="modal-box-header">
            <h3>Tambah Menu Baru</h3>
            <p>Tambahkan menu kuliner baru ke dalam katalog Sousrica.</p>
        </div>

        <div id="modalAlertMenu" class="modal-alert"></div>

        <form id="formTambahMenu" onsubmit="kirimMenuAjax(event)" enctype="multipart/form-data">
            <div class="form-group">
                <label for="category_id_popup">Kategori Menu</label>
                <select id="category_id_popup" name="category_id" required>
                    <option value="">-- Pilih Kategori --</option>
                    <?php while ($kat_drop = mysqli_fetch_assoc($query_dropdown_kategori)): ?>
                        <option value="<?= $kat_drop['id'] ?>"><?= htmlspecialchars($kat_drop['nama_kategori']) ?></option>
                    <?php endwhile; ?>
                </select>
            </div>

            <div class="form-group">
                <label for="nama_menu_popup">Nama Menu</label>
                <input
                    type="text"
                    id="nama_menu_popup"
                    name="nama_menu"
                    placeholder="Contoh: Nasi Goreng Tuna"
                    maxlength="150"
                    required
                >
            </div>

            <div class="form-group">
                <label for="harga_popup">Harga (Rp)</label>
                <input
                    type="number"
                    id="harga_popup"
                    name="harga"
                    placeholder="Contoh: 35000"
                    min="0"
                    step="100"
                    required
                >
            </div>

            <div class="form-group">
                <label for="foto_popup">Foto Menu (Opsional)</label>
                <input
                    type="file"
                    id="foto_popup"
                    name="foto"
                    accept=".jpg,.jpeg,.png,.webp"
                >
            </div>

            <div class="form-group">
                <label for="status_popup">Status Ketersediaan</label>
                <select id="status_popup" name="status">
                    <option value="aktif">Aktif (Tampil di Menu)</option>
                    <option value="tidak_aktif">Tidak Aktif (Disembunyikan)</option>
                </select>
            </div>

            <div class="modal-buttons">
                <button type="button" class="modal-btn modal-btn-batal" onclick="tutupModalMenu()">Batal</button>
                <button type="submit" class="modal-btn modal-btn-save" id="btnSimpanMenu">Simpan Menu</button>
            </div>
        </form>
    </div>
</div>

<!-- =========================
     MODAL KONFIRMASI HAPUS
========================= -->
<div id="modalHapus" class="modal-overlay">
    <div class="modal-box" style="text-align: center;">
        <div class="modal-icon">⚠️</div>
        <h3>Konfirmasi Hapus</h3>
        <p id="modalPesan">Apakah Anda yakin ingin menghapus menu ini?</p>
        <div class="modal-buttons" style="justify-content: center;">
            <button type="button" class="modal-btn modal-btn-batal" onclick="tutupModalHapus()">Batal</button>
            <a id="btnYaHapus" href="#" class="modal-btn modal-btn-save">Ya, Hapus</a>
        </div>
    </div>
</div>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/admin_menu.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>

</body>

</html>