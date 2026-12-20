<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\InventoryStock;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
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
     * Inventory overview.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'warehouse_id' => [
                'nullable',
                'integer',
                'exists:warehouses,id',
            ],
            'stock_status' => [
                'nullable',
                Rule::in(['all', 'low', 'out', 'available']),
            ],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = InventoryStock::query()
            ->with([
                'warehouse:id,name,code',
                'variant:id,product_id,name,sku,price,is_active',
                'variant.product:id,name,slug',
            ]);

        if (!empty($validated['warehouse_id'])) {
            $query->where(
                'warehouse_id',
                $validated['warehouse_id']
            );
        }

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);

            $query->whereHas('variant', function ($variantQuery) use ($search) {
                $variantQuery->where('sku', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhereHas('product', function ($productQuery) use ($search) {
                        $productQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $status = $validated['stock_status'] ?? 'all';

        if ($status === 'low') {
            $query->whereRaw(
                '(quantity - reserved_quantity) <= low_stock_threshold'
            );
        } elseif ($status === 'out') {
            $query->whereRaw(
                '(quantity - reserved_quantity) <= 0'
            );
        } elseif ($status === 'available') {
            $query->whereRaw(
                '(quantity - reserved_quantity) > 0'
            );
        }

        $stocks = $query
            ->latest('updated_at')
            ->paginate($validated['per_page'] ?? 15);

        $stocks->getCollection()->transform(function ($stock) {
            return [
                'id' => $stock->id,
                'warehouse' => $stock->warehouse,
                'product' => $stock->variant?->product,
                'variant' => $stock->variant,
                'quantity' => $stock->quantity,
                'reserved_quantity' => $stock->reserved_quantity,
                'available_quantity' => $stock->available_quantity,
                'low_stock_threshold' => $stock->low_stock_threshold,
                'is_low_stock' => $stock->is_low_stock,
                'updated_at' => $stock->updated_at,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => $stocks,
        ]);
    }

    /**
     * Stock In / Stock Out / Adjustment.
     *
     * in: quantity is the amount to add.
     * out: quantity is the amount to remove.
     * adjustment: new_quantity is the physical stock count.
     */
    public function adjust(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'warehouse_id' => [
                'required',
                'integer',
                'exists:warehouses,id',
            ],
            'product_variant_id' => [
                'required',
                'integer',
                'exists:product_variants,id',
            ],
            'type' => [
                'required',
                Rule::in(['stock_in', 'stock_out', 'adjustment']),
            ],
            'quantity' => [
                'required_if:type,stock_in,stock_out',
                'nullable',
                'integer',
                'min:1',
                'max:1000000',
            ],
            'new_quantity' => [
                'required_if:type,adjustment',
                'nullable',
                'integer',
                'min:0',
                'max:1000000',
            ],
            'low_stock_threshold' => [
                'nullable',
                'integer',
                'min:0',
                'max:1000000',
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $result = DB::transaction(function () use ($request, $validated) {

            // Serialize inventory changes within this warehouse.
            $warehouse = Warehouse::query()
                ->whereKey($validated['warehouse_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            if (!$warehouse) {
                throw ValidationException::withMessages([
                    'warehouse_id' => [
                        'Active warehouse မရှိပါ။',
                    ],
                ]);
            }

            $variant = ProductVariant::query()
                ->whereKey($validated['product_variant_id'])
                ->lockForUpdate()
                ->first();

            if (!$variant || !$variant->is_active) {
                throw ValidationException::withMessages([
                    'product_variant_id' => [
                        'Active product variant မရှိပါ။',
                    ],
                ]);
            }

            $stock = InventoryStock::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            if (!$stock) {
                $stock = InventoryStock::create([
                    'warehouse_id' => $warehouse->id,
                    'product_variant_id' => $variant->id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                    'low_stock_threshold' => 5,
                ]);
            }

            $before = (int) $stock->quantity;
            $reserved = (int) $stock->reserved_quantity;

            if ($validated['type'] === 'stock_in') {
                $after = $before + (int) $validated['quantity'];
                $movementQuantity = (int) $validated['quantity'];
            } elseif ($validated['type'] === 'stock_out') {
                $movementQuantity = -(int) $validated['quantity'];
                $after = $before + $movementQuantity;

                if ($after < $reserved) {
                    throw ValidationException::withMessages([
                        'quantity' => [
                            "Reserved Stock {$reserved} ခု ရှိနေသောကြောင့် ဒီအရေအတွက်ကို လျှော့၍မရပါ။",
                        ],
                    ]);
                }
            } else {
                $after = (int) $validated['new_quantity'];

                if ($after < $reserved) {
                    throw ValidationException::withMessages([
                        'new_quantity' => [
                            "Reserved Stock {$reserved} ခုထက် လျော့၍ Adjustment လုပ်၍မရပါ။",
                        ],
                    ]);
                }

                $movementQuantity = $after - $before;
            }

            $stock->quantity = $after;

            if (
                array_key_exists('low_stock_threshold', $validated)
                && $validated['low_stock_threshold'] !== null
            ) {
                $stock->low_stock_threshold =
                    $validated['low_stock_threshold'];
            }

            $stock->save();

            $movement = StockMovement::create([
                'warehouse_id' => $warehouse->id,
                'product_variant_id' => $variant->id,
                'type' => $validated['type'],
                'quantity' => $movementQuantity,
                'quantity_before' => $before,
                'quantity_after' => $after,
                'created_by' => $request->user()->id,
                'notes' => $validated['notes'] ?? null,
            ]);

            return [
                'stock' => $stock->fresh([
                    'warehouse',
                    'variant.product',
                ]),
                'movement' => $movement,
            ];
        }, 3);

        return response()->json([
            'success' => true,
            'message' => 'Stock ပြင်ဆင်မှု အောင်မြင်ပါသည်။',
            'data' => [
                'stock' => [
                    'id' => $result['stock']->id,
                    'quantity' => $result['stock']->quantity,
                    'reserved_quantity' => $result['stock']->reserved_quantity,
                    'available_quantity' => $result['stock']->available_quantity,
                    'low_stock_threshold' => $result['stock']->low_stock_threshold,
                    'is_low_stock' => $result['stock']->is_low_stock,
                ],
                'movement' => $result['movement'],
            ],
        ]);
    }

    /**
     * Stock movement history.
     */
    public function movements(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'warehouse_id' => [
                'nullable',
                'integer',
                'exists:warehouses,id',
            ],
            'product_variant_id' => [
                'nullable',
                'integer',
                'exists:product_variants,id',
            ],
            'type' => [
                'nullable',
                Rule::in(['stock_in', 'stock_out', 'adjustment']),
            ],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = StockMovement::query()
            ->with([
                'warehouse:id,name,code',
                'variant:id,product_id,name,sku',
                'variant.product:id,name',
                'user:id,name,email',
            ]);

        foreach (['warehouse_id', 'product_variant_id', 'type'] as $field) {
            if (!empty($validated[$field])) {
                $query->where($field, $validated[$field]);
            }
        }

        $movements = $query
            ->latest()
            ->paginate($validated['per_page'] ?? 20);

        return response()->json([
            'success' => true,
            'data' => $movements,
        ]);
    }

    /**
     * Active warehouses for inventory dropdown.
     */
    public function warehouses(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $warehouses = Warehouse::query()
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'code',
                'is_default',
            ]);

        return response()->json([
            'success' => true,
            'data' => $warehouses,
        ]);
    }

    /**
     * Product variants for inventory dropdown.
     */
    public function variants(Request $request): JsonResponse
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
        ]);

        $query = ProductVariant::query()
            ->where('is_active', true)
            ->with('product:id,name,slug');

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);

            $query->where(function ($q) use ($search) {
                $q->where('sku', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhereHas('product', function ($productQuery) use ($search) {
                        $productQuery->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $variants = $query
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return response()->json([
            'success' => true,
            'data' => $variants->map(fn($variant) => [
                'id' => $variant->id,
                'name' => $variant->name,
                'sku' => $variant->sku,
                'price' => $variant->price,
                'product' => $variant->product,
            ]),
        ]);
    }
}
