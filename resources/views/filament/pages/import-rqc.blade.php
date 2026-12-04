<x-filament-panels::page>
    <style>
        .rqc-section { margin-top: 1.5rem; }
        .rqc-h { font-size: .875rem; font-weight: 600; color: #111827; }
        .rqc-p { margin-top: .25rem; font-size: .75rem; color: #6b7280; }
        .rqc-wrap { margin-top: .75rem; max-height: 28rem; overflow: auto; border: 1px solid #e5e7eb; border-radius: .75rem; }
        .rqc-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: .875rem; color: #374151; }
        .rqc-table th { position: sticky; top: 0; z-index: 1; padding: .5rem .75rem; text-align: left; white-space: nowrap; background: #f9fafb; color: #6b7280; font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; border-bottom: 1px solid #e5e7eb; }
        .rqc-table td { padding: .625rem .75rem; vertical-align: top; border-bottom: 1px solid #f3f4f6; }
        .rqc-table tbody tr:last-child td { border-bottom: 0; }
        .rqc-table tbody tr:hover td { background: #f9fafb; }
        .rqc-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .rqc-table .nowrap { white-space: nowrap; }
        .rqc-table .strong { font-weight: 600; color: #111827; }
        .rqc-table .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .8125rem; }
        .rqc-table .sub { display: block; margin-top: .125rem; font-size: .75rem; color: #9ca3af; }
        .rqc-table .muted { color: #9ca3af; }
        .rqc-v-success { color: #059669; }
        .rqc-v-info { color: #0284c7; }
        .rqc-v-warning { color: #d97706; }
        .rqc-v-danger { color: #e11d48; }
        .rqc-tag { display: inline-block; padding: .0625rem .5rem; border-radius: .375rem; font-size: .75rem; font-weight: 500; border: 1px solid transparent; }
        .rqc-tag-wajib { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .rqc-tag-dipakai { background: #f3f4f6; color: #374151; border-color: #e5e7eb; }
        .rqc-tag-diabaikan { background: #f9fafb; color: #9ca3af; border-color: #e5e7eb; }
        .rqc-chip { display: inline-block; margin-top: .25rem; margin-right: .25rem; padding: .0625rem .5rem; border-radius: .375rem; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: .75rem; }
        .rqc-chip-new { display: inline-block; margin-left: .25rem; padding: .0625rem .375rem; border-radius: .375rem; background: #eff6ff; border: 1px solid #bfdbfe; color: #1d4ed8; font-size: .7rem; font-weight: 500; }
        .rqc-rose th { background: #fff1f2; color: #e11d48; }
        .rqc-rose td { border-bottom-color: #ffe4e6; }
        .rqc-rose-wrap { border-color: #fecdd3; }
        .rqc-amber th { background: #fffbeb; color: #b45309; }
        .rqc-amber td { border-bottom-color: #fef3c7; }
        .rqc-amber-wrap { border-color: #fde68a; }

        .dark .rqc-h { color: #fff; }
        .dark .rqc-p, .dark .rqc-table .sub, .dark .rqc-table .muted { color: #9ca3af; }
        .dark .rqc-wrap { border-color: rgba(255, 255, 255, .1); }
        .dark .rqc-table { color: #e5e7eb; }
        .dark .rqc-table th { background: #111827; color: #9ca3af; border-bottom-color: rgba(255, 255, 255, .1); }
        .dark .rqc-table td { border-bottom-color: rgba(255, 255, 255, .06); }
        .dark .rqc-table tbody tr:hover td { background: rgba(255, 255, 255, .03); }
        .dark .rqc-table .strong { color: #fff; }
        .dark .rqc-v-success { color: #34d399; }
        .dark .rqc-v-info { color: #38bdf8; }
        .dark .rqc-v-warning { color: #fbbf24; }
        .dark .rqc-v-danger { color: #fb7185; }
        .dark .rqc-tag-wajib { background: rgba(16, 185, 129, .1); color: #6ee7b7; border-color: rgba(16, 185, 129, .3); }
        .dark .rqc-tag-dipakai { background: rgba(255, 255, 255, .05); color: #d1d5db; border-color: rgba(255, 255, 255, .1); }
        .dark .rqc-tag-diabaikan { background: transparent; color: #6b7280; border-color: rgba(255, 255, 255, .1); }
        .dark .rqc-chip { background: rgba(245, 158, 11, .1); border-color: rgba(245, 158, 11, .3); color: #fcd34d; }
        .dark .rqc-chip-new { background: rgba(59, 130, 246, .15); border-color: rgba(59, 130, 246, .35); color: #93c5fd; }
        .dark .rqc-rose th { background: rgba(244, 63, 94, .1); color: #fda4af; }
        .dark .rqc-rose td { border-bottom-color: rgba(244, 63, 94, .2); }
        .dark .rqc-rose-wrap { border-color: rgba(244, 63, 94, .3); }
        .dark .rqc-amber th { background: rgba(245, 158, 11, .1); color: #fcd34d; }
        .dark .rqc-amber td { border-bottom-color: rgba(245, 158, 11, .2); }
        .dark .rqc-amber-wrap { border-color: rgba(245, 158, 11, .3); }
    </style>

    <form wire:submit="runPreview" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-3">
            <x-filament::button type="submit" icon="heroicon-o-eye">
                Pratinjau
            </x-filament::button>

            <x-filament::button
                type="button"
                color="success"
                icon="heroicon-o-arrow-up-tray"
                wire:click="import"
                wire:confirm="Impor sekarang? Sesi yang sudah ada akan dilewati (skip), dan PO baru akan dibuat otomatis."
            >
                Impor sekarang
            </x-filament::button>
        </div>
    </form>

    @if ($result)
        @php
            $resultRows = [
                ['label' => 'Baris dibaca', 'value' => $result['rows_read'], 'hint' => 'Total baris data pada file', 'tone' => 'gray'],
                ['label' => 'Baris diimpor', 'value' => $result['rows_imported'], 'hint' => 'Baris valid dari sesi baru yang tersimpan', 'tone' => 'success'],
                ['label' => 'Sesi baru tersimpan', 'value' => $result['sessions_created'], 'hint' => 'Disimpan lewat RqcInspectionService', 'tone' => 'info'],
                ['label' => 'Sesi dilewati (skip)', 'value' => $result['sessions_skipped'], 'hint' => 'Sesi sudah ada (roving + tanggal + waktu + cell sama)', 'tone' => 'gray'],
                ['label' => 'PO baru dibuat', 'value' => $result['pos_created'], 'hint' => 'Otomatis ditambahkan ke master Purchase Order', 'tone' => 'info'],
                ['label' => 'Qty defect tersimpan', 'value' => $result['defect_qty'], 'hint' => 'Total pcs defect dari sesi yang diimpor', 'tone' => 'warning'],
                ['label' => 'Baris gagal', 'value' => $result['rows_failed'], 'hint' => 'Tidak ikut diimpor', 'tone' => $result['rows_failed'] > 0 ? 'danger' : 'gray'],
            ];
        @endphp

        <div class="rqc-section">
            <div class="rqc-h">Hasil impor</div>
            <p class="rqc-p">{{ $result['file_name'] }} &middot; impor selesai, data bisa dilihat di menu Input Data RQC.</p>

            <div class="rqc-wrap">
                <table class="rqc-table">
                    <thead>
                        <tr>
                            <th>Metrik</th>
                            <th class="num">Nilai</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($resultRows as $row)
                            <tr>
                                <td class="strong">{{ $row['label'] }}</td>
                                <td class="num strong rqc-v-{{ $row['tone'] }}">{{ number_format($row['value']) }}</td>
                                <td class="muted">{{ $row['hint'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if (! empty($result['warnings']))
            <div class="rqc-section">
                <div class="rqc-h">Peringatan</div>
                <div class="rqc-wrap rqc-amber-wrap">
                    <table class="rqc-table rqc-amber">
                        <thead>
                            <tr>
                                <th style="width: 6rem">Baris</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($result['warnings'] as $warning)
                                <tr>
                                    <td class="mono rqc-v-warning">{{ $warning['row'] }}</td>
                                    <td>{{ $warning['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if (! empty($result['failures']))
            <div class="rqc-section">
                <div class="rqc-h">Baris gagal</div>
                <p class="rqc-p">Baris ini tidak ikut diimpor. Perbaiki file lalu unggah ulang (sesi yang sudah berhasil akan otomatis di-skip).</p>
                <div class="rqc-wrap rqc-rose-wrap">
                    <table class="rqc-table rqc-rose">
                        <thead>
                            <tr>
                                <th style="width: 6rem">Baris</th>
                                <th>Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($result['failures'] as $failure)
                                <tr>
                                    <td class="mono rqc-v-danger">{{ $failure['row'] }}</td>
                                    <td>{{ $failure['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif

    @if ($preview)
        @php
            $tiles = [
                ['label' => 'Baris dibaca', 'value' => $preview['rows_read'], 'hint' => 'Total baris data pada file', 'tone' => 'gray'],
                ['label' => 'Baris siap diimpor', 'value' => $preview['rows_ready'], 'hint' => 'Baris valid dari sesi baru', 'tone' => 'success'],
                ['label' => 'Sesi siap diimpor', 'value' => $preview['sessions_ready'], 'hint' => 'Roving + tanggal + checking time + cell unik', 'tone' => 'info'],
                ['label' => 'Sesi dilewati (skip)', 'value' => $preview['sessions_skipped'], 'hint' => 'Sudah ada di database, tidak akan digandakan', 'tone' => 'gray'],
                ['label' => 'PO baru (otomatis)', 'value' => count($preview['new_pos']), 'hint' => 'Akan dibuat otomatis saat impor dijalankan', 'tone' => 'info'],
                ['label' => 'Total proses', 'value' => $preview['processes'], 'hint' => 'Jumlah item proses pada sesi siap impor', 'tone' => 'gray'],
                ['label' => 'Qty defect', 'value' => $preview['defect_qty'], 'hint' => 'Total pcs defect pada sesi siap impor', 'tone' => 'warning'],
                ['label' => 'Baris gagal', 'value' => $preview['rows_failed'], 'hint' => 'Ditolak, lihat daftar baris gagal di bawah', 'tone' => $preview['rows_failed'] > 0 ? 'danger' : 'gray'],
            ];

            $requiredFields = \App\Support\Rqc\RqcSpreadsheetParser::REQUIRED_FIELDS;
            $ignoredFields = \App\Support\Rqc\RqcSpreadsheetParser::IGNORED_FIELDS;

            $fieldLabels = [
                'inspected_date' => 'Tanggal',
                'checking_time' => 'Checking Time',
                'cell' => 'Cell',
                'model' => 'Model',
                'area' => 'Area',
                'po_number' => 'PO',
                'article' => 'Article',
                'qty_order' => 'Qty order',
                'roving' => 'Roving',
                'note' => 'Catatan',
                'process' => 'Proses',
                'defect_name' => 'Nama defect',
                'defect_qty' => 'Qty defect',
                'root_cause' => 'Root cause',
                'action_plan' => 'Action plan',
                'stop_line_duration' => 'Durasi stop line',
                'corrective' => 'Corrective',
                'created_by' => 'Diinput oleh',
                'total_defect' => 'Total defect',
                'sample_size' => 'Sampel (pcs)',
                'defect_rate' => 'Defect rate (%)',
                'pass_rate' => 'Pass rate (%)',
                'ctq_type' => 'Tipe CTQ',
                'qty_check' => 'Qty check',
                'item_qty_defect' => 'Qty defect (total item)',
                'photo' => 'Foto defect',
                'photo_action_plan' => 'Foto action plan',
            ];

            $mappingRows = collect($preview['mapping'])
                ->map(fn (int $index, string $field): array => [
                    'label' => $fieldLabels[$field] ?? $field,
                    'source' => $preview['header'][$index] ?? 'Kolom '.($index + 1),
                    'position' => $index + 1,
                    'status' => in_array($field, $requiredFields, true)
                        ? 'wajib'
                        : (in_array($field, $ignoredFields, true) ? 'diabaikan' : 'dipakai'),
                    'order' => (in_array($field, $requiredFields, true)
                        ? 0
                        : (in_array($field, $ignoredFields, true) ? 2 : 1)).'-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
                ])
                ->sortBy('order')
                ->values();
        @endphp

        <div class="rqc-section">
            <div class="rqc-h">Pratinjau</div>
            <p class="rqc-p">
                @if ($preview['dates'])
                    Rentang data <span class="strong">{{ $preview['dates']['from'] }}</span> s/d <span class="strong">{{ $preview['dates']['to'] }}</span>.
                @else
                    Tidak ada sesi valid pada file ini.
                @endif
                Pratinjau tidak menulis apa pun ke database. Foto defect &amp; foto action plan tidak diimpor.
            </p>

            <div class="rqc-wrap">
                <table class="rqc-table">
                    <thead>
                        <tr>
                            <th>Metrik</th>
                            <th class="num">Nilai</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tiles as $tile)
                            <tr>
                                <td class="strong">{{ $tile['label'] }}</td>
                                <td class="num strong rqc-v-{{ $tile['tone'] }}">{{ number_format($tile['value']) }}</td>
                                <td class="muted">{{ $tile['hint'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if (! empty($preview['new_pos']))
                <p class="rqc-p">
                    PO baru yang akan dibuat otomatis:
                    <span class="strong mono">{{ implode(', ', array_slice($preview['new_pos'], 0, 15)) }}</span>
                    @if (count($preview['new_pos']) > 15)
                        dan {{ count($preview['new_pos']) - 15 }} PO lainnya.
                    @endif
                </p>
            @endif
        </div>

        <div class="rqc-section">
            <div class="rqc-h">Pemetaan kolom</div>
            <p class="rqc-p">Kolom wajib ditandai hijau. Kolom foto dan kolom kalkulasi hasil ekspor otomatis diabaikan.</p>

            <div class="rqc-wrap">
                <table class="rqc-table">
                    <thead>
                        <tr>
                            <th>Field</th>
                            <th>Status</th>
                            <th>Kolom sumber</th>
                            <th class="num">Posisi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($mappingRows as $row)
                            <tr>
                                <td class="strong">{{ $row['label'] }}</td>
                                <td>
                                    <span class="rqc-tag rqc-tag-{{ $row['status'] }}">{{ ucfirst($row['status']) }}</span>
                                </td>
                                <td class="mono">{{ $row['source'] }}</td>
                                <td class="num muted">Kolom {{ $row['position'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if (! empty($preview['sample']))
            <div class="rqc-section">
                <div class="rqc-h">Contoh sesi siap diimpor</div>
                <p class="rqc-p">
                    Menampilkan {{ count($preview['sample']) }} dari {{ number_format($preview['sessions_ready']) }} sesi baru.
                </p>

                <div class="rqc-wrap">
                    <table class="rqc-table">
                        <thead>
                            <tr>
                                <th style="width: 3rem">#</th>
                                <th>Tanggal</th>
                                <th>Waktu</th>
                                <th>Cell</th>
                                <th>Model</th>
                                <th>PO</th>
                                <th>Roving</th>
                                <th class="num">Proses</th>
                                <th>Defect</th>
                                <th class="num">Qty</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['sample'] as $session)
                                <tr>
                                    <td class="muted">{{ $loop->iteration }}</td>
                                    <td class="nowrap strong">{{ $session['inspected_date'] }}</td>
                                    <td class="nowrap">{{ $session['checking_time_label'] }}</td>
                                    <td class="nowrap">{{ $session['cell'] }}</td>
                                    <td class="nowrap">
                                        {{ $session['model'] }}
                                        @if (! empty($session['areas']))
                                            <span class="sub">{{ implode(', ', $session['areas']) }}</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">
                                        <span class="mono strong">{{ $session['po_number'] }}</span>
                                        @if ($session['po_is_new'])
                                            <span class="rqc-chip-new">Baru</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">{{ $session['roving'] }}</td>
                                    <td class="num">{{ number_format($session['process_count']) }}</td>
                                    <td>
                                        @forelse ($session['defects'] as $defect)
                                            <span class="rqc-chip">{{ $defect['label'] }} &times; {{ $defect['qty'] }}</span>
                                        @empty
                                            <span class="muted">Tanpa defect</span>
                                        @endforelse
                                    </td>
                                    <td class="num strong">{{ number_format($session['defect_qty']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if (! empty($preview['warnings']))
            <div class="rqc-section">
                <div class="rqc-h">Peringatan</div>
                <div class="rqc-wrap rqc-amber-wrap">
                    <table class="rqc-table rqc-amber">
                        <thead>
                            <tr>
                                <th style="width: 6rem">Baris</th>
                                <th>Keterangan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['warnings'] as $warning)
                                <tr>
                                    <td class="mono rqc-v-warning">{{ $warning['row'] }}</td>
                                    <td>{{ $warning['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if (! empty($preview['failures']))
            <div class="rqc-section">
                <div class="rqc-h">Baris gagal</div>
                <p class="rqc-p">Baris ini tidak ikut diimpor. Perbaiki file lalu unggah ulang.</p>

                <div class="rqc-wrap rqc-rose-wrap">
                    <table class="rqc-table rqc-rose">
                        <thead>
                            <tr>
                                <th style="width: 6rem">Baris</th>
                                <th>Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['failures'] as $failure)
                                <tr>
                                    <td class="mono rqc-v-danger">{{ $failure['row'] }}</td>
                                    <td>{{ $failure['reason'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @endif
</x-filament-panels::page>
