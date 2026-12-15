<?php

declare(strict_types=1);

namespace BetaKiller\Task\Daemon\Supervisor;

use PhpSchool\CliMenu\CliMenu;

final class RefreshableCliMenu extends CliMenu
{
    public function openForExternalInputLoop(): void
    {
        if ($this->isOpen()) {
            return;
        }

        $this->configureTerminal();
        $this->open = true;
        $this->draw();
    }

    public function moveSelection(string $direction): void
    {
        if ($direction === 'UP' || $direction === 'DOWN') {
            $this->moveSelectionVertically($direction);
        } else {
            $this->moveSelectionHorizontally($direction);
        }

        $this->redraw();
    }

    public function activateSelection(): void
    {
        $this->executeCurrentItem();
    }
}
