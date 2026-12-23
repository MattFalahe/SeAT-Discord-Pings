<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-link"></i> Webhooks</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-sm btn-pings-primary js-webhook-add">
                <i class="fas fa-plus"></i> Add Webhook
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table id="configWebhooksTable" class="table table-striped table-hover" style="width:100%">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Channel Type</th>
                        <th>Color</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($webhooks as $webhook)
                        <tr>
                            <td>{{ $webhook->name }}</td>
                            <td>{{ $webhook->channel_type ?? 'General' }}</td>
                            <td>
                                <span class="color-badge" style="background-color: {{ $webhook->embed_color }}"></span>
                                {{ $webhook->embed_color }}
                            </td>
                            <td>
                                @if($webhook->is_active)
                                    <span class="badge badge-success">Active</span>
                                @else
                                    <span class="badge badge-danger">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-pings-secondary js-webhook-test" data-url="{{ route('discordpings.webhooks.test', $webhook->id) }}" title="Test">
                                        <i class="fas fa-vial"></i>
                                    </button>
                                    <button type="button" class="btn btn-pings-secondary js-webhook-edit" data-webhook="{{ json_encode($webhook->forSettingsForm()) }}" title="Edit">
                                        <i class="fas fa-edit"></i>
                                    </button>
                                    <form method="POST" action="{{ route('discordpings.webhooks.destroy', $webhook->id) }}"
                                          style="display: inline;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger" title="Delete"
                                                onclick="return confirm('Are you sure?')">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
