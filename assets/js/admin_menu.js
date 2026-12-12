function sinkronBlurBackground() {
        const modalEdit = document.getElementById('modalEditMenu');
        const modalHapus = document.getElementById('modalHapus');
        const modalKategori = document.getElementById('modalTambahKategori');
        const modalMenu = document.getElementById('modalTambahMenu');

        const adaModalTerbuka =
            (modalEdit && modalEdit.style.display === 'flex') ||
            (modalHapus && modalHapus.style.display === 'flex') ||
            (modalKategori && modalKategori.style.display === 'flex') ||
            (modalMenu && modalMenu.style.display === 'flex');

        if (adaModalTerbuka) {
            document.body.classList.add('modal-blur-active');
        } else {
            document.body.classList.remove('modal-blur-active');
        }
    }

    // --- FUNGSI MODAL EDIT MENU (POPUP BLUR) ---
    function bukaModalEditMenuDariTombol(tombol) {
        const modal = document.getElementById('modalEditMenu');
        const alertBox = document.getElementById('modalAlertEditMenu');
        const inputFile = document.getElementById('edit_foto_popup');
        const previewBox = document.getElementById('editFotoPreviewBox');
        const previewImg = document.getElementById('editFotoPreviewImg');
        const previewText = document.getElementById('editFotoPreviewText');

        document.getElementById('edit_id_menu_popup').value = tombol.getAttribute('data-id') || '';
        document.getElementById('edit_nama_menu_popup').value = tombol.getAttribute('data-nama') || '';
        document.getElementById('edit_category_id_popup').value = tombol.getAttribute('data-category') || '';
        document.getElementById('edit_harga_popup').value = tombol.getAttribute('data-harga') || '0';
        document.getElementById('edit_status_popup').value = tombol.getAttribute('data-status') || 'aktif';

        if (inputFile) {
            inputFile.value = '';
        }

        const fotoNama = tombol.getAttribute('data-foto') || '';
        if (fotoNama !== '') {
            previewImg.src = "../assets/images/menu/" + encodeURIComponent(fotoNama);
            previewImg.style.display = 'block';
            previewText.textContent = "Foto saat ini. Pilih foto baru jika ingin menggantinya (JPG, JPEG, PNG, atau WEBP, maks 5 MB).";
            previewBox.style.display = 'flex';
        } else {
            previewImg.src = '';
            previewImg.style.display = 'none';
            previewText.textContent = "Menu ini belum memiliki foto. Pilih foto baru jika ingin menambahkannya (maks 5 MB).";
            previewBox.style.display = 'flex';
        }

        alertBox.style.display = 'none';
        alertBox.textContent = '';

        modal.style.display = 'flex';
        sinkronBlurBackground();

        setTimeout(() => {
            document.getElementById('edit_nama_menu_popup').focus();
        }, 100);
    }

    function tutupModalEditMenu() {
        const modal = document.getElementById('modalEditMenu');
        modal.style.display = 'none';
        sinkronBlurBackground();
    }

    // --- FUNGSI MODAL HAPUS ---
    function bukaModalHapus(id, namaMenu) {
        const modal = document.getElementById('modalHapus');
        const pesan = document.getElementById('modalPesan');
        const btnYa = document.getElementById('btnYaHapus');

        pesan.innerHTML = "Apakah Anda yakin ingin menghapus menu <b>" + namaMenu + "</b> secara permanen?";
        btnYa.href = "menu.php?hapus=" + id;
        modal.style.display = 'flex';
        sinkronBlurBackground();
    }

    function tutupModalHapus() {
        const modal = document.getElementById('modalHapus');
        modal.style.display = 'none';
        sinkronBlurBackground();
    }

    // --- FUNGSI MODAL TAMBAH KATEGORI ---
    function bukaModalKategori() {
        const modal = document.getElementById('modalTambahKategori');
        document.getElementById('nama_kategori_popup').value = '';
        document.getElementById('modalAlertKategori').style.display = 'none';
        modal.style.display = 'flex';
        sinkronBlurBackground();
        setTimeout(() => {
            document.getElementById('nama_kategori_popup').focus();
        }, 100);
    }

    function tutupModalKategori() {
        const modal = document.getElementById('modalTambahKategori');
        modal.style.display = 'none';
        sinkronBlurBackground();
    }

    function kirimKategoriAjax(event) {
        event.preventDefault();
        const inputNama = document.getElementById('nama_kategori_popup').value.trim();
        const alertBox = document.getElementById('modalAlertKategori');
        const btnSubmit = document.getElementById('btnSimpanKategori');

        if (!inputNama) return;

        btnSubmit.disabled = true;
        btnSubmit.textContent = "Menyimpan...";
        alertBox.style.display = 'none';

        const formData = new FormData();
        formData.append("nama_kategori", inputNama);

        fetch("tambah_kategori.php", {
            method: "POST",
            headers: {
                "X-Requested-With": "XMLHttpRequest"
            },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                tutupModalKategori();
                window.location.reload();
            } else {
                alertBox.textContent = data.message || "Gagal menyimpan kategori.";
                alertBox.style.display = "block";
                btnSubmit.disabled = false;
                btnSubmit.textContent = "Simpan Kategori";
            }
        })
        .catch(() => {
            alertBox.textContent = "Terjadi kesalahan jaringan.";
            alertBox.style.display = "block";
            btnSubmit.disabled = false;
            btnSubmit.textContent = "Simpan Kategori";
        });
    }

    // --- FUNGSI MODAL TAMBAH MENU (AJAX) ---
    function bukaModalMenu() {
        const modal = document.getElementById('modalTambahMenu');
        document.getElementById('formTambahMenu').reset();
        document.getElementById('modalAlertMenu').style.display = 'none';
        modal.style.display = 'flex';
        sinkronBlurBackground();
        setTimeout(() => {
            document.getElementById('category_id_popup').focus();
        }, 100);
    }

    function tutupModalMenu() {
        const modal = document.getElementById('modalTambahMenu');
        modal.style.display = 'none';
        sinkronBlurBackground();
    }

    function kirimMenuAjax(event) {
        event.preventDefault();
        const alertBox = document.getElementById('modalAlertMenu');
        const btnSubmit = document.getElementById('btnSimpanMenu');
        const formElement = document.getElementById('formTambahMenu');

        btnSubmit.disabled = true;
        btnSubmit.textContent = "Menyimpan...";
        alertBox.style.display = 'none';

        const formData = new FormData(formElement);

        fetch("tambah_menu.php", {
            method: "POST",
            headers: {
                "X-Requested-With": "XMLHttpRequest"
            },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.success) {
                tutupModalMenu();
                window.location.reload();
            } else {
                alertBox.textContent = data.message || "Gagal menyimpan menu.";
                alertBox.style.display = "block";
                btnSubmit.disabled = false;
                btnSubmit.textContent = "Simpan Menu";
            }
        })
        .catch(() => {
            alertBox.textContent = "Terjadi kesalahan jaringan.";
            alertBox.style.display = "block";
            btnSubmit.disabled = false;
            btnSubmit.textContent = "Simpan Menu";
        });
    }

    // Tutup modal jika mengklik area luar kotak (backdrop)
    window.onclick = function(event) {
        const modalEdit = document.getElementById('modalEditMenu');
        const modalHapus = document.getElementById('modalHapus');
        const modalKategori = document.getElementById('modalTambahKategori');
        const modalMenu = document.getElementById('modalTambahMenu');

        if (event.target == modalEdit) {
            modalEdit.style.display = 'none';
            sinkronBlurBackground();
        }
        if (event.target == modalHapus) {
            modalHapus.style.display = 'none';
            sinkronBlurBackground();
        }
        if (event.target == modalKategori) {
            modalKategori.style.display = 'none';
            sinkronBlurBackground();
        }
        if (event.target == modalMenu) {
            modalMenu.style.display = 'none';
            sinkronBlurBackground();
        }
    };

    document.addEventListener('DOMContentLoaded', function () {
    if (document.body.dataset.reopenEditModal === '1') {
        const modalEdit = document.getElementById('modalEditMenu');
        if (modalEdit) {
            modalEdit.style.display = 'flex';
            sinkronBlurBackground();
        }
    }
});
