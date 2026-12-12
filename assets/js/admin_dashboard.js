document.addEventListener("DOMContentLoaded", function () {
    // Format Tanggal Hari Ini
    const currentDateEl = document.getElementById("current-date");
    if (currentDateEl) {
        const today = new Date();
        const options = {
            weekday: "long",
            day: "numeric",
            month: "long",
            year: "numeric"
        };
        currentDateEl.textContent = today.toLocaleDateString("id-ID", options);
    }

    // Inisialisasi Chart.js Grafik Interaktif
    const chartCanvas = document.getElementById("sousricaAdminChart");
    if (chartCanvas && typeof Chart !== "undefined") {
        let labels = [];
        let values = [];

        try {
            labels = JSON.parse(chartCanvas.dataset.labels || "[]");
            values = JSON.parse(chartCanvas.dataset.values || "[]");
        } catch (err) {
            labels = [];
            values = [];
        }

        const ctx = chartCanvas.getContext("2d");
        new Chart(ctx, {
            type: "line",
            data: {
                labels: labels,
                datasets: [{
                    data: values,
                    borderColor: "#7b1e1e",
                    backgroundColor: "rgba(123, 30, 30, 0.12)",
                    fill: true,
                    tension: 0.3,
                    pointRadius: 4,
                    pointBackgroundColor: "#7b1e1e",
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    },
                    tooltip: {
                        callbacks: {
                            label: function (context) {
                                return " Rp" + new Intl.NumberFormat("id-ID").format(context.parsed.y || 0);
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: function (value) {
                                return "Rp" + new Intl.NumberFormat("id-ID", {
                                    notation: "compact"
                                }).format(value);
                            }
                        }
                    },
                    x: {
                        grid: {
                            display: false
                        }
                    }
                }
            }
        });
    }

    // Timeout otomatis setelah 30 menit tanpa aktivitas pengguna.
    (function () {
        const batasWaktuInaktif = 30 * 60 * 1000;
        const intervalHeartbeat = 60 * 1000;

        let waktuAktivitasTerakhir = Date.now();
        let timerLogout;

        function logoutKarenaTidakAktif() {
            window.location.href = "../logout.php?timeout=1";
        }

        function perbaruiAktivitas() {
            waktuAktivitasTerakhir = Date.now();

            clearTimeout(timerLogout);

            timerLogout = setTimeout(
                logoutKarenaTidakAktif,
                batasWaktuInaktif
            );
        }

        [
            "mousemove",
            "mousedown",
            "keydown",
            "scroll",
            "touchstart",
            "click"
        ].forEach(function (eventName) {
            document.addEventListener(
                eventName,
                perbaruiAktivitas,
                { passive: true }
            );
        });

        // Heartbeat dikirim hanya jika masih ada aktivitas baru-baru ini.
        setInterval(function () {
            const waktuSejakAktivitas = Date.now() - waktuAktivitasTerakhir;

            if (waktuSejakAktivitas >= batasWaktuInaktif) {
                logoutKarenaTidakAktif();
                return;
            }

            if (waktuSejakAktivitas < intervalHeartbeat) {
                fetch("dashboard.php?heartbeat=1", {
                    method: "POST",
                    credentials: "same-origin",
                    cache: "no-store"
                })
                .then(function (response) {
                    if (response.status === 401 || response.redirected) {
                        window.location.href = "../login.php?timeout=1";
                    }
                })
                .catch(function () {
                    // Kegagalan jaringan tidak mengubah fungsi dashboard.
                });
            }
        }, intervalHeartbeat);

        perbaruiAktivitas();
    })();
});
