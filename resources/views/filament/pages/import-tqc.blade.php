<x-filament-panels::page>
    <style>
        .tqc-section { margin-top: 1.5rem; }
        .tqc-h { font-size: .875rem; font-weight: 600; color: #111827; }
        .tqc-p { margin-top: .25rem; font-size: .75rem; color: #6b7280; }
        .tqc-wrap { margin-top: .75rem; max-height: 28rem; overflow: auto; border: 1px solid #e5e7eb; border-radius: .75rem; }
        .tqc-table { width: 100%; border-collapse: separate; border-spacing: 0; font-size: .875rem; color: #374151; }
        .tqc-table th { position: sticky; top: 0; z-index: 1; padding: .5rem .75rem; text-align: left; white-space: nowrap; background: #f9fafb; color: #6b7280; font-size: .75rem; font-weight: 600; text-transform: uppercase; letter-spacing: .03em; border-bottom: 1px solid #e5e7eb; }
        .tqc-table td { padding: .625rem .75rem; vertical-align: top; border-bottom: 1px solid #f3f4f6; }
        .tqc-table tbody tr:last-child td { border-bottom: 0; }
        .tqc-table tbody tr:hover td { background: #f9fafb; }
        .tqc-table .num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .tqc-table .nowrap { white-space: nowrap; }
        .tqc-table .strong { font-weight: 600; color: #111827; }
        .tqc-table .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: .8125rem; }
        .tqc-table .sub { display: block; margin-top: .125rem; font-size: .75rem; color: #9ca3af; }
        .tqc-table .muted { color: #9ca3af; }
        .tqc-v-success { color: #059669; }
        .tqc-v-info { color: #0284c7; }
        .tqc-v-warning { color: #d97706; }
        .tqc-v-danger { color: #e11d48; }
        .tqc-tag { display: inline-block; padding: .0625rem .5rem; border-radius: .375rem; font-size: .75rem; font-weight: 500; border: 1px solid transparent; }
        .tqc-tag-wajib { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .tqc-tag-dipakai { background: #f3f4f6; color: #374151; border-color: #e5e7eb; }
        .tqc-tag-diabaikan { background: #f9fafb; color: #9ca3af; border-color: #e5e7eb; }
        .tqc-chip { display: block; margin-top: .25rem; width: fit-content; padding: .0625rem .5rem; border-radius: .375rem; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: .75rem; }
        .tqc-rose th { background: #fff1f2; color: #e11d48; }
        .tqc-rose td { border-bottom-color: #ffe4e6; }
        .tqc-rose-wrap { border-color: #fecdd3; }

        .dark .tqc-h { color: #fff; }
        .dark .tqc-p, .dark .tqc-table .sub, .dark .tqc-table .muted { color: #9ca3af; }
        .dark .tqc-wrap { border-color: rgba(255, 255, 255, .1); }
        .dark .tqc-table { color: #e5e7eb; }
        .dark .tqc-table th { background: #111827; color: #9ca3af; border-bottom-color: rgba(255, 255, 255, .1); }
        .dark .tqc-table td { border-bottom-color: rgba(255, 255, 255, .06); }
        .dark .tqc-table tbody tr:hover td { background: rgba(255, 255, 255, .03); }
        .dark .tqc-table .strong { color: #fff; }
        .dark .tqc-v-success { color: #34d399; }
        .dark .tqc-v-info { color: #38bdf8; }
        .dark .tqc-v-warning { color: #fbbf24; }
        .dark .tqc-v-danger { color: #fb7185; }
        .dark .tqc-tag-wajib { background: rgba(16, 185, 129, .1); color: #6ee7b7; border-color: rgba(16, 185, 129, .3); }
        .dark .tqc-tag-dipakai { background: rgba(255, 255, 255, .05); color: #d1d5db; border-color: rgba(255, 255, 255, .1); }
        .dark .tqc-tag-diabaikan { background: transparent; color: #6b7280; border-color: rgba(255, 255, 255, .1); }
        .dark .tqc-chip { background: rgba(245, 158, 11, .1); border-color: rgba(245, 158, 11, .3); color: #fcd34d; }
        .dark .tqc-rose th { background: rgba(244, 63, 94, .1); color: #fda4af; }
        .dark .tqc-rose td { border-bottom-color: rgba(244, 63, 94, .2); }
        .dark .tqc-rose-wrap { border-color: rgba(244, 63, 94, .3); }
    </style>

    <form wire:submit="runPreview" class="space-y-6">
        {{ $this->form }}

        <div class="flex flex-wrap items-center gap-3 ">
            <x-filament::button type="submit" icon="heroicon-o-eye">
                Pratinjau
            </x-filament::button>

            <x-filament::button
                type="button"
                color="success"
                icon="heroicon-o-arrow-up-tray"
                wire:click="import"
                wire:confirm="Impor sekarang? File yang sama boleh diunggah ulang tanpa menggandakan data."
            >
                Impor sekarang
            </x-filament::button>
        </div>
    </form>

    @if ($result)
        @php
            $resultRows = [
                ['label' => 'Baris dibaca', 'value' => $result['rows_read'], 'hint' => 'Total baris data pada file', 'tone' => 'gray'],
                ['label' => 'Baris diproses', 'value' => $result['rows_imported'], 'hint' => 'Baris valid yang diproses', 'tone' => 'success'],
                ['label' => 'Pemeriksaan baru', 'value' => $result['rows_created'], 'hint' => 'Belum ada di database', 'tone' => 'info'],
                ['label' => 'Qty defect', 'value' => $result['defect_qty'], 'hint' => 'Total pcs defect tersimpan', 'tone' => 'warning'],
                ['label' => 'Dilewati', 'value' => $result['rows_skipped'], 'hint' => 'Qty 0 atau tanpa model', 'tone' => 'gray'],
                ['label' => 'Gagal', 'value' => $result['rows_failed'], 'hint' => 'Tidak ikut diimpor', 'tone' => $result['rows_failed'] > 0 ? 'danger' : 'gray'],
            ];
        @endphp

        <div class="tqc-section">
            <div class="tqc-h">Hasil impor</div>
            <p class="tqc-p">{{ $result['file_name'] }} &middot; impor selesai, data bisa dilihat di Data TQC.</p>

            <div class="tqc-wrap">
                <table class="tqc-table">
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
                                <td class="num strong tqc-v-{{ $row['tone'] }}">{{ number_format($row['value']) }}</td>
                                <td class="muted">{{ $row['hint'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="tqc-p">
                Kalender produksi TQC <span class="strong">tidak diubah otomatis</span>.
                @if (! empty($result['unmapped_articles']))
                    Artikel yang belum dipetakan: <span class="strong">{{ implode(', ', $result['unmapped_articles']) }}</span>.
                @endif
                @if (! empty($result['pending_calendar']))
                    <span class="strong">{{ $result['pending_calendar'] }}</span> kombinasi tanggal/cell/model belum masuk kalender.
                @endif
                Sinkronkan kalender dari menu <span class="strong">Kalender Produksi TQC</span> setelah artikel dipetakan ke model.
            </p>
        </div>
    @endif

    @if ($preview)
        @php
            $tiles = [
                ['label' => 'Baris dibaca', 'value' => $preview['rows_read'], 'hint' => 'Total baris data pada file', 'tone' => 'gray'],
                ['label' => 'Siap diimpor', 'value' => $preview['rows_imported'], 'hint' => 'Baris valid yang akan diproses', 'tone' => 'success'],
                ['label' => 'Gagal', 'value' => $preview['rows_failed'], 'hint' => 'Ditolak, lihat daftar baris gagal', 'tone' => $preview['rows_failed'] > 0 ? 'danger' : 'gray'],
                ['label' => 'Dilewati', 'value' => $preview['rows_skipped'], 'hint' => 'Qty 0 atau tanpa model', 'tone' => 'gray'],
                ['label' => 'Pemeriksaan', 'value' => $preview['inspections'], 'hint' => 'Tanggal + jam + cell + PO + seq', 'tone' => 'info'],
                ['label' => 'Baris defect', 'value' => $preview['defects'], 'hint' => 'Jenis defect unik per pemeriksaan', 'tone' => 'gray'],
                ['label' => 'Qty defect', 'value' => $preview['defect_qty'], 'hint' => 'Total pcs defect', 'tone' => 'warning'],
                ['label' => 'Cell', 'value' => $preview['cells'], 'hint' => 'Cell unik di file', 'tone' => 'gray'],
                ['label' => 'PO', 'value' => $preview['orders'], 'hint' => 'Nomor PO unik di file', 'tone' => 'gray'],
            ];

            $requiredFields = ['date', 'cell', 'po_number', 'defect_name', 'qty'];
            $ignoredFields = ['qty_check', 'time_end'];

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
                'qty_check' => 'Qty check',
                'article' => 'Article',
                'destination' => 'Destination',
                'model' => 'Model',
                'factory' => 'Building/Pabrik',
                'pwi_no' => 'PWI No',
            ];

            $mappingRows = collect($preview['mapping'])
                ->map(fn (int $index, string $field): array => [
                    'label' => $fieldLabels[$field] ?? $field,
                    'source' => $preview['header'][$index] ?? 'Kolom '.($index + 1),
                    'position' => $index + 1,
                    'status' => in_array($field, $requiredFields, true) ? 'wajib' : (in_array($field, $ignoredFields, true) ? 'diabaikan' : 'dipakai'),
                    'order' => (in_array($field, $requiredFields, true) ? 0 : (in_array($field, $ignoredFields, true) ? 2 : 1)).'-'.str_pad((string) $index, 3, '0', STR_PAD_LEFT),
                ])
                ->sortBy('order')
                ->values();

            $defectItems = $preview['defect_summary']['items'];
        @endphp

        <div class="tqc-section">
            <div class="tqc-h">Pratinjau</div>
            <p class="tqc-p">
                @if ($preview['dates'])
                    Rentang data <span class="strong">{{ $preview['dates']['from'] }}</span> s/d <span class="strong">{{ $preview['dates']['to'] }}</span>.
                @else
                    Tidak ada baris valid pada file ini.
                @endif
                Pratinjau tidak menulis apa pun.
            </p>

            <div class="tqc-wrap">
                <table class="tqc-table">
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
                                <td class="num strong tqc-v-{{ $tile['tone'] }}">{{ number_format($tile['value']) }}</td>
                                <td class="muted">{{ $tile['hint'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <p class="tqc-p">
                <span class="tqc-tag {{ $preview['header'] ? 'tqc-tag-wajib' : 'tqc-tag-diabaikan' }}">{{ $preview['header'] ? 'Header dikenali' : 'Tanpa header: urutan 16 kolom' }}</span>
                &nbsp; Cell baru: <span class="strong">{{ $preview['new']['cells'] }}</span>
                &nbsp; PO baru: <span class="strong">{{ $preview['new']['orders'] }}</span>
                &nbsp; Model baru: <span class="strong">{{ $preview['new']['models'] }}</span>
                &nbsp; Artikel baru: <span class="strong">{{ $preview['new']['articles'] ?? 0 }}</span>
            </p>

            @if (! empty($preview['unmapped_articles']))
                <p class="tqc-p">
                    <span class="tqc-chip">Artikel belum dipetakan ke model: {{ implode(', ', $preview['unmapped_articles']) }}</span>
                    Data TQC tetap diimpor, tetapi baru muncul di dashboard setelah artikel dipetakan dan kalender disinkronkan.
                </p>
            @endif

            @if (! empty($preview['warnings']))
                <p class="tqc-p">
                    <span class="tqc-chip">Peringatan: {{ $preview['warnings'][0]['reason'] }}</span>
                    @if (count($preview['warnings']) > 1)
                        dan {{ count($preview['warnings']) - 1 }} peringatan lain.
                    @endif
                </p>
            @endif
        </div>

        <div class="tqc-section">
            <div class="tqc-h">Pemetaan kolom</div>
            <p class="tqc-p">Kolom wajib ditandai hijau. Pastikan qty defect diambil dari kolom yang benar.</p>

            <div class="tqc-wrap">
                <table class="tqc-table">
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
                                    <span class="tqc-tag tqc-tag-{{ $row['status'] }}">{{ ucfirst($row['status']) }}</span>
                                </td>
                                <td class="mono">{{ $row['source'] }}</td>
                                <td class="num muted">Kolom {{ $row['position'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="tqc-section">
            <div class="tqc-h">Defect terbanyak</div>
            <p class="tqc-p">
                @if ($defectItems !== [])
                    {{ $preview['defect_summary']['total'] }} jenis defect, {{ number_format($preview['defect_summary']['qty']) }} pcs. Menampilkan 10 teratas.
                @else
                    Belum ada defect pada file ini.
                @endif
            </p>

            <div class="tqc-wrap">
                <table class="tqc-table">
                    <thead>
                        <tr>
                            <th style="width: 3rem">#</th>
                            <th>Defect</th>
                            <th>Kode</th>
                            <th class="num">Pemeriksaan</th>
                            <th class="num">Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($defectItems as $defect)
                            <tr>
                                <td class="muted">{{ $loop->iteration }}</td>
                                <td class="strong">{{ $defect['defect_name'] }}</td>
                                <td class="mono muted">{{ $defect['defect_code'] ?: '—' }}</td>
                                <td class="num">{{ number_format($defect['inspections']) }}</td>
                                <td class="num strong">{{ number_format($defect['qty']) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="muted" style="text-align: center; padding: 1.5rem">Tidak ada data defect.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if (count($preview['date_summary']) > 1)
            <div class="tqc-section">
                <div class="tqc-h">Rekap per tanggal</div>
                <p class="tqc-p">Satu baris per tanggal produksi pada file. Tanggal tanpa baris tidak masuk hitungan.</p>

                <div class="tqc-wrap">
                    <table class="tqc-table">
                        <thead>
                            <tr>
                                <th>Tanggal</th>
                                <th class="num">Pemeriksaan</th>
                                <th class="num">Baris defect</th>
                                <th class="num">Qty defect</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['date_summary'] as $date)
                                <tr>
                                    <td class="strong nowrap">{{ $date['date'] }}</td>
                                    <td class="num">{{ number_format($date['inspections']) }}</td>
                                    <td class="num">{{ number_format($date['defects']) }}</td>
                                    <td class="num strong">{{ number_format($date['qty']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($preview['sample'] !== [])
            <div class="tqc-section">
                <div class="tqc-h">Contoh pemeriksaan</div>
                <p class="tqc-p">
                    Menampilkan {{ count($preview['sample']) }} dari {{ number_format($preview['inspections']) }} pemeriksaan.
                    Satu baris = satu pemeriksaan (tanggal + jam + cell + PO + seq). Defect dijumlahkan per nama.
                </p>

                <div class="tqc-wrap">
                    <table class="tqc-table">
                        <thead>
                            <tr>
                                <th style="width: 3rem">#</th>
                                <th>Tanggal</th>
                                <th>Jam</th>
                                <th>Cell</th>
                                <th>PO</th>
                                <th>Model</th>
                                <th>Seq</th>
                                <th>Defect</th>
                                <th class="num">Qty</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['sample'] as $group)
                                <tr>
                                    <td class="muted">{{ $loop->iteration }}</td>
                                    <td class="nowrap strong">{{ $group['inspected_date'] }}</td>
                                    <td class="nowrap">
                                        {{ $group['time_label'] ?? $group['time_start'] }}
                                        @if (($group['time_label'] ?? null) && $group['time_label'] !== $group['time_start'])
                                            <span class="sub">{{ $group['time_start'] }}</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">
                                        {{ $group['cell'] }}
                                        @if ($group['factory'])
                                            <span class="sub">{{ $group['factory'] }}</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">
                                        <span class="mono strong">{{ $group['po_number'] }}</span>
                                        @if ($group['article'])
                                            <span class="sub">{{ $group['article'] }}</span>
                                        @endif
                                    </td>
                                    <td class="nowrap">
                                        {{ $group['model'] ?? '—' }}
                                    </td>
                                    <td class="nowrap">
                                        {{ $group['seq'] ?: '—' }}
                                        @if ($group['category'])
                                            <span class="sub">{{ $group['category'] }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @foreach ($group['defects'] as $defect)
                                            <span class="tqc-chip">{{ $defect['defect_name'] }} &times; {{ $defect['qty'] }}</span>
                                        @endforeach
                                    </td>
                                    <td class="num strong">{{ number_format($group['defect_total']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        @if ($preview['failures'] !== [])
            <div class="tqc-section">
                <div class="tqc-h">Baris gagal</div>
                <p class="tqc-p">Baris ini tidak ikut diimpor. Perbaiki file lalu unggah ulang.</p>

                <div class="tqc-wrap tqc-rose-wrap">
                    <table class="tqc-table tqc-rose">
                        <thead>
                            <tr>
                                <th style="width: 6rem">Baris</th>
                                <th>Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($preview['failures'] as $failure)
                                <tr>
                                    <td class="mono tqc-v-danger">{{ $failure['row'] }}</td>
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
