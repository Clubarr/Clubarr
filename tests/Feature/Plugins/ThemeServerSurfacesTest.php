<?php

namespace Tests\Feature\Plugins;

use App\Services\ThemeSurfaces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class ThemeServerSurfacesTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_logo_fragment_escapes_attribute_values(): void
    {
        $html = ThemeSurfaces::fragment('brand-logo', [
            'logo' => 'https://example.test/logo?x=" onerror="alert(1)',
        ])->toHtml();

        $this->assertStringContainsString('&quot;', $html);
        $this->assertStringNotContainsString('" onerror="', $html);
    }

    public function test_mail_table_preserves_presentation_and_rejects_unknown_alignment(): void
    {
        $this->assertSame('align="left" width="100%" cellpadding="0" cellspacing="0" role="presentation"', ThemeSurfaces::mailTable('action', 'left')->toHtml());
        $this->assertSame('align="center"', ThemeSurfaces::mailAlign('invalid')->toHtml());
    }

    public function test_mail_style_retains_inline_background_and_border(): void
    {
        $html = ThemeSurfaces::mailStyle('button', '#123456')->toHtml();

        $this->assertStringContainsString('background-color:#123456;', $html);
        $this->assertStringContainsString('border:solid #123456;', $html);
    }

    public function test_fragment_selection_is_closed(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ThemeSurfaces::fragment('../unknown');
    }

    public function test_invitation_appearance_keeps_inline_roles_and_rejects_unsafe_accent(): void
    {
        $appearance = ThemeSurfaces::invitationAppearance('#123456');
        $this->assertIsBool($appearance['ticket-layout']);
        $this->assertStringContainsString('background:#123456', (string) $appearance['action-cell']);
        $this->assertStringContainsString('word-break:break-all', (string) $appearance['link']);
        $this->assertStringNotContainsString('url(', (string) ThemeSurfaces::invitationAppearance('url(unsafe)')['action-cell']);
    }

    public function test_mail_foreground_uses_the_effective_accent_not_the_site_default(): void
    {
        foreach (['#000000' => '#ffffff', '#ffffff' => '#1a1c22'] as $accent => $foreground) {
            $button = ThemeSurfaces::mailStyle('button', $accent)->toHtml();
            $invitation = ThemeSurfaces::invitationAppearance($accent);

            $this->assertStringContainsString('color:'.$foreground.';', $button);
            $this->assertStringContainsString('color:'.$foreground.';', (string) $invitation['action-link']);
        }
    }
}
