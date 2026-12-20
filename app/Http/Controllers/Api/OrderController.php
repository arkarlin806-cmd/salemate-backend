<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\OrderService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use App\Models\Payment;
use App\Models\Shipment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function __construct(
        protected OrderService $orderService
    ) {}

    public function index(Request $request)
    {
        $orders = Order::query()
            ->where('created_by', $request->user()->id)
            ->with([
                'items',
                'payments',
                'invoice',
            ])
            ->latest()
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'Orders retrieved successfully.',
            'data' => $orders,
        ]);
    }
    /**
     * Admin: List all customer orders.
     */
    public function adminIndex(Request $request)
    {
        abort_unless(
            $request->user()->hasRole('admin'),
            403,
            'Admin access only.'
        );

        $orders = Order::query()
            ->with([
                'items',
                'payments',
                'invoice',
                'shipments',
            ])
            ->latest()
            ->paginate(15);

        return response()->json([
            'success' => true,
            'message' => 'All orders retrieved successfully.',
            'data' => $orders,
        ]);
    }

    /**
     * Admin: Show any customer order.
     */
    public function adminShow(Request $request, Order $order)
    {
        abort_unless(
            $request->user()->hasRole('admin'),
            403,
            'Admin access only.'
        );

        return response()->json([
            'success' => true,
            'data' => $order->load([
                'items',
                'payments',
                'shipments',
                'invoice',
                'deliveryService',
                'deliveryTownship',
                'refunds',
                'stockReservations',
            ]),
        ]);
    }

    /**
     * Create order draft.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'customer.name' => ['required', 'string', 'max:255'],
            'customer.phone' => ['required', 'string', 'max:30'],
            'customer.email' => ['nullable', 'email', 'max:255'],

            'channel' => [
                'nullable',
                Rule::in(['website', 'telegram', 'viber']),
            ],

            'external_order_id' => ['nullable', 'string', 'max:255'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.product_variant_id' => [
                'required',
                'integer',
                'distinct',
                'exists:product_variants,id',
            ],
            'items.*.quantity' => [
                'required',
                'integer',
                'min:1',
                'max:10000',
            ],

            'delivery_service_id' => [
                'nullable',
                'required_with:delivery_township_id',
                'exists:delivery_services,id',
            ],

            'delivery_township_id' => [
                'nullable',
                'required_with:delivery_service_id',
                'exists:delivery_townships,id',
            ],

            'region' => ['nullable', 'string', 'max:150'],
            'township' => ['required', 'string', 'max:150'],
            'city' => ['nullable', 'string', 'max:150'],
            'delivery_address' => ['required', 'string', 'max:2000'],
            'landmark' => ['nullable', 'string', 'max:255'],

            'payment_method' => [
                'required',
                Rule::in(['cod', 'online']),
            ],

            'payment_provider' => [
                'nullable',
                'required_if:payment_method,online',
                'string',
                'max:50',
            ],

            'customer_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $order = $this->orderService->createDraft(
            $validated,
            $request->user()->id
        );

        return response()->json([
            'success' => true,
            'message' => 'Order Draft ကို ဖန်တီးပြီးပါပြီ။ Customer Confirmation စောင့်ဆိုင်းနေပါသည်။',
            'data' => $order,
        ], 201);
    }

    /**
     * Show a single order.
     */
    // public function show(Request $request, Order $order)
    // {
    //     abort_unless(
    //         $order->created_by === $request->user()->id,
    //         403,
    //         'ဒီ Order ကို ကြည့်ရှုခွင့်မရှိပါ။'
    //     );

    //     return response()->json([
    //         'success' => true,
    //         'data' => $order->load([
    //             'items',
    //             'payments',
    //             'invoice',
    //             'shipments',
    //             'refunds',
    //             'stockReservations',
    //             'deliveryService',
    //             'deliveryTownship',
    //         ]),
    //     ]);
    // }

    /**
     * Confirm after customer has explicitly approved the order.
     */
    public function confirm(Request $request, Order $order)
    {
        $isOwner = (int) $order->created_by === (int) $request->user()->id;
        $isAdmin = $request->user()->hasRole('admin');

        abort_unless(
            $isOwner || $isAdmin,
            403,
            'ဒီ Order ကို ပြင်ဆင်ခွင့်မရှိပါ။'
        );
        $request->validate([
            'customer_confirmed' => ['required', 'accepted'],
        ]);

        $order = $this->orderService->confirm($order);

        return response()->json([
            'success' => true,
            'message' => 'Customer Confirmation ရရှိပြီး Order ကို Confirm လုပ်ပြီးပါပြီ။',
            'data' => $order,
        ]);
    }

    /**
     * Cancel order.
     */
    public function cancel(Request $request, Order $order)
    {
        $isOwner = (int) $order->created_by === (int) $request->user()->id;
        $isAdmin = $request->user()->hasRole('admin');

        abort_unless(
            $isOwner || $isAdmin,
            403,
            'ဒီ Order ကို ပြင်ဆင်ခွင့်မရှိပါ။'
        );

        $order = $this->orderService->cancel($order);

        return response()->json([
            'success' => true,
            'message' => 'Order ကို Cancel လုပ်ပြီးပါပြီ။',
            'data' => $order,
        ]);
    }

    public function show(Request $request, Order $order)
    {
        abort_unless(
            (int) $order->created_by === (int) $request->user()->id,
            403,
            'ဒီ Order ကို ကြည့်ရှုခွင့်မရှိပါ။'
        );

        return response()->json([
            'success' => true,
            'data' => $order->load([
                'items',
                'payments',
                'shipments',
                'invoice',
                'deliveryService',
                'deliveryTownship',
            ]),
        ]);
    }
    public function updatePayment(
        Request $request,
        Order $order,
        Payment $payment
    ) {
        $isOwner = (int) $order->created_by === (int) $request->user()->id;
        $isAdmin = $request->user()->hasRole('admin');

        abort_unless(
            $isOwner || $isAdmin,
            403,
            'ဒီ Order ကို ပြင်ဆင်ခွင့်မရှိပါ။'
        );
        abort_unless(
            (int) $payment->order_id === (int) $order->id,
            404,
            'Payment record မတွေ့ပါ။'
        );

        $validated = $request->validate([
            'status' => [
                'required',
                Rule::in([
                    'pending',
                    'processing',
                    'paid',
                    'failed',
                    'cancelled',
                ]),
            ],
            'transaction_reference' => [
                'nullable',
                'string',
                'max:255',
            ],
            'failure_reason' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $result = DB::transaction(function () use (
            $order,
            $payment,
            $validated
        ) {
            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $lockedPayment = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->findOrFail($payment->id);

            if ($lockedOrder->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'order' => 'Cancelled Order ရဲ့ Payment ကို ပြင်လို့မရပါ။',
                ]);
            }

            if (
                $lockedPayment->status === 'paid' &&
                $validated['status'] !== 'paid'
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Paid Payment ကို ဒီ API ကနေ ပြန်လည်ပြောင်းလဲ၍မရပါ။ Refund Workflow ကို အသုံးပြုပါ။',
                ]);
            }

            if (
                $lockedPayment->status === 'cancelled' &&
                $validated['status'] !== 'cancelled'
            ) {
                throw ValidationException::withMessages([
                    'status' => 'Cancelled Payment ကို ပြန်လည်အသုံးပြု၍မရပါ။',
                ]);
            }

            $lockedPayment->status = $validated['status'];

            if (array_key_exists('transaction_reference', $validated)) {
                $lockedPayment->transaction_reference =
                    $validated['transaction_reference'];
            }

            if ($validated['status'] === 'paid') {
                $lockedPayment->paid_at =
                    $lockedPayment->paid_at ?? now();

                $lockedPayment->failure_reason = null;
            } else {
                $lockedPayment->paid_at = null;

                $lockedPayment->failure_reason =
                    $validated['failure_reason'] ?? null;
            }

            $lockedPayment->save();

            // Recalculate order payment status.
            $payments = $lockedOrder->payments()->lockForUpdate()->get();

            $paidAmount = (float) $payments
                ->where('status', 'paid')
                ->sum('amount');

            $totalAmount = (float) $lockedOrder->total_amount;

            $allFailedOrCancelled = $payments->isNotEmpty()
                && $payments->every(
                    fn($item) => in_array(
                        $item->status,
                        ['failed', 'cancelled'],
                        true
                    )
                );

            if ($paidAmount >= $totalAmount && $totalAmount > 0) {
                $orderPaymentStatus = 'paid';
            } elseif ($allFailedOrCancelled) {
                $orderPaymentStatus = 'failed';
            } else {
                $orderPaymentStatus = 'pending';
            }

            $lockedOrder->update([
                'payment_status' => $orderPaymentStatus,
            ]);

            return [
                'order' => $lockedOrder->fresh([
                    'payments',
                    'items',
                    'invoice',
                    'shipments',
                ]),
                'payment' => $lockedPayment->fresh(),
            ];
        });

        return response()->json([
            'success' => true,
            'message' => 'Payment Status ကို Update လုပ်ပြီးပါပြီ။',
            'data' => $result['order'],
            'payment' => $result['payment'],
        ]);
    }

    public function updateShipment(
        Request $request,
        Order $order,
        Shipment $shipment
    ) {
        abort_unless(
            (int) $order->created_by === (int) $request->user()->id,
            403,
            'ဒီ Order ကို ပြင်ဆင်ခွင့်မရှိပါ။'
        );

        abort_unless(
            (int) $shipment->order_id === (int) $order->id,
            404,
            'Shipment record မတွေ့ပါ။'
        );

        $validated = $request->validate([
            'tracking_number' => [
                'nullable',
                'string',
                'max:255',
            ],
            'status' => [
                'required',
                Rule::in([
                    'pending',
                    'picked_up',
                    'in_transit',
                    'delivered',
                    'returned',
                ]),
            ],
            'delivery_note' => [
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $updatedOrder = DB::transaction(function () use (
            $order,
            $shipment,
            $validated
        ) {
            $lockedOrder = Order::query()
                ->lockForUpdate()
                ->findOrFail($order->id);

            $lockedShipment = Shipment::query()
                ->where('order_id', $lockedOrder->id)
                ->lockForUpdate()
                ->findOrFail($shipment->id);

            if ($lockedOrder->status === 'cancelled') {
                throw ValidationException::withMessages([
                    'order' => 'Cancelled Order အတွက် Shipment Update လုပ်၍မရပါ။',
                ]);
            }

            if ($lockedShipment->status === 'delivered') {
                throw ValidationException::withMessages([
                    'status' => 'Delivered ဖြစ်ပြီးသော Shipment ကို ထပ်မံပြင်ဆင်၍မရပါ။',
                ]);
            }

            if (array_key_exists('tracking_number', $validated)) {
                $lockedShipment->tracking_number =
                    $validated['tracking_number'];
            }

            $lockedShipment->status = $validated['status'];

            if (array_key_exists('delivery_note', $validated)) {
                $lockedShipment->delivery_note =
                    $validated['delivery_note'];
            }

            if (in_array(
                $validated['status'],
                ['picked_up', 'in_transit', 'delivered'],
                true
            )) {
                $lockedShipment->shipped_at =
                    $lockedShipment->shipped_at ?? now();
            }

            if ($validated['status'] === 'delivered') {
                $lockedShipment->delivered_at = now();

                $lockedOrder->update([
                    'status' => 'delivered',
                ]);
            } elseif ($validated['status'] === 'in_transit') {
                $lockedOrder->update([
                    'status' => 'shipped',
                ]);
            }

            $lockedShipment->save();

            return $lockedOrder->fresh([
                'items',
                'payments',
                'shipments',
                'invoice',
            ]);
        });

        return response()->json([
            'success' => true,
            'message' => 'Shipment Tracking ကို Update လုပ်ပြီးပါပြီ။',
            'data' => $updatedOrder,
        ]);
    }
}
