<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\DeliveryService;
use App\Models\DeliveryTownship;
use Illuminate\Http\JsonResponse;

class DeliveryOptionController extends Controller
{
    public function index(): JsonResponse
    {
        $services = DeliveryService::query()
            ->where('is_active', true)
            ->orderBy('id')
            ->get()
            ->map(fn($service) => [
                'id' => $service->id,
                'name' => $service->name,
            ])
            ->values();

        $townships = DeliveryTownship::query()
            ->where('is_active', true)
            ->orderBy('region')
            ->orderBy('township')
            ->get()
            ->map(fn($township) => [
                'id' => $township->id,
                'name' => $township->township,
                'region' => $township->region,
                'slug' => $township->slug,
                'postal_code' => $township->postal_code,
            ])
            ->values();

        return response()->json([
            'success' => true,
            'data' => [
                'services' => $services,
                'townships' => $townships,
            ],
        ]);
    }
}
