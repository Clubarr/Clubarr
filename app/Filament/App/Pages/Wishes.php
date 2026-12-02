<?php

namespace App\Filament\App\Pages;

use App\Models\User;
use App\Models\Wish;
use App\Services\Wishes as WishService;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;

/** Wishes: titles members want on the servers; vote for the ones you want too. */
class Wishes extends Page
{
    use WithRateLimiting;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-star';

    protected static ?int $navigationSort = 35;

    protected string $view = 'filament.app.wishes';

    /** @var list<int>|null this request's votes */
    private ?array $votes = null;

    public static function canAccess(): bool
    {
        return WishService::enabled() && Filament::auth()->user() instanceof User;
    }

    #[Unexposed]
    public static function getNavigationLabel(): string
    {
        return __('Wishes');
    }

    #[Unexposed]
    public function getTitle(): string|Htmlable
    {
        return __('Wishes');
    }

    #[Unexposed]
    public function member(): User
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $user;
    }

    /** @return Collection<int, Wish> */
    #[Unexposed]
    public function open(): Collection
    {
        return Wish::where('status', 'open')->orderByDesc('votes')->orderByDesc('id')->limit(60)->get();
    }

    /** @return Collection<int, Wish> wishes decided the last 60 days */
    #[Unexposed]
    public function decided(): Collection
    {
        return Wish::where('status', '!=', 'open')->where('decided_at', '>', now()->subDays(60))->orderByDesc('decided_at')->limit(30)->get();
    }

    /** @return list<int> the wishes this member voted for */
    #[Unexposed]
    public function myVotes(): array
    {
        return $this->votes ??= $this->member()->belongsToMany(Wish::class, 'wish_votes')->pluck('wishes.id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function wishAction(): Action
    {
        return Action::make('wish')->label(__('Wish for a title'))->icon('heroicon-m-plus')->size('lg')
            ->schema([
                TextInput::make('title')->label(__('Film or series'))->required()->maxLength(150)->placeholder(__('e.g. "Dune: Part Two" or "Severance, season 2"')),
                TextInput::make('note')->label(__('Anything to add? (optional)'))->maxLength(500),
            ])
            ->action(function (array $data) {
                try {
                    $this->rateLimit(5, 86400, 'wish');
                } catch (TooManyRequestsException) {
                    Notification::make()->title(__('That is many wishes for one day. Try again tomorrow.'))->danger()->send();

                    return;
                }
                app(WishService::class)->wish($this->member(), (string) $data['title'], $data['note'] ?? null);
                $this->votes = null;
                Notification::make()->title(__('Wished for! Others can vote for it now.'))->success()->send();
            });
    }

    public function voteAction(): Action
    {
        return Action::make('vote')->size('sm')
            ->label(fn (array $arguments) => in_array((int) ($arguments['wish'] ?? 0), $this->myVotes(), true) ? __('Take back my vote') : __('Me too'))
            ->color(fn (array $arguments) => in_array((int) ($arguments['wish'] ?? 0), $this->myVotes(), true) ? 'gray' : 'primary')
            ->icon(fn (array $arguments) => in_array((int) ($arguments['wish'] ?? 0), $this->myVotes(), true) ? 'heroicon-m-x-mark' : 'heroicon-m-hand-thumb-up')
            ->action(function (array $arguments) {
                $wish = Wish::where('status', 'open')->find((int) ($arguments['wish'] ?? 0));
                if ($wish === null) {
                    return;
                }
                try {
                    $this->rateLimit(60, 3600, 'vote');
                } catch (TooManyRequestsException) {
                    return;
                }
                app(WishService::class)->vote($wish, $this->member(), ! in_array($wish->id, $this->myVotes(), true));
                $this->votes = null;
            });
    }
}
