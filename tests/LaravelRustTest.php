<?php

use App\Enums\WebMode;
use App\Models\Application;
use App\Models\Component;
use App\Models\Environment;
use App\Models\EnvironmentDomain;
use App\Models\EnvironmentVariable;
use App\Plugins\RegisterRuntimePreset;
use App\RuntimePresets\LaravelRust as CoreLaravelRust;
use App\Support\RepositoryFiles;
use App\Tooling\NodeTooling;
use App\Tooling\RustTooling;
use App\Vito\Plugins\Stanleykinkelaar\VitoLaravelRustPlugin\LaravelRust;
use App\Vito\Plugins\Stanleykinkelaar\VitoLaravelRustPlugin\Plugin;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

// Registered by hand, because the plugin steps aside on Vito versions with their own Laravel Rust runtime.
beforeEach(function () {
    $this->runtimesBefore = config('component.runtimes', []);
    RegisterRuntimePreset::make(LaravelRust::id())->handler(LaravelRust::class)->register();
});

test('the plugin leaves vito\'s own laravel rust runtime alone', function () {
    config(['component.runtimes' => $this->runtimesBefore]);

    (new Plugin)->boot();

    expect(config('component.runtimes.laravel-rust.handler'))
        ->toBe(class_exists(CoreLaravelRust::class) ? CoreLaravelRust::class : LaravelRust::class);
});

function laravelRustFiles(array $files): RepositoryFiles
{
    return new RepositoryFiles(fn (string $path): ?string => $files[$path] ?? null);
}

function detectedRuntime(array $files): ?string
{
    foreach (array_reverse(array_keys(config('component.runtimes', []))) as $runtime) {
        if ((new Application(['runtime' => $runtime]))->preset()->detect(laravelRustFiles($files)) !== null) {
            return $runtime;
        }
    }

    return null;
}

test('the plugin registers the laravel rust runtime in bootstrap', function () {
    $runtimes = $this->actingAs($this->user)->getJson('/bootstrap')
        ->assertSuccessful()->json('configs.application.runtimes');
    $descriptor = collect($runtimes)->firstWhere('id', 'laravel-rust');
    $preset = (new Application(['runtime' => 'laravel-rust']))->preset();

    expect($preset)->toBeInstanceOf(LaravelRust::class)
        ->and($descriptor)->toMatchArray([
            'id' => 'laravel-rust',
            'label' => 'Laravel Rust',
            'versions' => $preset->versions(),
            'web_mode' => WebMode::PROXY->getText(),
            'suggests_database' => true,
        ]);
});

test('only rust versions laravel rust supports are offered', function () {
    $versions = (new LaravelRust)->versions();

    expect($versions)->not->toBeEmpty();
    foreach ($versions as $version) {
        expect(RustTooling::supportedVersions())->toContain($version)
            ->and(version_compare($version, LaravelRust::MINIMUM_RUST_VERSION, '>='))->toBeTrue();
    }
});

test('laravel rust repositories are detected before plain rust', function (array $files, ?string $runtime) {
    expect(detectedRuntime($files))->toBe($runtime);
})->with([
    'laravel rust app' => [['Cargo.toml' => "[package]\nname = \"shop\"\nrust-version = \"1.99\"\n\n[dependencies]\nlaravel-rust = { version = \"0.1\", features = [\"database-postgres\"] }\n", 'package.json' => '{}'], 'laravel-rust'],
    'plain rust app' => [['Cargo.toml' => "[package]\nname = \"api\"\n\n[dependencies]\naxum = \"0.8\"\n"], 'rust'],
    'php app with a rust helper' => [['Cargo.toml' => "[dependencies]\nlaravel-rust = \"0.1\"\n", 'composer.json' => '{"require":{"laravel/framework":"^13.0"}}'], 'laravel'],
]);

test('detection narrows versions to the package rust-version', function () {
    $files = laravelRustFiles(['Cargo.toml' => "[package]\nrust-version = \"1.99\"\n\n[dependencies]\nlaravel-rust = \"0.1\"\n"]);

    expect((new LaravelRust)->detect($files))->toBe(['1.99']);
});

test('the preset builds, migrates and serves the laravel rust binary', function () {
    $preset = new LaravelRust;
    $scripts = $preset->defaultScripts();

    expect($preset->webMode())->toBe(WebMode::PROXY)
        ->and($preset->tooling())->toBe('rust')
        ->and($preset->additionalTooling())->toBe([NodeTooling::id() => NodeTooling::supportedVersions()[0]])
        ->and($preset->startCommand())->toBe('./artisan serve --host 127.0.0.1 --port "$PORT"')
        ->and($preset->schedulerCommand())->toBe('./artisan schedule:run')
        ->and($preset->sharedPaths())->toBe(['storage'])
        ->and($scripts['build'])->toContain('npm run build')->toContain('cargo build --release')->toContain('cp -- "$binary" artisan')
        ->and($scripts['pre-release'])->toBe("./artisan migrate --force\n")
        ->and($scripts['post-release'])->toBe('');
});

test('domains outside the APP_URL host are flagged', function (?string $appUrl, array $hosts, bool $warns) {
    $environment = Environment::factory()->create();
    $component = Component::factory()->create(['environment_id' => $environment->id]);
    foreach ($hosts as $host) {
        EnvironmentDomain::factory()->create(['component_id' => $component->id, 'host' => $host]);
    }
    if ($appUrl !== null) {
        EnvironmentVariable::factory()->create(['environment_id' => $environment->id, 'key' => 'APP_URL', 'value' => $appUrl]);
    }

    $warnings = (new LaravelRust)->warnings($environment);

    expect($warnings !== [])->toBe($warns);
    if ($warns) {
        expect($warnings[0])->toContain('APP_URL to https://'.$hosts[0]);
    }
})->with([
    'no domains yet' => [null, [], false],
    'domain without APP_URL' => [null, ['shop.example.com'], true],
    'APP_URL matches' => ['https://shop.example.com', ['shop.example.com'], false],
    'subdomain of APP_URL' => ['https://example.com', ['example.com', 'www.example.com'], false],
    'other domain' => ['https://shop.example.com', ['shop.example.com', 'winkel.example.nl'], true],
    'default localhost' => ['http://localhost', ['shop.example.com'], true],
]);

test('new environments get an app key and log to stderr', function () {
    $environment = new Environment;
    $environment->slug = 'production';
    $variables = (new LaravelRust)->defaultVariables($environment, []);

    expect($variables['APP_KEY']['value'])->toStartWith('base64:')
        ->and(strlen(base64_decode(substr($variables['APP_KEY']['value'], 7), true)))->toBe(32)
        ->and($variables['APP_KEY']['is_secret'])->toBeTrue()
        ->and($variables['APP_ENV']['value'])->toBe('production')
        ->and($variables['APP_DEBUG']['value'])->toBe('false')
        ->and($variables['LOG_CHANNEL']['value'])->toBe('stderr');
});
