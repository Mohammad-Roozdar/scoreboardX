<?php

declare(strict_types=1);

namespace ScoreboardX;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\scheduler\ClosureTask;
use pocketmine\scheduler\TaskHandler;
use pocketmine\utils\Config;
use pocketmine\utils\TextFormat as TF;
use ScoreboardX\command\ScoreboardCommand;
use ScoreboardX\listener\PlayerListener;
use ScoreboardX\task\UpdateCheckTask;
use ScoreboardX\util\Text;

class Main extends PluginBase {

    public const VERSION = "2.0.0";
    public const CONFIG_VERSION = 2;

    private const DEFAULT_MESSAGES = [
        "prefix" => "§8[§6ScoreboardX§8] §r",
        "no-permission" => "§cYou don't have permission to do that.",
        "player-only" => "§cOnly players can use this subcommand.",
        "player-not-found" => "§cPlayer '{player}' is not online.",
        "enabled" => "§aScoreboard enabled.",
        "disabled" => "§cScoreboard disabled.",
        "enabled-other" => "§aScoreboard enabled for §e{player}§a.",
        "disabled-other" => "§cScoreboard disabled for §e{player}§c.",
        "reloaded" => "§aConfiguration reloaded in §e{time}ms§a.",
        "reload-failed" => "§cReload failed: {error}",
        "board-not-found" => "§cUnknown board '{board}'. Use /scoreboard list.",
        "board-set" => "§aBoard for §e{player}§a set to §b{board}§a.",
        "board-reset" => "§aPreferences for §e{player}§a reset to auto.",
        "saved" => "§aPlayer preferences saved.",
        "debug-enabled" => "§eDebug mode enabled.",
        "debug-disabled" => "§eDebug mode disabled.",
        "update-available" => "§eA new ScoreboardX version is available: §a{latest} §7(current: {current}§7).",
        "list-header" => "§6§lScoreboardX §7- §f{count} board(s)",
        "list-item" => "§e{id} §7- priority §b{priority}§7, permission §b{permission}§7, lines §b{lines}",
        "info" => "§7Board: §b{board} §7| Enabled: §b{enabled} §7| Lines: §b{lines} §7| Slot: §b{slot}"
    ];

    private Config $config;
    private PlaceholderParser $parser;
    private ScoreboardRegistry $registry;
    private ScoreboardManager $manager;
    private PlayerSettings $settings;
    private ScoreboardCommand $commandHandler;
    private ?TaskHandler $updateTask = null;
    private int $tick = 0;
    private bool $debugEnabled = false;
    private bool $placeholderApi = false;
    private ?string $latestVersion = null;

    protected function onEnable(): void {
        $this->saveDefaultConfig();
        $this->config = $this->getConfig();
        $this->migrateConfig();

        $this->debugEnabled = (bool) $this->config->get("debug", false);

        $this->settings = new PlayerSettings($this);
        $this->parser = new PlaceholderParser($this);
        $this->registry = new ScoreboardRegistry($this);
        $this->registry->load();
        $this->manager = new ScoreboardManager($this, $this->parser);
        $this->commandHandler = new ScoreboardCommand($this);
        $this->placeholderApi = $this->detectPlaceholderAPI();

        $this->getServer()->getPluginManager()->registerEvents(new PlayerListener($this), $this);
        $this->startUpdateTask();

        foreach ($this->getServer()->getOnlinePlayers() as $player) {
            $this->refreshLater($player, 5);
        }

        $this->printBanner();

        if ((bool) $this->config->get("check-updates", true)) {
            $this->getServer()->getAsyncPool()->submitTask(new UpdateCheckTask(self::VERSION));
        }
    }

    protected function onDisable(): void {
        if (isset($this->manager)) {
            foreach ($this->getServer()->getOnlinePlayers() as $player) {
                $this->manager->hide($player, false);
            }
        }

        if ($this->updateTask !== null) {
            $this->updateTask->cancel();
            $this->updateTask = null;
        }

        if (isset($this->settings)) {
            $this->settings->save();
        }

        $this->getLogger()->info(TF::RED . "ScoreboardX disabled.");
    }

    private function startUpdateTask(): void {
        if ($this->updateTask !== null) {
            $this->updateTask->cancel();
            $this->updateTask = null;
        }

        $resolution = max(1, min(20, (int) $this->config->get("tick-resolution", 5)));
        $this->tick = 0;

        $this->updateTask = $this->getScheduler()->scheduleRepeatingTask(new ClosureTask(function () use ($resolution): void {
            $this->tick += $resolution;
            $this->processTick();
        }), $resolution);
    }

    private function processTick(): void {
        foreach ($this->getServer()->getOnlinePlayers() as $player) {
            if (!$player->isOnline()) {
                continue;
            }

            if (!$this->settings->isEnabled($player)) {
                if ($this->manager->isShown($player)) {
                    $this->manager->hide($player);
                }
                continue;
            }

            $board = $this->registry->resolveFor($player, $this->settings->getSelectedBoard($player));
            if ($board === null || ($board->isHiddenIfEmpty() && $board->getLines() === [])) {
                if ($this->manager->isShown($player)) {
                    $this->manager->hide($player);
                }
                continue;
            }

            $this->manager->tick($player, $board, $this->tick);
        }
    }

    /**
     * Immediately recalculates and draws the scoreboard for one player.
     */
    public function refreshPlayer(Player $player, bool $force = true): void {
        if (!$player->isOnline()) {
            return;
        }

        if (!$this->settings->isEnabled($player)) {
            $this->manager->hide($player);
            return;
        }

        $board = $this->registry->resolveFor($player, $this->settings->getSelectedBoard($player));
        if ($board === null || ($board->isHiddenIfEmpty() && $board->getLines() === [])) {
            $this->manager->hide($player);
            return;
        }

        $this->manager->tick($player, $board, $this->tick, $force);
    }

    public function refreshLater(Player $player, int $delayTicks): void {
        $this->getScheduler()->scheduleDelayedTask(new ClosureTask(function () use ($player): void {
            $this->refreshPlayer($player);
        }), max(1, $delayTicks));
    }

    public function onCommand(CommandSender $sender, Command $command, string $label, array $args): bool {
        return $this->commandHandler->execute($sender, $args);
    }

    public function reloadPluginConfig(): void {
        $this->reloadConfig();
        $this->config = $this->getConfig();
        $this->migrateConfig();
        $this->config = $this->getConfig();

        $this->debugEnabled = (bool) $this->config->get("debug", false);
        $this->registry->load();
        $this->placeholderApi = $this->detectPlaceholderAPI();

        foreach ($this->getServer()->getOnlinePlayers() as $player) {
            $this->manager->hide($player);
        }
        $this->manager->clearAll();

        $this->startUpdateTask();
    }

    private function migrateConfig(): void {
        $currentVersion = (int) $this->config->get("config-version", 1);
        if ($currentVersion >= self::CONFIG_VERSION) {
            return;
        }

        $resource = $this->getResource("config.yml");
        if (!is_resource($resource)) {
            return;
        }

        $raw = stream_get_contents($resource);
        fclose($resource);

        if (!is_string($raw) || $raw === "") {
            return;
        }

        $defaults = yaml_parse($raw);
        if (!is_array($defaults)) {
            return;
        }

        $user = $this->config->getAll();

        // Preserve a v1 config's root-level title/lines by wrapping them in a
        // v2 default board before the defaults are merged in.
        if (!isset($user["scoreboards"])) {
            $legacyTitle = $user["title"] ?? null;
            $legacyLines = $user["lines"] ?? null;

            if (is_string($legacyTitle)) {
                $legacyTitle = ["text" => $legacyTitle, "animated" => false, "frames" => []];
            } elseif (is_array($legacyTitle) && array_is_list($legacyTitle)) {
                // v1 stored the title as a list of frames.
                $legacyTitle = ["frames" => $legacyTitle];
            }

            if ($legacyTitle !== null || $legacyLines !== null) {
                $user["scoreboards"] = [
                    "default" => [
                        "priority" => 0,
                        "permission" => "",
                        "worlds" => [],
                        "update-interval" => $user["update-interval"] ?? 20,
                        "title" => is_array($legacyTitle) ? $legacyTitle : [],
                        "lines" => is_array($legacyLines) ? $legacyLines : []
                    ]
                ];
            }
        }

        $merged = $this->mergeDefaults($defaults, $user);
        $merged["config-version"] = self::CONFIG_VERSION;

        $this->config->setAll($merged);
        $this->config->save();

        $this->getLogger()->info("Config migrated from v" . $currentVersion . " to v" . self::CONFIG_VERSION . ".");
    }

    /**
     * Adds missing keys while preserving every user value. Lists are left
     * untouched so custom scoreboard lines are never overwritten.
     *
     * @param array<string, mixed> $defaults
     * @param array<string, mixed> $user
     * @return array<string, mixed>
     */
    private function mergeDefaults(array $defaults, array $user): array {
        foreach ($defaults as $key => $value) {
            if (!array_key_exists($key, $user)) {
                $user[$key] = $value;
                continue;
            }

            if (
                is_array($value)
                && is_array($user[$key])
                && $this->isAssoc($value)
                && $this->isAssoc($user[$key])
            ) {
                if ($key === "scoreboards") {
                    // Only add missing settings to boards the user already has;
                    // never inject the example/default boards into a custom config.
                    foreach ($user[$key] as $boardId => $boardData) {
                        if (
                            is_string($boardId)
                            && is_array($boardData)
                            && isset($value[$boardId])
                            && is_array($value[$boardId])
                        ) {
                            $user[$key][$boardId] = $this->mergeDefaults($value[$boardId], $boardData);
                        }
                    }
                    continue;
                }

                $user[$key] = $this->mergeDefaults($value, $user[$key]);
            }
        }

        return $user;
    }

    private function isAssoc(array $array): bool {
        if ($array === []) {
            return false;
        }

        return array_keys($array) !== range(0, count($array) - 1);
    }

    public function getPluginConfig(): Config {
        return $this->config;
    }

    public function getParser(): PlaceholderParser {
        return $this->parser;
    }

    public function getRegistry(): ScoreboardRegistry {
        return $this->registry;
    }

    public function getManager(): ScoreboardManager {
        return $this->manager;
    }

    public function getSettings(): PlayerSettings {
        return $this->settings;
    }

    public function getLineSeparator(): string {
        return (string) $this->config->get("line-separator", "§7§m----------------");
    }

    public function isPlaceholderAPIEnabled(): bool {
        return $this->placeholderApi;
    }

    private function detectPlaceholderAPI(): bool {
        if (!(bool) $this->config->get("use-placeholder-api", true)) {
            return false;
        }

        foreach ([
            "CortexPE\\PlaceholderAPI\\PlaceholderAPI",
            "NetherByte\\PlaceholderAPI\\PlaceholderAPI",
            "Nozell\\PlaceholderAPI\\PlaceholderAPI"
        ] as $class) {
            if (class_exists($class)) {
                return true;
            }
        }

        return false;
    }

    public function isDebug(): bool {
        return $this->debugEnabled;
    }

    public function setDebug(bool $debug): void {
        $this->debugEnabled = $debug;
    }

    public function debug(string $message): void {
        if ($this->debugEnabled) {
            $this->getLogger()->info(TF::GRAY . "[DEBUG] " . $message);
        }
    }

    public function getLatestVersion(): ?string {
        return $this->latestVersion;
    }

    public function handleUpdateResult(mixed $result): void {
        if (!is_string($result)) {
            return;
        }

        $version = ltrim(trim($result), "vV");
        if ($version === "" || preg_match('/^\d+(\.\d+)*$/', $version) !== 1) {
            return;
        }

        $this->latestVersion = $version;

        if (version_compare($version, self::VERSION, ">")) {
            $this->getLogger()->warning("A new ScoreboardX version is available: v" . $version . " (current: v" . self::VERSION . ").");
        } else {
            $this->getLogger()->info("ScoreboardX is up to date.");
        }
    }

    public function notifyUpdate(Player $player): void {
        if (
            $this->latestVersion !== null
            && version_compare($this->latestVersion, self::VERSION, ">")
            && $player->hasPermission("scoreboardx.admin")
        ) {
            $player->sendMessage($this->getMessage("update-available", [
                "{latest}" => $this->latestVersion,
                "{current}" => self::VERSION
            ]));
        }
    }

    /**
     * @param array<string, string> $replacements
     */
    public function getMessage(string $key, array $replacements = []): string {
        $messages = $this->config->get("messages", []);
        $messages = is_array($messages) ? $messages : [];

        $template = $messages[$key] ?? self::DEFAULT_MESSAGES[$key] ?? $key;
        $prefix = $messages["prefix"] ?? self::DEFAULT_MESSAGES["prefix"];

        if (!is_string($template)) {
            $template = self::DEFAULT_MESSAGES[$key] ?? $key;
        }
        if (!is_string($prefix)) {
            $prefix = self::DEFAULT_MESSAGES["prefix"];
        }

        $replacements = ["{prefix}" => $prefix] + $replacements;
        return Text::colorize(strtr($template, $replacements));
    }

    private function printBanner(): void {
        $logger = $this->getLogger();
        $logger->info(TF::GOLD . "§l§m--------------------------------");
        $logger->info(TF::GOLD . "§lScoreboardX §fv" . self::VERSION);
        $logger->info(TF::WHITE . "Boards: §b" . count($this->registry->getAll()));
        $logger->info(TF::WHITE . "PlaceholderAPI: §b" . ($this->placeholderApi ? "enabled" : "disabled"));
        $logger->info(TF::WHITE . "Author: §bMohammad");
        $logger->info(TF::WHITE . "Download: §ahttps://github.com/Mohammad-Roozdar/scoreboardX");
        $logger->info(TF::GOLD . "§l§m--------------------------------");
    }
}
