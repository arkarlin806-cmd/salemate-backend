
<?php

use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\Auth\RegisterController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Auth\PasswordResetOtpController;

use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\CartController;
use App\Http\Controllers\Api\DeliveryOptionController;
use App\Http\Controllers\Api\Webhooks\TelegramWebhookController;

use App\Http\Controllers\Api\Admin\CategoryController;
use App\Http\Controllers\Api\Admin\ProductController;
use App\Http\Controllers\Api\Admin\DeliveryServiceController;
use App\Http\Controllers\Api\Admin\DeliveryTownshipController;
use App\Http\Controllers\Api\Admin\InventoryController;
use App\Http\Controllers\Api\Admin\DeliveryRateController;
use App\Http\Controllers\Api\Admin\AdminCustomerController;
use App\Http\Controllers\Api\Admin\AdminUserController;

use App\Http\Controllers\Api\Storefront\ProductController as StorefrontProductController;
use App\Http\Controllers\Api\Admin\AiAgentController;
use App\Http\Controllers\Api\Admin\ChannelConnectionController;
use App\Http\Controllers\Api\Admin\AdminConversationController;
use App\Http\Controllers\Api\Admin\AdminSettingsController;
use App\Http\Controllers\Api\Storefront\BusinessConfigController;

Route::get('/health', [HealthController::class, 'index']);
Route::get(
    '/storefront/business-config',
    BusinessConfigController::class
);
Route::prefix('auth')->group(function () {

    Route::post('/register', [RegisterController::class, 'store'])
        ->middleware('throttle:5,1');

    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('throttle:5,1');

    Route::post('/forgot-password/send-otp', [
        PasswordResetOtpController::class,
        'sendOtp'
    ])->middleware('throttle:3,1');

    Route::post('/forgot-password/reset', [
        PasswordResetOtpController::class,
        'resetPassword'
    ])->middleware('throttle:5,1');

    Route::middleware('auth:sanctum')->group(function () {

        Route::post('/logout', [AuthController::class, 'logout']);

        Route::get('/me', [AuthController::class, 'me']);
    });
});


Route::middleware('auth:sanctum')
    ->prefix('orders')
    ->group(function () {

        Route::get('/', [OrderController::class, 'index']);

        Route::post('/', [OrderController::class, 'store']);

        Route::get('/{order}', [OrderController::class, 'show']);

        Route::post('/{order}/confirm', [
            OrderController::class,
            'confirm'
        ]);

        Route::post('/{order}/cancel', [
            OrderController::class,
            'cancel'
        ]);

        Route::patch('/{order}/payments/{payment}', [
            OrderController::class,
            'updatePayment'
        ]);

        Route::patch('/{order}/shipments/{shipment}', [
            OrderController::class,
            'updateShipment'
        ]);
    });

//admin route

Route::middleware('auth:sanctum')
    ->prefix('admin')
    ->group(function () {


        /*
        |--------------------------------------------------------------------------
        | Admin Order Management
        |--------------------------------------------------------------------------
        */

        Route::get('/orders', [
            OrderController::class,
            'adminIndex'
        ]);

        Route::get('/orders/{order}', [
            OrderController::class,
            'adminShow'
        ]);

        Route::patch('/orders/{order}/payments/{payment}', [
            OrderController::class,
            'updatePayment'
        ]);

        Route::patch('/orders/{order}/shipments/{shipment}', [
            OrderController::class,
            'updateShipment'
        ]);


        /*
        |--------------------------------------------------------------------------
        | Categories
        |--------------------------------------------------------------------------
        */

        Route::get('/categories', [CategoryController::class, 'index']);
        Route::post('/categories', [CategoryController::class, 'store']);

        Route::get('/categories/{category}', [CategoryController::class, 'show']);
        Route::put('/categories/{category}', [CategoryController::class, 'update']);
        Route::post('/categories/{category}', [CategoryController::class, 'update']);

        Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);


        /*
        |--------------------------------------------------------------------------
        | Products
        |--------------------------------------------------------------------------
        */

        Route::get('/products', [ProductController::class, 'index']);
        Route::post('/products', [ProductController::class, 'store']);

        Route::get('/products/{product}', [ProductController::class, 'show']);
        Route::put('/products/{product}', [ProductController::class, 'update']);
        Route::post('/products/{product}', [ProductController::class, 'update']);

        Route::delete('/products/{product}', [ProductController::class, 'destroy']);


        /*
        |--------------------------------------------------------------------------
        | Delivery Services
        |--------------------------------------------------------------------------
        */

        Route::get('/delivery-services', [
            DeliveryServiceController::class,
            'index'
        ]);

        Route::post('/delivery-services', [
            DeliveryServiceController::class,
            'store'
        ]);

        Route::get('/delivery-services/{deliveryService}', [
            DeliveryServiceController::class,
            'show'
        ]);

        Route::put('/delivery-services/{deliveryService}', [
            DeliveryServiceController::class,
            'update'
        ]);

        Route::delete('/delivery-services/{deliveryService}', [
            DeliveryServiceController::class,
            'destroy'
        ]);

        Route::patch('/delivery-services/{deliveryService}/toggle-status', [
            DeliveryServiceController::class,
            'toggleStatus'
        ]);


        /*
        |--------------------------------------------------------------------------
        | Delivery Townships
        |--------------------------------------------------------------------------
        */

        Route::get('/delivery-townships', [
            DeliveryTownshipController::class,
            'index'
        ]);

        Route::post('/delivery-townships', [
            DeliveryTownshipController::class,
            'store'
        ]);

        Route::get('/delivery-townships/{deliveryTownship}', [
            DeliveryTownshipController::class,
            'show'
        ]);

        Route::put('/delivery-townships/{deliveryTownship}', [
            DeliveryTownshipController::class,
            'update'
        ]);

        Route::delete('/delivery-townships/{deliveryTownship}', [
            DeliveryTownshipController::class,
            'destroy'
        ]);

        Route::patch('/delivery-townships/{deliveryTownship}/toggle-status', [
            DeliveryTownshipController::class,
            'toggleStatus'
        ]);


        /*
        |--------------------------------------------------------------------------
        | Inventory
        |--------------------------------------------------------------------------
        */

        Route::get('/inventory', [InventoryController::class, 'index']);

        Route::post('/inventory/adjustments', [
            InventoryController::class,
            'adjust'
        ]);

        Route::get('/inventory/movements', [
            InventoryController::class,
            'movements'
        ]);

        Route::get('/inventory/warehouses', [
            InventoryController::class,
            'warehouses'
        ]);

        Route::get('/inventory/variants', [
            InventoryController::class,
            'variants'
        ]);


        /*
        |--------------------------------------------------------------------------
        | Delivery Rates
        |--------------------------------------------------------------------------
        */

        Route::get('/delivery-rates/options', [
            DeliveryRateController::class,
            'options'
        ]);

        Route::get('/delivery-rates', [
            DeliveryRateController::class,
            'index'
        ]);

        Route::post('/delivery-rates', [
            DeliveryRateController::class,
            'store'
        ]);

        Route::get('/delivery-rates/{deliveryRate}', [
            DeliveryRateController::class,
            'show'
        ]);

        Route::put('/delivery-rates/{deliveryRate}', [
            DeliveryRateController::class,
            'update'
        ]);

        Route::patch('/delivery-rates/{deliveryRate}/toggle-status', [
            DeliveryRateController::class,
            'toggleStatus'
        ]);

        Route::delete('/delivery-rates/{deliveryRate}', [
            DeliveryRateController::class,
            'destroy'
        ]);


        /*
        |--------------------------------------------------------------------------
        | Customer Management
        |--------------------------------------------------------------------------
        */

        Route::get('/customers', [AdminCustomerController::class, 'index']);

        Route::get('/customers/{customer}', [
            AdminCustomerController::class,
            'show'
        ]);

        Route::put('/customers/{customer}', [
            AdminCustomerController::class,
            'update'
        ]);

        Route::delete('/customers/{customer}', [
            AdminCustomerController::class,
            'destroy'
        ]);


        /*
        |--------------------------------------------------------------------------
        | User Management
        |--------------------------------------------------------------------------
        */

        Route::get('/users', [AdminUserController::class, 'index']);

        Route::get('/users/{user}', [
            AdminUserController::class,
            'show'
        ]);

        Route::put('/users/{user}', [
            AdminUserController::class,
            'update'
        ]);


        /*
        |--------------------------------------------------------------------------
        | Role Management
        |--------------------------------------------------------------------------
        */

        Route::get('/roles', [AdminUserController::class, 'roles']);

        Route::put('/users/{user}/roles', [
            AdminUserController::class,
            'syncRoles'
        ]);

        // AI Agent Management
        Route::get('/ai-agents', [AiAgentController::class, 'index']);

        Route::post('/ai-agents', [AiAgentController::class, 'store']);

        Route::get('/ai-agents/{aiAgent}', [AiAgentController::class, 'show']);

        Route::put('/ai-agents/{aiAgent}', [AiAgentController::class, 'update']);

        Route::patch('/ai-agents/{aiAgent}/toggle-status', [
            AiAgentController::class,
            'toggleStatus'
        ]);

        Route::delete('/ai-agents/{aiAgent}', [
            AiAgentController::class,
            'destroy'
        ]);

        // Telegram Bot Connections
        Route::get('/channel-connections', [
            ChannelConnectionController::class,
            'index'
        ]);

        Route::post('/channel-connections', [
            ChannelConnectionController::class,
            'store'
        ]);

        Route::get('/channel-connections/{channelConnection}', [
            ChannelConnectionController::class,
            'show'
        ]);

        Route::patch('/channel-connections/{channelConnection}/toggle-status', [
            ChannelConnectionController::class,
            'toggleStatus'
        ]);

        Route::delete('/channel-connections/{channelConnection}', [
            ChannelConnectionController::class,
            'destroy'
        ]);


        //inventory

        // Warehouse Management
        Route::get('/warehouses', [
            InventoryController::class,
            'warehouseIndex'
        ]);

        Route::post('/warehouses', [
            InventoryController::class,
            'warehouseStore'
        ]);

        Route::get('/warehouses/{warehouse}', [
            InventoryController::class,
            'warehouseShow'
        ]);

        Route::put('/warehouses/{warehouse}', [
            InventoryController::class,
            'warehouseUpdate'
        ]);

        Route::delete('/warehouses/{warehouse}', [
            InventoryController::class,
            'warehouseDestroy'
        ]);

        /*
|--------------------------------------------------------------------------
| Conversation Management
|--------------------------------------------------------------------------
*/

        /*
        |--------------------------------------------------------------------------
        | Conversation Management
        |--------------------------------------------------------------------------
        */

        Route::get('/conversations', [
            AdminConversationController::class,
            'index'
        ]);

        Route::get('/conversations/{conversation}', [
            AdminConversationController::class,
            'show'
        ]);

        Route::patch('/conversations/{conversation}/status', [
            AdminConversationController::class,
            'updateStatus'
        ]);

        Route::post('/conversations/{conversation}/pause-ai', [
            AdminConversationController::class,
            'pauseAi'
        ]);

        Route::post('/conversations/{conversation}/resume-ai', [
            AdminConversationController::class,
            'resumeAi'
        ]);
        Route::post('/conversations/{conversation}/reply', [
            AdminConversationController::class,
            'reply'
        ]);

        Route::get('/settings', [
            AdminSettingsController::class,
            'index',
        ]);

        Route::get('/settings/{group}', [
            AdminSettingsController::class,
            'show',
        ]);

        Route::put('/settings/{group}', [
            AdminSettingsController::class,
            'update',
        ]);
    });


/*
|--------------------------------------------------------------------------
| Storefront
|--------------------------------------------------------------------------
*/

Route::prefix('store')->group(function () {

    Route::get('/products', [
        StorefrontProductController::class,
        'index'
    ]);

    Route::get('/products/{slug}', [
        StorefrontProductController::class,
        'show'
    ]);
});


/*
|--------------------------------------------------------------------------
| Cart
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')
    ->prefix('cart')
    ->group(function () {

        Route::get('/', [CartController::class, 'index']);

        Route::post('/items', [CartController::class, 'store']);

        Route::put('/items/{itemId}', [CartController::class, 'update']);

        Route::delete('/items/{itemId}', [CartController::class, 'destroy']);

        Route::delete('/', [CartController::class, 'clear']);
    });


/*
|--------------------------------------------------------------------------
| Delivery Options
|--------------------------------------------------------------------------
*/

Route::get('/delivery/options', [
    DeliveryOptionController::class,
    'index'
]);


/*
|--------------------------------------------------------------------------
| Telegram Webhook
|--------------------------------------------------------------------------
*/

Route::post(
    '/webhooks/telegram/{channelConnection}',
    [TelegramWebhookController::class, 'handle']
);
