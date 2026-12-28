<?php

use Duitku\Laravel\Events\DuitkuPaymentReceived;
use Duitku\Laravel\Examples\IdempotentPaymentListener;
use Duitku\Laravel\Examples\OrderCheckoutController;
use Duitku\Laravel\Facades\Duitku;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/../../usage-examples/laravel-checkout/OrderCheckoutController.php';
require_once __DIR__.'/../../usage-examples/IdempotentPaymentListener.php';

beforeEach(function () {
    config(['database.default' => 'testing']);

    Schema::create('orders', function (Blueprint $table) {
        $table->id();
        $table->string('merchant_code');
        $table->string('merchant_order_id');
        $table->integer('amount');
        $table->string('duitku_reference')->nullable();
        $table->string('status');
        $table->timestamp('paid_at')->nullable();
        $table->unique(['merchant_code', 'merchant_order_id']);
    });

    Event::listen(DuitkuPaymentReceived::class, IdempotentPaymentListener::class);

    Route::post('/checkout', [OrderCheckoutController::class, 'checkout'])->name('checkout.store');
    Route::post('/duitku/callback', [OrderCheckoutController::class, 'callback'])->name('duitku.callback');
});

test('reference checkout flow creates pending order, marks paid on verified callback, stays idempotent, and rejects tampered signature', function () {
    $fake = Duitku::fake()
        ->payment('ORD-REF-001', 50000, statusCode: '00', reference: 'REF-ORD-001');

    // 1. Checkout creates pending order with duitku_reference and returns payment_url
    $checkoutResponse = $this->postJson('/checkout', [
        'merchant_order_id' => 'ORD-REF-001',
        'amount' => 50000,
        'email' => 'buyer@example.test',
        'payment_method' => 'BC',
        'product_details' => 'Paket Pro',
    ]);

    $checkoutResponse->assertOk()
        ->assertJson([
            'merchant_order_id' => 'ORD-REF-001',
            'reference' => 'REF-ORD-001',
            'payment_url' => 'https://checkout.example.test/REF-ORD-001',
        ]);

    $order = DB::table('orders')->where('merchant_order_id', 'ORD-REF-001')->first();
    expect($order)->not->toBeNull()
        ->and($order->status)->toBe('pending')
        ->and($order->duitku_reference)->toBe('REF-ORD-001')
        ->and($order->paid_at)->toBeNull();

    // 2. Verified callback transitions order from pending to paid with paid_at
    $callbackPayload = $fake->callback('ORD-REF-001');

    $this->post('/duitku/callback', $callbackPayload)
        ->assertOk()
        ->assertSee('OK');

    $paidOrder = DB::table('orders')->where('merchant_order_id', 'ORD-REF-001')->first();
    expect($paidOrder->status)->toBe('paid')
        ->and($paidOrder->paid_at)->not->toBeNull();

    $firstPaidAt = $paidOrder->paid_at;

    // 3. Duplicate callback is idempotent (paid_at unchanged, returns 200 OK)
    $this->travel(5)->minutes();

    $this->post('/duitku/callback', $callbackPayload)
        ->assertOk()
        ->assertSee('OK');

    $afterDuplicate = DB::table('orders')->where('merchant_order_id', 'ORD-REF-001')->first();
    expect($afterDuplicate->status)->toBe('paid')
        ->and($afterDuplicate->paid_at)->toBe($firstPaidAt);

    // 4. Tampered callback signature is rejected and does not modify order
    $fake->payment('ORD-REF-002', 75000, statusCode: '00', reference: 'REF-ORD-002');

    $this->postJson('/checkout', [
        'merchant_order_id' => 'ORD-REF-002',
        'amount' => 75000,
        'email' => 'buyer2@example.test',
        'payment_method' => 'BC',
        'product_details' => 'Paket Bisnis',
    ])->assertOk();

    $tamperedPayload = $fake->callback('ORD-REF-002');
    $tamperedPayload['signature'] = str_repeat('0', 64);

    $this->post('/duitku/callback', $tamperedPayload)
        ->assertStatus(500);

    $secondOrder = DB::table('orders')->where('merchant_order_id', 'ORD-REF-002')->first();
    expect($secondOrder->status)->toBe('pending')
        ->and($secondOrder->paid_at)->toBeNull();
});
