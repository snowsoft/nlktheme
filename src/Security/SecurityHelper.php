<?php

namespace Nlk\Theme\Security;

use Illuminate\Support\Str;

class SecurityHelper
{
    /**
     * Sanitize HTML content to prevent XSS attacks.
     * Strips dangerous tags, inline event handlers (on*=), and javascript:/vbscript:/data:text/html URIs.
     *
     * @param  string       $html
     * @param  string|null  $allowedTags
     * @return string
     */
    public static function sanitizeHtml($html, $allowedTags = null)
    {
        $html = (string) $html;
        if ($html === '') {
            return '';
        }

        if ($allowedTags === null) {
            $allowedTags = '<p><br><strong><b><em><i><u><a><img><ul><ol><li><h1><h2><h3><h4><h5><h6><span><div><blockquote><table><thead><tbody><tr><th><td>';
        }

        // 1. Remove dangerous executable/embedded tag blocks including their inner content
        $html = preg_replace(
            '#<(script|style|iframe|object|embed|applet|form|svg|math|meta|link|base)\b[^>]*>.*?</\1>#is',
            '',
            $html
        ) ?? '';
        $html = preg_replace(
            '#<(script|style|iframe|object|embed|applet|form|svg|math|meta|link|base)\b[^>]*?/?>#is',
            '',
            $html
        ) ?? '';

        // 2. Strip tags outside allowlist
        $html = strip_tags($html, $allowedTags);

        // 3. Remove all inline event handlers (onclick=, onerror=, onload=, etc.)
        $html = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? '';

        // 4. Neutralize dangerous URI schemes in href/src/action/xlink:href/style attributes
        $html = preg_replace_callback(
            '/\b(href|src|action|xlink:href)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s>]+))/i',
            static function (array $m): string {
                $attr = $m[1];
                $val  = $m[2] !== '' ? $m[2] : ($m[3] !== '' ? $m[3] : ($m[4] ?? ''));
                $decoded = html_entity_decode($val, ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $normalized = preg_replace('/[\x00-\x20]+/', '', strtolower($decoded)) ?? '';
                if (
                    str_starts_with($normalized, 'javascript:')
                    || str_starts_with($normalized, 'vbscript:')
                    || (str_starts_with($normalized, 'data:') && !preg_match('/^data:image\/(png|jpeg|jpg|gif|webp);base64,/i', $normalized))
                ) {
                    return $attr . '="#"';
                }
                return $m[0];
            },
            $html
        ) ?? '';

        // 5. Block CSS expression() / url(javascript:) inside style attributes
        $html = preg_replace('/style\s*=\s*(?:"[^"]*(?:expression|javascript:|vbscript:)[^"]*"|\'[^\']*(?:expression|javascript:|vbscript:)[^\']*\')/i', '', $html) ?? '';

        return $html;
    }

    /**
     * Validate an external HTTP/HTTPS URL against SSRF (blocks loopback, private, link-local, metadata IPs).
     *
     * @param  string $url
     * @param  bool   $allowPrivate
     * @return bool
     */
    public static function isSafeExternalUrl(string $url, bool $allowPrivate = false): bool
    {
        $url = trim($url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        $parts = parse_url($url);
        if (!is_array($parts)) {
            return false;
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (!in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        $host = strtolower($parts['host'] ?? '');
        if ($host === '') {
            return false;
        }

        if ($allowPrivate) {
            return true;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '::1', '0.0.0.0', 'metadata.google.internal'], true)) {
            return false;
        }

        $ip = filter_var($host, FILTER_VALIDATE_IP) ? $host : @gethostbyname($host);
        if ($ip !== false && filter_var($ip, FILTER_VALIDATE_IP)) {
            // Reject private (RFC1918) and reserved (loopback, 169.254.0.0/16 cloud metadata, etc.) ranges
            if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                return false;
            }
        }

        return true;
    }

    /**
     * Escape output to prevent XSS.
     *
     * @param  mixed $value
     * @return string
     */
    public static function escape($value)
    {
        if (is_array($value) || is_object($value)) {
            return htmlspecialchars(json_encode($value), ENT_QUOTES, 'UTF-8', false);
        }

        return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8', false);
    }

    /**
     * Validate view path to prevent directory traversal attacks.
     *
     * @param  string $path
     * @return bool
     */
    public static function isValidViewPath($path)
    {
        $path = (string) $path;
        if ($path === '' || str_contains($path, "\0")) {
            return false;
        }

        // Decode any URL-encoded traversal attempts before checking
        $decoded = rawurldecode($path);
        $decoded = str_replace(['theme.', '::'], ['', '/'], $decoded);

        if (str_contains($decoded, '..') || str_contains($decoded, '\\')) {
            return false;
        }

        return preg_match('/^[a-zA-Z0-9\/_\-\s\.]+$/', $decoded) === 1;
    }

    /**
     * Generate Content Security Policy header.
     *
     * @param  array $directives
     * @return string
     */
    public static function generateCSP(array $directives = [])
    {
        $defaults = [
            'default-src' => "'self'",
            'script-src' => "'self' 'unsafe-inline' 'unsafe-eval'",
            'style-src' => "'self' 'unsafe-inline'",
            'img-src' => "'self' data: https:",
            'font-src' => "'self' data:",
            'connect-src' => "'self'",
            'frame-ancestors' => "'none'",
        ];

        $directives = array_merge($defaults, $directives);

        $csp = [];
        foreach ($directives as $directive => $value) {
            if (is_array($value)) {
                $value = implode(' ', $value);
            }
            $csp[] = $directive . ' ' . $value;
        }

        return implode('; ', $csp);
    }

    /**
     * Generate nonce for CSP script/style tags.
     *
     * @return string
     */
    public static function generateNonce()
    {
        return base64_encode(random_bytes(16));
    }

    /**
     * Clean file name to prevent path traversal.
     *
     * @param  string $filename
     * @return string
     */
    public static function sanitizeFilename($filename)
    {
        // Remove directory separators
        $filename = str_replace(['/', '\\', '..'], '', $filename);
        
        // Remove null bytes
        $filename = str_replace("\0", '', $filename);
        
        // Only allow alphanumeric, dots, hyphens, and underscores
        return preg_replace('/[^a-zA-Z0-9._-]/', '', $filename);
    }

    /**
     * Validate asset path.
     *
     * @param  string $path
     * @return bool
     */
    public static function isValidAssetPath($path)
    {
        $path = (string) $path;
        if ($path === '' || str_contains($path, "\0")) {
            return false;
        }

        $decoded = rawurldecode($path);
        if (str_contains($decoded, '..') || str_contains($decoded, '\\')) {
            return false;
        }

        return true;
    }
}

