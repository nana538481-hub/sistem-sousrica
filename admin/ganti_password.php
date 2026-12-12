<?php
session_start();
require_once "../config/koneksi.php";

if (!isset($_SESSION["id"])) {
    header("Location: ../login.php");
    exit;
}

if ($_SESSION["role"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

$id_user = $_SESSION["id"];
$namaAdmin = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Administrator";
$pesan_sukses = "";
$pesan_error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $password_lama = $_POST["password_lama"] ?? "";
    $password_baru = $_POST["password_baru"] ?? "";
    $konfirmasi_baru = $_POST["konfirmasi_baru"] ?? "";

    if (empty($password_lama) || empty($password_baru) || empty($konfirmasi_baru)) {
        $pesan_error = "Semua kolom wajib diisi.";
    } elseif ($password_baru !== $konfirmasi_baru) {
        $pesan_error = "Konfirmasi password baru tidak cocok.";
    } elseif (strlen($password_baru) < 6) {
        $pesan_error = "Password baru minimal harus 6 karakter.";
    } else {
        // Ambil password lama dari database
        $stmt = mysqli_prepare($koneksi, "SELECT password FROM users WHERE id = ?");
        mysqli_stmt_bind_param($stmt, "i", $id_user);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);
        mysqli_stmt_close($stmt);

        if ($user && password_verify($password_lama, $user["password"])) {
            // Password lama cocok, update ke password baru
            $password_hash = password_hash($password_baru, PASSWORD_DEFAULT);
            $update_stmt = mysqli_prepare($koneksi, "UPDATE users SET password = ? WHERE id = ?");
            mysqli_stmt_bind_param($update_stmt, "si", $password_hash, $id_user);
            
            if (mysqli_stmt_execute($update_stmt)) {
                $pesan_sukses = "Password berhasil diperbarui.";
            } else {
                $pesan_error = "Gagal memperbarui password di database.";
            }
            mysqli_stmt_close($update_stmt);
        } else {
            $pesan_error = "Password lama yang kamu masukkan salah.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Ganti Password - Sousrica</title>
<link rel="stylesheet" href="../assets/css/sidebar.css">
<link rel="stylesheet" href="../assets/css/admin_ganti_password.css">
</head>
<body>

        <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <div class="main-content">
        <div class="card">
            
            <div class="header-box">
                <div class="header-icon">
                    <!-- Lock / Password Icon -->
                    <svg viewBox="0 0 24 24">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                </div>
                <div class="header-title">
                    <h2>Ganti Password Mandiri</h2>
                    <p>Gunakan form ini untuk memperbarui password akun admin Anda secara berkala demi keamanan sistem.</p>
                </div>
            </div>

            <?php if($pesan_sukses !== ""): ?>
                <div class="alert success">
                    <svg viewBox="0 0 24 24"><path d="M20 6L9 17l-5-5"></path></svg>
                    <span><?= htmlspecialchars($pesan_sukses) ?></span>
                </div>
            <?php endif; ?>

            <?php if($pesan_error !== ""): ?>
                <div class="alert error">
                    <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"></circle><line x1="12" y1="8" x2="12" y2="12"></line><line x1="12" y1="16" x2="12.01" y2="16"></line></svg>
                    <span><?= htmlspecialchars($pesan_error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST">
                <div class="form-group">
                    <label>
                        <!-- Key / Password Icon -->
                        <svg viewBox="0 0 24 24"><path d="M21 2l-2 2m-7.61 7.61a5.5 5.5 0 1 1-7.778 7.778 5.5 5.5 0 0 1 7.778-7.778zm0 0L15.5 7.5m0 0l3 3L22 7l-3-3m-3.5 3.5L19 4"></path></svg>
                        Password Lama
                    </label>
                    <input type="password" name="password_lama" placeholder="Masukkan password lama" required>
                </div>

                <div class="form-group">
                    <label>
                        <!-- Lock Icon -->
                        <svg viewBox="0 0 24 24"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                        Password Baru
                    </label>
                    <input type="password" name="password_baru" placeholder="Masukkan password baru (minimal 6 karakter)" required>
                </div>

                <div class="form-group">
                    <label>
                        <!-- Shield Check Icon -->
                        <svg viewBox="0 0 24 24"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><path d="m9 12 2 2 4-4"></path></svg>
                        Konfirmasi Password Baru
                    </label>
                    <input type="password" name="konfirmasi_baru" placeholder="Ulangi password baru" required>
                </div>

                <button type="submit" class="btn">
                    <!-- Save Icon -->
                    <svg viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
                    Simpan Password Baru
                </button>
            </form>
        </div>
    </div>

    
    <script src="../assets/js/sidebar.js"></script>

</body>
</html>