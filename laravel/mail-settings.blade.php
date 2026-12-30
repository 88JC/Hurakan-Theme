<form id="hk-mail" class="hk-preferences" hidden method="post" action="{{ route('admin.hurakan.mail') }}">
    @csrf
    <section>
        <h2>Email delivery</h2>
        <div class="form-group">
            <label for="hk-provider">Mail provider</label>
            <select class="form-control" id="hk-provider" name="provider">
                <option value="default" @selected($mailProvider === 'default')>Panel default ({{ config('mail.hurakan_default', config('mail.default')) }})</option>
                <option value="resend" @selected($mailProvider === 'resend')>Resend API</option>
            </select>
        </div>
        <fieldset id="hk-resend-fields">
            <div class="form-group">
                <label for="hk-key">Resend API key</label>
                <input id="hk-key" class="form-control" type="password" name="password" autocomplete="new-password" maxlength="512" placeholder="re_…">
                <p class="help-block" id="hk-key-status" data-env="{{ (int) config('mail.hurakan_env_key') }}"></p>
            </div>
            <div class="form-group">
                <label for="hk-sender">Sender name</label>
                <input id="hk-sender" class="form-control" name="name" required maxlength="100" value="{{ $mailName }}">
            </div>
            <label for="hk-from">Sender email</label>
            <input id="hk-from" class="form-control" name="address" type="email" required maxlength="254" value="{{ $mailAddress }}">
            <p class="help-block">Use an address on a domain verified in Resend.</p>
        </fieldset>
        <label id="hk-remove" @if(!$mailKeySaved) hidden @endif>
            <input type="checkbox" name="remove_key" value="1"> Remove saved API key
        </label>
    </section>
    <section>
        <h2>Sign-in verification</h2>
        <label for="hk-otp">Email verification codes</label>
        <select class="form-control" name="otp" id="hk-otp">
            <option value="0" @selected(!config('mail.hurakan_otp'))>Off</option>
            <option value="1" @selected(config('mail.hurakan_otp'))>On for accounts without an authenticator</option>
        </select>
        <p class="help-block">Includes administrators. Save and test mail delivery before enabling codes. Authenticator users keep their current sign-in method.</p>
        <hr>
        <h2>Test delivery</h2>
        <p>Send a test message to {{ auth()->user()->email }} using the saved settings.</p>
        <button type="button" class="btn btn-default" id="hk-mail-test" data-url="{{ route('admin.settings.mail.test') }}">Send test email</button>
    </section>
    <div class="hk-mail-actions">
        <button class="btn btn-primary" type="submit">Save mail settings</button>
        <span role="status" id="hk-mail-result"></span>
    </div>
    <section class="hk-mail-preview">
        <h2>Email preview</h2>
        <label for="hk-mail-example">Email template</label>
        <select id="hk-mail-example" class="form-control">
            @foreach(array_keys($mailPreviews) as $label)
                <option>{{ $label }}</option>
            @endforeach
        </select>
        <p class="help-block">From <strong id="hk-mail-from" data-default="{{ config('mail.hurakan_from.name', config('mail.from.name')) }} &lt;{{ config('mail.hurakan_from.address', config('mail.from.address')) }}&gt;"></strong></p>
        <iframe title="Email preview" sandbox="" id="hk-mail-frame"></iframe>
        <p class="help-block">Sample data only. Links are disabled and no email is sent.</p>
        <script type="application/json" id="hk-mail-examples">@json($mailPreviews)</script>
    </section>
</form>
