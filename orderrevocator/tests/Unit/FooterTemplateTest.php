<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class FooterTemplateTest extends TestCase
{
    /**
     * The revocation button must be reachable without any interaction. A
     * collapsible footer column hid it in Hummingbird and on phones in Classic.
     */
    public function testFooterLinkIsNeverCollapsed(): void
    {
        $template = file_get_contents(__DIR__ . '/../../views/templates/hook/footer_link.tpl');

        $this->assertStringNotContainsString('collapse', $template);
        $this->assertStringContainsString('btn-orderrevocator', $template);
    }
}
