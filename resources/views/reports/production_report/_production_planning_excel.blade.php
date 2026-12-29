<table>
    <thead>
        <tr>
            <th colspan="7" style="font-size: 14px; font-weight: bold; text-align: left; background-color: #ffffff; color: #0f172a;">
                NACHIAS | {{ strtoupper($title) }}
            </th>
        </tr>
        <tr>
            <th colspan="7" style="font-size: 10px; text-align: left; background-color: #ffffff; color: #475569;">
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
            <th colspan="7" style="font-size: 10px; text-align: left; background-color: #f8fafc; color: #0f172a;">
                Employees: {{ $meta['total_employees'] ?? 0 }}
                | Working Hours: {{ $meta['total_hours'] ?? '0.0' }}
                | Plan Qty: {{ $meta['total_plan'] ?? 0 }}
                | Issue Qty: {{ $meta['total_issue'] ?? 0 }}
                | Finish Qty: {{ $meta['total_finish'] ?? 0 }}
                | Pending Qty: {{ $meta['total_pending'] ?? 0 }}
            </th>
        </tr>
        <tr>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">C.NO</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">BRAND</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">STYLE</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">QTY</th>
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
                <td colspan="2" style="background-color: #e2e8f0; color: #0f172a; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">{{ $g['work'] ?? '' }}</td>
                <td colspan="3" style="background-color: #e2e8f0; color: #1d4ed8; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">{{ count($empGroups) === 1 ? ($g['employee'] ?? '') : '' }}</td>
            </tr>
            @foreach($empGroups as $eg)
                @if(count($empGroups) > 1)
                    <tr>
                        <td colspan="4" style="background-color: #f1f5f9; border: 1px solid #cbd5e1;"></td>
                        <td colspan="3" style="background-color: #f1f5f9; color: #1d4ed8; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">{{ $eg['employee'] ?? '' }}</td>
                    </tr>
                @endif
                @foreach(($eg['items'] ?? []) as $idx => $item)
                    @php $bg = ($idx % 2 === 1) ? '#f8fafc' : '#ffffff'; @endphp
                    <tr>
                        <td style="background-color: {{ $bg }}; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">{{ $item['cut_no'] ?? '' }}</td>
                        <td style="background-color: {{ $bg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $item['brand'] ?? '-' }}</td>
                        <td style="background-color: {{ $bg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $item['style'] ?? '-' }}</td>
                        <td style="background-color: {{ $bg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $item['qty'] ?? '-' }}</td>
                        <td style="background-color: {{ $bg }}; text-align: right; border: 1px solid #cbd5e1;">{{ $item['issue'] ?? '0' }}</td>
                        <td style="background-color: {{ $bg }}; color: #15803d; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $item['finish'] ?? '0' }}</td>
                        <td style="background-color: {{ $bg }}; color: #b91c1c; text-align: right; border: 1px solid #cbd5e1;">{{ $item['pending'] ?? '0' }}</td>
                    </tr>
                @endforeach
                <tr>
                    <td colspan="5" style="background-color: #f1f5f9; border: 1px solid #cbd5e1;"></td>
                    <td style="background-color: #f1f5f9; color: #0f172a; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $eg['total_finish_fmt'] ?? '0' }}</td>
                    <td style="background-color: #f1f5f9; border: 1px solid #cbd5e1;"></td>
                </tr>
            @endforeach
            @if(count($empGroups) > 1)
                <tr>
                    <td colspan="4" style="background-color: #e2e8f0; border: 1px solid #cbd5e1;"></td>
                    <td style="background-color: #e2e8f0; color: #0f172a; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $g['work'] ?? '' }} TOTAL</td>
                    <td style="background-color: #e2e8f0; color: #0f172a; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $g['total_finish_fmt'] ?? '0' }}</td>
                    <td style="background-color: #e2e8f0; border: 1px solid #cbd5e1;"></td>
                </tr>
            @endif
        @empty
            <tr>
                <td colspan="7" style="text-align: center; border: 1px solid #cbd5e1;">No records found for selected filters.</td>
            </tr>
        @endforelse
    </tbody>
    @if(!empty($groups))
        @php
            $sumIssue = 0;
            $sumFinish = 0;
            $sumPending = 0;
        @endphp
        <tfoot>
            <tr>
                <td colspan="7"></td>
            </tr>
            <tr>
                <th colspan="7" style="font-size: 11px; font-weight: bold; text-align: left; background-color: #ffffff; color: #0f172a;">SERVICE SUMMARY</th>
            </tr>
            <tr>
                <th colspan="3" style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">SERVICE</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">EMPLOYEES</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">ISSUE</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">FINISH</th>
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">PENDING</th>
            </tr>
            @foreach($groups as $sIdx => $g)
                @php
                    $empCount = !empty($g['employees']) ? count($g['employees']) : 1;
                    $sumIssue += (float) ($g['total_issue'] ?? 0);
                    $sumFinish += (float) ($g['total_finish'] ?? 0);
                    $sumPending += (float) ($g['total_pending'] ?? 0);
                    $sBg = ($sIdx % 2 === 1) ? '#f8fafc' : '#ffffff';
                @endphp
                <tr>
                    <td colspan="3" style="background-color: {{ $sBg }}; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">{{ $g['work'] ?? '' }}</td>
                    <td style="background-color: {{ $sBg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $empCount }}</td>
                    <td style="background-color: {{ $sBg }}; text-align: right; border: 1px solid #cbd5e1;">{{ $g['total_issue_fmt'] ?? '0' }}</td>
                    <td style="background-color: {{ $sBg }}; color: #15803d; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $g['total_finish_fmt'] ?? '0' }}</td>
                    <td style="background-color: {{ $sBg }}; color: #b91c1c; text-align: right; border: 1px solid #cbd5e1;">{{ $g['total_pending_fmt'] ?? '0' }}</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="3" style="background-color: #e2e8f0; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">TOTAL</td>
                <td style="background-color: #e2e8f0; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">-</td>
                <td style="background-color: #e2e8f0; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ number_format($sumIssue, 0) }}</td>
                <td style="background-color: #e2e8f0; color: #15803d; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ number_format($sumFinish, 0) }}</td>
                <td style="background-color: #e2e8f0; color: #b91c1c; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ number_format($sumPending, 0) }}</td>
            </tr>
        </tfoot>
    @endif
</table>
