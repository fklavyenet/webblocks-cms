<?php

namespace WebBlocks\Cms\Tests\Feature;

use PHPUnit\Framework\Attributes\Test;
use WebBlocks\Cms\Tests\TestCase;

/**
 * The shared `listing-filters` partial (Pages, Media, Comments, Navigation all
 * `@include` it) only ever supported a search box and dropdowns. A plugin
 * screen wanting a date filter had no matching field type to reuse, which is
 * exactly the kind of gap that pushes a plugin toward inventing its own
 * one-off filter UI instead of the CMS's own standard. `dates` closes it: the
 * same shape as `selects` (id/name/label/value, optional submitOnChange), one
 * new field type, fully optional so every existing caller renders unchanged.
 */
class ListingFiltersDatesTest extends TestCase
{
  #[Test]
  public function it_renders_a_date_input_for_each_entry(): void
  {
    $html = view('webblocks-cms::admin.partials.listing-filters', [
      'action' => '/webadmin/example',
      'dates' => [
        ['id' => 'example_date', 'name' => 'date', 'label' => 'Date', 'value' => '2026-08-03'],
      ],
    ])->render();

    $this->assertStringContainsString('class="wb-filter-bar wb-filter-bar--fields"', $html);
    $this->assertStringContainsString('id="example_date"', $html);
    $this->assertStringContainsString('name="date"', $html);
    $this->assertStringContainsString('type="date"', $html);
    $this->assertStringContainsString('value="2026-08-03"', $html);
  }

  #[Test]
  public function a_date_field_can_auto_submit_on_change(): void
  {
    $html = view('webblocks-cms::admin.partials.listing-filters', [
      'action' => '/webadmin/example',
      'dates' => [
        ['id' => 'example_date', 'name' => 'date', 'label' => 'Date', 'value' => '', 'submitOnChange' => true],
      ],
    ])->render();

    $this->assertStringContainsString('data-wb-submit-on-change', $html);
    $this->assertStringNotContainsString('onchange=', $html);
  }

  #[Test]
  public function omitting_dates_renders_exactly_as_before(): void
  {
    $html = view('webblocks-cms::admin.partials.listing-filters', [
      'action' => '/webadmin/example',
      'selects' => [
        ['id' => 'example_status', 'name' => 'status', 'label' => 'Status', 'selected' => '', 'options' => ['open' => 'Open']],
      ],
    ])->render();

    $this->assertStringNotContainsString('type="date"', $html);
    $this->assertStringContainsString('class="wb-filter-select"', $html);
  }

  #[Test]
  public function filter_and_reset_are_the_default_action_labels(): void
  {
    $html = view('webblocks-cms::admin.partials.listing-filters', [
      'action' => '/webadmin/example',
      'showReset' => true,
      'resetUrl' => '/webadmin/example',
    ])->render();

    $this->assertStringContainsString('>Filter</button>', $html);
    $this->assertStringContainsString('>Reset</a>', $html);
  }

  #[Test]
  public function selected_fields_compare_explicit_defaults_and_preserve_scope(): void
  {
    $html = view('webblocks-cms::admin.partials.listing-filters', [
      'action' => '/webadmin/example',
      'hidden' => ['site' => 7],
      'search' => ['id' => 'query', 'name' => 'search', 'label' => 'Search', 'value' => 'sample'],
      'extraSearches' => [['id' => 'extra', 'name' => 'extra', 'label' => 'Extra search', 'value' => '']],
      'selects' => [
        ['id' => 'status', 'name' => 'status', 'label' => 'Status', 'selected' => 'published', 'options' => ['published' => 'Published']],
        ['id' => 'sort', 'name' => 'sort', 'label' => 'Sort', 'selected' => 'created_at', 'default' => 'created_at', 'options' => ['title' => 'Title', 'created_at' => 'Created on']],
        ['id' => 'direction', 'name' => 'direction', 'label' => 'Direction', 'selected' => 'asc', 'default' => 'desc', 'options' => ['desc' => 'Descending', 'asc' => 'Ascending']],
        ['id' => 'context', 'name' => 'context', 'label' => 'Context', 'selected' => '7', 'placeholder' => null, 'options' => [3 => 'Other site', 7 => 'Current site']],
        ['id' => 'zero', 'name' => 'zero', 'label' => 'Zero default', 'selected' => '0', 'default' => 0, 'options' => [0 => 'Zero', 1 => 'One']],
        ['id' => 'zero-active', 'name' => 'zero_active', 'label' => 'Zero restriction', 'selected' => '0', 'default' => '', 'options' => [0 => 'Zero', 1 => 'One']],
        ['id' => 'false-default', 'name' => 'false_default', 'label' => 'False default', 'selected' => false, 'default' => false, 'options' => [0 => 'Zero']],
      ],
      'dates' => [['id' => 'date', 'name' => 'date', 'label' => 'Date', 'value' => '2026-12-16']],
      'showReset' => true,
      'resetUrl' => '/webadmin/example?site=7',
    ])->render();
    $dom = new \DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8" ?>'.$html);
    $xpath = new \DOMXPath($dom);
    foreach (['query' => true, 'extra' => false, 'status' => true, 'sort' => false, 'direction' => true, 'context' => false, 'zero' => false, 'zero-active' => true, 'false-default' => false, 'date' => true] as $id => $filtered) {
      $control = $xpath->query('//*[@id="'.$id.'"]')->item(0);
      $this->assertSame($filtered, str_contains($control->parentNode->getAttribute('class'), 'is-filtered'), $id);
      $this->assertTrue($control->hasAttribute('data-wb-filter-default'), $id);
    }
    $this->assertStringContainsString('name="site" value="7"', $html);
    $this->assertStringContainsString('href="/webadmin/example?site=7"', $html);
    if ($fixture = getenv('WEBBLOCKS_FILTER_FIELDS_FIXTURE')) {
      file_put_contents($fixture, '<!doctype html><html lang="en" data-mode="light"><body><main class="wb-container wb-py-6"><h1>Synthetic CMS filters</h1>'.str_replace('<form method=', '<form id="fixture-filters" method=', $html).'<button type="reset" form="fixture-filters">Reset form</button><button type="button" data-wb-mode-set="light">Light</button><button type="button" data-wb-mode-set="dark">Dark</button><button type="button" data-wb-mode-set="auto">Automatic</button></main></body></html>');
    }
  }
}
