document.addEventListener('DOMContentLoaded',()=>{document.querySelectorAll('form[method="post"]').forEach(form=>{form.addEventListener('submit',()=>{const b=form.querySelector('button[type="submit"],button:not([type])');if(b){b.dataset.original=b.textContent;b.textContent='جارٍ الحفظ...';b.disabled=true;}});});});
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
