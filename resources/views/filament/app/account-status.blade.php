{{-- A member's access at a glance (AccountSummary). --}}
<x-filament::section :heading="__('Your access')" :compact="true">
    <dl class="cb-dl cb-text-md">
        <dt>{{ __('Access ends') }}</dt><dd>{{ $status['ends'] ?? __('No end') }}</dd>
        <dt>{{ __('Servers') }}</dt><dd>{{ $status['servers'] }}</dd>
        @if ($status['groups'] !== [])
            <dt>{{ __('Groups') }}</dt><dd>{{ implode(', ', $status['groups']) }}</dd>
        @endif
        @if ($status['requests'] !== null)
            <dt>{{ __('Requests') }}</dt><dd>{{ $status['requests'] }}</dd>
        @endif
        @if ($status['invites'] !== null)
            <dt>{{ __('Invitations left this month') }}</dt><dd>{{ $status['invites'] }}</dd>
        @endif
    </dl>
</x-filament::section>
