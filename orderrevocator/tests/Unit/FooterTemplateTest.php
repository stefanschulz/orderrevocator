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

    /**
     * Classic drops the padding of footer columns on phones; the module has to
     * restore it for its own column, without touching other themes.
     */
    public function testFooterColumnKeepsItsDistanceToTheEdgeInClassic(): void
    {
        $template = file_get_contents(__DIR__ . '/../../views/templates/hook/footer_link.tpl');
        $css = file_get_contents(__DIR__ . '/../../views/css/orderrevocator.css');

        $this->assertStringContainsString('wrapper orderrevocator-footer', $template);
        $this->assertMatchesRegularExpression('/\.footer-container \.wrapper\.orderrevocator-footer \{\s*padding: 0 \.625rem !important;/', $css);
    }
}
