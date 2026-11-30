<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>ID Card &amp; Name Tag QR - {{ $event->name ?? 'FAS Lombok 2026' }}</title>
    <style>
        @php
            $cardW = $layout['card_w'];
            $cardH = $layout['card_h'];
            $cols = $layout['cols'];
            $rows = $layout['rows'];
            $gapX = $layout['gap_x'];
            $gapY = $layout['gap_y'];
            $marginX = $layout['margin_x'];
            $marginY = $layout['margin_y'];
            $scale = $cardH / 65;
            $nameFont = round(8.3 * $scale, 1);
            $gradeFont = round(8.1 * $scale, 1);
            $tpqFont = round(8.3 * $scale, 1);
            $codeFont = round(4.8 * $scale, 1);
            $qrBoxSize = round($cardH * 0.255, 2);
            $qrInnerSize = round($qrBoxSize - 1.5, 2);
            $qrTop = round($cardH * 0.035, 2);
            $qrRight = round($cardW * 0.028, 2);
        @endphp
        @page {
            margin: {{ $marginY }}mm {{ $marginX }}mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            font-family: 'DejaVu Sans', sans-serif;
            margin: 0;
            padding: 0;
        }
        .sheet-page {
            width: 100%;
            page-break-after: always;
        }
        .sheet-page.last-page {
            page-break-after: auto;
        }
        table.badge-grid {
            margin: 0 auto;
            border-collapse: collapse;
        }
        table.badge-grid td.badge-cell {
            vertical-align: top;
            padding: 0;
        }
        .badge-card {
            position: relative;
            width: {{ $cardW }}mm;
            height: {{ $cardH }}mm;
            border: 0.35mm dashed #64748b;
            border-radius: 2mm;
            overflow: hidden;
            background: #ffffff;
        }
        .badge-bg {
            position: absolute;
            top: 0;
            left: 0;
            width: {{ $cardW }}mm;
            height: {{ $cardH }}mm;
        }
        .badge-field {
            position: absolute;
            left: {{ round($cardW * 0.354, 2) }}mm;
            width: {{ round($cardW * 0.504, 2) }}mm;
            overflow: hidden;
        }
        table.badge-field-table {
            width: {{ round($cardW * 0.504, 2) }}mm;
            height: {{ round($cardH * 0.113, 2) }}mm;
            border-collapse: collapse;
        }
        table.badge-field-table td {
            padding: 0;
            height: {{ round($cardH * 0.112, 2) }}mm;
            vertical-align: middle;
            font-weight: bold;
            line-height: 1.05;
            color: #3b0764;
        }
        .field-name {
            top: {{ round($cardH * 0.367, 2) }}mm;
            height: {{ round($cardH * 0.114, 2) }}mm;
            font-size: {{ $nameFont }}pt;
        }
        .field-grade {
            top: {{ round($cardH * 0.499, 2) }}mm;
            height: {{ round($cardH * 0.112, 2) }}mm;
            font-size: {{ $gradeFont }}pt;
        }
        .field-tpq {
            top: {{ round($cardH * 0.630, 2) }}mm;
            height: {{ round($cardH * 0.113, 2) }}mm;
            font-size: {{ $tpqFont }}pt;
        }
        .field-tpq table.badge-field-table td {
            color: #6b21a8;
        }
        .qr-wrap {
            position: absolute;
            top: {{ $qrTop }}mm;
            right: {{ $qrRight }}mm;
            width: {{ $qrBoxSize }}mm;
            text-align: center;
        }
        .qr-box {
            width: {{ $qrBoxSize }}mm;
            height: {{ $qrBoxSize }}mm;
            padding: 0.65mm;
            background: #ffffff;
            border: 0.35mm solid #6b21a8;
            border-radius: 1.4mm;
            text-align: center;
        }
        .qr-box img {
            width: {{ $qrInnerSize }}mm;
            height: {{ $qrInnerSize }}mm;
            display: block;
            margin: 0 auto;
        }
        .code-pill {
            display: inline-block;
            margin-top: 0.5mm;
            padding: 0.25mm 1.1mm;
            background: #ffffff;
            border: 0.25mm solid #a855f7;
            border-radius: 2mm;
            color: #3b0764;
            font-family: 'DejaVu Sans Mono', monospace;
            font-size: {{ $codeFont }}pt;
            font-weight: bold;
            line-height: 1.1;
            white-space: nowrap;
        }
    </style>
</head>
<body>
@foreach($pages as $pageIndex => $pageBadges)
    @php
        $badgeRows = $pageBadges->values()->chunk($cols);
        $isLastPage = $pageIndex === $pages->count() - 1;
    @endphp
    <div class="sheet-page {{ $isLastPage ? 'last-page' : '' }}">
        <table class="badge-grid" cellspacing="0" cellpadding="0">
            @foreach($badgeRows as $rowIdx => $rowBadges)
                <tr>
                    @foreach($rowBadges->values() as $colIdx => $b)
                        @php
                            $padRight = ($colIdx < $cols - 1 && $rowBadges->count() > 1) ? $gapX : 0;
                            $padBottom = ($rowIdx < $badgeRows->count() - 1) ? $gapY : 0;
                        @endphp
                        <td class="badge-cell" style="padding-right: {{ $padRight }}mm; padding-bottom: {{ $padBottom }}mm;">
                            <div class="badge-card">
                                @if($bgDataUri)
                                    <img src="{{ $bgDataUri }}" alt="" class="badge-bg">
                                @endif

                                <div class="badge-field field-name">
                                    <table class="badge-field-table"><tr><td>{{ $b['name'] }}</td></tr></table>
                                </div>

                                <div class="badge-field field-grade">
                                    <table class="badge-field-table"><tr><td>{{ $b['grade'] }}</td></tr></table>
                                </div>

                                <div class="badge-field field-tpq">
                                    <table class="badge-field-table"><tr><td>{{ $b['tpq_badge'] ?? preg_replace('/^TPQ\s+/i', '', $b['group']) }}</td></tr></table>
                                </div>

                                <div class="qr-wrap">
                                    <div class="qr-box">
                                        <img src="{{ $b['qr_png'] }}" alt="{{ $b['code'] }}">
                                    </div>
                                    <div class="code-pill">{{ $b['code'] }}</div>
                                </div>
                            </div>
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </table>
    </div>
@endforeach
</body>
</html>
