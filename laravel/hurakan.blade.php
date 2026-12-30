@extends('layouts.admin')
@section('title', 'Hurakan Theme')
@section('content-header')
    <h1>Hurakan Theme <small>Customize the panel and manage client access.</small></h1>
    <ol class="breadcrumb"><li><a href="{{ route('admin.index') }}">Admin</a></li><li class="active">Hurakan Theme</li></ol>
@endsection
@section('content')
    @if(session('hurakan_saved'))
        <div class="alert alert-success" role="status">Theme settings saved.</div>
    @endif
    <form id="hurakan-form" class="hk-theme-form" action="{{ route('admin.hurakan.update') }}" method="post">
        @csrf
        @method('PATCH')
        <nav class="hk-theme-tabs" aria-label="Theme sections">
            @foreach(['Appearance','Dashboard','Console','Extensions','Maintenance','Announcements','Mail','Advanced'] as $tab)
                <button type="button" data-tab="{{ $tab }}">{{ $tab }}</button>
            @endforeach
        </nav>
        <div class="hk-preferences">
            <section data-pane="Appearance"><h2>Background &amp; Radius</h2>
            <div class="form-group">
                <label for="background_url">Background Image URL</label>
                <input class="form-control" type="url" id="background_url" name="background_url" maxlength="2048" placeholder="https://example.com/background.webp" value="{{ old('background_url', $background_url) }}">
                <p class="help-block">Use a direct HTTPS image link. Visitors will load the image from that host.</p>
                <button type="button" class="btn btn-primary" id="background-load">Load URL</button>
                <button type="button" class="btn btn-default" id="background-remove">Remove</button>
                <span id="background-status" role="status"></span>
                <figure id="background-preview">
                    <figcaption>Background preview</figcaption>
                    <div><span>Default background</span></div>
                </figure>
            </div>
            <div class="form-group">
                <label for="border_radius">Border Radius <strong id="hk-radius-value"></strong></label>
                <input type="range" id="border_radius" name="border_radius" min="4" max="18" step="1" value="{{ old('border_radius', $border_radius) }}">
            </div>
            </section>
            <section data-pane="Dashboard">
                <h2>Layout &amp; Components</h2>
                <div class="hk-layout-options">
                    @foreach([
                        'wide_rail' => ['Client Navigation', ['Standard width', 'Wide']],
                        'server_list' => ['Server List', ['cards' => 'Cards (stacked)', 'compact' => 'Compact', 'list' => 'List']],
                        'colored_power' => ['Power Buttons', ['Neutral', 'Colored (green / amber / red)']],
                        'show_graphs' => ['Console Graphs', ['Hide graphs', 'Show graphs']],
                    ] as $key => [$label, $choices])
                        <div>
                            <label for="{{ $key }}">{{ $label }}</label>
                            <select class="form-control" name="{{ $key }}" id="{{ $key }}">
                                @foreach($choices as $value => $caption)
                                    <option value="{{ $value }}" @selected((string) old($key, $$key) === (string) $value || ($value === 0 && !old($key, $$key)))>{{ $caption }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endforeach
                </div>
            </section>
            @include('admin.hurakan-options')
            <section class="hk-registration" data-pane="Advanced">
                <h2>Account Registration</h2>
                <input type="hidden" name="registration" value="0">
                <label><input type="checkbox" name="registration" value="1" @checked(old('registration', $registration))> Public registration</label>
                <p class="help-block">Public registration requires working email delivery.</p>
            </section>
            <section class="hk-announcement-options" data-pane="Announcements">
                <h2><svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-megaphone"></use></svg>Global Announcement</h2>
                <div>
                    <label for="alert_enabled">Visibility</label>
                    <select class="form-control" id="alert_enabled" name="alert_enabled">
                        <option value="0">Hidden</option>
                        <option value="1" @selected(old('alert_enabled', $alert_enabled))>Signed-in clients</option>
                    </select>
                </div>
                <div>
                    <label for="alert_type">Announcement type</label>
                    <select class="form-control" id="alert_type" name="alert_type">
                        @foreach($alert_types as $key => $name)
                            <option value="{{ $key }}" @selected(old('alert_type', $alert_type) === $key)>{{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="hk-alert-message">
                    <label for="alert_text">Message</label> <span id="hk-count" class="help-block"></span>
                    <textarea class="form-control" id="alert_text" name="alert_text" rows="3" placeholder="Write a message for signed-in clients…" aria-describedby="hk-count">{{ old('alert_text', $alert_text) }}</textarea>
                </div>
                <div class="hk-alert-schedule">
                    <strong><svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-clock"></use></svg>Schedule <small>{{ config('app.timezone') }}</small></strong>
                    <div class="hk-layout-options">
                        <div>
                            <label for="alert_start">Show from</label>
                            <input class="form-control" type="datetime-local" id="alert_start" name="alert_start" value="{{ old('alert_start', $alert_start) }}">
                        </div>
                        <div>
                            <label for="alert_end">Hide from</label>
                            <input class="form-control" type="datetime-local" id="alert_end" name="alert_end" value="{{ old('alert_end', $alert_end) }}">
                        </div>
                    </div>
                    <p class="help-block">Leave the start blank to show immediately or the end blank to keep showing.</p>
                </div>
            </section>
            <section data-pane="Announcements" class="hk-notice-preview">
                <h2><svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-globe"></use></svg>Banner Preview <span class="hk-notice-state" id="hk-alert-state"></span></h2>
                <div class="hk-banner-stage">
                    <div class="hk-announcement" id="hk-alert-sample">
                        <strong></strong><span></span>
                    </div>
                    <div class="hk-banner-header" aria-hidden="true"><svg><use href="/themes/hurakan/icons.svg#i-servers"></use></svg>{{ config('app.name') }}<svg><use href="/themes/hurakan/icons.svg#i-user"></use></svg></div>
                    <div class="hk-banner-body" aria-hidden="true">
                        <strong>Your Servers</strong>
                        @foreach(['servers','database'] as $icon)
                            <div><svg><use href="/themes/hurakan/icons.svg#i-{{ $icon }}"></use></svg><i></i><i></i></div>
                        @endforeach
                    </div>
                </div>
                <p class="help-block" id="hk-maintenance-note" hidden>A maintenance announcement does not restrict panel access.</p>
                <p class="help-block">Clients see the banner when they load the panel during the selected period.</p>
            </section>
        </div>
        <div class="hk-theme-actions">
            <p class="help-block" id="hk-save-note" role="status">Changes apply to everyone after saving and reloading the panel.</p>
            <button type="submit" class="btn btn-primary">Save theme</button>
            <button type="reset" class="btn btn-default">Undo edits</button>
            <button type="button" id="hurakan-restore" class="btn btn-default">Restore appearance</button>
        </div>
    </form>
    @include('hurakan.mail-settings')
    <script src="{{ asset('themes/hurakan/src/js/preferences.js') }}?v=5" defer></script>
    <script>
        (() => {
            const form = document.getElementById('hurakan-form');
            const option = key => form.elements.namedItem(key);
            const message = form.elements.alert_text;
            const type = option('alert_type');
            const sample = document.getElementById('hk-alert-sample');
            const start = option('alert_start');
            const end = option('alert_end');
            const sync = () => {
                message.required = option('alert_enabled').value === '1';
                const length = Array.from(message.value.trim()).length;
                message.setCustomValidity(length > 280 ? 'Use at most 280 characters.' :
                    message.required && !length ? 'Enter a message before publishing.' : '');
                document.getElementById('hk-count').textContent = length + ' / 280';
                end.setCustomValidity(start.value && end.value && end.value <= start.value ? 'Choose an end after the start.' : '');
                sample.dataset.type = type.value;
                sample.querySelector('strong').textContent = type.selectedOptions[0].textContent;
                sample.querySelector('span').textContent = message.value.trim() || 'Your message will appear here.';
                const state = document.getElementById('hk-alert-state');
                state.textContent = option('alert_enabled').selectedOptions[0].textContent;
                state.dataset.enabled = option('alert_enabled').value;
                document.getElementById('hk-maintenance-note').hidden = type.value !== 'maintenance';
                const radius = form.elements.border_radius;
                document.getElementById('hk-radius-value').textContent = radius.value + 'px';
                if (radius.validity.valid) document.documentElement.style.setProperty('--hk-radius', radius.valueAsNumber + 'px');
            };
            form.addEventListener('input', sync);
            form.addEventListener('change', sync);
            form.addEventListener('reset', () => setTimeout(sync, 0));
            sync();
            document.getElementById('hurakan-restore').addEventListener('click', () => {
                form.elements.border_radius.value = 10;
                form.elements.server_list.value = 'cards';
                option('wide_rail').value = '0';
                option('colored_power').value = '1';
                option('show_graphs').value = '1';
                sync();
            });
        })();
    </script>
@endsection
