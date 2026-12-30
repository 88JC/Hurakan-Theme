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
    dialog.innerHTML = '<header><h2 id="hk-inbox">Notifications</h2><button type="button" aria-label="Close notifications">×</button></header><div aria-live="polite">Loading…</div>';
    dialog.querySelector('button').onclick = () => dialog.close();
    dialog.addEventListener('click', e => { if (e.target === dialog) dialog.close(); });
    document.body.append(dialog);
    const list = dialog.lastElementChild;
    const key = 'hurakan.read.' + prefs.user;
    let read = [], items = [], loading = false;
    try {
        const saved = JSON.parse(localStorage.getItem(key));
        if (Array.isArray(saved)) read = saved;
    } catch {}
    function render() {
        const unread = items.filter(entry => !read.includes(entry.id));
        root.classList.toggle('hk-has-unread', !!unread.length && !dialog.open);
        list.replaceChildren();
        if (!items.length) list.textContent = 'No recent notifications.';
        for (const entry of items) {
            const row = document.createElement('article');
            const title = document.createElement('strong');
            const time = document.createElement('small');
            const content = document.createElement('p');
            title.textContent = entry.title;
            time.textContent = entry.at ? new Date(entry.at).toLocaleString() : '';
            content.textContent = entry.text;
            if (unread.includes(entry)) row.className = 'unread';
            row.append(title, content, time);
            list.append(row);
        }
        if (dialog.open) {
            read = items.map(entry => entry.id);
            try { localStorage.setItem(key, JSON.stringify(read)); } catch {}
        }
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
            items = await response.json();
            render();
        } catch {
            if (!items.length) list.textContent = 'Notifications unavailable. Reopen to retry.';
        } finally { loading = false; }
    }
    document.addEventListener('click', event => {
        if (!event.target.closest('[data-hk-notices]')) return;
        dialog.showModal();
        root.classList.remove('hk-has-unread');
        refresh();
    });
    refresh();
    setInterval(refresh, prefs.performance === '1' ? 300000 : 60000);
})();
