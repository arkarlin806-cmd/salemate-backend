<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeliveryServiceController extends Controller
{
    /**
     * Admin authorization.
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
     * List delivery services.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $services = DeliveryService::query()
            ->withCount('rates')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->search);

                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($request->filled('status'), function ($query) use ($request) {
                if ($request->status === 'active') {
                    $query->where('is_active', true);
                } elseif ($request->status === 'inactive') {
                    $query->where('is_active', false);
                }
            })
            ->latest()
            ->paginate(min((int) $request->input('per_page', 10), 100));

        return response()->json([
            'success' => true,
            'message' => 'Delivery services retrieved successfully.',
            'data' => $services,
        ]);
    }

    /**
     * Create delivery service.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                'max:60',
                'regex:/^[A-Za-z0-9_-]+$/',
                'unique:delivery_services,code',
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'url', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'supports_cod' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));

        $service = DeliveryService::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Delivery service created successfully.',
            'data' => $service,
        ], 201);
    }

    /**
     * Show one delivery service.
     */
    public function show(Request $request, DeliveryService $deliveryService): JsonResponse
    {
        $this->authorizeAdmin($request);

        $deliveryService->loadCount('rates');

        return response()->json([
            'success' => true,
            'data' => $deliveryService,
        ]);
    }

    /**
     * Update delivery service.
     */
    public function update(
        Request $request,
        DeliveryService $deliveryService
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'code' => [
                'required',
                'string',
                'max:60',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('delivery_services', 'code')
                    ->ignore($deliveryService->id),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
            'website' => ['nullable', 'url', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'supports_cod' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ]);

        $validated['code'] = strtoupper(trim($validated['code']));

        $deliveryService->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Delivery service updated successfully.',
            'data' => $deliveryService->fresh(),
        ]);
    }

    /**
     * Delete delivery service (soft delete).
     */
    public function destroy(
        Request $request,
        DeliveryService $deliveryService
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $deliveryService->delete();

        return response()->json([
            'success' => true,
            'message' => 'Delivery service deleted successfully.',
        ]);
    }

    /**
     * Change active status.
     */
    public function toggleStatus(
        Request $request,
        DeliveryService $deliveryService
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $deliveryService->update([
            'is_active' => !$deliveryService->is_active,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Delivery service status updated.',
            'data' => $deliveryService->fresh(),
        ]);
    }
}
