<?php
declare(strict_types=1);

namespace Billing;

use Lib\ApiException;
use Lib\Audit;
use Lib\Db;
use Lib\Log;
use Lib\Outbox;
use Lib\Tx;
use Lib\Uuid;

/** Guest bills (folios), charges, on-site settlement and refunds. Only Billing writes these records. */
final class FolioService
{
    public function __construct(private \PDO $pdo, private PayMongoAdapter $provider)
    {
    }

    public function summary(string $reservationId, bool $lock = false): array
    {
        $row = $this->one('usp_folio_getSummary', ['reservation_id' => $reservationId, 'lock' => $lock ? 1 : 0]);
        $f = $row['folio_id'] === null ? null : $row;
        $paid = (int) $row['paid_minor'];
        $refunded = (int) $row['refunded_minor'];
        $total = $f === null ? 0 : (int) $f['total_minor'];
        return [
            'reservationId' => $reservationId, 'folioOpen' => $f !== null && $f['status'] === 'OPEN', 'folioStatus' => $f['status'] ?? null,
            'totalMinor' => $total, 'paidMinor' => $paid, 'refundedMinor' => $refunded, 'balanceMinor' => $f === null ? 0 : $total - $paid + $refunded,
            'currency' => $f['currency'] ?? 'PHP',
        ];
    }

    /** StayCheckedIn: open the bill with the room charge and attach earlier payments. Safe to repeat. */
    public function open(string $reservationId, int $amountMinor, string $currency, string $guarantee = 'NONE'): void
    {
        Tx::run($this->pdo, function () use ($reservationId, $amountMinor, $currency, $guarantee): void {
            // The procedure does nothing when the bill already exists. Ids are made here and passed in.
            Db::call($this->pdo, 'usp_folio_open', [
                'reservation_id' => $reservationId, 'folio_id' => Uuid::v4(), 'charge_id' => Uuid::v4(), 'payment_id' => Uuid::v4(),
                'amount_minor' => $amountMinor, 'currency' => $currency, 'guarantee' => $guarantee,
            ]);
        });
    }

    /** StayCheckedOut: close the bill. */
    public function close(string $reservationId): void
    {
        Db::call($this->pdo, 'usp_folio_close', ['reservation_id' => $reservationId]);
    }

    public function postCharge(string $reservationId, string $description, int $amountMinor, array $user, ?string $ip = null): array
    {
        if ($description === '' || strlen($description) > 120 || $amountMinor <= 0) {
            throw new ApiException(422, 'INVALID_REQUEST', 'description and a positive amountMinor (centavos) are required');
        }
        return Tx::run($this->pdo, function () use ($reservationId, $description, $amountMinor, $user, $ip): array {
            $f = $this->one('usp_folio_getForUpdate', ['reservation_id' => $reservationId]) ?? throw new ApiException(404, 'NOT_FOUND', 'No open bill for this reservation');
            if ($f['status'] !== 'OPEN') {
                throw new ApiException(409, 'FOLIO_CLOSED');
            }
            $id = Uuid::v4();
            Db::call($this->pdo, 'usp_folio_addCharge', [
                'folio_id' => $f['folio_id'], 'charge_id' => $id, 'description' => $description, 'amount_minor' => $amountMinor,
                'currency' => $f['currency'], 'created_by' => $user['accountId'],
            ]);
            Audit::record($this->pdo, $user, 'folio.charge', 'reservation', $reservationId, ['chargeId' => $id, 'amountMinor' => $amountMinor], $ip);
            return [201, ['chargeId' => $id] + $this->summary($reservationId)];
        });
    }

    /** Take the outstanding balance on site (cash/terminal). No effect when nothing is owed. */
    public function settle(string $reservationId, array $user, string $method = 'CASH', ?string $ip = null): array
    {
        $accountId = $user['accountId'];
        if (!in_array($method, ['CASH', 'CARD_TERMINAL', 'GCASH'], true)) {
            throw new ApiException(422, 'INVALID_REQUEST', 'method must be CASH, CARD_TERMINAL or GCASH');
        }
        return Tx::run($this->pdo, function () use ($reservationId, $accountId, $user, $method, $ip): array {
            $s = $this->summary($reservationId, true);
            if (!$s['folioOpen']) {
                throw new ApiException(409, 'FOLIO_NOT_OPEN');
            }
            if ($s['balanceMinor'] <= 0) {
                return [200, $s + ['settledMinor' => 0]];
            }
            $paymentId = Uuid::v4();
            $f = $this->one('usp_folio_getId', ['reservation_id' => $reservationId]);
            Db::call($this->pdo, 'usp_payment_insertOnsite', [
                'payment_id' => $paymentId, 'reservation_id' => $reservationId, 'folio_id' => $f['folio_id'], 'method' => $method,
                'provider_payment_id' => 'onsite-' . $paymentId, 'amount_minor' => $s['balanceMinor'], 'currency' => $s['currency'],
            ]);
            Audit::record($this->pdo, $user, 'payment.onsite', 'reservation', $reservationId, ['paymentId' => $paymentId, 'amountMinor' => $s['balanceMinor'], 'method' => $method], $ip);
            Outbox::add($this->pdo, 'PaymentCaptured', $paymentId, 1, $reservationId, ['paymentId' => $paymentId, 'reservationId' => $reservationId, 'amountMinor' => $s['balanceMinor'], 'currency' => $s['currency'], 'method' => 'ONSITE']);
            return [200, $this->summary($reservationId) + ['settledMinor' => $s['balanceMinor'], 'settledBy' => $accountId]];
        });
    }

    /**
     * Ask for a refund of part or all of a captured payment. A payment can have several refunds (a part now, the rest later),
     * but the refunds that are waiting or sent never add up to more than the payment. Rejected ones do not count.
     */
    public function requestRefund(string $paymentId, int $amountMinor, string $requestedBy, string $reason, ?array $user = null, ?string $ip = null): array
    {
        $p = $this->one('usp_payment_get', ['payment_id' => $paymentId]) ?? throw new ApiException(404, 'NOT_FOUND', 'Unknown payment');
        if ($p['status'] !== 'CAPTURED' || $amountMinor <= 0 || $amountMinor > (int) $p['amount_minor']) {
            throw new ApiException(422, 'INVALID_REQUEST', 'Refund must be a positive amount up to the captured payment');
        }
        $id = Uuid::v4();
        // The procedure locks the payment row, so two requests for one payment are checked one after the other.
        $row = Tx::run($this->pdo, fn () => $this->one('usp_refund_request', [
            'refund_id' => $id, 'payment_id' => $paymentId, 'amount_minor' => $amountMinor, 'requested_by' => $requestedBy, 'reason' => $reason,
        ]));
        if ((int) $row['inserted'] !== 1) {
            $left = (int) $row['remaining_minor'];
            throw new ApiException(409, 'REFUND_EXCEEDS_PAYMENT', $left > 0 ? 'Only PHP ' . number_format($left / 100, 2) . ' can still be refunded on this payment' : 'All of this payment is already being refunded or was refunded', ['remainingMinor' => $left]);
        }
        Audit::record($this->pdo, $user ?? ['accountId' => 'system', 'role' => 'service'], 'refund.requested', 'refund', $id, ['paymentId' => $paymentId, 'amountMinor' => $amountMinor, 'reason' => $reason], $ip);
        return [201, ['refundId' => $id, 'status' => 'REQUESTED', 'approval' => 'PENDING']];
    }

    /**
     * RefundRequested event from Booking. With a paymentId the refund is for that payment; without one it is for the booking
     * (a cancellation or no-show), taken from its captured payments in the order they were paid.
     * Each refund is cut down to what is still refundable, so earlier partial or rejected refunds never block this one and
     * the total never passes what was paid. A repeat of the same event files nothing more, because nothing is left to refund.
     */
    public function requestFromEvent(array $d): void
    {
        $need = (int) $d['amountMinor'];
        $filed = 0;
        Tx::run($this->pdo, function () use ($d, &$need, &$filed): void {
            foreach (Db::call($this->pdo, 'usp_payment_lockRefundable', ['reservation_id' => $d['reservationId']])->fetchAll() as $p) {
                if ($need <= 0) {
                    break;
                }
                if (isset($d['paymentId']) && $d['paymentId'] !== $p['payment_id']) {
                    continue;
                }
                $take = min($need, (int) $p['remaining_minor']);
                if ($take <= 0) {
                    continue;
                }
                $id = Uuid::v4();
                $row = $this->one('usp_refund_request', ['refund_id' => $id, 'payment_id' => $p['payment_id'], 'amount_minor' => $take, 'requested_by' => 'system', 'reason' => (string) $d['reason']]);
                if ((int) $row['inserted'] !== 1) {
                    continue;   // not expected: the payment rows are locked above
                }
                Audit::record($this->pdo, ['accountId' => 'system', 'role' => 'service'], 'refund.requested', 'refund', $id, ['paymentId' => $p['payment_id'], 'amountMinor' => $take, 'reason' => (string) $d['reason']], null);
                $need -= $take;
                $filed++;
            }
        });
        if ($filed === 0 || $need > 0) {
            Log::info('refund request filed less than asked', ['reservationId' => $d['reservationId'], 'reason' => (string) $d['reason'], 'filed' => $filed, 'notFiledMinor' => $need]);
        }
    }

    /** Manager approves; the provider refund is requested AFTER the approval commits (no locks held during the call). */
    public function approveRefund(string $refundId, array $user, ?string $ip = null): array
    {
        $r = Tx::run($this->pdo, function () use ($refundId, $user, $ip): array {
            $r = $this->one('usp_refund_getForApproval', ['refund_id' => $refundId])
                ?? throw new ApiException(404, 'NOT_FOUND');
            RefundPolicy::assertCanApprove($user['role'], $user['accountId'], $r['requested_by']);
            if ($r['status'] === 'COMPLETED') {
                throw new ApiException(409, 'REFUND_ALREADY_COMPLETED');
            }
            // One manager takes the refund. Anyone else, or the same manager twice, gets a 409 here or from the guarded update below.
            if ($r['status'] !== 'REQUESTED' || $r['approval'] !== 'PENDING') {
                throw new ApiException(409, 'REFUND_NOT_PENDING', 'This refund was already decided');
            }
            if ((int) $this->col('usp_refund_approve', ['refund_id' => $refundId, 'approved_by' => $user['accountId']]) !== 1) {
                throw new ApiException(409, 'REFUND_NOT_PENDING', 'This refund was already decided');
            }
            Audit::record($this->pdo, $user, 'refund.approved', 'refund', $refundId, ['amountMinor' => (int) $r['amount_minor']], $ip);
            return $r;
        });
        try {
            if (!str_starts_with((string) $r['provider_payment_id'], 'onsite-')) {
                $this->provider->refund((string) $r['provider_payment_id'], (int) $r['amount_minor']);
            }
        } catch (\Throwable $e) {
            // The provider did not take it: give the approval back so a manager can try again.
            // ponytail: if this process dies between the approval and the completion, the refund stays approved but unsent. Upgrade path: a sweeper that takes back approvals older than a few minutes.
            Db::call($this->pdo, 'usp_refund_releaseApproval', ['refund_id' => $refundId]);
            throw $e;
        }
        Tx::run($this->pdo, function () use ($r, $refundId): void {
            // Only the call that really completes the refund sends RefundCompleted.
            if ((int) $this->col('usp_refund_complete', ['refund_id' => $refundId]) === 1) {
                Outbox::add($this->pdo, 'RefundCompleted', $refundId, 1, $r['reservation_id'], [
                    'refundId' => $refundId, 'paymentId' => $r['payment_id'], 'reservationId' => $r['reservation_id'], 'amountMinor' => (int) $r['amount_minor'], 'currency' => $r['currency'],
                ]);
            }
        });
        return [200, ['refundId' => $refundId, 'status' => 'COMPLETED', 'approval' => 'APPROVED']];
    }

    private function one(string $proc, array $params): ?array
    {
        return Db::call($this->pdo, $proc, $params)->fetch() ?: null;
    }

    private function col(string $proc, array $params): mixed
    {
        return Db::call($this->pdo, $proc, $params)->fetchColumn();
    }
}
