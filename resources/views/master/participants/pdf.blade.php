<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data Peserta {{ $event->name ?? 'FAS Lombok 2026' }}</title>
    <style>
        @page {
            size: A4 landscape;
            margin: 12mm 10mm;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            font-size: 9px;
            color: #1e293b;
            margin: 0;
            padding: 0;
        }
        .header {
            border-bottom: 2px solid #581c87;
            padding-bottom: 8px;
            margin-bottom: 10px;
        }
        .header-title {
            font-size: 14px;
            font-weight: bold;
            color: #3b0764;
            margin: 0 0 2px 0;
        }
        .header-sub {
            font-size: 9px;
            color: #475569;
            margin: 0;
        }
        .summary-bar {
            width: 100%;
            margin-bottom: 10px;
            border-collapse: collapse;
        }
        .summary-bar td {
            padding: 5px 8px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            font-size: 8.5px;
        }
        .summary-val {
            font-weight: bold;
            font-size: 10px;
        }
        table.data {
            width: 100%;
            border-collapse: collapse;
        }
        table.data thead th {
            background-color: #3b0764;
            color: #ffffff;
            text-align: left;
            padding: 6px 5px;
            font-size: 8.5px;
            border: 1px solid #3b0764;
        }
        table.data tbody td {
            padding: 5px;
            border: 1px solid #cbd5e1;
            vertical-align: top;
            font-size: 8.2px;
            line-height: 1.35;
        }
        table.data tbody tr.row-mismatch {
            background-color: #fff1f2;
        }
        table.data tbody tr.row-even {
            background-color: #f8fafc;
        }
        .code {
            font-family: 'DejaVu Sans Mono', monospace;
            font-weight: bold;
            color: #065f46;
            white-space: nowrap;
        }
        .badge {
            display: inline-block;
            padding: 2px 5px;
            font-size: 7.5px;
            font-weight: bold;
            white-space: nowrap;
        }
        .badge-ok {
            background-color: #d1fae5;
            color: #065f46;
        }
        .badge-err {
            background-color: #ffe4e6;
            color: #9f1239;
        }
        .badge-empty {
            background-color: #e2e8f0;
            color: #475569;
        }
        .note-err {
            color: #9f1239;
            font-weight: bold;
        }
        .footer {
            margin-top: 8px;
            font-size: 7.5px;
            color: #64748b;
            text-align: right;
        }
        .tpq-section.page-break {
            page-break-after: always;
        }
    </style>
</head>
<body>
    @foreach($sections as $secIdx => $section)
    <div class="tpq-section {{ ($groupByTpq && $secIdx < count($sections) - 1) ? 'page-break' : '' }}">
        <div class="header">
            <p class="header-title">
                Daftar Peserta &amp; Status Kesesuaian Lomba — {{ $event->name ?? 'FAS Lombok 2026' }}
                @if(!empty($section['title']))
                    | {{ $section['title'] }}
                @endif
            </p>
            <p class="header-sub">
                Dicetak: {{ now()->format('d/m/Y H:i') }} WITA
                @if(!empty($filterSummary))
                    • Filter: {{ $filterSummary }}
                @endif
            </p>
        </div>

        <table class="summary-bar">
            <tr>
                <td>Total Peserta: <span class="summary-val">{{ $section['items']->count() }}</span></td>
                <td>Lolos / Sesuai: <span class="summary-val" style="color: #065f46;">{{ $section['eligibleCount'] }}</span></td>
                <td>Tidak Sesuai: <span class="summary-val" style="color: #9f1239;">{{ $section['mismatchCount'] }}</span></td>
                <td>Belum Ada Lomba: <span class="summary-val" style="color: #475569;">{{ $section['emptyCount'] }}</span></td>
            </tr>
        </table>

        <table class="data">
            <thead>
                <tr>
                    <th style="width: 24px; text-align: center;">No</th>
                    <th style="width: 78px;">Kode Peserta</th>
                    <th style="width: 120px;">Nama Peserta</th>
                    <th style="width: 24px; text-align: center;">L/P</th>
                    <th style="width: 95px;">Kelompok / TPQ</th>
                    <th style="width: 72px;">Kelas</th>
                    <th style="width: 145px;">Cabang Lomba Diikuti</th>
                    <th style="width: 68px; text-align: center;">Status</th>
                    <th>Keterangan</th>
                </tr>
            </thead>
            <tbody>
                @forelse($section['items'] as $idx => $p)
                    @php
                        $isMismatch = $p->eligibility['status'] === 'mismatch';
                        $isEmpty = $p->eligibility['status'] === 'empty';
                        $compNames = $p->entries->toBase()->map(fn($e) => $e->competition?->name)->filter()
                            ->merge($p->teams->toBase()->map(fn($t) => $t->competition ? ($t->competition->name . ' (Tim)') : null)->filter())
                            ->values()
                            ->join(', ');
                    @endphp
                    <tr class="{{ $isMismatch ? 'row-mismatch' : ($idx % 2 === 1 ? 'row-even' : '') }}">
                        <td style="text-align: center;">{{ $idx + 1 }}</td>
                        <td class="code">{{ $p->participant_code }}</td>
                        <td><strong>{{ $p->name }}</strong></td>
                        <td style="text-align: center;">{{ $p->gender }}</td>
                        <td>
                            {{ $p->group ? $p->group->name : '-' }}
                            @if($p->group?->area_name)
                                <br><span style="color: #64748b; font-size: 7.5px;">({{ $p->group->area_name }})</span>
                            @endif
                        </td>
                        <td>{{ $p->gradeLevel ? $p->gradeLevel->name : '-' }}</td>
                        <td>{{ $compNames !== '' ? $compNames : 'Belum ada lomba' }}</td>
                        <td style="text-align: center;">
                            @if($isMismatch)
                                <span class="badge badge-err">Tidak Sesuai</span>
                            @elseif($isEmpty)
                                <span class="badge badge-empty">Belum Ada Lomba</span>
                            @else
                                <span class="badge badge-ok">{{ $p->eligibility['label'] }}</span>
                            @endif
                        </td>
                        <td class="{{ $isMismatch ? 'note-err' : '' }}">
                            {{ $p->eligibility['keterangan'] }}
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="9" style="text-align: center; padding: 14px; color: #64748b;">
                            Tidak ada data peserta yang sesuai dengan filter.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <div class="footer">
            Festival Anak Sholeh &amp; Bazar Remaja Lombok 2026
            @if(!empty($section['title']))
                • {{ $section['title'] }}
            @endif
        </div>
    </div>
    @endforeach
</body>
</html>
