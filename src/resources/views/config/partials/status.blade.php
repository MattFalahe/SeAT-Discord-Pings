{{-- Under the Settings menu: whether anything is going out. --}}
<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-heartbeat"></i> Status</h3>
    </div>
    <div class="card-body">
        <dl class="dp-settings-status mb-0">
            <dt>Active webhooks</dt>
            <dd>{{ $webhooks->where('is_active', true)->count() }} of {{ $webhooks->count() }}</dd>
            <dt>Sent in 24 hours</dt>
            <dd>{{ $sentLastDay ?? 'Unknown' }}</dd>
            <dt>Failed in 24 hours</dt>
            <dd class="{{ $failedLastDay ? 'text-danger' : '' }}">{{ $failedLastDay ?? 'Unknown' }}</dd>
        </dl>
        @if ($isServerAdmin)
            <a href="{{ route('discordpings.diagnostic') }}" class="btn btn-sm btn-pings-secondary mt-3"><i class="fas fa-stethoscope"></i> {{ trans('discordpings::diagnostic.open') }}</a>
        @endif
    </div>
</div>
