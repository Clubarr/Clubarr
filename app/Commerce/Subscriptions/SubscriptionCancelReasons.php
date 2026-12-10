<?php

namespace App\Commerce\Subscriptions;

use App\Services\SiteSettings;
use Illuminate\Support\Str;

/** R11: the optional reasons a member can pick when cancelling. Admins replace the list with one label per line. */
final class SubscriptionCancelReasons
{
    public const DEFAULTS = [
        'too_expensive' => 'Too expensive',
        'not_using' => 'I don\'t use it enough',
        'missing_content' => 'Missing content',
        'technical' => 'Technical problems',
        'switching' => 'Switching to something else',
        'other' => 'Other',
    ];

    public function __construct(private readonly SiteSettings $settings) {}

    /** @return array<string, string> key => label */
    public function options(): array
    {
        $custom = trim((string) $this->settings->get('commerce_cancel_reasons'));
        if ($custom === '') {
            return array_map(fn (string $label) => __($label), self::DEFAULTS);
        }
        $options = [];
        foreach (preg_split('/\R/', $custom) ?: [] as $label) {
            $label = mb_substr(trim($label), 0, 80);
            $key = substr(Str::slug($label, '_'), 0, 40);
            if ($label !== '' && $key !== '') {
                $options[$key] = $label;
            }
        }

        return $options;
    }
}
