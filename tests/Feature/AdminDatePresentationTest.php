<?php

namespace WebBlocks\Cms\Tests\Feature;

use Carbon\Carbon;
use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Models\CmsApiToken;
use WebBlocks\Cms\Models\CmsApiTokenActivityLog;
use WebBlocks\Cms\Support\Admin\AdminDate;
use WebBlocks\Cms\Tests\TestCase;

class AdminDatePresentationTest extends TestCase
{
  #[Test]
  public function panel_dates_preserve_the_instant_offset_and_source_object_across_daylight_saving(): void
  {
    config(['app.timezone' => 'Europe/Berlin']);
    foreach ([['2026-01-15 12:34:56', '13:34:56', '+01:00'], ['2026-07-15 12:34:56', '14:34:56', '+02:00']] as [$input, $clock, $offset]) {
      $source = Carbon::parse($input, 'UTC');
      $before = $source->toIso8601String();
      $html = view('webblocks-cms::admin.partials.date-time', ['dateValue' => $source, 'dateSeconds' => true])->render();
      $this->assertStringContainsString('datetime="'.substr($input, 0, 10).'T'.$clock.$offset.'"', $html);
      $this->assertStringContainsString('<bdi dir="ltr">'.substr($input, 0, 10).' '.$clock.'</bdi>', $html);
      $this->assertSame($before, $source->toIso8601String());
      $this->assertSame($source->timestamp, AdminDate::value($source)->timestamp);
    }
    $date = AdminDate::value('2026-01-15 12:34:56', 'UTC');
    $this->assertSame('2026-01-15 13:34', AdminDate::label($date));
    $this->assertSame($date->timestamp, AdminDate::value($date->timestamp)->timestamp);
  }

  #[Test]
  public function missing_dates_are_translated_states_without_fabricated_time_elements(): void
  {
    app()->setLocale('tr');
    foreach (['not_recorded' => 'Kaydedilmemiş', 'never' => 'Hiçbir zaman', 'not_applicable' => 'Uygulanamaz', 'not_finished' => 'Tamamlanmadı', 'not_started' => 'Başlamadı'] as $state => $expected) {
      $html = view('webblocks-cms::admin.partials.date-time', ['dateValue' => null, 'dateMissing' => $state])->render();
      $this->assertStringContainsString($expected, $html);
      $this->assertStringNotContainsString('<time', $html);
    }
    $this->assertNull(AdminDate::value(''));
    $this->assertSame('Kaydedilmemiş', (new CmsApiToken)->createdAtLabel());
    $this->assertSame('Hiçbir zaman', (new CmsApiToken)->lastUsedAtLabel());
    $this->assertSame('Kaydedilmemiş', (new CmsApiTokenActivityLog)->occurredAtLabel());
  }

  #[Test]
  public function bundled_headings_match_the_shared_catalog_even_after_coverage_overrides(): void
  {
    foreach (['en', 'tr', 'de', 'fr', 'es', 'it'] as $locale) {
      $labels = require dirname(__DIR__, 2).'/resources/lang/'.$locale.'/dates.php';
      foreach (['pages.created_at' => 'created', 'pages.last_edited' => 'updated', 'media_index.updated' => 'updated', 'media_index.updated_at' => 'updated', 'page_revisions.saved_at' => 'saved', 'sites.columns.created_at' => 'created', 'shared_slots.updated_at' => 'updated', 'site_transfers.created_at' => 'created'] as $key => $date) {
        $this->assertSame($labels[$date], trans('webblocks-cms::admin.'.$key, [], $locale), $locale.' '.$key);
      }
      foreach (['pages', 'media'] as $listing) {
        $this->assertSame($labels['created'], trans('webblocks-cms::listing_views.'.$listing.'.created', [], $locale));
        $this->assertSame($labels['updated'], trans('webblocks-cms::listing_views.'.$listing.'.updated', [], $locale));
      }
      $this->assertSame($labels['installed'], trans('webblocks-cms::themes.installed_at', [], $locale));
    }
  }
}
