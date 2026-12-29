<table>
    <thead>
        <tr>
            <th colspan="{{ count($columns) + 3 }}" style="font-size: 14px; font-weight: bold; text-align: left; background-color: #ffffff; color: #0f172a;">
                NACHIAS | {{ strtoupper($title) }}
            </th>
        </tr>
        <tr>
            <th colspan="{{ count($columns) + 3 }}" style="font-size: 10px; text-align: left; background-color: #ffffff; color: #475569;">
                Period:
                @if(($meta['from_date'] ?? '') === ($meta['to_date'] ?? ''))
                    {{ $meta['from_date'] ?? '-' }}
                @else
                    {{ $meta['from_date'] ?? '-' }} to {{ $meta['to_date'] ?? '-' }}
                @endif
                | Stage: {{ $meta['stage_name'] ?? 'ALL STAGES' }}
                | Department: {{ $meta['department_name'] ?? 'ALL DEPARTMENTS' }}
                | Generated: {{ date('d-m-Y h:i A') }}
            </th>
        </tr>
        <tr>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">S.NO</th>
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">EMPLOYEE</th>
            @foreach($columns as $col)
                <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">{{ $col['name'] ?? '' }}</th>
            @endforeach
            <th style="background-color: #1e3a5f; color: #ffffff; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">TOTAL</th>
        </tr>
    </thead>
    <tbody>
        @forelse($rows as $idx => $r)
            @php $bg = ($idx % 2 === 1) ? '#f8fafc' : '#ffffff'; @endphp
            <tr>
                <td style="background-color: {{ $bg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $r['s_no'] ?? '' }}</td>
                <td style="background-color: {{ $bg }}; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">{{ $r['name'] ?? '' }}</td>
                @foreach($columns as $col)
                    <td style="background-color: {{ $bg }}; text-align: center; border: 1px solid #cbd5e1;">{{ $r['services'][$col['id']] ?? '' }}</td>
                @endforeach
                <td style="background-color: {{ $bg }}; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $r['row_total_fmt'] ?? '' }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ count($columns) + 3 }}" style="text-align: center; border: 1px solid #cbd5e1;">No records found for selected filters.</td>
            </tr>
        @endforelse
    </tbody>
    @if(!empty($rows))
        <tfoot>
            <tr>
                <td colspan="2" style="background-color: #e2e8f0; font-weight: bold; text-align: left; border: 1px solid #cbd5e1;">TOTAL</td>
                @foreach($columns as $col)
                    <td style="background-color: #e2e8f0; font-weight: bold; text-align: center; border: 1px solid #cbd5e1;">{{ $totals['services'][$col['id']] ?? '0' }}</td>
                @endforeach
                <td style="background-color: #e2e8f0; font-weight: bold; text-align: right; border: 1px solid #cbd5e1;">{{ $totals['grand_total_fmt'] ?? '0' }}</td>
            </tr>
        </tfoot>
    @endif
</table>

