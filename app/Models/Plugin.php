<?php

namespace App\Models;

use App\Plugins\Manifest;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * An installed plugin. state: disabled, enabled or failed (booted with an
 * error; switched off until the admin enables it again).
 *
 * @property string $id
 * @property string $name
 * @property string $version
 * @property string $type
 * @property string $state
 * @property string $source
 * @property bool $verified
 * @property array<string, mixed> $manifest
 * @property array<string, mixed>|null $config
 * @property string|null $checksum
 * @property string|null $error
 * @property Carbon|null $failed_at
 * @property int|null $installed_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Plugin extends Model
{
    public const DISABLED = 'disabled';

    public const ENABLED = 'enabled';

    public const FAILED = 'failed';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['verified' => 'boolean', 'manifest' => 'array', 'config' => 'encrypted:array', 'failed_at' => 'datetime'];
    }

    /** Bundled Commerce is tied to the image, including after a database-only restore. */
    public function usesBundledCommerce(): bool
    {
        return $this->id === 'clubarr/commerce' && $this->source === 'bundled' && $this->verified
            && $this->version === '0.2.0';
    }

    public function runtimeFingerprint(): string
    {
        return hash('sha256', json_encode([$this->version, $this->checksum, $this->getRawOriginal('config')], JSON_THROW_ON_ERROR));
    }

    public function manifest(): Manifest
    {
        return Manifest::fromArray($this->manifest);
    }
}
