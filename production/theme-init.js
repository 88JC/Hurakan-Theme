(() => {
    const root = document.documentElement;
    const prefs = JSON.parse(document.getElementById('hk-options').textContent);
    const image = url => {
        try {
            return url && /^https:\/\//i.test(url) ? 'url("' + new URL(url).href + '")' : 'none';
        } catch { return 'none'; }
    };
    function apply(o) {
        const rgb = o.accent.slice(1).match(/../g).map(pair => parseInt(pair, 16));
        const set = (key, value) => root.style.setProperty('--hk-' + key, value);
        set('accent', o.accent);
        set('accent-rgb', rgb.join(','));
        const light = rgb.reduce((total, n, i) => total + [0.2126,0.7152,0.0722][i] * (n / 255) ** 2.2, 0);
        set('on-accent', light > .18 ? '#080a14' : '#fff');
        set('accent-text', o.accent === '#7b8cff' ? '#9ba8ff' : 'color-mix(in srgb, var(--hk-accent) 60%, white)');
        set('accent-hover', 'color-mix(in srgb, var(--hk-accent) 80%, white)');
        set('darkness', Number(o.opacity) / 100);
        set('blur', Number(o.blur) + 'px');
        set('custom-logo', image(o.logo_url));
        set('console-image', image(o.console_url));
        root.classList.toggle('hk-branded', !!o.logo_url);
        root.classList.toggle('hk-lite', o.performance === '1');
        root.classList.toggle('hk-motion', o.animation === '1');
        Object.assign(root.dataset, {layout:o.layout, indicator:o.indicator, console:o.console_bg, quick:o.quick_actions});
    }
    window.applyHurakan = apply;
    apply(prefs);
    const wall = document.querySelector('meta[name="hurakan-background"]')?.content;
    if (wall && wall.length <= 2048 && /^https:\/\/[^/@?#]+(?:[/?#]|$)/i.test(wall) && image(wall) !== 'none') {
        root.style.setProperty('--hk-wallpaper', image(wall));
        root.classList.add('hk-wallpaper');
    }
})();
