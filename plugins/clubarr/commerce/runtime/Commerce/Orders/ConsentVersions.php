<?php

namespace App\Commerce\Orders;

use App\Models\SitePage;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** Server-owned legal documents. A change to title, slug or text requires fresh acceptance. */
final class ConsentVersions
{
    public const DOCUMENTS = ['terms', 'refund', 'privacy'];

    /**
     * @return array<string, array{hash: string, title: string, slug: string, body: string}>
     */
    public function current(bool $lock = false): array
    {
        $versions = [];
        foreach (self::DOCUMENTS as $document) {
            $settings = DB::table('settings')->where('key', 'commerce_legal_'.$document.'_page');
            if ($lock) {
                $settings->lockForUpdate();
            }
            $id = $settings->value('value');
            $pages = SitePage::query()->where('id', $id)->where('published', true);
            if ($lock) {
                $pages->lockForUpdate();
            }
            $page = $pages->first();
            if ($page === null) {
                throw new InvalidArgumentException('Commerce legal pages are not configured and published.');
            }
            $snapshot = ['title' => $page->title, 'slug' => $page->slug, 'body' => $page->body];
            $versions[$document] = ['hash' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR))] + $snapshot;
        }

        return $versions;
    }

    /**
     * Called within the order creation transaction. Accepted values come only from explicit consent controls.
     *
     * @param  array<string, string>  $accepted
     * @param  array<string, array{hash: string, title: string, slug: string, body: string}>  $versions
     */
    public function record(Order $order, array $accepted, array $versions, ?string $ip): void
    {
        if (count($accepted) !== count($versions)) {
            throw new InvalidArgumentException('All current legal documents must be accepted.');
        }
        foreach ($versions as $document => $version) {
            if (! isset($accepted[$document]) || ! hash_equals($version['hash'], $accepted[$document])) {
                throw new InvalidArgumentException('Legal documents changed or were not accepted.');
            }
        }
        $ipHash = $ip === null ? null : hash_hmac('sha256', $ip, (string) config('app.key'));
        foreach ($versions as $document => $version) {
            DB::table('commerce_consents')->insert([
                'order_id' => $order->id, 'user_id' => $order->user_id, 'document' => $document,
                'version_hash' => $version['hash'], 'document_snapshot' => json_encode($version, JSON_THROW_ON_ERROR),
                'accepted_at' => now(), 'ip_hash' => $ipHash,
            ]);
        }
    }
}
