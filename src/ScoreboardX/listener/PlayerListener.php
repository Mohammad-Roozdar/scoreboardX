<?php

declare(strict_types=1);

namespace ScoreboardX\listener;

use pocketmine\event\Listener;
use pocketmine\event\player\PlayerDeathEvent;
use pocketmine\event\player\PlayerGameModeChangeEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerRespawnEvent;
use pocketmine\scheduler\ClosureTask;
use ScoreboardX\Main;

final class PlayerListener implements Listener {

    public function __construct(private Main $plugin) {
    }

    public function onJoin(PlayerJoinEvent $event): void {
        $player = $event->getPlayer();

        // Some clients ignore scoreboard packets sent too early in the join
        // sequence. Two delayed refreshes make sure the sidebar appears.
        $this->plugin->refreshLater($player, 20);
        $this->plugin->refreshLater($player, 40);

        $this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function () use ($player): void {
            if ($player->isOnline()) {
                $this->plugin->notifyUpdate($player);
            }
        }), 60);
    }

    public function onQuit(PlayerQuitEvent $event): void {
        $player = $event->getPlayer();
        $this->plugin->getManager()->hide($player, false);
        $this->plugin->getManager()->clearCache($player->getName());
    }

    public function onRespawn(PlayerRespawnEvent $event): void {
        $this->plugin->refreshLater($event->getPlayer(), 20);
    }

    public function onDeath(PlayerDeathEvent $event): void {
        $this->plugin->refreshLater($event->getPlayer(), 20);
    }

    public function onGameModeChange(PlayerGameModeChangeEvent $event): void {
        $this->plugin->refreshLater($event->getPlayer(), 5);
    }
}
