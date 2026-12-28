<?php

namespace Duitku\Laravel\Examples;

use Duitku\Laravel\Data\PaymentRequest;
use Duitku\Laravel\Facades\Duitku;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * Minimal reference controller pairing Duitku::checkout() with verified callbacks
 * and usage-examples/IdempotentPaymentListener.php.
 */
class OrderCheckoutController
{
    public function checkout(Request $request): JsonResponse
    {
        // In production, calculate `amount` server-side from your catalog/cart rather than trusting client input.
        $validated = $request->validate([
            'merchant_order_id' => ['nullable', 'string', 'max:50'],
            'amount' => ['required', 'integer', 'min:1'],
            'email' => ['required', 'email', 'max:255'],
            'payment_method' => ['required', 'string', 'size:2'],
            'product_details' => ['required', 'string', 'max:255'],
            'customer_va_name' => ['nullable', 'string', 'max:20'],
        ]);

        $merchantOrderId = $validated['merchant_order_id'] ?? 'ORD-'.Str::upper(Str::random(10));

        $orderId = DB::table('orders')->insertGetId([
            'merchant_code' => (string) config('duitku.merchant_code'),
            'merchant_order_id' => $merchantOrderId,
            'amount' => (int) $validated['amount'],
            'duitku_reference' => null,
            'status' => 'pending',
            'paid_at' => null,
        ]);

        $response = Duitku::checkout(new PaymentRequest(
            amount: (int) $validated['amount'],
            merchantOrderId: $merchantOrderId,
            productDetails: $validated['product_details'],
            email: $validated['email'],
            paymentMethod: $validated['payment_method'],
            customerVaName: $validated['customer_va_name'] ?? 'Customer',
            callbackUrl: Route::has('duitku.callback') ? route('duitku.callback') : url('/duitku/callback'),
            returnUrl: Route::has('checkout.return') ? route('checkout.return') : url('/checkout/return'),
        ));

        DB::table('orders')
            ->where('id', $orderId)
            ->update(['duitku_reference' => $response->reference]);

        return response()->json([
            'merchant_order_id' => $merchantOrderId,
            'reference' => $response->reference,
            'payment_url' => $response->paymentUrl,
        ]);
    }

    public function callback(Request $request): Response
    {
        Duitku::handleCallback($request->all());

        return response('OK', 200);
    }
}
