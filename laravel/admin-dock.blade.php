<nav class="hk-admin-dock" aria-label="Admin navigation">
    <a href="{{ route('admin.index') }}" @if(request()->routeIs('admin.index')) aria-current="page" @endif>
        <svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-home"></use></svg>Overview
    </a>
    <a href="{{ route('admin.servers') }}" @if(request()->routeIs('admin.servers*')) aria-current="page" @endif>
        <svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-servers"></use></svg>Servers
    </a>
    <button type="button" aria-expanded="false" aria-controls="hk-admin-navigation">
        <svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-menu"></use></svg>Menu
    </button>
</nav>
<button class="hk-admin-shade" type="button" aria-label="Close menu" tabindex="-1"></button>
