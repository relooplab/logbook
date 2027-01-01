@if (filled($title))
{{ $title }}

@endif
@foreach ($items as $label => $value)
@continue($value === null || $value === '' || $value === [])
{{ $label }}: @if (is_array($value)){{ implode(', ', $value) }}@elseif ($value instanceof \Illuminate\Support\HtmlString){{ trim(strip_tags($value->toHtml())) }}@else{{ $value }}@endif

@endforeach
