<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Customer;
use App\Models\Warehouse;
use App\Models\ProductVariant;
use App\Models\InventoryStock;
use App\Models\StockReservation;
use App\Models\DeliveryRate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;

class OrderService
{
    public function createDraft(array $data, int $userId): Order
    {
        return DB::transaction(function () use ($data, $userId) {

            $warehouse = Warehouse::query()
                ->where('is_active', true)
                ->orderByDesc('is_default')
                ->first();

            if (!$warehouse) {
                throw ValidationException::withMessages([
                    'warehouse' => 'Active warehouse မရှိသေးပါ။',
                ]);
            }

            $customerData = $data['customer'];

            $customer = Customer::firstOrNew([
                'phone' => $customerData['phone'],
            ]);

            $customer->name = $customerData['name'];
            $customer->email = $customerData['email'] ?? $customer->email;
            $customer->status = $customer->status ?: 'active';
            $customer->save();

            $subtotal = 0;
            $items = [];

            foreach ($data['items'] as $item) {
                $variant = ProductVariant::query()
                    ->with('product')
                    ->where('is_active', true)
                    ->find($item['product_variant_id']);

                if (!$variant || !$variant->product) {
                    throw ValidationException::withMessages([
                        'items' => 'ရွေးချယ်ထားသော Product မရှိတော့ပါ။',
                    ]);
                }

                $quantity = (int) $item['quantity'];

                $stock = InventoryStock::query()
                    ->where('warehouse_id', $warehouse->id)
                    ->where('product_variant_id', $variant->id)
                    ->lockForUpdate()
                    ->first();

                $available = $stock
                    ? $stock->quantity - $stock->reserved_quantity
                    : 0;

                if ($available < $quantity) {
                    throw ValidationException::withMessages([
                        'items' => "{$variant->product->name} အတွက် Stock မလုံလောက်ပါ။ Available: {$available}",
                    ]);
                }

                $unitPrice = (float) $variant->price;
                $lineTotal = round($unitPrice * $quantity, 2);

                $subtotal += $lineTotal;

                $items[] = [
                    'variant' => $variant,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'line_total' => $lineTotal,
                ];
            }

            // $discount = round((float) ($data['discount_amount'] ?? 0), 2);
            $discount = 0;
            if ($discount < 0 || $discount > $subtotal) {
                throw ValidationException::withMessages([
                    'discount_amount' => 'Discount Amount မမှန်ပါ။',
                ]);
            }

            $deliveryFee = 0;
            $deliveryServiceId = $data['delivery_service_id'] ?? null;
            $townshipId = $data['delivery_township_id'] ?? null;

            if ($deliveryServiceId && $townshipId) {
                $rate = DeliveryRate::query()
                    ->where('delivery_service_id', $deliveryServiceId)
                    ->where('delivery_township_id', $townshipId)
                    ->where('is_active', true)
                    ->first();

                if (!$rate) {
                    throw ValidationException::withMessages([
                        'delivery_service_id' => 'ရွေးချယ်ထားသော Township အတွက် Delivery Rate မရှိပါ။',
                    ]);
                }

                $deliveryFee = (float) $rate->base_fee;

                if (
                    $rate->free_delivery_minimum !== null &&
                    $subtotal >= (float) $rate->free_delivery_minimum
                ) {
                    $deliveryFee = 0;
                }
            }

            // $tax = round((float) ($data['tax_amount'] ?? 0), 2);
            $tax = 0;
            if ($tax < 0) {
                throw ValidationException::withMessages([
                    'tax_amount' => 'Tax Amount မမှန်ပါ။',
                ]);
            }

            $total = round(
                $subtotal - $discount + $deliveryFee + $tax,
                2
            );

            $order = Order::create([
                'order_number' => $this->generateNumber('ORD'),

                'customer_id' => $customer->id,
                'warehouse_id' => $warehouse->id,

                'delivery_service_id' => $deliveryServiceId,
                'delivery_township_id' => $townshipId,

                'created_by' => $userId,

                'channel' => $data['channel'] ?? 'website',
                'external_order_id' => $data['external_order_id'] ?? null,

                'customer_name' => $customerData['name'],
                'customer_phone' => $customerData['phone'],
                'customer_email' => $customerData['email'] ?? null,

                'region' => $data['region'] ?? null,
                'township' => $data['township'] ?? null,
                'city' => $data['city'] ?? null,
                'delivery_address' => $data['delivery_address'] ?? null,
                'landmark' => $data['landmark'] ?? null,

                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'delivery_fee' => $deliveryFee,
                'tax_amount' => $tax,
                'total_amount' => $total,

                'currency' => 'MMK',

                'status' => 'pending_confirmation',
                'payment_status' => 'pending',

                'customer_note' => $data['customer_note'] ?? null,
            ]);

            foreach ($items as $item) {
                $variant = $item['variant'];

                $order->items()->create([
                    'product_id' => $variant->product_id,
                    'product_variant_id' => $variant->id,

                    'product_name' => $variant->product->name,
                    'sku' => $variant->sku,
                    'variant_name' => $variant->name,
                    'attributes' => $variant->attributes,

                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'discount_amount' => 0,
                    'line_total' => $item['line_total'],
                ]);
            }

            // Create payment record. This does NOT mean payment is received.
            $order->payments()->create([
                'method' => $data['payment_method'],
                'provider' => $data['payment_provider'] ?? null,
                'amount' => $total,
                'currency' => 'MMK',
                'status' => 'pending',
            ]);

            // Draft invoice only. Issue it after the order is confirmed.
            $order->invoice()->create([
                'invoice_number' => $this->generateNumber('INV'),
                'status' => 'draft',
                'subtotal' => $subtotal,
                'discount_amount' => $discount,
                'delivery_fee' => $deliveryFee,
                'tax_amount' => $tax,
                'total_amount' => $total,
                'currency' => 'MMK',
            ]);

            return $order->load([
                'items',
                'payments',
                'invoice',
                'deliveryService',
                'deliveryTownship',
            ]);
        });
    }

    public function confirm(Order $order): Order
    {
        return DB::transaction(function () use ($order) {

            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            if ($order->status !== 'pending_confirmation') {
                throw ValidationException::withMessages([
                    'status' => 'ဒီ Order ကို Confirm လုပ်လို့မရပါ။',
                ]);
            }

            if ($order->stockReservations()->where('status', 'reserved')->exists()) {
                throw ValidationException::withMessages([
                    'stock' => 'ဒီ Order အတွက် Stock ကို Reserve လုပ်ပြီးသားဖြစ်ပါတယ်။',
                ]);
            }

            foreach ($order->items as $item) {

                $stock = InventoryStock::query()
                    ->where('warehouse_id', $order->warehouse_id)
                    ->where('product_variant_id', $item->product_variant_id)
                    ->lockForUpdate()
                    ->first();

                if (!$stock) {
                    throw ValidationException::withMessages([
                        'stock' => "Product {$item->product_name} အတွက် Inventory မရှိပါ။",
                    ]);
                }

                $available = $stock->quantity - $stock->reserved_quantity;

                if ($available < $item->quantity) {
                    throw ValidationException::withMessages([
                        'stock' => "{$item->product_name} အတွက် Stock မလုံလောက်တော့ပါ။",
                    ]);
                }

                $stock->reserved_quantity += $item->quantity;
                $stock->save();

                StockReservation::create([
                    'order_id' => $order->id,
                    'warehouse_id' => $order->warehouse_id,
                    'product_variant_id' => $item->product_variant_id,
                    'quantity' => $item->quantity,
                    'status' => 'reserved',
                    'notes' => 'Reserved for ' . $order->order_number,
                ]);
            }

            $order->update([
                'status' => 'confirmed',
                'confirmed_at' => now(),
            ]);

            return $order->fresh([
                'items',
                'payments',
                'invoice',
                'stockReservations',
            ]);
        });
    }

    public function cancel(Order $order): Order
    {
        return DB::transaction(function () use ($order) {

            $order = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            if (!in_array($order->status, [
                'draft',
                'pending_confirmation',
                'confirmed',
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => 'ဒီ Order ကို Cancel လုပ်လို့မရပါ။',
                ]);
            }

            $reservations = StockReservation::query()
                ->where('order_id', $order->id)
                ->where('status', 'reserved')
                ->lockForUpdate()
                ->get();

            foreach ($reservations as $reservation) {

                $stock = InventoryStock::query()
                    ->where('warehouse_id', $reservation->warehouse_id)
                    ->where('product_variant_id', $reservation->product_variant_id)
                    ->lockForUpdate()
                    ->first();

                if ($stock) {
                    $stock->reserved_quantity = max(
                        0,
                        $stock->reserved_quantity - $reservation->quantity
                    );

                    $stock->save();
                }

                $reservation->update([
                    'status' => 'released',
                    'released_at' => now(),
                ]);
            }

            $order->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            return $order->fresh([
                'items',
                'payments',
                'invoice',
                'stockReservations',
            ]);
        });
    }

    private function generateNumber(string $prefix): string
    {
        do {
            $number = $prefix . '-' . now()->format('Ymd') . '-' .
                Str::upper(Str::random(8));
        } while (
            ($prefix === 'ORD' && Order::where('order_number', $number)->exists()) ||
            ($prefix === 'INV' && \App\Models\Invoice::where('invoice_number', $number)->exists())
        );

        return $number;
    }
}
