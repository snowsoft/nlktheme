<?php

namespace Nlk\Theme\FlexPage\Sections;

use Nlk\Theme\FlexPage\AbstractSection;
use Nlk\Theme\Security\SecurityHelper;

class CustomHtmlSection extends AbstractSection
{
    public function type(): string { return 'custom-html'; }

    public function schema(): array
    {
        return [
            'name' => 'Özel HTML',
            'settings' => [
                ['type' => 'html', 'id' => 'html', 'label' => 'HTML kodu'],
            ],
            'presets' => [['name' => 'Özel HTML', 'category' => 'Advanced']],
        ];
    }

    public function render(array $settings, array $blocks, array $data): string
    {
        $html = (string) ($settings['html'] ?? '');
        if (function_exists('config') && config('theme.security.allow_raw_custom_html', false) === true) {
            return $html;
        }

        return SecurityHelper::sanitizeHtml($html);
    }
}
