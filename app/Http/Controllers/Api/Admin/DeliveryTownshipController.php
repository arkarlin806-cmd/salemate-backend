<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryTownship;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeliveryTownshipController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        $user = $request->user();

        abort_unless(
            $user && $user->roles()
                ->where('roles.name', 'Administrator')
                ->exists(),
            403,
            'Admin access only.'
        );
    }

    /**
     * List delivery townships.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'region' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $townships = DeliveryTownship::query()
            ->withCount('rates')
            ->when($validated['search'] ?? null, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('township', 'like', "%{$search}%")
                        ->orWhere('region', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('postal_code', 'like', "%{$search}%");
                });
            })
            ->when($validated['region'] ?? null, function ($query, $region) {
                $query->where('region', $region);
            })
            ->when($validated['status'] ?? null, function ($query, $status) {
                $query->where(
                    'is_active',
                    $status === 'active'
                );
            })
            ->orderBy('region')
            ->orderBy('township')
            ->paginate($validated['per_page'] ?? 10);

        return response()->json([
            'success' => true,
            'data' => $townships,
        ]);
    }

    /**
     * Create township.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'region' => ['required', 'string', 'max:100'],
            'township' => [
                'required',
                'string',
                'max:120',
                Rule::unique('delivery_townships', 'township')
                    ->where(fn($query) => $query->where(
                        'region',
                        $request->input('region')
                    )),
            ],
            'slug' => [
                'required',
                'string',
                'max:180',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                'unique:delivery_townships,slug',
            ],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $township = DeliveryTownship::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Delivery township created successfully.',
            'data' => $township,
        ], 201);
    }

    /**
     * Show township.
     */
    public function show(
        Request $request,
        DeliveryTownship $deliveryTownship
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $deliveryTownship->loadCount('rates');

        return response()->json([
            'success' => true,
            'data' => $deliveryTownship,
        ]);
    }

    /**
     * Update township.
     */
    public function update(
        Request $request,
        DeliveryTownship $deliveryTownship
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'region' => ['required', 'string', 'max:100'],
            'township' => [
                'required',
                'string',
                'max:120',
                Rule::unique('delivery_townships', 'township')
                    ->where(fn($query) => $query->where(
                        'region',
                        $request->input('region')
                    ))
                    ->ignore($deliveryTownship->id),
            ],
            'slug' => [
                'required',
                'string',
                'max:180',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('delivery_townships', 'slug')
                    ->ignore($deliveryTownship->id),
            ],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'is_active' => ['required', 'boolean'],
        ]);

        $deliveryTownship->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Delivery township updated successfully.',
            'data' => $deliveryTownship->fresh(),
        ]);
    }

    /**
     * Delete township.
     */
    public function destroy(
        Request $request,
        DeliveryTownship $deliveryTownship
    ): JsonResponse {
        $this->authorizeAdmin($request);

        if ($deliveryTownship->rates()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This township has delivery rates. Remove or reassign those rates before deleting this township.',
            ], 422);
        }

        $deliveryTownship->delete();

        return response()->json([
            'success' => true,
            'message' => 'Delivery township deleted successfully.',
        ]);
    }

    /**
     * Toggle active status.
     */
    public function toggleStatus(
        Request $request,
        DeliveryTownship $deliveryTownship
    ): JsonResponse {
        $this->authorizeAdmin($request);

        $deliveryTownship->update([
            'is_active' => !$deliveryTownship->is_active,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Township status updated successfully.',
            'data' => $deliveryTownship->fresh(),
        ]);
    }
}
