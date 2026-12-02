<?php

declare(strict_types=1);

namespace ScoreboardX\event;

use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;
use ScoreboardX\Scoreboard;

/**
 * Called when a scoreboard is hidden from a player.
 */
final class ScoreboardHideEvent extends PlayerEvent {

    public function __construct(Player $player, private ?Scoreboard $scoreboard) {
        $this->player = $player;
    }

    public function getScoreboard(): ?Scoreboard {
        return $this->scoreboard;
    }
}
