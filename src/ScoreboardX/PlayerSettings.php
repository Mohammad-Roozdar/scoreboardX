<?php

declare(strict_types=1);

namespace ScoreboardX;

use pocketmine\player\Player;
use pocketmine\utils\Config;

/**
 * Persists per-player preferences (enabled state and selected board).
 */
final class PlayerSettings {

    private Config $config;
    /** @var array<string, array{enabled?: bool, board?: string}> */
    private array $players;

    public function __construct(private Main $plugin) {
        $this->config = new Config($plugin->getDataFolder() . "players.yml", Config::YAML, [
            "players" => []
        ]);

        $players = $this->config->get("players", []);
        $this->players = is_array($players) ? $players : [];
    }

    private function key(string $name): string {
        return strtolower($name);
    }

    /**
     * @return array{enabled?: bool, board?: string}
     */
    private function record(string $name): array {
        $record = $this->players[$this->key($name)] ?? null;
        return is_array($record) ? $record : [];
    }

    public function isEnabled(Player $player): bool {
        $record = $this->record($player->getName());
        if (array_key_exists("enabled", $record)) {
            return (bool) $record["enabled"];
        }

        return (bool) $this->plugin->getPluginConfig()->get("enabled-by-default", true);
    }

    public function setEnabled(Player $player, bool $enabled): void {
        $key = $this->key($player->getName());
        $record = $this->record($player->getName());
        $record["enabled"] = $enabled;
        $this->players[$key] = $record;
        $this->save();
    }

    public function getSelectedBoard(Player $player): ?string {
        $board = $this->record($player->getName())["board"] ?? null;
        return is_string($board) && $board !== "" ? strtolower($board) : null;
    }

    public function setSelectedBoard(Player $player, ?string $boardId): void {
        $key = $this->key($player->getName());
        $record = $this->record($player->getName());

        if ($boardId === null || $boardId === "") {
            unset($record["board"]);
        } else {
            $record["board"] = strtolower($boardId);
        }

        $this->players[$key] = $record;
        $this->save();
    }

    public function reset(Player $player): void {
        unset($this->players[$this->key($player->getName())]);
        $this->save();
    }

    /**
     * @return array<string, array{enabled?: bool, board?: string}>
     */
    public function getAll(): array {
        return $this->players;
    }

    public function save(): void {
        $this->config->setAll(["players" => $this->players]);
        $this->config->save();
    }
}
