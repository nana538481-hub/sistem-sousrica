<?php
session_start();
require_once "../config/koneksi.php";

$order_code = isset($_GET["kode"])
    ? mysqli_real_escape_string($koneksi, trim($_GET["kode"]))
    : "";

$table_filter = isset($_GET["meja"])
    ? mysqli_real_escape_string($koneksi, trim($_GET["meja"]))
    : "";

if ($order_code === "" && $table_filter === "") {
    header("Location: ../index.php");
    exit;
}

$error_msg = "";
$order = null;
$order_id = 0;
$session_id = 0;
$table_number = "";
$session_status = "";
$status_group = null;
$query_items = null;
$order_cancelled = false;
$active_items = [];
$subtotal_item = 0.0;
$ada_item_aktif = false;
$biaya_layanan = 0.0;
$grand_total = 0.0;

/* =========================================
   AMBIL DATA UTAMA PESANAN
========================================= */
if ($order_code !== "") {
    $query_order = mysqli_query(
        $koneksi,
        "SELECT o.*, ts.status AS session_status, ts.session_code
         FROM orders o
         LEFT JOIN table_sessions ts ON o.session_id = ts.id
         WHERE o.order_code = '$order_code'
         LIMIT 1"
    );
} else {
    $query_order = mysqli_query(
        $koneksi,
        "SELECT o.*, ts.status AS session_status, ts.session_code
         FROM orders o
         INNER JOIN table_sessions ts ON o.session_id = ts.id
         WHERE o.table_number = '$table_filter'
           AND LOWER(COALESCE(ts.status, '')) = 'open'
         ORDER BY o.id DESC
         LIMIT 1"
    );
}

if (!$query_order || mysqli_num_rows($query_order) === 0) {
    $error_msg = "Pesanan aktif dengan kode atau meja tersebut tidak ditemukan.";
} else {
    $order = mysqli_fetch_assoc($query_order);

    $order_id = (int) $order["id"];
    $session_id = (int) $order["session_id"];
    $table_number = $order["table_number"];
    $session_status = strtolower(trim($order["session_status"] ?? ""));

    $order_status = strtolower(trim($order["status"] ?? ""));
    $order_cancelled = in_array(
        $order_status,
        ["cancelled", "canceled"],
        true
    );

    /* =========================================
       AMBIL DETAIL PESANAN AKTIF DALAM SESI MEJA
       PESANAN BATAL TIDAK BOLEH DIHITUNG
    ========================================= */
    $query_items = mysqli_query(
        $koneksi,
        "SELECT
            od.*,
            o.order_code AS kode_terkait,
            o.status AS status_item
         FROM order_details od
         JOIN orders o ON od.order_id = o.id
         WHERE o.session_id = $session_id
           AND LOWER(o.status) NOT IN ('cancelled', 'canceled')
         ORDER BY o.id ASC, od.id ASC"
    );

    if ($query_items) {
        while ($row_item = mysqli_fetch_assoc($query_items)) {
            $ada_item_aktif = true;
            $sub_val = (float) ($row_item["subtotal"] ?? 0);
            $subtotal_item += $sub_val;
            $active_items[] = $row_item;
        }
    }

    $biaya_layanan = round($subtotal_item * 0.03);
    $grand_total = $subtotal_item + $biaya_layanan;

    /* =========================================
       CEK STATUS KESELURUHAN PESANAN AKTIF
       PESANAN BATAL TIDAK IKUT DIHITUNG
    ========================================= */
    $query_cek_status = mysqli_query(
        $koneksi,
        "SELECT
            SUM(CASE WHEN LOWER(status) = 'pending'
                THEN 1 ELSE 0 END) AS total_pending,

            SUM(CASE WHEN LOWER(status) IN ('confirmed', 'processing')
                THEN 1 ELSE 0 END) AS total_cooking,

            SUM(CASE WHEN LOWER(status) IN ('ready', 'served', 'selesai')
                THEN 1 ELSE 0 END) AS total_ready,

            COUNT(*) AS total_orders
         FROM orders
         WHERE session_id = $session_id
           AND LOWER(status) NOT IN ('cancelled', 'canceled')"
    );

    if ($query_cek_status) {
        $status_group = mysqli_fetch_assoc($query_cek_status);
    }
}

$is_session_paid = ($session_status === "closed" || $session_status === "paid");

/* =========================================
   HANDLER UNDUH STRUK RESMI (GET ?unduh_struk=1)
   HANYA TERSEDIA SAAT SESI SUDAH LUNAS / SELESAI
========================================= */
if (
    $error_msg === "" &&
    $order !== null &&
    $is_session_paid &&
    isset($_GET["unduh_struk"]) &&
    $_GET["unduh_struk"] === "1"
) {
    $safe_code_raw = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($order["order_code"] ?? "STRUK"));
    $filename = "Struk-Sousrica-" . ($safe_code_raw !== "" ? $safe_code_raw : "Pesanan") . ".html";

    $tgl_struk = !empty($order["order_date"])
        ? date("d/m/Y H:i", strtotime((string) $order["order_date"]))
        : date("d/m/Y H:i");

    $kode_tampil = htmlspecialchars((string) ($order["order_code"] ?? "-"), ENT_QUOTES, "UTF-8");
    $meja_tampil = htmlspecialchars((string) ($order["table_number"] ?? "-"), ENT_QUOTES, "UTF-8");
    $sesi_kode_tampil = htmlspecialchars((string) ($order["session_code"] ?? ("#" . $session_id)), ENT_QUOTES, "UTF-8");
    $tgl_tampil = htmlspecialchars($tgl_struk, ENT_QUOTES, "UTF-8");

    ob_start();
    ?>
    <!DOCTYPE html>
    <html lang="id">
    <head>
        <meta charset="UTF-8">
        <title>Struk Pembayaran - <?= $kode_tampil; ?></title>
        <style>
            * { box-sizing: border-box; margin: 0; padding: 0; }
            body {
                font-family: Arial, Helvetica, sans-serif;
                background: #f7f3ef;
                color: #2c2220;
                padding: 24px;
            }
            .receipt-sheet {
                max-width: 440px;
                margin: 0 auto;
                background: #ffffff;
                border: 1px solid #e6d6d2;
                border-top: 5px solid #7b1e1e;
                border-radius: 14px;
                padding: 24px 22px;
                box-shadow: 0 8px 24px rgba(0, 0, 0, 0.08);
            }
            .receipt-head {
                text-align: center;
                padding-bottom: 14px;
                border-bottom: 1px dashed #d6c5c0;
                margin-bottom: 16px;
            }
            .receipt-head h1 {
                font-size: 21px;
                color: #7b1e1e;
                margin-bottom: 4px;
            }
            .receipt-head p {
                font-size: 12px;
                color: #6d5f5b;
            }
            .receipt-meta {
                font-size: 12.5px;
                margin-bottom: 16px;
                padding-bottom: 14px;
                border-bottom: 1px dashed #d6c5c0;
            }
            .receipt-meta-row {
                display: flex;
                justify-content: space-between;
                gap: 10px;
                margin-bottom: 6px;
            }
            .receipt-meta-row span { color: #6d5f5b; }
            .receipt-meta-row strong { color: #2c2220; text-align: right; }
            .receipt-items-title {
                font-size: 11.5px;
                font-weight: bold;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                color: #7b1e1e;
                margin-bottom: 10px;
            }
            .receipt-item {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                gap: 12px;
                padding: 8px 0;
                border-bottom: 1px dotted #e8dcd8;
                font-size: 13px;
            }
            .receipt-item-name { font-weight: bold; color: #2c2220; }
            .receipt-item-sub { font-size: 11.5px; color: #756662; margin-top: 2px; }
            .receipt-item-price { font-weight: bold; color: #2c2220; white-space: nowrap; }
            .receipt-summary {
                margin-top: 14px;
                padding-top: 12px;
                border-top: 1px dashed #d6c5c0;
                font-size: 13px;
            }
            .receipt-sum-row {
                display: flex;
                justify-content: space-between;
                margin-bottom: 7px;
                color: #5a4d49;
            }
            .receipt-grand {
                display: flex;
                justify-content: space-between;
                align-items: center;
                margin-top: 10px;
                padding: 12px 14px;
                border-radius: 10px;
                background: #7b1e1e;
                color: #ffffff;
                font-size: 15px;
                font-weight: bold;
            }
            .receipt-foot {
                margin-top: 18px;
                text-align: center;
                font-size: 12px;
                color: #6d5f5b;
                line-height: 1.5;
            }
        </style>
    </head>
    <body>
        <div class="receipt-sheet">
            <div class="receipt-head">
                <h1>Sousrica Restaurant</h1>
                <p>Struk Pembayaran Resmi Pelanggan</p>
            </div>

            <div class="receipt-meta">
                <div class="receipt-meta-row">
                    <span>Kode Pesanan</span>
                    <strong><?= $kode_tampil; ?></strong>
                </div>
                <div class="receipt-meta-row">
                    <span>Nomor Meja</span>
                    <strong>Meja <?= $meja_tampil; ?></strong>
                </div>
                <div class="receipt-meta-row">
                    <span>Sesi Meja</span>
                    <strong><?= $sesi_kode_tampil; ?> (Lunas)</strong>
                </div>
                <div class="receipt-meta-row">
                    <span>Waktu</span>
                    <strong><?= $tgl_tampil; ?></strong>
                </div>
            </div>

            <div class="receipt-items-title">Rincian Item Lunas</div>

            <?php if (!empty($active_items)): ?>
                <?php foreach ($active_items as $ritem): ?>
                    <?php
                    $r_name = htmlspecialchars((string) ($ritem["menu_name"] ?? ""), ENT_QUOTES, "UTF-8");
                    $r_qty = (int) ($ritem["quantity"] ?? 0);
                    $r_price = number_format((float) ($ritem["price"] ?? 0), 0, ",", ".");
                    $r_sub = number_format((float) ($ritem["subtotal"] ?? 0), 0, ",", ".");
                    $r_ref = htmlspecialchars((string) ($ritem["kode_terkait"] ?? ""), ENT_QUOTES, "UTF-8");
                    ?>
                    <div class="receipt-item">
                        <div>
                            <div class="receipt-item-name"><?= $r_name; ?></div>
                            <div class="receipt-item-sub"><?= $r_qty; ?>x @ Rp<?= $r_price; ?><?= $r_ref !== "" ? " • Ref: " . $r_ref : ""; ?></div>
                        </div>
                        <div class="receipt-item-price">Rp<?= $r_sub; ?></div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="receipt-item">
                    <div class="receipt-item-sub">Tidak ada item aktif pada struk ini.</div>
                </div>
            <?php endif; ?>

            <div class="receipt-summary">
                <div class="receipt-sum-row">
                    <span>Subtotal Keseluruhan</span>
                    <strong>Rp<?= number_format($subtotal_item, 0, ",", "."); ?></strong>
                </div>
                <div class="receipt-sum-row">
                    <span>Biaya Layanan (3%)</span>
                    <strong>Rp<?= number_format($biaya_layanan, 0, ",", "."); ?></strong>
                </div>
                <div class="receipt-grand">
                    <span>Total Tagihan Lunas</span>
                    <span>Rp<?= number_format($grand_total, 0, ",", "."); ?></span>
                </div>
            </div>

            <div class="receipt-foot">
                Terima kasih telah berkunjung ke Sousrica Restaurant.<br>
                Simpan struk digital ini sebagai bukti transaksi lunas.
            </div>
        </div>
    </body>
    </html>
    <?php
    $receipt_html = ob_get_clean();

    header("Content-Type: text/html; charset=UTF-8");
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header("Content-Length: " . strlen($receipt_html));
    header("Cache-Control: no-store, no-cache, must-revalidate");
    echo $receipt_html;
    exit;
}

$download_struk_url = "status_pesanan.php?"
    . ($order_code !== "" ? "kode=" . urlencode($order_code) : "kode=" . urlencode((string) ($order["order_code"] ?? "")))
    . ($table_number !== "" ? "&meja=" . urlencode((string) $table_number) : "")
    . "&unduh_struk=1";

$menu_url_kembali = "menu.php" . ($table_number !== "" ? "?meja=" . urlencode($table_number) : "");
$menu_url_error = "menu.php" . ($table_filter !== "" ? "?meja=" . urlencode($table_filter) : "");
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Status Pesanan - Sousrica</title>

    <?php if (
        $error_msg === "" &&
        $session_status === "open" &&
        !$order_cancelled
    ): ?>
        <meta http-equiv="refresh" content="10">
    <?php endif; ?>

    <link rel="stylesheet" href="../assets/css/pelanggan_status_pesanan.css">
</head>
<body>

<div class="tracking-container">

    <div class="brand-header">
        <h1>Sousrica Restaurant</h1>
        <p>Status Pelacakan Pesanan Meja Anda</p>
    </div>

    <?php if ($error_msg !== ""): ?>

        <div class="alert-error">
            <?= htmlspecialchars($error_msg) ?>
        </div>

        <div class="action-bar">
            <a href="<?= htmlspecialchars($menu_url_error, ENT_QUOTES, "UTF-8") ?>" class="btn-back-menu">Kembali ke Menu</a>
        </div>

    <?php else: ?>

        <?php if ($order_cancelled): ?>
            <div class="alert-cancelled">
                <strong>Pesanan Ini Telah Dibatalkan</strong><br>
                Pesanan dengan kode
                <?= htmlspecialchars($order["order_code"]) ?>
                dibatalkan oleh pihak restoran.<br>
                Pesanan ini tidak termasuk dalam tagihan meja Anda.
            </div>
        <?php endif; ?>

        <?php if ($is_session_paid): ?>
            <div class="receipt-success-banner">
                Pembayaran Berhasil!<br>
                <span style="font-size: 12px; font-weight: normal;">
                    Terima kasih telah berkunjung ke Sousrica Restaurant.
                    Meja ini telah lunas.
                </span>
            </div>
        <?php endif; ?>

        <div class="order-info-card">
            <div>
                <span>Kode Pesanan:</span>
                <strong>
                    <?= htmlspecialchars($order["order_code"]) ?>
                </strong>
            </div>

            <div style="text-align: right;">
                <span>Nomor Meja:</span>
                <strong>
                    Meja <?= htmlspecialchars($order["table_number"]) ?>
                </strong>
            </div>
        </div>

        <div class="status-box">
            <h3>Status Meja Anda:</h3>

            <?php
            $status_teks = "Sedang Disiapkan Dapur";
            $badge_class = "status-cooking";

            $total_pending = isset($status_group["total_pending"]) ? (int) $status_group["total_pending"] : 0;
            $total_cooking = isset($status_group["total_cooking"]) ? (int) $status_group["total_cooking"] : 0;
            $total_ready   = isset($status_group["total_ready"])   ? (int) $status_group["total_ready"]   : 0;
            $total_orders  = isset($status_group["total_orders"])  ? (int) $status_group["total_orders"]  : 0;

            if ($order_cancelled) {
                $status_teks = "Pesanan Dibatalkan";
                $badge_class = "status-cancelled";
            } elseif ($is_session_paid) {
                $status_teks = "Lunas (Selesai)";
                $badge_class = "status-paid";
            } elseif (
                $total_orders > 0 &&
                $total_ready === $total_orders
            ) {
                $status_teks = "Pesanan Siap Disajikan / Selesai";
                $badge_class = "status-served";
            } elseif (
                $total_pending > 0 &&
                $total_cooking === 0 &&
                $total_ready === 0
            ) {
                $status_teks = "Menunggu Konfirmasi";
                $badge_class = "status-pending";
            }
            ?>

            <span class="status-badge <?= $badge_class ?>">
                <?= htmlspecialchars($status_teks) ?>
            </span>
        </div>

        <div class="section-title">
            <?=
                $is_session_paid
                ? "Struk Pembayaran / Rincian Tagihan Lunas"
                : "Ringkasan Seluruh Pesanan Meja Ini (Termasuk Tambahan)"
            ?>
        </div>

        <div class="item-list">

            <?php if (!empty($active_items)): ?>
                <?php foreach ($active_items as $item): ?>
                    <?php $subtotal = (float) ($item["subtotal"] ?? 0); ?>

                    <div class="item-row">
                        <div class="item-detail">
                            <span class="item-name">
                                <?= htmlspecialchars($item["menu_name"]) ?>
                            </span>

                            <span class="item-qty">
                                <?= (int) $item["quantity"] ?>x
                                @ Rp<?= number_format(
                                    (float) $item["price"],
                                    0,
                                    ",",
                                    "."
                                ) ?>

                                <span style="color: #999; font-size: 11px;">
                                    (Ref:
                                    <?= htmlspecialchars($item["kode_terkait"]) ?>)
                                </span>
                            </span>
                        </div>

                        <div class="item-price">
                            Rp<?= number_format($subtotal, 0, ",", ".") ?>
                        </div>
                    </div>

                <?php endforeach; ?>
            <?php endif; ?>

            <?php if (!$ada_item_aktif): ?>
                <div class="empty-items">
                    Tidak ada pesanan aktif pada meja ini.
                </div>
            <?php endif; ?>

        </div>

        <div class="calc-row" style="margin-top: 10px;">
            <span>Subtotal Keseluruhan</span>
            <span>
                Rp<?= number_format($subtotal_item, 0, ",", ".") ?>
            </span>
        </div>

        <div class="calc-row"
             style="border-bottom: 1px solid #eee; padding-bottom: 10px;">
            <span>Biaya Layanan (3%)</span>
            <span>
                Rp<?= number_format($biaya_layanan, 0, ",", ".") ?>
            </span>
        </div>

        <div class="total-row">
            <span>Total Tagihan Meja:</span>
            <span>
                Rp<?= number_format($grand_total, 0, ",", ".") ?>
            </span>
        </div>

        <?php if ($is_session_paid): ?>

            <div class="payment-note"
                 style="background: #f0fdf4; border-color: #bbf7d0; color: #166534;">
                <strong>Nota Digital:</strong>
                Transaksi Anda telah diselesaikan oleh kasir.
                Anda dapat mengunduh struk pembayaran langsung melalui tombol di bawah ini.
            </div>

            <div class="action-bar">
                <a href="<?= htmlspecialchars($download_struk_url, ENT_QUOTES, "UTF-8") ?>" class="btn-download-struk">
                    Unduh Struk
                </a>
            </div>

        <?php else: ?>

            <div class="payment-note">
                <strong>Informasi Pembayaran:</strong>
                Pembayaran dilakukan di kasir secara bersamaan
                setelah Anda selesai menikmati seluruh hidangan
                (Pay Later). Silakan tunjukkan kode pesanan Anda
                saat membayar.
            </div>

        <?php endif; ?>

        <?php if ($session_status === "open" && !$order_cancelled): ?>
            <div class="action-bar">
                <a href="<?= htmlspecialchars($menu_url_kembali) ?>" class="btn-back-menu">
                    + Tambah Pesanan Meja <?= htmlspecialchars($table_number) ?>
                </a>
            </div>
        <?php endif; ?>

    <?php endif; ?>

</div>

<?php if ($error_msg !== "" || $is_session_paid || $order_cancelled): ?>
<script>
    try {
        localStorage.removeItem("sousrica_last_order_code");
        localStorage.removeItem("sousrica_last_order_table");
    } catch (e) {}
</script>
<?php endif; ?>

</body>
</html>