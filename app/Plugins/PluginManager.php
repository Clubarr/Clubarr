<?php

namespace App\Plugins;

use App\Models\Plugin;
use App\Models\User;
use App\Plugins\Sdk\Extensions;
use App\Services\Audit;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Installing, enabling, disabling, updating and removing plugins. Files are
 * written to a staging folder first and moved into place only when every
 * check passed; an update keeps the previous version until the new one is
 * in, and puts it back if anything fails. Members' data is never touched:
 * a plugin's own tables go only when the admin asks for that.
 */
final class PluginManager
{
    /** Retired first-party payment packages are retained only for legacy recovery. */
    public static function retired(string $id): bool
    {
        return in_array($id, ['clubarr/commerce', 'clubarr/commerce-preview', 'clubarr/commerce-runtime-candidate'], true);
    }

    /**
     * Installs (or updates) from a zip.
     *
     * @param  bool  $trusted  the admin confirmed an unverified plugin
     */
    /** @param  string|null  $expectedId  the plugin the source said this is (registries): checked before anything is written */
    public function install(string $zip, string $source, ?string $signature = null, bool $trusted = false, ?User $by = null, ?string $expectedId = null, ?string $expectedVersion = null): Plugin
    {
        $package = Package::extract($zip);
        $manifest = $package['manifest'];
        try {
            return $this->withLifecycleLock(function () use ($package, $manifest, $source, $signature, $trusted, $by, $expectedId, $expectedVersion): Plugin {
                if (($expectedId !== null && $manifest->id() !== $expectedId) || ($expectedVersion !== null && $manifest->version() !== $expectedVersion)) {
                    throw new InvalidPlugin([$source === 'bundled'
                        ? __('The bundled plugin or version has changed. Refresh the marketplace and try again. Nothing was installed.')
                        : __('The package is a different plugin or version than the registry said. Nothing was installed.')]);
                }
                if (self::retired($manifest->id())) {
                    throw new InvalidPlugin([__('This plugin is no longer available for installation.')]);
                }
                $verified = $source === 'bundled' || Trust::verify($package['checksum'], $signature);
                if (! $verified && ! $trusted) {
                    throw new InvalidPlugin([__('This plugin is not verified. Confirm that you trust its author to install it.')]);
                }
                $this->checkInstallable($manifest);
                $existing = Plugin::query()->find($manifest->id());
                if ($existing !== null && Semver::compare($manifest->version(), $existing->version) < 0) {
                    throw new InvalidPlugin([__('Version :new is older than the installed :old.', ['new' => $manifest->version(), 'old' => $existing->version])]);
                }

                if ($existing !== null && $this->protectedLifecycle($existing)
                    && ! in_array('lifecycle', $manifest->permissions(), true)) {
                    throw new InvalidPlugin([__('An update cannot remove lifecycle protection.')]);
                }

                if ($existing !== null && $this->protectedLifecycle($existing)) {
                    if ($existing->verified && ! $verified) {
                        throw new InvalidPlugin([__('A verified protected plugin requires a verified update.')]);
                    }
                    if ($existing->state !== Plugin::DISABLED
                        || $this->hasOutstandingPluginWork($existing)) {
                        throw new InvalidPlugin([__('Drain outstanding work and disable the protected plugin before updating it.')]);
                    }
                }

                return $existing === null ? $this->place($package, $source, $verified, $by) : $this->update($existing, $package, $source, $verified);
            });
        } finally {
            if (is_dir($package['dir'])) {
                File::deleteDirectory($package['dir']);
            }
        }
    }

    /** Installs one of the plugins shipped with Clubarr (in plugins/ of the code). */
    public function installBundled(string $id, ?User $by = null, ?string $expectedVersion = null): Plugin
    {
        if (self::retired($id)) {
            throw new InvalidPlugin([__('This plugin is no longer available for installation.')]);
        }
        $source = self::bundledPath($id);
        if ($source === null) {
            throw new InvalidPlugin([__('That plugin is not shipped with Clubarr.')]);
        }
        $zip = tempnam(sys_get_temp_dir(), 'plugin');
        $archive = new \ZipArchive;
        $archive->open($zip, \ZipArchive::OVERWRITE);
        foreach (File::allFiles($source) as $file) {
            // Commerce keeps serialized queue class names and cached routes bound to the
            // image. Only the SDK entry point is installed into writable plugin storage.
            if ($id === 'clubarr/commerce' && in_array(explode('/', $file->getRelativePathname())[0], ['runtime', 'routes'], true)) {
                continue;
            }
            $archive->addFile($file->getPathname(), $file->getRelativePathname());
        }
        $archive->close();
        try {
            return $this->install($zip, 'bundled', null, true, $by, $id, $expectedVersion);
        } finally {
            @unlink($zip);
        }
    }

    public static function bundledPath(string $id): ?string
    {
        if (! preg_match('#^[a-z0-9][a-z0-9-]{1,40}/[a-z0-9][a-z0-9-]{1,40}$#D', $id)) {
            return null;
        }
        $dir = base_path('plugins/'.$id);

        return is_file($dir.'/plugin.json') ? $dir : null;
    }

    public function enable(Plugin $plugin): void
    {
        $this->withLifecycleLock(function () use ($plugin): void {
            $plugin->refresh();
            $this->enableUnlocked($plugin);
        });
    }

    private function enableUnlocked(Plugin $plugin): void
    {
        if (! $plugin->usesBundledCommerce() && ! is_file(Plugins::dir($plugin->id).'/plugin.json')) {
            throw new InvalidPlugin([__('The plugin files are missing. Restore or reinstall the plugin before enabling it.')]);
        }
        $manifest = $plugin->manifest();
        if (! $manifest->compatible()) {
            throw new InvalidPlugin([__('This plugin does not work with this Clubarr version (:needs).', ['needs' => $manifest->data['clubarr']])]);
        }
        foreach ($manifest->requires() as $id => $constraint) {
            $dependency = Plugin::query()->find($id);
            if ($dependency === null || $dependency->state !== Plugin::ENABLED || ! Semver::satisfies($dependency->version, $constraint)) {
                throw new InvalidPlugin([__('Enable :id :version first.', ['id' => $id, 'version' => $constraint])]);
            }
        }
        if (! $plugin->usesBundledCommerce()) {
            $this->migrate($plugin);
        }
        // Try it once now: a plugin that can't start is not switched on.
        app(PluginBoot::class)->bootOne($plugin->fresh() ?? $plugin, throw: true);
        $plugin->forceFill(['state' => Plugin::ENABLED, 'error' => null, 'failed_at' => null])->save();
        Plugins::forget();
        self::refreshCode();
        Audit::log('plugin.enabled', null, ['plugin' => $plugin->id, 'version' => $plugin->version]);
    }

    public function disable(Plugin $plugin): void
    {
        $this->withLifecycleLock(function () use ($plugin): void {
            $plugin->refresh();
            $this->disableUnlocked($plugin);
        });
    }

    private function disableUnlocked(Plugin $plugin): void
    {
        $dependents = Plugin::query()->where('state', Plugin::ENABLED)->get()->filter(fn (Plugin $p) => array_key_exists($plugin->id, (array) ($p->manifest['requires'] ?? [])));
        if ($dependents->isNotEmpty()) {
            throw new InvalidPlugin([__('Disable :list first; they need this plugin.', ['list' => $dependents->pluck('id')->implode(', ')])]);
        }
        DB::transaction(function () use ($plugin): void {
            $current = Plugin::query()->lockForUpdate()->findOrFail($plugin->id);
            $this->assertCanStop($current);
            $current->forceFill(['state' => Plugin::DISABLED])->save();
        });
        $plugin->refresh();
        app(PluginBoot::class)->forget($plugin->id);
        Plugins::forget();
        self::refreshCode();
        Audit::log('plugin.disabled', null, ['plugin' => $plugin->id]);
    }

    /** Removes a disabled plugin; its own tables only when $removeData. */
    public function uninstall(Plugin $plugin, bool $removeData = false): void
    {
        $this->withLifecycleLock(function () use ($plugin, $removeData): void {
            $plugin->refresh();
            $this->uninstallUnlocked($plugin, $removeData);
        });
    }

    private function uninstallUnlocked(Plugin $plugin, bool $removeData = false): void
    {
        // Checked before anything changes, so a refused uninstall leaves the plugin as it was.
        $dependents = Plugin::query()->get()->filter(fn (Plugin $p) => $p->id !== $plugin->id && array_key_exists($plugin->id, (array) ($p->manifest['requires'] ?? [])));
        if ($dependents->isNotEmpty()) {
            throw new InvalidPlugin([__('Remove :list first; they need this plugin.', ['list' => $dependents->pluck('id')->implode(', ')])]);
        }
        if ($this->protectedLifecycle($plugin) && $this->hasOutstandingPluginWork($plugin)) {
            throw new InvalidPlugin([__('The plugin has outstanding work or could not verify a safe shutdown.')]);
        }
        if ($this->protectedLifecycle($plugin) && $removeData) {
            throw new InvalidPlugin([__('Protected plugin data must be retained.')]);
        }
        if ($plugin->state === Plugin::ENABLED) {
            $this->disableUnlocked($plugin);
        } elseif ($this->protectedLifecycle($plugin) && $plugin->state !== Plugin::DISABLED) {
            throw new InvalidPlugin([__('Restore and enable the protected plugin before removing it.')]);
        }
        if ($removeData && is_dir(Plugins::dir($plugin->id).'/migrations')) {
            app(Migrator::class)->reset([Plugins::dir($plugin->id).'/migrations']);
        }
        File::deleteDirectory(Plugins::dir($plugin->id));
        DB::table('plugin_errors')->where('plugin_id', $plugin->id)->delete();
        $plugin->delete();
        Plugins::forget();
        self::refreshCode();
        Audit::log('plugin.uninstalled', null, ['plugin' => $plugin->id, 'data_removed' => $removeData]);
    }

    private function protectedLifecycle(Plugin $plugin): bool
    {
        return in_array('lifecycle', (array) ($plugin->manifest['permissions'] ?? []), true);
    }

    private function hasOutstandingPluginWork(Plugin $plugin): bool
    {
        return DB::table('plugin_webhook_inbox')->where('plugin_id', $plugin->id)->where('status', '!=', 'processed')->exists()
            || DB::table('plugin_effect_outbox')->where('plugin_id', $plugin->id)->where('status', '!=', 'done')->exists();
    }

    private function assertCanStop(Plugin $plugin): void
    {
        if (! $this->protectedLifecycle($plugin)) {
            return;
        }
        if ($plugin->state === Plugin::DISABLED) {
            if ($this->hasOutstandingPluginWork($plugin)) {
                throw new InvalidPlugin([__('The plugin has outstanding work or could not verify a safe shutdown.')]);
            }

            return;
        }
        if ($plugin->state !== Plugin::ENABLED || Plugins::safeMode()) {
            throw new InvalidPlugin([__('The plugin lifecycle guard is unavailable. Restore the plugin before stopping it.')]);
        }
        try {
            app(PluginBoot::class)->bootOne($plugin, throw: true);
            $check = app(Extensions::class)->lifecycleGuardFor($plugin->id);
            $allowed = $check !== null && $check() === true;
        } catch (Throwable) {
            // A missing or broken check is never permission to stop financial processing.
            throw new InvalidPlugin([__('The plugin lifecycle guard is unavailable. Restore the plugin before stopping it.')]);
        }
        if (! $allowed || $this->hasOutstandingPluginWork($plugin)) {
            throw new InvalidPlugin([__('The plugin has outstanding work or could not verify a safe shutdown.')]);
        }
    }

    /** @param array<string, mixed> $values */
    public function configure(Plugin $plugin, array $values): void
    {
        $this->withLifecycleLock(function () use ($plugin, $values): void {
            $plugin->refresh();
            $this->configureUnlocked($plugin, $values);
        });
    }

    /** @param array<string, mixed> $values */
    private function configureUnlocked(Plugin $plugin, array $values): void
    {
        if ($this->protectedLifecycle($plugin) && ($plugin->state !== Plugin::DISABLED || $this->hasOutstandingPluginWork($plugin))) {
            throw new InvalidPlugin([__('Drain outstanding work and disable the protected plugin before configuring it.')]);
        }
        $fields = (array) ($plugin->manifest['config'] ?? []);
        $clean = [];
        foreach ($fields as $field) {
            $name = $field['name'];
            $value = $values[$name] ?? null;
            if ($field['type'] === 'secret' && ($value === null || $value === '')) {
                $value = $plugin->config[$name] ?? null; // empty keeps the saved secret
            }
            $clean[$name] = match ($field['type']) {
                'number' => is_numeric($value) ? (int) $value : null,
                'boolean' => (bool) $value,
                'select' => is_scalar($value) && array_key_exists((string) $value, (array) ($field['options'] ?? [])) ? (string) $value : null,
                default => $value === null ? null : mb_substr((string) $value, 0, 2000),
            };
        }
        $plugin->forceFill(['config' => $clean])->save();
        Audit::log('plugin.configured', null, ['plugin' => $plugin->id]);
    }

    public static function fail(Plugin $plugin, Throwable|string $error, string $context = 'boot'): void
    {
        $message = mb_substr($error instanceof Throwable ? class_basename($error).': '.$error->getMessage() : $error, 0, 500);
        try {
            DB::table('plugin_errors')->insert(['plugin_id' => $plugin->id, 'message' => $message, 'context' => mb_substr($context, 0, 200), 'created_at' => now()]);
            $old = DB::table('plugin_errors')->where('plugin_id', $plugin->id)->orderByDesc('id')->skip(50)->value('id');
            if ($old !== null) {
                DB::table('plugin_errors')->where('plugin_id', $plugin->id)->where('id', '<=', $old)->delete();
            }
            if ($context === 'boot') {
                Plugin::query()->whereKey($plugin->id)->update(['state' => Plugin::FAILED, 'error' => $message, 'failed_at' => now()]);
                Plugins::forget();
            }
        } catch (Throwable) {
            // Never let recording an error become another error.
        }
        report($error instanceof Throwable ? $error : new \RuntimeException($message));
    }

    /**
     * Serialize filesystem and migration lifecycle mutations on the shared plugin volume.
     *
     * @template T
     *
     * @param  \Closure(): T  $callback
     * @return T
     */
    private function withLifecycleLock(\Closure $callback): mixed
    {
        File::ensureDirectoryExists(Plugins::path(), 0750);
        $lock = @fopen(Plugins::path().'/.lifecycle.lock', 'c+');
        if ($lock === false) {
            throw new InvalidPlugin([__('The plugin lifecycle lock is unavailable.')]);
        }
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new InvalidPlugin([__('Another plugin lifecycle operation is in progress.')]);
            }

            return $callback();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function checkInstallable(Manifest $manifest): void
    {
        $errors = [];
        if (! $manifest->compatible()) {
            $errors[] = __('This plugin does not work with this Clubarr version (:needs).', ['needs' => $manifest->data['clubarr']]);
        }
        foreach ($manifest->requires() as $id => $constraint) {
            $dependency = Plugin::query()->find($id);
            if ($dependency === null || ! Semver::satisfies($dependency->version, $constraint)) {
                $errors[] = __('It needs :id :version installed first.', ['id' => $id, 'version' => $constraint]);
            }
        }
        if ($errors !== []) {
            throw new InvalidPlugin($errors);
        }
    }

    /** @param array{dir: string, manifest: Manifest, checksum: string} $package */
    private function place(array $package, string $source, bool $verified, ?User $by): Plugin
    {
        $manifest = $package['manifest'];
        $target = Plugins::dir($manifest->id());
        File::ensureDirectoryExists(dirname($target), 0750);
        // An unregistered folder could contain the only surviving copy after an interrupted install.
        if (file_exists($target) || is_link($target)) {
            throw new InvalidPlugin([__('A plugin folder already exists without an installed record. Check it before installing again.')]);
        }
        if (! File::moveDirectory($package['dir'], $target)) {
            throw new InvalidPlugin([__('Could not move the plugin files into place. Nothing was installed.')]);
        }
        $plugin = Plugin::query()->create(['id' => $manifest->id(), 'name' => $manifest->data['name'], 'version' => $manifest->version(), 'type' => $manifest->type(),
            'state' => Plugin::DISABLED, 'source' => mb_substr($source, 0, 300), 'verified' => $verified, 'manifest' => $manifest->data, 'checksum' => $package['checksum'],
            'installed_by' => $by?->id, 'config' => []]);
        self::refreshCode();
        Audit::log('plugin.installed', null, ['plugin' => $plugin->id, 'version' => $plugin->version, 'verified' => $verified, 'source' => $source]);

        return $plugin;
    }

    /** @param array{dir: string, manifest: Manifest, checksum: string} $package */
    private function update(Plugin $plugin, array $package, string $source, bool $verified): Plugin
    {
        $target = Plugins::dir($plugin->id);
        $backup = Plugins::path().'/.rollback/'.$plugin->id.'-'.$plugin->version.'-'.Str::random(16);
        File::ensureDirectoryExists(dirname($backup), 0750);
        $previous = $plugin->only(['version', 'name', 'manifest', 'checksum', 'verified', 'source', 'type']);
        if ($plugin->usesBundledCommerce() && ! file_exists($target) && ! is_link($target)) {
            File::ensureDirectoryExists($target, 0750);
        }
        if (! File::moveDirectory($target, $backup)) {
            throw new InvalidPlugin([__('Could not back up the installed plugin. The update was not started.')]);
        }
        $manifest = $package['manifest'];
        try {
            if (! File::moveDirectory($package['dir'], $target)) {
                throw new \RuntimeException('Could not put the new version in place.');
            }
            $plugin->forceFill(['name' => $manifest->data['name'], 'version' => $manifest->version(), 'type' => $manifest->type(), 'manifest' => $manifest->data,
                'checksum' => $package['checksum'], 'verified' => $verified, 'source' => mb_substr($source, 0, 300)])->save();
            if ($plugin->state === Plugin::ENABLED) {
                $this->migrate($plugin);
                if (! Plugins::safeMode()) { // in recovery mode nothing runs; it is tried when recovery mode ends
                    app(PluginBoot::class)->forget($plugin->id);
                    app(PluginBoot::class)->bootOne($plugin, throw: true);
                }
            }
        } catch (Throwable $e) {
            if (is_dir($target)) {
                File::deleteDirectory($target);
            }
            if (! File::moveDirectory($backup, $target)) {
                $message = __('The update failed and the backup could not be restored. The backup was retained; the plugin is turned off. Restore its files before enabling it.');
                $plugin->forceFill($previous + ['state' => Plugin::FAILED, 'error' => $message, 'failed_at' => now()])->save();
                app(PluginBoot::class)->forget($plugin->id);
                Plugins::forget();
                self::refreshCode();
                self::fail($plugin, $e, 'update');
                throw new InvalidPlugin([$message]);
            }
            $plugin->forceFill($previous)->save();
            Plugins::forget();
            self::refreshCode();
            self::fail($plugin, $e, 'update');
            throw new InvalidPlugin([__('The update failed and version :version was put back: :reason', ['version' => $previous['version'], 'reason' => mb_substr($e->getMessage(), 0, 200)])]);
        }
        File::deleteDirectory($backup);
        Plugins::forget();
        self::refreshCode();
        Audit::log('plugin.updated', null, ['plugin' => $plugin->id, 'from' => $previous['version'], 'to' => $plugin->version]);

        return $plugin;
    }

    /**
     * The image caches compiled PHP without checking files (opcache.validate_timestamps=0)
     * and queue workers keep classes in memory: after a plugin changes, both start fresh.
     */
    public static function refreshCode(): void
    {
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }
        try {
            Artisan::call('queue:restart');
        } catch (Throwable) {
            // no cache store yet; workers pick it up on their next restart
        }
    }

    private function migrate(Plugin $plugin): void
    {
        $dir = Plugins::dir($plugin->id).'/migrations';
        if (! is_dir($dir)) {
            return;
        }
        if (! in_array('database', (array) ($plugin->manifest['permissions'] ?? []), true)) {
            throw new InvalidPlugin([__('This plugin has migrations but did not ask for the "database" permission.')]);
        }
        $migrator = app(Migrator::class);
        if (! $migrator->repositoryExists()) {
            $migrator->getRepository()->createRepository();
        }
        $migrator->run([$dir]);
    }
}
