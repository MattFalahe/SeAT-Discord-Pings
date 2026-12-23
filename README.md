# SeAT Broadcast

> Formerly *SeAT Discord Pings*. The Composer package name (`mattfalahe/seat-discord-pings`), route prefix (`/discord-pings`), database tables and PluginBridge capabilities are unchanged.

The **Planning HUB** for fleet commanders running on [SeAT](https://github.com/eveseat/seat). Send fleet broadcasts to Discord with rich embeds, schedule pings for later, and (with **Manager Core** + **Structure Manager** + optionally **Mining Manager** installed) surface every upcoming structure timer, manual fleet op, and moon extraction on a dedicated **FC Opportunities** board — turn any opportunity into a pre-filled form-up broadcast in one click.

[![Latest Version](https://img.shields.io/packagist/v/mattfalahe/seat-discord-pings)](https://packagist.org/packages/mattfalahe/seat-discord-pings)
[![License](https://img.shields.io/badge/license-GPL--2.0-blue.svg)](https://github.com/MattFalahe/seat-discord-pings/blob/master/LICENSE)
[![SeAT 5.0](https://img.shields.io/badge/SeAT-5.0-blue)](https://github.com/eveseat/seat)

## Mental model

Two surfaces with clearly separated jobs:

- **Broadcasts Calendar** — *what is being broadcast and when*. Shows your scheduled pings and manual broadcast history. Nothing else.
- **FC Opportunities** — *what is coming up that an FC might want to broadcast about*. Shows structure timers, mining extractions, and manual fleet ops ingested from other plugins via Manager Core's EventBus. Plan from here; the broadcasts you create from this board land on the Calendar.

SeAT Broadcast works perfectly fine standalone — without Manager Core installed it's a pure Discord webhook sender. Every cross-plugin integration is `class_exists`-guarded and optional.

## Features

### Core (works standalone)

- 📢 **Send broadcasts to Discord** with rich embeds, role and member mentions, channel links, doctrine integration
- 📅 **Schedule pings** for any future EVE time, one-off or recurring (hourly/daily/weekly/monthly)
- ✏️ **Edit / delete scheduled pings** — recurring series changes apply from the new time onwards
- 🕒 **EVE → local time auto-conversion**: every EVE timestamp gains a hover tooltip showing your browser-local time; high-priority surfaces (Calendar, FC Opportunities, Scheduled list) also show an inline `· HH:MM local` pill. Browser-detected via `Intl.DateTimeFormat()` — DST-safe, no per-user configuration
- 🔀 **Enter In: [EVE/UTC | My local]** toggle on the schedule form. Default is EVE/UTC (FC convention); switch to local and the form converts to UTC on submit
- 📆 **Broadcasts Calendar** — scheduled pings + manual broadcast history, color-coded by webhook
- 📜 **Broadcast History** with resend capability
- 📝 **Personal + global templates** that keep every box of the form, webhooks and mentions included
- ✍️ **Formatting bar** on every message box, with a **Discord time** picker that turns an EVE or local time into a timestamp everyone reads in their own time zone
- 💡 **Suggestions as you type** — your own characters for FC Name, systems and the spots in them for Formup Location, and what you've typed before for Comms and Doctrine
- 🧾 **Send form defaults** — Settings > Send Form starts Send and Schedule empty or from your defaults, with the FC name as the sender's main
- 🔕 **@everyone and @here switches** — turn either off in Settings > Send Form and no broadcast pings it, a scheduled one included
- 🧪 **Webhook testing** before going live
- 🧹 **Bulk-clear** inactive scheduled pings older than 7 or 30 days (Fleet Coordinator tier only)
- 🔐 **Webhook URLs encrypted at rest** + TLS verification on every Discord send
- 🚦 **Per-webhook rate limiting** (configurable per-minute and per-hour caps)
- ‼️ **PREPING ‼️** broadcast type alongside Fleet / Announcement / Message
- 🎨 **Visual color picker** for embed colours
- 📡 **Multi-webhook send** to fan out a single broadcast across channels
- 🙋 **Ping Requests for line members** — buttons you set up in Settings, each with its own webhook and role mention. An emergency button posts the moment it's pressed, then stays under Active requests for 10 minutes so the sender can add to it, each answer updating that same message without a second ping; the others show the message first and have a per-member cooldown. Members keep saved forms per button, and every message names the SeAT main character, the corporation and, with seat-connector, the Discord account. Requests also show on FC Opportunities for 24 hours, where an FC can form up from one
- 🤝 **Answering requests** — each request's Discord message links FCs to the Send form, filled in from the request and from what its button sets for answers. Once an FC's broadcast goes out, the message gets an **Answered by** line and the member sees a **Handled by** badge on their page

### With Manager Core + Structure Manager

- 🎯 **FC Opportunities board** — focused planning surface listing upcoming structure timers and manual fleet ops with live countdowns. It shows in the sidebar with Manager Core alone, holding member requests until Structure Manager or Mining Manager fill it
- 🛰️ **Structure timer ingest** — auto-detected reinforce / anchor / fuel timers + manually entered ops flow in via the `structure_manager.timer.*` event family
- ⚔️ / 🛡️ / 📌 op-type icons for hostile / defense / generic ops
- 📨 **Pre-timer reminder pings** at T-24h and T-1h (per-webhook opt-in via `Receive structure timer alerts` flag)
- 🏢 **Corp-scoped webhook routing** — a webhook can be scoped to one corporation so alerts only fire for that corp's events
- 📡 **Live coordination badge** — every FC Opportunities row shows `📡 N scheduled` (global count of formup broadcasts already planned for that op) so FCs don't duplicate effort
- 🔐 **Structure Manager's own permissions honoured** — with Structure Manager 2.0.5 or later and its "Require Structure Manager permissions in other plugins" switch on, a timer shows only to those holding View Structure Board there, on the board and on Form-up and Schedule alike. Those rows carry a lock. Off by default

### With Manager Core + Mining Manager (v2.0.1+)

- ⛏️ **Mining extractions on FC Opportunities** — moon extractions appear as a distinct mining category with their fleet-able window (48h, or up to 96h with a moon drilling rig)
- 🏞️ **Multi-FC friendly** — mining ops welcome multiple formup pings (different timezones, fleet sizes, drops across the window); the badge stays informational
- 📨 **T-2h pre-expiry alerts** (per-webhook opt-in via `Receive mining extraction alerts` flag)
- 🔗 **Deep link** from any mining row to the Mining Manager extraction detail page (ore composition, jackpot status, countdowns)

### Publishes events to Manager Core (HR Manager + future subscribers)

- 📡 **`pings.broadcast.sent`** — fired after every successful Discord broadcast (manual, scheduled, test, pre-event alert)
- 📡 **`pings.formup.scheduled`** — fired when an FC schedules a broadcast correlated with a tactical event (the strongest "this user is acting as an active FC" signal)

### Diagnostics & operations

- 🩺 **Diagnostics for server admins** at `/discord-pings/diagnostic`: Health Checks, Master Test, System Validation, Settings Health, Data Integrity and Broadcast Trace, which follows one scheduled broadcast, timer or ping request step by step. Not in the menu; Settings and Help link to it for whoever can open it
- 🩺 **Plugin Health reports**: tick "Receive Plugin Health reports" on a webhook in an admin channel to be told when a ping request button or a webhook will not work the next time somebody uses it. Sent when that changes, weekly while it lasts, and once when it's fixed
- 🗺️ **Notification Routing Map** (Settings > Routing Map) — read-only snapshot showing which webhooks fire for each event, with corp scope + active/dormant state
- 📚 **In-plugin Help & Documentation** with scenario-driven permissions docs, EVE→local time explanation, full feature reference

## Requirements

- **SeAT** 5.0+
- **PHP** 8.0+
- **Laravel** 10.0+
- **Discord webhook URLs**
- **Queue worker + scheduler** running for scheduled pings and EventBus delivery
- *Optional* — Manager Core, Structure Manager, Mining Manager and HR Manager (for the cross-plugin integrations described above), seat-connector with its Discord driver (adds the sender's Discord name to Ping Requests, members pinged by name or picked from a list on the broadcast forms, and your Discord roles to pick from in Settings), seat-fitting (doctrines to pick from on the broadcast forms)

Help & Documentation has a Plugins & Ecosystem page that shows which of them this server has, and Key Features marks each feature whose plugin is missing.

## Installation

```bash
composer require mattfalahe/seat-discord-pings
```

SeAT auto-runs migrations and publishes assets on container restart. For Docker installs:

```bash
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml down
docker compose -f docker-compose.yml -f docker-compose.mariadb.yml -f docker-compose.traefik.yml up -d
```

## Permissions

Two-tier model for scheduled-broadcast surfaces (Calendar, FC Opportunities, scheduled list):

| Permission | Tier | What it grants |
|---|---|---|
| `discordpings.view` | baseline | The menu and Help & Documentation, nothing else |
| `discordpings.line_member` | member | Ping Requests: the buttons and saved forms. Needs `view` as well |
| `discordpings.send` | **FC** | Send manual broadcasts. Schedule + see + manage own scheduled pings. Use FC Opportunities planner. See own pings on the Calendar |
| `discordpings.send_multiple` | extra | Send a single broadcast to multiple webhooks at once |
| `discordpings.view_history` | baseline | See own broadcast history (Calendar + History page) |
| `discordpings.view_all_history` | extra | See every user's broadcast history. Includes `view_history` |
| `discordpings.manage_webhooks` | admin | "Manage Settings": the whole Settings page (webhooks / roles / channels / staging / PAP types / ping request buttons / structure-timer + mining-alert toggles / routing map) |
| `discordpings.manage_scheduled` | **Fleet Coordinator** | Adds visibility + control over OTHER users' scheduled pings, plus the bulk-clear of inactive pings (stacks ON TOP of the FC tier) |
| `discordpings.manage_templates` | baseline | Manage own broadcast templates |
| `discordpings.manage_global_templates` | admin | Manage global broadcast templates visible to everyone. Includes `manage_templates` |
| `discordpings.admin` | admin | See every ping request button and member request. Timers still follow the user's own corporations and roles |
| SeAT's **Administrator** tick | server admin | Everything above, and Diagnostics at `/discord-pings/diagnostic`. It is a tick on the user in SeAT, so no role or permission gives it |

The Help & Documentation page inside the plugin has a **Permissions** section with six role recipes (Line Member / Solo FC / Regular FC / Fleet Coordinator / Auditor / Plugin Admin) showing the exact permission combinations to assign — start there.

## Settings page

One section at a time, from the menu on the left. Saving brings you back to the section you were in.

| Section | What lives here |
|---|---|
| Webhooks | Create / edit / delete / test Discord webhooks. Per-webhook flags for structure + mining alerts and Plugin Health reports, corp scope, embed colour |
| Roles | Roles available for `@role` mentions in broadcasts |
| Channels | Pre-registered channels for inline `#channel` links |
| Staging Locations | Pre-registered staging spots for quick formup-location selection |
| PAP Types | Configurable PAP categories (Strategic / Peacetime / CTA seeded by default) |
| Send Form | Whether broadcasts may ping @everyone and @here, whether Send and Schedule start empty or from defaults, the defaults for every box but the message, and whether the FC name starts as the sender's main |
| Ping Requests | The buttons line members can press: type, webhook, role to ping, sections and their boxes, cooldown, limits by Broadcast permission, corporation or alliance, and what an FC's answer starts from |
| Structure Timers | Master toggles for pre-event alerts (structure + mining), default formup lead time, MC / SM / MM detection badges |
| Routing Map | Read-only snapshot of which webhooks will fire for each event right now, with corp scope + master switch state |

## Form-up workflow

1. Open **FC Opportunities** (sidebar; visible whenever Manager Core is installed)
2. Pick a row (structure timer, fleet op, or mining extraction)
3. Click one of the action buttons:
   - **📤 Form-up** — opens the Send Broadcast page pre-filled with urgent "forming up NOW" copy + PREPING embed type. Use when staging right now
   - **🕒 Schedule** — opens the Scheduled Broadcast form pre-filled, defaulting to the timer minus your configured formup lead time (5–720 min, set on Settings > Structure Timers)
   - **ℹ️ Details** — deep-links to the source plugin's detail page (Structure Manager structure board or Mining Manager extraction view)
4. Review, adjust, submit
5. The resulting scheduled or sent broadcast naturally appears on the Calendar via the standard broadcast pipeline

A member's request answers the same way: **Form-up** on its row, or the **Form up in SeAT** link in its Discord message. Either one only opens a request the FC could see on the board, and it counts as answered once the broadcast goes out.

## Integration with seat-fitting

Auto-detects both `CryptaTech/seat-fitting` and `Denngarr/seat-fitting`. Doctrine dropdown appears on the broadcast forms with clickable links in Discord embeds. Falls back to plain-text doctrine field if no fitting plugin is installed.

## Time zones

All times are stored and processed in **EVE Time (UTC)** — single source of truth. The user-facing layer auto-converts to the viewer's browser timezone:

- Every EVE timestamp in the plugin carries a **hover tooltip** with the full local date/time (e.g. `Local: 2026-05-25, 14:00 EDT`)
- High-priority surfaces (Calendar event modal, FC Opportunities EVE-time column, Scheduled Broadcasts list, scheduled-ping prefill banner) also show an **inline pill**: `2026-05-25 18:00 EVE · 14:00 local`
- The schedule form has an **Enter In: [EVE/UTC | My local]** toggle so FCs can choose their input convention. Default is EVE/UTC; switch to local and the form converts to UTC on submit
- Help & Documentation page shows your **detected browser timezone** with a live sample so you can verify what the browser reports

Same conversion mechanism as Discord / Google Calendar / GitHub. DST-safe via the browser's IANA timezone database.

## Scheduled jobs

| Command | Schedule | Purpose |
|---|---|---|
| `discordpings:process-scheduled` | every minute | Sends due scheduled pings; handles rate-limit retries within a 15-minute safety window |
| `discordpings:cleanup-history` | daily | Prunes broadcast history (90-day retention) + resolved tactical events (14-day retention). Both windows configurable in `discordpings.config.php` |
| `discordpings:plugin-health` | daily | Checks ping request buttons and asks Discord about each active webhook, then sends the Plugin Health report to webhooks with "Receive Plugin Health reports" ticked, when the list has changed or weekly while anything is outstanding. `--show` prints the findings and sends nothing, `--force` sends now |

All three are auto-registered in SeAT's schedule on install or upgrade.

## Troubleshooting

Start with Diagnostics (`/discord-pings/diagnostic`, server admins only). Its Master Test checks the tables, the encryption of webhook addresses, scheduled broadcasts going out, where alerts go, the link to Manager Core and every ping request button, and says what to do about each warning. Broadcast Trace answers "my broadcast didn't go out" and "I pressed the button and nothing happened".

Quick checks if you can't open Diagnostics:

- **Pings not sending**: verify Laravel queue worker + scheduler are running. Run `docker compose exec front php artisan schedule:list` to confirm `discordpings:process-scheduled` is registered
- **Webhook test fails**: verify the URL starts with `https://discord.com/api/webhooks/`. Confirm the webhook wasn't deleted in Discord
- **Permission issues**: assign permissions via SeAT's Access Management UI. The Help & Documentation page's Permissions section has role recipes for the common patterns
- **Sidebar entry missing for FC Opportunities**: requires Manager Core installed (class_exists detection). Structure Manager or Mining Manager fill the board, but the entry shows without them
- **Mining extractions not appearing**: requires Mining Manager **v2.0.1+** (the version that ships the EventBus publisher). Check Settings > Structure Timers for the Mining Manager detection badge
- **Stale data**: run `docker compose exec front php artisan migrate:status` to confirm all migrations applied (look for `Yes` next to every `discord_*` migration)

## Rate limits

Discord enforces ~30 requests/minute per webhook. The plugin enforces its own configurable per-webhook caps (default 10/min, 100/hour — set in `config/discordpings.php`). Rate-limited sends retry on the next cron tick within a 15-minute safety window before being marked failed.

## Support

- **Issues**: [GitHub Issues](https://github.com/MattFalahe/seat-discord-pings/issues)
- **SeAT Discord**: [SeAT community Discord](https://discord.gg/azquy29nqs)
- **SeAT Docs**: [docs.eveseat.net](https://docs.eveseat.net/)
- **Support my work**: I'm an EVE Online Partner. If you buy something in the [EVE Online store](https://store.eveonline.com/), enter my creator code `MATTFALAHE` at checkout. It costs you nothing extra and supports my plugins.

## Contributing

1. Fork the repo
2. Create a feature branch (`git checkout -b feature/AmazingFeature`)
3. Commit changes
4. Open a Pull Request

## License

GPL-2.0-or-later — see [LICENSE](LICENSE).

## Credits

- Created by [Matt Falahe](https://github.com/MattFalahe)
- Built for the [SeAT](https://github.com/eveseat/seat) Alliance / Corporation Management Platform
- Inspired by the EVE Online community's need for better fleet communication tools

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for detailed release notes.
