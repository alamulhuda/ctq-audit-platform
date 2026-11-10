<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="sticky bottom-4 z-10 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-gray-200 bg-white/95 px-4 py-3 shadow-lg backdrop-blur">
            <p class="text-xs text-gray-500">
                Pengaturan berlaku untuk semua pengguna dashboard.
            </p>

            <x-filament::button type="submit" icon="heroicon-o-check">
                Simpan pengaturan
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
