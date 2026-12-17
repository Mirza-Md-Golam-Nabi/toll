{{-- Receipt markup shared by the printable page and the panel preview; styles are scoped so they cannot leak into the panel. --}}
<style>
    .receipt, .receipt * { box-sizing: border-box; }
    .receipt {
        width: {{ $paperWidth }}mm; margin: 0; padding: {{ $padding }};
        font-family: 'Courier New', ui-monospace, monospace; font-size: 11px; line-height: normal; color: #000;
    }
    .receipt .center { text-align: center; }
    .receipt .title { font-size: 13px; font-weight: 700; }
    .receipt .bn { font-family: 'Hind Siliguri', 'Nirmala UI', 'Vrinda', sans-serif; font-size: 12px; }
    .receipt .dup { display: inline-block; margin: 2px 0; padding: 1px 6px; background: #000; color: #fff; font-weight: 700; }
    .receipt hr { border: 0; border-top: 1px dashed #000; margin: 4px 0; }
    .receipt .row { display: flex; justify-content: space-between; gap: 6px; }
    .receipt .row span:last-child { text-align: right; font-weight: 700; word-break: break-all; }
    .receipt .amount { font-size: 18px; font-weight: 800; margin: 4px 0; }
    .receipt .small { font-size: 10px; }
</style>
<div class="receipt">
    <div class="center">
        <div class="title">{{ $receipt->title }}</div>
        @if ($showSubtitle)
            <div class="bn">{{ $receipt->subtitle }}</div>
        @endif
        <div>{{ $receipt->header }}</div>
        @if ($receipt->duplicate)
            <div class="dup">DUPLICATE</div>
        @endif
    </div>
    <hr>
    @foreach ($receipt->rows as [$label, $value])
        <div class="row"><span>{{ $label }}:</span><span>{{ $value }}</span></div>
    @endforeach
    <hr>
    <div class="center amount">{{ $receipt->exempt ? 'EXEMPT ' : '' }}{{ $receipt->amount }}</div>
    <div class="center small">{{ $receipt->footer }}</div>
    @if ($receipt->helpline)
        <div class="center small">Helpline: {{ $receipt->helpline }}</div>
    @endif
</div>
