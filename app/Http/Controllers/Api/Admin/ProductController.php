<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

class ProductController extends Controller
{
    public function index(Request $request)
    {
        $products = Product::query()
            ->with(['category', 'primaryImage', 'variants'])
            ->withCount(['variants', 'images'])
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('brand', 'like', "%{$search}%")
                        ->orWhereHas('variants', function ($variant) use ($search) {
                            $variant->where('sku', 'like', "%{$search}%")
                                ->orWhere('barcode', 'like', "%{$search}%");
                        });
                });
            })
            ->when(
                $request->category_id,
                fn($q, $id) =>
                $q->where('category_id', $id)
            )
            ->when(
                $request->status,
                fn($q, $status) =>
                $q->where('status', $status)
            )
            ->latest()
            ->paginate($request->integer('per_page', 12));

        return response()->json([
            'success' => true,
            'data' => $products,
        ]);
    }

    public function show(Product $product)
    {
        $product->load([
            'category',
            'variants',
            'images',
            'primaryImage',
        ]);

        return response()->json([
            'success' => true,
            'data' => $product,
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('is_active', true),
            ],
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
            'has_variants' => ['required', 'boolean'],
            'attributes' => ['nullable', 'array'],

            'variants' => ['required', 'array', 'min:1'],
            'variants.*.name' => ['nullable', 'string', 'max:150'],
            'variants.*.sku' => ['required', 'string', 'max:100', 'distinct', 'unique:product_variants,sku'],
            'variants.*.barcode' => ['nullable', 'string', 'max:100', 'distinct', 'unique:product_variants,barcode'],
            'variants.*.attributes' => ['nullable', 'array'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.weight' => ['nullable', 'numeric', 'min:0'],
            'variants.*.is_active' => ['sometimes', 'boolean'],

            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        if (!$validated['has_variants'] && count($validated['variants']) !== 1) {
            return response()->json([
                'success' => false,
                'message' => 'A product without variants must have exactly one default variant.',
            ], 422);
        }

        $uploadedPaths = [];

        try {
            $product = DB::transaction(function () use (
                $validated,
                $request,
                &$uploadedPaths
            ) {
                $product = Product::create([
                    'category_id' => $validated['category_id'] ?? null,
                    'name' => $validated['name'],
                    'slug' => $this->uniqueSlug($validated['name']),
                    'brand' => $validated['brand'] ?? null,
                    'description' => $validated['description'] ?? null,
                    'status' => $validated['status'],
                    'has_variants' => $validated['has_variants'],
                    'attributes' => $validated['attributes'] ?? null,
                ]);

                foreach ($validated['variants'] as $variantData) {
                    $product->variants()->create([
                        'name' => $variantData['name'] ?? null,
                        'sku' => $variantData['sku'],
                        'barcode' => $variantData['barcode'] ?? null,
                        'attributes' => $variantData['attributes'] ?? null,
                        'price' => $variantData['price'],
                        'compare_at_price' => $variantData['compare_at_price'] ?? null,
                        'cost_price' => $variantData['cost_price'] ?? null,
                        'weight' => $variantData['weight'] ?? null,
                        'is_active' => $variantData['is_active'] ?? true,
                    ]);
                }

                foreach ($request->file('images', []) as $index => $image) {
                    // $path = $image->store('products', 'public');
                    $path = $image->store('products', 'b2');
                    $uploadedPaths[] = $path;

                    $product->images()->create([
                        'image_path' => $path,
                        'alt_text' => $product->name,
                        'is_primary' => $index === 0,
                        'sort_order' => $index,
                    ]);
                }

                return $product;
            });

            return response()->json([
                'success' => true,
                'message' => 'Product created successfully.',
                'data' => $product->load([
                    'category',
                    'variants',
                    'images',
                    'primaryImage',
                ]),
            ], 201);
        } catch (Throwable $e) {
            foreach ($uploadedPaths as $path) {
                Storage::disk('b2')->delete($path);
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to create product.',
            ], 500);
        }
    }

    public function update(Request $request, Product $product)
    {
        \Illuminate\Support\Facades\Log::info('PRODUCT IMAGE UPLOAD DEBUG', [
            'content_type' => $request->header('Content-Type'),
            'has_images' => $request->hasFile('images'),
            'files' => collect($request->file('images', []))
                ->map(function ($file) {
                    return [
                        'original_name' => $file->getClientOriginalName(),
                        'client_mime' => $file->getClientMimeType(),
                        'detected_mime' => $file->getMimeType(),
                        'extension' => $file->getClientOriginalExtension(),
                        'size' => $file->getSize(),
                        'is_valid' => $file->isValid(),
                        'error' => $file->getError(),
                    ];
                })
                ->values()
                ->toArray(),
        ]);
        $validated = $request->validate([
            'category_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')
                    ->where('is_active', true),
            ],
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string'],
            'status' => ['required', Rule::in(['draft', 'active', 'archived'])],
            'has_variants' => ['required', 'boolean'],
            'attributes' => ['nullable', 'array'],

            'variants' => ['sometimes', 'required', 'array', 'min:1'],
            'variants.*.id' => [
                'nullable',
                'integer',
                Rule::exists('product_variants', 'id')
                    ->where('product_id', $product->id),
            ],
            'variants.*.name' => ['nullable', 'string', 'max:150'],
            'variants.*.sku' => [
                'required',
                'string',
                'max:100',
                'distinct',
            ],
            'variants.*.barcode' => ['nullable', 'string', 'max:100', 'distinct'],
            'variants.*.attributes' => ['nullable', 'array'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.compare_at_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.cost_price' => ['nullable', 'numeric', 'min:0'],
            'variants.*.weight' => ['nullable', 'numeric', 'min:0'],
            'variants.*.is_active' => ['sometimes', 'boolean'],

            'images' => ['nullable', 'array', 'max:10'],
            'images.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        foreach ($validated['variants'] ?? [] as $variantData) {
            $skuQuery = ProductVariant::where('sku', $variantData['sku']);

            if (!empty($variantData['id'])) {
                $skuQuery->where('id', '!=', $variantData['id']);
            }

            if ($skuQuery->exists()) {
                return response()->json([
                    'success' => false,
                    'message' => 'This SKU is already used by another variant.',
                    'errors' => [
                        'variants' => ['Duplicate SKU: ' . $variantData['sku']],
                    ],
                ], 422);
            }

            if (!empty($variantData['barcode'])) {
                $barcodeQuery = ProductVariant::where(
                    'barcode',
                    $variantData['barcode']
                );

                if (!empty($variantData['id'])) {
                    $barcodeQuery->where('id', '!=', $variantData['id']);
                }

                if ($barcodeQuery->exists()) {
                    return response()->json([
                        'success' => false,
                        'message' => 'This barcode is already used.',
                    ], 422);
                }
            }
        }

        if (
            isset($validated['variants']) &&
            !$validated['has_variants'] &&
            count($validated['variants']) !== 1
        ) {
            return response()->json([
                'success' => false,
                'message' => 'A product without variants must have exactly one default variant.',
            ], 422);
        }

        $uploadedPaths = [];

        try {
            DB::transaction(function () use (
                $validated,
                $request,
                $product,
                &$uploadedPaths
            ) {
                $product->update([
                    'category_id' => $validated['category_id'] ?? null,
                    'name' => $validated['name'],
                    'slug' => $this->uniqueSlug(
                        $validated['name'],
                        $product->id
                    ),
                    'brand' => $validated['brand'] ?? null,
                    'description' => $validated['description'] ?? null,
                    'status' => $validated['status'],
                    'has_variants' => $validated['has_variants'],
                    'attributes' => $validated['attributes'] ?? null,
                ]);

                if (isset($validated['variants'])) {
                    foreach ($validated['variants'] as $variantData) {
                        $variant = isset($variantData['id'])
                            ? $product->variants()->findOrFail($variantData['id'])
                            : new ProductVariant();

                        $variant->product()->associate($product);

                        $variant->fill([
                            'name' => $variantData['name'] ?? null,
                            'sku' => $variantData['sku'],
                            'barcode' => $variantData['barcode'] ?? null,
                            'attributes' => $variantData['attributes'] ?? null,
                            'price' => $variantData['price'],
                            'compare_at_price' => $variantData['compare_at_price'] ?? null,
                            'cost_price' => $variantData['cost_price'] ?? null,
                            'weight' => $variantData['weight'] ?? null,
                            'is_active' => $variantData['is_active'] ?? true,
                        ]);

                        $variant->save();
                    }
                }

                foreach ($request->file('images', []) as $image) {
                    // $path = $image->store('products', 'public');
                    $path = $image->store('products', 'b2');
                    $uploadedPaths[] = $path;

                    $product->images()->create([
                        'image_path' => $path,
                        'alt_text' => $product->name,
                        'is_primary' => !$product->images()->exists(),
                        'sort_order' => $product->images()->count(),
                    ]);
                }
            });

            return response()->json([
                'success' => true,
                'message' => 'Product updated successfully.',
                'data' => $product->fresh()->load([
                    'category',
                    'variants',
                    'images',
                    'primaryImage',
                ]),
            ]);
        } catch (Throwable $e) {
            foreach ($uploadedPaths as $path) {
                Storage::disk('b2')->delete($path);
            }

            report($e);

            return response()->json([
                'success' => false,
                'message' => 'Unable to update product.',
            ], 500);
        }
    }

    public function destroy(Product $product)
    {
        $product->delete();

        return response()->json([
            'success' => true,
            'message' => 'Product archived successfully.',
        ]);
    }


    private function uniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name);

        if ($base === '') {
            $base = 'product';
        }

        $slug = $base;
        $counter = 1;

        while (
            Product::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists()
        ) {
            $slug = $base . '-' . $counter++;
        }

        return $slug;
    }
}
