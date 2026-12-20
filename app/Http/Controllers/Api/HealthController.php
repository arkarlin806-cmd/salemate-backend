<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Application API is working!',
            'data' => [
                'application' => config('app.name'),
                'status' => 'healthy',
            ],
        ], 200);
    }
}
