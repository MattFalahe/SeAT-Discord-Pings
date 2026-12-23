<?php

namespace DiscordPings\Models;

use Illuminate\Database\Eloquent\Model;
use Seat\Web\Models\Acl\Role;

class DiscordWebhook extends Model
{
    protected $table = 'discord_webhooks';

    protected $fillable = [
        'name', 'webhook_url', 'channel_type', 'embed_color',
        'is_active', 'receives_structure_alerts', 'receives_mining_alerts', 'receives_plugin_health',
        'corporation_id', 'created_by'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'receives_structure_alerts' => 'boolean',
        'receives_mining_alerts' => 'boolean',
        'receives_plugin_health' => 'boolean',
        'webhook_url' => 'encrypted',
    ];

    /** What the edit form on Settings opens with. The address goes in cut, because anyone who has it can post to the channel. */
    public function forSettingsForm(): array
    {
        return [
            'id' => $this->id,
            'update_url' => route('discordpings.webhooks.update', $this->id),
            'masked_url' => $this->maskedUrl(),
            'name' => $this->name,
            'channel_type' => $this->channel_type,
            'embed_color' => $this->embed_color,
            'corporation_id' => $this->corporation_id,
            'is_active' => (bool) $this->is_active,
            'receives_structure_alerts' => (bool) $this->receives_structure_alerts,
            'receives_mining_alerts' => (bool) $this->receives_mining_alerts,
            'receives_plugin_health' => (bool) $this->receives_plugin_health,
        ];
    }

    /**
     * The address with its token cut, for pages. The token is all anyone needs
     * to post as this webhook, so an address that isn't in Discord's usual shape
     * is left out altogether rather than half shown.
     */
    public function maskedUrl(): string
    {
        $shown = preg_match('~^(https?://[^/\s]+/api/webhooks/\d+/)[^/?\s]+(\?[^\s]*)?$~i', (string) $this->webhook_url, $parts);

        return $shown ? $parts[1] . '...' . ($parts[2] ?? '') : '[saved address hidden]';
    }

    /**
     * Get histories for this webhook
     */
    public function histories()
    {
        return $this->hasMany(PingHistory::class, 'webhook_id');
    }

    /**
     * Get roles that can use this webhook
     */
    public function roles()
    {
        return $this->belongsToMany(Role::class, 'discord_webhook_roles', 'webhook_id', 'role_id');
    }

    /**
     * Scope for active webhooks
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
