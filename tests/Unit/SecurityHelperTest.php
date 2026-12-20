<?php

namespace Nlk\Theme\Tests\Unit;

use Nlk\Theme\FlexPage\Sections\CustomHtmlSection;
use Nlk\Theme\Security\SecurityHelper;
use PHPUnit\Framework\TestCase;

class SecurityHelperTest extends TestCase
{
    public function test_sanitize_html_strips_xss_vectors_and_preserves_safe_markup(): void
    {
        $dirty = '<p>Hello <strong>World</strong></p>'
            . '<script>alert("xss")</script>'
            . '<img src="x" onerror="alert(1)">'
            . '<a href="javascript:alert(2)" onclick="steal()">Click</a>'
            . '<iframe src="https://evil.example"></iframe>';

        $clean = SecurityHelper::sanitizeHtml($dirty);

        $this->assertStringContainsString('<p>Hello <strong>World</strong></p>', $clean);
        $this->assertStringNotContainsString('<script', $clean);
        $this->assertStringNotContainsString('alert("xss")', $clean);
        $this->assertStringNotContainsString('onerror', $clean);
        $this->assertStringNotContainsString('onclick', $clean);
        $this->assertStringNotContainsString('javascript:', strtolower($clean));
        $this->assertStringNotContainsString('<iframe', $clean);
    }

    public function test_custom_html_section_sanitizes_by_default(): void
    {
        $section = new CustomHtmlSection();
        $out = $section->render(['html' => '<div>Safe</div><script>evil()</script>'], [], []);

        $this->assertStringContainsString('<div>Safe</div>', $out);
        $this->assertStringNotContainsString('<script', $out);
    }

    public function test_view_and_asset_paths_block_traversal(): void
    {
        $this->assertTrue(SecurityHelper::isValidViewPath('theme.default::pages/home'));
        $this->assertFalse(SecurityHelper::isValidViewPath('../.env'));
        $this->assertFalse(SecurityHelper::isValidViewPath('%2E%2E/secret'));
        $this->assertFalse(SecurityHelper::isValidViewPath("home\0.php"));

        $this->assertTrue(SecurityHelper::isValidAssetPath('/assets/css/app.css'));
        $this->assertFalse(SecurityHelper::isValidAssetPath('assets/../../.env'));
        $this->assertFalse(SecurityHelper::isValidAssetPath('assets/%2e%2e/config.php'));
    }

    public function test_ssrf_guard_blocks_internal_and_non_http_urls(): void
    {
        $this->assertFalse(SecurityHelper::isSafeExternalUrl('http://127.0.0.1:6381/'));
        $this->assertFalse(SecurityHelper::isSafeExternalUrl('http://169.254.169.254/latest/meta-data/'));
        $this->assertFalse(SecurityHelper::isSafeExternalUrl('http://10.0.0.5/internal'));
        $this->assertFalse(SecurityHelper::isSafeExternalUrl('http://192.168.1.1/admin'));
        $this->assertFalse(SecurityHelper::isSafeExternalUrl('http://localhost/admin'));
        $this->assertFalse(SecurityHelper::isSafeExternalUrl('file:///etc/passwd'));

        // Explicit private opt-in still allowed when configured
        $this->assertTrue(SecurityHelper::isSafeExternalUrl('http://127.0.0.1:8080/api', true));
    }
}
