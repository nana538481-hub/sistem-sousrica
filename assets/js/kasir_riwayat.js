// --- SCRIPT POPUP & CETAK STRUK ---
    function bukaStrukPopup(url) {
        var modal = document.getElementById('strukModal');
        var frame = document.getElementById('strukFrame');
        var separator = url.indexOf('?') !== -1 ? '&' : '?';

        frame.src = url + separator + 'popup=1';
        modal.classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function tutupStrukPopup() {
        var modal = document.getElementById('strukModal');
        var frame = document.getElementById('strukFrame');

        modal.classList.remove('show');
        frame.src = '';
        document.body.style.overflow = '';
    }

    function cetakStrukPopup() {
        var frame = document.getElementById('strukFrame');
        if (frame && frame.contentWindow) {
            frame.contentWindow.focus();
            frame.contentWindow.print();
        } else {
            window.print();
        }
    }

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            tutupStrukPopup();
        }
    });
