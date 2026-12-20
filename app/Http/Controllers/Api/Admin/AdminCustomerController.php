<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AdminCustomerController extends Controller
{
    private function authorizeAdmin(Request $request): void
    {
        abort_unless(
            $request->user()?->hasRole('admin'),
            403,
            'Admin access only.'
        );
    }

    /**
     * Customer list
     */
    public function index(Request $request)
    {
        $this->authorizeAdmin($request);

        $query = Customer::query()
            ->with(['defaultAddress'])
            ->withCount('orders');

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        $customers = $query
            ->latest()
            ->paginate(min((int) $request->query('per_page', 15), 100));

        return response()->json([
            'success' => true,
            'data' => $customers,
        ]);
    }

    /**
     * Customer detail
     */
    public function show(Request $request, Customer $customer)
    {
        $this->authorizeAdmin($request);

        $customer->load([
            'user:id,name,email,email_verified_at',
            'addresses',
            'orders' => fn($query) => $query
                ->latest()
                ->select([
                    'id',
                    'customer_id',
                    'order_number',
                    'channel',
                    'total_amount',
                    'currency',
                    'status',
                    'payment_status',
                    'created_at',
                ]),
        ]);

        return response()->json([
            'success' => true,
            'data' => $customer,
        ]);
    }

    /**
     * Update customer profile and addresses
     */
    public function update(Request $request, Customer $customer)
    {
        $this->authorizeAdmin($request);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'notes' => ['nullable', 'string'],
            'status' => ['required', Rule::in([
                'active',
                'inactive',
                'blocked',
            ])],

            'addresses' => ['sometimes', 'array'],
            'addresses.*.id' => ['nullable', 'integer'],
            'addresses.*.label' => ['nullable', 'string', 'max:50'],
            'addresses.*.recipient_name' => ['required', 'string', 'max:150'],
            'addresses.*.phone' => ['required', 'string', 'max:30'],
            'addresses.*.region' => ['nullable', 'string', 'max:100'],
            'addresses.*.township' => ['required', 'string', 'max:120'],
            'addresses.*.city' => ['nullable', 'string', 'max:120'],
            'addresses.*.address_line' => ['required', 'string'],
            'addresses.*.landmark' => ['nullable', 'string', 'max:255'],
            'addresses.*.postal_code' => ['nullable', 'string', 'max:20'],
            'addresses.*.country' => ['nullable', 'string', 'max:100'],
            'addresses.*.is_default' => ['sometimes', 'boolean'],
        ]);

        DB::transaction(function () use ($customer, $validated) {
            $customer->update([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'notes' => $validated['notes'] ?? null,
                'status' => $validated['status'],
            ]);

            if (array_key_exists('addresses', $validated)) {
                $defaultIndex = collect($validated['addresses'])
                    ->search(fn($address) => !empty($address['is_default']));

                // Keep only one default address.
                $customer->addresses()->update([
                    'is_default' => false,
                ]);

                foreach ($validated['addresses'] as $index => $address) {
                    $addressData = collect($address)
                        ->except('id')
                        ->toArray();

                    $addressData['is_default'] = $index === $defaultIndex;

                    if (!empty($address['id'])) {
                        $customer->addresses()
                            ->whereKey($address['id'])
                            ->update($addressData);
                    } else {
                        $customer->addresses()->create($addressData);
                    }
                }
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Customer information updated successfully.',
            'data' => $customer->fresh()->load([
                'addresses',
                'defaultAddress',
            ]),
        ]);
    }

    /**
     * Soft delete customer
     */
    public function destroy(Request $request, Customer $customer)
    {
        $this->authorizeAdmin($request);

        // Keep order history. Customer is soft-deleted only.
        $customer->delete();

        return response()->json([
            'success' => true,
            'message' => 'Customer archived successfully.',
        ]);
    }
}
