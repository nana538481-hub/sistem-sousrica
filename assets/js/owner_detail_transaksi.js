// Klik area luar popup atau tekan Esc untuk kembali ke transaksi.php
        const directOverlay = document.getElementById("directModalOverlay");
        if (directOverlay) {
            directOverlay.addEventListener("click", function (e) {
                if (e.target === directOverlay) {
                    window.location.href = "transaksi.php";
                }
            });
        }

        document.addEventListener("keydown", function (e) {
            if (e.key === "Escape") {
                window.location.href = "transaksi.php";
            }
        });
