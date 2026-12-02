<?php

namespace Tests\Feature\Admin;

use App\Filament\Admin\Pages\FrontPage;
use App\Filament\Admin\Pages\Look;
use App\Filament\Admin\Resources\SiteImages\Pages\ListSiteImages;
use App\Filament\Admin\Resources\SitePages\Pages\CreateSitePage;
use App\Models\SiteImage;
use App\Models\SitePage;
use App\Models\User;
use App\Services\SiteImages;
use App\Services\SiteSettings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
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
        Filament::setCurrentPanel('admin');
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
        Livewire::test(ListSiteImages::class)->callAction('upload', ['file' => UploadedFile::fake()->createWithContent('cinema.png', $this->png(20, 20)), 'name' => ''])->assertNotified();
        $this->assertTrue(SiteImage::where('name', 'cinema')->exists());
    }

    public function test_the_sign_in_background_font_css_and_icon(): void
    {
        $picture = app(SiteImages::class)->store($this->png(60, 40), 'Seats');
        $this->asAdmin();
        Livewire::test(Look::class)->fillForm([
            'theme' => 'midnight', 'bg_mode' => 'image', 'bg_image' => $picture->key, 'font' => 'Poppins',
            'custom_css' => '.fi-btn { border-radius: 0 } </style><script>alert(1)</script>',
            'icon' => UploadedFile::fake()->createWithContent('icon.png', $this->png(300, 200)),
        ])->call('save')->assertHasNoFormErrors();

        $icon = SiteImage::where('key', app(SiteSettings::class)->get('app_icon'))->sole();
        $this->assertSame([200, 200], [$icon->width, $icon->height]); // cut square, never made bigger
        auth()->logout();
        $this->get('/login')->assertOk()
            ->assertSee('cb-bg-image', false)->assertSee('/site-images/'.$picture->key, false)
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

        Livewire::test(FrontPage::class)->fillForm(['landing_enabled' => true, 'landing_blocks' => [
            ['type' => 'buttons', 'data' => ['items' => [['label' => 'Bad', 'url' => 'javascript:alert(1)', 'style' => 'primary']]]],
        ]])->call('save')->assertHasFormErrors();

        Livewire::test(FrontPage::class)->fillForm(['landing_enabled' => true, 'landing_posters' => false, 'landing_blocks' => [
            ['type' => 'hero', 'data' => ['title' => 'Welcome to Kino', 'text' => 'Films <i>for</i> friends', 'logo' => true, 'buttons' => true, 'background' => 'gradient', 'from' => '#000000', 'to' => '#ff0000', 'height' => 'tall']],
            ['type' => 'text', 'data' => ['heading' => 'About', 'body' => '**Bold** and <script>x</script>']],
            ['type' => 'faq', 'data' => ['heading' => '', 'items' => [['question' => 'Is it free?', 'answer' => 'Yes']]]],
            ['type' => 'posters', 'data' => ['heading' => 'New', 'count' => '12']],
            ['type' => 'buttons', 'data' => ['items' => [['label' => 'Our Discord', 'url' => 'https://discord.gg/abc', 'style' => 'primary']]]],
            ['type' => 'pages', 'data' => ['heading' => 'Read more']],
        ]])->call('save')->assertHasNoFormErrors();

        auth()->logout();
        $this->get('/')->assertOk()
            ->assertSeeInOrder(['Welcome to Kino', 'About', 'Is it free?', 'Our Discord', 'Read more'])
            ->assertSee('Films &lt;i&gt;for&lt;/i&gt; friends', false)->assertSee('<strong>Bold</strong>', false)->assertDontSee('<script>x', false)
            ->assertSee('linear-gradient(135deg,#000000,#ff0000)', false)
            ->assertSee('href="https://discord.gg/abc"', false)
            ->assertSee('House rules')->assertDontSee('Draft');

        $this->get('/p/rules')->assertOk()->assertSee('Be &lt;b&gt;kind&lt;/b&gt;', false)->assertDontSee('javascript:', false);
        $this->get('/p/draft')->assertNotFound();
    }

    public function test_admins_make_pages(): void
    {
        $this->asAdmin();
        Livewire::test(CreateSitePage::class)->fillForm(['title' => 'About us', 'slug' => 'about-us', 'body' => 'Hi', 'published' => true])->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateSitePage::class)->fillForm(['title' => 'Bad', 'slug' => '../etc', 'body' => 'x'])->call('create')->assertHasFormErrors(['slug']);
        $this->get('/p/about-us')->assertOk()->assertSee('About us');
    }
}
