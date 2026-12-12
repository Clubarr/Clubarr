<?php

namespace Tests\Feature\Commerce;

use App\Commerce\CommerceServiceProvider;
use App\Commerce\Gateways\WebhookHandlers;
use App\Commerce\RequireCommerce;
use App\Commerce\Support\Outbox;
use App\Http\Middleware\AuthorizeAdminRoute;
use App\Http\Middleware\EnsureActiveMember;
use App\Http\Middleware\RequireAdminTwoFactor;
use App\Http\Middleware\RequireRecentAuthentication;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class RuntimeBoundaryTest extends TestCase
{
    public function test_commerce_provider_is_registered_once_and_owns_the_existing_handlers(): void
    {
        $this->assertCount(1, $this->app->getProviders(CommerceServiceProvider::class));
        $handlers = app(WebhookHandlers::class);
        $this->assertSame($handlers, app(WebhookHandlers::class));
        $this->assertSame(app(Outbox::class), app(Outbox::class));
        foreach (['checkout.session.completed', 'PAYMENT.CAPTURE.COMPLETED', 'invoice.paid', 'CUSTOMER.DISPUTE.UPDATED'] as $type) {
            $this->assertNotNull($handlers->for($type));
        }
    }

    public function test_commerce_route_mounts_keep_security_and_existing_names(): void
    {
        $routes = Route::getRoutes();
        $admin = $routes->getByName('filament.admin.studio.commerce.orders.refund');
        $this->assertNotNull($admin);
        $this->assertSame('admin/commerce/orders/{order}/refund', $admin->uri());
        $this->assertSame(['POST'], $admin->methods());
        foreach (['auth', RequireAdminTwoFactor::class, AuthorizeAdminRoute::class, RequireRecentAuthentication::class, RequireCommerce::class] as $middleware) {
            $this->assertContains($middleware, $admin->gatherMiddleware());
        }
        $member = $routes->getByName('filament.app.store.start');
        $this->assertNotNull($member);
        $this->assertSame('store/checkout/{price}', $member->uri());
        $this->assertContains('auth', $member->gatherMiddleware());
        $this->assertContains(EnsureActiveMember::class, $member->gatherMiddleware());
        $gift = $routes->getByName('filament.app.gift-claim.verify');
        $this->assertNotNull($gift);
        $this->assertContains('signed', $gift->gatherMiddleware());
        $api = collect($routes->getRoutes())->filter(fn ($route) => $route->uri() === 'api/commerce/webhooks/{gateway}/{account}');
        $this->assertCount(1, $api);
        $this->assertContains('throttle:120,1', $api->first()->gatherMiddleware());
    }

    public function test_financial_schedules_are_registered_once(): void
    {
        $expected = [
            'clubarr:commerce-outbox' => '* * * * *',
            'clubarr:commerce-expire-capacity' => '* * * * *',
            'clubarr:commerce-expire-orders' => '* * * * *',
            'clubarr:commerce-renewal-reminders' => '0 * * * *',
            'clubarr:commerce-reconcile' => '*/10 * * * *',
        ];
        foreach ($expected as $command => $expression) {
            $events = collect(app(Schedule::class)->events())->filter(fn ($event) => str_contains((string) $event->command, $command));
            $this->assertCount(1, $events);
            $this->assertSame($expression, $events->first()->expression);
            $this->assertTrue($events->first()->withoutOverlapping);
        }
    }
}
