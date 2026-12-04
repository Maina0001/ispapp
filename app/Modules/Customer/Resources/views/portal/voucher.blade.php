@extends('customer::layouts.portal')

@section('content')
<div class="p-6">
    <a href="{{ route('portal.plans') }}" class="text-orange-600 font-bold mb-6 inline-block">
        <i class="fas fa-arrow-left"></i> Back to Plans
    </a>

    <div class="bg-white rounded-2xl p-6 shadow-sm border">
        <h2 class="text-2xl font-black mb-2">Voucher Login</h2>
        <p class="text-gray-500 text-sm mb-6">Enter the code from your printed voucher or SMS.</p>

        <form id="voucher-form">
            <input type="text"
                   id="voucher-code"
                   placeholder="XXXXXXXXXXXX"
                   autocomplete="off"
                   autocapitalize="characters"
                   maxlength="16"
                   required
                   class="w-full text-center uppercase font-mono tracking-widest p-4 border-2 border-gray-100 rounded-xl focus:border-orange-500 outline-none text-2xl mb-4">

            <button type="submit"
                    id="voucher-btn"
                    class="w-full bg-orange-500 text-white py-4 rounded-xl font-bold text-lg">
                ACTIVATE VOUCHER
            </button>
        </form>

        <p id="voucher-msg" class="text-center text-sm mt-4 min-h-[24px]"></p>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const MAC  = @json(session('portal.mac') ?? request('mac') ?? '');
    const CSRF = '{{ csrf_token() }}';
    const URL  = '{{ route('portal.voucher.redeem') }}';

    const form  = document.getElementById('voucher-form');
    const input = document.getElementById('voucher-code');
    const btn   = document.getElementById('voucher-btn');
    const msg   = document.getElementById('voucher-msg');

    // Auto-format: uppercase, strip non-alphanum
    input.addEventListener('input', () => {
        input.value = input.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        msg.textContent = '';
        msg.className = 'text-center text-sm mt-4 min-h-[24px]';

        const code = input.value.trim();
        if (code.length < 6) {
            msg.textContent = 'Enter a valid voucher code.';
            msg.classList.add('text-red-600');
            return;
        }

        if (!MAC) {
            msg.textContent = 'Could not read your device MAC. Refresh the page.';
            msg.classList.add('text-red-600');
            return;
        }

        btn.disabled = true;
        btn.innerText = 'Activating...';

        try {
            const res = await fetch(URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF,
                },
                body: JSON.stringify({ code, mac: MAC }),
            });

            const data = await res.json();

            if (data.success) {
                msg.textContent = data.message;
                msg.classList.add('text-green-600');
                btn.innerText = 'CONNECTED';
                setTimeout(() => {
                    window.location.href = 'http://neverssl.com';
                }, 4000);
            } else {
                msg.textContent = data.message || 'Voucher failed.';
                msg.classList.add('text-red-600');
                btn.disabled = false;
                btn.innerText = 'ACTIVATE VOUCHER';
            }
        } catch (err) {
            msg.textContent = 'Connection error. Please try again.';
            msg.classList.add('text-red-600');
            btn.disabled = false;
            btn.innerText = 'ACTIVATE VOUCHER';
        }
    });
})();
</script>
@endpush