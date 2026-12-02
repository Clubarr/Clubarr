<?php

namespace App\Filament\App\Pages;

use App\Models\ClubPost;
use App\Models\User;
use App\Models\Wish;
use App\Services\ActivityFeed;
use App\Services\Club as ClubService;
use App\Services\Wishes as WishService;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;

/**
 * The club: what happened (wishes, messages, maintenance) and members'
 * posts and comments, with reactions. Posts are plain text and show their
 * writer's name; reactions show only how many.
 */
class Club extends Page
{
    use WithRateLimiting;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-chat-bubble-left-right';

    protected static ?int $navigationSort = 32;

    protected string $view = 'filament.app.club';

    /** @var array<string, array<int, array<string, array{count: int, mine: bool}>>>|null this request's reactions */
    private ?array $reactions = null;

    /** @var list<array{type: string, when: int, post?: ClubPost, item?: array<string, mixed>}>|null */
    private ?array $entries = null;

    public static function canAccess(): bool
    {
        return Filament::auth()->user() instanceof User;
    }

    #[Unexposed]
    public static function getNavigationLabel(): string
    {
        return __('Club');
    }

    #[Unexposed]
    public function getTitle(): string|Htmlable
    {
        return __('Club');
    }

    #[Unexposed]
    public function member(): User
    {
        /** @var User $user */
        $user = Filament::auth()->user();

        return $user;
    }

    #[Unexposed]
    public function canWrite(): bool
    {
        return ClubService::canWrite($this->member());
    }

    /**
     * Posts and what happened, newest first.
     *
     * @return list<array{type: string, when: int, post?: ClubPost, item?: array<string, mixed>}>
     */
    #[Unexposed]
    public function timeline(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }
        $entries = [];
        if (ClubService::postsEnabled()) {
            foreach (ClubPost::visible()->whereNull('parent_id')->with(['author', 'comments.author'])->latest('id')->limit(40)->get() as $post) {
                $entries[] = ['type' => 'post', 'when' => $post->created_at?->getTimestamp() ?? 0, 'post' => $post];
            }
        }
        foreach (app(ActivityFeed::class)->for($this->member(), 20) as $item) {
            $entries[] = ['type' => 'feed', 'when' => $item['when']?->getTimestamp() ?? PHP_INT_MAX, 'item' => $item];
        }
        usort($entries, fn ($a, $b) => $b['when'] <=> $a['when']);

        return $this->entries = $entries;
    }

    /** @return array<string, array{count: int, mine: bool}> */
    #[Unexposed]
    public function reactionsOn(string $type, int $id): array
    {
        if ($this->reactions === null) {
            $ids = ['post' => [], 'message' => [], 'wish' => []];
            foreach ($this->timeline() as $entry) {
                if ($entry['type'] === 'post') {
                    $ids['post'][] = $entry['post']->id;
                } elseif (in_array($entry['item']['kind'], ['message', 'wish_added'], true)) {
                    $ids[$entry['item']['kind'] === 'message' ? 'message' : 'wish'][] = (int) $entry['item']['id'];
                }
            }
            $this->reactions = collect($ids)->map(fn (array $list, string $t) => app(ClubService::class)->reactions($t, $list, $this->member()))->all();
        }

        return $this->reactions[$type][$id] ?? [];
    }

    /** @return list<int> open wishes this member voted for */
    #[Unexposed]
    public function myVotes(): array
    {
        return $this->member()->belongsToMany(Wish::class, 'wish_votes')->pluck('wishes.id')->map(fn ($id) => (int) $id)->values()->all();
    }

    public function react(string $type, int $id, string $emoji): void
    {
        try {
            $this->rateLimit(120, 3600, 'react');
        } catch (TooManyRequestsException) {
            return;
        }
        if ($type === 'post' && ClubPost::visible()->whereKey($id)->doesntExist()) {
            return;
        }
        app(ClubService::class)->react($this->member(), $type, $id, $emoji);
        $this->fresh();
    }

    public function vote(int $wish): void
    {
        $found = Wish::where('status', 'open')->find($wish);
        if ($found === null || ! WishService::enabled()) {
            return;
        }
        try {
            $this->rateLimit(60, 3600, 'vote');
        } catch (TooManyRequestsException) {
            return;
        }
        app(WishService::class)->vote($found, $this->member(), ! in_array($found->id, $this->myVotes(), true));
        $this->fresh();
    }

    public function writeAction(): Action
    {
        return Action::make('write')->label(__('Write something'))->icon('heroicon-m-pencil-square')->size('lg')
            ->visible(fn () => $this->canWrite())
            ->modalHeading(__('Write to the club'))
            ->schema([Textarea::make('body')->hiddenLabel()->required()->rows(5)->maxLength(1000)
                ->placeholder(__('A film tip, a question, a hello. Everyone in the club can read it, with your name.'))])
            ->action(function (array $data) {
                if (! $this->canWrite() || ! $this->limited('post', 10, 86400)) {
                    return;
                }
                app(ClubService::class)->post($this->member(), (string) $data['body']);
                $this->fresh();
                Notification::make()->title(__('Posted.'))->success()->send();
            });
    }

    public function commentAction(): Action
    {
        return Action::make('comment')->label(__('Comment'))->icon('heroicon-m-chat-bubble-left')->size('sm')->link()->color('gray')
            ->visible(fn () => $this->canWrite())
            ->schema([Textarea::make('body')->hiddenLabel()->required()->rows(3)->maxLength(500)])
            ->action(function (array $data, array $arguments) {
                $post = ClubPost::visible()->whereNull('parent_id')->find((int) ($arguments['post'] ?? 0));
                if ($post === null || ! $this->canWrite() || ! $this->limited('comment', 40, 86400)) {
                    return;
                }
                app(ClubService::class)->post($this->member(), (string) $data['body'], $post);
                $this->fresh();
            });
    }

    public function deletePostAction(): Action
    {
        return Action::make('deletePost')->label(__('Delete'))->icon('heroicon-m-trash')->size('sm')->link()->color('danger')
            ->requiresConfirmation()->modalHeading(__('Delete it?'))
            ->visible(fn (array $arguments) => ($post = ClubPost::find((int) ($arguments['post'] ?? 0))) !== null && ($post->user_id === $this->member()->id || $this->member()->is_admin))
            ->action(function (array $arguments) {
                $post = ClubPost::find((int) ($arguments['post'] ?? 0));
                if ($post !== null) {
                    app(ClubService::class)->delete($post, $this->member());
                    $this->fresh();
                }
            });
    }

    public function reportAction(): Action
    {
        return Action::make('report')->label(__('Report'))->icon('heroicon-m-flag')->size('sm')->link()->color('gray')
            ->requiresConfirmation()->modalHeading(__('Report it to the admins?'))
            ->modalDescription(__('If it breaks the rules or is unkind. They decide; after a few reports it is hidden until then.'))
            ->visible(fn (array $arguments) => ($post = ClubPost::find((int) ($arguments['post'] ?? 0))) !== null && $post->user_id !== $this->member()->id)
            ->action(function (array $arguments) {
                $post = ClubPost::visible()->find((int) ($arguments['post'] ?? 0));
                if ($post !== null && $this->limited('report', 20, 86400)) {
                    app(ClubService::class)->report($post, $this->member());
                    $this->fresh();
                    Notification::make()->title(__('Thanks, the admins will look at it.'))->success()->send();
                }
            });
    }

    private function fresh(): void
    {
        $this->entries = $this->reactions = null;
    }

    private function limited(string $what, int $max, int $seconds): bool
    {
        try {
            $this->rateLimit($max, $seconds, $what);

            return true;
        } catch (TooManyRequestsException) {
            Notification::make()->title(__('That is a lot for now. Try again later.'))->danger()->send();

            return false;
        }
    }
}
