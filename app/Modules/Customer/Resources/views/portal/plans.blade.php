@extends('customer::layouts.portal')

@section('content')
<style>
    .modal { display: none; position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.7); z-index: 1000; align-items: center; justify-content: center; }
    .modal.open { display: flex; }
    .modal-content { background: white; padding: 25px; border-radius: 10px; width: 90%; max-width: 350px; text-align: center; color: black; }
    .input-field { width: 100%; padding: 10px; margin: 15px 0; border: 1px solid #ccc; border-radius: 5px; box-sizing: border-box; font-size: 16px; }
    .plan-row { display: flex; align-items: center; justify-content: space-between; padding: 15px; margin-bottom: 10px; background: white; border-radius: 8px; box-shadow: 0 1px 3px rgba(0,0,0,0.1); }
    .plan-info h4 { margin: 0; }
    .plan-info small { color: #666; }
    .buy-btn { padding: 8px 20px; background: #f97316; color: white; border: none; border-radius: 6px; font-weight: bold; cursor: pointer; }
    .buy-btn:disabled { opacity: 0.5; cursor: not-allowed; }
    .err { color: #c00; font-size: 13px; margin-top: 8px; min-height: 18px; }
</style>

<div id="plans-container">
    @forelse ($plans as $plan)
        <div class="plan-row">
            <div class="plan-info">
                <h4>Sh{{ number_format($plan->price, 0) }} = {{ $plan->name }}</h4>
                @if (! empty($plan->duration_minutes))
                    <small>{{ $plan->duration_minutes }} minutes</small>
                @endif
            </div>
            <button class="buy-btn"
                    onclick="openPaymentModal({{ $plan->id }}, {{ $plan->price }})">
                BUY
            </button>
        </div>
    @empty
        <p style="text-align:center; padding:20px;">No plans available right now.</p>
    @endforelse
</div>

<div id="phoneModal" class="modal">
    <div class="modal-content">
        <h3>Enter M-Pesa Number</h3>
        <input type="tel" id="mpesaPhone" class="input-field" placeholder="e.g. 0712345678" inputmode="numeric">
        <button id="submitBtn" class="buy-btn" style="width:100%;" onclick="submitPayment()">PAY NOW</button>
        <button onclick="closeModal()" style="margin-top:15px; background:none; border:none; color:gray; cursor:pointer;">Cancel</button>
        <div id="err" class="err"></div>
    </div>
</div>

<script>
(function () {
    // MAC comes from one of three places: the controller's $mac variable,
    // the session (set by rememberClient on first visit), or the ?mac=
    // query param that MikroTik passes in the redirect.
    const MAC      = @json($mac ?? session('portal.mac') ?? request('mac') ?? '');
    const CSRF     = '{{ csrf_token() }}';
    const CHECKOUT = '{{ route('portal.checkout') }}';

    window.activePlanId = null;

    window.openPaymentModal = function (id, price) {
        window.activePlanId = id;
        document.getElementById('phoneModal').classList.add('open');
        document.getElementById('err').textContent = '';
        setTimeout(() => document.getElementById('mpesaPhone').focus(), 100);
    };

    window.closeModal = function () {
        document.getElementById('phoneModal').classList.remove('open');
    };

    window.submitPayment = async function () {
        const input = document.getElementById('mpesaPhone');
        const btn   = document.getElementById('submitBtn');
        const err   = document.getElementById('err');

        // Normalize phone → 254XXXXXXXXX
        let phone = (input.value || '').replace(/\D/g, '');
        if (phone.startsWith('0')) {
            phone = '254' + phone.substring(1);
        } else if (phone.startsWith('7') || phone.startsWith('1')) {
            phone = '254' + phone;
        }

        if (!/^254\d{9}$/.test(phone)) {
            err.textContent = 'Enter a valid M-Pesa number (e.g. 0712345678 or 254712345678).';
            return;
        }

        if (!MAC) {
            err.textContent = 'Could not read your device MAC. Reconnect to WiFi and refresh.';
            return;
        }

        btn.disabled = true;
        btn.innerText = 'Processing...';
        err.textContent = '';

        try {
            const res = await fetch(CHECKOUT, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept':       'application/json',
                    'X-CSRF-TOKEN': CSRF,
                },
                body: JSON.stringify({
                    plan_id: window.activePlanId,
                    phone:   phone,
                    mac:     MAC,
                }),
            });

            const data = await res.json();

            if (data.success && data.wait_url) {
                window.location.href = data.wait_url;
                return;
            }

            err.textContent = data.message || 'Payment initiation failed.';

        } catch (e) {
            err.textContent = 'Connection error. Please try again.';
        }

        btn.disabled = false;
        btn.innerText = 'PAY NOW';
    };

    // Close the modal when the user clicks the dark backdrop
    document.getElementById('phoneModal').addEventListener('click', function (e) {
        if (e.target === this) window.closeModal();
    });
})();
</script>
@endsection