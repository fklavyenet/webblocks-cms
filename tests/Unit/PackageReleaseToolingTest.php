<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\TestCase;

class PackageReleaseToolingTest extends TestCase
{
  public function test_composer_exposes_package_only_release_commands(): void
  {
    $composer = json_decode((string) file_get_contents(__DIR__.'/../../composer.json'), true, 512, JSON_THROW_ON_ERROR);

    $this->assertSame(['Composer\\Config::disableProcessTimeout', '@php scripts/release/push.php'], $composer['scripts']['release:push'] ?? null);
    $this->assertSame('scripts/release/prepare.sh', $composer['scripts']['release:prepare'] ?? null);
    $this->assertSame('scripts/release/publish-update.sh', $composer['scripts']['release:publish-update'] ?? null);
  }

  public function test_release_push_runs_pre_push_gates_once_and_verifies_both_remotes(): void
  {
    $push = (string) file_get_contents(__DIR__.'/../../scripts/release/push.sh');

    $this->assertSame(1, substr_count($push, 'git -c push.followTags=false push "${PRIMARY_REMOTE}"'));
    $this->assertSame(1, substr_count($push, 'git -c push.followTags=false push --no-verify "${BACKUP_REMOTE}"'));
    $this->assertStringContainsString('refs/heads/main:refs/heads/main', $push);
    $this->assertStringContainsString('refs/tags/${TAG_NAME}:refs/tags/${TAG_NAME}', $push);
    $this->assertStringContainsString('for remote in "${PRIMARY_REMOTE}" "${BACKUP_REMOTE}"', $push);
    $this->assertStringContainsString('git ls-remote', $push);
  }

  public function test_release_scripts_use_canonical_root_and_testbench_without_legacy_paths(): void
  {
    $prepare = (string) file_get_contents(__DIR__.'/../../scripts/release/prepare.sh');
    $builder = (string) file_get_contents(__DIR__.'/../../scripts/release/build-package.sh');
    $publish = (string) file_get_contents(__DIR__.'/../../scripts/release/publish-update.sh');
    $surface = $prepare."\n".$builder."\n".$publish;

    $this->assertStringContainsString('HEAD:src/Support/WebBlocks.php', $prepare);
    $this->assertStringContainsString('scripts/release/build-package.sh', $prepare);
    $this->assertStringContainsString('minimum-updater.php', $prepare);
    $this->assertStringContainsString('git archive --format=tar --worktree-attributes "${TREE}"', $builder);
    $this->assertStringContainsString("-x 'CHANGELOG.md'", $builder);
    $this->assertStringNotContainsString('docs/LICENSE', $surface);
    $this->assertStringNotContainsString("-x 'LICENSE'", $builder);
    $this->assertStringContainsString('"LICENSE" => false', $builder);
    $this->assertStringContainsString('Release ZIP is missing required package file', $builder);
    $this->assertStringContainsString("-x '*/.*'", $builder);
    $this->assertStringContainsString('$hasHiddenSegment', $builder);
    $this->assertStringContainsString('Release ZIP path is outside the CMS package allowlist', $builder);
    $this->assertStringContainsString('vendor/bin/testbench webblocks:publish-update', $publish);
    $this->assertStringContainsString('${ROOT_DIR}/../publish.env', $publish);
    $this->assertStringNotContainsString('packages/webblocks-cms', $surface);
    $this->assertStringNotContainsString(' artisan ', $surface);
    $this->assertStringNotContainsString('legacy-harness', $surface);
  }

  public function test_bridge_is_reachable_from_old_updaters_and_later_releases_require_the_bridge(): void
  {
    $resolve = require __DIR__.'/../../scripts/release/minimum-updater.php';
    $this->assertSame('1.112.1', $resolve('1.112.2'));
    $this->assertSame('1.112.1', $resolve('1.112.3'));
    $this->assertSame('1.112.3', $resolve('1.112.4'));
    $this->assertSame('1.112.3', $resolve('1.113.0'));
    $this->assertSame('1.112.3', $resolve('1.153.3'));
    $this->assertSame('1.153.3', $resolve('1.153.4'));
    $this->assertSame('1.112.3', $resolve('1.153.5'));
    $this->assertSame('1.153.5', $resolve('1.153.6'));
    $this->expectException(\RuntimeException::class);
    $resolve('1.112.3', '1.98.7');
  }

  public function test_replacement_source_preparation_and_following_cutover_have_distinct_floors(): void
  {
    $resolve = require __DIR__.'/../../scripts/release/minimum-updater.php';
    $this->assertSame('1.169.4', $resolve('1.169.8'));
    $this->assertSame('1.169.6', $resolve('1.169.9'));
    $this->expectException(\RuntimeException::class);
    $resolve('1.169.8', '1.169.6');
  }

  public function test_framework_security_releases_cannot_skip_the_preparation_client(): void
  {
    $resolve = require __DIR__.'/../../scripts/release/minimum-updater.php';
    $this->expectException(\RuntimeException::class);
    $resolve('1.153.4', '1.112.3');
  }

  public function test_corrected_security_releases_require_the_metadata_preparation_client(): void
  {
    $resolve = require __DIR__.'/../../scripts/release/minimum-updater.php';
    $this->expectException(\RuntimeException::class);
    $resolve('1.153.6', '1.153.3');
  }

  /**
   * Tagging is a release-flow step that publishing does not technically need,
   * which is why it was the one that got skipped — 19 published versions
   * between 1.37.1 and 1.48.3 shipped with no tag at all. The artifact is built
   * from HEAD, so prepare is the natural place to require one.
   */
  public function test_prepare_refuses_to_build_an_artifact_for_an_untagged_release(): void
  {
    $prepare = (string) file_get_contents(__DIR__.'/../../scripts/release/prepare.sh');

    $this->assertStringContainsString('TAG_NAME="v${VERSION}"', $prepare);
    $this->assertStringContainsString('git rev-parse -q --verify "refs/tags/${TAG_NAME}"', $prepare);

    // An annotated tag carries the tagger and message the flow asks for; a
    // lightweight one is just a moveable pointer.
    $this->assertStringContainsString('git cat-file -t "refs/tags/${TAG_NAME}"', $prepare);

    // A tag naming some other commit is the failure mode six existing tags
    // already have, and it would ship an artifact the tag does not describe.
    $this->assertStringContainsString('TAG_COMMIT="$(git rev-list -n1 "refs/tags/${TAG_NAME}")"', $prepare);
    $this->assertStringContainsString('HEAD_COMMIT="$(git rev-parse HEAD)"', $prepare);
    $this->assertStringContainsString('if [ "${TAG_COMMIT}" != "${HEAD_COMMIT}" ]; then', $prepare);

    // The guard is worthless if it runs after the artifact is already built.
    $this->assertLessThan(
      (int) strpos($prepare, 'bash "${ROOT_DIR}/scripts/release/build-package.sh"'),
      (int) strpos($prepare, 'TAG_NAME="v${VERSION}"'),
      'The tag guard must run before the artifact is assembled.'
    );
  }

  public function test_release_refuses_to_ship_without_the_verified_local_ui_runtime(): void
  {
    $prepare = (string) file_get_contents(dirname(__DIR__, 2).'/scripts/release/prepare.sh');

    // Packagist installs from the tag, not from the built zip, so both the
    // runtime and its checksum manifest have to be committed.
    $this->assertStringContainsString('webblocks-ui-${UI_VERSION}.json', $prepare);
    $this->assertStringContainsString('scripts/release/verify-ui.php', $prepare);
    $this->assertStringContainsString('composer ui:vendor', $prepare);

    $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);

    $this->assertSame('scripts/release/vendor-ui.sh', $composer['scripts']['ui:vendor'] ?? null);
    $this->assertSame('php scripts/release/verify-ui.php', $composer['scripts']['ui:verify'] ?? null);
    $this->assertSame('scripts/release/vendor-ui.sh', $composer['scripts']['icons:vendor'] ?? null);
    $this->assertFileExists(dirname(__DIR__, 2).'/scripts/release/vendor-ui.sh');
    $this->assertFileExists(dirname(__DIR__, 2).'/scripts/release/verify-ui.php');
  }
}
