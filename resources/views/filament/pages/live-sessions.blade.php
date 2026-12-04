<x-filament-panels::page>
    <div class="flex justify-between items-center mb-4">
        <div class="text-sm text-gray-500">
            @if ($lastRefresh)
                Last refresh: {{ $lastRefresh }}
            @endif
            · Total: <strong>{{ count($sessions) }}</strong> sessions
        </div>
        <x-filament::button wire:click="refresh" icon="heroicon-o-arrow-path">
            Refresh
        </x-filament::button>
    </div>

    @if ($error)
        <x-filament::section>
            <p class="text-red-600">{{ $error }}</p>
        </x-filament::section>
    @else
        <x-filament::section>
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b text-left">
                        <th class="py-2">MAC Address</th>
                        <th class="py-2">Customer</th>
                        <th class="py-2">Phone</th>
                        <th class="py-2">Plan</th>
                        <th class="py-2">Expires</th>
                        <th class="py-2">Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($sessions as $s)
                        <tr class="border-b">
                            <td class="py-2 font-mono text-xs">{{ $s['mac'] }}</td>
                            <td class="py-2">{{ $s['name'] }}</td>
                            <td class="py-2">{{ $s['phone'] }}</td>
                            <td class="py-2">{{ $s['plan'] }}</td>
                            <td class="py-2 {{ $s['expired'] ? 'text-red-600' : 'text-green-600' }}">
                                {{ $s['expires'] }}
                            </td>
                            <td class="py-2">
                                <span class="text-green-600">● {{ $s['status'] }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-gray-500">
                                No authorized RADIUS accounts.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </x-filament::section>
    @endif
</x-filament-panels::page>