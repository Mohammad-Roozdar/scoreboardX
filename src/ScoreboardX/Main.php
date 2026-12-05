<?php

declare(strict_types=1);

namespace ScoreboardX;

use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\resourcepacks\ZippedResourcePack;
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
    public const CONFIG_VERSION = 3;

    private const PACK_UUID = "e6b7f4d2-6c1a-4a9f-8b3e-5d2c1a0f9e8d";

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
    private bool $noScorePackActive = false;
    private ?string $latestVersion = null;
    private ?string $latestUrl = null;
    /** @var array<string, int> */
    private array $lastErrors = [];

    protected function onEnable(): void {
        $this->saveDefaultConfig();
        $this->config = $this->getConfig();
        $this->migrateConfig();
        $this->config = $this->getConfig();
        $this->warnAboutWrongConfigPath();

        $this->debugEnabled = (bool) $this->config->get("debug", false);

        $this->settings = new PlayerSettings($this);
        $this->parser = new PlaceholderParser($this);
        $this->registry = new ScoreboardRegistry($this);
        $this->registry->load();
        $this->manager = new ScoreboardManager($this, $this->parser);
        $this->commandHandler = new ScoreboardCommand($this);
        $this->placeholderApi = $this->detectPlaceholderAPI();
        $this->syncNoScorePack();

        $this->getServer()->getPluginManager()->registerEvents(new PlayerListener($this), $this);
        $this->startUpdateTask();

        foreach ($this->getServer()->getOnlinePlayers() as $player) {
            $this->refreshLater($player, 5);
        }

        $this->printBanner();
        $this->checkForUpdates();
    }

    protected function onDisable(): void {
        if (isset($this->manager)) {
            foreach ($this->getServer()->getOnlinePlayers() as $player) {
                $this->manager->hide($player, false);
            }
        }

        $this->unregisterNoScorePack();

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
        try {
            foreach ($this->getServer()->getOnlinePlayers() as $player) {
                try {
                    $this->tickPlayer($player);
                } catch (\Throwable $e) {
                    $this->reportPlayerError($player, $e);
                }
            }
        } catch (\Throwable $e) {
            // The repeating task must never die because of one bad tick.
            $this->getLogger()->error("Scoreboard tick failed: " . $e->getMessage());
            if ($this->debugEnabled) {
                $this->getLogger()->debug($e->getTraceAsString());
            }
        }
    }

    private function tickPlayer(Player $player): void {
        if (!$player->isOnline()) {
            return;
        }

        if (!$this->settings->isEnabled($player)) {
            if ($this->manager->isShown($player)) {
                $this->manager->hide($player);
            }
            return;
        }

        $board = $this->registry->resolveFor($player, $this->settings->getSelectedBoard($player));
        if ($board === null || ($board->isHiddenIfEmpty() && $board->getLines() === [])) {
            if ($this->manager->isShown($player)) {
                $this->manager->hide($player);
            }
            return;
        }

        $this->manager->tick($player, $board, $this->tick);
    }

    /**
     * Immediately recalculates and draws the scoreboard for one player.
     */
    public function refreshPlayer(Player $player, bool $force = true): void {
        if (!$player->isOnline()) {
            return;
        }

        try {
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
        } catch (\Throwable $e) {
            $this->reportPlayerError($player, $e);
        }
    }

    private function reportPlayerError(Player $player, \Throwable $e): void {
        $key = strtolower($player->getName()) . "|" . $e->getMessage();
        $now = time();
        if (($this->lastErrors[$key] ?? 0) > $now - 30) {
            return;
        }
        $this->lastErrors[$key] = $now;

        $this->getLogger()->error(
            "Scoreboard update failed for " . $player->getName() . ": " . $e->getMessage()
        );
        if ($this->debugEnabled) {
            $this->getLogger()->debug($e->getTraceAsString());
        }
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

        $players = $this->getServer()->getOnlinePlayers();
        $this->syncNoScorePack();
        foreach ($players as $player) {
            $this->manager->hide($player);
        }
        $this->manager->clearAll();

        $this->startUpdateTask();
        foreach ($players as $player) {
            $this->refreshLater($player, 1);
        }

        $this->checkForUpdates();

        $this->getLogger()->info(
            "Config reloaded from " . $this->getConfigPath()
            . " (" . count($this->registry->getAll()) . " board(s), "
            . count($players) . " player(s) refreshed)."
        );
    }

    private function checkForUpdates(): void {
        if ((bool) $this->config->get("check-updates", true)) {
            $this->getServer()->getAsyncPool()->submitTask(new UpdateCheckTask(self::VERSION));
        }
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

        // v3 lowered max-line-length because 60 characters are cut off by the
        // Bedrock client. Only migrate the exact old default; custom values are
        // left alone.
        if (
            array_key_exists("max-line-length", $merged)
            && is_numeric($merged["max-line-length"])
            && (int) $merged["max-line-length"] === 60
        ) {
            $merged["max-line-length"] = 32;
            $this->getLogger()->info(
                "Lowered max-line-length from 60 to 32 to prevent client-side \"...\" truncation. "
                . "Change it in config.yml if you want longer lines."
            );
        }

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

    public function getConfigPath(): string {
        return $this->getDataFolder() . "config.yml";
    }

    /**
     * PMMP can use either plugins/ScoreboardX/ or plugin_data/ScoreboardX/,
     * depending on the plugins.legacy-data-dir setting. Point users at the
     * file that is actually loaded instead of letting them edit a stale copy.
     */
    private function warnAboutWrongConfigPath(): void {
        $actual = $this->getConfigPath();
        $dataPath = $this->getServer()->getDataPath();

        $alternatives = [
            $dataPath . "plugins" . DIRECTORY_SEPARATOR . "ScoreboardX" . DIRECTORY_SEPARATOR . "config.yml",
            $dataPath . "plugin_data" . DIRECTORY_SEPARATOR . "ScoreboardX" . DIRECTORY_SEPARATOR . "config.yml"
        ];

        foreach ($alternatives as $candidate) {
            if ($candidate === $actual || !is_file($candidate)) {
                continue;
            }

            $this->getLogger()->warning(
                "Found another ScoreboardX config at " . $candidate
                . " but the active config is " . $actual . ". Edit the active file only."
            );
        }
    }

    public function isNoScorePackActive(): bool {
        return $this->noScorePackActive;
    }

    public function getLatestUrl(): ?string {
        return $this->latestUrl;
    }

    /**
     * Registers (or removes) the bundled resource pack that hides the red
     * score numbers. Bedrock always renders the score column otherwise; there
     * is no server-side packet that can hide it.
     */
    private function syncNoScorePack(): void {
        try {
            $this->syncNoScorePackInternal();
        } catch (\Throwable $e) {
            $this->noScorePackActive = false;
            $this->getLogger()->warning(
                "Could not synchronise the no-score-numbers resource pack: " . $e->getMessage()
            );
        }
    }

    private function syncNoScorePackInternal(): void {
        $manager = $this->getServer()->getResourcePackManager();

        $stack = [];
        $removed = false;
        foreach ($manager->getResourceStack() as $pack) {
            if (strtolower($pack->getPackId()) === self::PACK_UUID) {
                $removed = true;
                continue;
            }
            $stack[] = $pack;
        }

        $enabled = (bool) $this->config->get("hide-score-numbers", true);
        $added = false;

        // Remove the old pack before rebuilding its file. On Windows an open
        // pack file can block overwriting it.
        if ($removed) {
            $manager->setResourceStack($stack);
        }

        if ($enabled) {
            $path = $this->buildNoScorePack();
            if ($path !== null) {
                try {
                    // First in the stack = highest priority, so another pack
                    // cannot accidentally bring the score numbers back.
                    array_unshift($stack, new ZippedResourcePack($path));
                    $added = true;
                } catch (\Throwable $e) {
                    $this->getLogger()->warning(
                        "Could not register the no-score-numbers resource pack: " . $e->getMessage()
                    );
                }
            }
        }

        if ($added) {
            $manager->setResourceStack($stack);
        }

        $wasActive = $this->noScorePackActive;
        $this->noScorePackActive = $enabled && $added;

        if ($wasActive !== $this->noScorePackActive) {
            $this->getLogger()->info(
                "No-score-numbers resource pack " . ($this->noScorePackActive ? "enabled" : "disabled") . "."
            );
            if ($this->noScorePackActive && $this->getServer()->getOnlinePlayers() !== []) {
                $this->getLogger()->warning(
                    "Players who are already online must reconnect before the resource pack is applied."
                );
            }
        }
    }

    private function buildNoScorePack(): ?string {
        $directory = $this->getDataFolder() . "resource_packs";
        if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
            $this->getLogger()->warning("Could not create resource pack directory: " . $directory);
            return null;
        }

        $files = ["manifest.json", "ui/scoreboards.json"];
        $contents = [];

        foreach ($files as $file) {
            $stream = $this->getResource("pack/" . $file);
            if (!is_resource($stream)) {
                $this->getLogger()->warning("Missing bundled resource pack file: " . $file);
                return null;
            }

            $data = stream_get_contents($stream);
            fclose($stream);

            if (!is_string($data)) {
                $this->getLogger()->warning("Could not read bundled resource pack file: " . $file);
                return null;
            }

            $contents[$file] = $data;
        }

        // Content-based name: the pack is rebuilt only when its files change,
        // and an old file handle can never block an in-place overwrite.
        $hash = substr(sha1(implode("\0", $contents)), 0, 10);
        $path = $directory . DIRECTORY_SEPARATOR . "ScoreboardX-NoScoreNumbers-" . $hash . ".mcpack";

        if (is_file($path)) {
            try {
                $existing = new ZippedResourcePack($path);
                unset($existing);
                return $path;
            } catch (\Throwable) {
                @unlink($path);
            }
        }

        try {
            $zip = new \ZipArchive();
            $result = $zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            if ($result !== true) {
                throw new \RuntimeException("ZipArchive error " . $result);
            }

            foreach ($contents as $file => $data) {
                if (!$zip->addFromString($file, $data)) {
                    $zip->close();
                    throw new \RuntimeException("Could not add " . $file . " to the resource pack");
                }
            }

            $zip->close();
            return $path;
        } catch (\Throwable $e) {
            $this->getLogger()->warning("Could not build the no-score-numbers resource pack: " . $e->getMessage());
            return null;
        }
    }

    private function unregisterNoScorePack(): void {
        try {
            $manager = $this->getServer()->getResourcePackManager();

            $stack = [];
            $changed = false;
            foreach ($manager->getResourceStack() as $pack) {
                if (strtolower($pack->getPackId()) === self::PACK_UUID) {
                    $changed = true;
                    continue;
                }
                $stack[] = $pack;
            }

            if ($changed) {
                $manager->setResourceStack($stack);
            }
        } catch (\Throwable $e) {
            $this->getLogger()->warning(
                "Could not remove the no-score-numbers resource pack: " . $e->getMessage()
            );
        }

        $this->noScorePackActive = false;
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
        $tag = "";
        $name = "";
        $url = null;

        if (is_array($result)) {
            $tag = is_string($result["tag"] ?? null) ? $result["tag"] : "";
            $name = is_string($result["name"] ?? null) ? $result["name"] : "";
            $url = is_string($result["url"] ?? null) ? $result["url"] : null;
        } elseif (is_string($result)) {
            // Backwards compatible with the old task that returned a tag only.
            $tag = $result;
        }

        if ($tag === "" && $name === "") {
            $this->debug("Update check returned no version information.");
            return;
        }

        $tagVersion = $tag !== "" ? $this->extractVersion($tag) : null;
        $nameVersion = $name !== "" ? $this->extractVersion($name) : null;

        $version = $tagVersion;
        if ($nameVersion !== null && ($version === null || version_compare($nameVersion, $version, ">"))) {
            $version = $nameVersion;
        }

        if ($version === null) {
            $this->debug(
                "Could not parse a version from the update response (tag: '"
                . $tag . "', name: '" . $name . "')."
            );
            return;
        }

        $this->latestVersion = $version;
        $this->latestUrl = $url;

        if (version_compare($version, self::VERSION, ">")) {
            $this->getLogger()->warning("A new ScoreboardX version is available: v" . $version . " (current: v" . self::VERSION . ").");
            if ($url !== null && $url !== "") {
                $this->getLogger()->info("Download: " . $url);
            }
        } else {
            $this->getLogger()->info(
                "ScoreboardX is up to date (latest: v" . $version . ", current: v" . self::VERSION . ")."
            );
        }
    }

    /**
     * Normalises release tags such as "v2", "ScoreboardX_V2" and
     * "Scoreboard V2.0.0" to a comparable "2.0.0" version.
     */
    private function extractVersion(string $value): ?string {
        if (preg_match('/(\d+(?:\.\d+){0,3})/', $value, $matches) !== 1) {
            return null;
        }

        $parts = array_map("intval", explode(".", $matches[1]));
        while (count($parts) < 3) {
            $parts[] = 0;
        }

        return $parts[0] . "." . $parts[1] . "." . $parts[2];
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
            if ($this->latestUrl !== null && $this->latestUrl !== "") {
                $player->sendMessage("§7Download: §a" . $this->latestUrl);
            }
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
        $logger->info(TF::WHITE . "Config: §b" . $this->getConfigPath());
        $logger->info(TF::WHITE . "Boards: §b" . count($this->registry->getAll()));
        $logger->info(TF::WHITE . "No-score pack: §b" . ($this->noScorePackActive ? "enabled" : "disabled"));
        $logger->info(TF::WHITE . "PlaceholderAPI: §b" . ($this->placeholderApi ? "enabled" : "disabled"));
        $logger->info(TF::WHITE . "Author: §bMohammad");
        $logger->info(TF::WHITE . "Download: §ahttps://github.com/Mohammad-Roozdar/scoreboardX");
        $logger->info(TF::GOLD . "§l§m--------------------------------");
    }
}
