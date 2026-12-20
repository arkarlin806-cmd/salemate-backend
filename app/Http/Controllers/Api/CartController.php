<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CartController extends Controller
{
    /**
     * Get or create the authenticated user's active cart.
     */
    private function getActiveCart(int $userId): Cart
    {
        return Cart::firstOrCreate(
            [
                'user_id' => $userId,
                'status' => 'active',
            ]
        );
    }

    /**
     * Display cart.
     */
    public function index(Request $request): JsonResponse
    {
        $cart = $this->getActiveCart($request->user()->id);

        $cart->load([
            'items.product:id,name,slug,status',
            'items.variant:id,product_id,name,sku,price,is_active',
            'items.product.images:id,product_id,image_path,is_primary,sort_order',
        ]);

        $items = $cart->items->map(function ($item) {
            $variant = $item->variant;

            if (!$variant || !$item->product) {
                return null;
            }

            $currentPrice = (float) $variant->price;
            $addedPrice = (float) $item->unit_price_at_added;

            return [
                'id' => $item->id,
                'product' => [
                    'id' => $item->product->id,
                    'name' => $item->product->name,
                    'slug' => $item->product->slug,
                ],
                'variant' => [
                    'id' => $variant->id,
                    'name' => $variant->name,
                    'sku' => $variant->sku,
                ],
                'image' => $item->product->images
                    ->sortByDesc('is_primary')
                    ->sortBy('sort_order')
                    ->first()?->image_path,
                'quantity' => $item->quantity,
                'unit_price' => $currentPrice,
                'added_price' => $addedPrice,
                'price_changed' => $currentPrice !== $addedPrice,
                'line_total' => round(
                    $currentPrice * $item->quantity,
                    2
                ),
            ];
        })->filter()->values();

        $subtotal = round(
            $items->sum('line_total'),
            2
        );

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $cart->id,
                'items' => $items,
                'items_count' => $items->sum('quantity'),
                'subtotal' => $subtotal,
                'currency' => 'MMK',
            ],
        ]);
    }

    /**
     * Add product variant to cart.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'product_variant_id' => [
                'required',
                'integer',
                'exists:product_variants,id',
            ],
            'quantity' => [
                'required',
                'integer',
                'min:1',
                'max:99',
            ],
        ]);

        $result = DB::transaction(function () use (
            $request,
            $validated
        ) {
            // Lock the user row to reduce concurrent cart creation races.
            $request->user()->newQuery()
                ->whereKey($request->user()->id)
                ->lockForUpdate()
                ->firstOrFail();

            $cart = $this->getActiveCart($request->user()->id);

            $variant = ProductVariant::query()
                ->with('product')
                ->whereKey($validated['product_variant_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !$variant->is_active ||
                !$variant->product ||
                $variant->product->status !== 'active'
            ) {
                abort(422, 'This product is currently unavailable.');
            }

            $item = $cart->items()
                ->where('product_variant_id', $variant->id)
                ->lockForUpdate()
                ->first();

            $newQuantity = ($item?->quantity ?? 0)
                + $validated['quantity'];

            if ($newQuantity > 99) {
                abort(422, 'Maximum cart quantity is 99.');
            }

            if ($item) {
                $item->update([
                    'quantity' => $newQuantity,
                    'unit_price_at_added' => $variant->price,
                ]);
            } else {
                $item = $cart->items()->create([
                    'product_id' => $variant->product_id,
                    'product_variant_id' => $variant->id,
                    'quantity' => $validated['quantity'],
                    'unit_price_at_added' => $variant->price,
                ]);
            }

            return $item;
        });

        return response()->json([
            'success' => true,
            'message' => 'Product added to cart successfully.',
            'data' => [
                'cart_item_id' => $result->id,
                'quantity' => $result->quantity,
            ],
        ], 201);
    }

    /**
     * Update cart item quantity.
     */
    public function update(
        Request $request,
        int $itemId
    ): JsonResponse {
        $validated = $request->validate([
            'quantity' => [
                'required',
                'integer',
                'min:1',
                'max:99',
            ],
        ]);

        $cart = $this->getActiveCart($request->user()->id);

        $item = $cart->items()
            ->with('variant')
            ->whereKey($itemId)
            ->firstOrFail();

        if (
            !$item->variant ||
            !$item->variant->is_active ||
            $item->variant->price <= 0
        ) {
            abort(422, 'This product variant is unavailable.');
        }

        $item->update([
            'quantity' => $validated['quantity'],
            'unit_price_at_added' => $item->variant->price,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Cart quantity updated.',
        ]);
    }

    /**
     * Remove one item from cart.
     */
    public function destroy(
        Request $request,
        int $itemId
    ): JsonResponse {
        $cart = $this->getActiveCart($request->user()->id);

        $cart->items()
            ->whereKey($itemId)
            ->firstOrFail()
            ->delete();

        return response()->json([
            'success' => true,
            'message' => 'Cart item removed.',
        ]);
    }

    /**
     * Clear entire cart.
     */
    public function clear(Request $request): JsonResponse
    {
        $cart = $this->getActiveCart($request->user()->id);

        $cart->items()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Cart cleared successfully.',
        ]);
    }
}
