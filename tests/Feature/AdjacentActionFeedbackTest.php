<?php

namespace WebBlocks\Cms\Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use WebBlocks\Cms\Models\Locale;
use WebBlocks\Cms\Models\Media;
use WebBlocks\Cms\Support\Translations\AdminLocaleResolver;
use WebBlocks\Cms\Tests\Support\MaintenanceTestUser;
use WebBlocks\Cms\Tests\TestCase;

class AdjacentActionFeedbackTest extends TestCase
{
  protected function defineDatabaseMigrations(): void
  {
    $this->loadMigrationsFrom(dirname(__DIR__, 2).'/database/migrations/fresh');
  }

  protected function defineEnvironment($app): void
  {
    parent::defineEnvironment($app);
    $app['config']->set('webblocks-cms.routes.admin', true);
  }

  public static function locales(): array
  {
    return array_combine(AdminLocaleResolver::SUPPORTED_LOCALES, array_map(fn ($locale) => [$locale], AdminLocaleResolver::SUPPORTED_LOCALES));
  }

  #[DataProvider('locales')]
  public function test_short_actions_render_one_adjacent_localized_result_per_control(string $locale): void
  {
    if (! class_exists(User::class)) {
      class_alias(MaintenanceTestUser::class, User::class);
    }
    $actor = $this->cmsActor((new User)->forceFill(['role' => 'super_admin', 'admin_locale' => $locale]));
    $this->actingAs($actor);
    Locale::create(['code' => 'en', 'name' => 'English', 'is_enabled' => true, 'is_default' => true]);
    config(['app.url' => 'https://example.test']);
    Storage::fake('public');
    $media = Media::create(['filename' => 'synthetic.txt', 'original_name' => 'synthetic.txt', 'title' => 'Synthetic file', 'kind' => 'document', 'disk' => 'public', 'path' => 'synthetic.txt', 'mime_type' => 'text/plain', 'size' => 12]);
    $this->withSession([
      'created_cms_api_token' => 'SYNTHETIC-NOT-A-CREDENTIAL',
      'created_cms_api_token_name' => 'Synthetic fixture',
      'created_personal_api_token' => 'SYNTHETIC-NOT-A-CREDENTIAL',
    ]);
    $fragments = [];
    foreach ([
      ['admin.system.api-tokens.index', 2, []],
      ['admin.profile.api-tokens.index', 3, []],
      ['admin.users.create', 2, []],
      ['admin.system.settings.edit', 1, []],
      ['admin.media.edit', 1, ['media' => $media, 'modal' => 'file-details']],
    ] as [$route, $expected, $parameters]) {
      $html = $this->get(route($route, $parameters))->assertOk()->getContent();
      $dom = new DOMDocument;
      @$dom->loadHTML('<?xml encoding="UTF-8">'.$html);
      $xpath = new DOMXPath($dom);
      $controls = $xpath->query('//*[@data-wb-copy or @data-wb-password-generate]');
      $this->assertSame($expected, $controls->length);
      foreach ($controls as $button) {
        $this->assertSame('adjacent', $button->getAttribute('data-wb-action-feedback'));
        $selector = $button->getAttribute('data-wb-copy-status') ?: $button->getAttribute('data-wb-password-status');
        $slot = $dom->getElementById(substr($selector, 1));
        $this->assertNotNull($slot);
        $this->assertSame('wb-action-result', $slot->getAttribute('class'));
        $this->assertSame('status', $slot->getAttribute('role'));
        $wrapper = $xpath->query('ancestor::*[contains(concat(" ", @class, " "), " wb-action-feedback ")][1]', $button)->item(0);
        $this->assertNotNull($wrapper);
        $this->assertSame(1, $xpath->query('.//*[@id="'.$slot->getAttribute('id').'"]', $wrapper)->length);
        $message = $button->getAttribute('data-wb-copy-success') ?: $button->getAttribute('data-wb-password-generated');
        $this->assertNotSame('', trim($message));
        $this->assertStringNotContainsString('webblocks-cms::', $message);
        $fragment = $button->hasAttribute('data-wb-password-generate') || $route === 'admin.users.create' ? $wrapper : $wrapper->parentNode;
        $fragments[$route.$fragment->getNodePath()] = $dom->saveHTML($fragment);
      }
    }
    if ($locale === 'en' && ($fixture = getenv('WEBBLOCKS_ADJACENT_FEEDBACK_FIXTURE'))) {
      file_put_contents($fixture, '<!doctype html><html lang="en" data-mode="light"><body class="wb-admin-dashboard-page"><main class="wb-container wb-py-6 wb-stack wb-stack-4"><h1>Synthetic CMS controls</h1>'.implode('', $fragments).'<label for="password_confirmation">Synthetic confirmation</label><input id="password_confirmation" type="password"></main></body></html>');
    }
  }
}
