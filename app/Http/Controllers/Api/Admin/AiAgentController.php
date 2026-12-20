<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\AiAgent;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class AiAgentController extends Controller
{
    /**
     * Check admin permission.
     */
    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();

        abort_unless(
            $user && $user->roles()
                ->where('name', 'Administrator')
                ->exists(),
            403,
            'Admin access only.'
        );
    }

    /**
     * Get all AI Agents.
     */
    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $agents = AiAgent::query()
            ->with('creator:id,name,email')
            // ->withCount('creator')
            ->latest()
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'AI Agents retrieved successfully.',
            'data' => $agents,
        ]);
    }

    /**
     * Create AI Agent.
     */
    public function store(Request $request)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:180', 'unique:ai_agents,slug'],
            'description' => ['nullable', 'string'],

            'provider' => ['required', 'string', 'max:50'],
            'model' => ['required', 'string', 'max:100'],

            'system_prompt' => ['nullable', 'string'],
            'welcome_message' => ['nullable', 'string'],
            'fallback_message' => ['nullable', 'string'],

            'temperature' => ['nullable', 'numeric', 'between:0,2'],
            'max_tokens' => ['nullable', 'integer', 'min:1', 'max:100000'],

            'is_active' => ['sometimes', 'boolean'],
            'auto_reply_enabled' => ['sometimes', 'boolean'],
            'order_creation_enabled' => ['sometimes', 'boolean'],
            'require_customer_confirmation' => ['sometimes', 'boolean'],
            'supports_myanmar' => ['sometimes', 'boolean'],
        ]);

        $validated['slug'] = $validated['slug']
            ?: Str::slug($validated['name']);

        // Prevent duplicate generated slugs.
        if (AiAgent::where('slug', $validated['slug'])->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This AI Agent slug already exists.',
            ], 422);
        }

        $validated['created_by'] = $request->user()->id;

        $agent = AiAgent::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'AI Agent created successfully.',
            'data' => $agent,
        ], 201);
    }

    /**
     * Get single AI Agent.
     */
    public function show(Request $request, AiAgent $aiAgent)
    {
        $this->authorizeAdmin($request);

        return response()->json([
            'success' => true,
            'data' => $aiAgent->load('creator:id,name,email'),
        ]);
    }

    /**
     * Update AI Agent.
     */
    public function update(Request $request, AiAgent $aiAgent)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],

            'slug' => [
                'sometimes',
                'required',
                'string',
                'max:180',
                Rule::unique('ai_agents', 'slug')->ignore($aiAgent->id),
            ],

            'description' => ['nullable', 'string'],

            'provider' => ['sometimes', 'required', 'string', 'max:50'],
            'model' => ['sometimes', 'required', 'string', 'max:100'],

            'system_prompt' => ['nullable', 'string'],
            'welcome_message' => ['nullable', 'string'],
            'fallback_message' => ['nullable', 'string'],

            'temperature' => ['sometimes', 'numeric', 'between:0,2'],
            'max_tokens' => ['sometimes', 'integer', 'min:1', 'max:100000'],

            'is_active' => ['sometimes', 'boolean'],
            'auto_reply_enabled' => ['sometimes', 'boolean'],
            'order_creation_enabled' => ['sometimes', 'boolean'],
            'require_customer_confirmation' => ['sometimes', 'boolean'],
            'supports_myanmar' => ['sometimes', 'boolean'],
        ]);

        $aiAgent->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'AI Agent updated successfully.',
            'data' => $aiAgent->fresh(),
        ]);
    }

    /**
     * Activate / Deactivate AI Agent.
     */
    public function toggleStatus(Request $request, AiAgent $aiAgent)
    {
        $this->authorizeAdmin($request);

        $aiAgent->update([
            'is_active' => !$aiAgent->is_active,
        ]);

        return response()->json([
            'success' => true,
            'message' => $aiAgent->is_active
                ? 'AI Agent activated successfully.'
                : 'AI Agent deactivated successfully.',
            'data' => $aiAgent->fresh(),
        ]);
    }

    /**
     * Delete AI Agent.
     */
    public function destroy(Request $request, AiAgent $aiAgent)
    {
        $this->authorizeAdmin($request);

        $aiAgent->delete();

        return response()->json([
            'success' => true,
            'message' => 'AI Agent deleted successfully.',
        ]);
    }
}
