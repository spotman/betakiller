<?php

declare(strict_types=1);

namespace BetaKiller\Task\Daemon\Supervisor;

use BetaKiller\Console\ConsoleInputInterface;
use BetaKiller\Console\ConsoleOptionBuilderInterface;
use BetaKiller\Daemon\SupervisorApiClient;
use BetaKiller\Task\AbstractTask;
use PhpSchool\CliMenu\Action\ExitAction;
use PhpSchool\CliMenu\Builder\CliMenuBuilder;
use PhpSchool\CliMenu\CliMenu;
use PhpSchool\CliMenu\MenuItem\LineBreakItem;
use PhpSchool\CliMenu\MenuItem\SelectableItem;
use PhpSchool\CliMenu\MenuItem\StaticItem;
use PhpSchool\Terminal\InputCharacter;
use function fread;
use function microtime;
use function stream_get_meta_data;
use function stream_select;
use function stream_set_blocking;
use function str_split;
use function strlen;
use Throwable;
use function shell_exec;
use function ucfirst;

final class Manage extends AbstractTask
{
    /** @var array<string, array{name?: string, status?: string, pid?: int|null, failures?: int, memory_bytes?: int|null, cpu_percent?: float|null}> */
    private array $daemons = [];

    private ?string $error = null;

    public function __construct(private readonly SupervisorApiClient $client)
    {
    }

    public function defineOptions(ConsoleOptionBuilderInterface $builder): array
    {
        return [];
    }

    public function run(ConsoleInputInterface $params): void
    {
        try {
            $this->refresh();
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }

        $menu = (new CliMenuBuilder())
            ->enableAutoShortcuts()
            ->setWidth($this->getMenuWidth())
            ->setTitle('Supervisor daemon manager')
            ->build();

        $refreshableMenu = new RefreshableCliMenu($menu->getTitle(), [], $menu->getTerminal(), $menu->getStyle());
        $this->draw($refreshableMenu);
        $refreshableMenu->openForExternalInputLoop();
        $this->runInteractiveLoop($refreshableMenu);
    }

    private function draw(CliMenu $menu): void
    {
        foreach ($menu->getItems() as $item) {
            $menu->removeItem($item);
        }

        if ($this->error !== null) {
            $menu->addItem(new StaticItem('API error: '.$this->error));
            $menu->addItem(new LineBreakItem());
        }

        if (!$this->daemons) {
            $menu->addItem(new StaticItem('No daemons returned by SupervisorApiClient.'));
        }

        foreach ($this->daemons as $daemon) {
            $name = $daemon['name'] ?? '';
            $status = $daemon['status'] ?? 'unknown';
            $pid = $daemon['pid'] ?? null;
            $failures = $daemon['failures'] ?? 0;
            $pidText = $pid === null ? '-' : (string)$pid;
            $memoryText = isset($daemon['memory_bytes']) ? $this->formatBytes($daemon['memory_bytes']) : '-';
            $cpuText = isset($daemon['cpu_percent']) ? sprintf('%.1f%%', $daemon['cpu_percent']) : '-';
            $menu->addItem(new StaticItem(sprintf('%-24s %-11s pid %-7s mem %-9s cpu %-7s failures %d', $name, $status, $pidText, $memoryText, $cpuText, $failures)));
            foreach ($this->getActionsForStatus($status) as $action) {
                $menu->addItem(new SelectableItem('  '.ucfirst($action), function (CliMenu $menu) use ($name, $action) {
                    $this->runAction($menu, $name, $action);
                }));
            }
            $menu->addItem(new LineBreakItem());
        }

        $menu->addItem(new StaticItem('Status refreshes every second while this menu is open.'));
        $menu->addItem(new SelectableItem('Exit', new ExitAction()));
    }

    /** @return string[] */
    private function getActionsForStatus(string $status): array
    {
        return match ($status) {
            'missing'  => ['start'],
            'running'  => ['stop', 'restart'],
            'stopped', 'finished', 'failed' => ['restart'],
            'loading', 'starting', 'stopping' => [],
            default => [],
        };
    }

    private function runAction(CliMenu $menu, string $daemonName, string $action): void
    {
        try {
            $result = match ($action) {
                'start'   => $this->client->start($daemonName),
                'stop'    => $this->client->stop($daemonName),
                'restart' => $this->client->restart($daemonName),
            };
            $this->error = sprintf('%s %s: %s', ucfirst($action), $daemonName, $result['status'] ?? 'completed');
            $this->refresh();
        } catch (Throwable $e) {
            $this->error = $e->getMessage();
        }

        $this->draw($menu);
        $menu->redraw();
    }

    private function refresh(): void
    {
        $response = $this->client->getStatus();
        $this->daemons = $response['daemons'] ?? [];
        $this->error = null;
    }

    private function getMenuWidth(): int
    {
        $columns = (int)trim((string)shell_exec('tput cols 2>/dev/null'));

        return $columns > 20 ? $columns - 4 : 80;
    }

    private function runInteractiveLoop(RefreshableCliMenu $menu): void
    {
        $terminal = $menu->getTerminal();
        $wasCanonicalModeEnabled = $terminal->isCanonicalMode();
        $wasBlocking = stream_get_meta_data(STDIN)['blocked'];
        if ($wasCanonicalModeEnabled) {
            $terminal->disableCanonicalMode();
        }
        stream_set_blocking(STDIN, false);

        $lastRefresh = microtime(true);
        $escapeBuffer = '';
        $escapeStartedAt = null;

        try {
            while ($menu->isOpen()) {
                $read = [STDIN];
                $write = null;
                $except = null;
                $ready = stream_select($read, $write, $except, 0, 100000);

                if ($ready > 0) {
                    $input = fread(STDIN, 32);
                    foreach (str_split($input) as $byte) {
                        $escapeBuffer .= $byte;
                        if ($escapeBuffer === "\033") {
                            $escapeStartedAt = microtime(true);
                            continue;
                        }

                        $controls = [
                            "\033[A" => InputCharacter::UP,
                            "\033[B" => InputCharacter::DOWN,
                            "\033[C" => InputCharacter::RIGHT,
                            "\033[D" => InputCharacter::LEFT,
                            "\n" => InputCharacter::ENTER,
                            "\r" => InputCharacter::ENTER,
                            "\t" => InputCharacter::TAB,
                            "\033" => InputCharacter::ESC,
                        ];
                        $control = $controls[$escapeBuffer] ?? null;
                        if ($control !== null) {
                            match ($control) {
                                InputCharacter::UP, InputCharacter::DOWN, InputCharacter::LEFT, InputCharacter::RIGHT => $menu->moveSelection($control),
                                InputCharacter::ENTER => $menu->activateSelection(),
                                InputCharacter::ESC => $menu->close(),
                                default => null,
                            };
                            $escapeBuffer = '';
                            $escapeStartedAt = null;
                            continue;
                        }

                        if (strlen($escapeBuffer) > 4 || $escapeBuffer[0] !== "\033") {
                            $escapeBuffer = '';
                            $escapeStartedAt = null;
                        }
                    }
                }

                // Escape is also the standalone close key, while arrows begin with ESC.
                if ($escapeBuffer === "\033" && $escapeStartedAt !== null && microtime(true) - $escapeStartedAt > 0.15) {
                    $menu->close();
                }

                if (microtime(true) - $lastRefresh >= 1 && $menu->isOpen()) {
                    try {
                        $this->refresh();
                    } catch (Throwable $e) {
                        $this->error = $e->getMessage();
                    }

                    $this->draw($menu);
                    $menu->redraw();
                    $lastRefresh = microtime(true);
                }
            }
        } finally {
            stream_set_blocking(STDIN, $wasBlocking);
            if ($wasCanonicalModeEnabled) {
                $menu->getTerminal()->enableCanonicalMode();
            }
        }
    }

    private function formatBytes(int $bytes): string
    {
        return $bytes >= 1024 * 1024
            ? sprintf('%.1f MiB', $bytes / 1024 / 1024)
            : sprintf('%.1f KiB', $bytes / 1024);
    }
}
