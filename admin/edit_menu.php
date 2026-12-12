<?php
session_start();

if (!isset($_SESSION["id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once "../config/koneksi.php";

/* Cek ID menu */
if (!isset($_GET["id"]) || !is_numeric($_GET["id"])) {
    header("Location: menu.php");
    exit;
}

$id = (int) $_GET["id"];


/* Ambil data menu */
$query_menu = mysqli_query(
    $koneksi,
    "SELECT * FROM menus WHERE id = $id"
);

if (!$query_menu || mysqli_num_rows($query_menu) === 0) {
    header("Location: menu.php");
    exit;
}

$menu = mysqli_fetch_assoc($query_menu);


/* Ambil kategori aktif */
$query_kategori = mysqli_query(
    $koneksi,
    "SELECT * FROM categories
     WHERE status = 'aktif'
     ORDER BY nama_kategori ASC"
);


/* Proses update */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nama_menu = trim($_POST["nama_menu"] ?? "");
    $category_id = (int) ($_POST["category_id"] ?? 0);
    $harga = (float) ($_POST["harga"] ?? 0);
    $status = $_POST["status"] ?? "aktif";

    if ($nama_menu === "" || $category_id <= 0 || $harga < 0) {
        $error = "Data menu belum lengkap.";
    } else {

        $foto_lama = $menu["foto"];
        $foto_baru = $foto_lama;
        $file_baru = false;

        /* Upload foto baru jika ada */
        if (isset($_FILES["foto"]) && $_FILES["foto"]["error"] !== UPLOAD_ERR_NO_FILE) {

            if ($_FILES["foto"]["error"] !== UPLOAD_ERR_OK) {
                $error = "Foto gagal diupload.";
            } else {

                $nama_file = $_FILES["foto"]["name"];
                $tmp_file = $_FILES["foto"]["tmp_name"];
                $ukuran_file = $_FILES["foto"]["size"];

                $ekstensi = strtolower(
                    pathinfo($nama_file, PATHINFO_EXTENSION)
                );

                $ekstensi_diizinkan = [
                    "jpg",
                    "jpeg",
                    "png",
                    "webp"
                ];

                if (!in_array($ekstensi, $ekstensi_diizinkan)) {

                    $error = "Format foto harus JPG, JPEG, PNG, atau WEBP.";

                } elseif ($ukuran_file > 5 * 1024 * 1024) {

                    $error = "Ukuran foto maksimal 5 MB.";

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

                        $error = "Foto gagal disimpan.";
                    }
                }
            }
        }


        /* Update database */
        if (!isset($error)) {

            $nama_menu_aman = mysqli_real_escape_string(
                $koneksi,
                $nama_menu
            );

            $status_aman = mysqli_real_escape_string(
                $koneksi,
                $status
            );

            $query_update = mysqli_query(
                $koneksi,
                "UPDATE menus SET
                    category_id = $category_id,
                    nama_menu = '$nama_menu_aman',
                    harga = $harga,
                    foto = '" . mysqli_real_escape_string($koneksi, (string)($foto_baru ?? "")) . "',
                    status = '$status_aman'
                 WHERE id = $id"
            );


            if ($query_update) {

                /* Hapus foto lama jika diganti */
                if (
                    $file_baru &&
                    !empty($foto_lama)
                ) {

                    $file_lama_path =
                        "../assets/images/menu/" . $foto_lama;

                    if (file_exists($file_lama_path)) {
                        unlink($file_lama_path);
                    }
                }

                header("Location: menu.php");
                exit;

            } else {

                /* Jika database gagal, hapus foto baru */
                if (
                    $file_baru &&
                    !empty($foto_baru)
                ) {

                    $file_baru_path =
                        "../assets/images/menu/" . $foto_baru;

                    if (file_exists($file_baru_path)) {
                        unlink($file_baru_path);
                    }
                }

                $error = "Data menu gagal diperbarui.";
            }
        }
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

    <title>Edit Menu - Sousrica</title>
    <link rel="stylesheet" href="../assets/css/admin_edit_menu.css">

</head>

<body>

<main class="main-content">

    <!-- Tombol Kembali diarahkan langsung ke menu.php -->
    <a href="menu.php" class="btn-kembali">&larr; Kembali ke Kelola Menu</a>

    <div class="page-header">

        <h1>Edit Menu</h1>

        <p>
            Ubah informasi menu, harga, kategori, foto, atau status menu.
        </p>

    </div>


    <div class="form-container">

        <?php if (isset($error)): ?>

            <div class="error-message">
                <?= htmlspecialchars($error) ?>
            </div>

        <?php endif; ?>


        <form
            method="POST"
            enctype="multipart/form-data"
        >

            <!-- NAMA MENU -->
            <div class="form-group">

                <label for="nama_menu">
                    Nama Menu
                </label>

                <input
                    type="text"
                    id="nama_menu"
                    name="nama_menu"
                    value="<?= htmlspecialchars((string)($menu["nama_menu"] ?? "")) ?>"
                    required
                >

            </div>


            <!-- KATEGORI -->
            <div class="form-group">

                <label for="category_id">
                    Kategori
                </label>

                <select
                    id="category_id"
                    name="category_id"
                    required
                >

                    <option value="">
                        -- Pilih Kategori --
                    </option>

                    <?php while ($kategori = mysqli_fetch_assoc($query_kategori)): ?>

                        <option
                            value="<?= $kategori["id"] ?>"
                            <?= ($menu["category_id"] == $kategori["id"]) ? "selected" : "" ?>
                        >
                            <?= htmlspecialchars($kategori["nama_kategori"]) ?>
                        </option>

                    <?php endwhile; ?>

                </select>

            </div>


            <!-- HARGA -->
            <div class="form-group">

                <label for="harga">
                    Harga
                </label>

                <input
                    type="number"
                    id="harga"
                    name="harga"
                    min="0"
                    value="<?= htmlspecialchars((string)($menu["harga"] ?? "0")) ?>"
                    required
                >

            </div>


            <!-- FOTO -->
            <div class="form-group">

                <label for="foto">
                    Foto Menu
                </label>

                <input
                    type="file"
                    id="foto"
                    name="foto"
                    accept=".jpg,.jpeg,.png,.webp"
                >

                <?php if (!empty($menu["foto"])): ?>

                    <div class="current-photo">

                        <img
                            src="../assets/images/menu/<?= htmlspecialchars($menu["foto"]) ?>"
                            alt="<?= htmlspecialchars($menu["nama_menu"]) ?>"
                        >

                        <div class="photo-info">
                            Foto saat ini. Pilih foto baru jika ingin menggantinya.
                        </div>

                    </div>

                <?php else: ?>

                    <div class="photo-info">
                        Menu ini belum memiliki foto.
                    </div>

                <?php endif; ?>

            </div>


            <!-- STATUS -->
            <div class="form-group">

                <label for="status">
                    Status Menu
                </label>

                <select
                    id="status"
                    name="status"
                    required
                >

                    <option
                        value="aktif"
                        <?= ($menu["status"] === "aktif") ? "selected" : "" ?>
                    >
                        Aktif
                    </option>

                    <option
                        value="tidak_aktif"
                        <?= ($menu["status"] === "tidak_aktif") ? "selected" : "" ?>
                    >
                        Tidak Aktif
                    </option>

                </select>

            </div>


            <!-- BUTTON -->
            <div class="button-group">

                <a
                    href="menu.php"
                    class="btn btn-cancel"
                >
                    Batal
                </a>

                <button
                    type="submit"
                    class="btn btn-save"
                >
                    Simpan Perubahan
                </button>

            </div>

        </form>

    </div>

</main>

</body>

</html>