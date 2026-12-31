(() => {
    const root = document.documentElement;
    const prefs = JSON.parse(document.getElementById('hk-options').textContent);
    if (!prefs.user || prefs.notifications !== '1' || document.querySelector('.hk-maintenance-page')) return;
    const admin = document.querySelector('.main-header .navbar-nav .user-menu');
    if (admin) {
        const item = document.createElement('li');
        item.innerHTML = '<button type="button" data-hk-notices aria-label="Notifications" aria-haspopup="dialog"><svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-bell"></use></svg></button>';
        admin.after(item);
    }
    const dialog = document.createElement('dialog');
    dialog.className = 'hk-notifications';
    dialog.setAttribute('aria-labelledby', 'hk-inbox');
    const icon = name => '<svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-' + name + '"></use></svg>';
    dialog.innerHTML = '<header><i>' + icon('bell') + '</i><h2 id="hk-inbox">Notifications</h2><span hidden></span>' +
        '<button type="button" aria-label="Close notifications">' + icon('close') + '</button></header>' +
        '<div class="hk-inbox-list" tabindex="0" aria-label="Recent notifications">Loading…</div>' +
        '<a href="/account/devices">' + icon('shield') + 'Manage devices' + icon('arrow-right') + '</a>';
    dialog.querySelector('button').onclick = () => dialog.close();
    dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
    document.body.append(dialog);
    const list = dialog.querySelector('.hk-inbox-list');
    const badge = dialog.querySelector('header span');
    const key = 'hurakan.read.' + prefs.user;
    let read = [], items = [], loading = false, loaded = false;
    try {
        const saved = JSON.parse(localStorage.getItem(key));
        if (Array.isArray(saved)) read = saved;
    } catch {}
    function device(agent) {
        const browsers = [
            [/Edg(?:e|A|iOS)?\//, 'Edge'], [/OPR\//, 'Opera'], [/SamsungBrowser\//, 'Samsung Internet'],
            [/Firefox\/|FxiOS\//, 'Firefox'], [/Brave\//, 'Brave'], [/HeadlessChrome\//, 'Headless Chrome'],
            [/Chrome\/|CriOS\//, 'Chrome-based browser'], [/Safari\//, 'Safari'],
        ];
        const systems = [[/Android/, 'Android'], [/iPhone|iPod/, 'iOS'], [/iPad/, 'iPadOS'], [/Windows/, 'Windows'],
            [/Macintosh/, 'macOS'], [/CrOS/, 'ChromeOS'], [/Linux/, 'Linux']];
        const browser = browsers.find(([re]) => re.test(agent))?.[1] || 'Browser';
        const os = systems.find(([re]) => re.test(agent))?.[1];
        return os ? browser + ' on ' + os : browser;
    }
    function append(parent, tag, text) {
        const el = document.createElement(tag);
        el.textContent = text;
        parent.append(el);
        return el;
    }
    function groupNotices() {
        const groups = [], logins = new Map();
        for (const entry of items) {
            const date = entry.at ? new Date(entry.at) : null;
            const login = String(entry.id).startsWith('login-');
            // Only combine matching IP and user agent on the same local day.
            const key = login && JSON.stringify([date?.toDateString(), entry.text]);
            if (login && logins.has(key)) {
                logins.get(key).entries.push(entry);
                continue;
            }
            const group = { entry, date, login, entries:[entry] };
            if (login) logins.set(key, group);
            groups.push(group);
        }
        return groups;
    }
    function clock(date, seconds = false) {
        return date.toLocaleTimeString(undefined, {
            hour:'2-digit', minute:'2-digit', second:seconds ? '2-digit' : undefined, hourCycle:'h23',
        });
    }
    function render() {
        const unread = items.filter(entry => !read.includes(entry.id));
        root.classList.toggle('hk-has-unread', !!unread.length && !dialog.open);
        if (!dialog.open) return;
        badge.hidden = !unread.length;
        badge.textContent = unread.length + ' new';
        const expanded = new Set(Array.from(list.querySelectorAll('details[open]'), d => d.dataset.id));
        const scroll = list.scrollTop;
        list.replaceChildren();
        if (!items.length) {
            const empty = append(list, 'p', '');
            empty.innerHTML = icon('bell');
            append(empty, 'strong', 'You’re all caught up');
            append(empty, 'span', 'New notifications will appear here.');
        }
        const today = new Date();
        const yesterday = new Date();
        yesterday.setDate(today.getDate() - 1);
        let group;
        for (const {entry, date, login, entries} of groupNotices()) {
            const day = !date ? 'Active' : date.toDateString() === today.toDateString() ? 'Today'
                : date.toDateString() === yesterday.toDateString() ? 'Yesterday'
                : date.toLocaleDateString(undefined, {month:'short', day:'numeric', year:'numeric'});
            if (group !== day) {
                group = day;
                append(list, 'h3', day);
            }
            const id = String(entry.id);
            const backup = id.startsWith('backup-');
            const row = document.createElement('article');
            row.dataset.kind = login ? 'login' : backup ? (entry.title === 'Backup failed' ? 'failed' : 'backup') : 'notice';
            if (entries.some(item => unread.includes(item))) row.className = 'unread';
            const details = login ? append(row, 'details', '') : null;
            const body = append(details || row, login ? 'summary' : 'div', '');
            body.className = 'hk-notice-body';
            body.innerHTML = '<i>' + icon(login ? 'shield' : backup ? 'archive' : 'megaphone') + '</i>';
            append(body, 'strong', entries.length > 1 ? entries.length + ' browser sign-ins' : entry.title);
            if (date) {
                const time = append(body, 'time', clock(date));
                time.dateTime = entry.at;
                time.title = date.toLocaleString();
            }
            if (login) {
                const [ip, ...parts] = entry.text.split(' · ');
                const agent = parts.join(' · ');
                details.dataset.id = entries[entries.length - 1].id;
                details.open = expanded.has(details.dataset.id);
                append(body, 'span', device(agent));
                const info = append(details, 'div', '');
                info.className = 'hk-signin-info';
                append(info, 'strong', 'IP address');
                append(info, 'code', ip);
                if (entries.length > 1) {
                    append(info, 'strong', 'Sign-in times');
                    const times = append(info, 'div', '');
                    for (const item of entries) append(times, 'time', clock(new Date(item.at), true)).dateTime = item.at;
                }
                append(info, 'strong', 'User agent');
                append(info, 'p', agent);
            } else append(body, 'span', entry.text);
            list.append(row);
        }
        list.scrollTop = scroll;
        read = items.map(entry => entry.id);
        try { localStorage.setItem(key, JSON.stringify(read)); } catch {}
    }
    async function refresh() {
        if (loading || document.hidden) return;
        loading = true;
        try {
            const response = await fetch('/hurakan/notifications', {headers:{Accept:'application/json'}});
            if (response.status === 503) {
                const body = await response.json();
                if (body.errors?.[0]?.code === 'Maintenance') location.replace('/');
            }
            if (!response.ok) throw new Error();
            const next = await response.json();
            if (loaded && JSON.stringify(next) === JSON.stringify(items)) return;
            items = next;
            loaded = true;
            render();
        } catch {
            if (!loaded) {
                list.replaceChildren();
                append(list, 'p', 'Notifications unavailable. Reopen to retry.');
            }
        } finally { loading = false; }
    }
    document.addEventListener('click', event => {
        if (!event.target.closest('[data-hk-notices]')) return;
        list.querySelectorAll('details[open]').forEach(detail => { detail.open = false; });
        dialog.showModal();
        list.scrollTop = 0;
        if (loaded) render();
        root.classList.remove('hk-has-unread');
        refresh();
    });
    refresh();
    setInterval(refresh, prefs.performance === '1' ? 300000 : 60000);
})();
