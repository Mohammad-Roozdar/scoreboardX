<?php

declare(strict_types=1);

namespace ScoreboardX;

use pocketmine\player\Player;
use pocketmine\Server;
use ScoreboardX\util\Text;

/**
 * Resolves all built-in {placeholders} and optionally forwards the result to
 * PlaceholderAPI when that plugin is installed.
 */
final class PlaceholderParser {

    private const DEVICE_NAMES = [
        0 => "Unknown",
        1 => "Android",
        2 => "iOS",
        3 => "macOS",
        4 => "FireOS",
        5 => "GearVR",
        6 => "Hololens",
        7 => "Windows",
        8 => "Windows Phone",
        9 => "Dedicated",
        10 => "tvOS",
        11 => "PlayStation",
        12 => "Nintendo",
        13 => "Xbox",
        14 => "Windows MR",
        15 => "Amazon"
    ];

    public function __construct(private Main $plugin) {
    }

    public function parse(string $text, Player $player, ?Scoreboard $board = null): string {
        if ($text === "") {
            return "";
        }

        $server = Server::getInstance();
        $config = $this->plugin->getPluginConfig();

        $colors = $config->get("colors", []);
        $colors = is_array($colors) ? $colors : [];
        $good = (string) ($colors["good"] ?? "§a");
        $medium = (string) ($colors["medium"] ?? "§e");
        $bad = (string) ($colors["bad"] ?? "§c");
        $neutral = (string) ($colors["neutral"] ?? "§7");
        $barFilled = (string) ($colors["bar-filled"] ?? "§a|");
        $barEmpty = (string) ($colors["bar-empty"] ?? "§7|");

        $ping = $player->getNetworkSession()->getPing() ?? 0;
        $pingGood = (int) $config->get("ping-good", 60);
        $pingMedium = (int) $config->get("ping-medium", 150);
        $pingColor = $ping <= $pingGood ? $good : ($ping <= $pingMedium ? $medium : $bad);

        $tps = $server->getTicksPerSecond();
        $tpsGood = (float) $config->get("tps-good", 18.0);
        $tpsMedium = (float) $config->get("tps-medium", 14.0);
        $tpsColor = $tps >= $tpsGood ? $good : ($tps >= $tpsMedium ? $medium : $bad);

        $online = count($server->getOnlinePlayers());
        $max = $server->getMaxPlayers();
        $onlinePercent = $max > 0 ? (int) round($online / $max * 100) : 0;

        $session = $player->getNetworkSession();
        $position = $player->getLocation();
        $world = $player->getWorld();
        $user = $player->getPlayerInfo()->getExtraData();
        $deviceId = isset($user["DeviceOS"]) ? (int) $user["DeviceOS"] : -1;

        $health = $player->getHealth();
        $maxHealth = $player->getMaxHealth();
        $food = $player->getHungerManager()->getFood();
        $maxFood = $player->getHungerManager()->getMaxFood();
        $xpLevel = $player->getXpManager()->getXpLevel();
        $xpProgress = $player->getXpManager()->getXpProgress();

        $barLength = max(1, min(40, (int) $config->get("bar-length", 10)));
        $playersLimit = max(1, (int) $config->get("players-list-limit", 15));

        $names = [];
        foreach ($server->getOnlinePlayers() as $onlinePlayer) {
            $names[] = $onlinePlayer->getName();
        }
        $hiddenPlayers = max(0, count($names) - $playersLimit);
        if ($hiddenPlayers > 0) {
            $names = array_slice($names, 0, $playersLimit);
            $names[] = "+" . $hiddenPlayers . " more";
        }

        $memory = memory_get_usage(true);
        $memoryLimit = $this->getMemoryLimit();
        $memoryPercent = $memoryLimit > 0 ? (int) round($memory / $memoryLimit * 100) : 0;

        $uptime = max(0, time() - (int) $server->getStartTime());

        $replacements = [
            "{player}" => $player->getName(),
            "{name}" => $player->getName(),
            "{display_name}" => $player->getDisplayName(),
            "{uuid}" => $player->getUniqueId()->toString(),
            "{xuid}" => $player->getXuid(),
            "{ip}" => $session->getIp(),
            "{locale}" => $player->getLocale(),
            "{device}" => self::DEVICE_NAMES[$deviceId] ?? "Unknown (" . $deviceId . ")",
            "{device_id}" => (string) $deviceId,
            "{device_model}" => (string) ($user["DeviceModel"] ?? "Unknown"),

            "{online}" => (string) $online,
            "{max}" => (string) $max,
            "{online_percent}" => $onlinePercent . "%",
            "{players}" => implode(", ", $names),
            "{server_name}" => (string) $config->get("server-name", "PocketMine-MP"),
            "{motd}" => (string) $config->get("motd", ""),

            "{ping}" => $pingColor . $ping,
            "{ping_raw}" => (string) $ping,
            "{ping_symbol}" => $pingColor . "●",
            "{ping_bar}" => Text::bar($ping, max(1, $pingMedium * 2), $barLength, $barFilled, $barEmpty),

            "{world}" => $world->getDisplayName(),
            "{world_folder}" => $world->getFolderName(),
            "{world_players}" => (string) count($world->getPlayers()),
            "{world_entities}" => (string) count($world->getEntities()),
            "{world_time}" => (string) $world->getTime(),
            "{x}" => (string) round($position->getX()),
            "{y}" => (string) round($position->getY()),
            "{z}" => (string) round($position->getZ()),
            "{floor_x}" => (string) ((int) floor($position->getX())),
            "{floor_y}" => (string) ((int) floor($position->getY())),
            "{floor_z}" => (string) ((int) floor($position->getZ())),
            "{chunk_x}" => (string) ((int) floor($position->getX() / 16)),
            "{chunk_z}" => (string) ((int) floor($position->getZ() / 16)),
            "{yaw}" => (string) round($position->getYaw(), 1),
            "{pitch}" => (string) round($position->getPitch(), 1),
            "{direction}" => $this->getDirection($position->getYaw()),

            "{tps}" => $tpsColor . round($tps, 1),
            "{tps_raw}" => (string) round($tps, 1),
            "{tps_avg}" => (string) round($server->getTicksPerSecondAverage(), 1),
            "{tick_usage}" => (string) round($server->getTickUsage(), 1),
            "{tick_usage_avg}" => (string) round($server->getTickUsageAverage(), 1),
            "{load}" => (string) round($server->getTickUsage(), 1) . "%",
            "{memory}" => Text::formatBytes($memory),
            "{memory_peak}" => Text::formatBytes(memory_get_peak_usage(true)),
            "{memory_max}" => $memoryLimit > 0 ? Text::formatBytes($memoryLimit) : "unlimited",
            "{memory_percent}" => $memoryPercent . "%",
            "{uptime}" => Text::formatDuration($uptime),

            "{time}" => date((string) $config->get("time-format", "H:i:s")),
            "{date}" => date((string) $config->get("date-format", "Y/m/d")),
            "{datetime}" => date((string) $config->get("date-format", "Y/m/d") . " " . (string) $config->get("time-format", "H:i:s")),
            "{timestamp}" => (string) time(),

            "{health}" => (string) round($health, 1),
            "{max_health}" => (string) $maxHealth,
            "{health_bar}" => Text::bar($health, max(0.1, (float) $maxHealth), $barLength, $barFilled, $barEmpty),
            "{food}" => (string) round($food, 1),
            "{max_food}" => (string) round($maxFood, 1),
            "{food_bar}" => Text::bar($food, max(0.1, $maxFood), $barLength, $barFilled, $barEmpty),
            "{xp_level}" => (string) $xpLevel,
            "{level}" => (string) $xpLevel,
            "{xp_progress}" => (string) ((int) round($xpProgress * 100)) . "%",
            "{xp_bar}" => Text::bar($xpProgress, 1.0, $barLength, $barFilled, $barEmpty),

            "{gamemode}" => $player->getGamemode()->getEnglishName(),
            "{is_op}" => Text::yesNo($server->isOp($player->getName())),
            "{flying}" => Text::yesNo($player->isFlying()),
            "{sneaking}" => Text::yesNo($player->isSneaking()),
            "{sprinting}" => Text::yesNo($player->isSprinting()),
            "{on_fire}" => Text::yesNo($player->isOnFire()),
            "{alive}" => Text::yesNo($player->isAlive()),

            "{line}" => $this->plugin->getLineSeparator(),
            "{neutral}" => $neutral,
        ];

        $result = strtr($text, $replacements);

        if ($this->plugin->isPlaceholderAPIEnabled() && str_contains($result, "%")) {
            $result = $this->translateWithPlaceholderAPI($result, $player);
        }

        return Text::colorize(Text::oneLine($result));
    }

    private function translateWithPlaceholderAPI(string $text, Player $player): string {
        try {
            // NetherByte's PlaceholderAPI (API 5): static text parser.
            $class = "NetherByte\\PlaceholderAPI\\PlaceholderAPI";
            if (class_exists($class) && method_exists($class, "parse")) {
                $result = $class::parse($text, $player);
                return is_string($result) ? $result : $text;
            }

            // Nozell's PlaceholderAPI: registry-based parser.
            $class = "Nozell\\PlaceholderAPI\\PlaceholderAPI";
            if (class_exists($class) && method_exists($class, "getRegistry")) {
                $registry = $class::getRegistry();
                if (is_object($registry) && method_exists($registry, "parsePlaceholders")) {
                    $result = $registry->parsePlaceholders($text, $player);
                    return is_string($result) ? $result : $text;
                }
            }

            $class = "CortexPE\\PlaceholderAPI\\PlaceholderAPI";
            if (!class_exists($class)) {
                return $text;
            }

            if (method_exists($class, "getInstance")) {
                $instance = $class::getInstance();
                if (method_exists($instance, "translate")) {
                    return (string) $instance->translate($text, $player);
                }
                if (method_exists($instance, "translateString")) {
                    return (string) $instance->translateString($text, $player);
                }
            }

            // CortexPE exposes individual placeholders through a static getter,
            // so replace %name% tokens manually while leaving unknown ones intact.
            if (method_exists($class, "get")) {
                $result = preg_replace_callback(
                    "/%([A-Za-z0-9_:\-]+)%/",
                    static function (array $matches) use ($class, $player): string {
                        try {
                            $value = $class::get($matches[1], $player);
                            return is_string($value) ? $value : $matches[0];
                        } catch (\Throwable) {
                            return $matches[0];
                        }
                    },
                    $text
                );

                if (is_string($result)) {
                    return $result;
                }
            }
        } catch (\Throwable $e) {
            $this->plugin->debug("PlaceholderAPI error: " . $e->getMessage());
        }

        return $text;
    }

    private function getDirection(float $yaw): string {
        $yaw = fmod($yaw, 360.0);
        if ($yaw < 0) {
            $yaw += 360.0;
        }

        if ($yaw >= 315.0 || $yaw < 45.0) {
            return "S";
        }
        if ($yaw < 135.0) {
            return "W";
        }
        if ($yaw < 225.0) {
            return "N";
        }
        return "E";
    }

    private function getMemoryLimit(): int {
        $limit = trim((string) ini_get("memory_limit"));
        if ($limit === "" || $limit === "-1") {
            return 0;
        }

        $unit = strtolower(substr($limit, -1));
        $value = (float) $limit;

        return match ($unit) {
            "g" => (int) ($value * 1024 * 1024 * 1024),
            "m" => (int) ($value * 1024 * 1024),
            "k" => (int) ($value * 1024),
            default => (int) $value
        };
    }
}
