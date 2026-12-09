<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\SetupState;
use App\Services\SiteSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class SetupController
{
    public function show(SetupState $state): Response
    {
        abort_if($state->isDone(), 404);
        $state->token();

        return Inertia::render('Setup', ['storeUrl' => route('filament.app.setup.store')]);
    }

    public function store(Request $request, SetupState $state, SiteSettings $settings): HttpResponse
    {
        abort_if($state->isDone(), 404);
        $data = $request->validate([
            'token' => ['required', 'string', 'max:128'],
            'site_name' => ['required', 'string', 'max:60'],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->numbers()],
            'require_2fa' => ['sometimes', 'boolean'],
        ]);

        $lock = Cache::lock('clubarr:initial-setup', 30);
        abort_unless($lock->get(), 409);
        try {
            abort_if($state->isDone(), 404);
            if (! $state->check($data['token'])) {
                throw ValidationException::withMessages(['token' => __('That is not the setup token from the log.')]);
            }
            $user = DB::transaction(function () use ($data, $settings) {
                $user = new User(['name' => $data['name'], 'email' => mb_strtolower($data['email']), 'password' => $data['password']]);
                $user->is_admin = true;
                $user->email_verified_at = now();
                $user->save();
                $settings->set(['site_name' => $data['site_name'], 'admin_2fa_required' => ($data['require_2fa'] ?? true) ? '1' : '0',
                    'internal_setup_completed_at' => (string) $user->created_at->getTimestamp()]);

                return $user;
            });
            $state->finish();
            Audit::log('setup.finished', $user, [], $user->id);
        } finally {
            $lock->release();
        }

        Auth::login($user);
        $request->session()->regenerate();

        return Inertia::location('/admin');
    }
}
