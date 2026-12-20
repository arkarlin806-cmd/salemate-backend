<?php

namespace App\Http\Controllers\Api\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:150'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'brand' => ['nullable', 'string', 'max:150'],
            'min_price' => ['nullable', 'numeric', 'min:0'],
            'max_price' => [
                'nullable',
                'numeric',
                'min:0',
                'gte:min_price',
            ],
            'sort' => [
                'nullable',
                Rule::in([
                    'newest',
                    'oldest',
                    'price_low',
                    'price_high',
                    'name_asc',
                    'name_desc',
                ]),
            ],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:48'],
        ]);

        $query = Product::query()
            ->where('status', 'active')
            ->whereHas('variants', function ($variant) {
                $variant->where('is_active', true);
            })
            ->with([
                'category:id,name,slug',
                'variants' => function ($variant) {
                    $variant->where('is_active', true)
                        ->select([
                            'id',
                            'product_id',
                            'name',
                            'sku',
                            'price',
                            'compare_at_price',
                            'attributes',
                            'is_active',
                        ]);
                },
                'images' => function ($image) {
                    $image->select([
                        'id',
                        'product_id',
                        'product_variant_id',
                        'image_path',
                        'alt_text',
                        'is_primary',
                        'sort_order',
                    ])->orderByDesc('is_primary')
                        ->orderBy('sort_order');
                },
            ])
            ->withMin([
                'variants as min_price' => fn($q) =>
                $q->where('is_active', true),
            ], 'price')
            ->withMax([
                'variants as max_price' => fn($q) =>
                $q->where('is_active', true),
            ], 'price');

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);

            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhereHas('variants', function ($variant) use ($search) {
                        $variant->where('is_active', true)
                            ->where(function ($v) use ($search) {
                                $v->where('sku', 'like', "%{$search}%")
                                    ->orWhere('barcode', 'like', "%{$search}%");
                            });
                    });
            });
        }

        if (!empty($validated['category_id'])) {
            $query->where('category_id', $validated['category_id']);
        }

        if (!empty($validated['brand'])) {
            $query->where('brand', $validated['brand']);
        }

        if (isset($validated['min_price'])) {
            $query->whereHas('variants', function ($variant) use ($validated) {
                $variant->where('is_active', true)
                    ->where('price', '>=', $validated['min_price']);
            });
        }

        if (isset($validated['max_price'])) {
            $query->whereHas('variants', function ($variant) use ($validated) {
                $variant->where('is_active', true)
                    ->where('price', '<=', $validated['max_price']);
            });
        }

        match ($validated['sort'] ?? 'newest') {
            'oldest' => $query->oldest(),
            'price_low' => $query->orderBy('min_price'),
            'price_high' => $query->orderByDesc('max_price'),
            'name_asc' => $query->orderBy('name'),
            'name_desc' => $query->orderByDesc('name'),
            default => $query->latest(),
        };

        $products = $query->paginate(
            $validated['per_page'] ?? 12
        )->withQueryString();

        return response()->json([
            'success' => true,
            'data' => $products,
            'filters' => [
                'categories' => Category::query()
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get(['id', 'name', 'slug']),
                'brands' => Product::query()
                    ->where('status', 'active')
                    ->whereNotNull('brand')
                    ->where('brand', '!=', '')
                    ->distinct()
                    ->orderBy('brand')
                    ->pluck('brand'),
            ],
        ]);
    }

    public function show(string $slug)
    {
        $product = Product::query()
            ->where('slug', $slug)
            ->where('status', 'active')
            ->whereHas('variants', function ($variant) {
                $variant->where('is_active', true);
            })
            ->with([
                'category:id,name,slug',
                'variants' => function ($variant) {
                    $variant->where('is_active', true);
                },
                'images' => function ($image) {
                    $image->orderByDesc('is_primary')
                        ->orderBy('sort_order');
                },
            ])
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'data' => $product,
        ]);
    }
}
