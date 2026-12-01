<!DOCTYPE html>
<html>
<head>
    <title>Voucher {{ $voucher->code }}</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: 'Courier New', monospace; padding: 20px; margin: 0; }
        .voucher {
            border: 2px dashed #333;
            padding: 20px;
            max-width: 340px;
            margin: 0 auto;
            text-align: center;
            page-break-inside: avoid;
        }
        .brand { font-size: 14px; text-transform: uppercase; letter-spacing: 2px; margin-bottom: 8px; }
        .plan { font-size: 18px; font-weight: bold; margin: 4px 0; }
        .price { font-size: 22px; font-weight: bold; margin: 12px 0; }
        .code {
            font-size: 28px; font-weight: bold; letter-spacing: 3px;
            border: 1px solid #000; padding: 12px 8px; margin: 16px 0;
            background: #f5f5f5;
        }
        .instructions { font-size: 11px; color: #555; margin-top: 12px; text-align: left; }
        .batch { font-size: 10px; color: #888; margin-top: 8px; }
        @media print { body { padding: 0; } .voucher { margin: 8px; } }
    </style>
</head>
<body onload="window.print()">
    <div class="voucher">
        <div class="brand">Kariuki Highspeed</div>
        <div class="plan">{{ $voucher->plan->name }}</div>
        <div class="price">Ksh {{ number_format($voucher->price) }}</div>
        <div class="code">{{ $voucher->code }}</div>
        <div class="instructions">
            <strong>How to use:</strong><br>
            1. Connect to the hotspot WiFi<br>
            2. Open any browser<br>
            3. Tap <em>Use Voucher</em><br>
            4. Enter the code above
        </div>
        @if ($voucher->expires_at)
            <div class="batch">Valid until {{ $voucher->expires_at->format('d M Y') }}</div>
        @endif
        @if ($voucher->batch_reference)
            <div class="batch">Batch: {{ $voucher->batch_reference }}</div>
        @endif
    </div>
</body>
</html>