<?php

declare(strict_types=1);

namespace ScoreboardX\event;

use pocketmine\event\Cancellable;
use pocketmine\event\CancellableTrait;
use pocketmine\event\player\PlayerEvent;
use pocketmine\player\Player;
use ScoreboardX\Scoreboard;

/**
 * Called right before a scoreboard is shown to a player.
 */
final class ScoreboardShowEvent extends PlayerEvent implements Cancellable {

    use CancellableTrait;

    public function __construct(Player $player, private Scoreboard $scoreboard) {
        $this->player = $player;
    }

    public function getScoreboard(): Scoreboard {
        return $this->scoreboard;
    }
}
