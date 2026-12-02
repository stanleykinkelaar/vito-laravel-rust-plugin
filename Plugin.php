<?php

namespace App\Vito\Plugins\Stanleykinkelaar\VitoLaravelRustPlugin;

use App\Plugins\AbstractPlugin;
use App\Plugins\RegisterRuntimePreset;

class Plugin extends AbstractPlugin
{
    protected string $name = 'Laravel Rust';

    protected string $description = 'Deploy Laravel Rust applications: builds the binary and Vite assets, migrates, and serves it behind the webserver.';

    public function boot(): void
    {
        RegisterRuntimePreset::make(LaravelRust::id())
            ->handler(LaravelRust::class)
            ->register();
    }
}
