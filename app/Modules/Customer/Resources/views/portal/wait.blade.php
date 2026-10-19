@extends('customer::layouts.portal')

@section('content')
<div class="p-8 text-center">
    <div class="w-16 h-16 bg-red-500 text-white rounded-full flex items-center justify-center text-3xl mx-auto mb-6">
        ✕
    </div>
    <h2 class="text-xl font-bold mb-2">Payment not completed</h2>
    <p class="text-gray-500 text-sm mb-2">
        {{ $reason ?? 'Your M-Pesa payment was not completed.' }}
    </p>
    <p class="text-xs text-gray-400 mb-8">
        This can happen if you cancelled the prompt, entered the wrong PIN,
        or didn't have enough funds on your M-Pesa account.
    </p>

    <a href="{{ route('portal.plans') }}"
       class="inline-block px-6 py-3 bg-orange-500 text-white rounded-xl font-bold">
        Try Again
    </a>
</div>
@endsection