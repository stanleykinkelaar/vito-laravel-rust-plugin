<?php

namespace App\Vito\Plugins\Stanleykinkelaar\VitoLaravelRustPlugin;

use App\Plugins\AbstractPlugin;
use App\Plugins\RegisterRuntimePreset;

class Plugin extends AbstractPlugin
{
    protected string $name = 'Laravel Rust';

    protected string $description = 'Deploy Laravel Rust applications: builds the binary and Vite assets, migrates, and serves it behind the webserver.';

    /**
     * Vito 4.4.0 has its own Laravel Rust runtime with the same id. Registering this one would silently replace it.
     */
    public function boot(): void
    {
        if (class_exists(\App\RuntimePresets\LaravelRust::class)) {
            return;
        }

        RegisterRuntimePreset::make(LaravelRust::id())
            ->handler(LaravelRust::class)
            ->register();
    }
}
