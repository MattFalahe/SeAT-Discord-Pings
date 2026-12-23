<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-tag"></i> PAP Types</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-sm btn-pings-primary" data-toggle="modal" data-target="#addPapTypeModal">
                <i class="fas fa-plus"></i> Add PAP Type
            </button>
        </div>
    </div>
    <div class="card-body">
        <p class="text-muted">Manage the PAP type options available when composing broadcasts. These will appear in the PAP Type dropdown across all broadcast forms.</p>
        <div class="table-responsive">
            <table id="configPapTypesTable" class="table table-striped table-hover" style="width:100%">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Sort Order</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($papTypes as $papType)
                        <tr>
                            <td>{{ $papType->name }}</td>
                            <td>{{ $papType->sort_order }}</td>
                            <td>
                                @if($papType->is_active)
                                    <span class="badge badge-success">Active</span>
                                @else
                                    <span class="badge badge-danger">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-pings-secondary js-settings-post"
                                            data-url="{{ route('discordpings.config.pap-types.toggle', $papType->id) }}" data-failed="Failed to toggle PAP type status"
                                            title="Toggle Status">
                                        <i class="fas fa-power-off"></i>
                                    </button>
                                    <form method="POST" action="{{ route('discordpings.config.pap-types.destroy', $papType->id) }}"
                                          style="display: inline;">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger" title="Delete"
                                                onclick="return confirm('Delete this PAP type?')">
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

<div class="modal fade discord-pings-wrapper" id="addPapTypeModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('discordpings.config.pap-types.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Add PAP Type</h5>
                    <button type="button" class="close" data-dismiss="modal">
                        <span>&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>PAP Type Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required
                               placeholder="e.g., Roam, Deployment, Home Defence">
                        <small class="form-text text-muted">Must be unique. This name will appear in the PAP Type dropdown.</small>
                    </div>
                    <div class="form-group">
                        <label>Sort Order</label>
                        <input type="number" name="sort_order" class="form-control" value="0" min="0">
                        <small class="form-text text-muted">Lower numbers appear first in the dropdown.</small>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-pings-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-pings-primary">
                        <i class="fas fa-plus"></i> Add PAP Type
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
