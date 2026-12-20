<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\DeliveryRate;
use App\Models\DeliveryService;
use App\Models\DeliveryTownship;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class DeliveryRateController extends Controller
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

    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $query = DeliveryRate::query()
            ->with([
                'deliveryService:id,name,code',
                'township:id,region,township',
            ]);

        // if ($request->filled('search')) {
        //     $search = trim($request->search);

        //     $query->whereHas('deliveryService', function ($q) use ($search) {
        //         $q->where('name', 'like', "%{$search}%");
        //     })->orWhereHas('township', function ($q) use ($search) {
        //         $q->where('township', 'like', "%{$search}%")
        //             ->orWhere('region', 'like', "%{$search}%");
        //     });
        // }
        if ($request->filled('search')) {
            $search = trim($request->search);

            $query->where(function ($q) use ($search) {
                $q->whereHas('deliveryService', function ($serviceQuery) use ($search) {
                    $serviceQuery->where('name', 'like', "%{$search}%");
                })->orWhereHas('township', function ($townshipQuery) use ($search) {
                    $townshipQuery
                        ->where('township', 'like', "%{$search}%")
                        ->orWhere('region', 'like', "%{$search}%");
                });
            });
        }

        if ($request->filled('delivery_service_id')) {
            $query->where(
                'delivery_service_id',
                $request->integer('delivery_service_id')
            );
        }

        if ($request->filled('delivery_township_id')) {
            $query->where(
                'delivery_township_id',
                $request->integer('delivery_township_id')
            );
        }

        if ($request->filled('status')) {
            $query->where(
                'is_active',
                $request->status === 'active'
            );
        }

        $rates = $query
            ->orderByDesc('id')
            ->paginate(min($request->integer('per_page', 15), 100));

        return response()->json($rates);
    }

    public function options(Request $request)
    {
        $this->authorizeAdmin($request);

        return response()->json([
            'services' => DeliveryService::query()
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'code']),

            'townships' => DeliveryTownship::query()
                ->where('is_active', true)
                ->orderBy('region')
                ->orderBy('township')
                ->get(['id', 'region', 'township']),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'delivery_service_id' => [
                'required',
                'integer',
                'exists:delivery_services,id',
            ],
            'delivery_township_id' => [
                'required',
                'integer',
                'exists:delivery_townships,id',
            ],
            'base_fee' => ['required', 'numeric', 'min:0'],
            'additional_weight_fee' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'free_delivery_minimum' => [
                'nullable',
                'numeric',
                'min:0',
            ],
            'estimated_days_min' => [
                'required',
                'integer',
                'min:0',
            ],
            'estimated_days_max' => [
                'required',
                'integer',
                'gte:estimated_days_min',
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $exists = DeliveryRate::query()
            ->where('delivery_service_id', $validated['delivery_service_id'])
            ->where('delivery_township_id', $validated['delivery_township_id'])
            ->exists();

        if ($exists) {
            return response()->json([
                'message' => 'ဒီ Delivery Service နဲ့ Township အတွက် Rate ရှိပြီးသားဖြစ်ပါတယ်။',
                'errors' => [
                    'delivery_township_id' => [
                        'This delivery rate already exists.',
                    ],
                ],
            ], 422);
        }

        $rate = DeliveryRate::create([
            ...$validated,
            'additional_weight_fee' =>
            $validated['additional_weight_fee'] ?? 0,
            'free_delivery_minimum' =>
            $validated['free_delivery_minimum'] ?? null,
            'is_active' => $validated['is_active'] ?? true,
        ]);

        $rate->load([
            'deliveryService:id,name,code',
            'township:id,region,township',
        ]);

        return response()->json([
            'message' => 'Delivery Rate အသစ်ထည့်ပြီးပါပြီ။',
            'data' => $rate,
        ], 201);
    }

    public function show(Request $request, DeliveryRate $deliveryRate)
    {
        $this->authorizeAdmin($request);

        return response()->json([
            'data' => $deliveryRate->load([
                'deliveryService:id,name,code',
                'township:id,region,township',
            ]),
        ]);
    }

    public function update(Request $request, DeliveryRate $deliveryRate)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'delivery_service_id' => [
                'sometimes',
                'required',
                'integer',
                'exists:delivery_services,id',
            ],
            'delivery_township_id' => [
                'sometimes',
                'required',
                'integer',
                'exists:delivery_townships,id',
            ],
            'base_fee' => ['sometimes', 'required', 'numeric', 'min:0'],
            'additional_weight_fee' => [
                'sometimes',
                'nullable',
                'numeric',
                'min:0',
            ],
            'free_delivery_minimum' => [
                'sometimes',
                'nullable',
                'numeric',
                'min:0',
            ],
            'estimated_days_min' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],
            'estimated_days_max' => [
                'sometimes',
                'required',
                'integer',
                'min:0',
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $serviceId = $validated['delivery_service_id']
            ?? $deliveryRate->delivery_service_id;

        $townshipId = $validated['delivery_township_id']
            ?? $deliveryRate->delivery_township_id;

        $duplicate = DeliveryRate::query()
            ->where('delivery_service_id', $serviceId)
            ->where('delivery_township_id', $townshipId)
            ->where('id', '!=', $deliveryRate->id)
            ->exists();

        if ($duplicate) {
            return response()->json([
                'message' => 'ဒီ Service နဲ့ Township အတွက် Rate ရှိပြီးသားဖြစ်ပါတယ်။',
            ], 422);
        }

        $minDays = $validated['estimated_days_min']
            ?? $deliveryRate->estimated_days_min;

        $maxDays = $validated['estimated_days_max']
            ?? $deliveryRate->estimated_days_max;

        if ($maxDays < $minDays) {
            return response()->json([
                'message' => 'Estimated maximum days သည် minimum days ထက် မငယ်ရပါ။',
            ], 422);
        }

        $deliveryRate->update($validated);

        return response()->json([
            'message' => 'Delivery Rate ပြင်ဆင်ပြီးပါပြီ။',
            'data' => $deliveryRate->fresh()->load([
                'deliveryService:id,name,code',
                'township:id,region,township',
            ]),
        ]);
    }

    public function toggleStatus(Request $request, DeliveryRate $deliveryRate)
    {
        $this->authorizeAdmin($request);

        $deliveryRate->update([
            'is_active' => !$deliveryRate->is_active,
        ]);

        return response()->json([
            'message' => 'Delivery Rate Status ပြောင်းလဲပြီးပါပြီ။',
            'data' => $deliveryRate->fresh(),
        ]);
    }

    public function destroy(Request $request, DeliveryRate $deliveryRate)
    {
        $this->authorizeAdmin($request);

        $deliveryRate->delete();

        return response()->json([
            'message' => 'Delivery Rate ဖျက်ပြီးပါပြီ။',
        ]);
    }
}
