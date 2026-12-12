<?php
// Batas waktu sesi: 30 menit tanpa aktivitas.
$batas_waktu_inaktif = 30 * 60;

if (session_status() === PHP_SESSION_NONE) {
    // Cookie berlaku selama sesi browser.
    // Batas tidak aktif dikendalikan melalui timestamp di server.
    ini_set("session.gc_maxlifetime", (string)$batas_waktu_inaktif);

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off"),
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

require_once "config/koneksi.php";

$error = "";
$info_timeout = "";

if (isset($_GET["timeout"]) && $_GET["timeout"] === "1") {
    $info_timeout = "Sesi Anda telah berakhir karena tidak ada aktivitas selama 30 menit. Silakan masuk kembali.";
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";

    $query = "SELECT * FROM users WHERE username = ?";
    $stmt = mysqli_prepare($koneksi, $query);

    if ($stmt) {

        mysqli_stmt_bind_param($stmt, "s", $username);
        mysqli_stmt_execute($stmt);

        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);

        mysqli_stmt_close($stmt);

        if (
            $user &&
            $user["status"] === "aktif" &&
            password_verify($password, $user["password"])
        ) {

            /*
            |--------------------------------------------------------------
            | AKUN PEMULIHAN ADMIN
            | Tidak diarahkan ke dashboard operasional.
            | Tidak membuat sesi login biasa.
            |--------------------------------------------------------------
             */
            if ($user["role"] === "recovery") {

                header("Location: pemulihan_admin.php");
                exit;

            }

            /*
            |--------------------------------------------------------------
            | LOGIN PENGGUNA BIASA
            |--------------------------------------------------------------
             */
            if (
                in_array(
                    $user["role"],
                    ["admin", "owner", "kasir", "dapur"],
                    true
                )
            ) {

                session_regenerate_id(false);

                $_SESSION["id"] = $user["id"];
                $_SESSION["username"] = $user["username"];
                $_SESSION["nama"] = $user["nama"];
                $_SESSION["role"] = $user["role"];
                $_SESSION["last_activity"] = time();

                /*
                |----------------------------------------------------------
                | MENGARAHKAN PENGGUNA BERDASARKAN ROLE
                |----------------------------------------------------------
                 */

                if ($user["role"] === "admin") {
                    header("Location: admin/dashboard.php");
                    exit;
                }

                if ($user["role"] === "owner") {
                    header("Location: owner/dashboard.php");
                    exit;
                }

                if ($user["role"] === "kasir") {
                    header("Location: kasir/dashboard.php");
                    exit;
                }

                if ($user["role"] === "dapur") {
                    header("Location: dapur/dashboard.php");
                    exit;
                }

            } else {

                $error = "Role pengguna tidak dikenali.";

            }

        } else {

            $error = "Username atau password salah.";

        }

    } else {

        $error = "Terjadi kesalahan pada sistem. Silakan coba lagi.";

    }
}

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Login - Sous Rica</title>

        <link rel="stylesheet" href="assets/css/login.css">

</head>

<body>

    <div class="login-container">

        <div class="login-left">

            <img
                src="assets/images/Logo%20Sousrica.png"
                alt="Logo Sous Rica"
            >

            <p>
                Sistem Informasi Manajemen<br>
                Operasional Restoran
            </p>

        </div>


        <div class="login-right">

            <h2>Selamat Datang</h2>

            <p class="login-description">
                Silakan masuk untuk mengakses sistem.
            </p>


            <?php if ($info_timeout !== ""): ?>

                <div class="error-message">
                    <?= htmlspecialchars($info_timeout) ?>
                </div>

            <?php endif; ?>

            <?php if ($error !== ""): ?>

                <div class="error-message">
                    <?= htmlspecialchars($error) ?>
                </div>

            <?php endif; ?>


            <form method="POST">

                <div class="form-group">

                    <label for="username">
                        Username
                    </label>

                    <div class="input-wrapper">
                        <span class="input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <path d="M20 21a8 8 0 0 0-16 0"></path>
                                <circle cx="12" cy="7" r="4"></circle>
                            </svg>
                        </span>
                        <input
                            type="text"
                            id="username"
                            name="username"
                            placeholder="Masukkan username"
                            required
                        >
                    </div>

                </div>


                <div class="form-group">

                    <label for="password">
                        Password
                    </label>

                    <div class="input-wrapper">
                        <span class="input-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24">
                                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                            </svg>
                        </span>
                        <input
                            type="password"
                            id="password"
                            name="password"
                            class="password-input"
                            placeholder="Masukkan password"
                            required
                        >
                        <button
                            type="button"
                            class="toggle-password-btn"
                            id="togglePassword"
                            aria-label="Tampilkan password"
                            title="Tampilkan / sembunyikan password"
                        >
                            <svg id="eyeOpen" viewBox="0 0 24 24">
                                <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                <circle cx="12" cy="12" r="3"></circle>
                            </svg>
                            <svg id="eyeClosed" viewBox="0 0 24 24" style="display: none;">
                                <path d="M17.94 17.94A10.94 10.94 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"></path>
                                <path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"></path>
                                <line x1="1" y1="1" x2="23" y2="23"></line>
                            </svg>
                        </button>
                    </div>

                </div>


                <button
                    type="submit"
                    class="login-button"
                >
                    Masuk
                </button>

            </form>


            <p class="footer-text">
                © 2026 Sous Rica Restaurant
            </p>

        </div>

    </div>

        <script src="assets/js/login.js"></script>

</body>

</html>