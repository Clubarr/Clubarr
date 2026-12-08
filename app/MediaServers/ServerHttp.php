<?php

namespace App\MediaServers;

use App\Integrations\ReadResilience;
use App\Services\Health\IntegrationHealth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The one way Clubarr talks to a media server: a fixed base address (http or
 * https, no credentials in it), short timeouts, no redirects (so a server
 * can't send the key on to somewhere else), and errors without secrets.
 *
 * Reads (GET and HEAD) are tried again after a short wait when the failure
 * looks passing: the connection was refused or dropped, or the server (or a
 * proxy in front of it) answered 429, 502, 503 or 504. Waits grow: 250 ms,
 * then 1 s. Writes are never repeated (a second "make this user" could make
 * two). Providers that mutate through GET must explicitly disable retries,
 * and a timeout is not repeated either (a server that hangs would
 * otherwise keep a page waiting three times as long).
 */
final class ServerHttp
{
    /** Milliseconds to wait before each new try of a read. */
    public const RETRY_WAITS = [250, 1000];

    /** Answers worth trying again: busy, or a proxy that couldn't reach the server. */
    private const PASSING = [429, 502, 503, 504];

    private readonly string $base;

    /** @param array<string, string> $headers sent with every call, e.g. the key */
    public function __construct(string $baseUrl, private readonly array $headers, private readonly string $name)
    {
        $this->base = self::checkedBase($baseUrl);
    }

    /** The address, checked: http(s), a host, no user:password, no query. */
    public static function checkedBase(string $url): string
    {
        $parts = parse_url(trim($url));
        if ($parts === false || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
            throw new MediaServerException(__('The address must start with http:// or https:// and have no user name, password or "?" in it.'));
        }

        return rtrim(trim($url), '/');
    }

    /**
     * @param  array<string, mixed>  $query
     * @param  array<mixed>|null  $json
     * @param  array<string, string>  $headers  extra headers for this call
     */
    public function send(string $method, string $path, array $query = [], ?array $json = null, array $headers = [], bool $retryRead = true): Response
    {
        $url = $this->base.'/'.ltrim($path, '/');
        $safeRead = $retryRead && in_array(strtoupper($method), ['GET', 'HEAD'], true);
        $resilient = $safeRead && (bool) config('clubarr.integration_resilience', false);
        $permit = $resilient ? ReadResilience::begin($this->name, $this->base) : null;
        $pending = $this->pending($headers);
        if ($safeRead && ! ($permit['probe'] ?? false)) {
            $pending->retry(self::RETRY_WAITS, when: fn (Throwable $e) => self::passing($e, $resilient), throw: false);
        }
        $started = hrtime(true);
        try {
            $response = $pending->send(strtoupper($method), $url, array_filter([
                'query' => $query ?: null,
                'json' => $json,
            ], fn ($v) => $v !== null));
        } catch (ConnectionException) {
            ReadResilience::finish($permit, null);
            $error = __('Could not reach :name at :url.', ['name' => $this->name, 'url' => $this->base]);
            IntegrationHealth::record($this->name, $this->base, false, null, $error, (int) round((hrtime(true) - $started) / 1e6));

            throw new MediaServerException($error);
        }
        ReadResilience::finish($permit, $response->status(), $response->header('Retry-After'));
        // 404 is an answer about one thing (a user, an item), not about the service being unwell.
        IntegrationHealth::record($this->name, $this->base, $response->status() < 300 || $response->status() === 404, $response->status(),
            $response->status() < 300 ? null : 'HTTP '.$response->status().' for '.strtoupper($method).' /'.ltrim($path, '/'), (int) round((hrtime(true) - $started) / 1e6));

        if ($response->status() === 401 || $response->status() === 403) {
            throw new MediaServerException(__(':name refused the key (:status). Check the key, and that it has admin rights.', ['name' => $this->name, 'status' => $response->status()]), $response->status());
        }
        if ($response->status() >= 300) {
            throw new MediaServerException(__(':name answered :status for :method :path: :detail', [
                'name' => $this->name, 'status' => $response->status(), 'method' => strtoupper($method), 'path' => '/'.ltrim($path, '/'), 'detail' => self::detail($response),
            ]), $response->status());
        }

        return $response;
    }

    /** @return array<mixed> */
    public function json(string $method, string $path, array $query = [], ?array $json = null, array $headers = [], bool $retryRead = true): array
    {
        $data = $this->send($method, $path, $query, $json, $headers, $retryRead)->json();

        return is_array($data) ? $data : [];
    }

    /** Is this failure worth another try (see the class)? */
    private static function passing(Throwable $e, bool $resilient): bool
    {
        if ($e instanceof ConnectionException) {
            return ! str_contains($e->getMessage(), 'cURL error 28'); // 28: timed out
        }

        if (! $e instanceof RequestException) {
            return false;
        }
        if ($resilient && ($e->response->status() === 429 || ($e->response->status() === 503 && ReadResilience::retryDelay($e->response->header('Retry-After')) !== null))) {
            return false;
        }

        return in_array($e->response->status(), self::PASSING, true);
    }

    /** @param array<string, string> $headers */
    private function pending(array $headers): PendingRequest
    {
        return Http::withHeaders($headers + $this->headers + ['Accept' => 'application/json'])
            ->withUserAgent('Clubarr/'.config('clubarr.version'))
            ->timeout((int) config('clubarr.http_timeout', 15))
            ->connectTimeout(5)
            ->withOptions(['allow_redirects' => false]);
    }

    /** A short, single-line reason from the answer, without anything that looks like a key. */
    private static function detail(Response $response): string
    {
        $body = $response->json();
        $text = is_array($body) ? (string) ($body['detail'] ?? $body['title'] ?? $body['message'] ?? $body['error'] ?? '') : '';
        if ($text === '' && str_starts_with(ltrim($response->body()), '<')) {
            $xml = simplexml_load_string($response->body(), options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            if ($xml !== false && $xml->getName() === 'Response') {
                $text = (string) ($xml['status'] ?? '');
            }
        }
        $text = strip_tags($text !== '' ? $text : $response->body());
        $text = preg_replace('/[A-Z0-9.!#$%&*+\/=^_`{|}~-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', '[email]', $text) ?? '';
        $text = preg_replace('/[A-Za-z0-9_\-]{24,}/', '…', $text) ?? '';

        return mb_substr(trim(preg_replace('/\s+/', ' ', $text) ?? ''), 0, 200) ?: __('no reason given');
    }
}
