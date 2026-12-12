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

$pesan_sukses = "";
$pesan_error = "";

// ==========================================
// 2. TOKEN CSRF
// ==========================================
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_token"];

// ==========================================
// 3. PROSES FORM
// ==========================================
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    // Validasi token keamanan
    if (!hash_equals($csrf_token, $_POST["csrf_token"] ?? "")) {
        $pesan_error = "Permintaan tidak valid. Silakan coba kembali.";
    } else {

        $aksi = $_POST["aksi"] ?? "";

        // --------------------------------------
        // A. ATUR / GANTI PASSWORD AKUN ROLE SISTEM
        // --------------------------------------
        if ($aksi === "reset_password") {

            $id_target = (int)($_POST["id_target"] ?? 0);
            $password_baru = $_POST["password_baru"] ?? "";
            $konfirmasi = $_POST["konfirmasi_password"] ?? "";

            if ($id_target <= 0) {
                $pesan_error = "ID akun tidak valid.";
            } elseif ($id_target === (int)$_SESSION["id"]) {
                $pesan_error = "Admin tidak dapat mengatur password akun sendiri melalui menu ini. Gunakan menu Ganti Password.";
            } elseif (strlen($password_baru) < 8) {
                $pesan_error = "Password baru minimal 8 karakter.";
            } elseif ($password_baru !== $konfirmasi) {
                $pesan_error = "Konfirmasi password tidak sesuai.";
            } else {

                $stmtCek = mysqli_prepare(
                    $koneksi,
                    "SELECT id FROM users WHERE id = ? AND role IN ('admin', 'owner', 'kasir', 'dapur') LIMIT 1"
                );

                if (!$stmtCek) {
                    $pesan_error = "Gagal memeriksa data akun.";
                } else {
                    mysqli_stmt_bind_param($stmtCek, "i", $id_target);
                    mysqli_stmt_execute($stmtCek);
                    $resCek = mysqli_stmt_get_result($stmtCek);
                    $targetAda = mysqli_fetch_assoc($resCek);
                    mysqli_stmt_close($stmtCek);

                    if (!$targetAda) {
                        $pesan_error = "Akun role sistem tidak ditemukan.";
                    } else {
                        $password_hash = password_hash(
                            $password_baru,
                            PASSWORD_DEFAULT
                        );

                        $stmt = mysqli_prepare(
                            $koneksi,
                            "UPDATE users SET password = ? WHERE id = ? AND role IN ('admin', 'owner', 'kasir', 'dapur')"
                        );

                        if ($stmt) {
                            mysqli_stmt_bind_param(
                                $stmt,
                                "si",
                                $password_hash,
                                $id_target
                            );

                            if (mysqli_stmt_execute($stmt)) {
                                $pesan_sukses = "Password akun berhasil diperbarui.";
                            } else {
                                $pesan_error = "Gagal memperbarui password.";
                            }

                            mysqli_stmt_close($stmt);
                        } else {
                            $pesan_error = "Gagal menyiapkan pembaruan password.";
                        }
                    }
                }
            }
        }

        // --------------------------------------
        // B. UBAH STATUS AKUN
        // --------------------------------------
        elseif ($aksi === "toggle_status") {

            $id_target = (int)($_POST["id_target"] ?? 0);

            if ($id_target <= 0) {
                $pesan_error = "ID akun tidak valid.";
            } elseif ($id_target === (int)$_SESSION["id"]) {
                $pesan_error = "Akun Admin yang sedang digunakan tidak dapat dinonaktifkan.";
            } else {

                $stmt = mysqli_prepare(
                    $koneksi,
                    "SELECT role, status FROM users WHERE id = ? AND role IN ('admin', 'owner', 'kasir', 'dapur') LIMIT 1"
                );

                if (!$stmt) {
                    $pesan_error = "Gagal memeriksa status akun.";
                } else {
                    mysqli_stmt_bind_param($stmt, "i", $id_target);
                    mysqli_stmt_execute($stmt);

                    $result_target = mysqli_stmt_get_result($stmt);
                    $target = mysqli_fetch_assoc($result_target);

                    mysqli_stmt_close($stmt);

                    if (!$target) {
                        $pesan_error = "Akun tidak ditemukan.";
                    } elseif ($target["role"] === "admin") {
                        $pesan_error = "Status akun Admin tidak dapat diubah melalui menu ini.";
                    } else {

                        $status_baru = (
                            $target["status"] === "aktif"
                        ) ? "nonaktif" : "aktif";

                        $stmt = mysqli_prepare(
                            $koneksi,
                            "UPDATE users SET status = ? WHERE id = ? AND role IN ('owner', 'kasir', 'dapur')"
                        );

                        if ($stmt) {
                            mysqli_stmt_bind_param(
                                $stmt,
                                "si",
                                $status_baru,
                                $id_target
                            );

                            if (mysqli_stmt_execute($stmt)) {
                                $pesan_sukses = "Status akun berhasil diubah menjadi " .
                                    strtoupper($status_baru) . ".";
                            } else {
                                $pesan_error = "Gagal mengubah status akun.";
                            }

                            mysqli_stmt_close($stmt);
                        } else {
                            $pesan_error = "Gagal menyiapkan perubahan status akun.";
                        }
                    }
                }
            }
        }
    }
}

// ==========================================
// 4. AMBIL DATA PENGGUNA
// ==========================================
$users_list = [];

$result = mysqli_query(
    $koneksi,
    "SELECT id, username, nama, role, status, created_at
     FROM users
     WHERE role IN ('admin', 'owner', 'kasir', 'dapur')
     ORDER BY FIELD(role, 'admin', 'owner', 'kasir', 'dapur'), id ASC"
);

if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $users_list[] = $row;
    }
}

// Fungsi keamanan output HTML
function e($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        "UTF-8"
    );
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Manajemen Akun Pengguna - Sousrica</title>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/sidebar.css">
<link rel="stylesheet" href="../assets/css/admin_manajemen_user.css">
</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<main class="main-content">

<div class="topbar">
    <div class="topbar-left">
        <h1>Manajemen Akun Pengguna</h1>
        <p>Atur password dan status aktif akun untuk role sistem yang tersedia (Admin, Owner, Kasir, dan Dapur).</p>
    </div>

    <div class="topbar-date">
        <span class="date-label">Hari ini</span>
        <span id="current-date">-</span>
    </div>
</div>

<?php if ($pesan_sukses !== ""): ?>
    <div class="alert success"><?= e($pesan_sukses) ?></div>
<?php endif; ?>

<?php if ($pesan_error !== ""): ?>
    <div class="alert error"><?= e($pesan_error) ?></div>
<?php endif; ?>


<!-- ====================================== -->
<!-- INFORMASI ROLE SISTEM -->
<!-- ====================================== -->

<section class="card role-info-card">
    <h3>Role Pengguna Sistem</h3>
    <p class="role-info-desc">
        Akun dan role pengguna telah ditetapkan oleh sistem (<strong>Admin</strong>, <strong>Owner</strong>, <strong>Kasir</strong>, dan <strong>Dapur</strong>).
        Admin hanya mengelola pengaturan password serta status aktif/nonaktif akun yang tersedia.
    </p>
    <div class="role-pill-list">
        <span class="badge badge-role">ADMIN</span>
        <span class="badge badge-role">OWNER</span>
        <span class="badge badge-role">KASIR</span>
        <span class="badge badge-role">DAPUR</span>
    </div>
</section>


<!-- ====================================== -->
<!-- TABEL DAFTAR PENGGUNA -->
<!-- ====================================== -->

<section class="card">

    <h3>Daftar Akun Berdasarkan Role Sistem</h3>

    <div class="table-wrap">

        <table>

            <thead>
                <tr>
                    <th>ID</th>
                    <th>Role</th>
                    <th>Nama</th>
                    <th>Username</th>
                    <th>Status</th>
                    <th>Tanggal Dibuat</th>
                    <th>Pengaturan Password &amp; Status</th>
                </tr>
            </thead>

            <tbody>

            <?php if (empty($users_list)): ?>

                <tr>
                    <td colspan="7" class="empty-table-cell">
                        Belum ada data pengguna role sistem.
                    </td>
                </tr>

            <?php else: ?>

                <?php foreach ($users_list as $usr): ?>

                    <?php
                    $status_val = $usr["status"] ?? "aktif";
                    $created_val = $usr["created_at"] ?? "-";
                    $isCurrentAdmin = ((int)$usr["id"] === (int)$_SESSION["id"]);
                    ?>

                    <tr>

                        <td><?= (int)$usr["id"] ?></td>

                        <td>
                            <span class="badge badge-role">
                                <?= e(strtoupper($usr["role"])) ?>
                            </span>
                        </td>

                        <td><?= e($usr["nama"]) ?></td>

                        <td>
                            <strong><?= e($usr["username"]) ?></strong>
                        </td>

                        <td>
                            <?php if ($status_val === "aktif"): ?>
                                <span class="badge badge-aktif">AKTIF</span>
                            <?php else: ?>
                                <span class="badge badge-nonaktif">NONAKTIF</span>
                            <?php endif; ?>
                        </td>

                        <td><?= e($created_val) ?></td>

                        <td>

                            <!-- FORM ATUR / GANTI PASSWORD -->
                            <?php if (!$isCurrentAdmin): ?>

                                <form method="POST"
                                      action="manajemen_user.php"
                                      class="action-form">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= e($csrf_token) ?>">

                                    <input type="hidden"
                                           name="aksi"
                                           value="reset_password">

                                    <input type="hidden"
                                           name="id_target"
                                           value="<?= (int)$usr["id"] ?>">

                                    <div class="reset-box">

                                        <input type="password"
                                               name="password_baru"
                                               minlength="8"
                                               placeholder="Password baru (min. 8 karakter)"
                                               required>

                                        <input type="password"
                                               name="konfirmasi_password"
                                               minlength="8"
                                               placeholder="Konfirmasi password"
                                               required>

                                        <button type="submit"
                                                class="btn btn-reset"
                                                onclick="return confirm('Yakin ingin mengatur/mengganti password akun ini?')">
                                            Atur Password
                                        </button>

                                    </div>

                                </form>

                            <?php else: ?>

                                <span class="self-account-note">
                                    Akun sedang aktif digunakan. Ubah password melalui menu <a href="ganti_password.php">Ganti Password</a>.
                                </span>

                            <?php endif; ?>


                            <!-- FORM UBAH STATUS -->
                            <?php if ($usr["role"] !== "admin"): ?>

                                <form method="POST"
                                      action="manajemen_user.php"
                                      class="action-form">

                                    <input type="hidden"
                                           name="csrf_token"
                                           value="<?= e($csrf_token) ?>">

                                    <input type="hidden"
                                           name="aksi"
                                           value="toggle_status">

                                    <input type="hidden"
                                           name="id_target"
                                           value="<?= (int)$usr["id"] ?>">

                                    <button type="submit"
                                            class="btn <?= $status_val === "aktif" ? "btn-toggle" : "btn-aktif" ?>"
                                            onclick="return confirm('Yakin ingin mengubah status akun ini?')">

                                        <?= $status_val === "aktif" ? "Nonaktifkan" : "Aktifkan" ?>

                                    </button>

                                </form>

                            <?php endif; ?>

                        </td>

                    </tr>

                <?php endforeach; ?>

            <?php endif; ?>

            </tbody>

        </table>

    </div>

</section>

</main>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/current_date.js"></script>

</body>
</html>