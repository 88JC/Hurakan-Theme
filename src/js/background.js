// Shared by the static preview and the installed Panel.
(() => {
    const root = document.documentElement;
    const input = document.getElementById('background_url');
    const status = document.getElementById('background-status');
    let request = 0;

    function valid(value) {
        try {
            const url = new URL(value);
            return value.length <= 2048 && /^https:\/\//i.test(value) && !url.username && !url.password;
        } catch { return false; }
    }

    function preview(value, image = new Image()) {
        const frame = document.querySelector('#background-preview > div');
        if (!frame) return;
        const fallback = text => {
            const label = document.createElement('span');
            label.textContent = text;
            frame.replaceChildren(label);
        };
        if (!value) return fallback('Default background');
        image.alt = 'Selected panel background';
        image.onerror = () => {
            if (frame.contains(image)) fallback('Image unavailable');
        };
        frame.replaceChildren(image);
        if (!image.src) image.src = value;
    }

    function apply(value, image) {
        preview(value, image);
        root.classList.toggle('hk-wallpaper', !!value);
        if (value) root.style.setProperty('--hk-wallpaper', 'url("' + new URL(value).href + '")');
        else root.style.removeProperty('--hk-wallpaper');
    }

    function setup(initial, canEdit, onChange) {
        const saved = valid(initial) ? initial : '';
        apply(saved);
        if (!input) return;
        let loaded = saved;
        input.value = saved;
        input.oninput = () => {
            request++;
            status.textContent = '';
            input.setCustomValidity(input.value && input.value !== loaded ? 'Click Load URL before saving.' : '');
        };
        function reset(value, image) {
            loaded = value;
            input.value = value;
            input.oninput();
            apply(valid(value) ? value : '', image);
        }
        function commit(value, image) {
            reset(value, image);
            onChange(value);
            status.textContent = value ? 'Image loaded.' : 'Default background restored.';
        }
        document.getElementById('background-remove').onclick = () => {
            if (canEdit()) commit('');
        };
        document.getElementById('background-load').onclick = async () => {
            if (!canEdit()) return;
            const id = ++request;
            const value = input.value.trim();
            if (!valid(value)) {
                status.textContent = 'Enter a direct HTTPS image URL.';
                return;
            }
            status.textContent = 'Loading image...';
            const image = new Image();
            image.src = value;
            try {
                await image.decode();
            } catch {
                if (id === request) {
                    status.textContent = 'Unable to load image. Check the URL or try another image.';
                    input.setCustomValidity(status.textContent);
                }
                return;
            }
            if (id === request && canEdit()) commit(value, image);
        };
        return reset;
    }

    window.setupHurakanBackground = setup;
    const meta = document.querySelector('meta[name="hurakan-background"]');
    if (meta) {
        const reset = setup(meta.content, () => true, () => {});
        if (input) {
            input.addEventListener('hurakan:restore', () => reset(input.value));
            input.value = input.defaultValue;
            input.oninput();
            input.form.addEventListener('reset', () => reset(meta.content));
            document.getElementById('hurakan-restore').addEventListener('click', () => reset(''));
        }
    }
})();

if (document.body.classList.contains('skin-blue')) {
    const fallback = image => {
        if (!(image instanceof HTMLImageElement) || !image.matches('.user-image, .img-circle, .img-rounded') ||
            !image.src.startsWith('https://www.gravatar.com/avatar/')) return;
        image.src = '/themes/hurakan/public/assets/logo/avatar.svg';
    };
    document.addEventListener('error', event => fallback(event.target), true);
    document.querySelectorAll('img').forEach(image => {
        if (image.complete && !image.naturalWidth) fallback(image);
    });
}
