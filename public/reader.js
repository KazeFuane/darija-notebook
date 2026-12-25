// Set the palette before the first paint, including when storage is unavailable.
const root = document.documentElement;
const systemTheme = matchMedia('(prefers-color-scheme: dark)');

function preference(key, fallback) {
    try {
        return localStorage.getItem('darija.' + key) || fallback;
    } catch {
        return fallback;
    }
}

function remember(key, value) {
    root.dataset[key] = value;
    try {
        localStorage.setItem('darija.' + key, value);
    } catch {
        // Changes still apply to this page in private browsing.
    }
}

function defaultTheme() {
    return systemTheme.matches ? 'dark' : 'light';
}

root.dataset.theme = preference('theme', defaultTheme());
root.dataset.size = preference('size', 'regular');
root.dataset.view = preference('view', 'full');

document.addEventListener('DOMContentLoaded', () => {
    const search = document.getElementById('q');
    if (search) {
        const hint = search.placeholder;
        const compact = matchMedia('(max-width: 820px)');
        function refreshHint() {
            search.placeholder = compact.matches ? 'Find a word…' : hint;
        }
        compact.addEventListener('change', refreshHint);
        refreshHint();
    }
    const theme = document.getElementById('theme-toggle');
    const size = document.getElementById('size-toggle');
    const sizes = document.getElementById('sizes');

    function updateThemeLabel() {
        const next = root.dataset.theme === 'dark' ? 'light' : 'dark';
        theme.title = 'Switch to ' + next + ' mode';
        theme.setAttribute('aria-label', theme.title);
    }

    updateThemeLabel();
    theme.addEventListener('click', () => {
        remember('theme', root.dataset.theme === 'dark' ? 'light' : 'dark');
        updateThemeLabel();
    });
    systemTheme.addEventListener('change', () => {
        root.dataset.theme = preference('theme', defaultTheme());
        updateThemeLabel();
    });

    function toggleSizes(open) {
        sizes.hidden = !open;
        size.setAttribute('aria-expanded', String(open));
    }
    size.addEventListener('click', () => toggleSizes(sizes.hidden));
    document.addEventListener('focusin', (event) => {
        if (!size.parentElement.contains(event.target)) toggleSizes(false);
    });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('.size-control')) toggleSizes(false);
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !sizes.hidden) {
            toggleSizes(false);
            size.focus();
        }
    });

    for (const key of ['view', 'size']) {
        const choices = document.querySelectorAll('button[data-' + key + ']');
        function reflectChoice() {
            for (const choice of choices) {
                choice.setAttribute(
                    'aria-pressed',
                    String(choice.dataset[key] === root.dataset[key]),
                );
            }
        }
        reflectChoice();
        for (const choice of choices) {
            choice.addEventListener('click', () => {
                remember(key, choice.dataset[key]);
                reflectChoice();
                if (key === 'size') {
                    toggleSizes(false);
                    size.focus();
                }
            });
        }
    }

    for (const button of document.querySelectorAll('[data-dialog]')) {
        const dialog = document.getElementById(button.dataset.dialog);
        button.addEventListener('click', () => dialog.showModal());
        dialog.addEventListener('click', (event) => {
            if (event.target === dialog) dialog.close();
        });
    }

    for (const button of document.querySelectorAll('.swap')) {
        const pair = document.getElementById(button.getAttribute('aria-controls'));
        const branches = button.closest('.family').querySelectorAll('.branch');
        button.addEventListener('click', () => {
            const next = pair.querySelector('[hidden]');
            for (const sentence of pair.children) sentence.hidden = sentence !== next;
            for (const branch of branches) {
                branch.classList.toggle('current', branch.dataset.form === next.dataset.target);
            }
        });
    }

    for (const button of document.querySelectorAll('.examples-toggle, .preview')) {
        button.addEventListener('click', () => {
            const open = button.getAttribute('aria-expanded') !== 'true';
            button.setAttribute('aria-expanded', String(open));
            if (button.classList.contains('examples-toggle')) {
                document.getElementById(button.getAttribute('aria-controls')).hidden = !open;
            }
        });
    }
});
