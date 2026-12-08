<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence;

use App\Application\Ports\PaymentRequestRepository;
use App\Domain\Money;
use App\Domain\PaymentChannel;
use App\Domain\PaymentRequest;
use Illuminate\Database\ConnectionInterface;

final readonly class DbPaymentRequestRepository implements PaymentRequestRepository
{
    public function __construct(private ConnectionInterface $db) {}

    public function save(PaymentRequest $request): void
    {
        $this->db->table('payment_requests')->upsert([[
            'id' => $request->id,
            'show_id' => $request->showId,
            'chapter_id' => $request->chapterId,
            'option_key' => $request->optionKey,
            'channel' => $request->channel->value,
            'amount_cents' => $request->amount->cents,
            'num_ref' => $request->numRef,
            'codi_qr_id' => $request->codiQrId,
            'provider_transaction_id' => $request->providerTransactionId,
            'qr_string' => $request->qrString,
            'phone_masked' => $request->phoneMasked,
            'paid' => $request->paid,
            'expires_at' => Time::toDb($request->expiresAt),
            'created_at' => Time::toDb($request->createdAt),
            'payment_link_id' => $request->paymentLinkId,
            'payment_url' => $request->paymentUrl,
            'wish' => $request->wish,
        ]], ['id'], ['paid']);
    }

    public function find(string $id): ?PaymentRequest
    {
        return $this->first('id', $id);
    }

    public function findUsableQr(string $chapterId, string $optionKey, \DateTimeImmutable $now): ?PaymentRequest
    {
        $row = $this->db->table('payment_requests')
            ->where('chapter_id', $chapterId)
            ->where('option_key', $optionKey)
            ->where('channel', PaymentChannel::CodiQr->value)
            ->where('expires_at', '>', $now->getTimestamp() + 30) // margen para alcanzar a escanear
            ->orderByDesc('expires_at')
            ->first();

        return $row === null ? null : self::hydrate($row);
    }

    public function findByCodiQrId(string $codiQrId): ?PaymentRequest
    {
        return $this->first('codi_qr_id', $codiQrId);
    }

    public function findByProviderTransactionId(string $transactionId): ?PaymentRequest
    {
        return $this->first('provider_transaction_id', $transactionId);
    }

    public function listReconcilable(\DateTimeImmutable $since): array
    {
        return array_values($this->db->table('payment_requests')
            ->where('expires_at', '>', $since->getTimestamp())
            ->where(fn ($q) => $q->where('channel', PaymentChannel::CodiQr->value)->orWhere('paid', false))
            ->orderBy('created_at')
            ->get()
            ->map(fn (\stdClass $row): PaymentRequest => self::hydrate($row))
            ->all());
    }

    public function firstPaidWish(string $chapterId, string $optionKey): ?string
    {
        $wish = $this->db->table('payment_requests')
            ->where('chapter_id', $chapterId)
            ->where('option_key', $optionKey)
            ->where('paid', true)
            ->whereNotNull('wish')
            ->orderBy('created_at')
            ->orderBy('id')
            ->value('wish');

        return $wish === null ? null : (string) $wish;
    }

    public function countPaidWishes(string $showId): int
    {
        return $this->db->table('payment_requests')->where('show_id', $showId)->where('paid', true)->whereNotNull('wish')->count();
    }

    public function listPaidWishes(string $chapterId): array
    {
        return array_values($this->db->table('payment_requests')
            ->where('chapter_id', $chapterId)
            ->where('paid', true)
            ->whereNotNull('wish')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['option_key', 'wish'])
            ->map(fn (\stdClass $r): array => ['optionKey' => (string) $r->option_key, 'wish' => (string) $r->wish])
            ->all());
    }

    private function first(string $column, string $value): ?PaymentRequest
    {
        $row = $this->db->table('payment_requests')->where($column, $value)->first();

        return $row === null ? null : self::hydrate($row);
    }

    private static function hydrate(\stdClass $row): PaymentRequest
    {
        return new PaymentRequest(
            id: (string) $row->id,
            showId: (string) $row->show_id,
            chapterId: (string) $row->chapter_id,
            optionKey: (string) $row->option_key,
            channel: PaymentChannel::from((string) $row->channel),
            amount: Money::cents((int) $row->amount_cents),
            numRef: (string) $row->num_ref,
            codiQrId: $row->codi_qr_id === null ? null : (string) $row->codi_qr_id,
            providerTransactionId: $row->provider_transaction_id === null ? null : (string) $row->provider_transaction_id,
            qrString: $row->qr_string === null ? null : (string) $row->qr_string,
            phoneMasked: $row->phone_masked === null ? null : (string) $row->phone_masked,
            paid: (bool) $row->paid,
            expiresAt: Time::required($row->expires_at),
            createdAt: Time::required($row->created_at),
            paymentLinkId: $row->payment_link_id === null ? null : (string) $row->payment_link_id,
            paymentUrl: $row->payment_url === null ? null : (string) $row->payment_url,
            wish: $row->wish === null ? null : (string) $row->wish,
        );
    }
}
