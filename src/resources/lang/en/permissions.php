<?php

return [
    'view_label' => 'View SeAT Broadcast',
    'view_description' => 'The SeAT Broadcast menu and Help & Documentation, nothing else. Every other permission needs this one as well.',

    'line_member_label' => 'Line Member',
    'line_member_description' => 'Ping Requests: press a button to ask for help or for a fleet, and keep saved forms for it. Each button can still be limited by Broadcast permission, corporation or alliance.',

    'send_label' => 'Send Discord Pings',
    'send_description' => 'Send pings to Discord channels (manual + scheduled). Includes access to the Scheduled Broadcasts list, Calendar, and FC Opportunities planner — but limited to the user\'s OWN scheduled pings. The Fleet Coordinator tier ("Manage All Scheduled Pings") adds visibility and control across everyone\'s.',
    
    'send_multiple_label' => 'Send to Multiple Webhooks',
    'send_multiple_description' => 'Send pings to multiple Discord channels simultaneously',
    
    'manage_webhooks_label' => 'Manage Settings',
    'manage_webhooks_description' => 'The whole Settings page: webhooks, Discord roles and channels, staging locations, PAP types, the Send form\'s defaults, structure timer and mining alerts, and ping request buttons.',
    
    'view_history_label' => 'View Ping History',
    'view_history_description' => 'View your own ping history',
    
    'view_all_history_label' => 'View All History',
    'view_all_history_description' => 'View ping history from all users. Opens History on its own, without View Ping History.',
    
    'manage_scheduled_label' => 'Manage All Scheduled Pings',
    'manage_scheduled_description' => 'Fleet Coordinator tier. Adds the ability to see, edit, and delete OTHER users\' scheduled pings (the per-user list/calendar views become full-org views), plus the bulk-clear operations on the Scheduled Broadcasts page. Regular FCs with just the Send Pings permission already manage their own scheduled pings without this.',

    'manage_templates_label' => 'Manage Templates',
    'manage_templates_description' => 'Create, edit, and delete your own broadcast templates',

    'manage_global_templates_label' => 'Manage Global Templates',
    'manage_global_templates_description' => 'Create and manage global broadcast templates visible to all users. Opens Templates on its own, without Manage Templates.',

    'admin_label' => 'Plugin Admin',
    'admin_description' => 'Access the SeAT Broadcast diagnostic page (Settings > Help & Documentation does NOT list it; reach via /discord-pings/diagnostic). Admin-only operational surface for troubleshooting webhook delivery, event subscriptions, and integration health. Also shows every ping request button and member request. FC Opportunities still shows only the timers for the user\'s own corporations and roles, apart from Structure Manager test structures.',
];
