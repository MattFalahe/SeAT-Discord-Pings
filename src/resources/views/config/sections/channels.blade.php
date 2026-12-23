<div class="card card-dark">
    <div class="card-header">
        <h3 class="card-title"><i class="fas fa-hashtag"></i> Discord Channels</h3>
        <div class="card-tools">
            <button type="button" class="btn btn-sm btn-pings-primary" data-toggle="modal" data-target="#addChannelModal">
                <i class="fas fa-plus"></i> Add Channel
            </button>
        </div>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table id="configChannelsTable" class="table table-striped table-hover" style="width:100%">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Type</th>
                        <th>Channel Link</th>
                        <th>Mention</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($channels as $channel)
                        <tr>
                            <td>{{ $channel->name }}</td>
                            <td>
                                <span class="badge badge-secondary">{{ ucfirst($channel->channel_type) }}</span>
                            </td>
                            <td>
                                <a href="{{ $channel->getChannelLink() }}" target="_blank">
                                    Open in Discord <i class="fas fa-external-link-alt"></i>
                                </a>
                            </td>
                            <td>
                                <code>{{ $channel->getMentionString() }}</code>
                                <i class="fas fa-copy copy-btn ml-1"
                                   data-copy="{{ $channel->getMentionString() }}"
                                   title="Copy mention"></i>
                            </td>
                            <td>
                                @if($channel->is_active)
                                    <span class="badge badge-success">Active</span>
                                @else
                                    <span class="badge badge-danger">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <div class="btn-group btn-group-sm">
                                    <button type="button" class="btn btn-pings-secondary js-settings-post"
                                            data-url="{{ route('discordpings.config.channels.toggle', $channel->id) }}" data-failed="Failed to toggle channel status"
                                            title="Toggle Status">
                                        <i class="fas fa-power-off"></i>
                                    </button>
                                    <form method="POST" action="{{ route('discordpings.config.channels.destroy', $channel->id) }}"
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

<div class="modal fade discord-pings-wrapper" id="addChannelModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ route('discordpings.config.channels.store') }}">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Add Discord Channel</h5>
                    <button type="button" class="close" data-dismiss="modal">
                        <span>&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Channel Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required 
                               placeholder="e.g., fleet-formup">
                        <small class="form-text text-muted">A friendly name for this channel</small>
                    </div>
                    <div class="form-group">
                        <label>Channel URL <span class="text-danger">*</span></label>
                        <input type="url" name="channel_url" class="form-control" required 
                               placeholder="https://discord.com/channels/123456/789012">
                        <small class="form-text text-muted">
                            Right-click channel in Discord → Copy Link
                        </small>
                    </div>
                    <div class="form-group">
                        <label>Channel Type</label>
                        <select name="channel_type" class="form-control">
                            <option value="text">Text Channel</option>
                            <option value="voice">Voice Channel</option>
                            <option value="announcement">Announcement Channel</option>
                            <option value="forum">Forum Channel</option>
                            <option value="stage">Stage Channel</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label>Description (Optional)</label>
                        <textarea name="description" class="form-control" rows="2" 
                                  placeholder="Optional description for this channel"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-pings-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-pings-primary">
                        <i class="fas fa-plus"></i> Add Channel
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
