<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * The templates are never rendered in the tests, so check what can be checked
 * in their source: a toggle whose target does not exist never opens anything.
 */
class TemplateTargetTest extends TestCase
{
    public function testEveryToggleTargetsAnExistingId(): void
    {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(__DIR__ . '/../../views/templates', FilesystemIterator::SKIP_DOTS)
        );

        $checked = [];
        $missing = [];
        foreach ($files as $file) {
            if ($file->getExtension() !== 'tpl') {
                continue;
            }
            $checked[] = $file->getFilename();
            $template = file_get_contents($file->getPathname());

            preg_match_all('/\sid=["\']([^"\']+)["\']/', $template, $ids);
            preg_match_all('/\sdata-(?:bs-)?target=["\']([^"\']*)["\']/', $template, $targets);

            foreach ($targets[1] as $target) {
                if (substr($target, 0, 1) !== '#' || !in_array(substr($target, 1), $ids[1], true)) {
                    $missing[] = $file->getFilename() . ': ' . $target;
                }
            }
        }

        $this->assertContains('footer_link.tpl', $checked);
        $this->assertContains('form.tpl', $checked);
        $this->assertSame([], $missing);
    }
}
