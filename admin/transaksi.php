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

$namaAdmin = $_SESSION["nama"] ?? $_SESSION["username"] ?? "Administrator";

/* =========================
   BATALKAN TRANSAKSI PENDING
========================= */

if (isset($_GET["batalkan"])) {

    $id = (int) $_GET["batalkan"];

    if ($id > 0) {

        $stmt = mysqli_prepare(
            $koneksi,
            "UPDATE transactions
             SET status = 'cancelled'
             WHERE id = ? AND status = 'pending'"
        );

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "i", $id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
        }
    }

    header("Location: transaksi.php");
    exit;
}

$query = "SELECT * FROM transactions ORDER BY transaction_date DESC";
$result = mysqli_query($koneksi, $query);

?>

<!DOCTYPE html>
<html lang="id">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Transaksi - Sous Rica</title>

        <link rel="stylesheet" href="../assets/css/sidebar.css">
    <link rel="stylesheet" href="../assets/css/admin_transaksi.css">

</head>

<body>

        <?php include __DIR__ . "/../includes/sidebar.php"; ?>

    <div class="main-content">

        <!-- =========================
             MAIN CONTENT
        ========================= -->

        <div class="container">

            <div class="page-header">

                <h1>Transaksi</h1>

                <p>
                    Daftar transaksi restoran Sous Rica
                </p>

            </div>

            <!-- =========================
                 SUMMARY
            ========================= -->

            <?php

            $total_transaksi = $result ? mysqli_num_rows($result) : 0;

            $total_paid = 0;
            $total_pending = 0;

            if ($total_transaksi > 0) {

                mysqli_data_seek($result, 0);

                while ($summary = mysqli_fetch_assoc($result)) {

                    if ($summary["status"] === "paid") {
                        $total_paid++;
                    }

                    if ($summary["status"] === "pending") {
                        $total_pending++;
                    }

                }

                mysqli_data_seek($result, 0);
            }

            ?>

            <div class="summary-grid">

                <!-- TOTAL TRANSAKSI -->

                <div class="summary-card">

                    <div class="summary-icon total">

                        <!-- Receipt Icon -->
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"></path>
                            <path d="M9 7h6"></path>
                            <path d="M9 11h6"></path>
                            <path d="M9 15h4"></path>
                        </svg>

                    </div>

                    <div class="summary-content">

                        <span>Total Transaksi</span>

                        <strong>
                            <?= $total_transaksi; ?>
                        </strong>

                    </div>

                </div>

                <!-- TRANSAKSI PAID -->

                <div class="summary-card">

                    <div class="summary-icon paid">

                        <!-- Check Circle Icon -->
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <circle cx="12" cy="12" r="9"></circle>
                            <path d="m8.5 12 2.3 2.3 4.7-5"></path>
                        </svg>

                    </div>

                    <div class="summary-content">

                        <span>Transaksi Paid</span>

                        <strong>
                            <?= $total_paid; ?>
                        </strong>

                    </div>

                </div>

                <!-- TRANSAKSI PENDING -->

                <div class="summary-card">

                    <div class="summary-icon pending">

                        <!-- Clock Icon -->
                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                            stroke-width="1.8"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        >
                            <circle cx="12" cy="12" r="9"></circle>
                            <path d="M12 7v5l3 2"></path>
                        </svg>

                    </div>

                    <div class="summary-content">

                        <span>Transaksi Pending</span>

                        <strong>
                            <?= $total_pending; ?>
                        </strong>

                    </div>

                </div>

            </div>

            <!-- =========================
                 TRANSACTION TABLE
            ========================= -->

            <div class="table-card">

                <div class="table-header">

                    <div>

                        <h3>Daftar Transaksi</h3>

                        <p>
                            Riwayat transaksi restoran
                        </p>

                    </div>

                </div>

                <table>

                    <thead>

                        <tr>

                            <th>No.</th>
                            <th>Kode Transaksi</th>
                            <th>Tanggal</th>
                            <th>Jenis Order</th>
                            <th>Pembayaran</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Aksi</th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php

                        $no = 1;

                        if ($result && mysqli_num_rows($result) > 0):

                            while ($row = mysqli_fetch_assoc($result)):

                        ?>

                            <tr>

                                <td class="number">
                                    <?= $no++; ?>
                                </td>

                                <td>

                                    <span class="transaction-code">
                                        <?= htmlspecialchars(
                                            $row["transaction_code"]
                                        ); ?>
                                    </span>

                                </td>

                                <td class="date">

                                    <?= date(
                                        "d M Y H:i",
                                        strtotime($row["transaction_date"])
                                    ); ?>

                                </td>

                                <td>

                                    <span class="order-type">

                                        <?= $row["order_type"] === "dine_in"
                                            ? "Dine In"
                                            : "Takeaway"; ?>

                                    </span>

                                </td>

                                <td>

                                    <span class="payment">

                                        <?= strtoupper(
                                            $row["payment_method"] ?? "-"
                                        ); ?>

                                    </span>

                                </td>

                                <td class="total">

                                    Rp <?= number_format(
                                        (float) $row["total"],
                                        0,
                                        ",",
                                        "."
                                    ); ?>

                                </td>

                                <td>

                                    <?php if ($row["status"] === "paid"): ?>

                                        <span class="status status-paid">
                                            Paid
                                        </span>

                                    <?php elseif ($row["status"] === "pending"): ?>

                                        <span class="status status-pending">
                                            Pending
                                        </span>

                                    <?php else: ?>

                                        <span class="status status-cancelled">
                                            Cancelled
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="action-buttons">

                                        <a
                                            href="detail_transaksi.php?id=<?= (int) $row["id"]; ?>"
                                            class="btn-detail"
                                        >

                                            <!-- Eye Icon -->
                                            <svg
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                stroke-width="1.8"
                                                stroke-linecap="round"
                                                stroke-linejoin="round"
                                            >
                                                <path d="M2.5 12s3.5-6 9.5-6 9.5 6 9.5 6-3.5 6-9.5 6-9.5-6-9.5-6z"></path>
                                                <circle cx="12" cy="12" r="2.5"></circle>
                                            </svg>

                                            Detail

                                        </a>

                                        <?php if ($row["status"] === "pending"): ?>

                                            <a
                                                href="transaksi.php?batalkan=<?= (int) $row["id"]; ?>"
                                                class="btn-cancel"
                                                onclick="return confirm('Apakah Anda yakin ingin membatalkan transaksi ini?');"
                                            >

                                                <!-- X Icon -->
                                                <svg
                                                    viewBox="0 0 24 24"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    stroke-width="1.8"
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                >
                                                    <path d="M6 6l12 12"></path>
                                                    <path d="M18 6L6 18"></path>
                                                </svg>

                                                Batalkan

                                            </a>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php

                            endwhile;

                        else:

                        ?>

                            <tr>

                                <td
                                    colspan="8"
                                    class="empty-state"
                                >

                                    <div class="empty-icon">

                                        <!-- Receipt Icon -->
                                        <svg
                                            viewBox="0 0 24 24"
                                            fill="none"
                                            stroke="currentColor"
                                            stroke-width="1.8"
                                            stroke-linecap="round"
                                            stroke-linejoin="round"
                                        >
                                            <path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3z"></path>
                                            <path d="M9 7h6"></path>
                                            <path d="M9 11h6"></path>
                                            <path d="M9 15h4"></path>
                                        </svg>

                                    </div>

                                    <strong>
                                        Belum ada transaksi
                                    </strong>

                                    <span>
                                        Data transaksi akan tampil di halaman ini.
                                    </span>

                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

        <script src="../assets/js/sidebar.js"></script>

</body>

</html>