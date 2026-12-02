<?php

namespace App\Vito\Plugins\Stanleykinkelaar\VitoLaravelRustPlugin;

use App\DTOs\DynamicForm;
use App\Models\Environment;
use App\RuntimePresets\Laravel;
use App\RuntimePresets\Rust;
use App\Support\RepositoryFiles;
use App\Tooling\NodeTooling;

class LaravelRust extends Rust
{
    public const MINIMUM_RUST_VERSION = '1.99';

    public static function id(): string
    {
        return 'laravel-rust';
    }

    public static function label(): string
    {
        return 'Laravel Rust';
    }

    /**
     * @return list<string>
     */
    public function versions(): array
    {
        $versions = array_values(array_filter(
            parent::versions(),
            fn (string $version): bool => version_compare($version, self::MINIMUM_RUST_VERSION, '>='),
        ));

        return $versions !== [] ? $versions : parent::versions();
    }

    /**
     * @return array<string, string>
     */
    public function additionalTooling(): array
    {
        return [NodeTooling::id() => NodeTooling::supportedVersions()[0]];
    }

    public function startCommand(): ?string
    {
        return './artisan serve --host 127.0.0.1 --port "$PORT"';
    }

    public function schedulerCommand(): ?string
    {
        return './artisan schedule:run';
    }

    /**
     * @return list<string>
     */
    public function sharedPaths(): array
    {
        return ['storage'];
    }

    public function suggestsDatabase(): bool
    {
        return true;
    }

    /**
     * @return array{build: string, pre-release: string, post-release: string}
     */
    public function defaultScripts(): array
    {
        $scripts = ['build' => '', 'pre-release' => '', 'post-release' => ''];

        foreach (array_keys($scripts) as $stage) {
            $path = __DIR__.'/deployment-scripts/'.$stage.'.sh';
            $scripts[$stage] = is_file($path) ? (string) file_get_contents($path) : '';
        }

        return $scripts;
    }

    public function creationForm(): DynamicForm
    {
        return (new Laravel)->creationForm();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function creationRules(): array
    {
        return (new Laravel)->creationRules();
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, array{value: string, is_secret: bool}>
     */
    public function defaultVariables(Environment $environment, array $input): array
    {
        return [
            ...(new Laravel)->defaultVariables($environment, $input),
            'LOG_CHANNEL' => ['value' => 'stderr', 'is_secret' => false],
        ];
    }

    /**
     * @return list<string>
     */
    public function warnings(Environment $environment): array
    {
        $hosts = $environment->domains()->pluck('host')->all();
        $url = $environment->variables()->where('key', 'APP_URL')->value('value');
        $trusted = strtolower((string) parse_url(is_string($url) ? $url : '', PHP_URL_HOST));
        $untrusted = array_values(array_filter(
            $hosts,
            fn (string $host): bool => $trusted === '' || (strtolower($host) !== $trusted && ! str_ends_with(strtolower($host), '.'.$trusted)),
        ));

        if ($untrusted === []) {
            return [];
        }

        return ['Set APP_URL to https://'.$hosts[0].'. Laravel Rust answers 400 Bad Request for hosts other than the one in APP_URL and its subdomains, so '.implode(', ', $untrusted).' will not load.'];
    }

    /**
     * @return ?list<string>
     */
    public function detect(RepositoryFiles $files): ?array
    {
        if ($files->has('composer.json') || ! preg_match('/^\h*laravel-rust\h*=/m', $files->get('Cargo.toml') ?? '')) {
            return null;
        }

        $rustVersion = $files->tomlString('Cargo.toml', 'package', 'rust-version');
        if ($rustVersion === null || $files->has('rust-toolchain') || $files->has('rust-toolchain.toml')) {
            return parent::detect($files);
        }

        return $this->compatibleVersions('>='.$rustVersion);
    }
}
