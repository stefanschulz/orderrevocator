<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class MailTemplateTest extends TestCase
{
    public function testEnglishMerchantMailLabelsTheAddressInEnglish(): void
    {
        foreach (['html', 'txt'] as $type) {
            $template = file_get_contents(__DIR__ . '/../../mails/en/revocation_admin.' . $type);

            $this->assertStringContainsString('Email address:', $template, $type);
            $this->assertStringNotContainsString('E-Mail-Address', $template, $type);
        }
    }
}
