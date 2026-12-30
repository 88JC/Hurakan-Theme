{!! config('app.name') !!}

{!! $heading !!}

{!! $greeting ?? '' !!}
@foreach($introLines as $line)
{!! $line !!}
@endforeach
@isset($code)

{{ $code }} (expires in 5 minutes)
@endisset
@isset($actionText)

{!! $actionText !!}
{!! $actionUrl !!}
@endisset

@foreach($outroLines as $line)
{!! $line !!}
@endforeach
