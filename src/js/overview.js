// Shared by the local preview and the installed admin index.
window.renderHurakanOverview = function (root, data) {
    const el = (tag, cls, ...children) => {
        const item = document.createElement(tag);
        item.className = cls;
        item.append(...children);
        return item;
    };
    const box = (cls, ...items) => el('div', cls, ...items);
    const action = (label, target, cls) => {
        if (typeof target === 'function') {
            const button = el('button', cls, label);
            button.type = 'button';
            button.onclick = target;
            return button;
        }
        const link = el('a', cls, label);
        link.href = target;
        return link;
    };
    const icon = name => {
        const paths = {
            servers: 'M3 4h18v6H3zM3 14h18v6H3zM6 7h1m-1 10h1',
            nodes: 'M12 2 3 7v10l9 5 9-5V7L12 2ZM3 7l9 5 9-5m-9 5v10',
            users: 'M15 21v-2a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5v2M12.5 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM16 3a4 4 0 0 1 0 8m2 4q4 1 4 6',
            nests: 'm12 3 10 5-10 5L2 8zM2 12l10 5 10-5M2 16l10 5 10-5',
            activity: 'M2 12h5l3-8 4 16 3-8h5',
            update: 'M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4',
            plus: 'M12 5v14M5 12h14'
        };
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(svg.namespaceURI, 'path');
        path.setAttribute('d', paths[name] || paths.activity);
        svg.append(path);
        return svg;
    };
    const section = (title, ...items) => el('section', 'ov-panel', el('h2', '', title), ...items);
    const { routes, nodes, stats } = data;
    const actions = box('ov-actions');
    for (const [key, label] of [['users','User'], ['nodes','Node'], ['servers','Server']]) {
        const btn = action('Create ' + label, routes.create[key], 'ov-create');
        btn.prepend(icon('plus'));
        actions.append(btn);
    }
    const header = box('ov-header', actions);
    if (data.preview) {
        header.prepend(el('h1', 'admin-page-title', 'Administrative Overview', el('small', '', 'A quick glance at your system.')));
    }
    const kpis = box('ov-kpis');
    kpis.id = 'admin-kpis';
    for (const [key, label] of [['servers','Servers'], ['nodes','Wings Nodes'], ['users','Registered Users'], ['nests','Service Nests']]) {
        const [count, sub] = stats[key];
        const card = action(box('ov-kpi-label', icon(key), label), routes[key], 'hk-stat-card ov-kpi');
        card.append(box('ov-kpi-value', el('strong','',String(count)), sub));
        kpis.append(card);
    }
    const gib = mib => (mib / 1024).toLocaleString('en-US', { maximumFractionDigits: 2 });
    function meter(label, used, capacity) {
        const percent = capacity ? Math.round(used / capacity * 100) : null;
        const bar = el('progress', '');
        bar.max = capacity || 1;
        bar.value = used;
        bar.setAttribute('aria-label', label + ' allocated');
        const amount = gib(used) + ' / ' + gib(capacity) + ' GiB';
        return box('ov-meter' + (used > capacity ? ' over' : ''), box('ov-meter-head',
            el('span','',label), el('span','',amount), el('b','',percent === null ? 'N/A' : percent + '%')), bar);
    }
    const resources = item => box('ov-bars', meter('Memory',item.ram,item.memory), meter('Disk',item.storage,item.disk));
    const totals = {ram:0,memory:0,storage:0,disk:0};
    const list = box('ov-nodes');
    list.id = 'admin-ov-nodes';
    for (const node of nodes) {
        for (const key of Object.keys(totals)) totals[key] += Number(node[key]);
        list.append(box('ov-node',box('ov-line', action(node.name,node.target,'ov-link'),
            el('span',node.maintenance ? 'ov-maintenance' : 'ov-ready',node.maintenance ? 'Maintenance' : data.preview ? 'Online' : 'Available')),
            resources(node)));
    }
    if (!nodes.length) list.append(el('p','ov-empty','No nodes configured. Create a node to see capacity.'));
    const capacity = section('Node Capacity',list);
    capacity.firstChild.append(action('View all',routes.nodes,'ov-link'));
    const info = el('dl','ov-info');
    for (const [name, value] of Object.entries(data.system)) info.append(el('dt','',name),el('dd','',value));
    const timeline = el('ol','ov-events');
    timeline.id = 'admin-ov-events';
    for (const event of data.events.slice(0,5)) {
        const date = new Date(event.at);
        const mins = Math.max(0, Math.floor((Date.now() - date.getTime()) / 60000));
        const elapsed = mins < 1 ? 'Just now' : mins < 60 ? mins + ' min ago' : mins < 1440 ? Math.floor(mins/60) + ' h ago' : date.toLocaleDateString();
        const time = el('time','',elapsed);
        time.title = date.toLocaleString();
        time.dateTime = date.toISOString();
        const type = event.event.replace(/^admin:/,'').split('.')[0];
        const symbol = ({user:'users',server:'servers',node:'nodes',nest:'nests'})[type];
        timeline.append(el('li','',box('ov-event-icon',icon(symbol)),box('ov-detail',event.detail,el('small','',event.event)),time));
    }
    if (!timeline.children.length) timeline.append(el('li','ov-empty',data.preview ? 'No admin changes this session.' : 'No recent administrator activity.'));
    const grid = box('ov-grid',section('Infrastructure Overview',resources(totals)),section(data.preview ? 'System Information' : 'Panel Environment',info),
        capacity,section('Recent Activity',timeline));
    root.replaceChildren(header);
    if (data.update) {
        const release = action('View update',data.update.url,'ov-link');
        release.target = '_blank';
        release.rel = 'noopener';
        root.append(box('ov-update',icon('update'),el('span','','Panel update available', data.preview ? ' (sample)' : '', ' \u00b7 ' + data.update.version),release));
    }
    root.append(kpis,grid);
};
