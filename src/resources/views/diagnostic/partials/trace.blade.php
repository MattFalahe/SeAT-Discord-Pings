{{-- Broadcast Trace: pick what to follow, then what was found. --}}
<form method="GET" action="{{ route('discordpings.diagnostic') }}" class="diag-section">
    <div class="diag-section-body">
        <input type="hidden" name="diag_tab" value="trace">
        <div class="form-row align-items-end">
            <div class="form-group col-md-3">
                <label for="trace_kind">Follow a</label>
                <select id="trace_kind" name="trace_kind" class="form-control">
                    @foreach ($traceKinds as $kind => $name)
                        <option value="{{ $kind }}" {{ $traceKind === $kind ? 'selected' : '' }}>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group col-md-3">
                <label for="trace_id">Number</label>
                <input type="number" id="trace_id" name="trace_id" class="form-control" value="{{ $traceId }}" placeholder="42" min="1">
            </div>
            <div class="form-group col-md-3">
                <button type="submit" class="btn btn-pings-primary"><i class="fas fa-search"></i> Trace</button>
            </div>
        </div>
        <p class="diag-section-about mb-0">
            A scheduled broadcast's number is in the address of its Edit page, and a ping request's in the address of its page under
            <a href="{{ route('discordpings.history') }}">History</a>. A timer's or op's is in the address its Form-up button on FC Opportunities opens.
        </p>
    </div>
</form>

@if ($result !== null)
    @if ($result['steps'] === null)
        <div class="diag-summary warn">
            There is no {{ strtolower($traceKinds[$result['kind']]) }} with the number <strong>{{ $result['id'] }}</strong>.
        </div>
    @else
        @include('discordpings::diagnostic.partials.group', ['group' => ['title' => $traceKinds[$result['kind']] . ' ' . $result['id'], 'checks' => $result['steps']]])

        @foreach ($result['tables'] as $table)
            <div class="diag-section">
                <div class="diag-section-header">
                    <h4 class="diag-section-title">{{ $table['title'] }}</h4>
                </div>
                <div class="diag-section-body">
                    @if ($table['rows'] === [])
                        <p class="mb-0">{{ $table['empty'] }}</p>
                    @else
                        <table class="diag-detail-table">
                            <thead><tr>
                                @foreach ($table['columns'] as $column)
                                    <th>{{ $column }}</th>
                                @endforeach
                            </tr></thead>
                            <tbody>
                                @foreach ($table['rows'] as $row)
                                    <tr>
                                        @foreach ($row as $cell)
                                            <td>{{ $cell }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </div>
        @endforeach
    @endif
@endif
