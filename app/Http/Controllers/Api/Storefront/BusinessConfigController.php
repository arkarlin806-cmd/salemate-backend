<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Services\BusinessSettingService;
use Illuminate\Http\JsonResponse;

class BusinessConfigController extends Controller
{
    public function __invoke(
        BusinessSettingService $settings
    ): JsonResponse {
        $all = $settings->all();

        // Only expose customer-safe settings.
        return response()->json([
            'success' => true,
            'data' => [
                'general' => [
                    'business_name' =>
                    $all['general']['business_name'],
                    'business_email' =>
                    $all['general']['business_email'],
                    'business_phone' =>
                    $all['general']['business_phone'],
                    'business_address' =>
                    $all['general']['business_address'],
                    'business_description' =>
                    $all['general']['business_description'],
                    'logo' =>
                    $all['general']['logo'],
                ],
                'system' => [
                    'timezone' =>
                    $all['system']['timezone'],
                    'currency' =>
                    $all['system']['currency'],
                    'date_format' =>
                    $all['system']['date_format'],
                    'language' =>
                    $all['system']['language'],
                ],
            ],
        ]);
    }
}
