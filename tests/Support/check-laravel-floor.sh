#!/usr/bin/env bash

set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
LARAVEL_FLOOR="${LARAVEL_FLOOR:-13.46.*}"
TEMP_DIR="$(mktemp -d)"

cleanup() {
  rm -rf "${TEMP_DIR}"
}

trap cleanup EXIT

composer init --working-dir="${TEMP_DIR}" --name=webblocks/laravel-floor-probe --type=project --require='php:^8.3' --no-interaction
composer config --working-dir="${TEMP_DIR}" --json repositories.webblocks "{\"type\":\"path\",\"url\":\"${ROOT_DIR}\",\"options\":{\"symlink\":false}}"

# Validate the supported patched floor with normal Composer security checks.
COMPOSER_MIRROR_PATH_REPOS=1 composer require --working-dir="${TEMP_DIR}" "laravel/framework:${LARAVEL_FLOOR}" 'fklavyenet/webblocks-cms:@dev' --no-interaction --prefer-dist --no-progress -W
composer show --working-dir="${TEMP_DIR}" laravel/framework --locked
