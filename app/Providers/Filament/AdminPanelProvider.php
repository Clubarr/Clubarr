<?php

namespace App\Providers\Filament;

use App\Filament\Admin\NavigationGroup;
use App\Http\Controllers\AdminAdmissionsController;
use App\Http\Controllers\AdminAnnouncementsController;
use App\Http\Controllers\AdminAuditController;
use App\Http\Controllers\AdminCommunityController;
use App\Http\Controllers\AdminDecisionsController;
use App\Http\Controllers\AdminInvitationController;
use App\Http\Controllers\AdminManagementController;
use App\Http\Controllers\AdminMemberBatchController;
use App\Http\Controllers\AdminMemberController;
use App\Http\Controllers\AdminOnboardingController;
use App\Http\Controllers\AdminOperationsController;
use App\Http\Controllers\AdminServerToolsController;
use App\Http\Controllers\AdminStatisticsController;
use App\Http\Controllers\AdminSystemController;
use App\Http\Controllers\AdminTicketController;
use App\Http\Controllers\AdminWebsiteController;
use App\Http\Controllers\MemberTwoFactorController;
use App\Http\Controllers\StudioConnectionsController;
use App\Http\Controllers\StudioController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RequireAdminTwoFactor;
use App\Models\AccessRequest;
use App\Models\ExtensionRequest;
use App\Models\Ticket;
use App\Services\AlertChannels;
use App\Services\Applications;
use App\Support\AdminRole;
use Filament\Actions\Action;
use Filament\Navigation\NavigationItem;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Support\Facades\Route;

/**
 * /admin: only for admins. Two-factor sign-in is required (set up on the
 * first sign-in) unless turned off under Settings → Security; see
 * RequireAdminTwoFactor.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return PanelDefaults::apply($panel)
            ->default()
            ->id('admin')
            ->path('admin')
            ->requiresMultiFactorAuthentication()
            ->multiFactorAuthenticationRequiredMiddlewareName(RequireAdminTwoFactor::class)
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->navigationItems([
                NavigationItem::make('studio-overview')->label(fn () => __('Overview'))->icon('heroicon-o-squares-2x2')
                    ->sort(-10)->url(fn () => route('filament.admin.studio.overview')),
                NavigationItem::make('studio-management')->label(fn () => __('Management'))->icon('heroicon-o-squares-plus')
                    ->sort(-9)->url(fn () => route('filament.admin.studio.management')),
                NavigationItem::make('studio-members')->label(fn () => __('Members'))->icon('heroicon-o-users')->group(NavigationGroup::Members)
                    ->sort(10)->url(fn () => route('filament.admin.studio.members')),
                NavigationItem::make('studio-groups')->label(fn () => __('Groups'))->icon('heroicon-o-user-group')->group(NavigationGroup::Members)
                    ->sort(15)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.groups')),
                NavigationItem::make('studio-invitations')->label(fn () => __('Invitations'))->icon('heroicon-o-ticket')->group(NavigationGroup::Members)
                    ->sort(20)->url(fn () => route('filament.admin.studio.invitations')),
                NavigationItem::make('studio-extensions')->label(fn () => __('More time'))->icon('heroicon-o-clock')->group(NavigationGroup::Members)
                    ->sort(25)->badge(fn () => ExtensionRequest::where('status', 'pending')->count() ?: null, 'warning')->url(fn () => route('filament.admin.studio.extensions')),
                NavigationItem::make('studio-tickets')->label(fn () => __('Tickets'))->icon('heroicon-o-chat-bubble-left-right')->group(NavigationGroup::Members)
                    ->sort(30)->badge(fn () => Ticket::where('status', 'open')->count() ?: null, 'warning')->url(fn () => route('filament.admin.studio.tickets')),
                NavigationItem::make('studio-applications')->label(fn () => __('Applications'))->icon('heroicon-o-hand-raised')->group(NavigationGroup::Members)
                    ->sort(40)->visible(fn () => Applications::enabled() || AccessRequest::exists())->badge(fn () => AccessRequest::where('status', 'pending')->count() ?: null, 'warning')
                    ->url(fn () => route('filament.admin.studio.applications')),
                NavigationItem::make('studio-waitlist')->label(fn () => __('Waiting list'))->icon('heroicon-o-queue-list')->group(NavigationGroup::Members)
                    ->sort(50)->url(fn () => route('filament.admin.studio.waitlist')),
                NavigationItem::make('studio-club-posts')->label(fn () => __('Club posts'))->icon('heroicon-o-chat-bubble-left-right')->group(NavigationGroup::Community)
                    ->sort(10)->url(fn () => route('filament.admin.studio.club-posts')),
                NavigationItem::make('studio-movie-nights')->label(fn () => __('Movie nights'))->icon('heroicon-o-film')->group(NavigationGroup::Community)
                    ->sort(20)->url(fn () => route('filament.admin.studio.movie-nights')),
                NavigationItem::make('studio-challenges')->label(fn () => __('Challenges'))->icon('heroicon-o-trophy')->group(NavigationGroup::Community)
                    ->sort(30)->url(fn () => route('filament.admin.studio.challenges')),
                NavigationItem::make('studio-statistics')->label(fn () => __('Statistics'))->icon('heroicon-o-chart-bar')->group(NavigationGroup::Insights)
                    ->sort(10)->url(fn () => route('filament.admin.studio.statistics')),
                NavigationItem::make('studio-announcements')->label(fn () => __('Messages'))->icon('heroicon-o-megaphone')->group(NavigationGroup::Mail)
                    ->sort(25)->url(fn () => route('filament.admin.studio.announcements')),
                NavigationItem::make('studio-wishes')->label(fn () => __('Wishes'))->icon('heroicon-o-star')->group(NavigationGroup::Community)
                    ->sort(40)->url(fn () => route('filament.admin.studio.wishes')),
                NavigationItem::make('studio-media-servers')->label(fn () => __('Media servers'))->icon('heroicon-o-server-stack')->group(NavigationGroup::Servers)
                    ->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.servers')),
                NavigationItem::make('studio-maintenance')->label(fn () => __('Maintenance'))->icon('heroicon-o-wrench-screwdriver')->group(NavigationGroup::Servers)
                    ->sort(30)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.maintenance')),
                NavigationItem::make('studio-wizard')->label(fn () => __('Onboarding guide'))->icon('heroicon-o-queue-list')->group(NavigationGroup::Servers)
                    ->sort(40)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.wizard')),
                NavigationItem::make('studio-checks')->label(fn () => __('Checks'))->icon('heroicon-o-check-badge')->group(NavigationGroup::System)
                    ->sort(5)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.checks')),
                NavigationItem::make('studio-integrations')->label(fn () => __('Integrations'))->icon('heroicon-o-puzzle-piece')->group(NavigationGroup::System)
                    ->sort(11)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.integrations')),
                NavigationItem::make('studio-alerts')->label(fn () => __('Notifications'))->icon('heroicon-o-bell-alert')->group(NavigationGroup::System)
                    ->sort(12)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.alerts')),
                NavigationItem::make('studio-api-keys')->label(fn () => __('API keys'))->icon('heroicon-o-key')->group(NavigationGroup::System)
                    ->sort(30)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.api-keys')),
                NavigationItem::make('studio-front-page')->label(fn () => __('Front page'))->icon('heroicon-o-globe-alt')->group(NavigationGroup::Site)
                    ->sort(10)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.front-page')),
                NavigationItem::make('studio-site-pages')->label(fn () => __('Pages'))->icon('heroicon-o-document-text')->group(NavigationGroup::Site)
                    ->sort(20)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.site-pages')),
                NavigationItem::make('studio-pictures')->label(fn () => __('Pictures'))->icon('heroicon-o-photo')->group(NavigationGroup::Site)
                    ->sort(30)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.pictures')),
                NavigationItem::make('studio-look')->label(fn () => __('Appearance'))->icon('heroicon-o-paint-brush')->group(NavigationGroup::Site)
                    ->sort(40)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.look')),
                NavigationItem::make('audit-log')->label(fn () => __('Log'))->icon('heroicon-o-clipboard-document-list')
                    ->sort(90)->visible(fn () => AdminRole::full())->url(fn () => route('filament.admin.studio.audit')),
            ])
            ->authenticatedRoutes(function () {
                Route::get('/multi-factor-authentication/set-up', [MemberTwoFactorController::class, 'adminSetup'])
                    ->name('auth.multi-factor-authentication.set-up-required');
                Route::middleware([RequireAdminTwoFactor::class, HandleInertiaRequests::class])->group(function () {
                    Route::get('/', [StudioController::class, 'overview'])->name('studio.overview');
                    Route::redirect('/overview', '/admin');
                    Route::redirect('/overview/members', '/admin/users');
                    Route::redirect('/overview/servers', '/admin/media-servers');
                    Route::redirect('/overview/invitations', '/admin/invitations');
                    Route::get('/management', [AdminManagementController::class, 'show'])->name('studio.management');
                    Route::get('/audit-logs', [AdminAuditController::class, 'show'])->name('studio.audit');
                    Route::get('/club-posts', [AdminCommunityController::class, 'posts'])->name('studio.club-posts');
                    Route::post('/club-posts/{post}', [AdminCommunityController::class, 'moderate'])->name('studio.club-posts.moderate');
                    Route::delete('/club-posts/{post}', [AdminCommunityController::class, 'removePost'])->name('studio.club-posts.remove');
                    Route::get('/movie-nights', [AdminCommunityController::class, 'movieNights'])->name('studio.movie-nights');
                    Route::post('/movie-nights/{night?}', [AdminCommunityController::class, 'saveMovieNight'])->name('studio.movie-nights.save');
                    Route::delete('/movie-nights/{night}', [AdminCommunityController::class, 'removeMovieNight'])->name('studio.movie-nights.remove');
                    Route::get('/challenges', [AdminCommunityController::class, 'challenges'])->name('studio.challenges');
                    Route::get('/challenges/{challenge}/results', [AdminCommunityController::class, 'results'])->middleware('throttle:10,1,admin-challenge-results')->name('studio.challenges.results');
                    Route::post('/challenges/{challenge?}', [AdminCommunityController::class, 'saveChallenge'])->name('studio.challenges.save');
                    Route::delete('/challenges/{challenge}', [AdminCommunityController::class, 'removeChallenge'])->name('studio.challenges.remove');
                    Route::get('/stats', [AdminStatisticsController::class, 'show'])->name('studio.statistics');
                    Route::get('/announcements', [AdminAnnouncementsController::class, 'index'])->name('studio.announcements');
                    Route::get('/announcements/create', [AdminAnnouncementsController::class, 'index'])->name('studio.announcements.create');
                    Route::post('/announcements', [AdminAnnouncementsController::class, 'store'])->middleware('throttle:5,1,admin-announcement')->name('studio.announcements.store');
                    Route::post('/announcements/{announcement}/end', [AdminAnnouncementsController::class, 'end'])->name('studio.announcements.end');
                    Route::delete('/announcements/{announcement}', [AdminAnnouncementsController::class, 'remove'])->name('studio.announcements.remove');
                    Route::get('/front-page', [AdminWebsiteController::class, 'front'])->name('studio.front-page');
                    Route::post('/front-page', [AdminWebsiteController::class, 'saveFront'])->name('studio.front-page.save');
                    Route::get('/look', [AdminWebsiteController::class, 'look'])->name('studio.look');
                    Route::post('/look', [AdminWebsiteController::class, 'saveLook'])->name('studio.look.save');
                    Route::post('/look/{asset}', [AdminWebsiteController::class, 'uploadAsset'])->whereIn('asset', ['logo', 'icon'])->name('studio.look.asset');
                    Route::delete('/look/{asset}', [AdminWebsiteController::class, 'removeAsset'])->whereIn('asset', ['logo', 'icon'])->name('studio.look.asset.remove');
                    Route::get('/pages', [AdminWebsiteController::class, 'pages'])->name('studio.site-pages');
                    Route::get('/pages/create', [AdminWebsiteController::class, 'editPage'])->name('studio.site-pages.create');
                    Route::post('/pages', [AdminWebsiteController::class, 'savePage'])->name('studio.site-pages.save');
                    Route::get('/pages/{sitePage}/edit', [AdminWebsiteController::class, 'editPage'])->name('studio.site-pages.edit');
                    Route::post('/pages/{sitePage}', [AdminWebsiteController::class, 'savePage'])->name('studio.site-pages.update');
                    Route::delete('/pages/{sitePage}', [AdminWebsiteController::class, 'removePage'])->name('studio.site-pages.remove');
                    Route::get('/pictures', [AdminWebsiteController::class, 'pictures'])->name('studio.pictures');
                    Route::post('/pictures', [AdminWebsiteController::class, 'storePicture'])->middleware('throttle:10,1,admin-site-image')->name('studio.pictures.store');
                    Route::post('/pictures/{image}', [AdminWebsiteController::class, 'renamePicture'])->name('studio.pictures.update');
                    Route::delete('/pictures/{image}', [AdminWebsiteController::class, 'removePicture'])->name('studio.pictures.remove');
                    Route::get('/checks', [AdminOperationsController::class, 'checks'])->name('studio.checks');
                    Route::get('/maintenances', [AdminOperationsController::class, 'maintenance'])->name('studio.maintenance');
                    Route::post('/maintenances', [AdminOperationsController::class, 'createMaintenance'])->middleware('throttle:10,1,admin-maintenance')->name('studio.maintenance.create');
                    Route::delete('/maintenances/{maintenance}', [AdminOperationsController::class, 'removeMaintenance'])->name('studio.maintenance.remove');
                    Route::get('/member-groups', [AdminOnboardingController::class, 'groups'])->name('studio.groups');
                    Route::post('/member-groups/{group?}', [AdminOnboardingController::class, 'saveGroup'])->name('studio.groups.save');
                    Route::delete('/member-groups/{group}', [AdminOnboardingController::class, 'removeGroup'])->name('studio.groups.remove');
                    Route::get('/wizard', [AdminOnboardingController::class, 'steps'])->name('studio.wizard');
                    Route::post('/wizard/preset', [AdminOnboardingController::class, 'preset'])->name('studio.wizard.preset');
                    Route::post('/wizard/{step}/move', [AdminOnboardingController::class, 'moveStep'])->name('studio.wizard.move');
                    Route::post('/wizard/{step?}', [AdminOnboardingController::class, 'saveStep'])->name('studio.wizard.save');
                    Route::delete('/wizard/{step}', [AdminOnboardingController::class, 'removeStep'])->name('studio.wizard.remove');
                    Route::get('/wizard-bundles', [AdminOnboardingController::class, 'bundles'])->name('studio.bundles');
                    Route::post('/wizard-bundles/{bundle?}', [AdminOnboardingController::class, 'saveBundle'])->name('studio.bundles.save');
                    Route::delete('/wizard-bundles/{bundle}', [AdminOnboardingController::class, 'removeBundle'])->name('studio.bundles.remove');
                    Route::get('/access-requests', [AdminAdmissionsController::class, 'applications'])->name('studio.applications');
                    Route::post('/access-requests/{application}', [AdminAdmissionsController::class, 'decide'])->middleware('throttle:15,1,admin-application')->name('studio.applications.decide');
                    Route::delete('/access-requests/{application}', [AdminAdmissionsController::class, 'removeApplication'])->name('studio.applications.remove');
                    Route::get('/waitlist-entries', [AdminAdmissionsController::class, 'waitingList'])->name('studio.waitlist');
                    Route::post('/waitlist-entries/{entry}/invite', [AdminAdmissionsController::class, 'inviteWaiting'])->middleware('throttle:15,1,admin-waitlist')->name('studio.waitlist.invite');
                    Route::delete('/waitlist-entries/{entry}', [AdminAdmissionsController::class, 'removeWaiting'])->name('studio.waitlist.remove');
                    Route::get('/tickets', [AdminTicketController::class, 'index'])->name('studio.tickets');
                    Route::get('/tickets/{ticket}', [AdminTicketController::class, 'show'])->name('studio.tickets.show');
                    Route::post('/tickets/{ticket}/reply', [AdminTicketController::class, 'reply'])->middleware('throttle:10,1,admin-ticket-reply')->name('studio.tickets.reply');
                    Route::patch('/tickets/{ticket}', [AdminTicketController::class, 'update'])->name('studio.tickets.update');
                    Route::post('/tickets/{ticket}/state', [AdminTicketController::class, 'state'])->name('studio.tickets.state');
                    Route::get('/extension-requests', [AdminDecisionsController::class, 'extensions'])->name('studio.extensions');
                    Route::post('/extension-requests/{extension}', [AdminDecisionsController::class, 'decideExtension'])->middleware('throttle:15,1,admin-extension')->name('studio.extensions.decide');
                    Route::get('/wishes', [AdminDecisionsController::class, 'wishes'])->name('studio.wishes');
                    Route::post('/wishes/{wish}', [AdminDecisionsController::class, 'decideWish'])->middleware('throttle:15,1,admin-wish')->name('studio.wishes.decide');
                    Route::delete('/wishes/{wish}', [AdminDecisionsController::class, 'removeWish'])->name('studio.wishes.remove');
                    Route::get('/users', [StudioController::class, 'members'])->name('studio.members');
                    Route::redirect('/users/manage', '/admin/users');
                    Route::get('/users/create', [AdminMemberController::class, 'legacy']);
                    Route::get('/users/export', [AdminMemberBatchController::class, 'export'])->middleware('throttle:10,1,admin-member-export')->name('studio.members.export');
                    Route::post('/users/bulk', [AdminMemberBatchController::class, 'update'])->middleware('throttle:10,1,admin-member-bulk')->name('studio.members.bulk');
                    Route::get('/users/new', [AdminMemberController::class, 'show'])->name('studio.members.new');
                    Route::post('/users/new', [AdminMemberController::class, 'save'])->name('studio.members.store');
                    Route::get('/users/{member}/account', [AdminMemberController::class, 'show'])->name('studio.members.detail');
                    Route::post('/users/{member}/account', [AdminMemberController::class, 'save'])->name('studio.members.update');
                    Route::post('/users/{member}/account/access', [AdminMemberController::class, 'access'])->middleware('throttle:10,1,admin-member-access')->name('studio.members.access');
                    Route::post('/users/{member}/account/libraries/{account}', [AdminMemberController::class, 'libraries'])->middleware('throttle:10,1,admin-member-libraries')->name('studio.members.libraries');
                    Route::post('/users/{member}/account/password', [AdminMemberController::class, 'password'])->middleware('throttle:5,1,admin-member-password')->name('studio.members.password');
                    Route::get('/users/{member}/account/remote-users/{server}', [AdminMemberController::class, 'remoteUsers'])->middleware('throttle:20,1,admin-member-remote-users')->name('studio.members.remote-users');
                    Route::post('/users/{member}/account/server', [AdminMemberController::class, 'link'])->middleware('throttle:10,1,admin-member-link')->name('studio.members.link');
                    Route::delete('/users/{member}/account/server/{account}', [AdminMemberController::class, 'unlink'])->middleware('throttle:10,1,admin-member-unlink')->name('studio.members.unlink');
                    Route::delete('/users/{member}/account', [AdminMemberController::class, 'remove'])->middleware('throttle:10,1,admin-member-remove')->name('studio.members.remove');
                    Route::get('/users/{member}', [AdminMemberController::class, 'legacy'])->whereNumber('member');
                    Route::get('/users/{member}/edit', [AdminMemberController::class, 'legacy'])->whereNumber('member');
                    Route::get('/media-servers', [StudioController::class, 'servers'])->name('studio.servers');
                    Route::redirect('/media-servers/manage', '/admin/media-servers');
                    Route::redirect('/media-servers/create', '/admin/media-servers/new');
                    Route::redirect('/media-servers/{server}/edit', '/admin/media-servers/{server}/connection');
                    Route::post('/media-servers/connection-test/{server?}', [AdminServerToolsController::class, 'testConnection'])->middleware('throttle:10,1,admin-server-test')->name('studio.servers.test');
                    Route::delete('/media-servers/{server}/connection', [AdminServerToolsController::class, 'remove'])->name('studio.servers.remove');
                    Route::post('/media-servers/plex', [AdminServerToolsController::class, 'plex'])->middleware('throttle:30,1,admin-plex')->name('studio.servers.plex');
                    Route::get('/media-servers/{server}/unlinked', [AdminServerToolsController::class, 'users'])->middleware('throttle:10,1,admin-server-users')->name('studio.servers.users');
                    Route::post('/media-servers/{server}/tools', [AdminServerToolsController::class, 'action'])->middleware('throttle:10,1,admin-server-tools')->name('studio.servers.tools');
                    Route::get('/media-servers/new', [StudioConnectionsController::class, 'editServer'])->name('studio.servers.new');
                    Route::post('/media-servers/new', [StudioConnectionsController::class, 'saveServer'])->middleware('throttle:20,1')->name('studio.servers.save');
                    Route::get('/media-servers/{server}/connection', [StudioConnectionsController::class, 'editServer'])->name('studio.servers.edit');
                    Route::post('/media-servers/{server}/connection', [StudioConnectionsController::class, 'saveServer'])->middleware('throttle:20,1')->name('studio.servers.update');
                    Route::get('/integrations', [StudioConnectionsController::class, 'integrations'])->name('pages.integrations');
                    Route::get('/integrations/discord', [AdminSystemController::class, 'discord'])->name('studio.discord');
                    Route::post('/integrations/discord', [AdminSystemController::class, 'saveDiscord'])->middleware('throttle:10,1,admin-discord')->name('studio.discord.save');
                    Route::get('/alerts', [AdminSystemController::class, 'alerts'])->name('studio.alerts');
                    Route::post('/alerts', [AdminSystemController::class, 'saveAlerts'])->middleware('throttle:10,1,admin-alerts')->name('studio.alerts.save');
                    Route::delete('/alerts/{channel}', [AdminSystemController::class, 'removeAlert'])->whereIn('channel', AlertChannels::NAMES)->name('studio.alerts.remove');
                    Route::get('/api-keys', [AdminSystemController::class, 'apiKeys'])->name('studio.api-keys');
                    Route::post('/api-keys', [AdminSystemController::class, 'issueKey'])->middleware('throttle:10,1,admin-api-keys')->name('studio.api-keys.create');
                    Route::delete('/api-keys/{key}', [AdminSystemController::class, 'revokeKey'])->name('studio.api-keys.remove');
                    Route::get('/connections', [StudioConnectionsController::class, 'integrations'])->name('studio.integrations');
                    Route::post('/connections/{provider}', [StudioConnectionsController::class, 'saveIntegration'])
                        ->whereIn('provider', ['tracearr', 'tautulli', 'seerr', 'sonarr', 'radarr'])->middleware('throttle:20,1')->name('studio.integrations.save');
                    Route::get('/request-settings', [StudioConnectionsController::class, 'requestSettings'])->name('studio.requests.settings');
                    Route::post('/request-settings', [StudioConnectionsController::class, 'saveRequestPolicy'])->name('studio.requests.policy');
                    Route::post('/request-settings/{server}/options', [StudioConnectionsController::class, 'requestOptions'])->middleware('throttle:30,1')->name('studio.requests.options');
                    Route::post('/request-settings/{server}', [StudioConnectionsController::class, 'saveRequestConnection'])->middleware('throttle:30,1')->name('studio.requests.save');
                    Route::get('/invitations', [StudioController::class, 'invitations'])->name('studio.invitations');
                    Route::redirect('/invitations/manage', '/admin/invitations');
                    Route::redirect('/invitations/create', '/admin/invitations');
                    Route::redirect('/invitations/{invitation}/edit', '/admin/invitations/{invitation}/details');
                    Route::get('/invitations/{invitation}/details', [AdminInvitationController::class, 'show'])->name('studio.invitations.detail');
                    Route::delete('/invitations/{invitation}/details', [AdminInvitationController::class, 'remove'])->name('studio.invitations.remove');
                    Route::post('/invitations/{invitation}/details', [AdminInvitationController::class, 'update'])->name('studio.invitations.update');
                    Route::post('/invitations/{invitation}/actions', [AdminInvitationController::class, 'action'])->middleware('throttle:10,1,admin-invite-action')->name('studio.invitations.action');
                    Route::post('/invitations', [StudioController::class, 'storeInvitation'])->middleware('throttle:30,1')->name('studio.invitations.store');
                    Route::middleware('throttle:30,1')->group(function () {
                        Route::post('/invitations/bulk', [StudioController::class, 'bulkInvitations'])->middleware('throttle:5,1')->name('studio.invitations.bulk');
                        Route::post('/invitations/{invitation}/link', [StudioController::class, 'showInvitationLink'])->name('studio.invitations.link');
                        Route::post('/invitations/{invitation}/rotate', [StudioController::class, 'rotateInvitation'])->name('studio.invitations.rotate');
                        Route::post('/invitations/{invitation}/withdraw', [StudioController::class, 'withdrawInvitation'])->name('studio.invitations.withdraw');
                    });
                });
            })
            ->userMenuItems([
                'members' => Action::make('members')->label(fn () => __('My access'))->icon('heroicon-o-play-circle')->url(fn () => url('/')),
            ])
            ->databaseNotifications(false);
    }
}
