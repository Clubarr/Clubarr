<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\SiteSettings;
use App\Services\Theme;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Leaving the newsletter from the link in it (signed, no sign-in needed).
 * Opening the link only asks; the button (or a mail program's one-click
 * POST, RFC 8058) unsubscribes, so link scanners unsubscribe nobody.
 */
class NewsletterUnsubscribeController extends Controller
{
    public static function url(User $user): string
    {
        return url(URL::signedRoute('newsletter.unsubscribe', ['user' => $user->id], absolute: false));
    }

    public function __invoke(Request $request, User $user): Response
    {
        $done = false;
        if ($request->isMethod('post')) {
            if ($user->newsletter) {
                $user->forceFill(['newsletter' => false])->save();
                Audit::log('newsletter.unsubscribed', $user, [], $user->id);
            }
            $done = true;
        }

        return response()->view('newsletter-unsubscribe', [
            'site' => (string) app(SiteSettings::class)->get('site_name'), 'color' => Theme::accentHex(), 'theme' => Theme::current(),
            'done' => $done || ! $user->newsletter, 'action' => $request->fullUrl(),
        ])->header('X-Robots-Tag', 'noindex');
    }
}
