<!DOCTYPE html>
<html>
<head>
    <title>Vouchers — {{ $batchRef ?? 'All unused' }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Courier New', monospace; padding: 10px; margin: 0; }
        .header { text-align: center; margin-bottom: 16px; }
        .grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; }
        .voucher {
            border: 1px dashed #333; padding: 12px; text-align: center;
            page-break-inside: avoid;
        }
        .plan { font-size: 14px; font-weight: bold; margin-bottom: 4px; }
        .price { font-size: 16px; margin: 4px 0; }
        .code {
            font-size: 18px; font-weight: bold; letter-spacing: 2px;
            border: 1px solid #000; padding: 8px 4px; margin: 8px 0;
            background: #f5f5f5;
        }
        .meta { font-size: 9px; color: #666; }
    </style>
</head>
<body onload="window.print()">
    <div class="header">
        <h2>Vouchers — {{ $batchRef ?? 'All unused' }}</h2>
        <p>{{ $vouchers->count() }} vouchers · Printed {{ now()->format('d M Y H:i') }}</p>
    </div>
    <div class="grid">
        @forelse ($vouchers as $voucher)
            <div class="voucher">
                <div class="plan">{{ $voucher->plan->name }}</div>
                <div class="price">Ksh {{ number_format($voucher->price) }}</div>
                <div class="code">{{ $voucher->code }}</div>
                @if ($voucher->expires_at)
                    <div class="meta">Exp: {{ $voucher->expires_at->format('d/m/Y') }}</div>
                @endif
                @if ($voucher->batch_reference)
                    <div class="meta">{{ $voucher->batch_reference }}</div>
                @endif
            </div>
        @empty
            <p>No unused vouchers to print.</p>
        @endforelse
    </div>
</body>
</html>