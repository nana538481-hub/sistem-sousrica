function openModal(event) {
            event.preventDefault();
            document.getElementById('tableModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('tableModal').classList.remove('active');
        }

        window.onclick = function(event) {
            let modal = document.getElementById('tableModal');
            if (event.target === modal) {
                closeModal();
            }
        }
