<?php

declare(strict_types=1);

namespace ScoreboardX\event;

use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;
use ScoreboardX\Scoreboard;

/**
 * Called before a scoreboard update is sent. Plugins may modify the parsed
 * lines and the title, for example to inject their own dynamic values.
 */
final class ScoreboardUpdateEvent extends PlayerEvent {

    /**
     * @param string[] $lines
     */
    public function __construct(
        Player $player,
        private Scoreboard $scoreboard,
        private array $lines,
        private string $title
    ) {
        $this->player = $player;
    }

    public function getScoreboard(): Scoreboard {
        return $this->scoreboard;
    }

    /** @return string[] */
    public function getLines(): array {
        return $this->lines;
    }

    /** @param string[] $lines */
    public function setLines(array $lines): void {
        $this->lines = $lines;
    }

    public function getTitle(): string {
        return $this->title;
    }

    public function setTitle(string $title): void {
        $this->title = $title;
    }
}
