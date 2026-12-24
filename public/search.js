const input = document.querySelector('#q');
const panel = document.querySelector('.suggestions');
const list = document.querySelector('#matches');
const heading = document.querySelector('#match-heading');
const feedback = document.querySelector('.search-feedback');
let pending;
let timer;
let active = -1;

function dismiss() {
    clearTimeout(timer);
    pending?.abort();
    panel.hidden = true;
    active = -1;
    input.setAttribute('aria-expanded', 'false');
    input.removeAttribute('aria-activedescendant');
    feedback.textContent = '';
}

function selectMatch(option) {
    input.value = option.dataset.word;
    dismiss();
    input.form.requestSubmit();
}

function optionFor(item, index) {
    const option = document.createElement('li');
    option.id = 'match-' + index;
    option.dataset.word = item.word;
    option.setAttribute('role', 'option');
    option.setAttribute('aria-selected', 'false');

    const isArabic = item.kind === 'arabic' || item.kind === 'msa';
    const label = document.createElement('span');
    const primary = document.createElement('bdi');
    const arabic = document.createElement('bdi');
    const gloss = document.createElement('bdi');
    primary.textContent = isArabic ? item.english : item.word;
    primary.className = isArabic ? 'meaning' : 'match';
    gloss.textContent = isArabic || item.kind === 'english' ? item.latin : item.english;
    gloss.className = 'context';
    arabic.textContent = isArabic ? item.word : item.arabic;
    arabic.lang = item.kind === 'msa' ? 'ar' : 'ary';
    arabic.dir = 'rtl';
    if (isArabic) arabic.className = 'match';
    label.append(primary);
    if (gloss.textContent !== primary.textContent) label.append(gloss);
    option.append(label, arabic);
    return option;
}

async function loadMatches() {
    const request = new AbortController();
    pending = request;
    const params = new URLSearchParams(new FormData(input.form));
    try {
        const response = await fetch('suggest.php?' + params, { signal: request.signal });
        if (!response.ok) return;
        const { items, correction } = await response.json();
        if (request.signal.aborted || document.activeElement !== input) return;
        if (!items.length) {
            feedback.textContent = 'No suggestions';
            return;
        }
        heading.textContent = correction ? 'Did you mean?' : 'Suggestions';
        list.replaceChildren(...items.map(optionFor));
        panel.hidden = false;
        list.scrollTop = 0;
        input.setAttribute('aria-expanded', 'true');
        feedback.textContent =
            heading.textContent +
            ' ' +
            items.length +
            (items.length === 1 ? ' option.' : ' options.') +
            ' Use the arrow keys to choose.';
    } catch (error) {
        if (!request.signal.aborted) feedback.textContent = 'Press Enter to search.';
    }
}

function suggest(event) {
    dismiss();
    if (input.value.trim() && !event.isComposing) timer = setTimeout(loadMatches, 110);
}

input.addEventListener('input', suggest);
input.addEventListener('compositionend', suggest);
input.addEventListener('focus', suggest);
input.addEventListener('click', () => {
    if (panel.hidden) suggest({});
});
input.addEventListener('blur', dismiss);
input.form.addEventListener('submit', dismiss);
window.addEventListener('pagehide', dismiss);

// Keep focus in the textbox so a pointer selection can finish before blur.
list.addEventListener('mousedown', (event) => event.preventDefault());
list.addEventListener('click', (event) => {
    const option = event.target.closest('[role="option"]');
    if (option) selectMatch(option);
});

input.addEventListener('keydown', (event) => {
    if (event.isComposing) return;
    if (event.key === 'Escape' && !panel.hidden) {
        event.preventDefault();
        dismiss();
        return;
    }
    if (panel.hidden) {
        if (event.key === 'ArrowDown' && input.value.trim()) {
            event.preventDefault();
            clearTimeout(timer);
            pending?.abort();
            loadMatches();
        }
        return;
    }
    if (event.key === 'Enter' && active !== -1) {
        event.preventDefault();
        selectMatch(list.children[active]);
        return;
    }
    if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
    event.preventDefault();
    const count = list.children.length;
    if (active !== -1) list.children[active].setAttribute('aria-selected', 'false');
    if (event.key === 'ArrowDown') active = (active + 1) % count;
    else active = active <= 0 ? count - 1 : active - 1;
    const option = list.children[active];
    option.setAttribute('aria-selected', 'true');
    input.setAttribute('aria-activedescendant', option.id);
    option.scrollIntoView({ block: 'nearest' });
});
