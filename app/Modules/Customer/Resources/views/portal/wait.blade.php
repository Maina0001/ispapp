@extends('customer::layouts.portal')

@section('content')
<div class="max-w-md mx-auto p-6 text-center">
    <div class="w-14 h-14 mx-auto mb-5 rounded-full border-4 border-orange-500 border-t-transparent animate-spin" id="spinner"></div>

    <h2 class="text-xl font-bold text-gray-900 mb-2" id="heading">
        Waiting for M-Pesa Payment
    </h2>

    <p class="text-sm text-gray-600 mb-3" id="status-message">
        Check your phone and enter your M-Pesa PIN to complete the payment.
    </p>

    <p class="text-xs text-gray-400 mb-6" id="elapsed-label">
        Checking status... (0s)
    </p>

    <div id="fallback-actions" class="hidden space-y-3">
        <p class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-lg p-3">
            Confirmation is taking longer than usual. If M-Pesa deducted your payment, your internet access may already be active.
        </p>
        <div class="flex items-center justify-center gap-3">
            <button type="button" id="retry-poll-btn"
                    class="px-4 py-2 bg-orange-500 text-white text-sm font-semibold rounded-lg">
                Keep Waiting
            </button>
            <a href="{{ route('portal.plans') }}"
               class="px-4 py-2 bg-gray-100 text-gray-700 text-sm font-semibold rounded-lg">
                Back to Plans
            </a>
        </div>
    </div>
</div>

<script>
(function () {
    const statusUrl = @json(route('portal.status', ['checkoutId' => $checkoutId]));
    const errorUrl  = @json(route('portal.error'));

    const intervalMs      = 2500;
    const maxAttempts     = 30; // 75 seconds to cover ~15s+ M-Pesa callbacks
    const failedStatuses  = ['failed', 'cancelled', 'expired', 'reversed'];

    const spinnerEl       = document.getElementById('spinner');
    const headingEl       = document.getElementById('heading');
    const messageEl       = document.getElementById('status-message');
    const elapsedEl       = document.getElementById('elapsed-label');
    const fallbackEl      = document.getElementById('fallback-actions');
    const retryBtn        = document.getElementById('retry-poll-btn');

    let attempts = 0;
    let stopped  = false;
    let timerId  = null;

    function stopPolling() {
        stopped = true;
        if (timerId) {
            clearTimeout(timerId);
            timerId = null;
        }
    }

    async function poll() {
        if (stopped) {
            return;
        }

        attempts++;
        const secondsElapsed = Math.round((attempts * intervalMs) / 1000);
        elapsedEl.textContent = `Checking status... (${secondsElapsed}s)`;

        try {
            const response = await fetch(statusUrl, {
                method: 'GET',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });

            if (response.ok) {
                const data = await response.json();

                if (data.status === 'completed' && data.redirect_url) {
                    stopPolling();
                    headingEl.textContent = 'Payment Confirmed';
                    messageEl.textContent = 'Activating your internet connection...';
                    elapsedEl.textContent = data.receipt ? `Receipt: ${data.receipt}` : '';
                    window.location.replace(data.redirect_url);
                    return;
                }

                if (failedStatuses.includes(data.status)) {
                    stopPolling();
                    window.location.replace(errorUrl);
                    return;
                }
            }
        } catch (e) {
            // Keep polling through brief captive portal / network transitions
        }

        if (attempts >= maxAttempts) {
            stopPolling();
            spinnerEl.classList.add('hidden');
            headingEl.textContent = 'Still Waiting for Confirmation';
            messageEl.textContent = 'We have not received final confirmation from M-Pesa yet.';
            fallbackEl.classList.remove('hidden');
            return;
        }

        timerId = setTimeout(poll, intervalMs);
    }

    retryBtn.addEventListener('click', function () {
        attempts = 0;
        stopped = false;
        fallbackEl.classList.add('hidden');
        spinnerEl.classList.remove('hidden');
        headingEl.textContent = 'Waiting for M-Pesa Payment';
        messageEl.textContent = 'Still checking for M-Pesa confirmation...';
        poll();
    });

    timerId = setTimeout(poll, 1200);
})();
</script>
@endsection