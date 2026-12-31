<table>
    <thead>
        <tr>
            <th colspan="8" style="font-size: 14px; font-weight: bold; text-align: left; background-color: #ffffff; color: #0f172a;">
                NACHIAS | {{ strtoupper($title) }}
            </th>
        </tr>
        <tr>
            <th colspan="8" style="font-size: 10px; text-align: left; background-color: #ffffff; color: #475569;">
                Period:
                @if(($meta['from_date'] ?? '') === ($meta['to_date'] ?? ''))
                    {{ $meta['from_date'] ?? '-' }}
                @else
                    {{ $meta['from_date'] ?? '-' }} to {{ $meta['to_date'] ?? '-' }}
                @endif
                | Stage: {{ $meta['stage_name'] ?? 'CUTTING' }}
                @if(!empty($filters['search']))
                    | Search: {{ $filters['search'] }}
                @endif
                | Generated: {{ date('d-m-Y h:i A') }}
            </th>
        </tr>
        <tr>
            <th colspan="8" style="font-size: 10px; text-align: left; background-color: #f8fafc; color: #0f172a;">
                Employees: {{ $meta['total_employees'] ?? 0 }}
                | Working Hours: {{ $meta['total_hours'] ?? '0.0' }}
                | Plan Qty: {{ $meta['total_plan'] ?? 0 }}
                | Issue Qty: {{ $meta['total_issue'] ?? 0 }}
                | Finish Qty: {{ $meta['total_finish'] ?? 0 }}
                | Pending Qty: {{ $meta['total_pending'] ?? 0 }}
                | Target Qty: {{ $meta['total_target'] ?? '-' }}
                @if(!empty($meta['target_status_key']) && $meta['target_status_key'] !== 'none')
                    ({{ $meta['target_status'] }} - {{ $meta['target_pct'] }}%)
                @endif
            </th>
        </tr>
        <tr>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">C.NO</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">BRAND</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">STYLE</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">QTY</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">HRS</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">ISSUE</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">FINISH</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">PENDING</th>
        </tr>
    </thead>
    <tbody>
        @forelse($groups as $g)
            @php
                $empGroups = !empty($g['employees'])
                    ? $g['employees']
                    : [['employee' => $g['employee'] ?? '', 'items' => $g['items'] ?? [], 'total_finish_fmt' => $g['total_finish_fmt'] ?? '0']];
            @endphp
            <tr>
                <td colspan="2" style="background-color: #e2e8f0; border: 1px solid #cbd5e1;"></td>
                <td colspan="2" style="background-color: #e2e8f0; color: #0f172a; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">{{ $g['work'] ?? '' }}{{ !empty($g['work_target_label']) ? ' ' . $g['work_target_label'] : '' }}</td>
                <td colspan="4" style="background-color: #e2e8f0; color: #1d4ed8; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">{{ count($empGroups) === 1 ? ($g['employee'] ?? '') : '' }}</td>
            </tr>
            @foreach($empGroups as $eg)
                @if(count($empGroups) > 1)
                    <tr>
                        <td colspan="4" style="background-color: #f1f5f9; border: 1px solid #cbd5e1;"></td>
                        <td colspan="4" style="background-color: #f1f5f9; color: #1d4ed8; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">{{ $eg['employee'] ?? '' }}</td>
                    </tr>
                @endif
                @foreach(($eg['items'] ?? []) as $idx => $item)
                    @php $bg = ($idx % 2 === 1) ? '#f8fafc' : '#ffffff'; @endphp
                    <tr>
                        <td style="background-color: {{ $bg }}; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">{{ $item['cut_no'] ?? '' }}</td>
                        <td style="background-color: {{ $bg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $item['brand'] ?? '-' }}</td>
                        <td style="background-color: {{ $bg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $item['style'] ?? '-' }}</td>
                        <td style="background-color: {{ $bg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $item['qty'] ?? '-' }}</td>
                        <td style="background-color: {{ $bg }}; text-align: right; border: 1px solid #cbd5e1;">{{ $item['hrs'] ?? '0.0' }}</td>
                        <td style="background-color: {{ $bg }}; text-align: right; border: 1px solid #cbd5e1;">{{ $item['issue'] ?? '0' }}</td>
                        <td style="background-color: {{ $bg }}; color: #15803d; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $item['finish'] ?? '0' }}</td>
                        <td style="background-color: {{ $bg }}; color: #b91c1c; text-align: right; border: 1px solid #cbd5e1;">{{ $item['pending'] ?? '0' }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td colspan="4" style="background-color: #f1f5f9; border: 1px solid #cbd5e1; text-align: right; font-size: 9px; color: #475569;">
                        @if(($eg['target'] ?? 0) > 0)
                            Target: {{ $eg['target_fmt'] }} | {{ $eg['target_status'] }} ({{ $eg['target_pct'] }}%)
                        @endif
                    </td>
                    <td style="background-color: #f1f5f9; color: #0f172a; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $eg['total_hours_fmt'] ?? '' }}</td>
                    <td style="background-color: #f1f5f9; border: 1px solid #cbd5e1;"></td>
                    <td style="background-color: #f1f5f9; color: #0f172a; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $eg['total_finish_fmt'] ?? '0' }}</td>
                    <td style="background-color: #f1f5f9; border: 1px solid #cbd5e1;"></td>
                </tr>
            @endforeach
            @if(count($empGroups) > 1)
                <tr>
                    <td colspan="5" style="background-color: #e2e8f0; border: 1px solid #cbd5e1; text-align: right; font-size: 9px; color: #334155;">
                        @if(($g['target'] ?? 0) > 0)
                            Target: {{ $g['target_fmt'] }} | {{ $g['target_status'] }} ({{ $g['target_pct'] }}%)
                        @endif
                    </td>
                    <td style="background-color: #e2e8f0; color: #0f172a; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $g['work'] ?? '' }} TOTAL</td>
                    <td style="background-color: #e2e8f0; color: #0f172a; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $g['total_finish_fmt'] ?? '0' }}</td>
                    <td style="background-color: #e2e8f0; border: 1px solid #cbd5e1;"></td>
                </tr>
            @endif
        @empty
            <tr>
                <td colspan="8" style="text-align: center; border: 1px solid #cbd5e1;">No records found for selected filters.</td>
            </tr>
        @endforelse
    </tbody>
    @if(!empty($groups))
        @php
            $sumHrs = 0;
            $sumIssue = 0;
            $sumFinish = 0;
            $sumFinishTargeted = 0;
            $sumPending = 0;
            $sumTarget = 0;
        @endphp
        <tfoot>
            <tr>
                <td colspan="8"></td>
            </tr>
            <tr>
                <th colspan="8" style="font-size: 11px; font-weight: bold; text-align: left; background-color: #ffffff; color: #0f172a;">SERVICE SUMMARY</th>
            </tr>
            <tr>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">SERVICE</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">EMPLOYEES</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">HRS</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">ISSUE</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">FINISH</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">PENDING</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">TARGET</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">STATUS</th>
            </tr>
            @foreach($groups as $sIdx => $g)
                @php
                    $empCount = !empty($g['employees']) ? count($g['employees']) : 1;
                    $sumHrs += (float) ($g['service_hours'] ?? 0);
                    $sumIssue += (float) ($g['total_issue'] ?? 0);
                    $sumFinish += (float) ($g['total_finish'] ?? 0);
                    if ((float) ($g['target'] ?? 0) > 0) {
                        $sumFinishTargeted += (float) ($g['total_finish'] ?? 0);
                    }
                    $sumPending += (float) ($g['total_pending'] ?? 0);
                    $sumTarget += (float) ($g['target'] ?? 0);
                    $sBg = ($sIdx % 2 === 1) ? '#f8fafc' : '#ffffff';
                    $gStatusKey = $g['target_status_key'] ?? 'none';
                    $gStatusColor = $gStatusKey === 'achieved' ? '#15803d' : ($gStatusKey === 'below' ? '#b91c1c' : '#64748b');
                    $gStatusText = ($g['target'] ?? 0) > 0 ? (($g['target_status'] ?? '') . ' (' . (!empty($g['target_diff_fmt']) && $g['target_diff_fmt'] !== '-' ? $g['target_diff_fmt'] . ' | ' : '') . ($g['target_pct'] ?? 0) . '%)') : 'No Target';
                @endphp
                <tr>
                    <td style="background-color: {{ $sBg }}; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">{{ $g['work'] ?? '' }}{{ !empty($g['work_target_label']) ? ' ' . $g['work_target_label'] : '' }}</td>
                    <td style="background-color: {{ $sBg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $empCount }}</td>
                    <td style="background-color: {{ $sBg }}; text-align: right; border: 1px solid #cbd5e1;">{{ $g['service_hours_fmt'] ?? number_format((float) ($g['service_hours'] ?? 0), 1) }}</td>
                    <td style="background-color: {{ $sBg }}; text-align: right; border: 1px solid #cbd5e1;">{{ $g['total_issue_fmt'] ?? '0' }}</td>
                    <td style="background-color: {{ $sBg }}; color: #15803d; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $g['total_finish_fmt'] ?? '0' }}</td>
                    <td style="background-color: {{ $sBg }}; color: #b91c1c; text-align: right; border: 1px solid #cbd5e1;">{{ $g['total_pending_fmt'] ?? '0' }}</td>
                    <td style="background-color: {{ $sBg }}; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $g['target_fmt'] ?? '-' }}</td>
                    <td style="background-color: {{ $sBg }}; color: {{ $gStatusColor }}; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">{{ $gStatusText }}</td>
                </tr>
            @endforeach
            @php
                $ovStatusText = 'No Target';
                $ovStatusColor = '#64748b';
                if ($sumTarget > 0) {
                    $ovPct = round(($sumFinishTargeted / $sumTarget) * 100, 1);
                    $ovDiff = $sumFinishTargeted - $sumTarget;
                    $ovDiffFmt = ($ovDiff > 0 ? '+' : '') . number_format($ovDiff, 0);
                    $ovAchieved = $sumFinishTargeted >= $sumTarget;
                    $ovStatusText = ($ovAchieved ? 'Achieved' : 'Below Target') . ' (' . $ovDiffFmt . ' | ' . $ovPct . '%)';
                    $ovStatusColor = $ovAchieved ? '#15803d' : '#b91c1c';
                }
            @endphp
            <tr>
                <td style="background-color: #e2e8f0; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">TOTAL</td>
                <td style="background-color: #e2e8f0; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">-</td>
                <td style="background-color: #e2e8f0; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ number_format($sumHrs, 1) }}</td>
                <td style="background-color: #e2e8f0; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ number_format($sumIssue, 0) }}</td>
                <td style="background-color: #e2e8f0; color: #15803d; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ number_format($sumFinish, 0) }}</td>
                <td style="background-color: #e2e8f0; color: #b91c1c; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ number_format($sumPending, 0) }}</td>
                <td style="background-color: #e2e8f0; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $sumTarget > 0 ? number_format($sumTarget, 0) : '-' }}</td>
                <td style="background-color: #e2e8f0; color: {{ $ovStatusColor }}; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">{{ $ovStatusText }}</td>
            </tr>
        </tfoot>
    @endif
</table>
