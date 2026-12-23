<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-user-tag"></i> Discord Roles</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-sm btn-pings-primary" data-toggle="modal" data-target="#addRoleModal">
                <i class="fas fa-plus"></i> Add Role
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table id="configRolesTable" class="table table-striped table-hover" style="width:100%">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Role ID</th>
                        <th>Mention</th>
                        <th>Color</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($roles as $role)
                        <tr>
                            <td>{{ $role->name }}</td>
                            <td>
                                <code>{{ $role->role_id }}</code>
                                <i class="fas fa-copy copy-btn ml-1"
                                   data-copy="{{ $role->role_id }}"
                                   title="Copy ID"></i>
                            </td>
                            <td>
                                <code>{{ $role->getMentionString() }}</code>
                                <i class="fas fa-copy copy-btn ml-1"
                                   data-copy="{{ $role->getMentionString() }}"
                                   title="Copy mention"></i>
                            </td>
                            <td>
                                @if($role->color)
                                    <span class="color-badge" style="background-color: {{ $role->color }}"></span>
                                    {{ $role->color }}
                                @else
                                    <span class="text-muted">None</span>
                                @endif
                            </td>
                            <td>
                                @if($role->is_active)
                                    <span class="badge badge-success">Active</span>
                                @else
                                    <span class="badge badge-danger">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-pings-secondary js-settings-post"
                                            data-url="{{ route('discordpings.config.roles.toggle', $role->id) }}" data-failed="Failed to toggle role status"
                                            title="Toggle Status">
                                        <i class="fas fa-power-off"></i>
                                    </button>
                                    <form method="POST" action="{{ route('discordpings.config.roles.destroy', $role->id) }}"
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

<div class="modal fade discord-pings-wrapper" id="addRoleModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('discordpings.config.roles.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Add Discord Role</h5>
                    <button type="button" class="close" data-dismiss="modal">
                        <span>&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    @if(($connectorAvailable ?? false) && count($connectorRoles ?? []) > 0)
                        {{-- Connector-sourced picker: lets operators short-circuit the
                             Discord Developer-Mode round-trip when warlof/seat-connector
                             or the legacy connector is installed alongside SeAT Broadcast.
                             The resolver only lists roles NOT already added, so picking
                             one won't create duplicates. --}}
                        <div class="form-group">
                            <label>
                                <i class="fas fa-bolt"></i> Quick-pick from
                                <span class="text-muted">{{ $connectorProviderLabel }}</span>
                            </label>
                            <select id="rolePickerSelect" class="form-control">
                                <option value="">— Pick a role to pre-fill, or leave blank and type manually below —</option>
                                @foreach($connectorRoles as $r)
                                    <option
                                        value="{{ $r['id'] }}"
                                        data-name="{{ $r['name'] }}"
                                        data-source="{{ $r['source'] }}">
                                        {{ $r['name'] }}
                                        ({{ $r['id'] }})
                                        — {{ \DiscordPings\Services\DiscordRoleResolver::providerShortLabel($r['source']) }}
                                    </option>
                                @endforeach
                            </select>
                            <small class="form-text text-muted">
                                {{ count($connectorRoles) }} role{{ count($connectorRoles) === 1 ? '' : 's' }} available from your connector plugin. Already-added roles are hidden so you do not create duplicates.
                            </small>
                        </div>
                    @endif

                    <div class="form-group">
                        <label>Role Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" id="addRoleName" class="form-control" required
                               placeholder="e.g., Fleet Commanders">
                        <small class="form-text text-muted">A friendly name for this role</small>
                    </div>
                    <div class="form-group">
                        <label>Role ID or Mention <span class="text-danger">*</span></label>
                        <input type="text" name="role_id" id="addRoleSnowflake" class="form-control" required
                               placeholder="e.g., 123456789 or <@&123456789>">
                        <small class="form-text text-muted">
                            Copy from Discord: Right-click role → Copy ID, or copy a role mention.
                            @if(($connectorAvailable ?? false))
                                Or use the quick-pick dropdown above.
                            @endif
                        </small>
                    </div>
                    <div class="form-group">
                        <label>Color (Optional)</label>
                        <input type="text" name="color" class="form-control" 
                               pattern="^#[0-9A-Fa-f]{6}$" 
                               placeholder="#5865F2">
                        <small class="form-text text-muted">Hex color code for display</small>
                    </div>
                    <div class="form-group">
                        <label>Description (Optional)</label>
                        <textarea name="description" class="form-control" rows="2" 
                                  placeholder="Optional description for this role"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-pings-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-pings-primary">
                        <i class="fas fa-plus"></i> Add Role
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
