<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Models\Claim;
use App\Models\ServerAccount;
use App\Models\User;
use App\Services\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ClaimAccountController
{
    public function show(Request $request, string $code): Response
    {
        $claim = Claim::findByCode($code);

        return Inertia::render('ClaimAccount', [
            'claim' => $claim?->isUsable() ? [
                'server' => $claim->mediaServer->name,
                'username' => $claim->remote_username,
                'storeUrl' => route('filament.app.claim.store', $code),
            ] : null,
            'signedIn' => $request->user() !== null,
        ]);
    }

    public function store(Request $request, string $code): RedirectResponse
    {
        $candidate = Claim::findByCode($code);
        abort_unless($candidate?->isUsable(), 404);
        $existing = $request->user();
        abort_if($existing instanceof User && $existing->disabled_at !== null, 403);

        $data = $existing instanceof User ? [] : $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
        ], [
            'email.unique' => __('An account with this email exists. Sign in first, then open the link again.'),
        ]);

        $user = DB::transaction(function () use ($data, $candidate, $existing) {
            $claim = Claim::whereKey($candidate->id)->where('code_hash', $candidate->code_hash)->lockForUpdate()->first();
            if ($claim === null || ! $claim->isUsable()
                || ($existing instanceof User && $existing->serverAccounts()->where('media_server_id', $claim->media_server_id)->exists())) {
                throw ValidationException::withMessages(['claim' => __('This link cannot be used.')]);
            }

            $user = $existing instanceof User ? $existing : User::create($data);
            ServerAccount::create([
                'user_id' => $user->id, 'media_server_id' => $claim->media_server_id, 'remote_id' => $claim->remote_id,
                'remote_username' => $claim->remote_username, 'status' => AccountStatus::Active,
            ]);
            $claim->forceFill(['used_at' => now()])->save();
            Audit::log('claim.used', $claim, ['remote_username' => $claim->remote_username], $user->id);

            return $user;
        });

        if (! $existing instanceof User) {
            Auth::login($user);
            $request->session()->regenerate();
        }

        return to_route('filament.app.studio.access');
    }
}
