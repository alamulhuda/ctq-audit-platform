<x-filament-panels::page>
    <form wire:submit="preview" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-3 ">
            <x-filament::button type="submit">
                Pratinjau
            </x-filament::button>

            <x-filament::button
                type="button"
                color="success"
                wire:click="import"
                wire:confirm="Impor sekarang? File yang sama boleh diunggah ulang tanpa menggandakan data."
            >
                Impor sekarang
            </x-filament::button>

           
        </div>
    </form>

    @if ($result)
        <x-filament::section heading="Hasil impor" class="mt-6">
            <x-slot name="description">{{ $result['file_name'] }}</x-slot>

            <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-6">
                @foreach ([
                    'Baris dibaca' => $result['rows_read'],
                    'Baris diproses' => $result['rows_imported'],
                    'Pemeriksaan baru' => $result['rows_created'],
                    'Qty defect' => $result['defect_qty'],
                    'Dilewati' => $result['rows_skipped'],
                    'Gagal' => $result['rows_failed'],
                ] as $label => $value)
                    <div class="rounded-xl border border-gray-200 p-3 dark:border-white/10">
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $label }}</div>
                        <div class="text-lg font-semibold text-gray-950 dark:text-white">{{ number_format($value) }}</div>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
    @endif

    @if ($preview)
        @php
            $stats = [
                'Baris dibaca' => $preview['rows_read'],
                'Siap diimpor' => $preview['rows_imported'],
                'Gagal' => $preview['rows_failed'],
                'Dilewati (qty 0)' => $preview['rows_skipped'],
                'Pemeriksaan' => $preview['inspections'],
                'Baris defect' => $preview['defects'],
                'Qty defect' => $preview['defect_qty'],
                'Cell' => $preview['cells'],
                'PO' => $preview['orders'],
            ];
        @endphp

        <x-filament::section heading="Pratinjau" class="mt-6">
            <x-slot name="description">
                @if ($preview['dates'])
                    {{ $preview['dates']['from'] }} s/d {{ $preview['dates']['to'] }}
                @else
                    Tidak ada baris valid.
                @endif
            </x-slot>

            <div class="grid grid-cols-2 gap-4 md:grid-cols-4">
                @foreach ($stats as $label => $value)
                    <div class="rounded-xl border border-gray-200 p-3 dark:border-white/10">
                        <div class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ $label }}</div>
                        <div class="text-lg font-semibold text-gray-950 dark:text-white">{{ number_format($value) }}</div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4 flex flex-wrap gap-2 text-xs">
                <x-filament::badge color="info">Cell baru: {{ $preview['new']['cells'] }}</x-filament::badge>
                <x-filament::badge color="info">PO baru: {{ $preview['new']['orders'] }}</x-filament::badge>
                <x-filament::badge color="info">Model baru: {{ $preview['new']['models'] }}</x-filament::badge>
                <x-filament::badge :color="$preview['header'] ? 'success' : 'warning'">
                    {{ $preview['header'] ? 'Header dikenali' : 'Tanpa header: urutan 16 kolom' }}
                </x-filament::badge>
            </div>

            @php
                $fieldLabels = [
                    'date' => 'Tanggal',
                    'time_start' => 'Jam mulai',
                    'time_end' => 'Jam akhir',
                    'cell' => 'Cell',
                    'po_number' => 'PO',
                    'seq' => 'Seq',
                    'category' => 'Kategori',
                    'defect_name' => 'Nama defect',
                    'defect_code' => 'Kode defect',
                    'qty' => 'Qty defect',
                    'qty_check' => 'Qty check (diabaikan)',
                    'article' => 'Article',
                    'destination' => 'Destination',
                    'model' => 'Model',
                    'factory' => 'Building/Pabrik',
                    'pwi_no' => 'PWI No',
                ];
            @endphp

            @if ($preview['mapping'] !== [])
                <div class="mt-6">
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Pemetaan kolom</h3>
                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                        Periksa kolom sumber untuk qty defect. Kolom yang tidak dipakai tidak ditampilkan.
                    </p>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="py-2 pr-4">Field</th>
                                    <th class="py-2 pr-4">Kolom sumber</th>
                                    <th class="py-2">Posisi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($preview['mapping'] as $field => $index)
                                    <tr class="border-t border-gray-100 dark:border-white/10">
                                        <td class="py-2 pr-4 text-gray-600 dark:text-gray-300">{{ $fieldLabels[$field] ?? $field }}</td>
                                        <td class="py-2 pr-4 text-gray-950 dark:text-white">
                                            {{ $preview['header'][$index] ?? '—' }}
                                        </td>
                                        <td class="py-2 text-gray-500 dark:text-gray-400">Kolom {{ $index + 1 }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($preview['failures'] !== [])
                <div class="mt-6">
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Baris gagal</h3>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="py-2 pr-4">Baris</th>
                                    <th class="py-2">Alasan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($preview['failures'] as $failure)
                                    <tr class="border-t border-gray-100 dark:border-white/10">
                                        <td class="py-2 pr-4 text-gray-600 dark:text-gray-300">{{ $failure['row'] }}</td>
                                        <td class="py-2 text-gray-600 dark:text-gray-300">{{ $failure['reason'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if ($preview['sample'] !== [])
                <div class="mt-6">
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Contoh pemeriksaan</h3>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full text-left text-sm">
                            <thead class="text-xs uppercase text-gray-500 dark:text-gray-400">
                                <tr>
                                    <th class="py-2 pr-4">Tanggal</th>
                                    <th class="py-2 pr-4">Jam</th>
                                    <th class="py-2 pr-4">Cell</th>
                                    <th class="py-2 pr-4">PO</th>
                                    <th class="py-2 pr-4">Seq</th>
                                    <th class="py-2 pr-4">Defect</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($preview['sample'] as $group)
                                    <tr class="border-t border-gray-100 dark:border-white/10">
                                        <td class="py-2 pr-4">{{ $group['inspected_date'] }}</td>
                                        <td class="py-2 pr-4">{{ $group['time_start'] }}</td>
                                        <td class="py-2 pr-4">{{ $group['cell'] }}</td>
                                        <td class="py-2 pr-4">{{ $group['po_number'] }}</td>
                                        <td class="py-2 pr-4">{{ $group['seq'] }}</td>
                                        <td class="py-2 pr-4">
                                            @foreach ($group['defects'] as $defect)
                                                <span class="inline-block rounded bg-gray-100 px-2 py-0.5 text-xs dark:bg-white/10">
                                                    {{ $defect['defect_name'] }} &times; {{ array_sum(array_keys($defect['qtys'])) }}
                                                </span>
                                            @endforeach
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </x-filament::section>
    @endif
</x-filament-panels::page>
