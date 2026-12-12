<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sousrica Restaurant - Manadonese Cuisine</title>
    <link href="https://fonts.googleapis.com/css2?family=Playfair+Display:wght@500;700&family=Poppins:wght@300;400;500;600&display=swap" rel="stylesheet">
    
        <link rel="stylesheet" href="assets/css/index.css">
</head>
<body>

    <main class="hero-section">
        <div class="hero-content">
            <h1>Savor Every Moment with <span>Every Bite</span></h1>
            <p>
                Selamat datang di Sousrica. Nikmati kelezatan autentik cita rasa Manado terbaik, disajikan istimewa khusus untuk menemani momen bersantap Anda hari ini. Silakan jelajahi pilihan menu favorit kami.
            </p>
            <button class="btn-action" onclick="openModal(event)">Lihat Menu & Pesan</button>
        </div>
    </main>

    <div class="modal-overlay" id="tableModal">
        <div class="modal-card">
            <h3>Pilih Nomor Meja Anda</h3>
            <p>Silakan tentukan nomor meja Anda sebelum mulai menjelajahi menu dan memesan.</p>
            
            <div class="table-grid">
                <?php for ($i = 1; $i <= 25; $i++): ?>
                    <a href="pelanggan/menu.php?meja=<?= $i ?>" class="table-btn">Meja <?= $i ?></a>
                <?php endfor; ?>
            </div>

            <button class="btn-close" onclick="closeModal()">Tutup</button>
        </div>
    </div>

    <footer class="footer">
        © 2026 Sousrica Restaurant • All Rights Reserved
    </footer>

        <script src="assets/js/index.js"></script>

</body>
</html>