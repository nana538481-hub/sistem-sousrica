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

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nama_kategori = trim($_POST["nama_kategori"] ?? "");

    if ($nama_kategori === "") {
        $pesan = "Nama kategori wajib diisi.";
        $tipe_pesan = "error";
    } else {
        $cek = mysqli_prepare(
            $koneksi,
            "SELECT id FROM categories WHERE nama_kategori = ? LIMIT 1"
        );
        mysqli_stmt_bind_param($cek, "s", $nama_kategori);
        mysqli_stmt_execute($cek);
        $hasil_cek = mysqli_stmt_get_result($cek);

        if (mysqli_num_rows($hasil_cek) > 0) {
            $pesan = "Kategori tersebut sudah tersedia.";
            $tipe_pesan = "error";
        } else {
            $stmt = mysqli_prepare(
                $koneksi,
                "INSERT INTO categories (nama_kategori, status) VALUES (?, 'aktif')"
            );
            mysqli_stmt_bind_param($stmt, "s", $nama_kategori);

            if (mysqli_stmt_execute($stmt)) {
                // Jika diakses via AJAX/Fetch dari popup
                if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest') {
                    header('Content-Type: application/json');
                    echo json_encode(["success" => true, "message" => "Kategori berhasil ditambahkan."]);
                    exit;
                }
                header("Location: menu.php");
                exit;
            } else {
                $pesan = "Kategori gagal disimpan.";
                $tipe_pesan = "error";
            }
            mysqli_stmt_close($stmt);
        }
        mysqli_stmt_close($cek);
    }

    // Jika ada error pada AJAX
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
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Kategori - Sousrica</title>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_tambah_kategori.css">
</head>
<body>

    <aside class="sidebar">
        <div class="sidebar-header">
            <div class="sidebar-logo-wrap">
                <div class="sidebar-logo">
                    <img src="../assets/images/Logo%20Sousrica.png" alt="Logo Sous Rica">
                </div>
                <div class="sidebar-title">Sistem Informasi Manajemen<br>Operasional Restoran</div>
            </div>
    <script src="../assets/js/sidebar.js"></script>
    <script src="../assets/js/session_heartbeat.js"></script>

</body>
</html>