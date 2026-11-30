<?php

namespace WebBlocks\Cms\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AdminUiPrimitiveStructureTest extends TestCase
{
    #[Test]
    public function table_content_is_contained_by_card_bodies(): void
    {
        $root = dirname(__DIR__, 2);

        foreach ([
            'resources/views/admin/embedded-applications/index.blade.php',
            'resources/views/admin/system/health.blade.php',
        ] as $relativePath) {
            $view = file_get_contents($root.'/'.$relativePath);

            $this->assertMatchesRegularExpression(
                '/wb-card-body[\s\S]*wb-table-wrap[\s\S]*wb-table/',
                $view,
                $relativePath,
            );
        }
    }

    #[Test]
    public function metadata_tables_use_the_key_value_column_proportions(): void
    {
        $root = dirname(__DIR__, 2);

        foreach ([
            'resources/views/admin/contact-messages/show.blade.php',
            'resources/views/admin/pages/partials/details-modal.blade.php',
            'resources/views/admin/system/health.blade.php',
            'resources/views/admin/system/plugins/show.blade.php',
            'resources/views/admin/system/settings.blade.php',
        ] as $relativePath) {
            $view = file_get_contents($root.'/'.$relativePath);

            $this->assertStringContainsString('wb-table-key', $view, $relativePath);
        }
    }

    #[Test]
    public function disclosure_panels_delegate_indicators_to_webblocks_ui(): void
    {
        $root = dirname(__DIR__, 2);

        foreach ([
            'resources/views/admin/locales/form.blade.php',
            'resources/views/admin/page-layout-slots/_form.blade.php',
            'resources/views/admin/system/plugins/show.blade.php',
            'resources/views/pages/partials/blocks/fallback.blade.php',
        ] as $relativePath) {
            $view = file_get_contents($root.'/'.$relativePath);

            preg_match_all('/<details\b[^>]*wb-(?:collapse-panel|accordion-item)[^>]*>([\s\S]*?)<\/details>/', $view, $accordions);
            $this->assertNotEmpty($accordions[1], $relativePath);

            foreach ($accordions[1] as $accordion) {
                $component = str_contains($accordion, 'wb-accordion-trigger') ? 'accordion' : 'collapse';
                $this->assertMatchesRegularExpression(
                    '/<summary\b[^>]*wb-'.$component.'-trigger[^>]*>[\s\S]*?<\/summary>/',
                    $accordion,
                    $relativePath,
                );
                $this->assertStringNotContainsString('wb-icon-chevron-down', $accordion);
                $this->assertStringContainsString('wb-'.$component.'-body', $accordion);
            }
        }
    }

    #[Test]
    public function plugin_detail_uses_table_based_sections_and_page_header_actions(): void
    {
        $view = file_get_contents(dirname(__DIR__, 2).'/resources/views/admin/system/plugins/show.blade.php');

        $this->assertStringContainsString("'actions' => \$pageActions", $view);
        $this->assertStringContainsString("\$plugin['can_setup'] && \$plugin['migrations_pending']", $view);
        $this->assertStringContainsString("@disabled(\$plugin['enabled'])", $view);
        $this->assertStringNotContainsString('<div class="wb-grid wb-grid-2">', $view);
        $this->assertStringContainsString('wb-accordion wb-accordion-flush', $view);
        $this->assertGreaterThanOrEqual(3, substr_count($view, '<table class="wb-table wb-table-break"'));
    }
}
