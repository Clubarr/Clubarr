{{-- Who got how far with one invitation (InvitationProgress), newest first. --}}
@php($service = app(\App\Services\InvitationProgress::class))
@if ($rows->isEmpty())
    <p class="cb-muted">{{ __('Nobody has opened this link yet.') }}</p>
@else
    <ol style="display:flex;flex-direction:column;gap:.9rem;margin:0;padding:0;list-style:none">
        @foreach ($rows as $row)
            @php($state = $service->state($row))
            <li style="border:1px solid rgba(127,127,127,.25);border-radius:.75rem;padding:.75rem .9rem">
                <div style="display:flex;justify-content:space-between;gap:.75rem;flex-wrap:wrap;align-items:baseline">
                    <span style="font-weight:600">
                        @if ($row->user)
                            <a href="{{ \App\Filament\Admin\Resources\Users\UserResource::getUrl('edit', ['record' => $row->user]) }}" style="text-decoration:underline">{{ $row->user->name }}</a>
                            <span class="cb-muted" style="font-weight:400">· {{ $row->user->email }}</span>
                            @if ($row->own_account)<x-filament::badge size="sm" color="warning" style="display:inline-flex;margin-left:.35rem">{{ $row->user->is_admin ? __('An admin\'s own account') : __('Added to an account they had') }}</x-filament::badge>@endif
                        @else
                            {{ __('Someone') }}
                        @endif
                    </span>
                    <x-filament::badge :color="match ($state['step']) { 'done' => 'success', 'waiting' => 'warning', 'gone' => 'gray', default => 'info' }">{{ $state['label'] }}</x-filament::badge>
                </div>
                <ul style="margin:.5rem 0 0;padding-left:1.1rem;font-size:.88rem;line-height:1.6">
                    <li>{{ __('Opened the link') }}: {{ $row->opened_at?->translatedFormat('j M Y, H:i') ?? '—' }}</li>
                    <li>{{ $row->own_account ? __('Added to the account') : __('Made an account') }}: {{ $row->account_at?->translatedFormat('j M Y, H:i') ?? __('not yet') }}</li>
                    @foreach ($state['accounts'] as $account)
                        <li>{{ $account->mediaServer->name }}: {{ $account->status->label() }}@if ($account->remote_username) ({{ $account->remote_username }})@endif</li>
                    @endforeach
                    @foreach ($state['waiting'] as $wait)
                        <li style="color:rgb(217 119 6)">{{ $wait }}</li>
                    @endforeach
                    @if ($row->reminded_at)<li class="cb-muted">{{ __('Reminded :when', ['when' => $row->reminded_at->diffForHumans()]) }}</li>@endif
                </ul>
            </li>
        @endforeach
    </ol>
@endif
