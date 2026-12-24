#!/usr/bin/env bash

set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

composer --working-dir="${ROOT_DIR}" check:security
PHP_BIN="${PHP_BIN:-php}"
CHANNEL=stable
if [ "${1:-}" = "--test" ]; then
  CHANNEL=test
  umask 077
  shift
fi
if [ "$#" -ne 0 ]; then
  printf '[webblocks-release-prepare] Usage: composer release:prepare [-- --test]\n' >&2
  exit 1
fi
VERSION="$("${PHP_BIN}" -r '$source = file_get_contents($argv[1]); if (! preg_match("/VERSION = '\''([^'\'']+)'\''/", $source, $matches)) { fwrite(STDERR, "Unable to read WebBlocks CMS version.\n"); exit(1); } echo $matches[1];' "${ROOT_DIR}/src/Support/WebBlocks.php")"
HEAD_VERSION="$(git -C "${ROOT_DIR}" show HEAD:src/Support/WebBlocks.php | "${PHP_BIN}" -r '$source = stream_get_contents(STDIN); if (! preg_match("/VERSION = '\''([^'\'']+)'\''/", $source, $matches)) { fwrite(STDERR, "Unable to read committed WebBlocks CMS version.\n"); exit(1); } echo $matches[1];')"
DEFAULT_RELEASE_ROOT="${ROOT_DIR}/storage/app/webblocks-cms-release/${VERSION}"
if [ "${CHANNEL}" = test ]; then
  DEFAULT_RELEASE_ROOT="${ROOT_DIR}/storage/app/private/webblocks-cms-release/${VERSION}"
fi
RELEASE_ROOT="${WEBBLOCKS_CMS_RELEASE_ARTIFACT_DIR:-${DEFAULT_RELEASE_ROOT}}"
ARCHIVE_PATH="${RELEASE_ROOT}/webblocks-cms-${VERSION}.zip"
PAYLOAD_PATH="${RELEASE_ROOT}/webblocks-cms-${VERSION}-update-server-payload.json"
CHANGELOG_PATH="${ROOT_DIR}/CHANGELOG.md"

mkdir -p "${RELEASE_ROOT}"
if [ "${CHANNEL}" = test ] && { [ -e "${ARCHIVE_PATH}" ] || [ -e "${PAYLOAD_PATH}" ]; }; then
  printf '[webblocks-release-prepare] The private candidate already exists. Retain its original ZIP for retries and promotion.\n' >&2
  exit 1
fi
rm -f "${ARCHIVE_PATH}" "${ARCHIVE_PATH}.sha256" "${PAYLOAD_PATH}"

cd "${ROOT_DIR}"

# Refuse a release whose authoring contract has not been reviewed against its
# runtime sources. This runs before network checks, tags or archive creation.
"${PHP_BIN}" "${ROOT_DIR}/tests/Support/check-inventory.php"
"${PHP_BIN}" "${ROOT_DIR}/scripts/check-language-pack.php"
DOCS_ROOT="${WEBBLOCKS_CMS_DOCS_ROOT:-${ROOT_DIR}/../webblocks-cms-docs}"
if [ ! -f "${DOCS_ROOT}/tools/inventory-snapshot.php" ]; then
  printf '[webblocks-release-prepare] A checked documentation snapshot is required. Set WEBBLOCKS_CMS_DOCS_ROOT to the documentation checkout.\n' >&2
  exit 1
fi
"${PHP_BIN}" "${DOCS_ROOT}/tools/inventory-snapshot.php" --check --product-root="${ROOT_DIR}"

if [ "${VERSION}" != "${HEAD_VERSION}" ]; then
  printf '[webblocks-release-prepare] Working tree version %s does not match committed HEAD version %s.\n' "${VERSION}" "${HEAD_VERSION}" >&2
  exit 1
fi

if ! git diff --quiet || ! git diff --cached --quiet; then
  printf '[webblocks-release-prepare] Canonical package source has uncommitted changes.\n' >&2
  printf '[webblocks-release-prepare] Commit package changes before preparing a release artifact.\n' >&2
  exit 1
fi

# Tagging is a step in the release flow that nothing used to enforce, so it was
# the step that got skipped: 19 published versions between 1.37.1 and 1.48.3 had
# no tag at all, and six more carry one pointing at some other commit. Publishing
# does not need the tag — that is exactly why remembering it was the only thing
# holding it in place. The artifact is built from HEAD, so requiring a matching
# tag here costs nothing when the flow is followed and stops the release when it
# is not.
TAG_NAME="v${VERSION}"

if [ "${CHANNEL}" = stable ]; then
  if ! git rev-parse -q --verify "refs/tags/${TAG_NAME}" >/dev/null; then
    printf '[webblocks-release-prepare] No %s tag for this release.\n' "${TAG_NAME}" >&2
    printf '[webblocks-release-prepare] Tag it before building the artifact:\n' >&2
    printf '[webblocks-release-prepare]   git tag -a %s -m "webblocks-cms %s"\n' "${TAG_NAME}" "${VERSION}" >&2
    exit 1
  fi

  if [ "$(git cat-file -t "refs/tags/${TAG_NAME}")" != "tag" ]; then
    printf '[webblocks-release-prepare] %s is a lightweight tag; the release flow uses annotated tags.\n' "${TAG_NAME}" >&2
    printf '[webblocks-release-prepare]   git tag -f -a %s -m "webblocks-cms %s"\n' "${TAG_NAME}" "${VERSION}" >&2
    exit 1
  fi

  # A published version's source reference is immutable, so moving a tag a remote
  # already carries is not a fix — Packagist rejects the update and every consumer
  # that resolved the old reference disagrees with the new one. It happened to
  # v1.58.1: a correction landed after tagging, and moving the tag was the only
  # route the two checks above left open. Bumping the version is the route.
  # Unreachable remotes are not fatal here, for the same reason the icon manifest
  # check tolerates them: a release must not hinge on the network being up.
  TAG_COMMIT="$(git -C "${ROOT_DIR}" rev-list -1 "${TAG_NAME}")"

  for REMOTE in $(git -C "${ROOT_DIR}" remote); do
    if ! REMOTE_TAG="$(git -C "${ROOT_DIR}" ls-remote "${REMOTE}" "refs/tags/${TAG_NAME}^{}" "refs/tags/${TAG_NAME}" 2>/dev/null)"; then
      printf '[webblocks-release-prepare] Could not reach %s to compare %s; moved-tag check skipped for that remote.\n' "${REMOTE}" "${TAG_NAME}" >&2

      continue
    fi

    # An annotated tag answers twice: the tag object, then the commit it peels to.
    # The peeled line is the one to compare, and the bare line is the fallback for
    # a lightweight tag on the remote.
    REMOTE_COMMIT="$(printf '%s\n' "${REMOTE_TAG}" | awk -v peeled="refs/tags/${TAG_NAME}^{}" '$2 == peeled { print $1 }')"

    if [ -z "${REMOTE_COMMIT}" ]; then
      REMOTE_COMMIT="$(printf '%s\n' "${REMOTE_TAG}" | awk -v bare="refs/tags/${TAG_NAME}" '$2 == bare { print $1 }')"
    fi

    if [ -n "${REMOTE_COMMIT}" ] && [ "${REMOTE_COMMIT}" != "${TAG_COMMIT}" ]; then
      printf '[webblocks-release-prepare] %s already exists on %s at a different commit.\n' "${TAG_NAME}" "${REMOTE}" >&2
      printf '[webblocks-release-prepare]   published: %s\n' "${REMOTE_COMMIT}" >&2
      printf '[webblocks-release-prepare]   local:     %s\n' "${TAG_COMMIT}" >&2
      printf '[webblocks-release-prepare] A released version cannot change its contents. Bump the version and tag the fix as a new release.\n' >&2
      exit 1
    fi
  done
fi

# The icon catalog ships with the package; a release that carries a manifest
# for some other UI version would install a catalog that does not match the CSS
# the browser loads. Missing is a hard error. Stale is a hard error. Unreachable
# is not: a transient network failure should not block a release.
UI_VERSION="$("${PHP_BIN}" -r '$source = file_get_contents($argv[1]); if (! preg_match("/UI_VERSION = '"'"'([^'"'"']+)'"'"'/", $source, $matches)) { fwrite(STDERR, "Unable to read the pinned UI version.\n"); exit(1); } echo $matches[1];' "${ROOT_DIR}/src/Support/WebBlocks.php")"
ICON_MANIFEST_PATH="${ROOT_DIR}/database/content/icons/webblocks-ui-${UI_VERSION}.json"

"${PHP_BIN}" "${ROOT_DIR}/scripts/release/verify-ui.php"

if [ ! -f "${ICON_MANIFEST_PATH}" ]; then
  printf '[webblocks-release-prepare] No bundled icon manifest for %s.\n' "${UI_VERSION}" >&2
  printf '[webblocks-release-prepare] Run "composer ui:vendor" and commit the result.\n' >&2
  exit 1
fi

ICON_MANIFEST_TEMP="$(mktemp)"

if curl -fsS --max-time 60 "https://cdn.jsdelivr.net/gh/fklavyenet/webblocks-ui@${UI_VERSION}/packages/webblocks/dist/webblocks-icons.json" -o "${ICON_MANIFEST_TEMP}"; then
  if ! cmp -s "${ICON_MANIFEST_TEMP}" "${ICON_MANIFEST_PATH}"; then
    rm -f "${ICON_MANIFEST_TEMP}"
    printf '[webblocks-release-prepare] Bundled icon manifest differs from the one published for %s.\n' "${UI_VERSION}" >&2
    printf '[webblocks-release-prepare] Run "composer ui:vendor" and commit the result.\n' >&2
    exit 1
  fi

  printf '[webblocks-release-prepare] Bundled icon manifest matches %s.\n' "${UI_VERSION}"
else
  printf '[webblocks-release-prepare] Could not reach the icon manifest for %s; shipping the bundled copy unverified.\n' "${UI_VERSION}" >&2
fi

rm -f "${ICON_MANIFEST_TEMP}"

HEAD_COMMIT="$(git rev-parse HEAD)"
if [ "${CHANNEL}" = stable ]; then
  TAG_COMMIT="$(git rev-list -n1 "refs/tags/${TAG_NAME}")"

  if [ "${TAG_COMMIT}" != "${HEAD_COMMIT}" ]; then
    printf '[webblocks-release-prepare] %s points at %s, but the artifact is built from HEAD at %s.\n' "${TAG_NAME}" "${TAG_COMMIT}" "${HEAD_COMMIT}" >&2
    printf '[webblocks-release-prepare] Move the tag to the commit being released, or release the commit it names.\n' >&2
    exit 1
  fi
fi

ARTIFACT_FORMAT="${WEBBLOCKS_CMS_ARTIFACT_FORMAT:-source}"
if [ "${ARTIFACT_FORMAT}" = source ] && [ -f "${ROOT_DIR}/src/Support/System/Updates/DependencySecurityAudit.php" ]; then
  # A new resolver cannot install itself through a framework-only old resolver.
  # The existing Publisher chain protocol routes old installations through the
  # separately tested/published Composer bridge before this source-format build.
  DEPENDENCY_BRIDGE="${WEBBLOCKS_UPDATE_DEPENDENCY_BRIDGE_VERSION:-}"
  "${PHP_BIN}" -r '
    [$script, $bridge, $version, $requested] = $argv;
    if (! preg_match("/^[0-9]+\\.[0-9]+\\.[0-9]+$/D", $bridge) || version_compare($bridge, $version, ">=")) {
      fwrite(STDERR, "A previously published dependency bridge version below this release is required. Set WEBBLOCKS_UPDATE_DEPENDENCY_BRIDGE_VERSION.\n");
      exit(1);
    }
    if ($requested !== "" && version_compare($requested, $bridge, "<")) {
      fwrite(STDERR, "Minimum update client cannot be below the dependency bridge.\n");
      exit(1);
    }
  ' "${DEPENDENCY_BRIDGE}" "${VERSION}" "${WEBBLOCKS_UPDATE_MINIMUM_CLIENT_VERSION:-}"
  export WEBBLOCKS_UPDATE_MINIMUM_CLIENT_VERSION="${WEBBLOCKS_UPDATE_MINIMUM_CLIENT_VERSION:-${DEPENDENCY_BRIDGE}}"
fi
bash "${ROOT_DIR}/scripts/release/build-package.sh" "${ARCHIVE_PATH}" HEAD "${ARTIFACT_FORMAT}"

CHECKSUM="$(shasum -a 256 "${ARCHIVE_PATH}" | cut -d' ' -f1)"
printf '%s\n' "${CHECKSUM}" > "${ARCHIVE_PATH}.sha256"

"${PHP_BIN}" -r '
function releaseNoteItemsForVersion(string $changelogPath, string $version): array
{
  if (! is_file($changelogPath)) {
    fwrite(STDERR, "[webblocks-release-prepare] CHANGELOG.md was not found.\n");
    exit(1);
  }

  $changelog = (string) file_get_contents($changelogPath);
  $pattern = "/^##\s+".preg_quote($version, "/")."\s*$(.*?)(?=^##\s+|\z)/ms";

  if (preg_match($pattern, $changelog, $matches) !== 1) {
    fwrite(STDERR, "[webblocks-release-prepare] CHANGELOG.md does not contain a release section for ".$version.".\n");
    exit(1);
  }

  $items = [];

  foreach (preg_split("/\r\n|\r|\n/", trim($matches[1])) ?: [] as $line) {
    if (preg_match("/^\s*-\s+(.+)$/", $line, $lineMatches) !== 1) {
      continue;
    }

    $item = trim($lineMatches[1]);

    if (preg_match("/^Bumped CMS to `?".preg_quote($version, "/")."`?\.$/", $item) === 1) {
      continue;
    }

    $item = (string) preg_replace("/`([^`]+)`/", "$1", $item);
    $item = (string) preg_replace("/\[(.*?)\]\((.*?)\)/", "$1", $item);
    $item = trim($item);

    if ($item !== "") {
      $items[] = $item;
    }
  }

  if ($items === []) {
    fwrite(STDERR, "[webblocks-release-prepare] CHANGELOG.md release section for ".$version." does not contain operator-facing notes.\n");
    exit(1);
  }

  return array_values(array_unique($items));
}

$version = $argv[1];
$archivePath = $argv[2];
$payloadPath = $argv[3];
$changelogPath = $argv[4];
$checksum = trim(file_get_contents($archivePath.".sha256"));
$minimumUpdater = require $argv[5];
$channel = $argv[6];
$sourceReference = $channel === "test" ? $argv[7] : "v".$version;
$minimumClientVersion = $minimumUpdater($version, getenv("WEBBLOCKS_UPDATE_MINIMUM_CLIENT_VERSION") ?: null);
$notes = releaseNoteItemsForVersion($changelogPath, $version);
// The first note is the headline (rendered as the summary/trigger); the rest
// are the supporting highlights. Splitting here keeps the summary out of the
// highlights list so a single-note release never repeats itself.
$summary = $notes[0] ?? "";
$highlights = array_slice($notes, 1);

$payload = [
  "product" => "webblocks-cms",
  "channel" => $channel,
  "version" => $version,
  "minimum_client_version" => $minimumClientVersion,
  "source_reference" => $sourceReference,
  "artifact_filename" => basename($archivePath),
  "artifact_path" => $archivePath,
  "checksum_sha256" => $checksum,
  "release_notes" => "WebBlocks CMS ".$version.PHP_EOL.PHP_EOL."- ".implode(PHP_EOL."- ", $notes),
  "details" => [
    "title" => "WebBlocks CMS ".$version,
    "summary" => $summary,
    "highlights" => $highlights,
    "compatibility_notes" => [],
    "operator_notes" => [],
    "technical_notes" => [
      "Source reference: ".$sourceReference,
      "Artifact checksum: ".$checksum,
      "Minimum update client version: ".$minimumClientVersion,
      "Artifact format: ".(getenv("WEBBLOCKS_CMS_ARTIFACT_FORMAT") ?: "source"),
    ],
  ],
];
file_put_contents($payloadPath, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL);
' "${VERSION}" "${ARCHIVE_PATH}" "${PAYLOAD_PATH}" "${CHANGELOG_PATH}" "${ROOT_DIR}/scripts/release/minimum-updater.php" "${CHANNEL}" "${HEAD_COMMIT}"

printf '[webblocks-release-prepare] Retained artifact root: %s\n' "${RELEASE_ROOT}"
printf '[webblocks-release-prepare] Artifact: %s\n' "${ARCHIVE_PATH}"
printf '[webblocks-release-prepare] Payload: %s\n' "${PAYLOAD_PATH}"
if [ "${CHANNEL}" = test ]; then
  printf '[webblocks-release-prepare] Publish with: composer release:publish-update -- --channel=test\n'
else
  printf '[webblocks-release-prepare] Publish with: composer release:publish-update\n'
fi
