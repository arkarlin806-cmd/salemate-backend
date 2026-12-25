<?php

namespace App\Services;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\DB;

class BusinessSettingService
{
    /**
     * Default settings.
     */
    public const DEFAULTS = [
        'general' => [
            'business_name' => 'SaleMate',
            'business_email' => '',
            'business_phone' => '',
            'business_address' => '',
            'business_description' => '',
            'logo' => null,
        ],

        'orders' => [
            'require_customer_confirmation' => true,
            'allow_cod' => true,
            'allow_bank_transfer' => true,
            'allow_mobile_wallet' => true,
            'default_order_status' => 'pending',
        ],

        'notifications' => [
            'new_order_notification' => true,
            'new_message_notification' => true,
            'failed_delivery_notification' => true,
            'email_notifications' => false,
        ],

        'system' => [
            'timezone' => 'Asia/Yangon',
            'currency' => 'MMK',
            'date_format' => 'd M Y',
            'language' => 'my',
        ],
    ];

    /**
     * Get all settings with defaults.
     */
    public function all(): array
    {
        $result = self::DEFAULTS;

        $settings = BusinessSetting::query()->get();

        foreach ($settings as $setting) {
            $result[$setting->group][$setting->key] =
                $setting->value['value'] ?? null;
        }

        return $result;
    }

    /**
     * Get one settings group.
     */
    public function group(string $group): array
    {
        $defaults = self::DEFAULTS[$group] ?? [];

        $settings = BusinessSetting::query()
            ->where('group', $group)
            ->get();

        foreach ($settings as $setting) {
            $defaults[$setting->key] =
                $setting->value['value'] ?? null;
        }

        return $defaults;
    }

    /**
     * Save a settings group.
     */
    public function updateGroup(
        string $group,
        array $values,
        ?int $userId
    ): array {
        abort_unless(
            array_key_exists($group, self::DEFAULTS),
            422,
            'Invalid settings group.'
        );

        $allowedKeys = array_keys(self::DEFAULTS[$group]);

        DB::transaction(function () use (
            $group,
            $values,
            $allowedKeys,
            $userId
        ) {
            foreach ($values as $key => $value) {
                abort_unless(
                    in_array($key, $allowedKeys, true),
                    422,
                    "Invalid setting key: {$key}"
                );

                BusinessSetting::updateOrCreate(
                    [
                        'group' => $group,
                        'key' => $key,
                    ],
                    [
                        'value' => ['value' => $value],
                        'updated_by' => $userId,
                    ]
                );
            }
        });

        return $this->group($group);
    }
}
