<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\BusinessSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AdminSettingsController extends Controller
{
    public function __construct(
        protected BusinessSettingService $settings
    ) {}

    private function authorizeAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->hasRole('admin'),
            403,
            'Unauthorized. Admin access required.'
        );
    }

    /**
     * GET /api/admin/settings
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        return response()->json([
            'success' => true,
            'data' => $this->settings->all(),
        ]);
    }

    /**
     * GET /api/admin/settings/{group}
     */
    public function show(
        Request $request,
        string $group
    ): JsonResponse {
        $this->authorizeAdmin($request);

        abort_unless(
            array_key_exists(
                $group,
                BusinessSettingService::DEFAULTS
            ),
            404,
            'Settings group not found.'
        );

        return response()->json([
            'success' => true,
            'group' => $group,
            'data' => $this->settings->group($group),
        ]);
    }

    /**
     * PUT /api/admin/settings/{group}
     */
    public function update(
        Request $request,
        string $group
    ): JsonResponse {
        $this->authorizeAdmin($request);

        abort_unless(
            array_key_exists(
                $group,
                BusinessSettingService::DEFAULTS
            ),
            404,
            'Settings group not found.'
        );

        $rules = match ($group) {
            'general' => [
                'values' => ['required', 'array'],
                'values.business_name' => [
                    'sometimes',
                    'required',
                    'string',
                    'max:150',
                ],
                'values.business_email' => [
                    'sometimes',
                    'nullable',
                    'email',
                    'max:150',
                ],
                'values.business_phone' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:30',
                ],
                'values.business_address' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:500',
                ],
                'values.business_description' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:2000',
                ],
                'values.logo' => [
                    'sometimes',
                    'nullable',
                    'string',
                    'max:500',
                ],
            ],

            'orders' => [
                'values' => ['required', 'array'],
                'values.require_customer_confirmation' => [
                    'sometimes',
                    'boolean',
                ],
                'values.allow_cod' => [
                    'sometimes',
                    'boolean',
                ],
                'values.allow_bank_transfer' => [
                    'sometimes',
                    'boolean',
                ],
                'values.allow_mobile_wallet' => [
                    'sometimes',
                    'boolean',
                ],
                'values.default_order_status' => [
                    'sometimes',
                    Rule::in(['pending']),
                ],
            ],

            'notifications' => [
                'values' => ['required', 'array'],
                'values.new_order_notification' => [
                    'sometimes',
                    'boolean',
                ],
                'values.new_message_notification' => [
                    'sometimes',
                    'boolean',
                ],
                'values.failed_delivery_notification' => [
                    'sometimes',
                    'boolean',
                ],
                'values.email_notifications' => [
                    'sometimes',
                    'boolean',
                ],
            ],

            'system' => [
                'values' => ['required', 'array'],
                'values.timezone' => [
                    'sometimes',
                    'string',
                    Rule::in(['Asia/Yangon', 'UTC', 'Asia/Bangkok']),
                ],
                'values.currency' => [
                    'sometimes',
                    Rule::in(['MMK', 'USD']),
                ],
                'values.date_format' => [
                    'sometimes',
                    Rule::in(['d M Y', 'Y-m-d', 'd/m/Y']),
                ],
                'values.language' => [
                    'sometimes',
                    Rule::in(['my', 'en']),
                ],
            ],

            default => [],
        };

        $validated = $request->validate($rules);

        $updated = $this->settings->updateGroup(
            $group,
            $validated['values'],
            $request->user()->id
        );

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'event' => 'admin.settings.updated',
            'description' => "Updated {$group} settings.",
            'properties' => [
                'group' => $group,
                'keys' => array_keys($validated['values']),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Settings saved successfully.',
            'group' => $group,
            'data' => $updated,
        ]);
    }
}
