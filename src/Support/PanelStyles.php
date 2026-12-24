<?php

namespace Andremellow\Feedback\Support;

use Illuminate\Contracts\Config\Repository as Config;

/**
 * Which stylesheets the panel loads. The package always has a default look.
 * A host stylesheet replaces that default. An override file, when the host
 * writes one, loads last and holds only the rules it wants to change.
 */
final readonly class PanelStyles
{
    public const OVERRIDE_PUBLIC_PATH = 'css/feedback.css';

    public function __construct(private Config $config) {}

    /**
     * @return list<array{type: 'href'|'vite', value: string}>
     */
    public function sheets(): array
    {
        $sheets = [];
        $host = $this->configured('feedback.panel.stylesheet');

        if ($host !== null) {
            $sheets[] = $this->sheet($host);
        } else {
            $sheets[] = ['type' => 'href', 'value' => route('feedback.assets.panel')];
        }

        $override = $this->override();

        if ($override !== null) {
            $sheets[] = $this->sheet($override);
        }

        return $sheets;
    }

    public function defaultCss(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2).'/resources/css/panel-default.css');
    }

    private function override(): ?string
    {
        $configured = $this->configured('feedback.panel.override_stylesheet');

        if ($configured !== null) {
            return $configured;
        }

        return is_file(public_path(self::OVERRIDE_PUBLIC_PATH)) ? '/'.self::OVERRIDE_PUBLIC_PATH : null;
    }

    private function configured(string $key): ?string
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '' ? $value : null;
    }

    /** @return array{type: 'href'|'vite', value: string} */
    private function sheet(string $value): array
    {
        return preg_match('~\A(/|https?://)~', $value) === 1
            ? ['type' => 'href', 'value' => $value]
            : ['type' => 'vite', 'value' => $value];
    }
}
