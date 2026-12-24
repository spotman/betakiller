<?php

declare(strict_types=1);

namespace BetaKiller\Dev;

use DebugBar\DataCollector\DataCollector;
use DebugBar\DataCollector\Renderable;
use Kohana;

class DebugBarKohanaConfigCollector extends DataCollector implements Renderable
{
    /**
     * DebugBarKohanaConfigCollector constructor.
     *
     */
    public function __construct()
    {
    }

    /**
     * Returns the unique name of the collector
     *
     * @return string
     */
    public function getName(): string
    {
        return 'kohana';
    }

    /**
     * Called by the DebugBar when data needs to be collected
     *
     * @return array Collected data
     */
    public function collect(): array
    {
        $data = [];

        foreach ($this->getData() as $group => $config) {
            $data += $this->formatConfig($group, $config);
        }

        return $data;
    }

    private function formatConfig(string $group, array $config): array
    {
        $data = [];

        foreach ($config as $key => $value) {
            $index = implode('.', array_filter([
                $group,
                $key
            ]));

            if (is_array($value)) {
                $data += $this->formatConfig($index, $value);
            } else {
                $data[$index] = $this->getDataFormatter()->formatVar($value);
            }
        }

        return $data;
    }

    private function getData(): array
    {
        $initConfig = Kohana::$config->load('init')->as_array();
        $appConfig  = Kohana::$config->load('app')->as_array();

        return array_filter([
            'init' => $initConfig,
            'app'  => $appConfig,
        ]);
    }

    /**
     * Returns a hash where keys are control names and their values
     * an array of options as defined in {@see \DebugBar\JavascriptRenderer::addControl()}
     *
     * @return array
     */
    public function getWidgets(): array
    {
        return [
            $this->getName() => [
                'icon'    => 'cogs',
                'widget'  => 'PhpDebugBar.Widgets.HtmlVariableListWidget',
                'map'     => 'kohana',
                'default' => '{}',
            ],
        ];
    }
}
