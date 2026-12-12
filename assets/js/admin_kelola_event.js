document.addEventListener('DOMContentLoaded', function() {
// Format Tanggal Hari Ini
        const today = new Date();
        const options = {
            weekday: "long",
            day: "numeric",
            month: "long",
            year: "numeric"
        };
        document.getElementById("current-date").textContent =
            today.toLocaleDateString("id-ID", options);

        // --- LIVE PREVIEW BANNER PROMO ---
        const inputBadge = document.getElementById('inputBadgeText');
        const inputJudul = document.getElementById('inputJudulEvent');
        const inputDeskripsi = document.getElementById('inputDeskripsiEvent');
        const inputPoster = document.getElementById('inputPosterImage');
        const selectStatus = document.getElementById('selectStatusPromo');

        const previewBadge = document.getElementById('previewBadge');
        const previewJudul = document.getElementById('previewJudul');
        const previewDeskripsi = document.getElementById('previewDeskripsi');
        const previewPosterWrap = document.getElementById('previewPosterWrap');
        const previewPosterImg = document.getElementById('previewPosterImg');
        const previewMenuTags = document.getElementById('previewMenuTags');
        const promoBannerPreview = document.getElementById('promoBannerPreview');
        const previewVisibilityText = document.getElementById('previewVisibilityText');
        const headerStatusPill = document.getElementById('headerStatusPill');
        const headerStatusText = document.getElementById('headerStatusText');

        let objectUrlPoster = null;

        function sinkronkanMenuTerpilih() {
            if (!previewMenuTags) return;
            const checkedBoxes = Array.from(document.querySelectorAll('#menuPickerBox input[type="checkbox"]:checked'));
            if (checkedBoxes.length === 0) {
                previewMenuTags.innerHTML = '<span class="preview-menu-tag">Belum ada menu dipilih</span>';
                return;
            }
            previewMenuTags.innerHTML = checkedBoxes.map((cb) => {
                const nama = cb.dataset.nama || 'Menu';
                const span = document.createElement('span');
                span.className = 'preview-menu-tag';
                span.textContent = nama;
                return span.outerHTML;
            }).join('');
        }

        function sinkronkanPreview() {
            if (!inputBadge || !previewBadge) return;

            previewBadge.textContent = inputBadge.value.trim() !== ''
                ? inputBadge.value
                : 'LABEL PROMO';

            previewJudul.textContent = inputJudul.value.trim() !== ''
                ? inputJudul.value
                : 'Judul Event Promo';

            previewDeskripsi.textContent = inputDeskripsi.value.trim() !== ''
                ? inputDeskripsi.value
                : 'Deskripsi keterangan promo akan tampil di sini.';

            const isAktif = selectStatus && selectStatus.value === 'aktif';
            if (promoBannerPreview) {
                promoBannerPreview.classList.toggle('is-hidden-preview', !isAktif);
            }
            if (previewVisibilityText) {
                previewVisibilityText.textContent = isAktif
                    ? 'Ditampilkan ke pelanggan'
                    : 'Sedang disembunyikan';
            }
            if (headerStatusPill && headerStatusText) {
                headerStatusPill.classList.toggle('is-aktif', isAktif);
                headerStatusPill.classList.toggle('is-nonaktif', !isAktif);
                headerStatusText.textContent = isAktif ? 'Aktif' : 'Nonaktif';
            }

            sinkronkanMenuTerpilih();
        }

        if (inputPoster && previewPosterWrap && previewPosterImg) {
            inputPoster.addEventListener('change', () => {
                const file = inputPoster.files && inputPoster.files[0];
                if (!file) return;
                if (objectUrlPoster) {
                    URL.revokeObjectURL(objectUrlPoster);
                }
                objectUrlPoster = URL.createObjectURL(file);
                previewPosterImg.src = objectUrlPoster;
                previewPosterWrap.style.display = 'block';
            });
        }

        if (inputBadge && inputJudul && inputDeskripsi && selectStatus) {
            inputBadge.addEventListener('input', sinkronkanPreview);
            inputJudul.addEventListener('input', sinkronkanPreview);
            inputDeskripsi.addEventListener('input', sinkronkanPreview);
            selectStatus.addEventListener('change', sinkronkanPreview);
            document.querySelectorAll('#menuPickerBox input[type="checkbox"]').forEach((cb) => {
                cb.addEventListener('change', sinkronkanMenuTerpilih);
            });
            sinkronkanPreview();
        }
});
