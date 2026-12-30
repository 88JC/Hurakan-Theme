@php
    $brand = config('app.name');
    $logo = app(\Pterodactyl\Services\HurakanTheme::class)->options()['logo_url'] ?: asset('themes/hurakan/public/assets/logo/hurakan-mark.png');
    [$category, $tone, $summary] = match ($kind ?? '') {
        'AccountCreated' => ['Account setup', '#a7b4ff', 'Set up your account and choose a password.'],
        'SendPasswordReset' => ['Account security', '#b6adff', 'Use the link in this message to reset your password.'],
        'AddedToServer' => ['Server access', '#70e0ca', 'You can now access a server in your panel.'],
        'RemovedFromServer' => ['Server access', '#ffbd85', 'Your server permissions have changed.'],
        'ServerInstalled' => ['Installation complete', '#70e0ca', 'Installation finished. Open the panel to manage your server.'],
        'MailTested' => ['Email delivery', '#70e0ca', 'Your test email has arrived.'],
        default => ['Account security', '#a7b4ff', 'Your one-time sign-in code expires in five minutes.'],
    };
    $details = [];
    $lines = [];
    foreach ($introLines as $line) {
        if (preg_match('/^(Username|Email|Server Name): (.*)$/s', (string) $line, $parts)) {
            $details[$parts[1]] = $parts[2];
        } else {
            $lines[] = $line;
        }
    }
@endphp
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="dark">
<title>{{ $heading }}</title>
<style>
@media only screen and (max-width:520px) {
    .outer { padding:16px 8px!important }
    .content { padding:24px 18px!important }
    .masthead { padding:16px 18px!important }
    .content h1 { font-size:24px!important }
    .digits { font-size:30px!important; letter-spacing:4px!important }
    .action { display:block!important; padding:14px 8px!important }
}
</style>
</head>
<body style="margin:0;background-color:#080a14;color:#eff1fa;font-family:Arial,sans-serif">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;mso-hide:all">{{ $summary }}</div>
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#080a14">
<tr><td class="outer" align="center" style="padding:{{ empty($preview) ? '36px 14px' : '18px 10px' }}">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" bgcolor="#131729" style="table-layout:fixed;max-width:560px;border:1px solid #343c5c;border-radius:16px;text-align:left;font-family:Arial,sans-serif">
<tr>
    <td class="masthead" align="center" bgcolor="#202746" style="text-align:center;padding:20px 32px;border-radius:15px 15px 0 0;border-bottom:1px solid #394368;color:#f4f5ff;font-size:20px;font-weight:700;overflow-wrap:anywhere;background-image:repeating-radial-gradient(ellipse 140px 120px at 91% 160%,transparent 0,transparent 13px,rgba(151,162,255,.22) 14px,transparent 15px),linear-gradient(110deg,#1a2038 22%,#303971 100%)">
        <img width="34" height="34" style="vertical-align:middle;margin-right:4px;border:0;object-fit:contain" alt="" src="{{ $logo }}"><span style="vertical-align:middle">{{ $brand }}</span>
    </td>
</tr>
<tr><td class="content" style="padding:28px 32px 30px;color:#c4cce1;font-size:15px;line-height:1.55;overflow-wrap:anywhere;word-wrap:break-word">
    <div style="color:{{ $tone }};font-size:11px;line-height:16px;font-weight:bold;text-transform:uppercase;letter-spacing:1.5px">{{ $category }}</div>
    <h1 style="font-size:28px;letter-spacing:-.6px;line-height:1.2;color:#f4f6ff;margin:7px 0 14px">{{ $heading }}</h1>
    @if(!empty($greeting))
        <p style="margin:0 0 6px;color:#eef0f8">{{ $greeting }}</p>
    @endif
    @foreach($lines as $line)
        <p style="margin:0 0 6px">{{ $line }}</p>
    @endforeach
    @if($details)
        <div style="margin-top:18px;padding:5px 16px;background:#0d1121;border-left:3px solid {{ $tone }};border-radius:6px">
        @foreach($details as $label => $value)
            <div style="padding:9px 0">
                <div style="color:#a5afca;font-size:12px">{{ $label }}</div>
                <strong style="color:#f0f2ff;font-size:16px">{{ $value }}</strong>
            </div>
        @endforeach
        </div>
    @endif
    @isset($code)
        <div style="background-color:#0d1122;background-image:linear-gradient(110deg,#171f40,#10152d);border:1px solid #434f86;border-radius:12px;padding:18px 4px;text-align:center;margin:20px 0">
            <div class="digits" dir="ltr" style="font:bold 40px/1.2 Consolas,'Courier New',monospace;letter-spacing:8px;color:#e0e5ff">{{ $code }}</div>
            <div style="margin-top:7px;color:#abb8ff;font-size:13px">Expires in <strong>5 minutes</strong></div>
        </div>
    @endisset
    @isset($actionText)
        <div style="margin:22px 0 0">
            <a class="action" @if(empty($preview))href="{{ $actionUrl }}"@endif style="background-color:#93a1ff;border-radius:8px;padding:13px 22px;display:inline-block;color:#080b19;font-weight:700;text-decoration:none;text-align:center">{{ $actionText }} &nbsp;&#8594;</a>
        </div>
    @endisset
    @foreach($outroLines as $line)
        <p style="margin:16px 0 0;color:#b4bdd6;font-size:13px;line-height:1.6">{{ $line }}</p>
    @endforeach
</td></tr>
@isset($actionText)
<tr><td bgcolor="#101425" style="padding:16px 6%;border-top:1px solid #303853;border-radius:0 0 15px 15px;color:#acb7d1;font-size:12px;line-height:1.6">
    If the button doesn't work, copy this link into your browser.<br>
    <a @if(empty($preview))href="{{ $actionUrl }}"@endif style="color:#a9b5ff;word-break:break-all;overflow-wrap:anywhere">{{ $actionUrl }}</a>
</td></tr>
@endisset
</table>
<div style="max-width:560px;font:12px/1.6 Arial,sans-serif;padding:18px 4px 0;color:#98a3c1;overflow-wrap:anywhere">&copy; {{ date('Y') }} {{ $brand }}. All rights reserved.</div>
</td></tr></table>
</body></html>
