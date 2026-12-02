{{-- My page → My numbers: watching (Tracearr, Tautulli, Jellyfin/Emby or Silo) and the account's status. --}}
<div class="cb-stack" style="--cb-gap:1rem">
    @if ($stats !== null)
        <x-cb.stats class="cb-grid" style="--cb-min:9rem;gap:.75rem" :long="true"
            :items="[[__('Watched, 7 days'), __(':hours h', ['hours' => $stats['hours7']])], [__('Watched, 30 days'), __(':hours h', ['hours' => $stats['hours30']])], [__('Plays, 30 days'), $stats['plays30']], [__('Most watched this year'), $stats['top'] ?? '—']]" />
        @if (\App\Filament\App\Pages\MyStats::canAccess())
            <div><x-filament::link :href="\App\Filament\App\Pages\MyStats::getUrl(panel: 'app')" icon="heroicon-m-chart-bar">{{ __('All my numbers: your year, when you watch') }}</x-filament::link></div>
        @endif
    @else
        <p class="cb-muted cb-text-md">{{ __('Numbers show up here once you have watched something.') }}</p>
    @endif

    @include('filament.app.account-status', ['status' => $status])
</div>
