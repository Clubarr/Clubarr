<?php

namespace App\Services;

use App\Models\Invitation;
use App\Plugins\Plugins;

final class InvitationCelebration
{
    /** @return array{key: string, intensity: string, message: string, motion: bool}|null */
    public static function for(Invitation $invitation): ?array
    {
        $settings = app(SiteSettings::class);
        if (Plugins::safeMode() || $settings->get('invite_celebration') !== '1') {
            return null;
        }

        $intensity = $settings->get('invite_celebration_intensity');
        if (! in_array($intensity, ['subtle', 'celebration', 'extreme'], true)) {
            $intensity = 'extreme';
        }

        return [
            'key' => hash_hmac('sha256', 'celebration:'.$invitation->id, (string) config('app.key')),
            'intensity' => $intensity,
            'message' => (string) $settings->get('invite_celebration_text'),
            'motion' => Theme::motionAllowed(),
        ];
    }
}
