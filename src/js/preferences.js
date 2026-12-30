(() => {
    const form = document.getElementById('hurakan-form');
    const byId = id => document.getElementById('hk-' + id);
    const tabs = [...form.querySelectorAll('[data-tab]')];
    function open(name) {
        if (!tabs.some(b => b.dataset.tab === name)) name = 'Appearance';
        tabs.forEach(b => b.setAttribute('aria-pressed', String(b.dataset.tab === name)));
        const bar = form.querySelector('.hk-theme-tabs');
        const current = tabs.find(b => b.dataset.tab === name);
        bar.scrollLeft = current.offsetLeft - tabs[0].offsetLeft - (bar.clientWidth - current.offsetWidth) / 2;
        form.querySelectorAll('[data-pane]').forEach(section => section.hidden = section.dataset.pane !== name);
        form.querySelector('.hk-theme-actions').hidden = name === 'Mail';
        form.querySelector('.hk-preferences').hidden = name === 'Mail';
        document.getElementById('hk-mail').hidden = name !== 'Mail';
        if (name === 'Mail') document.getElementById('hk-mail').dispatchEvent(new Event('preview'));
        history.replaceState(null, '', '#' + name);
    }
    tabs.forEach(b => b.onclick = () => open(b.dataset.tab));
    open(location.hash.slice(1));
    form.addEventListener('invalid', event => {
        const pane = event.target.closest('[data-pane]');
        if (pane && event.target === form.querySelector('input:invalid,select:invalid,textarea:invalid')) open(pane.dataset.pane);
    }, true);
    const defaults = JSON.parse(byId('default-data').textContent);
    const previous = JSON.parse(byId('previous-data').textContent);
    const note = byId('save-note');
    const get = name => form.elements.namedItem(name);
    const linkName = (index,key) => 'options[links][' + index + '][' + key + ']';
    function read() {
        const data = new FormData(form);
        const config = {options:{}};
        for (const key of Object.keys(defaults)) if (key !== 'options') config[key] = data.getAll(key).pop() || '';
        for (const key of Object.keys(defaults.options)) config.options[key] = byId(key)?.value || '';
        config.options.links = Array.from({length:6}, (_, i) => Object.fromEntries(
            ['label','url','icon'].map(k => [k,get(linkName(i,k)).value])
        )).filter(l => l.label || l.url);
        return config;
    }
    function safe(value) {
        if (!value) return '';
        try {
            const url = new URL(value);
            return url.protocol === 'https:' && !url.username && !url.password ? url.href : '';
        } catch { return ''; }
    }
    const stock = '/themes/hurakan/public/assets/logo/hurakan-delta-color.png';
    function preview() {
        const data = read(), o = data.options;
        for (const output of form.querySelectorAll('output')) output.textContent = document.getElementById(output.htmlFor[0]).value;
        window.applyHurakan({...o,layout:data.server_list,logo_url:safe(o.logo_url),console_url:safe(o.console_url)});
        const logo = form.querySelector('.hk-brand-sample img');
        if (logo.getAttribute('src') !== (safe(o.logo_url) || stock)) logo.src = safe(o.logo_url) || stock;
        document.querySelector('link[rel="icon"]').href = safe(o.favicon_url) || stock;
        byId('login-sample').style.backgroundImage = safe(o.login_url) ? 'url("' + safe(o.login_url) + '")' : '';
        const terminal = byId('console-sample');
        byId('card-preview').dataset.graph = o.graphs;
        byId('card-preview').querySelector('svg').toggleAttribute('hidden', data.show_graphs === '0');
        terminal.style.fontSize = o.font_size + 'px';
        terminal.style.fontFamily = {jetbrains:'"JetBrains Mono", Consolas, monospace',fira:'"Fira Code", Consolas, monospace',mono:'monospace'}[o.font_family];
        terminal.querySelector('span').textContent = o.timestamp === '1' ? '12:00:00  ' : '';
        terminal.querySelector('strong').textContent = {linux:'hurakan@wings:~$ ',classic:'container@pterodactyl~ ',hurakan:'[Hurakan Wings Daemon] ',minimal:''}[o.terminal];
        byId('console_url').required = o.console_bg === 'custom';
        const maintenance = form.querySelector('.hk-maintenance-sample');
        byId('message-count').textContent = Array.from(o.message || '').length + ' / 500';
        byId('mode-state').textContent = o.maintenance === '1' ? 'Enabled' : 'Disabled';
        byId('mode-state').dataset.enabled = o.maintenance;
        maintenance.querySelector('p').textContent = o.message || 'We are performing scheduled maintenance. Please check back soon.';
        maintenance.querySelector('time').textContent = o.until ? 'Until ' + o.until.replace('T',' ') : 'No end time';
        for (let i=0;i<6;i++) {
            const url = get(linkName(i,'url')), label = get(linkName(i,'label'));
            url.required = !!label.value;
            label.required = !!url.value;
        }
    }
    function stage(data) {
        if (!data?.options || !Array.isArray(data.options.links) || data.options.links.length > 6) throw Error();
        const updates = new Map();
        function check(field, value) {
            if (typeof value !== 'string' && typeof value !== 'number') throw Error();
            const v = String(value);
            if (field.type === 'url' && v && !safe(v)) throw Error();
            if (field.options && ![...field.options].some(opt => opt.value === v)) throw Error();
            if (field.type === 'range' && (!Number.isInteger(+v) || +v < +field.min || +v > +field.max)) throw Error();
            if (field.type === 'color' && !/^#[a-f\d]{6}$/i.test(v)) throw Error();
            if (field.maxLength > 0 && v.length > field.maxLength) throw Error();
            if (field.type === 'datetime-local' && v && !/^\d{4}-\d\d-\d\dT\d\d:\d\d$/.test(v)) throw Error();
            updates.set(field,v);
        }
        for (const key of Object.keys(defaults)) {
            if (key === 'options' || key === 'registration') continue;
            check(get(key), data[key]);
        }
        if (!['0','1'].includes(String(data.registration))) throw Error();
        for (const key of Object.keys(defaults.options)) if (key !== 'links') check(byId(key),data.options[key]);
        for (let i=0;i<6;i++) {
            const row = data.options.links[i] || {label:'',url:'',icon:'external'};
            for (const key of ['label','url','icon']) check(get(linkName(i,key)),row[key]);
        }
        updates.forEach((value,field) => field.value = value);
        form.querySelector('[type=checkbox][name=registration]').checked = String(data.registration) === '1';
        get('background_url').dispatchEvent(new Event('hurakan:restore'));
        form.dispatchEvent(new Event('change'));
        note.textContent = 'Review before saving. Maintenance ' + (byId('maintenance').value === '1' ? 'ON' : 'OFF') +
            ' · Registration ' + (String(data.registration) === '1' ? 'ON' : 'OFF');
    }
    byId('defaults').onclick = () => stage(defaults);
    byId('previous').onclick = () => stage(previous);
    byId('export').onclick = () => {
        const file = new Blob([JSON.stringify({version:1, settings:read()},null,2)], {type:'application/json'});
        const a = document.createElement('a');
        a.href = URL.createObjectURL(file);
        a.download = 'hurakan-theme.json';
        a.click();
        setTimeout(() => URL.revokeObjectURL(a.href),1000);
    };
    const file = byId('file');
    byId('import').onclick = () => file.click();
    file.onchange = async () => {
        if (!file.files.length) return;
        try {
            if (file.files[0].size > 120000) throw Error();
            const config = JSON.parse(await file.files[0].text());
            if (config.version !== 1) throw Error();
            stage(config.settings);
        } catch { note.textContent = 'Invalid configuration. Choose a Hurakan theme JSON export.'; }
        file.value = '';
    };
    form.addEventListener('change', preview);
    form.addEventListener('input', event => {
        if (event.target.type !== 'url' && event.target.matches('[name^="options["],select')) preview();
    });
    form.addEventListener('reset', () => setTimeout(() => {preview();note.textContent = 'Edits discarded.';},0));
    document.getElementById('hurakan-restore').addEventListener('click', () => {
        for (const name of ['accent','logo_url','favicon_url','login_url','opacity','blur']) byId(name).value = defaults.options[name];
        preview();
    });
    preview();
})();

(() => {
    const form = document.getElementById('hk-mail');
    const fields = form.elements;
    const test = document.getElementById('hk-mail-test');
    const result = document.getElementById('hk-mail-result');
    const remove = document.getElementById('hk-remove');
    const example = document.getElementById('hk-mail-example');
    const frame = document.getElementById('hk-mail-frame');
    const sender = document.getElementById('hk-mail-from');
    const examples = JSON.parse(document.getElementById('hk-mail-examples').textContent);
    function showExample() {
        if (!form.hidden && frame.dataset.template !== example.value) {
            frame.srcdoc = examples[example.value];
            frame.dataset.template = example.value;
        }
    }
    function showSender() {
        sender.textContent = fields.provider.value === 'resend'
            ? fields.namedItem('name').value.trim() + ' <' + fields.address.value.trim() + '>'
            : sender.dataset.default;
    }
    form.addEventListener('preview', showExample);
    example.addEventListener('change', showExample);
    showExample();
    let dirty = false;
    const status = document.getElementById('hk-key-status');
    function sync() {
        showSender();
        const active = fields.provider.value === 'resend';
        const group = document.getElementById('hk-resend-fields');
        group.hidden = !active;
        group.disabled = !active;
        fields.password.disabled = fields.remove_key.checked;
        fields.password.required = remove.hidden && status.dataset.env !== '1';
        status.textContent = !remove.hidden ? 'Key saved. Leave blank to keep it.' :
            status.dataset.env === '1' ? 'Using the server key. Enter a key to override it.' : 'Stored encrypted and excluded from theme exports.';
    }
    sync();
    form.addEventListener('change', sync);
    form.addEventListener('input', event => {
        if (event.target === example) return;
        showSender();
        dirty = true;
        result.textContent = 'Save changes before sending a test.';
        test.disabled = true;
    });
    async function submit(testing) {
        const data = new FormData(form);
        const button = form.querySelector('[type=submit]');
        button.disabled = test.disabled = true;
        result.textContent = testing ? 'Sending…' : 'Saving…';
        try {
            const response = await fetch(testing ? test.dataset.url : form.action, {
                method: 'POST', headers: {Accept: 'application/json', 'X-CSRF-TOKEN': fields._token.value},
                body: testing ? null : data
            });
            if (response.redirected) throw new Error();
            if (testing) {
                if (!response.ok) throw new Error();
                result.textContent = 'Test submitted. Check your inbox.';
            } else {
                const payload = await response.json();
                if (!response.ok) {
                    result.textContent = response.status === 422 ? payload.message : 'Unable to save mail settings.';
                    return;
                }
                fields.password.value = '';
                dirty = false;
                fields.remove_key.checked = false;
                remove.hidden = !payload.key_saved;
                sync();
                result.textContent = payload.message;
            }
        } catch {
            result.textContent = testing ? 'Delivery failed. Check the sender and mail provider.' : 'Unable to save. Refresh and try again.';
        } finally {
            button.disabled = false;
            test.disabled = dirty;
        }
    }
    form.onsubmit = event => { event.preventDefault(); submit(false); };
    test.onclick = () => submit(true);
})();
