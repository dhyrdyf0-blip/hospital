document.addEventListener('DOMContentLoaded', () => {
    const toggle = document.querySelector('.menu-toggle');
    const layout = document.querySelector('.layout');
    const sidebar = document.querySelector('#main-navigation');
    if (!toggle || !layout || !sidebar) return;
    const mobile = window.matchMedia('(max-width: 800px)');
    const setOpen = (open) => {
        if (!open && sidebar.contains(document.activeElement)) toggle.focus();
        layout.classList.toggle('menu-closed', !open);
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'إغلاق القائمة' : 'فتح القائمة');
        sidebar.inert = !open;
    };
    setOpen(false);
    mobile.addEventListener('change', () => setOpen(false));
    toggle.addEventListener('click', () => setOpen(toggle.getAttribute('aria-expanded') !== 'true'));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            setOpen(false);
            toggle.focus();
        }
    });
    document.addEventListener('click', (event) => {
        if (mobile.matches && !sidebar.contains(event.target) && !toggle.contains(event.target)) setOpen(false);
    });
    sidebar.addEventListener('click', (event) => {
        if (mobile.matches && event.target.closest('a')) setOpen(false);
    });
});
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.table-length').forEach(select => {
        select.addEventListener('change', () => select.closest('form').requestSubmit());
    });
});

document.addEventListener('DOMContentLoaded', () => {
    if (typeof TomSelect === 'undefined') return;
    const normalize = text => text.normalize('NFKD').replace(/[\u064B-\u065F\u0670\u0640]/g, '').replace(/ى/g, 'ي').toLowerCase();
    document.querySelectorAll('.form-grid select').forEach((select, index) => {
        if (select.tomselect || select.multiple || select.dataset.search === 'false') return;
        const label = select.labels[0];
        const name = select.getAttribute('aria-label') || (label ? label.firstChild.textContent.trim() : 'القائمة');
        if (!select.id) select.id = `search-select-${index}`;
        if (label) label.htmlFor = select.id;
        new TomSelect(select, {
            plugins: ['dropdown_input'],
            dropdownParent: 'body',
            dropdownClass: 'ts-dropdown shifa-select-dropdown',
            create: false,
            maxItems: 1,
            maxOptions: 100,
            closeAfterSelect: true,
            selectOnTab: true,
            hideSelected: false,
            placeholder: 'اكتب للبحث والاختيار…',
            searchField: ['searchText'],
            score(query) { return this.getScoreFunction(normalize(query)); },
            onInitialize() {
                Object.values(this.options).forEach(option => { option.searchText = normalize(option.text); });
                this.focus_node.removeAttribute('aria-labelledby');
                this.focus_node.setAttribute('aria-label', name);
                this.focus_node.setAttribute('aria-required', String(select.required));
                this.control_input.setAttribute('aria-label', `بحث في ${name}`);
                this.control_input.placeholder = 'اكتب جزءًا من الاسم أو الخيار…';
                this.dropdown_content.removeAttribute('aria-labelledby');
                this.dropdown_content.setAttribute('aria-label', `خيارات ${name}`);
                select.setAttribute('aria-hidden', 'true');
            },
            render: {
                no_results(data, escape) {
                    return `<div class="no-results" role="status">${data.input ? `لا توجد نتائج مطابقة لـ «${escape(data.input)}».` : 'لا توجد خيارات متاحة.'}</div>`;
                }
            }
        });
    });
});

// Drafts remain in the current DOM only; never put form data in browser storage.
document.addEventListener('DOMContentLoaded', () => {
    const snapshot = form => JSON.stringify([...new FormData(form)]
        .filter(([name]) => name !== 'csrf')
        .map(([name,value]) => [name, typeof value === 'string' ? value : value.name]));
    const tracked = [...document.querySelectorAll('form.form-grid, form.password-card')]
        .map(form => ({form, initial: snapshot(form), submitting: false}));
    document.querySelectorAll('form[method="post"]').forEach(form => {
        form.addEventListener('submit', event => {
            if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
                event.preventDefault();
                return;
            }
            if (event.defaultPrevented) return;
            const state = tracked.find(item => item.form === form);
            if (state) state.submitting = true;
            // Downloads keep the page open, so their button must remain usable.
            if (form.elements.namedItem('action')?.value === 'download') return;
            const button = event.submitter || form.querySelector('button[type="submit"],button:not([type])');
            if (button) { button.textContent = 'جارٍ التنفيذ...'; button.disabled = true; }
        });
    });
    window.addEventListener('beforeunload', event => {
        if (tracked.some(state => !state.submitting && snapshot(state.form) !== state.initial)) {
            event.preventDefault(); event.returnValue = '';
        }
    });
});
