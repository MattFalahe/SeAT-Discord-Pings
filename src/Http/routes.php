<?php
use DiscordPings\Http\Middleware\CanAny;
use Illuminate\Support\Facades\Route;

Route::group([
    'namespace' => 'DiscordPings\Http\Controllers',
    'middleware' => ['web', 'auth', 'locale'],
    'prefix' => 'discord-pings',
], function () {

    // Help & Documentation
    Route::get('/help', 'HelpController@index')
        ->name('discordpings.help')
        ->middleware('can:discordpings.view');

    // Ping Requests: line members
    Route::get('/requests', 'PingRequestController@index')
        ->name('discordpings.requests')
        ->middleware('can:discordpings.line_member');

    Route::get('/requests/systems', 'PingRequestController@systems')
        ->name('discordpings.requests.systems')
        ->middleware('can:discordpings.line_member');

    Route::get('/requests/systems/{id}/locations', 'PingRequestController@locations')
        ->name('discordpings.requests.locations')
        ->middleware('can:discordpings.line_member');

    Route::get('/requests/ships', 'PingRequestController@ships')
        ->name('discordpings.requests.ships')
        ->middleware('can:discordpings.line_member');

    Route::get('/requests/answers', 'PingRequestController@answers')
        ->name('discordpings.requests.answers')
        ->middleware('can:discordpings.line_member');

    Route::post('/requests/{id}/press', 'PingRequestController@press')
        ->name('discordpings.requests.press')
        ->middleware('can:discordpings.line_member');

    Route::post('/requests/details/{token}', 'PingRequestController@details')
        ->name('discordpings.requests.details')
        ->middleware('can:discordpings.line_member')
        ->where('token', '[0-9a-f]{40}');

    Route::post('/requests/details/{token}/close', 'PingRequestController@close')
        ->name('discordpings.requests.close')
        ->middleware('can:discordpings.line_member')
        ->where('token', '[0-9a-f]{40}');

    Route::post('/requests/{id}/presets', 'PingRequestController@storePreset')
        ->name('discordpings.requests.presets.store')
        ->middleware('can:discordpings.line_member');

    Route::put('/requests/presets/{id}', 'PingRequestController@updatePreset')
        ->name('discordpings.requests.presets.update')
        ->middleware('can:discordpings.line_member');

    Route::delete('/requests/presets/{id}', 'PingRequestController@destroyPreset')
        ->name('discordpings.requests.presets.destroy')
        ->middleware('can:discordpings.line_member');

    // Templates
    Route::get('/templates', 'TemplateController@index')
        ->name('discordpings.templates')
        ->middleware(CanAny::class . ':discordpings.manage_templates,discordpings.manage_global_templates');

    Route::get('/templates/create', 'TemplateController@create')
        ->name('discordpings.templates.create')
        ->middleware(CanAny::class . ':discordpings.manage_templates,discordpings.manage_global_templates');

    Route::post('/templates/quick-save', 'TemplateController@quickSave')
        ->name('discordpings.templates.quicksave')
        ->middleware(CanAny::class . ':discordpings.manage_templates,discordpings.manage_global_templates');

    Route::post('/templates', 'TemplateController@store')
        ->name('discordpings.templates.store')
        ->middleware(CanAny::class . ':discordpings.manage_templates,discordpings.manage_global_templates');

    Route::get('/templates/{id}/edit', 'TemplateController@edit')
        ->name('discordpings.templates.edit')
        ->middleware(CanAny::class . ':discordpings.manage_templates,discordpings.manage_global_templates');

    Route::put('/templates/{id}', 'TemplateController@update')
        ->name('discordpings.templates.update')
        ->middleware(CanAny::class . ':discordpings.manage_templates,discordpings.manage_global_templates');

    Route::delete('/templates/{id}', 'TemplateController@destroy')
        ->name('discordpings.templates.destroy')
        ->middleware(CanAny::class . ':discordpings.manage_templates,discordpings.manage_global_templates');

    Route::post('/templates/{id}/toggle-global', 'TemplateController@toggleGlobal')
        ->name('discordpings.templates.toggle-global')
        ->middleware('can:discordpings.manage_global_templates');

    // Main send ping page
    Route::get('/send', 'PingController@index')
        ->name('discordpings.send')
        ->middleware('can:discordpings.send');
    
    Route::post('/send', 'PingController@send')
        ->name('discordpings.send.post')
        ->middleware('can:discordpings.send');
    
    Route::post('/send-multiple', 'PingController@sendMultiple')
        ->name('discordpings.send.multiple')
        ->middleware('can:discordpings.send_multiple');

    // Suggestions on the Send and Schedule forms
    Route::get('/send/systems', 'BroadcastLookupController@systems')
        ->name('discordpings.send.systems')
        ->middleware('can:discordpings.send');

    Route::get('/send/systems/{id}/locations', 'BroadcastLookupController@locations')
        ->name('discordpings.send.locations')
        ->middleware('can:discordpings.send')
        ->where('id', '[0-9]+');

    // Who the mention box pings, and the linked Discord accounts to pick from
    Route::get('/send/mentions', 'BroadcastLookupController@mentions')
        ->name('discordpings.send.mentions')
        ->middleware('can:discordpings.send');

    Route::get('/send/members', 'BroadcastLookupController@members')
        ->name('discordpings.send.members')
        ->middleware('can:discordpings.send');
    
    // Discord Configuration (Webhooks, Roles, Channels)
    Route::get('/config', 'DiscordConfigController@index')
        ->name('discordpings.config')
        ->middleware('can:discordpings.manage_webhooks');
    
    // Discord Roles
    Route::post('/config/roles', 'DiscordConfigController@storeRole')
        ->name('discordpings.config.roles.store')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::delete('/config/roles/{id}', 'DiscordConfigController@destroyRole')
        ->name('discordpings.config.roles.destroy')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::post('/config/roles/{id}/toggle', 'DiscordConfigController@toggleRole')
        ->name('discordpings.config.roles.toggle')
        ->middleware('can:discordpings.manage_webhooks');
    
    // Discord Channels
    Route::post('/config/channels', 'DiscordConfigController@storeChannel')
        ->name('discordpings.config.channels.store')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::delete('/config/channels/{id}', 'DiscordConfigController@destroyChannel')
        ->name('discordpings.config.channels.destroy')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::post('/config/channels/{id}/toggle', 'DiscordConfigController@toggleChannel')
        ->name('discordpings.config.channels.toggle')
        ->middleware('can:discordpings.manage_webhooks');

    // Staging Locations
    Route::post('/config/stagings', 'DiscordConfigController@storeStaging')
        ->name('discordpings.config.stagings.store')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::delete('/config/stagings/{id}', 'DiscordConfigController@destroyStaging')
        ->name('discordpings.config.stagings.destroy')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::post('/config/stagings/{id}/toggle', 'DiscordConfigController@toggleStaging')
        ->name('discordpings.config.stagings.toggle')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::post('/config/stagings/{id}/default', 'DiscordConfigController@setDefaultStaging')
        ->name('discordpings.config.stagings.default')
        ->middleware('can:discordpings.manage_webhooks');
    
    // PAP Types
    Route::post('/config/pap-types', 'DiscordConfigController@storePapType')
        ->name('discordpings.config.pap-types.store')
        ->middleware('can:discordpings.manage_webhooks');

    Route::delete('/config/pap-types/{id}', 'DiscordConfigController@destroyPapType')
        ->name('discordpings.config.pap-types.destroy')
        ->middleware('can:discordpings.manage_webhooks');

    Route::post('/config/pap-types/{id}/toggle', 'DiscordConfigController@togglePapType')
        ->name('discordpings.config.pap-types.toggle')
        ->middleware('can:discordpings.manage_webhooks');

    // Ping Requests: the buttons line members get
    Route::post('/config/ping-requests', 'PingRequestButtonController@store')
        ->name('discordpings.config.ping-requests.store')
        ->middleware('can:discordpings.manage_webhooks');

    Route::post('/config/ping-requests/examples', 'PingRequestButtonController@loadExamples')
        ->name('discordpings.config.ping-requests.examples')
        ->middleware('can:discordpings.manage_webhooks');

    Route::post('/config/ping-requests/read-format', 'PingRequestButtonController@readFormat')
        ->name('discordpings.config.ping-requests.read-format')
        ->middleware('can:discordpings.manage_webhooks');

    Route::put('/config/ping-requests/{id}', 'PingRequestButtonController@update')
        ->name('discordpings.config.ping-requests.update')
        ->middleware('can:discordpings.manage_webhooks');

    Route::post('/config/ping-requests/{id}/toggle', 'PingRequestButtonController@toggle')
        ->name('discordpings.config.ping-requests.toggle')
        ->middleware('can:discordpings.manage_webhooks');

    Route::delete('/config/ping-requests', 'PingRequestButtonController@destroyMany')
        ->name('discordpings.config.ping-requests.destroy-many')
        ->middleware('can:discordpings.manage_webhooks');

    Route::delete('/config/ping-requests/{id}', 'PingRequestButtonController@destroy')
        ->name('discordpings.config.ping-requests.destroy')
        ->middleware('can:discordpings.manage_webhooks');

    // What the Send and Schedule forms start from
    Route::post('/config/send-defaults', 'DiscordConfigController@updateSendDefaults')
        ->name('discordpings.config.send-defaults')
        ->middleware('can:discordpings.manage_webhooks');

    // Whether a broadcast may ping @everyone and @here
    Route::post('/config/mass-mentions', 'DiscordConfigController@updateMassMentions')
        ->name('discordpings.config.mass-mentions')
        ->middleware('can:discordpings.manage_webhooks');

    // Structure Timer integration settings
    Route::post('/config/structure-timers', 'DiscordConfigController@updateStructureTimerSettings')
        ->name('discordpings.config.structure-timers')
        ->middleware('can:discordpings.manage_webhooks');

    // Webhook management (keeping existing routes)
    Route::get('/webhooks', 'WebhookController@index')
        ->name('discordpings.webhooks')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::get('/webhooks/create', 'WebhookController@index')
        ->name('discordpings.webhooks.create')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::post('/webhooks', 'WebhookController@store')
        ->name('discordpings.webhooks.store')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::get('/webhooks/{id}/edit', 'WebhookController@index')
        ->name('discordpings.webhooks.edit')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::put('/webhooks/{id}', 'WebhookController@update')
        ->name('discordpings.webhooks.update')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::delete('/webhooks/{id}', 'WebhookController@destroy')
        ->name('discordpings.webhooks.destroy')
        ->middleware('can:discordpings.manage_webhooks');
    
    Route::post('/webhooks/{id}/test', 'WebhookController@test')
        ->name('discordpings.webhooks.test')
        ->middleware('can:discordpings.manage_webhooks');
    
    // History
    Route::get('/history', 'HistoryController@index')
        ->name('discordpings.history')
        ->middleware(CanAny::class . ':discordpings.view_history,discordpings.view_all_history');
    
    Route::get('/history/{id}', 'HistoryController@show')
        ->name('discordpings.history.show')
        ->middleware(CanAny::class . ':discordpings.view_history,discordpings.view_all_history');
    
    Route::post('/history/{id}/resend', 'HistoryController@resend')
        ->name('discordpings.history.resend')
        ->middleware('can:discordpings.send');
    
    // ===== Scheduled-broadcast surfaces =====
    //
    // Two-tier permission model:
    //   - discordpings.send        : the FC tier. Can list / create / edit /
    //                                delete their OWN scheduled pings, view
    //                                the calendar (own pings only), and use
    //                                the FC Opportunities planner. Controllers
    //                                enforce per-ping ownership for edit /
    //                                update / destroy (see ScheduledController
    //                                lines 271/306/416).
    //   - discordpings.manage_scheduled : the Fleet Coordinator tier. Adds
    //                                the ability to see / edit / delete
    //                                OTHER users' pings + the bulk-clear
    //                                operations that touch everyone's data.
    //
    // The route gate enforces baseline access; the controller's
    // $canSeeAll = $user->can('discordpings.manage_scheduled') decides
    // whether the list/calendar query is filtered to user_id = me.

    // Calendar view & API (must be before /scheduled/{id} routes)
    Route::get('/scheduled/calendar', 'ScheduledController@calendar')
        ->name('discordpings.scheduled.calendar')
        ->middleware('can:discordpings.send');

    Route::get('/api/scheduled-events', 'ScheduledController@calendarEvents')
        ->name('discordpings.api.scheduled-events')
        ->middleware('can:discordpings.send');

    // FC Opportunities — upcoming structure timers and ops needing FC action
    Route::get('/opportunities', 'OpportunitiesController@index')
        ->name('discordpings.opportunities')
        ->middleware('can:discordpings.send');

    // Diagnostics is for server admins, as on Manager Core and Ratting
    // Manager, so the plugin's own admin permission does not open it. Not in
    // the menu: Settings and Help link to it for whoever can.
    Route::get('/diagnostic', 'DiagnosticController@index')
        ->name('discordpings.diagnostic')
        ->middleware('can:global.superuser');

    // Scheduled pings — FC tier (own pings) or Fleet Coordinator (all pings)
    Route::get('/scheduled', 'ScheduledController@index')
        ->name('discordpings.scheduled')
        ->middleware('can:discordpings.send');

    Route::get('/scheduled/create', 'ScheduledController@create')
        ->name('discordpings.scheduled.create')
        ->middleware('can:discordpings.send');

    Route::post('/scheduled', 'ScheduledController@store')
        ->name('discordpings.scheduled.store')
        ->middleware('can:discordpings.send');

    Route::get('/scheduled/{id}/edit', 'ScheduledController@edit')
        ->name('discordpings.scheduled.edit')
        ->middleware('can:discordpings.send');

    Route::put('/scheduled/{id}', 'ScheduledController@update')
        ->name('discordpings.scheduled.update')
        ->middleware('can:discordpings.send');

    Route::delete('/scheduled/{id}', 'ScheduledController@destroy')
        ->name('discordpings.scheduled.destroy')
        ->middleware('can:discordpings.send');

    // Bulk-clear stays at manage_scheduled — it touches OTHER users' inactive
    // pings, not just the caller's. Tier 1 FCs can still delete their own
    // pings one at a time via the per-row destroy button above.
    Route::post('/scheduled/bulk-clear', 'ScheduledController@bulkDestroyInactive')
        ->name('discordpings.scheduled.bulk-clear')
        ->middleware('can:discordpings.manage_scheduled');
});
