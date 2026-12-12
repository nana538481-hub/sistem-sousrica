document.addEventListener("DOMContentLoaded", function () {

    const inputs = document.querySelectorAll(".auto-save-stok");
    const tanggalAktif = (document.body.dataset.tanggal || "");

    inputs.forEach(function (input) {

        let timer;

        const simpanOtomatis = function () {

            const id = input.getAttribute("data-id");
            const jumlah = input.value;
            const badge = document.getElementById("badge-" + id);

            const formData = new FormData();

            formData.append("ajax_update_stok", "1");
            formData.append("id", id);
            formData.append("jumlah", jumlah);
            formData.append("tanggal", tanggalAktif);

            fetch(
                "rekap_stok.php?tanggal=" + encodeURIComponent(tanggalAktif),
                {
                    method: "POST",
                    body: formData
                }
            )
            .then(function (res) {
                return res.json();
            })
            .then(function (data) {

                if (data.status === "ok" && badge) {

                    badge.classList.add("show");

                    setTimeout(function () {
                        badge.classList.remove("show");
                    }, 2000);

                } else {
                    console.error("Stok gagal disimpan.");
                }

            })
            .catch(function (err) {
                console.error("Gagal auto-save:", err);
            });

        };

        input.addEventListener("input", function () {

            clearTimeout(timer);

            timer = setTimeout(simpanOtomatis, 600);

        });

        input.addEventListener("change", function () {

            clearTimeout(timer);

            simpanOtomatis();

        });

    });

});
