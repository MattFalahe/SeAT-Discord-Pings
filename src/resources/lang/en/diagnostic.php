<?php

/**
 * What each tab of Diagnostics is for. The page and Help both print these.
 */
return [
    'title' => 'Diagnostics',
    'open' => 'Open Diagnostics',

    'health' => 'Health Checks',
    'health_what' => 'Counts what the plugin holds and what it sent in the last 24 hours, and shows which other plugins it found.',
    'health_when' => 'Start here when you only want to know whether it is alive.',

    'master' => 'Master Test',
    'master_what' => 'Tests the parts that break: the tables, the encryption of webhook addresses, scheduled broadcasts going out, where alerts go, the link to Manager Core and every ping request button.',
    'master_when' => 'Use it when something feels off. Every warning says what to do about it.',

    'system' => 'System Validation',
    'system_what' => 'Checks the PHP version, and that the parts of SeAT and of other plugins this one builds on are there.',
    'system_when' => 'Use it after updating SeAT, PHP or a plugin, and on a fresh install.',

    'settings' => 'Settings Health',
    'settings_what' => 'Lists every setting with its value now, its default, and whether it comes from the config file or from the Settings page.',
    'settings_when' => 'Use it when a feature does something you didn\'t expect, or to see that a change was saved.',

    'data' => 'Data Integrity',
    'data_what' => 'Counts the rows in every table and looks for leftovers: rows that point at something deleted, old timers and broadcasts that never went out.',
    'data_when' => 'Use it after somebody changed the database by hand, or when a page shows less or more than it should.',

    'trace' => 'Broadcast Trace',
    'trace_what' => 'Follows one scheduled broadcast, one timer or op, or one ping request step by step: who, where to, what Discord said, and who would be alerted now.',
    'trace_when' => 'Use it when somebody says "my broadcast didn\'t go out", "nobody was pinged" or "I pressed the button and nothing happened".',
];
