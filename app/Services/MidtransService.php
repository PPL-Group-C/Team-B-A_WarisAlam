<?php

namespace App\Services;

use App\Models\Donation;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** PBI-43: QRIS payments through Midtrans. The address is fixed to the sandbox, so no real money can move. */
class MidtransService
{
    private const URL = 'https://api.sandbox.midtrans.com/v2';

    public function isConfigured(): bool
    {
        return filled(config('services.midtrans.server_key'));
    }

    /** Asks for a QRIS code and returns the address of its picture. */
    public function createQris(string $orderId, int $amount): string
    {
        $response = $this->http()->post(self::URL.'/charge', [
            'payment_type' => 'qris',
            'transaction_details' => ['order_id' => $orderId, 'gross_amount' => $amount],
        ])->throw();

        $url = collect($response->json('actions'))->firstWhere('name', 'generate-qr-code')['url'] ?? null;

        // Midtrans answers HTTP 200 for refused requests too; the real result is in the body.
        return $url ?? throw new RuntimeException('Midtrans: '.$response->json('status_message', 'no QRIS code'));
    }

    /** Midtrans cannot reach a laptop with its notification, so the payment page asks for the status itself. */
    public function refresh(Donation $donation): void
    {
        if ($donation->status === 'pending' && $this->isConfigured()) {
            $this->apply($donation, $this->http()->get(self::URL."/{$donation->order_id}/status")->throw()->json() ?? []);
        }
    }

    /** The signature proves that a notification was sent by Midtrans. */
    public function hasValidSignature(array $data): bool
    {
        $fields = array_map(fn (string $key) => is_scalar($data[$key] ?? null) ? (string) $data[$key] : '',
            ['order_id', 'status_code', 'gross_amount', 'signature_key']);
        $signature = array_pop($fields);

        return $this->isConfigured()
            && hash_equals(hash('sha512', implode('', $fields).config('services.midtrans.server_key')), $signature);
    }

    public function apply(Donation $donation, array $data): void
    {
        $status = match ($data['transaction_status'] ?? null) {
            'settlement', 'capture' => 'paid',
            'deny', 'cancel', 'expire', 'failure' => 'failed',
            default => null,
        };

        if ($status === null || ($data['order_id'] ?? null) !== $donation->order_id
            || (int) ($data['gross_amount'] ?? 0) !== $donation->amount) {
            return;
        }

        // A late "expire" never undoes a payment, and a repeated notification changes nothing.
        Donation::whereKey($donation->id)->where('status', '!=', 'paid')
            ->update(['status' => $status, 'paid_at' => $status === 'paid' ? now() : null]);
        $donation->refresh();
    }

    private function http(): PendingRequest
    {
        return Http::withBasicAuth((string) config('services.midtrans.server_key'), '')->acceptJson()->timeout(10);
    }
}
