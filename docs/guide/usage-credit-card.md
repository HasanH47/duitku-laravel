# Direct Credit Card

Modul `Duitku::creditCard()` menyediakan integrasi [Direct Credit Card API Duitku](https://docs.duitku.com/direct-credit-card/id/) untuk transaksi kartu kredit langsung, pembayaran memakai token tersimpan, void, refund, delay capture, serta pengelolaan token kartu.

> [!NOTE]
> Implementasi dan pengujian modul ini mengikuti dokumentasi resmi Duitku dan telah diuji secara lokal menggunakan fixture HTTP. Alur Direct Credit Card **belum diuji langsung ke environment sandbox atau production Duitku**; ketersediaan fitur mengikuti aktivasi akun merchant.

## Autentikasi

Direct Credit Card memakai protokol header SHA-256 tersendiri pada host API (`api-sandbox.duitku.com` / `api-prod.duitku.com`), terpisah dari pengaturan HMAC/V2 pada Payment API V2 dan POP:

- Endpoint transaksi dan manajemen token mengirim `x-duitku-merchantcode`, `x-duitku-timestamp`, dan `x-duitku-signature` (`SHA256(merchantCode + timestamp + apiKey)`).
- Endpoint `void`, `refund`, dan `capture` mengirim `x-duitku-merchant`, `x-duitku-timestamp`, dan `x-duitku-signature` (`SHA256(merchantCode + timestamp + jsonBody + apiKey)`).

Pastikan `DUITKU_MERCHANT_CODE` dan `DUITKU_API_KEY` sudah dikonfigurasi.

## Membuat transaksi kartu

```php
use Duitku\Laravel\Data\CreditCardDetail;
use Duitku\Laravel\Data\CustomerDetail;
use Duitku\Laravel\Data\PaymentRequest;
use Duitku\Laravel\Facades\Duitku;

$request = new PaymentRequest(
    amount: 50000,
    merchantOrderId: 'CC-001',
    productDetails: 'Pembayaran kartu kredit',
    email: 'pelanggan@example.test',
    paymentMethod: 'VC',
    customerVaName: 'Pelanggan Contoh',
    callbackUrl: route('duitku.callback'),
    returnUrl: route('checkout.return'),
    customerDetail: new CustomerDetail(
        firstName: 'Pelanggan',
        lastName: 'Contoh',
        email: 'pelanggan@example.test',
        phoneNumber: '08123456789',
        merchantCustomerId: 'CUST-001',
    ),
    creditCardDetail: new CreditCardDetail(saveCardToken: 1),
);

$response = Duitku::creditCard()->createTransaction($request);
// Redirect pelanggan ke $response->paymentUrl
```

## Pembayaran menggunakan token tersimpan

`chargeToken()` memerlukan `merchantCustomerId` (baik lewat `customerDetail` maupun properti `$request->merchantCustomerId`) dan `$tokenId` kartu yang aktif.

```php
$response = Duitku::creditCard()->chargeToken($request, 'TOKEN-123');
```

## Void, refund, dan delay capture

Semua operasi mutasi kartu tidak di-retry otomatis oleh client HTTP agar tidak memicu aksi ganda.

```php
// Void transaksi (sebelum settlement)
$void = Duitku::creditCard()->void('REF-123');

// Full refund (tanpa parameter amount)
$fullRefund = Duitku::creditCard()->refund('REF-123');

// Partial refund (nominal integer dalam Rupiah)
$partialRefund = Duitku::creditCard()->refund('REF-123', amount: 25000, transNo: 'TR-01');

// Delay capture
$capture = Duitku::creditCard()->capture('PUB-ORDER-001');
```

Ketiga method mengembalikan `CreditCardActionResponse` dengan properti `resultCode`, `resultMessage`, `amount`, dan `publisherOrderId`. Respons dengan `resultCode` selain `'00'` akan melempar `DuitkuApiException`.

## Manajemen token kartu

```php
// Ambil detail token (read-only, mendukung retry jika retry_times > 0)
$detail = Duitku::creditCard()->getToken('TOKEN-123');

// Aktifkan atau nonaktifkan token
Duitku::creditCard()->updateToken('TOKEN-123', active: false);

// Hapus token
Duitku::creditCard()->deleteToken('TOKEN-123');
```

`getToken()` mengembalikan `CardTokenDetail` yang memuat `tokenId`, `merchantCustomerId`, `status`, `expiredDate`, `registerDate`, `merchantCode`, `merchantCustomerEmail`, dan `cardDetail`.
