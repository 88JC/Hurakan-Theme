(() => {
    const rail = document.querySelector('.main-sidebar');
    if (!rail) return;
    const toggle = rail.querySelector('.hk-nav-heading button');
    const menu = document.querySelector('.hk-admin-dock button');
    const shade = document.querySelector('.hk-admin-shade');
    const mobile = matchMedia('(max-width: 820px)');
    const mode = JSON.parse(document.getElementById('hk-options').textContent).sidebar;
    const desktopKey = 'hurakan.admin.compact.' + mode;
    const mobileKey = 'hurakan.admin.mobile.open';
    function preference(key, fallback) {
        try {
            const value = sessionStorage.getItem(key);
            if (value !== null) return value === 'true';
        } catch {}
        return fallback;
    }
    function remember(key, value) {
        try { sessionStorage.setItem(key, String(value)); } catch {}
    }
    let compact = preference(desktopKey, mode === 'compact');
    const reloading = performance.getEntriesByType('navigation')[0]?.type === 'reload';
    let mobileOpen = reloading && mobile.matches && preference(mobileKey, false);
    if (!mobileOpen) remember(mobileKey, false);

    // Retain the Panel's routes, active states and logout confirmation.
    rail.id = 'hk-admin-navigation';
    rail.setAttribute('aria-label', 'Navigation');
    toggle.removeAttribute('data-toggle');
    toggle.setAttribute('aria-controls', rail.id);
    const list = rail.querySelector('.sidebar-menu');
    const tools = document.getElementById('hk-admin-utilities').content.cloneNode(true);
    const logout = tools.querySelector('button');
    logout.addEventListener('click', () => {
        if (mobile.matches) close();
        document.getElementById('logoutButton').click();
    });
    list.after(tools);
    const groups = Array.from(list.querySelectorAll('li.header'), (heading, index) => {
        const rows = [];
        for (let row = heading.nextElementSibling; row && !row.classList.contains('header'); row = row.nextElementSibling) {
            row.id ||= 'hk-admin-group-' + index + '-' + rows.length;
            rows.push(row);
        }
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = heading.textContent.trim();
        button.setAttribute('aria-controls', rows.map(row => row.id).join(' '));
        heading.replaceChildren(button);
        const key = 'hurakan.admin.group.' + button.textContent;
        let expanded = rows.some(row => row.classList.contains('active')) || preference(key, true);
        function update() {
            button.setAttribute('aria-expanded', String(expanded));
            rows.forEach(row => { row.hidden = !expanded && (mobile.matches || !compact); });
        }
        button.addEventListener('click', () => {
            expanded = !expanded;
            remember(key, expanded);
            update();
        });
        return update;
    });
    const links = rail.querySelectorAll('.sidebar-menu a');
    links.forEach(link => {
        link.title = link.textContent.trim();
        if (link.parentElement.classList.contains('active')) link.setAttribute('aria-current', 'page');
    });

    function render() {
        const small = mobile.matches;
        const open = small && mobileOpen;
        const folded = !small && compact;
        document.body.classList.toggle('hk-admin-compact', folded);
        document.body.classList.toggle('hk-admin-open', open);
        groups.forEach(update => update());
        rail.inert = small && !open;
        menu.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-expanded', String(small ? open : !folded));
        toggle.title = small ? 'Close navigation' : folded ? 'Expand sidebar' : 'Collapse sidebar';
        toggle.setAttribute('aria-label', toggle.title);
        toggle.querySelector('use').setAttribute('href', '/themes/hurakan/icons.svg#i-' + (small ? 'close' : 'columns'));
        if (open) toggle.focus();
        const active = list.querySelector('a[aria-current="page"]');
        if (active && (!small || open)) requestAnimationFrame(() => {
            const box = list.getBoundingClientRect();
            const row = active.getBoundingClientRect();
            if (row.bottom > box.bottom) list.scrollTop += row.bottom - box.bottom + 6;
            else if (row.top < box.top) list.scrollTop -= box.top - row.top + 6;
        });
    }
    function setMobileOpen(value) {
        mobileOpen = value;
        remember(mobileKey, value);
        render();
    }
    function close() {
        setMobileOpen(false);
        menu.focus();
    }
    toggle.addEventListener('click', event => {
        event.stopPropagation();
        if (mobile.matches) return close();
        compact = !compact;
        remember(desktopKey, compact);
        render();
    });
    menu.addEventListener('click', () => setMobileOpen(true));
    shade.addEventListener('click', close);
    document.addEventListener('keydown', event => {
        if (!document.body.classList.contains('hk-admin-open')) return;
        if (event.key === 'Escape') close();
        if (event.key !== 'Tab') return;
        const last = logout;
        if (event.shiftKey ? document.activeElement === toggle : document.activeElement === last) {
            event.preventDefault();
            (event.shiftKey ? last : toggle).focus();
        }
    });
    mobile.addEventListener('change', () => setMobileOpen(false));
    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        compact = preference(desktopKey, compact);
        setMobileOpen(false);
    });
    render();
})();
