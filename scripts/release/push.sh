#!/usr/bin/env bash

set -Eeuo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
PHP_BIN="${PHP_BIN:-php}"
PRIMARY_REMOTE="${WEBBLOCKS_RELEASE_PRIMARY_REMOTE:-origin}"
BACKUP_REMOTE="${WEBBLOCKS_RELEASE_BACKUP_REMOTE:-backup}"
VERSION="$("${PHP_BIN}" -r '$source = file_get_contents($argv[1]); if (! preg_match("/VERSION = '\''([^'\'']+)'\''/", $source, $matches)) { fwrite(STDERR, "Unable to read WebBlocks CMS version.\n"); exit(1); } echo $matches[1];' "${ROOT_DIR}/src/Support/WebBlocks.php")"
TAG_NAME="v${VERSION}"

# A pre-push full suite can outlive the remote's idle connection limit.
# Preserve explicitly configured SSH transports; keep the default session alive.
if [ -z "${GIT_SSH_COMMAND:-}" ] && [ -z "${GIT_SSH:-}" ]; then
  export GIT_SSH_COMMAND='ssh -o ServerAliveInterval=15 -o ServerAliveCountMax=4'
fi

cd "${ROOT_DIR}"

BRANCH="$(git symbolic-ref --quiet --short HEAD || true)"

if [ "${BRANCH}" != main ]; then
  printf '[webblocks-release-push] Integrate the release into local main before pushing.\n' >&2
  exit 1
fi

if ! git diff --quiet || ! git diff --cached --quiet; then
  printf '[webblocks-release-push] Commit release changes before pushing.\n' >&2
  exit 1
fi

if ! git rev-parse -q --verify "refs/tags/${TAG_NAME}" >/dev/null; then
  printf '[webblocks-release-push] Missing local tag %s.\n' "${TAG_NAME}" >&2
  exit 1
fi

if [ "$(git cat-file -t "refs/tags/${TAG_NAME}")" != tag ]; then
  printf '[webblocks-release-push] %s must be an annotated tag.\n' "${TAG_NAME}" >&2
  exit 1
fi

HEAD_COMMIT="$(git rev-parse HEAD)"
TAG_COMMIT="$(git rev-list -n1 "refs/tags/${TAG_NAME}")"
TAG_OBJECT="$(git rev-parse "refs/tags/${TAG_NAME}")"

if [ "${TAG_COMMIT}" != "${HEAD_COMMIT}" ]; then
  printf '[webblocks-release-push] %s does not point at HEAD.\n' "${TAG_NAME}" >&2
  exit 1
fi

read_remote() {
  local remote="$1"
  local output

  if ! output="$(git ls-remote "${remote}" refs/heads/main "refs/tags/${TAG_NAME}" "refs/tags/${TAG_NAME}^{}")"; then
    printf '[webblocks-release-push] Cannot verify release refs on %s.\n' "${remote}" >&2
    return 1
  fi
  REMOTE_MAIN="$(printf '%s\n' "${output}" | awk '$2 == "refs/heads/main" { print $1 }')"
  REMOTE_TAG="$(printf '%s\n' "${output}" | awk -v ref="refs/tags/${TAG_NAME}" '$2 == ref { print $1 }')"
  REMOTE_TAG_COMMIT="$(printf '%s\n' "${output}" | awk -v ref="refs/tags/${TAG_NAME}^{}" '$2 == ref { print $1 }')"
}

remote_matches() {
  [ "${REMOTE_MAIN}" = "${HEAD_COMMIT}" ] &&
    [ "${REMOTE_TAG}" = "${TAG_OBJECT}" ] &&
    [ "${REMOTE_TAG_COMMIT}" = "${HEAD_COMMIT}" ]
}

verify_local_release() {
  if [ "$(git rev-parse HEAD)" != "${HEAD_COMMIT}" ] ||
    [ "$(git rev-parse refs/heads/main)" != "${HEAD_COMMIT}" ] ||
    [ "$(git rev-parse "refs/tags/${TAG_NAME}")" != "${TAG_OBJECT}" ] ||
    ! git diff --quiet || ! git diff --cached --quiet; then
    printf '[webblocks-release-push] Local release changed during verification; stopping.\n' >&2
    return 1
  fi
}

# Fetch before the verification boundary; remote changes must be integrated and
# tested locally, never overwritten by a release push.
git fetch --no-tags "${PRIMARY_REMOTE}" refs/heads/main
if ! git merge-base --is-ancestor FETCH_HEAD "${HEAD_COMMIT}"; then
  printf '[webblocks-release-push] Integrate freshly fetched remote main locally before releasing.\n' >&2
  exit 1
fi

read_remote "${PRIMARY_REMOTE}"
if ! remote_matches; then
  if [ -n "${REMOTE_TAG}" ] && [ "${REMOTE_TAG}" != "${TAG_OBJECT}" ]; then
    printf '[webblocks-release-push] %s already exists on %s with a different tag object.\n' "${TAG_NAME}" "${PRIMARY_REMOTE}" >&2
    exit 1
  fi
  # One fresh primary push is the full-test boundary. Keep its normal hook.
  verify_local_release
  git -c push.followTags=false push "${PRIMARY_REMOTE}" \
    refs/heads/main:refs/heads/main \
    "refs/tags/${TAG_NAME}:refs/tags/${TAG_NAME}"
  read_remote "${PRIMARY_REMOTE}"
fi
if ! remote_matches; then
  printf '[webblocks-release-push] Primary refs do not match; backup was not attempted.\n' >&2
  exit 1
fi
printf '[webblocks-release-push] Verified primary main and annotated tag at %s.\n' "${HEAD_COMMIT}"

# This also resumes a failed mirror after the primary push already succeeded.
# No primary push means no duplicate hook invocation for already-current refs.
verify_local_release
read_remote "${BACKUP_REMOTE}"
if ! remote_matches; then
  git -c push.followTags=false push --no-verify "${BACKUP_REMOTE}" \
    refs/heads/main:refs/heads/main \
    "refs/tags/${TAG_NAME}:refs/tags/${TAG_NAME}"
fi

# Check both remotes again, including the annotated tag object itself. No force
# updates or automatic tag following are used at either destination.
for remote in "${PRIMARY_REMOTE}" "${BACKUP_REMOTE}"; do
  read_remote "${remote}"
  if ! remote_matches; then
    printf '[webblocks-release-push] %s does not match the release refs.\n' "${remote}" >&2
    exit 1
  fi
done

printf '[webblocks-release-push] %s and %s match main and %s at %s.\n' \
  "${PRIMARY_REMOTE}" "${BACKUP_REMOTE}" "${TAG_NAME}" "${HEAD_COMMIT}"
