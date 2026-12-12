<?php

namespace Tests\Feature\Plugins;

use App\Models\Plugin;
use App\Plugins\Manifest;
use App\Plugins\Plugins;
use Illuminate\Support\Facades\File;
use ZipArchive;

/** Writes plugin zips for the tests (real files, real zips). */
trait BuildsPlugins
{
    protected string $pluginsPath;

    /** A fresh namespace per test: PHP keeps a loaded class for the whole process. */
    protected string $ns;

    protected function usePluginFolder(): void
    {
        $this->pluginsPath = storage_path('framework/testing/plugins-'.uniqid());
        $this->ns = 'Acme\\H'.bin2hex(random_bytes(4));
        config(['plugins.path' => $this->pluginsPath, 'plugins.safe_mode' => false, 'plugins.trusted_keys' => []]);
        Plugins::forget();
    }

    protected function tearDownPluginFolder(): void
    {
        Plugins::forget();
        File::deleteDirectory($this->pluginsPath);
    }

    /** Represent a database restored from an earlier version, not a new installation. */
    protected function legacyCommercePlugin(): Plugin
    {
        $manifest = Manifest::fromFile(base_path('plugins/clubarr/commerce/plugin.json'));

        return Plugin::query()->create([
            'id' => $manifest->id(),
            'name' => $manifest->data['name'],
            'version' => $manifest->version(),
            'manifest' => $manifest->data,
            'type' => $manifest->type(),
            'source' => 'bundled',
            'verified' => true,
            'state' => Plugin::DISABLED,
        ]);
    }

    /** @param array<string, string> $files path => contents */
    protected function zip(array $files): string
    {
        $path = storage_path('framework/testing/'.uniqid('pkg').'.zip');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $zip->addFromString($name, $contents);
        }
        $zip->close();

        return $path;
    }

    /** @param array<string, mixed> $override */
    protected function manifest(array $override = []): string
    {
        return json_encode(array_merge(['id' => 'acme/hello', 'name' => 'Hello', 'version' => '1.0.0', 'type' => 'extension', 'clubarr' => '>=0.1', 'sdk' => '1',
            'permissions' => ['workflow', 'hooks', 'widgets', 'database'], 'autoload' => [$this->ns.'\\' => 'src/'], 'provider' => $this->ns.'\\HelloPlugin'], $override));
    }

    /** An extension that adds a workflow step, a hook, a widget and a table. */
    protected function helloPackage(string $version = '1.0.0', string $extra = '', array $override = []): string
    {
        return $this->zip([
            'plugin.json' => $this->manifest(['version' => $version] + $override),
            'src/HelloPlugin.php' => <<<PHP
<?php
namespace {$this->ns};
use App\Plugins\Sdk\Extensions;
use App\Plugins\Sdk\Plugin;
class HelloPlugin extends Plugin {
    public static array \$heard = [];
    public function register(Extensions \$x): void {
        {$extra}
        \$x->workflowNode(new HelloAction);
        \$x->on('member.access_ended', function (string \$action, ?string \$type, ?int \$id) { self::\$heard[] = [\$action, \$id]; });
        \$x->widget('greeting', 'Greeting', fn () => ['value' => 'Hello '.\$this->context->config('who', 'world')]);
    }
}
PHP,
            'src/HelloAction.php' => <<<PHP
<?php
namespace {$this->ns};
use App\Automation\Action;
use App\Automation\RunContext;
class HelloAction extends Action {
    public function key(): string { return 'plugin.acme.hello'; }
    public function label(): string { return 'Say hello'; }
    public function run(RunContext \$c, array \$config): array { return ['summary' => 'Hello']; }
    public function preview(RunContext \$c, array \$config): string { return 'Would say hello'; }
}
PHP,
            'migrations/2027_01_01_000000_create_hello_greetings.php' => <<<'PHP'
<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::create('hello_greetings', fn (Blueprint $t) => $t->id()); }
    public function down(): void { Schema::dropIfExists('hello_greetings'); }
};
PHP,
        ]);
    }
}
