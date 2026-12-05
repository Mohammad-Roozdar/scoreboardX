<?php

declare(strict_types=1);

namespace ScoreboardX\command;

use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use ScoreboardX\Main;
use ScoreboardX\util\Text;

/**
 * /scoreboard and its subcommands.
 */
final class ScoreboardCommand {

    public function __construct(private Main $plugin) {
    }

    public function execute(CommandSender $sender, array $args): bool {
        if (!$sender->hasPermission("scoreboardx.command")) {
            $sender->sendMessage($this->plugin->getMessage("no-permission"));
            return true;
        }

        $sub = strtolower($args[0] ?? "help");

        switch ($sub) {
            case "help":
            case "?":
                $this->sendHelp($sender);
                break;

            case "on":
                $this->changeEnabled($sender, $args, true);
                break;

            case "off":
                $this->changeEnabled($sender, $args, false);
                break;

            case "toggle":
                $this->toggle($sender, $args);
                break;

            case "reload":
                if (!$this->requireAdmin($sender)) {
                    break;
                }
                $start = microtime(true);
                try {
                    $this->plugin->reloadPluginConfig();
                    $elapsed = round((microtime(true) - $start) * 1000, 1);
                    $sender->sendMessage($this->plugin->getMessage("reloaded", ["{time}" => (string) $elapsed]));
                    $sender->sendMessage(
                        "§7Config: §f" . $this->plugin->getConfigPath()
                        . " §7(" . count($this->plugin->getRegistry()->getAll()) . " board(s))"
                    );
                } catch (\Throwable $e) {
                    $this->plugin->getLogger()->error("Reload failed: " . $e->getMessage());
                    $sender->sendMessage($this->plugin->getMessage("reload-failed", ["{error}" => $e->getMessage()]));
                }
                break;

            case "version":
                $this->sendVersion($sender);
                break;

            case "list":
                if (!$this->requireAdmin($sender)) {
                    break;
                }
                $this->sendList($sender);
                break;

            case "info":
                $this->sendInfo($sender, $args);
                break;

            case "set":
                if (!$this->requireAdmin($sender)) {
                    break;
                }
                $this->setBoard($sender, $args);
                break;

            case "reset":
                if (!$this->requireAdmin($sender)) {
                    break;
                }
                $this->resetBoard($sender, $args);
                break;

            case "save":
                if (!$this->requireAdmin($sender)) {
                    break;
                }
                $this->plugin->getSettings()->save();
                $sender->sendMessage($this->plugin->getMessage("saved"));
                break;

            case "debug":
                if (!$this->requireAdmin($sender)) {
                    break;
                }
                $enabled = !$this->plugin->isDebug();
                $this->plugin->setDebug($enabled);
                $sender->sendMessage($this->plugin->getMessage($enabled ? "debug-enabled" : "debug-disabled"));
                break;

            default:
                $sender->sendMessage("§cUnknown subcommand '§e" . $sub . "§c'.");
                $this->sendHelp($sender);
                break;
        }

        return true;
    }

    private function requireAdmin(CommandSender $sender): bool {
        if (!$sender->hasPermission("scoreboardx.admin")) {
            $sender->sendMessage($this->plugin->getMessage("no-permission"));
            return false;
        }

        return true;
    }

    private function resolveTarget(CommandSender $sender, array $args, int $index): ?Player {
        $name = $args[$index] ?? null;

        if (is_string($name) && trim($name) !== "") {
            $target = $this->plugin->getServer()->getPlayerByPrefix($name);
            if ($target === null) {
                $sender->sendMessage($this->plugin->getMessage("player-not-found", ["{player}" => $name]));
                return null;
            }

            if (
                $target !== $sender
                && !$sender->hasPermission("scoreboardx.others")
                && !$sender->hasPermission("scoreboardx.admin")
            ) {
                $sender->sendMessage($this->plugin->getMessage("no-permission"));
                return null;
            }

            return $target;
        }

        if ($sender instanceof Player) {
            return $sender;
        }

        $sender->sendMessage($this->plugin->getMessage("player-only"));
        return null;
    }

    private function changeEnabled(CommandSender $sender, array $args, bool $enabled): void {
        $target = $this->resolveTarget($sender, $args, 1);
        if ($target === null) {
            return;
        }

        $this->applyEnabled($sender, $target, $enabled);
    }

    private function toggle(CommandSender $sender, array $args): void {
        $target = $this->resolveTarget($sender, $args, 1);
        if ($target === null) {
            return;
        }

        $this->applyEnabled($sender, $target, !$this->plugin->getSettings()->isEnabled($target));
    }

    private function applyEnabled(CommandSender $sender, Player $target, bool $enabled): void {
        $this->plugin->getSettings()->setEnabled($target, $enabled);

        if ($enabled) {
            $this->plugin->refreshPlayer($target);
            $target->sendMessage($this->plugin->getMessage("enabled"));
        } else {
            $this->plugin->getManager()->hide($target);
            $target->sendMessage($this->plugin->getMessage("disabled"));
        }

        if ($sender !== $target) {
            $sender->sendMessage($this->plugin->getMessage($enabled ? "enabled-other" : "disabled-other", [
                "{player}" => $target->getName()
            ]));
        }
    }

    private function sendVersion(CommandSender $sender): void {
        $latest = $this->plugin->getLatestVersion();

        if ($latest === null) {
            $latestText = "§7not checked yet";
        } elseif (version_compare($latest, Main::VERSION, ">")) {
            $latestText = "§e" . $latest . " §c(update available)";
        } else {
            $latestText = "§a" . $latest . " §7(up to date)";
        }

        $sender->sendMessage("§6§l§m--------------------------------");
        $sender->sendMessage("§6§lScoreboardX §fv" . Main::VERSION);
        $sender->sendMessage("§7Latest: " . $latestText);
        $sender->sendMessage("§7Config: §f" . $this->plugin->getConfigPath());
        $sender->sendMessage("§7Boards: §b" . count($this->plugin->getRegistry()->getAll()));
        $sender->sendMessage("§7No-score pack: §b" . ($this->plugin->isNoScorePackActive() ? "enabled" : "disabled"));
        $sender->sendMessage("§7PlaceholderAPI: §b" . ($this->plugin->isPlaceholderAPIEnabled() ? "enabled" : "disabled"));
        $sender->sendMessage("§7Debug: §b" . ($this->plugin->isDebug() ? "on" : "off"));
        $sender->sendMessage("§6§l§m--------------------------------");
    }

    private function sendList(CommandSender $sender): void {
        $boards = $this->plugin->getRegistry()->getAll();
        $sender->sendMessage($this->plugin->getMessage("list-header", ["{count}" => (string) count($boards)]));

        foreach ($boards as $board) {
            $sender->sendMessage($this->plugin->getMessage("list-item", [
                "{id}" => $board->getId(),
                "{priority}" => (string) $board->getPriority(),
                "{permission}" => $board->getPermission() === "" ? "none" : $board->getPermission(),
                "{lines}" => (string) min(count($board->getLines()), $board->getMaxLines())
            ]));
        }
    }

    private function sendInfo(CommandSender $sender, array $args): void {
        $target = $this->resolveTarget($sender, $args, 1);
        if ($target === null) {
            return;
        }

        $board = $this->plugin->getRegistry()->resolveFor(
            $target,
            $this->plugin->getSettings()->getSelectedBoard($target)
        );

        $sender->sendMessage($this->plugin->getMessage("info", [
            "{player}" => $target->getName(),
            "{board}" => $this->plugin->getManager()->getBoardId($target) ?? ($board?->getId() ?? "none"),
            "{enabled}" => Text::yesNo($this->plugin->getSettings()->isEnabled($target)),
            "{lines}" => (string) count($this->plugin->getManager()->getDisplayedLines($target)),
            "{slot}" => $board?->getDisplaySlot() ?? "none"
        ]));
    }

    private function setBoard(CommandSender $sender, array $args): void {
        if (!isset($args[1], $args[2])) {
            $sender->sendMessage("§eUsage: /scoreboard set <player> <board|auto>");
            return;
        }

        $target = $this->resolveTarget($sender, $args, 1);
        if ($target === null) {
            return;
        }

        $boardArg = strtolower(trim($args[2]));
        $boardId = in_array($boardArg, ["auto", "none"], true) ? null : $boardArg;

        if ($boardId !== null && $this->plugin->getRegistry()->getBoard($boardId) === null) {
            $sender->sendMessage($this->plugin->getMessage("board-not-found", ["{board}" => $boardArg]));
            return;
        }

        $this->plugin->getSettings()->setSelectedBoard($target, $boardId);
        $this->plugin->refreshPlayer($target);

        $sender->sendMessage($this->plugin->getMessage("board-set", [
            "{player}" => $target->getName(),
            "{board}" => $boardId ?? "auto"
        ]));
    }

    private function resetBoard(CommandSender $sender, array $args): void {
        $target = $this->resolveTarget($sender, $args, 1);
        if ($target === null) {
            return;
        }

        $this->plugin->getSettings()->reset($target);
        $this->plugin->refreshPlayer($target);
        $sender->sendMessage($this->plugin->getMessage("board-reset", ["{player}" => $target->getName()]));
    }

    private function sendHelp(CommandSender $sender): void {
        $sender->sendMessage("§6§lScoreboardX §7v" . Main::VERSION);
        $sender->sendMessage("§e/scoreboard help §7- Show this help");
        $sender->sendMessage("§e/scoreboard on [player] §7- Enable the scoreboard");
        $sender->sendMessage("§e/scoreboard off [player] §7- Disable the scoreboard");
        $sender->sendMessage("§e/scoreboard toggle [player] §7- Toggle the scoreboard");
        $sender->sendMessage("§e/scoreboard info [player] §7- Show current board info");
        $sender->sendMessage("§e/scoreboard version §7- Show plugin information");

        if ($sender->hasPermission("scoreboardx.admin")) {
            $sender->sendMessage("§e/scoreboard reload §7- Reload config.yml");
            $sender->sendMessage("§e/scoreboard list §7- List all boards");
            $sender->sendMessage("§e/scoreboard set <player> <board|auto> §7- Force a board");
            $sender->sendMessage("§e/scoreboard reset [player] §7- Reset player preferences");
            $sender->sendMessage("§e/scoreboard save §7- Save player preferences");
            $sender->sendMessage("§e/scoreboard debug §7- Toggle debug logging");
        }

        $sender->sendMessage("§7Aliases: §f/sb§7, §f/score");
    }
}
