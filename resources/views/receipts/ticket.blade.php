<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $receipt->ticketNo }}</title>
    <style>
        @page { size: {{ $paperWidth }}mm auto; margin: 0; }
        body { margin: 0; }
    </style>
</head>
<body onload="window.focus(); window.print();">
    @include('receipts.body')
</body>
</html>
