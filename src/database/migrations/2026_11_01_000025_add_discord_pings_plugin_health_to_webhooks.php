<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class AddDiscordPingsPluginHealthToWebhooks extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('discord_webhooks') || Schema::hasColumn('discord_webhooks', 'receives_plugin_health')) {
            return;
        }

        Schema::table('discord_webhooks', function (Blueprint $table) {
            // Off for every webhook, new and old: the reports are for an admin
            // channel, and nothing is bound for anyone on install.
            $table->boolean('receives_plugin_health')->default(false)->after('receives_mining_alerts');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('discord_webhooks') || ! Schema::hasColumn('discord_webhooks', 'receives_plugin_health')) {
            return;
        }

        Schema::table('discord_webhooks', function (Blueprint $table) {
            $table->dropColumn('receives_plugin_health');
        });
    }
}
