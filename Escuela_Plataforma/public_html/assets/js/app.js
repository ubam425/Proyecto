(function () {
    const root = document.documentElement;
    const themeToggle = document.querySelector('#themeToggle');

    if (themeToggle) {
        themeToggle.addEventListener('click', () => {
            const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
            root.dataset.theme = next;
            document.cookie = `theme=${next}; path=/; max-age=31536000`;
        });
    }

    document.querySelectorAll('input[type="file"][data-preview]').forEach((input) => {
        input.addEventListener('change', () => {
            const target = document.querySelector(input.dataset.preview);
            const file = input.files && input.files[0];
            if (target && file) {
                target.src = URL.createObjectURL(file);
            }
        });
    });

    document.querySelectorAll('.demo-login-card').forEach((button) => {
        button.addEventListener('click', () => {
            const email = document.querySelector('#loginEmail');
            const password = document.querySelector('#loginPassword');
            if (email && password) {
                email.value = button.dataset.email || '';
                password.value = button.dataset.password || '';
                email.focus();
            }
        });
    });

    document.querySelectorAll('[data-modal-open]').forEach((button) => {
        button.addEventListener('click', () => {
            const target = document.getElementById(button.dataset.modalOpen);
            if (target) {
                target.classList.add('open');
            }
        });
    });

    document.querySelectorAll('[data-modal-close]').forEach((button) => {
        button.addEventListener('click', () => {
            const target = document.getElementById(button.dataset.modalClose);
            if (target) {
                target.classList.remove('open');
            }
        });
    });

    const player = document.querySelector('.video-player');
    const completeForm = document.querySelector('#completeLessonForm');
    if (player && completeForm) {
        player.addEventListener('ended', async () => {
            completeForm.querySelector('[name="watched_seconds"]').value = Math.floor(player.duration || 0);
            const body = new FormData(completeForm);
            await fetch('index.php', {
                method: 'POST',
                body,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            completeForm.querySelector('button').textContent = 'Leccion completada';
            completeForm.querySelector('button').disabled = true;
        });
    }

    const downloadCertificate = document.querySelector('#downloadCertificate');
    if (downloadCertificate) {
        downloadCertificate.addEventListener('click', () => {
            const card = document.querySelector('#certificateCard');
            const lines = Array.from(card.querySelectorAll('p, h1, h2, h3, span')).map((node) => node.textContent.trim()).filter(Boolean);
            const canvas = document.createElement('canvas');
            canvas.width = 1400;
            canvas.height = 950;
            const ctx = canvas.getContext('2d');

            const gradient = ctx.createLinearGradient(0, 0, canvas.width, canvas.height);
            gradient.addColorStop(0, '#eef6ff');
            gradient.addColorStop(1, '#ffffff');
            ctx.fillStyle = gradient;
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.strokeStyle = '#1267d8';
            ctx.lineWidth = 18;
            ctx.strokeRect(36, 36, canvas.width - 72, canvas.height - 72);

            ctx.textAlign = 'center';
            ctx.fillStyle = '#1267d8';
            ctx.font = 'bold 82px Arial';
            ctx.fillText(lines[1] || 'EduNova', 700, 155);
            ctx.fillStyle = '#667085';
            ctx.font = '32px Arial';
            ctx.fillText(lines[2] || 'Otorga el presente reconocimiento a', 700, 255);
            ctx.fillStyle = '#182033';
            ctx.font = 'bold 70px Arial';
            ctx.fillText(lines[3] || '', 700, 365);
            ctx.fillStyle = '#667085';
            ctx.font = '32px Arial';
            ctx.fillText(lines[4] || 'por concluir satisfactoriamente el curso', 700, 455);
            ctx.fillStyle = '#182033';
            ctx.font = 'bold 52px Arial';
            wrapText(ctx, lines[5] || '', 700, 555, 1100, 60);
            ctx.fillStyle = '#667085';
            ctx.font = '26px Arial';
            ctx.fillText(lines[6] || '', 390, 835);
            ctx.fillText(lines[7] || '', 1010, 835);

            const link = document.createElement('a');
            link.download = 'reconocimiento-edunova.png';
            link.href = canvas.toDataURL('image/png');
            link.click();
        });
    }

    function wrapText(ctx, text, x, y, maxWidth, lineHeight) {
        const words = text.split(' ');
        let line = '';
        words.forEach((word, index) => {
            const testLine = line + word + ' ';
            if (ctx.measureText(testLine).width > maxWidth && index > 0) {
                ctx.fillText(line, x, y);
                line = word + ' ';
                y += lineHeight;
            } else {
                line = testLine;
            }
        });
        ctx.fillText(line, x, y);
    }
})();
