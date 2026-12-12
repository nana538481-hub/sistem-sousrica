<?php
// Batas waktu sesi: 30 menit tanpa aktivitas.
$batas_waktu_inaktif = 30 * 60;

if (session_status() === PHP_SESSION_NONE) {
    ini_set("session.gc_maxlifetime", (string)$batas_waktu_inaktif);

    $parameter_cookie = session_get_cookie_params();

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => $parameter_cookie["path"] ?: "/",
        "domain" => $parameter_cookie["domain"],
        "secure" => (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off"),
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

$waktuSekarang = time();
if (
    isset($_SESSION["last_activity"]) &&
    ($waktuSekarang - (int)$_SESSION["last_activity"]) >= $batas_waktu_inaktif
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
} elseif (!empty($_SESSION)) {
    $_SESSION["last_activity"] = $waktuSekarang;
}

require_once "config/koneksi.php";

$error = "";
$success = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $usernameAdmin = trim($_POST["username_admin"] ?? "");
    $passwordRecovery = $_POST["password_recovery"] ?? "";
    $passwordBaru = $_POST["password_baru"] ?? "";
    $konfirmasiPassword = $_POST["konfirmasi_password"] ?? "";

    if (
        $usernameAdmin === "" ||
        $passwordRecovery === "" ||
        $passwordBaru === "" ||
        $konfirmasiPassword === ""
    ) {

        $error = "Semua kolom wajib diisi.";

    } elseif (strlen($passwordBaru) < 8) {

        $error = "Password baru minimal 8 karakter.";

    } elseif ($passwordBaru !== $konfirmasiPassword) {

        $error = "Konfirmasi password tidak cocok.";

    } else {

        /*
         * VERIFIKASI AKUN RECOVERY
         */
        $queryRecovery = "
            SELECT id, password
            FROM users
            WHERE username = ?
              AND role = 'recovery'
              AND status = 'aktif'
            LIMIT 1
        ";

        $stmtRecovery = mysqli_prepare($koneksi, $queryRecovery);

        $recoveryUsername = "recovery_sousrica";
        mysqli_stmt_bind_param(
            $stmtRecovery,
            "s",
            $recoveryUsername
        );

        mysqli_stmt_execute($stmtRecovery);

        $resultRecovery = mysqli_stmt_get_result($stmtRecovery);
        $recovery = mysqli_fetch_assoc($resultRecovery);

        mysqli_stmt_close($stmtRecovery);

        if (
            !$recovery ||
            !password_verify($passwordRecovery, $recovery["password"])
        ) {

            $error = "Verifikasi akun pemulihan gagal.";

        } else {

            /*
             * CARI AKUN ADMIN YANG AKTIF
             */
            $queryAdmin = "
                SELECT id
                FROM users
                WHERE username = ?
                  AND role = 'admin'
                  AND status = 'aktif'
                LIMIT 1
            ";

            $stmtAdmin = mysqli_prepare($koneksi, $queryAdmin);

            mysqli_stmt_bind_param(
                $stmtAdmin,
                "s",
                $usernameAdmin
            );

            mysqli_stmt_execute($stmtAdmin);

            $resultAdmin = mysqli_stmt_get_result($stmtAdmin);
            $admin = mysqli_fetch_assoc($resultAdmin);

            mysqli_stmt_close($stmtAdmin);

            if (!$admin) {

                $error = "Akun admin tidak ditemukan atau tidak aktif.";

            } else {

                /*
                 * SIMPAN PASSWORD BARU DALAM BENTUK HASH
                 */
                $hashPasswordBaru = password_hash(
                    $passwordBaru,
                    PASSWORD_DEFAULT
                );

                $queryUpdate = "
                    UPDATE users
                    SET password = ?
                    WHERE id = ?
                      AND role = 'admin'
                ";

                $stmtUpdate = mysqli_prepare($koneksi, $queryUpdate);

                mysqli_stmt_bind_param(
                    $stmtUpdate,
                    "si",
                    $hashPasswordBaru,
                    $admin["id"]
                );

                if (mysqli_stmt_execute($stmtUpdate)) {

                    $success = "Password admin berhasil diperbarui. Silakan login kembali.";

                } else {

                    $error = "Password gagal diperbarui. Silakan coba lagi.";

                }

                mysqli_stmt_close($stmtUpdate);

            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Pemulihan Akun Admin - Sous Rica</title>

        <link rel="stylesheet" href="assets/css/pemulihan_admin.css">

</head>

<body>

    <div class="recovery-container">

        <h2>Pemulihan Akun Admin</h2>

        <p class="description">
            Gunakan akun pemulihan untuk mengatur ulang password admin.
        </p>

        <?php if ($error !== ""): ?>
            <div class="message error">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($success !== ""): ?>
            <div class="message success">
                <?= htmlspecialchars($success) ?>
                <br><br>
                <a href="login.php">Kembali ke halaman login</a>
            </div>
        <?php endif; ?>

        <?php if ($success === ""): ?>

            <form method="POST">

                <div class="form-group">
                    <label for="username_admin">Username Admin</label>
                    <input
                        type="text"
                        id="username_admin"
                        name="username_admin"
                        required
                        autocomplete="username"
                    >
                </div>

                <div class="form-group">
                    <label for="password_recovery">Password Akun Pemulihan</label>
                    <input
                        type="password"
                        id="password_recovery"
                        name="password_recovery"
                        required
                        autocomplete="current-password"
                    >
                </div>

                <div class="form-group">
                    <label for="password_baru">Password Admin Baru</label>
                    <input
                        type="password"
                        id="password_baru"
                        name="password_baru"
                        minlength="8"
                        required
                        autocomplete="new-password"
                    >
                </div>

                <div class="form-group">
                    <label for="konfirmasi_password">Konfirmasi Password Baru</label>
                    <input
                        type="password"
                        id="konfirmasi_password"
                        name="konfirmasi_password"
                        minlength="8"
                        required
                        autocomplete="new-password"
                    >
                </div>

                <button type="submit" class="btn-submit">
                    Reset Password Admin
                </button>

            </form>

        <?php endif; ?>

        <a href="login.php" class="back-link">
            Kembali ke Login
        </a>

    </div>

</body>
</html>