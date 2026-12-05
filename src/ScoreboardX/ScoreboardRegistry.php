<?php

declare(strict_types=1);

namespace ScoreboardX;

use pocketmine\player\Player;

/**
 * Loads every board from config.yml and chooses the best board for a player.
 */
final class ScoreboardRegistry {

    /** @var array<string, Scoreboard> */
    private array $boards = [];
    private string $defaultId = "default";

    public function __construct(private Main $plugin) {
    }

    public function load(): void {
        $config = $this->plugin->getPluginConfig();

        $defaults = [
            "update-interval" => max(1, (int) $config->get("update-interval", 20)),
            "max-lines" => max(1, min(15, (int) $config->get("max-lines", 15))),
            "max-line-length" => max(8, min(128, (int) $config->get("max-line-length", 32))),
        ];

        $this->boards = [];
        $rawBoards = $config->get("scoreboards", null);

        if (is_array($rawBoards) && $rawBoards !== []) {
            foreach ($rawBoards as $id => $data) {
                if (!is_string($id) || trim($id) === "" || !is_array($data)) {
                    continue;
                }
                $board = Scoreboard::fromArray($id, $data, $defaults);
                $this->boards[$board->getId()] = $board;
            }
        }

        // Backwards compatibility with v1 configs (title/lines at the root).
        if ($this->boards === []) {
            $legacyTitle = $config->get("title", []);
            $legacyLines = $config->get("lines", []);

            $legacy = Scoreboard::fromArray("default", [
                "priority" => 0,
                "update-interval" => $defaults["update-interval"],
                "title" => $legacyTitle,
                "lines" => is_array($legacyLines) ? $legacyLines : [],
            ], $defaults);

            $this->boards[$legacy->getId()] = $legacy;
        }

        $this->defaultId = strtolower((string) $config->get("default-scoreboard", "default"));
        if (!isset($this->boards[$this->defaultId])) {
            $this->plugin->getLogger()->warning(
                "default-scoreboard '" . $this->defaultId . "' does not exist in "
                . $this->plugin->getConfigPath() . "; using the first configured board instead."
            );
            $this->defaultId = array_key_first($this->boards) ?? "default";
        }

        if ($this->boards === []) {
            $this->plugin->getLogger()->warning(
                "No scoreboards were loaded from " . $this->plugin->getConfigPath()
                . ". Check the 'scoreboards' section (indentation and board IDs)."
            );
        } else {
            $this->plugin->getLogger()->info(
                "Loaded " . count($this->boards) . " board(s) from " . $this->plugin->getConfigPath() . "."
            );
        }

        uasort($this->boards, static function (Scoreboard $a, Scoreboard $b): int {
            return $b->getPriority() <=> $a->getPriority();
        });
    }

    public function getBoard(string $id): ?Scoreboard {
        return $this->boards[strtolower($id)] ?? null;
    }

    /** @return array<string, Scoreboard> */
    public function getAll(): array {
        return $this->boards;
    }

    public function getDefaultId(): string {
        return $this->defaultId;
    }

    public function getDefault(): ?Scoreboard {
        return $this->getBoard($this->defaultId);
    }

    /**
     * Resolves the board that should be displayed for a player.
     *
     * Priority order:
     *   1. Manually selected board (permission checked, other conditions bypassed).
     *   2. Highest-priority board whose conditions match.
     *   3. The configured default board.
     */
    public function resolveFor(Player $player, ?string $selected): ?Scoreboard {
        $online = count($this->plugin->getServer()->getOnlinePlayers());

        if ($selected !== null && $selected !== "") {
            $selectedBoard = $this->getBoard($selected);
            if ($selectedBoard !== null && $selectedBoard->isAllowed($player)) {
                return $selectedBoard;
            }
        }

        foreach ($this->boards as $board) {
            if ($board->matches($player, $online)) {
                return $board;
            }
        }

        $default = $this->getDefault();
        if ($default !== null && $default->matches($player, $online)) {
            return $default;
        }

        return null;
    }
}
