<?php

namespace Tests\Feature\Commerce;

use Stripe\HttpClient\ClientInterface;

/** Minimal Stripe API double: answers the endpoints the adapter uses and records every request. */
final class FakeStripeApi implements ClientInterface
{
    /** @var array<string, mixed> */
    public array $session = [];

    /** @var array<string, mixed> overrides for GET /v1/disputes/dp_test_1 */
    public array $dispute = [];

    /** @var ?array<string, mixed> the balance transaction behind pi_1's charge (null: the default with a fee) */
    public ?array $balanceTransaction = null;

    /** @var array<string, mixed> overrides for GET /v1/subscriptions/sub_test_1 */
    public array $subscription = [];

    /** @var list<array{call: string, params: array<string, mixed>, headers: list<string>}> */
    private array $requests = [];

    public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
    {
        $path = parse_url($absUrl, PHP_URL_PATH);
        $this->requests[] = ['call' => strtoupper($method).' '.$path, 'params' => $params, 'headers' => $headers];
        $body = match (true) {
            $path === '/v1/account' => ['id' => 'acct_test_123', 'object' => 'account'],
            $path === '/v1/checkout/sessions' => ['id' => 'cs_test_1', 'object' => 'checkout.session', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1'],
            str_starts_with($path, '/v1/checkout/sessions/') => $this->session + ['id' => 'cs_test_1', 'object' => 'checkout.session', 'amount_total' => 12_500,
                'currency' => 'dkk', 'client_reference_id' => '01JORDERREFERENCE000000000', 'livemode' => false, 'payment_intent' => 'pi_1'],
            $path === '/v1/subscriptions/sub_test_1' && strtoupper($method) === 'DELETE' => $this->subscriptionBody(['status' => 'canceled']),
            $path === '/v1/subscriptions/sub_test_1' && strtoupper($method) === 'POST' => $this->subscriptionBody(['cancel_at_period_end' => (bool) ($params['cancel_at_period_end'] ?? false)]),
            $path === '/v1/subscriptions/sub_test_1' => $this->subscriptionBody([]),
            $path === '/v1/billing_portal/sessions' => ['id' => 'bps_1', 'object' => 'billing_portal.session', 'customer' => $params['customer'] ?? null,
                'url' => 'https://billing.stripe.com/p/session/test_1'],
            $path === '/v1/payment_intents/pi_1' => ['id' => 'pi_1', 'object' => 'payment_intent', 'latest_charge' => ['id' => 'ch_1', 'object' => 'charge',
                'balance_transaction' => $this->balanceTransaction ?? ['id' => 'txn_1', 'object' => 'balance_transaction', 'fee' => 412, 'currency' => 'dkk']]],
            $path === '/v1/disputes/dp_test_1/close' && strtoupper($method) === 'POST' => $this->disputeBody(['status' => 'lost']),
            $path === '/v1/disputes/dp_test_1' && strtoupper($method) === 'POST' => $this->disputeBody(['status' => 'under_review']),
            $path === '/v1/disputes/dp_test_1' => $this->dispute + ['id' => 'dp_test_1', 'object' => 'dispute', 'status' => 'needs_response', 'amount' => 4_900, 'currency' => 'dkk',
                'reason' => 'fraudulent', 'charge' => 'ch_1', 'payment_intent' => 'pi_1', 'livemode' => false, 'metadata' => [], 'evidence_details' => ['due_by' => 1_790_000_000]],
            $path === '/v1/refunds' => ['id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'amount' => (int) ($params['amount'] ?? 0), 'currency' => 'dkk'],
            default => ['error' => ['message' => 'not faked: '.$path]],
        };

        return [json_encode($body), isset($body['error']) ? 404 : 200, []];
    }

    /** @param array<string, mixed> $override @return array<string, mixed> */
    private function subscriptionBody(array $override): array
    {
        $start = 1_780_000_000;
        $this->subscription = $override + $this->subscription;

        return $this->subscription + ['id' => 'sub_test_1', 'object' => 'subscription', 'status' => 'active', 'livemode' => false, 'cancel_at_period_end' => false, 'customer' => 'cus_test_1',
            'metadata' => ['order' => '01JORDERREFERENCE000000000'], 'trial_end' => null,
            'items' => ['object' => 'list', 'data' => [['id' => 'si_1', 'object' => 'subscription_item', 'current_period_start' => $start, 'current_period_end' => $start + 2_592_000]]],
            'latest_invoice' => ['id' => 'in_test_1', 'object' => 'invoice', 'status' => 'paid', 'amount_paid' => 4_900, 'currency' => 'dkk',
                'lines' => ['object' => 'list', 'data' => [['object' => 'line_item', 'period' => ['start' => $start, 'end' => $start + 2_592_000]]]]]];
    }

    /** @param array<string, mixed> $change @return array<string, mixed> */
    private function disputeBody(array $change): array
    {
        $this->dispute = $change + $this->dispute;

        return $this->dispute + ['id' => 'dp_test_1', 'object' => 'dispute', 'amount' => 4_900, 'currency' => 'dkk', 'livemode' => false];
    }

    /** @return ?array{call: string, params: array<string, mixed>, headers: array<int, string>} the first request with this call */
    public function first(string $call): ?array
    {
        foreach ($this->requests as $request) {
            if ($request['call'] === $call) {
                return $request;
            }
        }

        return null;
    }

    /** @return list<string> */
    public function calls(): array
    {
        return array_column($this->requests, 'call');
    }

    /** @return array{call: string, params: array<string, mixed>, headers: list<string>} */
    public function last(): array
    {
        return end($this->requests);
    }
}
