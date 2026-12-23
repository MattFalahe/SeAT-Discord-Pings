<?php
namespace DiscordPings\Http\Controllers;

use Illuminate\Routing\Controller;
use DiscordPings\Http\Controllers\Concerns\ComesBackToSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use DiscordPings\Models\DiscordWebhook;
use DiscordPings\Helpers\DiscordHelper;
use DiscordPings\Services\PingRequests\ErrorText;

class WebhookController extends Controller
{
    use ComesBackToSettings;

    /** Webhooks had pages of their own before Settings held them, and links to those still work. */
    public function index()
    {
        return $this->toSettings('webhooks');
    }

    /**
     * Store new webhook
     */
    public function store(Request $request)
    {
        try {
            $validated = $this->validateForSettings('webhooks', $request, [
                'name' => 'required|string|max:255',
                'webhook_url' => 'required|url|starts_with:https://discord.com/api/webhooks/',
                'channel_type' => 'nullable|string|max:50',
                'embed_color' => 'required|string|regex:/^#[0-9A-Fa-f]{6}$/',
                'receives_structure_alerts' => 'nullable|boolean',
                'receives_mining_alerts' => 'nullable|boolean',
                'receives_plugin_health' => 'nullable|boolean',
                'is_active' => 'nullable|boolean',
                'corporation_id' => 'nullable|integer',
                'role_ids' => 'nullable|array',
                'role_ids.*' => 'exists:roles,id',
            ]);

            $webhook = DiscordWebhook::create([
                'name' => $validated['name'],
                'webhook_url' => $validated['webhook_url'],
                'channel_type' => $validated['channel_type'] ?? null,
                'embed_color' => $validated['embed_color'],
                'is_active' => $request->boolean('is_active'),
                'receives_structure_alerts' => $request->boolean('receives_structure_alerts'),
                'receives_mining_alerts' => $request->boolean('receives_mining_alerts'),
                'receives_plugin_health' => $request->boolean('receives_plugin_health'),
                'corporation_id' => $request->filled('corporation_id') ? (int) $request->input('corporation_id') : null,
                'created_by' => auth()->id(),
            ]);

            if (!empty($validated['role_ids'])) {
                $webhook->roles()->sync($validated['role_ids']);
            }

            return $this->toSettings('webhooks')->with('success', 'Webhook created successfully!');
                
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Discord Pings webhook store error: ' . $e->getMessage());
            return $this->toSettings('webhooks')->with('error', 'Failed to create webhook. Please check logs.');
        }
    }

    /**
     * Update webhook
     */
    public function update(Request $request, $id)
    {
        try {
            $webhook = DiscordWebhook::findOrFail($id);

            $validated = $this->validateForSettings('webhooks', $request, [
                'name' => 'required|string|max:255',
                // The form never carries the saved address, so empty means keep it.
                'webhook_url' => 'nullable|url|starts_with:https://discord.com/api/webhooks/',
                'channel_type' => 'nullable|string|max:50',
                'embed_color' => 'required|string|regex:/^#[0-9A-Fa-f]{6}$/',
                'is_active' => 'boolean',
                'receives_structure_alerts' => 'nullable|boolean',
                'receives_mining_alerts' => 'nullable|boolean',
                'receives_plugin_health' => 'nullable|boolean',
                'corporation_id' => 'nullable|integer',
                'role_ids' => 'nullable|array',
                'role_ids.*' => 'exists:roles,id',
            ]);

            if (! empty($validated['webhook_url'])) {
                $webhook->webhook_url = $validated['webhook_url'];
            }

            $webhook->update([
                'name' => $validated['name'],
                'channel_type' => $validated['channel_type'] ?? null,
                'embed_color' => $validated['embed_color'],
                // An unticked box sends nothing, so nothing has to mean off.
                'is_active' => $request->boolean('is_active'),
                'receives_structure_alerts' => $request->boolean('receives_structure_alerts'),
                'receives_mining_alerts' => $request->boolean('receives_mining_alerts'),
                'receives_plugin_health' => $request->boolean('receives_plugin_health'),
                'corporation_id' => $request->filled('corporation_id') ? (int) $request->input('corporation_id') : null,
            ]);

            // The form has no role list, so a save without one leaves the stored roles alone.
            if ($request->has('role_ids')) {
                $webhook->roles()->sync($validated['role_ids'] ?? []);
            }

            return $this->toSettings('webhooks')->with('success', 'Webhook updated successfully!');
                
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('Discord Pings webhook update error: ' . $e->getMessage());
            return $this->toSettings('webhooks')->with('error', 'Failed to update webhook. Please check logs.');
        }
    }

    /**
     * Delete webhook
     */
    public function destroy($id)
    {
        try {
            $webhook = DiscordWebhook::findOrFail($id);
            $webhook->delete();

            return $this->toSettings('webhooks')->with('success', 'Webhook deleted successfully!');
        } catch (\Exception $e) {
            Log::error('Discord Pings webhook delete error: ' . $e->getMessage());
            return $this->toSettings('webhooks')->with('error', 'Failed to delete webhook. Please check logs.');
        }
    }

    /**
     * Test webhook
     */
    public function test($id)
    {
        try {
            $webhook = DiscordWebhook::findOrFail($id);
            
            // Create test data
            $testData = [
                'message' => 'This is a test broadcast from SeAT Broadcast plugin.',
                'fc_name' => 'Test FC',
                'formup_location' => 'Test System',
                'pap_type' => 'Strategic',
                'comms' => 'Test Comms Channel',
                'doctrine' => 'Test Ships',
                'embed_color' => '#00FF00'
            ];
            
            $helper = new DiscordHelper();
            
            // Create a test user object
            $testUser = (object) [
                'id' => auth()->id() ?? 0,
                'name' => auth()->user()->name ?? 'System Test'
            ];
            
            $result = $helper->sendPing($webhook, $testData, $testUser);

            if ($result['success']) {
                return response()->json([
                    'success' => true, 
                    'message' => 'Test successful! Check your Discord channel.'
                ]);
            } else {
                Log::error('Discord webhook test failed', [
                    'webhook_id' => $id,
                    'error' => $result['error'] ?? 'Unknown error'
                ]);
                
                return response()->json([
                    'success' => false, 
                    'message' => 'Test failed: ' . ($result['error'] ?? 'Unknown error')
                ], 400);
            }
        } catch (\Exception $e) {
            $error = ErrorText::safe($e->getMessage());

            Log::error('Discord Pings webhook test error', [
                'webhook_id' => $id,
                'error' => $error,
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Test failed: ' . $error
            ], 500);
        }
    }
}
