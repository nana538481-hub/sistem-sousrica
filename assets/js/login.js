(function () {
            var toggleBtn = document.getElementById("togglePassword");
            var passwordInput = document.getElementById("password");
            var eyeOpen = document.getElementById("eyeOpen");
            var eyeClosed = document.getElementById("eyeClosed");

            if (!toggleBtn || !passwordInput) {
                return;
            }

            toggleBtn.addEventListener("click", function () {
                var isHidden = passwordInput.getAttribute("type") === "password";

                if (isHidden) {
                    passwordInput.setAttribute("type", "text");
                    if (eyeOpen) eyeOpen.style.display = "none";
                    if (eyeClosed) eyeClosed.style.display = "block";
                    toggleBtn.setAttribute("aria-label", "Sembunyikan password");
                } else {
                    passwordInput.setAttribute("type", "password");
                    if (eyeOpen) eyeOpen.style.display = "block";
                    if (eyeClosed) eyeClosed.style.display = "none";
                    toggleBtn.setAttribute("aria-label", "Tampilkan password");
                }
            });
        })();
