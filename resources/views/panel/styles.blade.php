@foreach ($sheets as $sheet)
    @if ($sheet['type'] === 'href')
        <link rel="stylesheet" href="{{ $sheet['value'] }}" data-feedback-styles>
    @else
        @vite($sheet['value'])
    @endif
@endforeach
