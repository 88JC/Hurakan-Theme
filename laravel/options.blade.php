@php
    $switch = ['Off', 'On'];
    $groups = [
        'Appearance' => ['Branding & Glass', [
            'logo_url'=>['Logo URL','url'], 'favicon_url'=>['Favicon URL','url'],
            'login_url'=>['Login background URL','url'], 'accent'=>['Accent color','color'],
            'opacity'=>['Background darkness (%)','range',0,100], 'blur'=>['Glass blur (px)','range',0,24],
        ]],
        'Dashboard' => ['Navigation & Resources', [
            'sidebar'=>['Default sidebar',['auto'=>'Automatic','compact'=>'Collapsed','expanded'=>'Expanded']],
            'indicator'=>['Status indicator',['border'=>'Border','dot'=>'Dot','badge'=>'Badge']],
            'graphs'=>['Resource graphs',['area'=>'Area','line'=>'Line','bar'=>'Bar']],
            'quick_actions'=>['Quick actions',$switch],
        ]],
        'Console'=>['Terminal', [
            'terminal'=>['Prompt style',['linux'=>'Linux','hurakan'=>'Hurakan','classic'=>'Classic','minimal'=>'Minimal']],
            'font_size'=>['Font size (px)','range',12,18],
            'font_family'=>['Font family',['jetbrains'=>'JetBrains Mono','fira'=>'Fira Code','mono'=>'Monospace']],
            'timestamp'=>['Status timestamps',$switch], 'animation'=>['Terminal animation',$switch],
            'console_bg'=>['Console background',['default'=>'Hurakan horizon','solid'=>'Solid','custom'=>'Custom URL']],
            'console_url'=>['Console image URL','url'],
        ]],
        'Maintenance'=>['Panel Maintenance', [
            'maintenance'=>['Maintenance mode',$switch], 'until'=>['End time (optional) · '.config('app.timezone'),'datetime-local'],
            'message'=>['Maintenance message','textarea'],
        ]],
        'Advanced'=>['Preferences', [
            'notifications'=>['Notification center',$switch], 'performance'=>['Performance mode',$switch],
        ]],
    ];
@endphp
@foreach($groups as $tab => [$title,$fields])
<section data-pane="{{ $tab }}">
    <h2>@if($tab === 'Maintenance')<svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-wrench"></use></svg>@endif{{ $title }}</h2>
    <div class="hk-layout-options">
        @foreach($fields as $key => $field)
            @php($value = old("options.$key", $options[$key]))
            <div class="{{ in_array($field[1], ['url','textarea'], true) ? 'hk-span' : '' }}">
                <label for="hk-{{ $key }}">{{ $key === 'until' ? 'End time · '.config('app.timezone') : $field[0] }}</label>
                @if($key === 'message')<span class="hk-message-count" id="hk-message-count"></span>@endif
                @if(is_array($field[1]))
                    <select class="form-control" name="options[{{ $key }}]" id="hk-{{ $key }}">
                        @foreach($field[1] as $id => $name)
                            <option value="{{ $id }}" @selected((string)$value === (string)$id)>{{ $name }}</option>
                        @endforeach
                    </select>
                @elseif($field[1] === 'textarea')
                    <textarea class="form-control" id="hk-{{ $key }}" name="options[{{ $key }}]" maxlength="500" rows="4" placeholder="Tell users what is changing and when to check back.">{{ $value }}</textarea>
                @else
                    @if($field[1] === 'range')<output for="hk-{{ $key }}">{{ $value }}</output>@endif
                    <input id="hk-{{ $key }}" name="options[{{ $key }}]" type="{{ $field[1] }}" value="{{ $value }}"
                        class="{{ $field[1] === 'range' ? '' : 'form-control' }}"
                        @if($field[1] === 'range') min="{{ $field[2] }}" max="{{ $field[3] }}" @endif
                        @if($field[1] === 'url') placeholder="https://example.com/image.webp" maxlength="2048" pattern="https://.+" @endif>
                @endif
            </div>
        @endforeach
    </div>
    @if($tab === 'Maintenance')
        <p class="help-block">Leave the end time blank to keep maintenance on until you turn it off.</p>
        <div class="hk-access-note">
            <svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-shield"></use></svg>
            <div><strong>Access during maintenance</strong><p>Only root administrators can access the panel and Client API. Running servers stay online.</p></div>
        </div>
    @elseif($tab === 'Appearance')
        <p class="help-block">Use direct HTTPS links. Leave URLs empty to keep the built-in assets.</p>
        <div class="hk-brand-sample"><img alt=""><strong>{{ config('app.name') }}</strong><span>Preview</span></div>
        <div id="hk-login-sample" class="hk-image-sample"><span>Sign in</span></div>
    @elseif($tab === 'Console')
        <p class="help-block">JetBrains Mono and Fira Code are served by this panel. Performance mode disables animation.</p>
    @elseif($tab === 'Dashboard')
        <div class="hk-card-preview" id="hk-card-preview">
            <div><span></span> Example server <small>Running</small><b>•••</b></div>
            <svg viewBox="0 0 240 48" role="img" aria-label="Sample usage graph">
                <path d="M0 40 L24 31 48 34 72 18 96 24 120 11 144 17 168 14 192 26 216 12 240 4"/>
                <polygon points="0,40 24,31 48,34 72,18 96,24 120,11 144,17 168,14 192,26 216,12 240,4 240,48 0,48"/>
                <path d="M12 48V40 M36 48V31 M60 48V34 M84 48V18 M108 48V24 M132 48V11 M156 48V17 M180 48V14 M204 48V26 M228 48V12"/>
            </svg>
        </div>
        <p class="help-block">Sample status and graph style. The sidebar default applies when you open the dashboard.</p>
    @elseif($tab === 'Advanced')
        <p class="help-block">Notifications include recent announcements and backup results. Read status stays in this browser. Performance mode removes blur, decorative graphics and motion.</p>
    @endif
</section>
@endforeach
<section data-pane="Console" class="hk-console-preview">
    <h2>Live Console Preview</h2>
    <div id="hk-console-sample"><span></span><strong></strong>Server marked as <b>running</b>.</div>
</section>
<section data-pane="Maintenance" class="hk-notice-preview">
    <h2><svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-globe"></use></svg>Maintenance Preview <span class="hk-notice-state" id="hk-mode-state"></span></h2>
    <div class="hk-maintenance-sample">
        <svg aria-hidden="true"><use href="/themes/hurakan/icons.svg#i-wrench"></use></svg>
        <strong>Under maintenance</strong><p></p><time></time>
    </div>
</section>
<section data-pane="Extensions" class="hk-span">
    <h2>Custom Links</h2>
    <p class="help-block">Add up to six HTTPS links to the client sidebar. Clear the label and URL to remove a link.</p>
    @for($i=0; $i<6; $i++)
        @php($link = old("options.links.$i", $options['links'][$i] ?? []))
        <div class="hk-link-row">
            <label>Label {{ $i+1 }}<input class="form-control" name="options[links][{{ $i }}][label]" maxlength="40" value="{{ $link['label'] ?? '' }}"></label>
            <label>URL<input type="url" class="form-control" name="options[links][{{ $i }}][url]" maxlength="2048" placeholder="https://" pattern="https://.+" value="{{ $link['url'] ?? '' }}"></label>
            <label>Icon<select class="form-control" name="options[links][{{ $i }}][icon]">
                @foreach(['external','chat','heart','book','activity','globe','servers','branch'] as $icon)
                    <option @selected(($link['icon'] ?? '') === $icon) value="{{ $icon }}">{{ ucfirst($icon) }}</option>
                @endforeach
            </select></label>
        </div>
    @endfor
</section>
<section data-pane="Advanced">
    <h2>Theme Configuration</h2>
    <p class="help-block">Import or restore to review settings before saving. Check maintenance and registration before applying. Each save keeps one previous configuration.</p>
    <div class="hk-transfer">
        <button type="button" class="btn btn-default" id="hk-export">Export JSON</button>
        <button type="button" class="btn btn-default" id="hk-import">Import JSON</button>
        <input type="file" hidden id="hk-file" accept=".json,application/json">
        <button type="button" class="btn btn-default" id="hk-previous" @disabled(!$previous)>Restore previous</button>
        <button type="button" class="btn btn-default" id="hk-defaults">Restore defaults</button>
    </div>
    <script type="application/json" id="hk-previous-data">@json($previous)</script>
    <script type="application/json" id="hk-default-data">@json(\Pterodactyl\Services\HurakanTheme::BASE + ['options' => \Pterodactyl\Services\HurakanTheme::DEFAULTS])</script>
</section>
