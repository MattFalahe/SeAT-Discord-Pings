{{-- One group of checks: what it is about, then a line for each. --}}
<div class="diag-section">
    <div class="diag-section-header">
        <h4 class="diag-section-title">{{ $group['title'] }}</h4>
    </div>
    <div class="diag-section-body">
        @isset($group['description'])
            <p class="diag-section-about">{{ $group['description'] }}</p>
        @endisset
        <table class="diag-detail-table">
            <thead><tr><th>Check</th><th>Status</th><th>Result</th></tr></thead>
            <tbody>
                @foreach ($group['checks'] as $check)
                    <tr class="{{ $check['status'] === 'warn' ? 'row-warn' : '' }}">
                        <td>{{ $check['label'] }}</td>
                        <td><span class="diag-badge {{ $check['status'] }}">{{ $check['status'] }}</span></td>
                        <td>{{ $check['message'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
