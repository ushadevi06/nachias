<!DOCTYPE html>
<html>
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Job Card - {{ $jobCard->job_card_no }}</title>
    <style>
        @page {
            margin-top: 8px;
            margin-bottom: 4px;
            margin-left: 10px;
            margin-right: 10px;
            size: landscape;
        }
        @php
            $tamilFontPath = 'file:///' . ltrim(str_replace('\\', '/', public_path('assets/fonts/NotoSansTamil-Regular.ttf')), '/');
        @endphp
        @font-face {
            font-family: 'NotoSansTamil';
            font-style: normal;
            font-weight: normal;
            src: url('{{ $tamilFontPath }}') format('truetype');
        }
        @font-face {
            font-family: 'NotoSansTamil';
            font-style: normal;
            font-weight: bold;
            src: url('{{ $tamilFontPath }}') format('truetype');
        }
        .tamil-text {
            font-family: 'NotoSansTamil', 'Helvetica', 'Arial', sans-serif !important;
            font-weight: normal !important;
        }
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 7pt;
            margin: 0;
            padding: 0;
            color: #000;
        }
        .table {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }
        .table-bordered th, .table-bordered td {
            border: 0.2pt solid #bbb;
            padding: 1.5px 3px;
            vertical-align: middle;
        }
        .fw-bold {
            font-weight: bold;
        }
        .text-center {
            text-align: center;
        }
        .text-start {
            text-align: left;
        }
        .text-end {
            text-align: right;
        }
        .bg-light {
            background-color: #f8f9fa;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .bg-blue {
            background-color: #2f6fae;
            color: #ffffff;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .header-cell {
            font-weight: bold;
            font-size: 7pt;
        }
        .style-title {
            font-size: 9pt;
            font-weight: bold;
        }
        .urgent-text {
            font-size: 8pt;
            font-weight: bold;
        }
        .small-text {
            font-size: 5pt;
        }
        .art-img {
            max-width: 95pt;
            max-height: 98pt;
            display: block;
            margin: 2px auto;
        }
        .signature-section td {
            height: 10pt;
            font-size: 5.5pt;
            padding: 0.5px 2px !important;
        }
        .job-card-page {
            width: 100%;
        }
    </style>
</head>
<body>
    @php
        if (!isset($artMrpMap)) {
            $artMrpMap = [];
            $allArtNos = [];
            foreach ($jobCard->fabricDetails as $fd) {
                if ($fd->art_no) $allArtNos[] = trim($fd->art_no);
                if ($fd->fg_art_no) $allArtNos[] = trim($fd->fg_art_no);
            }
            $allArtNos = array_values(array_unique(array_filter($allArtNos)));
            if (!empty($allArtNos)) {
                $prices = \App\Models\ItemPrice::where('status', 'Active')
                    ->where(function($q) use ($allArtNos) {
                        $q->whereIn('art_no', $allArtNos);
                        foreach ($allArtNos as $art) {
                            $clean = str_replace([' ', '-'], '', $art);
                            $q->orWhereRaw("REPLACE(REPLACE(art_no, ' ', ''), '-', '') = ?", [$clean]);
                        }
                    })
                    ->orderByRaw("CASE WHEN size = '38' THEN 0 WHEN size IS NULL THEN 1 ELSE 2 END")
                    ->orderBy('effective_from', 'desc')
                    ->get();

                $formatPrice = function($rec) use ($jobCard) {
                    if ($rec) {
                        $val = (float)($rec->selling_price > 0 ? $rec->selling_price : ($rec->mrp ?? 0));
                        if ($val > 0) {
                            return (fmod($val, 1) == 0) ? (string)(int)$val : number_format($val, 2);
                        }
                    }
                    if (!empty($jobCard->mrp) && (float)$jobCard->mrp > 0) {
                        $val = (float)$jobCard->mrp;
                        return (fmod($val, 1) == 0) ? (string)(int)$val : number_format($val, 2);
                    }
                    return '';
                };

                foreach ($allArtNos as $art) {
                    $cleanArt = str_replace([' ', '-'], '', $art);
                    $artPrices = $prices->filter(function($p) use ($art, $cleanArt) {
                        return trim($p->art_no) === $art || str_replace([' ', '-'], '', $p->art_no) === $cleanArt;
                    });

                    $fsPriceRecord = $artPrices->first(function($p) {
                        $code = strtoupper($p->finished_item_code ?? '');
                        return str_ends_with($code, '-FS') || str_ends_with($code, 'FS') || str_ends_with($code, '-F/S') || str_ends_with($code, 'F/S');
                    }) ?: $artPrices->first(function($p) {
                        $code = strtoupper($p->finished_item_code ?? '');
                        return !str_ends_with($code, '-HS') && !str_ends_with($code, 'HS') && !str_ends_with($code, '-H/S') && !str_ends_with($code, 'H/S');
                    });

                    $hsPriceRecord = $artPrices->first(function($p) {
                        $code = strtoupper($p->finished_item_code ?? '');
                        return str_ends_with($code, '-HS') || str_ends_with($code, 'HS') || str_ends_with($code, '-H/S') || str_ends_with($code, 'H/S');
                    }) ?: $artPrices->first(function($p) {
                        $code = strtoupper($p->finished_item_code ?? '');
                        return !str_ends_with($code, '-FS') && !str_ends_with($code, 'FS') && !str_ends_with($code, '-F/S') && !str_ends_with($code, 'F/S');
                    });

                    $artMrpMap[$art] = [
                        'fs' => $formatPrice($fsPriceRecord),
                        'hs' => $formatPrice($hsPriceRecord),
                    ];
                }
            }
        }

        $artDhotiMap = $artDhotiMap ?? [];
        $hasFabric = $jobCard->fabricDetails->contains(function ($detail) use ($artCategoryMap, $artDhotiMap) {
            $trimmedArt = trim($detail->art_no);
            $catId = $artCategoryMap[$trimmedArt] ?? 1;
            return $catId == 1 && empty($artDhotiMap[$trimmedArt]);
        });
        $isCanvas = false;
        if (!$hasFabric && $jobCard->brand && in_array(strtoupper(trim($jobCard->brand->brand_name)), ['CANVAS ACCESSORIES', 'CANVAS ACCESSORIES (CAS)'])) {
            $isCanvas = true;
        }

        $allSizes = [];
        if ($jobCard->sizeRatio && $jobCard->sizeRatio->size) {
            $allSizes = array_values(array_filter(array_map('trim', explode(',', $jobCard->sizeRatio->size))));
        }

        if (empty($allSizes)) {
            $allSizes = $jobCard->cuttingSizeRatios->pluck('size')->unique()->toArray();
        }

        if (!empty($allSizes)) {
            usort($allSizes, function($a, $b) {
                if (is_numeric($a) && is_numeric($b)) {
                    return (float)$a <=> (float)$b;
                }
                return strnatcasecmp($a, $b);
            });
        }

        $activeFs = [];
        $activeHs = [];
        foreach ($jobCard->cuttingSizeRatios as $ratio) {
            if ($ratio->qty_fs > 0)
                $activeFs[] = $ratio->size;
            if ($ratio->qty_hs > 0)
                $activeHs[] = $ratio->size;
        }
        foreach ($jobCard->fabricDetails as $fd) {
            foreach ($fd->quantities as $q) {
                if ($q->qty_fs > 0)
                    $activeFs[] = (string) $q->size;
                if ($q->qty_hs > 0)
                    $activeHs[] = (string) $q->size;
            }
        }
        $sleeveData = is_string($jobCard->sleeve_instances)
            ? json_decode($jobCard->sleeve_instances, true)
            : ($jobCard->sleeve_instances ?? []);
        if (is_array($sleeveData) && isset($sleeveData['instances']) && is_array($sleeveData['instances'])) {
            foreach ($sleeveData['instances'] as $inst) {
                if (!empty($inst['is_empty']) && !empty($inst['empty_sizes']) && is_array($inst['empty_sizes'])) {
                    $type = $inst['type'] ?? '';
                    foreach ($inst['empty_sizes'] as $esz) {
                        if ($type === 'fs') {
                            $activeFs[] = (string) $esz;
                        } elseif ($type === 'hs') {
                            $activeHs[] = (string) $esz;
                        }
                    }
                }
            }
        }
        $activeFs = array_values(array_unique($activeFs));
        if (!empty($activeFs)) {
            usort($activeFs, function($a, $b) {
                if (is_numeric($a) && is_numeric($b)) {
                    return (float)$a <=> (float)$b;
                }
                return strnatcasecmp($a, $b);
            });
        }
        $activeHs = array_values(array_unique($activeHs));
        if (!empty($activeHs)) {
            usort($activeHs, function($a, $b) {
                if (is_numeric($a) && is_numeric($b)) {
                    return (float)$a <=> (float)$b;
                }
                return strnatcasecmp($a, $b);
            });
        }

        if (empty($activeFs) && empty($activeHs)) {
            $activeFs = $allSizes;
        }

        $sleeveInstances = $jobCard->sleeve_instances;
        if (is_string($sleeveInstances)) {
            $sleeveInstances = json_decode($sleeveInstances, true);
        }

        $fsRows = [];
        $hsRows = [];

        if ($sleeveInstances && is_array($sleeveInstances)) {
            if (isset($sleeveInstances['instances']) && is_array($sleeveInstances['instances'])) {
                $valArr = $sleeveInstances['values'] ?? [];
                foreach ($sleeveInstances['instances'] as $inst) {
                    $id = $inst['id'] ?? null;
                    $type = $inst['type'] ?? '';

                    if ($id === null)
                        continue;

                    $isEmptyRow = !empty($inst['is_empty']);
                    $emptySizes = $isEmptyRow && is_array($inst['empty_sizes'] ?? null)
                        ? array_values(array_intersect(array_map('strval', $allSizes), array_map('strval', $inst['empty_sizes'])))
                        : [];

                    if ($isEmptyRow) {
                        if (count($emptySizes) > 0) {
                            $rowItem = ['id' => $id, 'values' => [], 'is_empty' => true, 'empty_sizes' => $emptySizes];
                            if ($type === 'fs')
                                $fsRows[] = $rowItem;
                            elseif ($type === 'hs')
                                $hsRows[] = $rowItem;
                        }
                        continue;
                    }

                    $vals = null;
                    foreach ($valArr as $vk => $vv) {
                        if (abs((float) $vk - (float) $id) < 0.01) {
                            $vals = $vv;
                            break;
                        }
                    }

                    if ($vals) {
                        $hasValue = false;
                        foreach ($allSizes as $s) {
                            $v = $vals[$s] ?? null;
                            if ($v !== '' && $v !== '-' && $v !== null && (int) $v > 0) {
                                $hasValue = true;
                                break;
                            }
                        }
                        if ($hasValue) {
                            if ($type === 'fs')
                                $fsRows[] = ['id' => $id, 'values' => $vals];
                            elseif ($type === 'hs')
                                $hsRows[] = ['id' => $id, 'values' => $vals];
                        }
                    }
                }
            } elseif (isset($sleeveInstances['configs']) && is_array($sleeveInstances['configs'])) {
                $valArr = $sleeveInstances['values'] ?? [];
                foreach ($sleeveInstances['configs'] as $id => $config) {
                    $type = $config['type'] ?? '';
                    $vals = $valArr[$id] ?? [];

                    $hasValue = false;
                    foreach ($allSizes as $s) {
                        $v = $vals[$s] ?? null;
                        if ($v !== '' && $v !== '-' && $v !== null && (int) $v > 0) {
                            $hasValue = true;
                            break;
                        }
                    }
                    if ($hasValue) {
                        if ($type === 'fs')
                            $fsRows[] = ['id' => $id, 'values' => $vals];
                        elseif ($type === 'hs')
                            $hsRows[] = ['id' => $id, 'values' => $vals];
                    }
                }
            } elseif (isset($sleeveInstances['fs']) || isset($sleeveInstances['hs'])) {
                $rawFs = $sleeveInstances['fs'] ?? [];
                $rawHs = $sleeveInstances['hs'] ?? [];
                foreach ($rawFs as $id => $vals) {
                    $hasValue = false;
                    foreach ($allSizes as $s) {
                        $v = $vals[$s] ?? null;
                        if ($v !== '' && $v !== '-' && $v !== null && (int) $v > 0) {
                            $hasValue = true;
                            break;
                        }
                    }
                    if ($hasValue)
                        $fsRows[] = ['id' => $id, 'values' => $vals];
                }
                foreach ($rawHs as $id => $vals) {
                    $hasValue = false;
                    foreach ($allSizes as $s) {
                        $v = $vals[$s] ?? null;
                        if ($v !== '' && $v !== '-' && $v !== null && (int) $v > 0) {
                            $hasValue = true;
                            break;
                        }
                    }
                    if ($hasValue)
                        $hsRows[] = ['id' => $id, 'values' => $vals];
                }
            }
        }

        $fabricDetails = $jobCard->fabricDetails->filter(function ($detail) use ($artCategoryMap, $artDhotiMap, $isCanvas) {
            $trimmedArt = trim($detail->art_no);
            if ($isCanvas) {
                return true;
            }
            $catId = $artCategoryMap[$trimmedArt] ?? 1;
            return $catId == 1 && empty($artDhotiMap[$trimmedArt]);
        });

        $fabricImageSrcMap = [];
        foreach ($fabricDetails as $detail) {
            $imageSrc = '';
            $artNo = trim((string) ($detail->art_no ?? ''));
            
            // 1. Try Job Card Entry Image First (Highest Priority)
            $jobCardImage = $jobCard->images->where('art_no', $artNo)->first();
            if ($jobCardImage && !empty($jobCardImage->image)) {
                $imagePath = public_path($jobCardImage->image);
                if (file_exists($imagePath)) {
                    $extension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
                    $mimeType = match ($extension) {
                        'jpg', 'jpeg' => 'image/jpeg',
                        'png' => 'image/png',
                        'webp' => 'image/webp',
                        default => null,
                    };
                    if ($mimeType) {
                        $imageSrc = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($imagePath));
                    }
                }
            }

            // 2. Fallback to GRN Entry Image if Job Card Image not found
            if ($imageSrc === '') {
                $imageFile = trim((string) ($detail->grn_image ?? ''));
                if ($imageFile !== '') {
                    $imagePath = public_path('uploads/grn_items/' . $imageFile);
                    if (file_exists($imagePath)) {
                        $extension = strtolower(pathinfo($imagePath, PATHINFO_EXTENSION));
                        $mimeType = match ($extension) {
                            'jpg', 'jpeg' => 'image/jpeg',
                            'png' => 'image/png',
                            'webp' => 'image/webp',
                            default => null,
                        };
                        if ($mimeType) {
                            $imageSrc = 'data:' . $mimeType . ';base64,' . base64_encode(file_get_contents($imagePath));
                        }
                    }
                }
            }

            $fabricImageSrcMap[$detail->id] = $imageSrc;
        }

        $allLayMarks = [];
        $firstFabric = $fabricDetails->first();
        if ($firstFabric) {
            $allLayMarks = $firstFabric->layMarks;
        }

        $logoPath = public_path('assets/images/jc_logo.png');
        $logoSrc = file_exists($logoPath) ? 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath)) : '';

        $favPath = public_path('assets/images/fav.jpeg');
        $favSrc = file_exists($favPath) ? 'data:image/jpeg;base64,' . base64_encode(file_get_contents($favPath)) : '';

        $issueDate = $jobCard->job_card_date ? \Carbon\Carbon::parse($jobCard->job_card_date) : null;
        $deliveryDate = $jobCard->delivery_date ? \Carbon\Carbon::parse($jobCard->delivery_date) : null;

        $pDates = ['d1' => '', 'd2' => '', 'd3' => '', 'd4' => '', 'd5' => '', 'd6' => ''];

        if ($issueDate && $deliveryDate) {
            $totalDays = max(1, $issueDate->diffInDays($deliveryDate));

            $pDates['d1'] = $issueDate->format('d-m-Y');
            $pDates['d2'] = $issueDate->copy()->addDays(round($totalDays * 0.28))->format('d-m-Y');
            $pDates['d3'] = $issueDate->copy()->addDays(round($totalDays * 0.50))->format('d-m-Y');
            $pDates['d4'] = $issueDate->copy()->addDays(round($totalDays * 0.71))->format('d-m-Y');
            $pDates['d5'] = $issueDate->copy()->addDays(round($totalDays * 0.85))->format('d-m-Y');
            $pDates['d6'] = $deliveryDate->format('d-m-Y');
        }

        $fabricChunks = $fabricDetails->count() > 0 ? $fabricDetails->chunk(6) : collect([collect([])]);
        $totalPages = $fabricChunks->count();
    @endphp

    @foreach($fabricChunks as $chunkIndex => $chunk)
        <div class="job-card-page" style="{{ !$loop->last ? 'page-break-after: always;' : '' }}">
            
            {{-- 1. TOP HEADER TABLE --}}
            <table class="table table-bordered">
                <tr>
                    <td rowspan="2" style="width: 15%;" class="text-center">
                        @if($logoSrc)
                            <img src="{{ $logoSrc }}" style="max-width: 100%; max-height: 22pt;">
                        @endif
                    </td>
                    <td class="text-center fw-bold bg-light" style="width: 10%;">SEASON CODE</td>
                    <td colspan="4" class="text-center fw-bold" style="font-size: 10pt;">
                        JOB CARD
                    </td>
                    <td colspan="2" class="text-center fw-bold bg-light" style="width: 25%;">JOB CARD TYPE</td>
                    <td class="text-center bg-blue urgent-text" style="width: 10%;">{{ strtoupper($jobCard->job_card_type ?? 'Regular') }}</td>
                </tr>
                <tr>
                    <td class="text-center fw-bold" style="font-size: 8pt;">{{ $jobCard->season->name ?? '-' }}</td>
                    <td colspan="4" class="text-center style-title">
                        {{ strtoupper($jobCard->brand->brand_name ?? '') }} 
                    </td>
                    <td class="text-center fw-bold" style="width: 10%;">LOGO</td>
                    <td class="text-center fw-bold" style="width: 15%;">
                        POCKET @if($favSrc) <img src="{{ $favSrc }}" style="height: 10pt; vertical-align: middle; margin-top: 4px;"> @endif CENTER
                    </td>
                    <td class="text-center small-text">MARK CHECKER'S<br>SIGN</td>
                </tr>
            </table>

            {{-- 2. CUTTING META TABLE --}}
            <table class="table table-bordered" style="margin-top: -0.5pt;">
                <tr>
                    <td class="fw-bold" style="width: 8%; font-size: 8px;">CUTTING NO</td>
                    <td style="width: 12%; font-size: 14px;" class="fw-bold">{{ $jobCard->job_card_no }}</td>
                    <td class="bg-light fw-bold" style="width: 5%; font-size: 8px;">FIT</td>
                    <td class="text-center fw-bold" style="width: 15%; font-size: 9px;">{{ strtoupper($jobCard->fit->fit_name ?? 'CROSS') }}</td>
                    <td class="bg-light fw-bold" style="width: 6%; font-size: 8px;">CUFF</td>
                    <td class="text-center fw-bold" style="width: 10%; font-size: 9px;">{{ strtoupper($jobCard->cuffType->cuff_type_name ?? 'CROSS') }}</td>
                    <td class="fw-bold" style="width: 12%; font-size: 8px;">CUTTING MASTER</td>
                    <td style="width: 10%; font-size: 9px;">{{ $jobCard->cuttingMaster->name ?? '' }}</td>
                </tr>
                <tr>
                    <td class="fw-bold" style="font-size: 8px;">ISSUE DATE</td>
                    <td style="font-size: 9px;" class="fw-bold">{{ $jobCard->job_card_date ? date('d-m-Y', strtotime($jobCard->job_card_date)) : '' }}</td>
                    <td class="bg-light fw-bold" style="font-size: 8px;">N.PATTI</td>
                    <td class="text-center fw-bold" style="font-size: 9px;">{{ strtoupper($jobCard->pattiType->patti_type_name ?? 'CROSS') }}</td>
                    <td class="bg-light fw-bold" style="font-size: 8px;">POCKET</td>
                    <td class="text-center fw-bold" style="font-size: 9px;">{{ strtoupper($jobCard->pocketType->pocket_type_name ?? 'CROSS') }}</td>
                    <td class="fw-bold" style="font-size: 8px;">CUTTING DATE</td>
                    <td class="fw-bold text-end" style="font-size: 9px;">H.O / D.C /NO</td>
                </tr>
                <tr>
                    <td class="fw-bold" style="font-size: 8px;">DELIVERY DATE</td>
                    <td style="font-size: 9px;" class="fw-bold">{{ $jobCard->delivery_date ? date('d-m-Y', strtotime($jobCard->delivery_date)) : '' }}</td>
                    <td class="bg-light fw-bold" style="font-size: 8px;">COLLAR</td>
                    <td class="text-center fw-bold" style="font-size: 9px;">{{ strtoupper($jobCard->collarType->collar_type_name ?? 'CROSS') }}</td>
                    <td class="bg-light fw-bold" style="font-size: 8px;">BOT.CUT</td>
                    <td class="text-center fw-bold" style="font-size: 9px;">{{ strtoupper($jobCard->bottomCut->bottom_cut_name ?? 'CROSS') }}</td>
                    <td class="fw-bold" style="font-size: 8px;">CUTTING ISSUE UNIT</td>
                    <td style="font-size: 9px;">{{ $jobCard->cuttingIssueUnitMapping->name ?? $jobCard->cutting_issue_unit }}</td>
                </tr>
            </table>

            {{-- 3. CUTTING SIZE RATIO & CUTTING MARK TABLE --}}
            <table class="table table-bordered" style="margin-top: 1pt;">
                <colgroup>
                    <col style="width: 8%;">
                    <col style="width: 12%;">
                    <col style="width: 8%;">
                    @foreach($allSizes as $s)
                        <col style="width: {{ 32 / (count($allSizes) ?: 1) }}%;">
                    @endforeach
                    <col style="width: 10%;">
                    <col style="width: 8%;">
                    <col style="width: 10%;">
                    <col style="width: 12%;">
                </colgroup>
                <tr>
                    <td class="fw-bold" style="width: 8%; font-size: 8px;">WITHIN DAYS</td>
                    <td style="width: 12%; font-size: 9px;">{{ $jobCard->no_of_days ?? '' }}</td>
                    <td colspan="{{ count($allSizes) + 1 }}" class="text-center fw-bold bg-light" style="width: 40%; font-size: 9px;">CUTTING SIZE RATIO</td>
                    <td colspan="3" class="text-center fw-bold bg-light" style="width: 28%; font-size: 9px;">{{ $isCanvas ? '' : 'CUTTING MARK' }}</td>
                    <td class="fw-bold text-end" style="width: 12%; font-size: 9px;">H.O / D.C /DATE</td>
                </tr>
                @php 
                    $hasFsFallback = false;
                    $hasHsFallback = false;
                    foreach ($allSizes as $s) {
                        $ratio = $jobCard->cuttingSizeRatios->where('size', $s)->first();
                        if ($ratio && (int) ($ratio->qty_fs ?? 0) > 0) $hasFsFallback = true;
                        if (!$isCanvas && $ratio && (int) ($ratio->qty_hs ?? 0) > 0) $hasHsFallback = true;
                    }
                    $fsRenderedCount = count($fsRows) > 0 ? count($fsRows) : ($hasFsFallback ? 1 : 0);
                    $hsRenderedCount = !$isCanvas ? (count($hsRows) > 0 ? count($hsRows) : ($hasHsFallback ? 1 : 0)) : 0;
                    $rowsRendered = $fsRenderedCount + $hsRenderedCount;
                    $totalRatioRows = max(4, $rowsRendered) + 1;
                    $sidebarRowspan = $totalRatioRows + 2;
                    $currentRow = 0;
                    $layMarksRendered = false;
                @endphp
                <tr>
                    <td class="fw-bold" style="font-size:8px;">WIDTH</td>
                    <td class="text-start" style="font-size:9px;">{{ $jobCard->fabricSize->width ?? ($jobCard->width ?: '-') }}</td>
                    <td class="text-center fw-bold bg-light" style="width: 8%;">SIZE</td>
                    @foreach($allSizes as $s)
                        <td class="text-center fw-bold" style="width: {{ 32 / (count($allSizes) ?: 1) }}%;">{{ $s }}</td>
                    @endforeach
                    <td class="text-center fw-bold bg-light" style="width: 10%;">{{ $isCanvas ? '' : 'SIZE' }}</td>
                    <td class="text-center fw-bold bg-light" style="width: 8%;">{{ $isCanvas ? '' : 'S.TYPE' }}</td>
                    <td class="text-center fw-bold bg-light" style="width: 10%;">{{ $isCanvas ? '' : 'MARK' }}</td>
                    @php $currentRow++; @endphp
                    <td class="text-center">{{ $currentRow === 3 ? 'UNIT D.C NO' : '' }}</td>
                </tr>

                @if(count($fsRows) > 0)
                    @foreach($fsRows as $fIdx => $row)
                    <tr>
                        @if($fIdx === 0)
                            <td class="fw-bold" rowspan="{{ count($fsRows) }}"></td>
                            <td rowspan="{{ count($fsRows) }}" class="text-center">&nbsp;</td>
                        @endif
                        <td class="text-center fw-bold bg-light">{{ $isCanvas ? 'QUANTITY' : 'QTY - F/S' }}</td>
                        @if(!empty($row['is_empty']) && !empty($row['empty_sizes']))
                            @php
                                $selectedIndices = [];
                                foreach ($allSizes as $sIdx => $sz) {
                                    if (in_array((string) $sz, $row['empty_sizes'], true)) {
                                        $selectedIndices[] = $sIdx;
                                    }
                                }
                                $minIdx = min($selectedIndices);
                                $maxIdx = max($selectedIndices);
                                $isContiguous = (count($selectedIndices) === ($maxIdx - $minIdx + 1));
                                $emptyText = implode(',', $row['empty_sizes']) . ' F/S';
                            @endphp
                            @if($isContiguous)
                                @for($sIdx = 0; $sIdx < $minIdx; $sIdx++)
                                    <td class="text-center">-</td>
                                @endfor
                                <td colspan="{{ count($selectedIndices) }}" class="text-center fw-bold">{{ $emptyText }} <span class="tamil-text">காலி பண்ணவும்</span></td>
                                @for($sIdx = $maxIdx + 1; $sIdx < count($allSizes); $sIdx++)
                                    <td class="text-center">-</td>
                                @endfor
                            @else
                                <td colspan="{{ count($allSizes) }}" class="text-center fw-bold">{{ $emptyText }} <span class="tamil-text">காலி பண்ணவும்</span></td>
                            @endif
                        @else
                            @foreach($allSizes as $s)
                                <td class="text-center">
                                    {{ (isset($row['values'][$s]) && $row['values'][$s] != '' && $row['values'][$s] != '-' && (int)$row['values'][$s] > 0) ? (int) $row['values'][$s] : '' }}
                                </td>
                            @endforeach
                        @endif
                        @if(!$layMarksRendered)
                            @php $layMarksRendered = true; @endphp
                            <td rowspan="{{ $totalRatioRows }}" colspan="3" style="padding: 0; vertical-align:top;">
                                <table class="table table-bordered mb-0" style="border: none;">
                                    @if(!$isCanvas)
                                    @for($i = 0; $i < count($allLayMarks); $i++)
                                        @php $lm = $allLayMarks[$i] ?? null; @endphp
                                        @if($lm)
                                            <tr>
                                                <td class="text-center" style="width: 35%; font-size: 8px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ is_array($lm->sizes) ? implode(',', $lm->sizes) : $lm->sizes }}
                                                </td>
                                                <td class="text-center" style="width: 30%; font-size: 8px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ $lm->sleeve_type ?? $lm->sleeve ?? 'F/S' }}
                                                </td>
                                                <td class="text-center" style="width: 35%; font-size: 8px; border: none; border-bottom: 0.5px solid #ddd;">
                                                    {{ $lm->lay_mark_meter }}
                                                </td>
                                            </tr>
                                        @endif
                                    @endfor
                                    @endif
                                </table>
                            </td>
                        @endif
                        @php $currentRow++; @endphp
                        <td class="text-center fw-bold" style="font-size: 8px;">{{ $currentRow === 3 ? 'UNIT D.C NO' : '' }}</td>
                    </tr>
                    @endforeach
                @elseif($hasFsFallback)
                    <tr>
                        <td class="fw-bold"></td>
                        <td class="text-center">&nbsp;</td>
                        <td class="text-center fw-bold bg-light">{{ $isCanvas ? 'QUANTITY' : 'QTY - F/S' }}</td>
                        @foreach($allSizes as $s)
                            @php $ratio = $jobCard->cuttingSizeRatios->where('size', $s)->first(); @endphp
                            <td class="text-center">{{ ($ratio && (int)$ratio->qty_fs > 0) ? (int) $ratio->qty_fs : '' }}</td>
                        @endforeach
                        @if(!$layMarksRendered)
                            @php $layMarksRendered = true; @endphp
                            <td rowspan="{{ $totalRatioRows }}" colspan="3" style="padding: 0; vertical-align:top;">
                                <table class="table table-bordered mb-0" style="border: none;">
                                    @if(!$isCanvas)
                                    @for($i = 0; $i < count($allLayMarks); $i++)
                                        @php $lm = $allLayMarks[$i] ?? null; @endphp
                                        @if($lm)
                                            <tr style="height:15px;">
                                                <td class="text-center" style="width: 35%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ is_array($lm->sizes) ? implode(',', $lm->sizes) : $lm->sizes }}
                                                </td>
                                                <td class="text-center" style="width: 30%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ $lm->sleeve_type ?? $lm->sleeve ?? 'F/S' }}
                                                </td>
                                                <td class="text-center" style="width: 35%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd;">
                                                    {{ $lm->lay_mark_meter }}
                                                </td>
                                            </tr>
                                        @endif
                                    @endfor
                                    @endif
                                </table>
                            </td>
                        @endif
                        @php $currentRow++; @endphp
                        <td class="text-center fw-bold" style="font-size: 7px;">{{ $currentRow === 3 ? 'UNIT D.C NO' : '' }}</td>
                    </tr>
                @endif

                @if(!$isCanvas)
                @if(count($hsRows) > 0)
                    @foreach($hsRows as $hIdx => $row)
                    <tr>
                        @if($hIdx === 0)
                            <td class="fw-bold" rowspan="{{ count($hsRows) }}"></td>
                            <td rowspan="{{ count($hsRows) }}" class="text-center">&nbsp;</td>
                        @endif
                        <td class="text-center fw-bold bg-light">QTY - H/S</td>
                        @if(!empty($row['is_empty']) && !empty($row['empty_sizes']))
                            @php
                                $selectedIndices = [];
                                foreach ($allSizes as $sIdx => $sz) {
                                    if (in_array((string) $sz, $row['empty_sizes'], true)) {
                                        $selectedIndices[] = $sIdx;
                                    }
                                }
                                $minIdx = min($selectedIndices);
                                $maxIdx = max($selectedIndices);
                                $isContiguous = (count($selectedIndices) === ($maxIdx - $minIdx + 1));
                                $emptyText = implode(',', $row['empty_sizes']) . ' H/S';
                            @endphp
                            @if($isContiguous)
                                @for($sIdx = 0; $sIdx < $minIdx; $sIdx++)
                                    <td class="text-center">-</td>
                                @endfor
                                <td colspan="{{ count($selectedIndices) }}" class="text-center fw-bold">{{ $emptyText }} <span class="tamil-text">காலி பண்ணவும்</span></td>
                                @for($sIdx = $maxIdx + 1; $sIdx < count($allSizes); $sIdx++)
                                    <td class="text-center">-</td>
                                @endfor
                            @else
                                <td colspan="{{ count($allSizes) }}" class="text-center fw-bold">{{ $emptyText }} <span class="tamil-text">காலி பண்ணவும்</span></td>
                            @endif
                        @else
                            @foreach($allSizes as $s)
                                <td class="text-center">
                                    {{ (isset($row['values'][$s]) && $row['values'][$s] != '' && $row['values'][$s] != '-' && (int)$row['values'][$s] > 0) ? (int) $row['values'][$s] : '' }}
                                </td>
                            @endforeach
                        @endif
                        @if(!$layMarksRendered)
                            @php $layMarksRendered = true; @endphp
                            <td rowspan="{{ $totalRatioRows }}" colspan="3" style="padding: 0; vertical-align:top;">
                                <table class="table table-bordered mb-0" style="border: none;">
                                    @for($i = 0; $i < count($allLayMarks); $i++)
                                        @php $lm = $allLayMarks[$i] ?? null; @endphp
                                        @if($lm)
                                            <tr style="height:15px;">
                                                <td class="text-center" style="width: 35%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ is_array($lm->sizes) ? implode(',', $lm->sizes) : $lm->sizes }}
                                                </td>
                                                <td class="text-center" style="width: 30%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ $lm->sleeve_type ?? $lm->sleeve ?? 'F/S' }}
                                                </td>
                                                <td class="text-center" style="width: 35%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd;">
                                                    {{ $lm->lay_mark_meter }}
                                                </td>
                                            </tr>
                                        @endif
                                    @endfor
                                </table>
                            </td>
                        @endif
                        @php $currentRow++; @endphp
                        <td class="text-center fw-bold" style="font-size: 7px;">{{ $currentRow === 3 ? 'UNIT D.C NO' : '' }}</td>
                    </tr>
                    @endforeach
                @elseif($hasHsFallback)
                    <tr>
                        <td class="fw-bold"></td>
                        <td class="text-center">&nbsp;</td>
                        <td class="text-center fw-bold bg-light">QTY - H/S</td>
                        @foreach($allSizes as $s)
                            @php $ratio = $jobCard->cuttingSizeRatios->where('size', $s)->first(); @endphp
                            <td class="text-center">{{ ($ratio && (int)$ratio->qty_hs > 0) ? (int) $ratio->qty_hs : '' }}</td>
                        @endforeach
                        @if(!$layMarksRendered)
                            @php $layMarksRendered = true; @endphp
                            <td rowspan="{{ $totalRatioRows }}" colspan="3" style="padding: 0; vertical-align:top;">
                                <table class="table table-bordered mb-0" style="border: none;">
                                    @for($i = 0; $i < count($allLayMarks); $i++)
                                        @php $lm = $allLayMarks[$i] ?? null; @endphp
                                        @if($lm)
                                            <tr style="height:15px;">
                                                <td class="text-center" style="width: 35%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ is_array($lm->sizes) ? implode(',', $lm->sizes) : $lm->sizes }}
                                                </td>
                                                <td class="text-center" style="width: 30%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ $lm->sleeve_type ?? $lm->sleeve ?? 'F/S' }}
                                                </td>
                                                <td class="text-center" style="width: 35%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd;">
                                                    {{ $lm->lay_mark_meter }}
                                                </td>
                                            </tr>
                                        @endif
                                    @endfor
                                </table>
                            </td>
                        @endif
                        @php $currentRow++; @endphp
                        <td class="text-center fw-bold" style="font-size: 7px;">{{ $currentRow === 3 ? 'UNIT D.C NO' : '' }}</td>
                    </tr>
                @endif
                @endif

                @for($i = $rowsRendered; $i < 4; $i++)
                    <tr style="height: 14pt;">
                        <td class="fw-bold">&nbsp;</td>
                        <td class="text-center">&nbsp;</td>
                        <td class="text-center fw-bold bg-light">&nbsp;</td>
                        @foreach($allSizes as $s)
                            <td>&nbsp;</td>
                        @endforeach
                        @if(!$layMarksRendered)
                            @php $layMarksRendered = true; @endphp
                            <td rowspan="{{ $totalRatioRows }}" colspan="3" style="padding: 0; vertical-align:top;">
                                <table class="table table-bordered mb-0" style="border: none;">
                                    @if(!$isCanvas)
                                    @for($j = 0; $j < count($allLayMarks); $j++)
                                        @php $lm = $allLayMarks[$j] ?? null; @endphp
                                        @if($lm)
                                            <tr style="height:15px;">
                                                <td class="text-center" style="width: 35%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ is_array($lm->sizes) ? implode(',', $lm->sizes) : $lm->sizes }}
                                                </td>
                                                <td class="text-center" style="width: 30%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd; border-right: 0.5px solid #ddd;">
                                                    {{ $lm->sleeve_type ?? $lm->sleeve ?? 'F/S' }}
                                                </td>
                                                <td class="text-center" style="width: 35%; font-size: 7px; border: none; border-bottom: 0.5px solid #ddd;">
                                                    {{ $lm->lay_mark_meter }}
                                                </td>
                                            </tr>
                                        @endif
                                    @endfor
                                    @endif
                                </table>
                            </td>
                        @endif
                        @php $currentRow++; @endphp
                        <td class="text-center fw-bold" style="font-size: 7px;">{{ $currentRow === 3 ? 'UNIT D.C NO' : '' }}</td>
                    </tr>
                @endfor

                <tr>
                    <td class="fw-bold"></td>
                    <td class="text-center">&nbsp;</td>
                    <td colspan="{{ count($allSizes) + 1 }}"></td>
                    @php $currentRow++; @endphp
                    <td class="text-center fw-bold" style="font-size: 7px;">{{ $currentRow === 3 ? 'UNIT D.C NO' : '' }}</td>
                </tr>
            </table>

            {{-- 4. FABRIC IMAGES & SPECS TABLE (Chunk of 6) --}}
            <table class="table table-bordered" style="margin-top: 1pt; table-layout: fixed; width: 100%;">
                <tr style="height: 100pt;">
                    <td class="bg-light fw-bold" style="width: 16%; height: 100pt; vertical-align: middle;">IMAGE</td>
                    @foreach($chunk as $detail)
                        @php $imageSrc = $fabricImageSrcMap[$detail->id] ?? ''; @endphp
                        <td class="text-center" style="width: 14%; height: 100pt; vertical-align: middle; padding: 2px;">
                            @if($imageSrc)
                                <img src="{{ $imageSrc }}" alt="GRN Image" class="art-img">
                            @else
                                <div style="height: 98pt; width: 100%;"></div>
                            @endif
                        </td>
                    @endforeach
                    @for($i = $chunk->count(); $i < 6; $i++)
                        <td style="width: 14%; height: 100pt; vertical-align: middle; padding: 2px;"><div style="height: 98pt; width: 100%;"></div></td>
                    @endfor
                </tr>
                <tr>
                    <td class="bg-light fw-bold" style="font-size:8px;">ART NO</td>
                    @php
                        $formatArtDisplay = function ($val) {
                            $str = trim((string) $val);
                            if (str_starts_with($str, '{')) {
                                $decoded = json_decode($str, true);
                                if (is_array($decoded) && !empty($decoded)) {
                                    $cleaned = [];
                                    foreach ($decoded as $sz => $txt) {
                                        $t = preg_replace('/^\s*' . preg_quote((string) $sz, '/') . '\s+/i', '', trim((string) $txt));
                                        $cleaned[] = $t !== '' ? $t : trim((string) $txt);
                                    }
                                    $unique = array_values(array_unique($cleaned));
                                    if (count($unique) === 1) {
                                        return $unique[0];
                                    }
                                    $parts = [];
                                    foreach ($decoded as $sz => $txt) {
                                        $parts[] = $sz . ': ' . trim((string) $txt);
                                    }
                                    return implode(', ', $parts);
                                }
                            }
                            return $str;
                        };
                    @endphp
                    @foreach($chunk as $detail)
                        <td class="text-center fw-bold" style="font-size: 12px;">
                            {{ $formatArtDisplay(!empty($detail->fg_art_no) ? $detail->fg_art_no : $detail->art_no) }}
                        </td>
                    @endforeach
                    @for($i = $chunk->count(); $i < 6; $i++) <td></td> @endfor
                </tr>
                <tr>
                    <td class="bg-light fw-bold">WIDTH</td>
                    @foreach($chunk as $detail)
                        <td class="text-center">{{ $detail->fabricSize->width ?? ($detail->width ?: '-') }}</td>
                    @endforeach
                    @for($i = $chunk->count(); $i < 6; $i++) <td></td> @endfor
                </tr>
                <tr>
                    <td class="bg-light fw-bold">ISSUE METER</td>
                    @foreach($chunk as $detail)
                        <td class="text-center">{{ $detail->mtr ?: '-' }}</td>
                    @endforeach
                    @for($i = $chunk->count(); $i < 6; $i++) <td></td> @endfor
                </tr>
                @php
                    $isCanvas = (!$hasFabric && isset($jobCard->brand) && stripos($jobCard->brand->brand_name ?? '', 'CANVAS') !== false);
                @endphp
                @if(!$isCanvas)
                <tr>
                    <td class="bg-light fw-bold">IN/OUT</td>
                    @foreach($chunk as $detail)
                        <td class="text-center">{{ $detail->in_out ?: '-' }}</td>
                    @endforeach
                    @for($i = $chunk->count(); $i < 6; $i++) <td></td> @endfor
                </tr>
                <tr>
                    <td class="bg-light fw-bold">N.PATTI</td>
                    @foreach($chunk as $detail)
                        <td class="text-center">{{ $detail->n_patti ?: '-' }}</td>
                    @endforeach
                    @for($i = $chunk->count(); $i < 6; $i++) <td></td> @endfor
                </tr>
                @endif
            </table>

            {{-- 5. QUANTITY BREAKDOWN MATRIX (Chunk of 6) --}}
            @php
                $pdfTotalSizeCols = $isCanvas ? count($activeFs) : (count($activeFs) + count($activeHs));
                $pdfSizeColWidth = round(($isCanvas ? 72 : 70) / max(1, $pdfTotalSizeCols), 2);
            @endphp
            <table class="table table-bordered" style="margin-top: 1pt;">
                <thead>
                    @if($isCanvas)
                    <tr class="bg-light text-center">
                        <th style="width: 13%; text-align: left; padding-left: 4px;">ART NO</th>
                        <th style="width: 8%;">MRP</th>
                        @foreach($activeFs as $s) <th style="width: {{ $pdfSizeColWidth }}%;">{{ $s }}</th> @endforeach
                        <th style="width: 7%;">TOTAL</th>
                    </tr>
                    @else
                    <tr class="bg-light text-center">
                        <th rowspan="2" style="width: 13%; text-align: left; padding-left: 4px;">ART NO</th>
                        <th colspan="2" style="width: 10%;">MRP</th>
                        @if(count($activeFs) > 0)
                        <th colspan="{{ count($activeFs) }}">F/S</th>
                        @endif
                        @if(count($activeHs) > 0)
                        <th colspan="{{ count($activeHs) }}">H/S</th>
                        @endif
                        <th rowspan="2" style="width: 7%;">TOTAL</th>
                    </tr>
                    <tr class="bg-light text-center">
                        <th style="width: 5%;">F/S</th>
                        <th style="width: 5%;">H/S</th>
                        @foreach($activeFs as $s) <th style="width: {{ $pdfSizeColWidth }}%;">{{ $s }}</th> @endforeach
                        @foreach($activeHs as $s) <th style="width: {{ $pdfSizeColWidth }}%;">{{ $s }}</th> @endforeach
                    </tr>
                    @endif
                </thead>
                <tbody>
                    @php 
                        $chunkGrandTotal = 0; 
                        $chunkTotalMtrs = $chunk->sum(function($d) { return (float)($d->mtr ?? 0); });
                    @endphp
                    @foreach($chunk as $detail)
                        @php 
                            $rowTotal = $detail->quantities->sum('total_qty');
                            $chunkGrandTotal += $rowTotal;
                            $detailArtNo = trim(!empty($detail->fg_art_no) ? $detail->fg_art_no : $detail->art_no);
                            $rawArtNo = trim($detail->art_no ?? '');
                            $mrpInfo = $artMrpMap[$detailArtNo] ?? ($artMrpMap[$rawArtNo] ?? null);
                            $fsMrp = $mrpInfo['fs'] ?? '';
                            $hsMrp = $mrpInfo['hs'] ?? '';
                        @endphp
                        <tr class="text-center">
                            <td class="fw-bold" style="text-align: left; padding-left: 4px; font-size: 11px;">
                                {{ $formatArtDisplay(!empty($detail->fg_art_no) ? $detail->fg_art_no : $detail->art_no) }}
                            </td>
                            @if($isCanvas)
                            <td class="fw-bold">{{ $fsMrp !== '' ? $fsMrp : ($hsMrp !== '' ? $hsMrp : '') }}</td>
                            @else
                            <td style="font-size: 7pt;">{{ $fsMrp }}</td>
                            <td style="font-size: 7pt;">{{ $hsMrp }}</td>
                            @endif
                            @foreach($activeFs as $s)
                                @php $q = $detail->quantities->where('size', $s)->first(); @endphp
                                <td>{{ ($q && (float)$q->qty_fs > 0) ? (int) $q->qty_fs : '' }}</td>
                            @endforeach
                            @if(!$isCanvas)
                            @foreach($activeHs as $s)
                                @php $q = $detail->quantities->where('size', $s)->first(); @endphp
                                <td>{{ ($q && (float)$q->qty_hs > 0) ? (int) $q->qty_hs : '' }}</td>
                            @endforeach
                            @endif
                            <td class="fw-bold">{{ (int) $rowTotal }}</td>
                        </tr>

                    @endforeach
                    @for($i = $chunk->count(); $i < 6; $i++)
                        <tr class="text-center">
                            <td>&nbsp;</td>
                            @if($isCanvas)
                            <td>&nbsp;</td>
                            @else
                            <td>&nbsp;</td>
                            <td>&nbsp;</td>
                            @endif
                            @foreach($activeFs as $s)
                                <td>&nbsp;</td>
                            @endforeach
                            @if(!$isCanvas)
                            @foreach($activeHs as $s)
                                <td>&nbsp;</td>
                            @endforeach
                            @endif
                            <td>&nbsp;</td>
                        </tr>
                    @endfor
                    <tr class="bg-light text-center fw-bold">
                        <td colspan="{{ $isCanvas ? 2 : 3 }}" style="text-align: right; padding-right: 8px;">TOTAL</td>
                        @foreach($activeFs as $s)
                            <td>
                                @php
                                    $sumFs = 0;
                                    foreach ($chunk as $detail) {
                                        $trimmedArt = trim($detail->art_no);
                                        $catId = $artCategoryMap[$trimmedArt] ?? 1;
                                        if ($isCanvas || ($catId == 1 && empty($artDhotiMap[$trimmedArt]))) {
                                            $sumFs += $detail->quantities->where('size', $s)->sum('qty_fs');
                                        }
                                    }
                                @endphp
                                {{ $sumFs ?: '' }}
                            </td>
                        @endforeach
                        @if(!$isCanvas)
                        @foreach($activeHs as $s)
                            <td>
                                @php
                                    $sumHs = 0;
                                    foreach ($chunk as $detail) {
                                        $trimmedArt = trim($detail->art_no);
                                        $catId = $artCategoryMap[$trimmedArt] ?? 1;
                                        if ($catId == 1 && empty($artDhotiMap[$trimmedArt])) {
                                            $sumHs += $detail->quantities->where('size', $s)->sum('qty_hs');
                                        }
                                    }
                                @endphp
                                {{ $sumHs ?: '' }}
                            </td>
                        @endforeach
                        @endif
                        <td>{{ (int) $chunkGrandTotal }}</td>
                    </tr>
                </tbody>
            </table>

            {{-- 6. AUTHORISED SIGNATURES & REMARKS FOOTER --}}
            <table class="table table-bordered signature-section" style="margin-top: 2pt; font-size: 6pt; table-layout: fixed;">
                <thead>
                    <tr class="bg-light fw-bold text-center">
                        <td colspan="7" class="text-start" style="vertical-align: middle;">AUTHORISED SIGNATURES</td>
                        <td style="width: 10%; vertical-align: middle;">TOTAL MTRS</td>
                        <td style="width: 8%; vertical-align: middle;">{{ $chunkTotalMtrs > 0 ? (fmod($chunkTotalMtrs, 1) == 0 ? (int)$chunkTotalMtrs : number_format($chunkTotalMtrs, 2)) : '-' }}</td>
                        <td style="width: 16%; vertical-align: middle;" class="text-start">REMARKS:</td>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="bg-light fw-bold text-center" style="width: 10%;">SECTION</td>
                        <td class="bg-light fw-bold text-center" style="width: 14%;">INCHARGE SIGN</td>
                        <td class="bg-light fw-bold text-center" style="width: 8%;">PLANING DATE</td>
                        <td class="bg-light fw-bold text-center" style="width: 10%;">SECTION</td>
                        <td class="bg-light fw-bold text-center" style="width: 14%;">INCHARGE SIGN</td>
                        <td class="bg-light fw-bold text-center" style="width: 8%;">DATE</td>
                        <td class="bg-light fw-bold" style="width: 10%;">SECTION</td>
                        <td class="bg-light fw-bold" style="width: 14%;">INCHARGE SIGN</td>
                        <td class="bg-light fw-bold" style="width: 8%;">DATE</td>
                        <!-- Remarks Grid Cell -->
                        <td rowspan="8" class="text-start" style="vertical-align: top; width: 16%; padding: 3px 4px; word-wrap: break-word; white-space: pre-wrap;">{{ $jobCard->remarks ?? '' }}</td>
                    </tr>
                    <tr class="text-center">
                        <td class="text-start">PURCHASE</td><td></td><td rowspan="2" class="fw-bold">{{ $pDates['d1'] }}</td>
                        <td class="text-start">READY</td><td></td><td rowspan="2" class="fw-bold">{{ $pDates['d3'] }}</td>
                        <td class="text-start">FINAL FINISH RECD</td><td rowspan="4"></td><td rowspan="4" class="fw-bold">{{ $pDates['d6'] }}</td>
                    </tr>
                    <tr class="text-center">
                        <td class="text-start">FABRIC STORE</td><td></td>
                        <td class="text-start">READY STORE</td><td></td>
                        <td class="text-start">IRONING</td>
                    </tr>
                    <tr class="text-center">
                        <td class="text-start">CUTTING</td><td></td><td rowspan="2" class="fw-bold">{{ $pDates['d2'] }}</td>
                        <td class="text-start">ASSEMBLE</td><td></td><td rowspan="2" class="fw-bold">{{ $pDates['d4'] }}</td>
                        <td class="text-start">PACKING</td>
                    </tr>
                    <tr class="text-center">
                        <td class="text-start">FUSING & LOGO</td><td></td>
                        <td class="text-start">ASSEMBLE STORE</td><td></td>
                        <td class="text-start">DELIVERY</td>
                    </tr>
                    <tr class="text-center">
                        <td class="text-start">CUTTING SEND BY</td><td></td><td></td>
                        <td class="text-start">KAJA & BUTTON</td><td></td><td rowspan="3" class="fw-bold">{{ $pDates['d5'] }}</td>
                        <td class="text-start">F.G STORE</td><td></td><td></td>
                    </tr>
                    <tr class="text-center">
                        <td class="text-start">CUTTING RECD BY</td><td></td><td></td>
                        <td class="text-start">TRIM & CHECK</td><td></td>
                        <td></td><td></td><td></td>
                    </tr>
                    <tr class="text-center">
                        <td class="text-start">UNIT INCHARGE</td><td></td><td></td>
                        <td class="text-start">PRO SEND</td><td></td>
                        <td></td><td></td><td></td>
                    </tr>
                </tbody>
            </table>
            
            <div style="margin-top: 2pt; font-weight: bold; font-size: 6.5pt;">
                MANDATORY : Please put your signature once you have completed your SYSTEM ENTRY
            </div>

            @if(!$loop->last)
            <div style="margin-top: 3pt; text-align: right; font-size: 7pt; font-weight: bold; color: #333;">
                Continue to page {{ $loop->index + 2 }} &rarr;
            </div>
            @endif

        </div>
    @endforeach

    @if(isset($is_print) && $is_print)
        <script>
            window.onload = function() {
                window.print();
            };
        </script>
    @endif
</body>
</html>
