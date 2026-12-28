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

    public function testComposerMetadataMatchesTheModule(): void
    {
        $composer = json_decode(file_get_contents(__DIR__ . '/../../composer.json'), true);

        // the license of the sources and of LICENSE
        $this->assertSame('Apache-2.0', $composer['license']);
        // nothing in the module reads or writes archives
        $this->assertArrayNotHasKey('ext-zip', $composer['require']);
    }

    /**
     * Called directly, a controller file must end quietly instead of failing on a missing class.
     */
    public function testControllersEndWhenCalledDirectly(): void
    {
        $controllers = array_filter(
            glob(__DIR__ . '/../../controllers/*/*.php'),
            static fn (string $file): bool => basename($file) !== 'index.php'
        );
        $this->assertNotEmpty($controllers);

        foreach ($controllers as $controller) {
            $this->assertMatchesRegularExpression(
                "/if \\(!defined\\('_PS_VERSION_'\\)\\) \\{\\s*exit;\\s*\\}/",
                file_get_contents($controller),
                basename($controller)
            );
        }
    }

    public function testGermanConfirmationSpellsRevocationCorrectly(): void
    {
        foreach (glob(__DIR__ . '/../../mails/de/*.{html,txt}', GLOB_BRACE) as $template) {
            $this->assertStringNotContainsString('Wideruf', file_get_contents($template), basename($template));
        }
    }
}
