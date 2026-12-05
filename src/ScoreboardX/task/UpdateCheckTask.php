<?php

declare(strict_types=1);

namespace ScoreboardX\task;

use pocketmine\scheduler\AsyncTask;
use pocketmine\Server;
use pocketmine\utils\Internet;
use ScoreboardX\Main;

/**
 * Fetches the latest GitHub release tag without blocking the main thread.
 */
final class UpdateCheckTask extends AsyncTask {

    private const API_URL = "https://api.github.com/repos/Mohammad-Roozdar/scoreboardX/releases/latest";

    public function __construct(private string $currentVersion) {
    }

    public function onRun(): void {
        try {
            $result = Internet::getURL(self::API_URL, 8, [
                "User-Agent: ScoreboardX/" . $this->currentVersion,
                "Accept: application/vnd.github+json"
            ]);

            if ($result === null) {
                $this->setResult(null);
                return;
            }

            $data = json_decode($result->getBody(), true);
            if (!is_array($data) || !isset($data["tag_name"]) || !is_string($data["tag_name"])) {
                $this->setResult(null);
                return;
            }

            $this->setResult([
                "tag" => $data["tag_name"],
                "name" => is_string($data["name"] ?? null) ? $data["name"] : "",
                "url" => is_string($data["html_url"] ?? null) ? $data["html_url"] : ""
            ]);
        } catch (\Throwable $e) {
            $this->setResult(null);
        }
    }

    public function onCompletion(): void {
        $plugin = Server::getInstance()->getPluginManager()->getPlugin("ScoreboardX");
        if ($plugin instanceof Main) {
            $plugin->handleUpdateResult($this->getResult());
        }
    }
}
