<?php

declare(strict_types=1);

namespace ScoreboardX;

use pocketmine\player\Player;
use ScoreboardX\util\Text;

/**
 * Immutable (per reload) description of a scoreboard loaded from config.yml.
 */
final class Scoreboard {

    public const SLOT_SIDEBAR = "sidebar";
    public const SLOT_LIST = "list";
    public const SLOT_BELOW_NAME = "belowname";

    /**
     * @param string[] $lines
     * @param string[] $titleFrames
     * @param string[] $worlds
     * @param string[] $gamemodes
     */
    public function __construct(
        private string $id,
        private array $lines,
        private array $titleFrames,
        private bool $animated,
        private int $animationSpeed,
        private int $updateInterval,
        private int $priority,
        private string $permission,
        private array $worlds,
        private string $displaySlot,
        private int $sortOrder,
        private array $gamemodes,
        private int $minOnline,
        private int $maxOnline,
        private bool $hiddenIfEmpty,
        private int $maxLines,
        private int $maxLineLength
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $defaults
     */
    public static function fromArray(string $id, array $data, array $defaults): self {
        $lines = [];
        foreach ((array) ($data["lines"] ?? []) as $line) {
            if (is_string($line)) {
                $lines[] = $line;
            }
        }

        $titleData = $data["title"] ?? [];
        if (is_string($titleData)) {
            $titleData = ["text" => $titleData];
        } elseif (is_array($titleData) && array_is_list($titleData)) {
            // v1 stored the title as a plain list of animation frames.
            $titleData = ["frames" => $titleData];
        }
        if (!is_array($titleData)) {
            $titleData = [];
        }

        $frames = [];
        foreach ((array) ($titleData["frames"] ?? []) as $frame) {
            if (is_string($frame) && $frame !== "") {
                $frames[] = $frame;
            }
        }

        $staticText = $titleData["text"] ?? "";
        $animated = (bool) ($titleData["animated"] ?? true);

        if (is_string($staticText) && $staticText !== "") {
            if ($animated && $frames !== []) {
                $frames[] = $staticText;
            } else {
                $frames = [$staticText];
            }
        }

        if ($frames === []) {
            $frames = ["§6§lScoreboardX"];
        }

        $worlds = [];
        foreach ((array) ($data["worlds"] ?? []) as $world) {
            if (is_string($world) && $world !== "") {
                $worlds[] = strtolower($world);
            }
        }

        $conditions = $data["conditions"] ?? [];
        if (!is_array($conditions)) {
            $conditions = [];
        }

        $gamemodes = [];
        foreach ((array) ($conditions["gamemodes"] ?? []) as $gamemode) {
            if (is_string($gamemode) && $gamemode !== "") {
                $gamemodes[] = strtolower($gamemode);
            }
        }

        $slot = strtolower((string) ($data["display-slot"] ?? self::SLOT_SIDEBAR));
        if (!in_array($slot, [self::SLOT_SIDEBAR, self::SLOT_LIST, self::SLOT_BELOW_NAME], true)) {
            $slot = self::SLOT_SIDEBAR;
        }

        $sortOrder = (int) ($data["sort-order"] ?? 0);
        if ($sortOrder !== 0 && $sortOrder !== 1) {
            $sortOrder = 0;
        }

        $maxLines = (int) ($defaults["max-lines"] ?? 15);
        $maxLines = max(1, min(15, $maxLines));

        $maxLineLength = (int) ($defaults["max-line-length"] ?? 60);
        $maxLineLength = max(8, min(128, $maxLineLength));

        $updateInterval = (int) ($data["update-interval"] ?? $defaults["update-interval"] ?? 20);

        return new self(
            strtolower($id),
            $lines,
            $frames,
            $animated,
            max(1, (int) ($titleData["animation-speed"] ?? 20)),
            max(1, $updateInterval),
            (int) ($data["priority"] ?? 0),
            trim((string) ($data["permission"] ?? "")),
            $worlds,
            $slot,
            $sortOrder,
            $gamemodes,
            max(0, (int) ($conditions["min-online"] ?? 0)),
            (int) ($conditions["max-online"] ?? -1),
            (bool) ($data["hidden-if-empty"] ?? true),
            $maxLines,
            $maxLineLength
        );
    }

    public function getId(): string {
        return $this->id;
    }

    /** @return string[] */
    public function getLines(): array {
        return $this->lines;
    }

    /** @return string[] */
    public function getTitleFrames(): array {
        return $this->titleFrames;
    }

    public function isAnimated(): bool {
        return $this->animated;
    }

    public function getAnimationSpeed(): int {
        return $this->animationSpeed;
    }

    public function getUpdateInterval(): int {
        return $this->updateInterval;
    }

    public function getPriority(): int {
        return $this->priority;
    }

    public function getPermission(): string {
        return $this->permission;
    }

    /** @return string[] */
    public function getWorlds(): array {
        return $this->worlds;
    }

    public function getDisplaySlot(): string {
        return $this->displaySlot;
    }

    public function getSortOrder(): int {
        return $this->sortOrder;
    }

    /** @return string[] */
    public function getGamemodes(): array {
        return $this->gamemodes;
    }

    public function getMinOnline(): int {
        return $this->minOnline;
    }

    public function getMaxOnline(): int {
        return $this->maxOnline;
    }

    public function isHiddenIfEmpty(): bool {
        return $this->hiddenIfEmpty;
    }

    public function getMaxLines(): int {
        return $this->maxLines;
    }

    public function getMaxLineLength(): int {
        return $this->maxLineLength;
    }

    /**
     * Returns the title for the given server tick. Frame animation is computed
     * from a global tick counter, so it stays in sync for every player and does
     * not need its own scheduler task.
     */
    public function getTitle(int $tick): string {
        $count = count($this->titleFrames);
        if ($count === 0) {
            return "§6ScoreboardX";
        }
        if (!$this->animated || $count === 1) {
            return $this->titleFrames[0];
        }

        $index = intdiv(max(0, $tick), $this->animationSpeed) % $count;
        return $this->titleFrames[$index];
    }

    /**
     * Permission is the only requirement for a manually selected board; all
     * other conditions can be bypassed by an administrator.
     */
    public function isAllowed(Player $player): bool {
        return $this->permission === "" || $player->hasPermission($this->permission);
    }

    /**
     * Checks every condition attached to this board.
     */
    public function matches(Player $player, int $online): bool {
        if (!$this->isAllowed($player)) {
            return false;
        }

        if ($this->worlds !== []) {
            $folder = strtolower($player->getWorld()->getFolderName());
            $display = strtolower($player->getWorld()->getDisplayName());
            if (!in_array($folder, $this->worlds, true) && !in_array($display, $this->worlds, true)) {
                return false;
            }
        }

        if ($this->gamemodes !== []) {
            $gamemode = strtolower($player->getGamemode()->getEnglishName());
            if (!in_array($gamemode, $this->gamemodes, true)) {
                return false;
            }
        }

        if ($online < $this->minOnline) {
            return false;
        }
        if ($this->maxOnline >= 0 && $online > $this->maxOnline) {
            return false;
        }

        return true;
    }

    /**
     * Human-readable summary, used by /scoreboard list.
     */
    public function describe(): string {
        return $this->id
            . " §7(priority §e" . $this->priority
            . "§7, permission §e" . ($this->permission === "" ? "none" : $this->permission)
            . "§7, lines §e" . min(count($this->lines), $this->maxLines) . "§7)";
    }

    /**
     * Title length is capped because extremely long titles are rejected by
     * some Bedrock clients.
     */
    public function normalizeTitle(string $title): string {
        $title = Text::oneLine($title);
        $title = Text::truncate($title, 64);
        return $title === "" ? " " : $title;
    }
}
