<?php
// ============================================================
// 1. PROTEKSI HALAMAN ADMIN & SESSION TIMEOUT 30 MENIT
// ============================================================
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

$isAjax = (
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
    (isset($_SERVER["HTTP_X_SESSION_ACTIVITY"]) && $_SERVER["HTTP_X_SESSION_ACTIVITY"] === "1")
);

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

    if ($isAjax && !isset($_SERVER["HTTP_X_SESSION_ACTIVITY"])) {
        header('Content-Type: application/json');
        echo json_encode(["success" => false, "message" => "Unauthorized"]);
        exit;
    }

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

    if ($isAjax && !isset($_SERVER["HTTP_X_SESSION_ACTIVITY"])) {
        header('Content-Type: application/json');
        echo json_encode(["success" => false, "message" => "Sesi berakhir. Silakan login kembali.", "redirect" => "../login.php?timeout=1"]);
        exit;
    }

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
$pesan = "";
$tipe_pesan = "";

/* Ambil kategori aktif */
$query_kategori = mysqli_query(
    $koneksi,
    "SELECT id, nama_kategori
     FROM categories
     WHERE status = 'aktif'
     ORDER BY nama_kategori ASC"
);

/* Proses simpan menu */
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nama_menu = trim($_POST["nama_menu"] ?? "");
    $category_id = $_POST["category_id"] ?? "";
    $harga = $_POST["harga"] ?? "";
    $status = $_POST["status"] ?? "aktif";

    if ($nama_menu === "" || $category_id === "" || $harga === "") {

        $pesan = "Nama menu, kategori, dan harga wajib diisi.";
        $tipe_pesan = "error";

    } elseif (!is_numeric($harga) || $harga < 0) {

        $pesan = "Harga harus berupa angka yang valid.";
        $tipe_pesan = "error";

    } else {

        /*
         * Pastikan kategori yang dipilih benar-benar ada
         * dan masih aktif.
         */
        $cek_kategori = mysqli_prepare(
            $koneksi,
            "SELECT id
             FROM categories
             WHERE id = ?
             AND status = 'aktif'
             LIMIT 1"
        );

        mysqli_stmt_bind_param(
            $cek_kategori,
            "i",
            $category_id
        );

        mysqli_stmt_execute($cek_kategori);

        $hasil_kategori = mysqli_stmt_get_result($cek_kategori);

        if (mysqli_num_rows($hasil_kategori) === 0) {

            $pesan = "Kategori yang dipilih tidak valid.";
            $tipe_pesan = "error";

        } else {

            $nama_file_foto = null;

            /*
             * Proses upload foto jika admin memilih foto.
             */
            if (
                isset($_FILES["foto"]) &&
                $_FILES["foto"]["error"] !== UPLOAD_ERR_NO_FILE
            ) {

                if ($_FILES["foto"]["error"] !== UPLOAD_ERR_OK) {

                    $pesan = "Foto gagal diunggah.";
                    $tipe_pesan = "error";

                } else {

                    $nama_asli = $_FILES["foto"]["name"];
                    $ukuran = $_FILES["foto"]["size"];
                    $tmp_file = $_FILES["foto"]["tmp_name"];

                    $ekstensi = strtolower(
                        pathinfo($nama_asli, PATHINFO_EXTENSION)
                    );

                    $ekstensi_diizinkan = [
                        "jpg",
                        "jpeg",
                        "png",
                        "webp"
                    ];

                    if (!in_array($ekstensi, $ekstensi_diizinkan, true)) {

                        $pesan = "Format foto harus JPG, JPEG, PNG, atau WEBP.";
                        $tipe_pesan = "error";

                    } elseif ($ukuran > 5 * 1024 * 1024) {

                        $pesan = "Ukuran foto maksimal 5 MB.";
                        $tipe_pesan = "error";

                    } else {

                        /*
                         * Folder penyimpanan foto menu.
                         */
                        $folder_foto = "../assets/images/menu/";

                        if (!is_dir($folder_foto)) {
                            mkdir($folder_foto, 0755, true);
                        }

                        /*
                         * Buat nama file unik agar tidak bentrok.
                         */
                        $nama_file_foto =
                            "menu_" .
                            date("YmdHis") .
                            "_" .
                            uniqid() .
                            "." .
                            $ekstensi;

                        $tujuan = $folder_foto . $nama_file_foto;

                        if (!move_uploaded_file($tmp_file, $tujuan)) {

                            $pesan = "Foto gagal disimpan.";
                            $tipe_pesan = "error";
                            $nama_file_foto = null;
                        }
                    }
                }
            }

            /*
             * Simpan data menu jika tidak ada error upload.
             */
            if ($pesan === "") {

                $harga = (float) $harga;

                $stmt = mysqli_prepare(
                    $koneksi,
                    "INSERT INTO menus
                    (
                        category_id,
                        nama_menu,
                        harga,
                        foto,
                        status
                    )
                    VALUES (?, ?, ?, ?, ?)"
                );

                mysqli_stmt_bind_param(
                    $stmt,
                    "isdss",
                    $category_id,
                    $nama_menu,
                    $harga,
                    $nama_file_foto,
                    $status
                );

                if (mysqli_stmt_execute($stmt)) {

                    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                        header('Content-Type: application/json');
                        echo json_encode(["success" => true, "message" => "Menu berhasil ditambahkan."]);
                        exit;
                    }

                    header("Location: menu.php");
                    exit;

                } else {

                    if (
                        $nama_file_foto !== null &&
                        file_exists("../assets/images/menu/" . $nama_file_foto)
                    ) {
                        unlink("../assets/images/menu/" . $nama_file_foto);
                    }

                    $pesan = "Menu gagal disimpan.";
                    $tipe_pesan = "error";
                }

                mysqli_stmt_close($stmt);
            }
        }

        mysqli_stmt_close($cek_kategori);
    }

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
        header('Content-Type: application/json');
        echo json_encode(["success" => false, "message" => $pesan]);
        exit;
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

    <title>Tambah Menu - Sousrica</title>
    <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/session_heartbeat.js"></script>

</body>

</html>