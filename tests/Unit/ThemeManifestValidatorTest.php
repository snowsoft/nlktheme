<?php

namespace Nlk\Theme\Tests\Unit;

use Nlk\Theme\Validation\ThemeManifestValidator;
use PHPUnit\Framework\TestCase;

class ThemeManifestValidatorTest extends TestCase
{
    public function test_valid_manifest_passes(): void
    {
        $res = ThemeManifestValidator::validate([
            'name' => 'tema28',
            'prefix' => 'nlk-t28',
            'fallbacks' => ['product' => 'assets/images/noimages.jpg'],
        ]);
        $this->assertTrue($res['valid']);
        $this->assertSame([], $res['errors']);
    }

    public function test_rejects_traversal_and_legacy_ortak_fallback(): void
    {
        $res = ThemeManifestValidator::validate([
            'name' => 'badtheme',
            'prefix' => 'bad prefix!',
            'fallbacks' => ['hero' => '../../etc/passwd', 'product' => 'images/ortak.jpg'],
        ]);
        $this->assertFalse($res['valid']);
        $this->assertCount(3, $res['errors']);
    }
}