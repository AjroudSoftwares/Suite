// AjroudSoftwares Admin Bundle: the behaviours of the layout (theme, sidebar, dropdowns). No dependencies.
// Loaded as an ES module by layout.html.twig; the inline script in <head> applies the stored choices before paint.

const root = document.documentElement;
const THEME_KEY = 'ajroud-admin-theme';
const SIDEBAR_KEY = 'ajroud-admin-sidebar';
const store = {
    get: (key) => { try { return localStorage.getItem(key); } catch { return null; } },
    set: (key, value) => { try { localStorage.setItem(key, value); } catch { /* private mode: not remembered */ } },
};

// Theme: light, dark or automatic (follows the device).
const prefersDark = matchMedia('(prefers-color-scheme: dark)');
const themeChoice = () => store.get(THEME_KEY) ?? 'auto';
const applyTheme = (choice) => {
    root.setAttribute('data-bs-theme', choice === 'auto' ? (prefersDark.matches ? 'dark' : 'light') : choice);
    document.querySelectorAll('[data-admin-theme-value]').forEach((button) => {
        button.setAttribute('aria-pressed', String(button.dataset.adminThemeValue === choice));
    });
};
applyTheme(themeChoice());
prefersDark.addEventListener('change', () => themeChoice() === 'auto' && applyTheme('auto'));
document.addEventListener('click', (event) => {
    const button = event.target.closest('[data-admin-theme-value]');
    if (!button) return;
    store.set(THEME_KEY, button.dataset.adminThemeValue);
    applyTheme(button.dataset.adminThemeValue);
    button.closest('details')?.removeAttribute('open');
});

// Sidebar: collapses to icons on large screens (remembered), slides in over the page on small screens.
const largeScreen = matchMedia('(min-width: 992px)');
const toggle = document.querySelector('[data-admin-sidebar-toggle]');
const backdrop = document.querySelector('[data-admin-sidebar-close]');
const setOpen = (open) => {
    root.classList.toggle('admin-sidebar-open', open);
    if (backdrop) backdrop.hidden = !open;
    toggle?.setAttribute('aria-expanded', String(open));
};
toggle?.addEventListener('click', () => {
    if (largeScreen.matches) {
        const collapsed = root.classList.toggle('admin-sidebar-collapsed');
        store.set(SIDEBAR_KEY, collapsed ? 'collapsed' : 'expanded');
    } else {
        setOpen(!root.classList.contains('admin-sidebar-open'));
    }
});
backdrop?.addEventListener('click', () => setOpen(false));
largeScreen.addEventListener('change', () => setOpen(false));

// The current page's link stays in view when the menu is taller than the screen: the sidebar (not the page) scrolls
// so the link is centred.
const sidebar = document.querySelector('.admin-sidebar');
const activeLink = sidebar?.querySelector('.admin-nav-link.active');
if (sidebar && activeLink) {
    const box = sidebar.getBoundingClientRect();
    const link = activeLink.getBoundingClientRect();
    if (link.top < box.top || link.bottom > box.bottom) {
        sidebar.scrollTop += link.top - box.top - (box.height - link.height) / 2;
    }
}

// Dropdowns (<details data-admin-dropdown>): one open at a time, closed by an outside click or Escape.
const openDropdowns = () => [...document.querySelectorAll('[data-admin-dropdown][open]')];
document.addEventListener('click', (event) => {
    openDropdowns().forEach((dropdown) => dropdown.contains(event.target) || dropdown.removeAttribute('open'));
});
document.addEventListener('toggle', (event) => {
    if (!event.target.matches?.('[data-admin-dropdown]') || !event.target.open) return;
    openDropdowns().forEach((dropdown) => dropdown !== event.target && dropdown.removeAttribute('open'));
}, true);
document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    const open = openDropdowns();
    if (open.length > 0) {
        open.forEach((dropdown) => dropdown.removeAttribute('open'));
        open[0].querySelector('summary')?.focus();
    } else if (root.classList.contains('admin-sidebar-open')) {
        setOpen(false);
        toggle?.focus();
    }
});

// Toasts (flash messages): success and info hide after 5 seconds; every toast can be closed.
const closeToast = (toast) => toast.remove();
document.querySelectorAll('[data-admin-toast-close]').forEach((button) => {
    button.addEventListener('click', () => closeToast(button.closest('.toast')));
});
document.querySelectorAll('[data-admin-toast-auto]').forEach((toast) => setTimeout(() => closeToast(toast), 5000));

// GET forms of the list (search, filters): empty inputs are left out, so URLs stay short and readable.
document.querySelectorAll('form[data-admin-clean-query]').forEach((form) => {
    form.addEventListener('submit', () => {
        form.querySelectorAll('input, select').forEach((input) => {
            if (input.name && input.value === '') input.disabled = true;
        });
    });
});

// Edit forms: warn before leaving with unsaved changes; move focus to the error summary after a failed save.
document.querySelectorAll('form[data-admin-form]').forEach((form) => {
    let dirty = false;
    form.addEventListener('input', () => { dirty = true; });
    form.addEventListener('change', () => { dirty = true; });
    form.addEventListener('submit', () => { dirty = false; });
    window.addEventListener('beforeunload', (event) => {
        if (dirty) event.preventDefault();
    });
});
document.querySelector('[data-admin-focus]')?.focus();

// Language tabs of translatable fields (ARIA tabs: click, arrow keys; the first tab with an error opens).
// Each init function takes the element to search in: the document on load, a dialog's content when it opens.
const initTabs = (scope) => scope.querySelectorAll('[data-admin-tabs]').forEach((container) => {
    const tabs = [...container.querySelectorAll('[role="tab"]')];
    const select = (tab, focus = false) => {
        tabs.forEach((other) => {
            const selected = other === tab;
            other.classList.toggle('active', selected);
            other.setAttribute('aria-selected', String(selected));
            other.tabIndex = selected ? 0 : -1;
            document.getElementById(other.getAttribute('aria-controls')).hidden = !selected;
        });
        if (focus) tab.focus();
    };
    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => select(tab));
        tab.addEventListener('keydown', (event) => {
            const forward = root.dir === 'rtl' ? 'ArrowLeft' : 'ArrowRight';
            const backward = root.dir === 'rtl' ? 'ArrowRight' : 'ArrowLeft';
            const step = event.key === forward ? 1 : event.key === backward ? -1 : 0;
            if (step === 0) return;
            event.preventDefault();
            select(tabs[(index + step + tabs.length) % tabs.length], true);
        });
    });
    // The "missing" dot follows what is typed.
    tabs.forEach((tab) => {
        const panel = document.getElementById(tab.getAttribute('aria-controls'));
        panel.addEventListener('input', (event) => {
            tab.querySelector('.admin-tab-missing')?.toggleAttribute('hidden', event.target.value !== '');
        });
    });
    const invalid = tabs.find((tab) => tab.classList.contains('is-invalid'));
    if (invalid) select(invalid);
});

// Rich text: Tiptap replaces the textarea (which stays the submitted value). Loaded only on pages that need it,
// from the versioned URL the widget template puts in data-admin-richtext (AssetMapper serves versioned names only).
initTabs(document);

function initRichText(scope) {
    const richTexts = scope.querySelectorAll('[data-admin-richtext]');
    if (richTexts.length > 0) {
        import(richTexts[0].dataset.adminRichtext).then(({ Editor, StarterKit }) => {
            richTexts.forEach((container) => mountRichText(container, Editor, StarterKit));
        });
    }
}
initRichText(document);

function mountRichText(container, Editor, StarterKit) {
    const source = container.querySelector('textarea');
    const toolbar = container.querySelector('[role="toolbar"]');
    const element = document.createElement('div');
    element.className = 'admin-richtext-editor form-control';
    source.after(element);
    source.hidden = true;
    source.required = false; // a hidden required input would block submitting; the server validates
    const label = document.querySelector(`label[for="${CSS.escape(source.id)}"]`);
    const editor = new Editor({
        element,
        extensions: [StarterKit.configure({ heading: { levels: [2, 3] }, link: { openOnClick: false, autolink: true } })],
        content: source.value,
        editorProps: {
            attributes: {
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-label': label?.textContent.trim() ?? '',
                lang: source.lang || '',
                dir: source.dir || 'auto',
            },
        },
        onUpdate: ({ editor: current }) => {
            source.value = current.isEmpty ? '' : current.getHTML();
            source.dispatchEvent(new Event('input', { bubbles: true }));
        },
    });
    label?.addEventListener('click', () => editor.commands.focus());

    const commands = {
        bold: (chain) => chain.toggleBold(),
        italic: (chain) => chain.toggleItalic(),
        underline: (chain) => chain.toggleUnderline(),
        strike: (chain) => chain.toggleStrike(),
        heading2: (chain) => chain.toggleHeading({ level: 2 }),
        heading3: (chain) => chain.toggleHeading({ level: 3 }),
        bulletList: (chain) => chain.toggleBulletList(),
        orderedList: (chain) => chain.toggleOrderedList(),
        blockquote: (chain) => chain.toggleBlockquote(),
        clear: (chain) => chain.unsetAllMarks().clearNodes(),
        undo: (chain) => chain.undo(),
        redo: (chain) => chain.redo(),
        link: (chain) => {
            const url = window.prompt(source.dataset.linkPrompt, editor.getAttributes('link').href ?? '');
            if (url === null) return chain;
            return url === '' ? chain.extendMarkRange('link').unsetLink() : chain.extendMarkRange('link').setLink({ href: url });
        },
    };
    const states = {
        bold: ['bold'], italic: ['italic'], underline: ['underline'], strike: ['strike'], link: ['link'],
        heading2: ['heading', { level: 2 }], heading3: ['heading', { level: 3 }],
        bulletList: ['bulletList'], orderedList: ['orderedList'], blockquote: ['blockquote'],
    };
    toolbar.addEventListener('click', (event) => {
        const button = event.target.closest('[data-command]');
        if (button) commands[button.dataset.command](editor.chain().focus()).run();
    });
    editor.on('transaction', () => {
        toolbar.querySelectorAll('[data-command]').forEach((button) => {
            const state = states[button.dataset.command];
            if (state) button.setAttribute('aria-pressed', String(editor.isActive(...state)));
        });
    });
    toolbar.hidden = false;
}

// Relation autocomplete (ARIA combobox): a search box over the hidden select, results from the target admin.
const initAutocomplete = (scope) => scope.querySelectorAll('select[data-admin-autocomplete]').forEach((select) => {
    const multiple = select.multiple;
    const wrap = document.createElement('div');
    const box = document.createElement('div');
    const input = document.createElement('input');
    const list = document.createElement('ul');
    wrap.className = 'admin-autocomplete-wrap';
    box.className = 'admin-autocomplete form-control';
    input.className = 'admin-autocomplete-input';
    input.type = 'text';
    input.id = `${select.id}_search`;
    input.autocomplete = 'off';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    list.className = 'admin-autocomplete-list dropdown-menu';
    list.id = `${select.id}_listbox`;
    list.setAttribute('role', 'listbox');
    input.setAttribute('aria-controls', list.id);
    box.append(input);
    wrap.append(box, list);
    select.after(wrap);
    select.hidden = true;
    select.required = false; // a hidden required input would block submitting; the server validates
    const label = document.querySelector(`label[for="${CSS.escape(select.id)}"]`);
    if (label) label.htmlFor = input.id;

    let results = [];
    let active = -1;
    let timer;
    const chosen = () => [...select.options].filter((option) => option.value !== '' && option.selected);
    const render = () => {
        box.querySelectorAll('.admin-autocomplete-chip').forEach((chip) => chip.remove());
        chosen().forEach((option) => {
            const chip = document.createElement('span');
            const remove = document.createElement('button');
            chip.className = 'admin-autocomplete-chip';
            chip.textContent = option.textContent;
            remove.type = 'button';
            remove.textContent = '×';
            remove.setAttribute('aria-label', `${select.dataset.remove}: ${option.textContent}`);
            remove.addEventListener('click', () => {
                option.remove();
                render();
                select.dispatchEvent(new Event('change', { bubbles: true }));
                input.focus();
            });
            chip.append(remove);
            box.insertBefore(chip, input);
        });
        input.placeholder = chosen().length > 0 ? '' : select.dataset.placeholder;
    };
    const close = () => {
        list.classList.remove('show');
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        active = -1;
    };
    const highlight = (index) => {
        active = index;
        [...list.children].forEach((item, i) => item.setAttribute('aria-selected', String(i === index)));
        const item = list.children[index];
        if (item?.id) {
            input.setAttribute('aria-activedescendant', item.id);
            item.scrollIntoView({ block: 'nearest' });
        }
    };
    const choose = (result) => {
        if (!multiple) [...select.options].forEach((option) => option.value !== '' && option.remove());
        if (!chosen().some((option) => option.value === String(result.id))) select.add(new Option(result.text, result.id, true, true));
        input.value = '';
        close();
        render();
        select.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const show = (found) => {
        const taken = new Set(chosen().map((option) => option.value));
        results = found.filter((result) => !taken.has(String(result.id)));
        list.replaceChildren(...(results.length > 0 ? results.map((result, index) => {
            const item = document.createElement('li');
            item.id = `${list.id}_${index}`;
            item.className = 'dropdown-item';
            item.setAttribute('role', 'option');
            item.textContent = result.text;
            item.addEventListener('mousedown', (event) => { event.preventDefault(); choose(result); });
            return item;
        }) : [Object.assign(document.createElement('li'), { className: 'dropdown-item-text text-body-secondary', textContent: select.dataset.noResults })]));
        list.classList.add('show');
        input.setAttribute('aria-expanded', 'true');
        active = -1;
    };
    const search = async () => {
        const url = new URL(select.dataset.adminAutocomplete, location.href);
        url.searchParams.set('q', input.value.trim());
        url.username = '';
        url.password = ''; // fetch() refuses URLs carrying credentials
        const response = await fetch(url, { headers: { Accept: 'application/json' } });
        if (response.ok && document.activeElement === input) show((await response.json()).results);
    };
    input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(search, 250); });
    input.addEventListener('focus', search);
    input.addEventListener('blur', () => setTimeout(close, 100));
    input.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (!list.classList.contains('show')) return search();
            const step = event.key === 'ArrowDown' ? 1 : -1;
            highlight((active + step + results.length) % Math.max(results.length, 1));
        } else if (event.key === 'Enter' && list.classList.contains('show')) {
            event.preventDefault();
            if (results[active] ?? (results.length === 1 ? results[0] : null)) choose(results[active] ?? results[0]);
        } else if (event.key === 'Escape' && list.classList.contains('show')) {
            event.stopPropagation();
            close();
        } else if (event.key === 'Backspace' && input.value === '' && chosen().length > 0) {
            chosen().at(-1).remove();
            render();
        }
    });
    box.addEventListener('click', (event) => event.target === box && input.focus());
    render();
});
initAutocomplete(document);

// Row selection: "select all", a count, and the batch bar shown while rows are selected.
document.querySelectorAll('form[data-admin-list]').forEach((form) => {
    const all = form.querySelector('[data-admin-select-all]');
    const boxes = [...form.querySelectorAll('[data-admin-select]')];
    const bar = form.querySelector('[data-admin-batchbar]');
    const count = form.querySelector('[data-admin-selected-count]');
    const update = () => {
        const selected = boxes.filter((box) => box.checked).length;
        if (bar) bar.hidden = selected === 0;
        if (count) count.textContent = count.dataset.label.replace('#', String(selected));
        if (all) {
            all.checked = selected > 0 && selected === boxes.length;
            all.indeterminate = selected > 0 && selected < boxes.length;
        }
        boxes.forEach((box) => box.closest('tr')?.classList.toggle('admin-row-selected', box.checked));
    };
    all?.addEventListener('change', () => { boxes.forEach((box) => { box.checked = all.checked; }); update(); });
    boxes.forEach((box) => box.addEventListener('change', update));
    update();
});

// Dialogs: links with data-admin-modal open their page in a <dialog> (the server leaves out the layout); its forms
// are submitted inside it. When the server answers 204 (done), the dialog closes and the page it names is loaded.
// Without JavaScript, the same links open the full page.
let modal = null;
const modalBody = () => modal.querySelector('.admin-modal-body');
const closeModal = () => modal?.close();
function ensureModal() {
    if (modal) return modal;
    modal = document.createElement('dialog');
    modal.className = 'admin-modal';
    modal.setAttribute('aria-labelledby', 'admin-modal-title');
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close admin-modal-close';
    close.setAttribute('aria-label', document.querySelector('[data-admin-toast-close]')?.getAttribute('aria-label') ?? 'Close');
    close.addEventListener('click', closeModal);
    const body = document.createElement('div');
    body.className = 'admin-modal-body';
    modal.append(close, body);
    modal.addEventListener('click', (event) => { if (event.target === modal) closeModal(); });
    document.body.append(modal);
    return modal;
}
// fetch() refuses URLs carrying credentials (https://user:pass@host/…, as with HTTP basic auth in the address bar).
const fetchable = (url) => {
    const clean = new URL(url, location.href);
    clean.username = '';
    clean.password = '';
    return clean.href;
};
async function openModal(url, init = {}) {
    let response;
    try {
        response = await fetch(fetchable(url), { ...init, headers: { 'X-Admin-Modal': '1', Accept: 'text/html' } });
    } catch {
        window.location.href = url;
        return;
    }
    if (response.status === 204) {
        closeModal();
        window.location.href = response.headers.get('X-Admin-Modal-Done') || window.location.href;
        return;
    }
    if (!response.ok && response.status !== 422) {
        window.location.href = url; // let the full page show the error
        return;
    }
    ensureModal();
    modalBody().innerHTML = await response.text(); // our own page, rendered by the server for this dialog
    initTabs(modalBody());
    initAutocomplete(modalBody());
    initRichText(modalBody());
    modalBody().querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            const post = form.method.toLowerCase() === 'post';
            const data = new FormData(form, event.submitter);
            // A form without an action posts to the dialog's page (form.action would give the page behind it).
            const target = event.submitter?.getAttribute('formaction') || form.getAttribute('action') || url;
            openModal(post ? target : `${target}?${new URLSearchParams(data)}`, post ? { method: 'POST', body: data } : {});
        });
    });
    modalBody().querySelectorAll('[data-admin-close]').forEach((link) => {
        link.addEventListener('click', (event) => { event.preventDefault(); closeModal(); });
    });
    if (!modal.open) modal.showModal();
    modalBody().querySelector('button[type="submit"], input:not([type="hidden"]), select, textarea')?.focus();
}
document.addEventListener('click', (event) => {
    const link = event.target.closest('a[data-admin-modal]');
    if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) return;
    event.preventDefault();
    openModal(link.href);
});

// Inline editing on the list (fields with ->editableInList()): a click (or Enter) on the cell loads a one-field form;
// Enter or the save button posts it, Escape or cancel restores the cell. A boolean cell toggles at once. The server
// answers the new display (200) or the form with its error (422). The cell sits inside the list's <form>, so the
// fragment has no <form> of its own and the inputs are collected here.
const inlineData = (scope) => {
    const data = new FormData();
    scope.querySelectorAll('[name]').forEach((input) => {
        if (input.disabled || (['checkbox', 'radio'].includes(input.type) && !input.checked)) return;
        if (input.tagName === 'SELECT') [...input.selectedOptions].forEach((option) => data.append(input.name, option.value));
        else data.append(input.name, input.value);
    });
    return data;
};
async function inlineRequest(cell, init = {}) {
    const response = await fetch(fetchable(cell.dataset.adminInline), { ...init, headers: { Accept: 'text/html' } });
    if (!response.ok && response.status !== 422) throw new Error(String(response.status));
    return { saved: response.ok && init.method === 'POST', html: await response.text() }; // our own fragment
}
function showInline(cell, html, editing) {
    cell.innerHTML = html;
    cell.classList.toggle('is-editing', editing);
    if (!editing) return;
    initAutocomplete(cell);
    cell.querySelector('[data-admin-inline-save]')?.addEventListener('click', () => saveInline(cell));
    cell.querySelector('[data-admin-inline-cancel]')?.addEventListener('click', () => cancelInline(cell));
    cell.querySelector('input:not([type="hidden"]), select, textarea')?.focus();
}
function cancelInline(cell) {
    showInline(cell, cell.adminDisplay ?? cell.innerHTML, false);
    cell.focus();
}
async function saveInline(cell, data = inlineData(cell)) {
    cell.setAttribute('aria-busy', 'true');
    try {
        const { saved, html } = await inlineRequest(cell, { method: 'POST', body: data });
        showInline(cell, html, !saved);
        if (saved) cell.focus();
    } catch {
        window.location.reload();
    } finally {
        cell.removeAttribute('aria-busy');
    }
}
async function openInline(cell) {
    if (cell.classList.contains('is-editing') || cell.hasAttribute('aria-busy')) return;
    cell.adminDisplay = cell.innerHTML;
    cell.setAttribute('aria-busy', 'true');
    let html;
    try {
        ({ html } = await inlineRequest(cell));
    } catch {
        window.location.reload();
        return;
    } finally {
        cell.removeAttribute('aria-busy');
    }
    if ('adminInlineToggle' in cell.dataset) {
        const holder = document.createElement('div');
        holder.innerHTML = html;
        const box = holder.querySelector('input[type="checkbox"]');
        if (box) {
            box.checked = !box.checked;
            saveInline(cell, inlineData(holder));
            return;
        }
    }
    showInline(cell, html, true);
}
document.addEventListener('click', (event) => {
    const cell = event.target.closest('[data-admin-inline]');
    if (!cell || cell.classList.contains('is-editing') || event.target.closest('a, button')) return;
    openInline(cell);
});
document.addEventListener('keydown', (event) => {
    const cell = event.target.closest?.('[data-admin-inline]');
    if (!cell) return;
    if (!cell.classList.contains('is-editing')) {
        if (event.key === 'Enter' && event.target === cell) { event.preventDefault(); openInline(cell); }
        return;
    }
    if (event.key === 'Escape') { event.preventDefault(); cancelInline(cell); }
    // Enter would submit the list's form: save the cell instead (except in a textarea or the autocomplete box).
    if (event.key === 'Enter' && event.target.matches('input:not(.admin-autocomplete-input), select')) { event.preventDefault(); saveInline(cell); }
});

// Dashboard: each widget placeholder loads its HTML on its own (in parallel), then draws its chart if it has one.
document.querySelectorAll('[data-admin-widget]').forEach(async (widget) => {
    try {
        const response = await fetch(fetchable(widget.dataset.adminWidget), { headers: { Accept: 'text/html' } });
        if (!response.ok) throw new Error(String(response.status));
        widget.innerHTML = await response.text(); // our own fragment
        widget.removeAttribute('aria-busy');
        initCharts(widget);
    } catch {
        widget.removeAttribute('aria-busy');
        widget.querySelector('.admin-widget-loading')?.replaceWith(Object.assign(document.createElement('p'), {
            className: 'text-body-secondary mb-0',
            textContent: widget.dataset.error,
        }));
    }
});

// Charts (Chart.js, loaded only where a chart is shown), colored from the admin theme in light and dark mode.
function initCharts(scope) {
    const canvases = scope.querySelectorAll('canvas[data-admin-chart]');
    if (canvases.length === 0) return;
    import(canvases[0].dataset.adminChartLib).then(({ Chart, registerables }) => {
        Chart.register(...registerables);
        const css = getComputedStyle(document.documentElement);
        const primary = css.getPropertyValue('--admin-primary').trim() || '#0d6efd';
        const palette = [primary, '#f59f00', '#0dcaf0', '#d63384', '#20c997', '#6f42c1', '#fd7e14'];
        const text = css.getPropertyValue('--admin-muted').trim();
        const grid = css.getPropertyValue('--admin-border').trim();
        canvases.forEach((canvas) => {
            const { labels, series } = JSON.parse(canvas.dataset.adminChart);
            const type = canvas.dataset.adminChartType;
            const round = type === 'doughnut';
            new Chart(canvas, {
                type,
                data: {
                    labels,
                    datasets: series.map((serie, index) => ({
                        label: serie.label,
                        data: serie.data,
                        backgroundColor: round ? palette : palette[index % palette.length],
                        borderColor: round ? 'transparent' : palette[index % palette.length],
                        borderRadius: type === 'bar' ? 4 : 0,
                        tension: 0.3,
                    })),
                },
                options: {
                    maintainAspectRatio: false,
                    locale: document.documentElement.lang,
                    plugins: { legend: { display: series.length > 1 || round, labels: { color: text } } },
                    scales: round ? {} : {
                        x: { ticks: { color: text }, grid: { display: false }, reverse: document.documentElement.dir === 'rtl' },
                        y: { ticks: { color: text }, grid: { color: grid }, beginAtZero: true },
                    },
                },
            });
        });
    });
}

// A page following a running job (data-admin-reload="seconds") reloads itself, unless a file is being chosen.
const reload = document.querySelector('[data-admin-reload]');
if (reload) {
    setTimeout(() => {
        if (![...document.querySelectorAll('input[type=file]')].some((input) => input.files?.length)) {
            window.location.reload();
        }
    }, 1000 * (Number(reload.dataset.adminReload) || 5));
}
