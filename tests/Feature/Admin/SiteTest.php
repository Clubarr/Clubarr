<?php

namespace Tests\Feature\Admin;

use App\Models\SiteImage;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteImages;
use App\Services\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        app(SiteSettings::class)->set(['admin_2fa_required' => '0', 'site_name' => 'Kino']);
        $this->admin = new User(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'Admin-pass-1234']);
        $this->admin->is_admin = true;
        $this->admin->save();
    }

    private function asAdmin(): void
    {
        $this->actingAs($this->admin);
    }

    private function png(int $w, int $h, string $extra = ''): string
    {
        $image = imagecreatetruecolor($w, $h);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 200, 30, 60));
        ob_start();
        imagepng($image);

        return ob_get_clean().$extra;
    }

    public function test_pictures_are_only_real_pictures_and_are_drawn_again(): void
    {
        foreach (['<svg onload="alert(1)"></svg>', 'not a picture', ''] as $bad) {
            try {
                app(SiteImages::class)->store($bad, 'x');
                $this->fail('stored');
            } catch (RuntimeException) {
            }
        }
        $image = app(SiteImages::class)->store($this->png(40, 30, '<?php echo "hidden"; ?>'), 'Seats');
        $body = (string) base64_decode($image->body);
        $this->assertStringNotContainsString('hidden', $body); // anything after the picture is gone
        $this->assertSame([40, 30, 'image/png'], [$image->width, $image->height, $image->type]);

        $this->get('/site-images/'.$image->key)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/site-images/'.str_repeat('a', 24))->assertNotFound();

        $this->asAdmin();
        $this->post('/admin/pictures', ['file' => UploadedFile::fake()->createWithContent('cinema.png', $this->png(20, 20))])
            ->assertRedirect('/admin/pictures');
        $this->assertTrue(SiteImage::where('name', 'cinema')->exists());
    }

    public function test_the_sign_in_background_font_css_and_icon(): void
    {
        $picture = app(SiteImages::class)->store($this->png(60, 40), 'Seats');
        $this->asAdmin();
        $this->post('/admin/look', [
            'theme' => 'midnight', 'bg_mode' => 'image', 'bg_image' => $picture->key, 'font' => 'Poppins',
            'custom_css' => '.fi-btn { border-radius: 0 } </style><script>alert(1)</script>',
        ])->assertRedirect('/admin/look');
        $this->post('/admin/look/icon', ['file' => UploadedFile::fake()->createWithContent('icon.png', $this->png(300, 200))])
            ->assertRedirect('/admin/look');

        $icon = SiteImage::where('key', app(SiteSettings::class)->get('app_icon'))->sole();
        $this->assertSame([200, 200], [$icon->width, $icon->height]); // cut square, never made bigger
        auth()->logout();
        $this->get('/login')->assertOk()
            ->assertSee('cb-bg-image', false)->assertSee('/site-images/'.$picture->key, false)
            ->assertSee('body:has(.mx-public) .clubarr-public-backdrop', false)
            ->assertDontSee('body:not(:has(.public-layout)) .clubarr-public-backdrop', false)
            ->assertSee('Poppins')
            ->assertSee('.fi-btn { border-radius: 0 } /style', false)->assertDontSee('<script>alert(1)', false)
            ->assertSee('/site-images/'.$icon->key, false);
        $this->get('/manifest.webmanifest')->assertJsonFragment(['src' => route('site-image', ['key' => $icon->key])]);

        // Not on an invitation unless asked for.
        $this->get('/join')->assertDontSee('cb-bg-image', false);
        app(SiteSettings::class)->set(['bg_everywhere' => '1', 'bg_mode' => 'gradient', 'bg_from' => '#112233', 'bg_to' => '#445566']);
        $this->get('/join')->assertSee('linear-gradient(135deg,#112233,#445566)', false);
    }

    public function test_the_front_page_is_made_of_blocks_and_links_stay_safe(): void
    {
        $this->asAdmin();
        SitePage::create(['title' => 'House rules', 'slug' => 'rules', 'body' => "# Rules\n\nBe <b>kind</b>. [x](javascript:alert(1))", 'published' => true, 'in_menu' => true]);
        SitePage::create(['title' => 'Draft', 'slug' => 'draft', 'body' => 'secret', 'published' => false]);

        $this->from('/admin/front-page')->post('/admin/front-page', ['landing_enabled' => true, 'landing_posters' => false, 'landing_blocks' => [
            ['type' => 'buttons', 'data' => ['items' => [['label' => 'Bad', 'url' => 'javascript:alert(1)', 'style' => 'primary']]]],
        ]])->assertSessionHasErrors('landing_blocks.0.data.items.0.url');

        $this->from('/admin/front-page')->post('/admin/front-page', ['landing_enabled' => true, 'landing_posters' => false, 'landing_blocks' => [
            ['type' => 'hero', 'data' => ['title' => 'Welcome to Kino', 'text' => 'Films <i>for</i> friends', 'logo' => true, 'buttons' => true, 'background' => 'gradient', 'from' => '#000000', 'to' => '#ff0000', 'height' => 'tall']],
            ['type' => 'text', 'data' => ['heading' => 'About', 'body' => '**Bold** and <script>x</script>']],
            ['type' => 'faq', 'data' => ['heading' => '', 'items' => [['question' => 'Is it free?', 'answer' => 'Yes']]]],
            ['type' => 'posters', 'data' => ['heading' => 'New', 'count' => '12']],
            ['type' => 'buttons', 'data' => ['items' => [['label' => 'Our Discord', 'url' => 'https://discord.gg/abc', 'style' => 'primary']]]],
            ['type' => 'pages', 'data' => ['heading' => 'Read more']],
        ]])->assertRedirect('/admin/front-page');

        auth()->logout();
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Welcome to Kino', 'About', 'Is it free?', 'Our Discord', 'Read more'])
            ->assertSee('Films &lt;i&gt;for&lt;/i&gt; friends', false)->assertSee('<strong>Bold</strong>', false)->assertDontSee('<script>x', false)
            ->assertSee('linear-gradient(135deg,#000000,#ff0000)', false)
            ->assertSee('href="https://discord.gg/abc"', false)
            ->assertSee('House rules')->assertDontSee('Draft')
            ->assertSee('href="#site-content"', false)->assertSee('id="site-content"', false);

        $this->get('/p/rules')->assertOk()->assertSee('Be &lt;b&gt;kind&lt;/b&gt;', false)->assertDontSee('javascript:', false);
        $this->get('/p/draft')->assertNotFound();
    }

    public function test_admins_make_pages(): void
    {
        $this->asAdmin();
        $this->post('/admin/pages', ['title' => 'About us', 'body' => 'Hi', 'published' => true])->assertRedirect();
        $this->from('/admin/pages/create')->post('/admin/pages', ['title' => 'Bad', 'slug' => '../etc', 'body' => 'x'])->assertSessionHasErrors('slug');
        $this->get('/p/about-us')->assertOk()->assertSee('About us');
    }

    public function test_website_writes_require_full_admin_and_removing_a_background_restores_the_theme(): void
    {
        $image = app(SiteImages::class)->store($this->png(40, 30), 'Background');
        $settings = app(SiteSettings::class);
        $settings->set(['bg_image' => $image->key, 'bg_mode' => 'image']);
        $moderator = User::factory()->create(['is_admin' => true, 'admin_role' => 'moderator']);
        $this->actingAs($moderator);
        $this->get('/admin/front-page')->assertForbidden();
        $this->post('/admin/look')->assertForbidden();
        $this->delete('/admin/pictures/'.$image->id)->assertForbidden();
        $this->actingAs($this->admin)->flushSession();
        $this->delete('/admin/pictures/'.$image->id)->assertRedirect('/admin/pictures');
        $this->assertModelMissing($image);
        $this->assertSame('theme', $settings->get('bg_mode'));
    }
}
