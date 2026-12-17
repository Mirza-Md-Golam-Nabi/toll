{{-- Same markup as html() in public/mobile/receipt-core.js; both are styled by receipt.css. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $ticketNo }}</title>
    <style>
        @page { size: {{ $paper->width }}mm auto; margin: 0; }
        body { margin: 0; }
        {!! file_get_contents(public_path('mobile/receipt.css')) !!}
    </style>
</head>
<body @if ($autoPrint) onload="window.focus(); window.print();" @endif>
    <div class="receipt" style="{{ $paper->style() }}">
        @foreach ($lines as $line)
            <div @class([
                'receipt__line',
                'is-center' => $line['center'],
                'is-bold' => $line['bold'],
                'is-reverse' => $line['reverse'],
            ]) style="--w: {{ $line['width'] }}; --h: {{ $line['height'] }}"><span>{{ $line['text'] }}</span></div>
        @endforeach
    </div>
</body>
</html>
