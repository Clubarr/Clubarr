<?php

namespace Tests;

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Request;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function memberAccess(bool $highlights = false): TestResponse
    {
        return $this->studio('/my-access', 'MemberAccess', $highlights ? 'highlights' : null);
    }

    protected function studio(string $path, string $component, ?string $partial = null): TestResponse
    {
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(Request::create($path)) ?? ''];
        if ($partial !== null) {
            $headers += ['X-Inertia-Partial-Component' => $component, 'X-Inertia-Partial-Data' => $partial];
        }

        return $this->get($path, $headers)->assertOk()->assertJsonPath('component', $component);
    }
}
