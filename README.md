# Laravel Rust for VitoDeploy

A [VitoDeploy](https://vitodeploy.com) plugin that adds a **Laravel Rust** runtime to Vito's Applications, so you can deploy [Laravel Rust](https://laravel.com/rust/docs/installation) apps the way you deploy Laravel PHP apps.

> **You only need this on Vito 4.3.** Vito 4.4.0 and later have a Laravel Rust runtime of their own. On those versions this plugin does nothing, so you can uninstall it.

Vito 4.3 already ships a generic Rust runtime, but a Laravel Rust app needs a few things it doesn't do: build the Vite assets with Node, start the binary on the port Vito assigns, run migrations, and seed an `APP_KEY`. This plugin handles those.

## Requirements

- VitoDeploy **4.3**, with Applications enabled
- A Laravel Rust app (`laravel-rust` 0.1) in a Git repository, with `Cargo.lock` committed

## Install

In Vito, go to **Admin → Plugins**, install from GitHub with `https://github.com/stanleykinkelaar/vito-laravel-rust-plugin`, then enable it.

## Usage

1. Create an Application from your repository. Vito detects Laravel Rust from `laravel-rust` in `Cargo.toml` and picks the **Laravel Rust** runtime. If it doesn't, pick it yourself.
2. Attach a database, and Redis if your app uses it. Vito's `DATABASE_URL` and `REDIS_URL` work with Laravel Rust as-is.
3. Add your domain and set `APP_URL` to it, for example `APP_URL=https://shop.example.com`. Laravel Rust answers `400 Bad Request` to any host other than `APP_URL`'s and its subdomains, so without this every page fails. The environment overview warns you while a domain is not covered.
4. Deploy.

For background jobs, add a **Worker** with the command `./artisan queue:work`.

## What it sets up

| | |
|---|---|
| Runtime | Rust 1.99 (Laravel Rust's minimum), plus the newest Node.js Vito offers for the Vite build |
| Build | `npm ci && npm run build`, then `cargo build --release --locked`. The binary is copied to `./artisan` in the release and `target/` is removed. |
| Pre-release | `./artisan migrate --force` |
| Web | `./artisan serve --host 127.0.0.1 --port "$PORT"`, behind Vito's webserver as a reverse proxy |
| Scheduler | `./artisan schedule:run` |
| Shared between releases | `storage/` and `.env` |
| Variables | `APP_KEY` (generated, or paste your existing key), `APP_ENV`, `APP_DEBUG=false`, `LOG_CHANNEL=stderr` |

Every command your app has runs through the binary, e.g. `./artisan route:list` from the release directory.

## Good to know

- **Build cost.** The server compiles your app. The first build of a fresh Laravel Rust app took about 14 CPU minutes in testing (90 seconds on 10 cores), so expect several minutes on a small server. Later releases are fast: Laravel Rust's `.cargo/config.toml` keeps intermediate build files in a shared directory under `CARGO_HOME`, so only your own crate recompiles (3 seconds in testing).
- **Database driver.** The database is compiled in. Keep the `laravel-rust` feature in `Cargo.toml` (`database-postgres`, `database-mysql` or `database-sqlite`) in line with the database you attach.
- **Beta software.** Both Laravel Rust (0.1) and Vito's Applications are new. Pin your versions and test a deploy on staging first.

## Development

The tests run inside a Vito checkout:

```sh
git clone --branch 4.3.0 https://github.com/vitodeploy/vito && cd vito
composer install && cp .env.example .env && php artisan key:generate
mkdir -p app/Vito/Plugins/Stanleykinkelaar/VitoLaravelRustPlugin
cp -r ../vito-laravel-rust-plugin/{Plugin.php,LaravelRust.php,deployment-scripts} app/Vito/Plugins/Stanleykinkelaar/VitoLaravelRustPlugin/
cp ../vito-laravel-rust-plugin/tests/LaravelRustTest.php tests/Feature/
php vendor/bin/pest tests/Feature/LaravelRustTest.php
```

## License

MIT
