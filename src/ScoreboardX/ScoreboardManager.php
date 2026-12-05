<?php

declare(strict_types=1);

namespace ScoreboardX;

use pocketmine\network\mcpe\protocol\RemoveObjectivePacket;
use pocketmine\network\mcpe\protocol\SetDisplayObjectivePacket;
use pocketmine\network\mcpe\protocol\SetScorePacket;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntry;
use pocketmine\player\Player;
use ScoreboardX\event\ScoreboardHideEvent;
use ScoreboardX\event\ScoreboardShowEvent;
use ScoreboardX\event\ScoreboardUpdateEvent;
use ScoreboardX\util\Text;

/**
 * Sends scoreboard packets. Updates are incremental: only lines that actually
 * changed are resent, which prevents flickering and reduces network traffic.
 */
final class ScoreboardManager {

    private const OBJECTIVE = "scoreboardx";

    /**
     * @var array<string, array{
     *     board: string,
     *     slot: string,
     *     title: string,
     *     titleRaw: string,
     *     lines: array<int, string>,
     *     lastLines: int
     * }>
     */
    private array $states = [];

    public function __construct(private Main $plugin, private PlaceholderParser $parser) {
    }

    public function tick(Player $player, Scoreboard $board, int $tick, bool $force = false): void {
        $key = strtolower($player->getName());

        if (!$player->isOnline()) {
            unset($this->states[$key]);
            return;
        }

        $state = $this->states[$key] ?? null;

        // A board or display-slot change needs a fresh objective. Removing the
        // old one first prevents a ghost sidebar/list entry from staying behind.
        if ($state !== null && ($state["board"] !== $board->getId() || $state["slot"] !== $board->getDisplaySlot())) {
            $this->hide($player);
            $state = null;
        }

        if ($state === null) {
            $event = new ScoreboardShowEvent($player, $board);
            $event->call();
            if ($event->isCancelled()) {
                return;
            }

            $this->show($player, $board, $tick);
            return;
        }

        // The title can animate faster than the line update interval. Keep the
        // two independent so a 1-tick animation is possible without rebuilding
        // every placeholder 20 times per second.
        $rawTitle = $board->getTitle($tick);
        if ($rawTitle !== $state["titleRaw"]) {
            $title = $board->normalizeTitle($this->parser->parse($rawTitle, $player, $board));
            if ($title !== $state["title"]) {
                // Bedrock ignores display-name changes on an existing objective.
                // The objective has to be removed and recreated, then every line
                // has to be sent again.
                $this->refreshObjective($player, $board, $title, $state["lines"]);
                $this->plugin->debug("Title updated for " . $player->getName() . " on board '" . $board->getId() . "'");
            }
            $state["title"] = $title;
            $state["titleRaw"] = $rawTitle;
            $this->states[$key] = $state;
        }

        if (!$force && $tick - $state["lastLines"] < $board->getUpdateInterval()) {
            return;
        }

        $lines = $this->prepareLines($player, $board);
        $title = $board->normalizeTitle($this->parser->parse($rawTitle, $player, $board));

        $event = new ScoreboardUpdateEvent($player, $board, $lines, $title);
        $event->call();

        $lines = $this->finalizeLines($event->getLines(), $board);
        $title = $board->normalizeTitle(Text::colorize(Text::oneLine($event->getTitle())));

        if ($board->isHiddenIfEmpty() && $lines === []) {
            $this->hide($player);
            return;
        }

        if ($title !== $state["title"]) {
            // refreshObjective() already sends every line, so only use the
            // incremental update path when the title did not change.
            $this->refreshObjective($player, $board, $title, $lines);
        } else {
            $this->sendLines($player, $state["lines"], $lines);
        }

        $this->states[$key] = [
            "board" => $board->getId(),
            "slot" => $board->getDisplaySlot(),
            "title" => $title,
            "titleRaw" => $rawTitle,
            "lines" => $lines,
            "lastLines" => $tick
        ];
    }

    private function show(Player $player, Scoreboard $board, int $tick): void {
        $rawTitle = $board->getTitle($tick);
        $title = $board->normalizeTitle($this->parser->parse($rawTitle, $player, $board));
        $lines = $this->prepareLines($player, $board);

        $event = new ScoreboardUpdateEvent($player, $board, $lines, $title);
        $event->call();

        $lines = $this->finalizeLines($event->getLines(), $board);
        $title = $board->normalizeTitle(Text::colorize(Text::oneLine($event->getTitle())));

        if ($board->isHiddenIfEmpty() && $lines === []) {
            return;
        }

        $this->sendObjective($player, $board, $title, true);
        $this->sendLines($player, null, $lines);

        $this->states[strtolower($player->getName())] = [
            "board" => $board->getId(),
            "slot" => $board->getDisplaySlot(),
            "title" => $title,
            "titleRaw" => $rawTitle,
            "lines" => $lines,
            "lastLines" => $tick
        ];

        $this->plugin->debug(
            "Showing board '" . $board->getId() . "' to " . $player->getName()
            . " (" . count($lines) . " lines, slot " . $board->getDisplaySlot() . ")"
        );
    }

    /**
     * @return string[]
     */
    private function prepareLines(Player $player, Scoreboard $board): array {
        $lines = [];
        foreach ($board->getLines() as $rawLine) {
            if (!is_string($rawLine)) {
                continue;
            }
            if (count($lines) >= $board->getMaxLines()) {
                break;
            }

            $line = $this->parser->parse($rawLine, $player, $board);
            $lines[] = Text::truncate(Text::oneLine($line), $board->getMaxLineLength());
        }

        return $lines;
    }

    /**
     * Ensures plugin-provided event lines are safe and gives every line a
     * unique invisible suffix. Bedrock collapses duplicate fake-player names,
     * so without this two identical lines would merge into one.
     *
     * @param mixed[] $lines
     * @return string[]
     */
    private function finalizeLines(array $lines, Scoreboard $board): array {
        $result = [];

        foreach ($lines as $line) {
            if (!is_string($line)) {
                continue;
            }
            if (count($result) >= $board->getMaxLines()) {
                break;
            }

            $line = Text::colorize(Text::oneLine($line));
            $line = Text::truncate($line, $board->getMaxLineLength());
            $index = count($result);
            $result[] = $line . "§r§" . dechex($index % 16);
        }

        return $result;
    }

    private function sendObjective(Player $player, Scoreboard $board, string $title, bool $reset = false): void {
        if ($reset) {
            $removePacket = new RemoveObjectivePacket();
            $removePacket->objectiveName = self::OBJECTIVE;
            $player->getNetworkSession()->sendDataPacket($removePacket);
        }

        $packet = new SetDisplayObjectivePacket();
        $packet->displaySlot = $board->getDisplaySlot();
        $packet->objectiveName = self::OBJECTIVE;
        $packet->displayName = $title;
        $packet->criteriaName = "dummy";
        $packet->sortOrder = $board->getSortOrder();

        $player->getNetworkSession()->sendDataPacket($packet);
    }

    /**
     * Bedrock does not update the display name of an existing objective, so
     * changing the title requires removing the objective and rebuilding it.
     *
     * @param string[] $lines
     */
    private function refreshObjective(Player $player, Scoreboard $board, string $title, array $lines): void {
        $this->sendObjective($player, $board, $title, true);
        $this->sendLines($player, null, $lines);
    }

    /**
     * @param array<int, string>|null $oldLines
     * @param string[] $lines
     */
    private function sendLines(Player $player, ?array $oldLines, array $lines): void {
        $session = $player->getNetworkSession();

        if ($oldLines === null) {
            if ($lines !== []) {
                $packet = new SetScorePacket();
                $packet->type = SetScorePacket::TYPE_CHANGE;
                foreach ($lines as $index => $line) {
                    $packet->entries[] = $this->makeEntry($index, $line, $index + 1);
                }
                $session->sendDataPacket($packet);
            }
            return;
        }

        $changed = [];
        foreach ($lines as $index => $line) {
            if (($oldLines[$index] ?? null) !== $line) {
                $changed[$index] = $line;
            }
        }

        $removed = [];
        foreach ($oldLines as $index => $line) {
            if (!array_key_exists($index, $lines)) {
                $removed[] = $index;
            }
        }

        if ($changed === [] && $removed === []) {
            return;
        }

        // Bedrock ignores customName changes for an existing score entry
        // (MCPE-143063). The old entry must be removed before the updated one
        // can be added again.
        $removeEntries = [];
        foreach ($changed as $index => $line) {
            if (array_key_exists($index, $oldLines)) {
                $removeEntries[] = $this->makeEntry($index, $oldLines[$index], $index + 1);
            }
        }
        foreach ($removed as $index) {
            $removeEntries[] = $this->makeEntry($index, $oldLines[$index], $index + 1);
        }

        if ($removeEntries !== []) {
            $packet = new SetScorePacket();
            $packet->type = SetScorePacket::TYPE_REMOVE;
            $packet->entries = $removeEntries;
            $session->sendDataPacket($packet);
        }

        if ($changed !== []) {
            $packet = new SetScorePacket();
            $packet->type = SetScorePacket::TYPE_CHANGE;
            foreach ($changed as $index => $line) {
                $packet->entries[] = $this->makeEntry($index, $line, $index + 1);
            }
            $session->sendDataPacket($packet);

            $this->plugin->debug(
                "Sent " . count($changed) . " changed line(s) to " . $player->getName()
            );
        }
    }

    private function makeEntry(int $id, string $customName, int $score): ScorePacketEntry {
        $entry = new ScorePacketEntry();
        $entry->objectiveName = self::OBJECTIVE;
        $entry->scoreboardId = $id;
        $entry->score = $score;
        $entry->type = ScorePacketEntry::TYPE_FAKE_PLAYER;
        $entry->customName = $customName;

        return $entry;
    }

    /**
     * Removes the scoreboard from a player's screen. The state is cleared even
     * when the packet cannot be sent (for example during quit).
     */
    public function hide(Player $player, bool $sendPacket = true): void {
        $key = strtolower($player->getName());
        $state = $this->states[$key] ?? null;
        if ($state === null) {
            return;
        }

        $board = $this->plugin->getRegistry()->getBoard($state["board"]);
        if ($board !== null) {
            (new ScoreboardHideEvent($player, $board))->call();
        }

        if ($sendPacket && $player->isOnline() && $player->isConnected()) {
            $packet = new RemoveObjectivePacket();
            $packet->objectiveName = self::OBJECTIVE;
            $player->getNetworkSession()->sendDataPacket($packet);
        }

        unset($this->states[$key]);
        $this->plugin->debug("Hid scoreboard from " . $player->getName());
    }

    public function isShown(Player $player): bool {
        return isset($this->states[strtolower($player->getName())]);
    }

    public function getBoardId(Player $player): ?string {
        return $this->states[strtolower($player->getName())]["board"] ?? null;
    }

    /**
     * @return array<int, string>
     */
    public function getDisplayedLines(Player $player): array {
        return $this->states[strtolower($player->getName())]["lines"] ?? [];
    }

    public function clearAll(): void {
        $this->states = [];
    }

    public function clearCache(string $playerName): void {
        unset($this->states[strtolower($playerName)]);
    }

    public function clearAllCache(): void {
        $this->clearAll();
    }
}
