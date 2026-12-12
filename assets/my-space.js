// My Space: category / source / text filters and "show more" paging over the server-rendered articles.
(function () {
    'use strict';
    const PAGE = 24;
    const root = document.getElementById('my-space');
    const form = root.querySelector('.ms-date');
    const dateInput = form.querySelector('input[type=date]');

    form.querySelectorAll('[data-date]').forEach((button) =>
        button.addEventListener('click', () => { dateInput.value = button.dataset.date; }));
    dateInput.addEventListener('change', () => { if (dateInput.value) form.requestSubmit(); });

    // "3 hours ago" in the page language; the server-rendered date stays as tooltip.
    const relative = new Intl.RelativeTimeFormat(root.lang, {numeric: 'auto'});
    root.querySelectorAll('time').forEach((time) => {
        const minutes = Math.round((new Date(time.dateTime) - Date.now()) / 60000);
        const [value, unit] = Math.abs(minutes) < 60 ? [minutes, 'minute']
            : Math.abs(minutes) < 1440 ? [Math.round(minutes / 60), 'hour'] : [Math.round(minutes / 1440), 'day'];
        time.title = time.textContent;
        time.textContent = relative.format(value, unit);
    });

    // A picture that fails to load leaves the source initial visible.
    root.querySelectorAll('.ms-thumb img, .ms-headline img').forEach((img) => {
        if (img.complete && !img.naturalWidth && img.loading !== 'lazy') img.remove();
        img.addEventListener('error', () => img.remove());
    });

    const grid = document.getElementById('ms-grid');
    if (!grid) return;
    const normalize = (text) => text.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
    const cards = [...grid.children].map((el) => ({
        el,
        categories: JSON.parse(el.dataset.categories),
        source: el.dataset.source,
        featured: 'featured' in el.dataset,
        text: normalize(el.querySelector('.ms-body').textContent),
    }));
    const chips = [...root.querySelectorAll('.ms-chip')];
    const search = document.getElementById('ms-search');
    const source = document.getElementById('ms-source');
    const more = document.getElementById('ms-more');
    const empty = document.getElementById('ms-empty');
    const headlines = document.getElementById('ms-headlines');
    let filter = '';
    let limit = PAGE;

    function render() {
        const query = normalize(search.value.trim());
        let matches = 0;
        cards.forEach((card) => {
            const ok = (filter === '' || (filter === '*' ? card.featured : card.categories.includes(filter)))
                && (!source.value || card.source === source.value)
                && (!query || card.text.includes(query));
            card.el.hidden = !ok || ++matches > limit;
        });
        more.hidden = matches <= limit;
        empty.hidden = matches > 0;
        grid.parentElement.hidden = matches === 0;
        if (headlines) headlines.hidden = Boolean(filter || source.value || query);
        chips.forEach((chip) => chip.setAttribute('aria-pressed', String(chip.dataset.filter === filter)));
    }

    function restart() { limit = PAGE; render(); }

    chips.forEach((chip) => chip.addEventListener('click', () => { filter = chip.dataset.filter; restart(); }));
    search.addEventListener('input', restart);
    source.addEventListener('change', restart);
    more.addEventListener('click', () => { limit += PAGE; render(); });
    document.getElementById('ms-reset').addEventListener('click', () => {
        filter = ''; search.value = ''; source.value = ''; restart();
    });
    render();
})();
