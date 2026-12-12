<?php
$batasWaktuSesi = 1800; // 30 menit tanpa aktivitas

if (session_status() === PHP_SESSION_NONE) {
    ini_set("session.gc_maxlifetime", (string) $batasWaktuSesi);

    session_set_cookie_params([
        "lifetime" => 0,
        "path" => "/",
        "secure" => (
            isset($_SERVER["HTTPS"]) &&
            $_SERVER["HTTPS"] !== "off"
        ),
        "httponly" => true,
        "samesite" => "Lax"
    ]);

    session_start();
}

require_once "../config/koneksi.php";

/*
|--------------------------------------------------------------------------
| CEK LOGIN & ROLE KASIR
|--------------------------------------------------------------------------
*/
if (
    !isset($_SESSION['id']) ||
    empty($_SESSION['id']) ||
    !isset($_SESSION['role']) ||
    $_SESSION['role'] !== 'kasir'
) {
    $_SESSION = [];
    session_destroy();
    header("Location: ../login.php");
    exit;
}

/*
|--------------------------------------------------------------------------
| CEK SESSION TIMEOUT 30 MENIT TANPA AKTIVITAS
|--------------------------------------------------------------------------
*/
$waktuSekarang = time();

if (
    isset($_SESSION['last_activity']) &&
    ($waktuSekarang - (int) $_SESSION['last_activity']) >= $batasWaktuSesi
) {
    $_SESSION = [];

    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            "",
            $waktuSekarang - 42000,
            $params["path"],
            $params["domain"] ?? "",
            $params["secure"],
            $params["httponly"]
        );
    }

    session_destroy();
    header("Location: ../login.php?timeout=1");
    exit;
}

$_SESSION['last_activity'] = $waktuSekarang;

// Endpoint heartbeat untuk memperbarui aktivitas session dari klien
if (
    $_SERVER["REQUEST_METHOD"] === "POST" &&
    isset($_SERVER["HTTP_X_SESSION_ACTIVITY"]) &&
    $_SERVER["HTTP_X_SESSION_ACTIVITY"] === "1"
) {
    http_response_code(204);
    exit;
}

$nama_kasir = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Kasir";

/*
|--------------------------------------------------------------------------
| Ambil semua session meja yang masih aktif
|--------------------------------------------------------------------------
| Satu kartu = satu session/meja.
*/
$sql = "
    SELECT
        ts.id AS session_id,
        ts.session_code,
        ts.table_number,
        ts.opened_at,

        COUNT(o.id) AS jumlah_pesanan,

        SUM(
            CASE
                WHEN o.status IN ('pending', 'confirmed', 'processing')
                THEN 1
                ELSE 0
            END
        ) AS pesanan_belum_siap,

        SUM(
            CASE
                WHEN o.status IN ('ready', 'served')
                THEN 1
                ELSE 0
            END
        ) AS pesanan_siap

    FROM table_sessions ts

    LEFT JOIN orders o
        ON o.session_id = ts.id
        AND o.status != 'cancelled'

    WHERE ts.status = 'open'
  AND EXISTS (
      SELECT 1
      FROM orders o2
      WHERE o2.session_id = ts.id
        AND o2.status != 'cancelled'
  )

    GROUP BY
        ts.id,
        ts.session_code,
        ts.table_number,
        ts.opened_at

    ORDER BY ts.opened_at ASC
";

$result = mysqli_query($koneksi, $sql);

if (!$result) {
    die("Query gagal: " . mysqli_error($koneksi));
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Meja Aktif - Sousrica</title>

        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/kasir_meja_aktif.css">
</head>

<body>

    <?php include __DIR__ . "/../includes/sidebar.php"; ?>

<div class="main">

    <div class="header">
        <h1>🪑 Meja Aktif</h1>
        <p>Daftar meja dine-in yang masih memiliki session aktif.</p>
    </div>

    <div class="container">

        <a href="dashboard.php" class="back">
            ← Kembali ke Dashboard
        </a>

        <?php if (mysqli_num_rows($result) === 0): ?>

            <div class="empty">
                <h2>Tidak Ada Meja Aktif</h2>
                <p>Belum ada meja dine-in yang sedang aktif.</p>
            </div>

        <?php else: ?>

            <div class="meja-grid">

                <?php while ($meja = mysqli_fetch_assoc($result)): ?>

                    <?php
                        $belum_siap = (int) $meja['pesanan_belum_siap'];

                        if ($belum_siap > 0) {
                            $status_text = "Masih Diproses";
                            $status_class = "badge-proses";
                        } else {
                            $status_text = "Siap Dibayar";
                            $status_class = "badge-bayar";
                        }
                    ?>

                    <div class="meja-card">

                        <div class="meja-title">
                            <h2>
                                Meja <?= htmlspecialchars($meja['table_number'], ENT_QUOTES, 'UTF-8'); ?>
                            </h2>

                            <span class="badge <?= $status_class ?>">
                                <?= htmlspecialchars($status_text, ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </div>

                        <div class="info">

                            <div class="info-row">
                                <span>Session</span>
                                <strong>
                                    #<?= (int) $meja['session_id']; ?>
                                </strong>
                            </div>

                            <div class="info-row">
                                <span>Jumlah pesanan</span>
                                <strong>
                                    <?= (int) $meja['jumlah_pesanan']; ?>
                                </strong>
                            </div>

                            <div class="info-row">
                                <span>Belum siap</span>
                                <strong>
                                    <?= $belum_siap; ?>
                                </strong>
                            </div>

                            <div class="info-row">
                                <span>Siap</span>
                                <strong>
                                    <?= (int) $meja['pesanan_siap']; ?>
                                </strong>
                            </div>

                        </div>

                        <a
                            href="detail_meja.php?session_id=<?= (int) $meja['session_id']; ?>"
                            class="btn-detail"
                        >
                            Lihat Detail Meja
                        </a>

                    </div>

                <?php endwhile; ?>

            </div>

        <?php endif; ?>

    </div>

</div>

<script src="../assets/js/sidebar.js"></script>
<script src="../assets/js/session_heartbeat.js"></script>

</body>
</html>