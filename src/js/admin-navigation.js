(() => {
    const rail = document.querySelector('.main-sidebar');
    if (!rail) return;
    const toggle = rail.querySelector('.hk-nav-heading button');
    const menu = document.querySelector('.hk-admin-dock button');
    const shade = document.querySelector('.hk-admin-shade');
    const mobile = matchMedia('(max-width: 820px)');
    const mode = JSON.parse(document.getElementById('hk-options').textContent).sidebar;
    const key = 'hurakan.admin.compact.' + mode;
    let compact = mode !== 'expanded';
    try { if (sessionStorage.getItem(key) !== null) compact = sessionStorage.getItem(key) === 'true'; } catch {}

    // Keep AdminLTE's layout and scrolling, without its automatic expand-on-hover.
    rail.id = 'hk-admin-navigation';
    rail.setAttribute('aria-label', 'Navigation');
    toggle.removeAttribute('data-toggle');
    toggle.setAttribute('aria-controls', rail.id);
    const links = rail.querySelectorAll('.sidebar-menu a');
    links.forEach(link => {
        link.title = link.textContent.trim();
        if (link.parentElement.classList.contains('active')) link.setAttribute('aria-current', 'page');
    });

    function render(open = false) {
        const small = mobile.matches;
        const folded = !small && compact;
        document.body.classList.toggle('hk-admin-compact', folded);
        document.body.classList.toggle('hk-admin-open', small && open);
        rail.inert = small && !open;
        menu.setAttribute('aria-expanded', String(small && open));
        toggle.setAttribute('aria-expanded', String(small ? open : !folded));
        toggle.title = small ? 'Close navigation' : folded ? 'Expand sidebar' : 'Collapse sidebar';
        toggle.setAttribute('aria-label', toggle.title);
        toggle.querySelector('use').setAttribute('href', '/themes/hurakan/icons.svg#i-' + (small ? 'close' : 'columns'));
        if (small && open) toggle.focus();
    }
    function close() {
        render();
        menu.focus();
    }
    toggle.addEventListener('click', event => {
        event.stopPropagation();
        if (mobile.matches) return close();
        compact = !compact;
        try { sessionStorage.setItem(key, String(compact)); } catch {}
        render();
    });
    menu.addEventListener('click', () => render(true));
    shade.addEventListener('click', close);
    document.addEventListener('keydown', event => {
        if (!document.body.classList.contains('hk-admin-open')) return;
        if (event.key === 'Escape') close();
        if (event.key !== 'Tab') return;
        const last = links[links.length - 1];
        if (event.shiftKey ? document.activeElement === toggle : document.activeElement === last) {
            event.preventDefault();
            (event.shiftKey ? last : toggle).focus();
        }
    });
    mobile.addEventListener('change', () => render());
    window.addEventListener('pageshow', () => render());
    render();
})();
