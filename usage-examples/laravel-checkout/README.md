# Minimal Laravel Checkout + Verified Callback Example

Contoh minimal yang memasangkan `Duitku::checkout()`, `Duitku::handleCallback()`, dan [`IdempotentPaymentListener.php`](../IdempotentPaymentListener.php).

## 1. Kolom migrasi `orders`

Tambahkan `unique(['merchant_code', 'merchant_order_id'])` agar satu order tidak bisa diproses ganda.

```php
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
```

## 2. Route

Daftarkan endpoint checkout dan callback (kecualikan route callback dari CSRF middleware di `bootstrap/app.php`):

```php
use Duitku\Laravel\Examples\OrderCheckoutController;
use Illuminate\Support\Facades\Route;

Route::post('/checkout', [OrderCheckoutController::class, 'checkout'])->name('checkout.store');
Route::post('/duitku/callback', [OrderCheckoutController::class, 'callback'])->name('duitku.callback');
```

## 3. Listener idempoten

Daftarkan `IdempotentPaymentListener` di `AppServiceProvider::boot()` agar event `DuitkuPaymentReceived` mengunci baris order dan memperbarui status secara idempoten:

```php
use Duitku\Laravel\Events\DuitkuPaymentReceived;
use Duitku\Laravel\Examples\IdempotentPaymentListener;
use Illuminate\Support\Facades\Event;

Event::listen(DuitkuPaymentReceived::class, IdempotentPaymentListener::class);
```

Jangan menangkap `InvalidSignatureException` atau `CallbackMismatchException` lalu mengembalikan `200 OK` di controller callback.

## 4. Uji lokal dengan `Duitku::fake()`

```php
use Duitku\Laravel\Facades\Duitku;

$fake = Duitku::fake()->payment('ORD-1001', 50000, statusCode: '00', reference: 'REF-1001');

$this->postJson('/checkout', [
    'merchant_order_id' => 'ORD-1001',
    'amount' => 50000,
    'email' => 'buyer@example.test',
    'payment_method' => 'BC',
    'product_details' => 'Paket Pro',
])->assertOk();

$this->post('/duitku/callback', $fake->callback('ORD-1001'))->assertOk();
```

Lihat test lengkapnya di [`tests/Feature/ReferenceCheckoutExampleTest.php`](../../tests/Feature/ReferenceCheckoutExampleTest.php).
