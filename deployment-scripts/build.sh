set -eo pipefail

if [ -f package-lock.json ] || [ -f npm-shrinkwrap.json ]; then
  npm ci
else
  npm install
fi
npm run build --if-present

locked=
if [ -f Cargo.lock ]; then
  locked=--locked
fi

# Laravel Rust's .cargo/config.toml keeps intermediate build files in a shared
# directory under CARGO_HOME, so later releases only recompile what changed.
binary=$(cargo build --release $locked --message-format=json-render-diagnostics \
  | sed -n 's/.*"executable":"\([^"]*\)".*/\1/p' | tail -n 1)

if [ -z "$binary" ]; then
  echo "cargo build did not produce an executable" >&2
  exit 1
fi

# Copy rather than move: cargo hard-links the executable to its shared build
# directory, and the next release's build must not touch this release's binary.
cp -- "$binary" artisan
rm -rf target
