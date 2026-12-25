(() => {
    const all = document.querySelector('#play-all');
    const playLabel = all?.querySelector('span').textContent;
    const speed = document.querySelector('#speed');
    const progress = document.querySelector('#progress');
    const player = new Audio();
    let queue = [];
    let current;
    let controller;
    let timer;

    function stop(message = '') {
        clearTimeout(timer);
        player.pause();
        queue = [];
        current?.removeAttribute('data-playing');
        current?.closest('.listen-row')?.classList.remove('playing');
        current = null;
        if (controller) {
            controller.removeAttribute('data-playing');
            if (controller === all) all.querySelector('span').textContent = playLabel;
            else controller.textContent = 'Compare';
            controller.removeAttribute('aria-pressed');
        }
        controller = null;
        if (progress) progress.textContent = message;
    }

    function next() {
        current?.removeAttribute('data-playing');
        current?.closest('.listen-row')?.classList.remove('playing');
        if (!queue.length) return stop();
        const button = queue.shift();
        current = button;
        button.dataset.playing = 'true';
        const row = button.closest('.listen-row');
        if (row) {
            row.classList.add('playing');
            const word = row.getAttribute('aria-label');
            const language = button.closest('.track').firstElementChild.textContent;
            progress.textContent = word + ' · ' + language;
        }
        player.src = button.dataset.clip;
        player.playbackRate = Number(speed?.value || 1);
        player.play().catch((error) => {
            if (error.name === 'AbortError' || current !== button) return;
            const message = 'Could not play this recording. Please try again.';
            stop(message);
            if (!progress) button.title = message;
        });
    }

    player.addEventListener('ended', () => {
        if (!player.ended || !current) return;
        if (queue.length) timer = setTimeout(next, 380);
        else stop();
    });
    speed?.addEventListener('change', () => {
        player.playbackRate = Number(speed.value);
    });
    if (all) {
        all.disabled = !document.querySelector('[data-clip]');
        for (const row of document.querySelectorAll('.listen-row')) {
            row.querySelector('.compare').disabled = row.querySelectorAll('[data-clip]').length < 2;
        }
    }
    document.addEventListener('click', (event) => {
        if (current && event.target.closest('.swap, .examples-toggle, .preview')) stop();
        const button = event.target.closest('[data-clip], .compare, #play-all');
        if (!button) return;
        const stopping = button === current || button === controller;
        stop();
        if (stopping) return;
        if (button.dataset.clip) {
            queue = [button];
        } else {
            controller = button;
            controller.dataset.playing = 'true';
            controller.setAttribute('aria-pressed', 'true');
            const group = button === all ? document : button.closest('.listen-row');
            queue = Array.from(group.querySelectorAll('[data-clip]'));
            if (button === all) button.querySelector('span').textContent = 'Stop';
            else button.textContent = 'Stop';
        }
        next();
    });
    window.addEventListener('pagehide', () => stop());
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') stop();
    });
})();
