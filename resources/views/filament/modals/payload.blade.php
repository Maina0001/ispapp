@php
    // The controller passes $payload = $record->raw_payload.
    // It might be:
    //   - null (no callback yet)
    //   - an array (already cast to array by the model's $casts)
    //   - a JSON string (unlikely with the cast, but defensively handle it)
    if (isset($payload) && is_string($payload)) {
        $decoded = json_decode($payload, true);
        $payload = is_array($decoded) ? $decoded : null;
    }

    $isArray = is_array($payload ?? null);
    $isEmpty = ! $isArray || empty($payload);

    // Extract some high-signal fields so the admin sees them at a glance
    $resultCode = $isArray ? data_get($payload, 'Body.stkCallback.ResultCode') : null;
    $resultDesc = $isArray ? data_get($payload, 'Body.stkCallback.ResultDesc') : null;
    $receipt    = $isArray ? data_get($payload, 'Body.stkCallback.CallbackMetadata.Item.1.Value') : null;
    // Note: Item order varies; better to scan for MpesaReceiptNumber
    if ($isArray) {
        $items = data_get($payload, 'Body.stkCallback.CallbackMetadata.Item', []);
        foreach ($items as $item) {
            if (($item['Name'] ?? null) === 'MpesaReceiptNumber') {
                $receipt = $item['Value'] ?? null;
                break;
            }
        }
    }

    $json = $isArray
        ? json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
        : null;
@endphp

<div class="p-4 space-y-4">
    @if ($isEmpty)
        <div class="text-center py-8">
            <p class="text-gray-500 dark:text-gray-400">
                No callback payload received yet.
            </p>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-2">
                The Safaricom callback hasn't arrived for this transaction.
            </p>
        </div>
    @else
        {{-- Summary strip --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
            <div class="bg-gray-50 dark:bg-gray-800 rounded-lg p-3">
                <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wider">Result code</div>
                <div class="mt-1 font-mono text-lg font-bold
                    {{ (int) $resultCode === 0 ? 'text-green-600 dark:text-green-400' : 'text-red-600 dark:text-red-400' }}">
                    {{ $resultCode ?? '—' }}
                </div>
            </div>

            <div class="bg-gray-50 dark:bg-gray-800 rounded-lg p-3">
                <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wider">Receipt</div>
                <div class="mt-1 font-mono text-sm font-bold truncate">
                    {{ $receipt ?? '—' }}
                </div>
            </div>

            <div class="bg-gray-50 dark:bg-gray-800 rounded-lg p-3">
                <div class="text-xs text-gray-500 dark:text-gray-400 uppercase tracking-wider">Description</div>
                <div class="mt-1 text-sm truncate" title="{{ $resultDesc }}">
                    {{ $resultDesc ?? '—' }}
                </div>
            </div>
        </div>

        {{-- Copy button --}}
        <div class="flex justify-end">
            <button
                type="button"
                onclick="navigator.clipboard.writeText(this.nextElementSibling.textContent); this.textContent = 'Copied!'; setTimeout(() => this.textContent = 'Copy JSON', 1500);"
                class="text-xs px-3 py-1 rounded bg-gray-100 hover:bg-gray-200 dark:bg-gray-800 dark:hover:bg-gray-700 text-gray-700 dark:text-gray-300">
                Copy JSON
            </button>
        </div>

        {{-- Full JSON --}}
        <pre class="text-xs bg-gray-100 dark:bg-gray-800 text-gray-900 dark:text-gray-100 p-3 rounded overflow-auto max-h-[60vh] whitespace-pre-wrap break-words font-mono">{{ $json }}</pre>
    @endif
</div>