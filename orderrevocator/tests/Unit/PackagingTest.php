<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

class PackagingTest extends TestCase
{
    /**
     * The build replaces vendor/ with one without dev packages. A Phing in there
     * would disappear while it runs, and no package would be created.
     */
    public function testPhingIsNotADependencyOfTheModule(): void
    {
        foreach (['composer.json', 'composer.lock'] as $file) {
            $this->assertStringNotContainsString('phing/phing', file_get_contents(__DIR__ . '/../../' . $file), $file);
        }
    }
}
