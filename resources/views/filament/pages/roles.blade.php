<x-filament-panels::page>
    <div class="grid gap-4 md:grid-cols-3">
        @foreach ($this->getRoles() as $role)
            <x-filament::section>
                <x-slot name="heading">
                    <div class="flex items-center justify-between gap-3">
                        <span>{{ $role['label'] }}</span>
                        <x-filament::badge color="gray">{{ $role['users'] }} pengguna</x-filament::badge>
                    </div>
                </x-slot>

                <div class="space-y-3 text-sm text-gray-600 dark:text-gray-300">
                    <p>{{ $role['description'] }}</p>

                    <div class="space-y-1">
                        <p class="text-xs font-semibold uppercase tracking-wide text-gray-500">Hak akses</p>
                        <ul class="list-inside list-disc space-y-1">
                            @foreach ($role['access'] as $access)
                                <li>{{ $access }}</li>
                            @endforeach
                        </ul>
                    </div>

                    <p class="text-xs text-gray-500">Kode: <code>{{ $role['value'] }}</code></p>
                </div>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
