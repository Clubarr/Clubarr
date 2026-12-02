<div class="buttons">
    <a class="btn primary" href="{{ $login }}">{{ __('Sign in') }}</a>
    @if ($apply)<a class="btn" href="{{ $apply }}">{{ __('Apply to join') }}</a>@endif
    @if ($waitlist)<a class="btn" href="{{ $waitlist }}">{{ __('Join the waiting list') }}</a>@endif
</div>
