# ScoreboardX

[![PocketMine-MP](https://img.shields.io/badge/PocketMine--MP-5.0.0%2B-blue.svg)](https://github.com/pmmp/PocketMine-MP)
[![Minecraft](https://img.shields.io/badge/Minecraft-Bedrock%201.21%2B-green.svg)](https://www.minecraft.net/)
[![Version](https://img.shields.io/badge/version-2.0.0-orange.svg)]()
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-purple.svg)]()
[![License](https://img.shields.io/badge/license-MIT-lightgrey.svg)]()

> A modern, flicker-free, multi-board and fully configurable scoreboard plugin for PocketMine-MP 5.

ScoreboardX v2 is a complete rewrite of the original plugin. It adds multiple scoreboards with priorities and conditions, per-player preferences, PlaceholderAPI support, an events API, config migration, debug mode, and much more — while keeping the lightweight footprint of v1.

---

## ✨ What's new in v2.0.0

- 🗂️ **Multiple scoreboards** with priority-based automatic selection
- 🌍 **World, gamemode and player-count conditions**
- 🔐 **Permission-based boards** (for example a staff scoreboard)
- 💾 **Persistent player preferences** in `players.yml`
- 🧩 **PlaceholderAPI support** (`%placeholder%`) as a soft dependency
- 🎬 **Per-board animated titles** with independent animation speed
- ⚡ **Incremental packet updates** — only changed lines are resent
- **No red score numbers** - bundled resource pack hides the right-side score column
- 🚫 **No flicker** — the objective is no longer removed on every update
- 🧱 **Duplicate-line safe** — identical lines no longer collapse
- 🌈 **60+ built-in placeholders**, progress bars and formatted server stats
- 🛠️ **Expanded command system** (`list`, `info`, `set`, `reset`, `save`, `debug`, ...)
- 🔁 **Config migration** from v1 — your old lines are preserved
- 🧪 **Runtime debug mode** without editing the config
- 📡 **Async update checker** for GitHub releases
- 🧠 **Crash-safe** — invalid lines, empty boards and missing worlds are handled
- 🎨 **Configurable colours, messages and date/time formats**
- 🔌 **Developer API** with three events

---

## 📦 Installation

1. Download `ScoreboardX.phar` from the [Releases](https://github.com/Mohammad-Roozdar/scoreboardX/releases) page.
2. Put the file inside your server's `plugins/` folder.
3. Start PocketMine-MP.
4. Edit `plugins/ScoreboardX/config.yml`.
5. Run `/scoreboard reload` or restart the server.

> **Upgrading from v1?** Just replace the `.phar`. Your old `config.yml` is migrated automatically and your root-level `lines`/`title` are moved into a `default` board. A backup of your config is still recommended.

---

## 🛠️ Building from source

1. Clone the repository.
2. Install [DevTools](https://github.com/pmmp/DevTools) or use any PHAR packager.
3. Package `plugin.yml`, `src/` and `resources/` into `ScoreboardX.phar`.
   With DevTools, place the source folder in the server root (or another location DevTools can read) and run:
   ```
   /makeplugin ScoreboardX
   ```
4. Put the generated `ScoreboardX.phar` inside your server's `plugins/` folder.

PocketMine-MP loads compiled `.phar` files, not raw source folders, so do not put an unpacked plugin folder in `plugins/`.

The source uses the `ScoreboardX\` namespace with the correct directory casing, so it works on Linux servers too.

---

## 🎮 Commands

| Command | Description | Permission |
| :--- | :--- | :--- |
| `/scoreboard help` | Show the command list | `scoreboardx.command` |
| `/scoreboard on [player]` | Enable the scoreboard | `scoreboardx.command` + `scoreboardx.others` for other players |
| `/scoreboard off [player]` | Disable the scoreboard | `scoreboardx.command` + `scoreboardx.others` for other players |
| `/scoreboard toggle [player]` | Toggle the scoreboard | `scoreboardx.command` + `scoreboardx.others` for other players |
| `/scoreboard info [player]` | Show the current board, slot and line count | `scoreboardx.command` |
| `/scoreboard version` | Show plugin information | `scoreboardx.command` |
| `/scoreboard reload` | Reload `config.yml` without restarting | `scoreboardx.admin` |
| `/scoreboard list` | List every configured board | `scoreboardx.admin` |
| `/scoreboard set <player> <board\|auto>` | Force a specific board for a player | `scoreboardx.admin` |
| `/scoreboard reset [player]` | Reset a player's preferences | `scoreboardx.admin` |
| `/scoreboard save` | Save `players.yml` immediately | `scoreboardx.admin` |
| `/scoreboard debug` | Toggle debug logging at runtime | `scoreboardx.admin` |

**Aliases:** `/sb`, `/score`

---

## 🔑 Permissions

| Permission | Default | Description |
| :--- | :--- | :--- |
| `scoreboardx.command` | `true` | Use the basic `/scoreboard` subcommands |
| `scoreboardx.others` | `op` | Change the scoreboard for other players |
| `scoreboardx.admin` | `op` | Reload, list, force boards and toggle debug |
| `scoreboardx.board.staff` | `false` | Automatically show the staff board |
| `scoreboardx.board.example` | `false` | Show the example world-specific board |

Board permissions are just normal permission nodes. Add your own in the `permission:` field of any board.

---

## ⚙️ Configuration overview

The full, commented example is in [`resources/config.yml`](resources/config.yml). A minimal configuration looks like this:

```yaml
config-version: 3
enabled-by-default: true
tick-resolution: 5
update-interval: 20
max-lines: 15
max-line-length: 32
hide-score-numbers: true
debug: false
default-scoreboard: "default"

scoreboards:
  default:
    priority: 0
    permission: ""
    worlds: []
    display-slot: sidebar
    sort-order: 0
    update-interval: 20
    title:
      animated: true
      animation-speed: 15
      frames:
        - "§6§lScoreboardX"
        - "§e§lScoreboardX"
    lines:
      - "{line}"
      - "§fPlayer: §b{player}"
      - "§fOnline: §a{online}§7/§a{max}"
      - "§fPing: {ping}§fms"
      - "§fWorld: §e{world}"
      - "§fCoords: §6{x}§7, §6{y}§7, §6{z}"
      - "{line}"
```

### How board selection works

1. If a player has a **manually selected board** (`/scoreboard set <player> <board>`), it is used as long as the player has its permission.
2. Otherwise the **highest-priority board** whose conditions match is used.
3. If nothing matches, the configured `default-scoreboard` is used.

A board can use these conditions:

| Key | Meaning |
| :--- | :--- |
| `priority` | Higher wins when multiple boards match |
| `permission` | Required permission node (`""` = everyone) |
| `worlds` | List of world folder/display names (`[]` = all worlds) |
| `conditions.min-online` | Minimum online player count |
| `conditions.max-online` | Maximum online player count (`-1` = unlimited) |
| `conditions.gamemodes` | `survival`, `creative`, `adventure`, `spectator` (`[]` = all) |
| `display-slot` | `sidebar`, `list` or `belowname` |
| `sort-order` | `0` keeps the configured line order (ascending), `1` reverses it (descending) |
| `hidden-if-empty` | Hide the objective when the board has no lines |
| `update-interval` | Per-board refresh interval in ticks |

Manually selected boards bypass world/gamemode/player-count conditions, but the permission is still required.

### Hiding the red score numbers

Bedrock always draws the score value on the right side of a sidebar entry; there is no server packet that can hide it. ScoreboardX therefore ships a tiny resource pack that hides the score label.

- `hide-score-numbers: true` (default) enables it.
- The pack is generated on startup in `plugins/ScoreboardX/resource_packs/ScoreboardX-NoScoreNumbers.mcpack` (or `plugin_data/ScoreboardX/...`).
- Players must accept the resource pack when joining. Players who are already online when you enable it must reconnect.
- The pack only changes the sidebar score label; it does not change textures or gameplay.
- Set `hide-score-numbers: false` and run `/scoreboard reload` to show the numbers again.

The exact config path is printed on startup and by `/scoreboard version`. If you edit a config and nothing changes, make sure it is the path shown there; PMMP may use `plugins/ScoreboardX/` or `plugin_data/ScoreboardX/` depending on `plugins.legacy-data-dir`.

---

## 🧩 Placeholders

### Player

| Placeholder | Value |
| :--- | :--- |
| `{player}`, `{name}` | Player name |
| `{display_name}` | Display name |
| `{uuid}` / `{xuid}` | UUID / Xbox XUID |
| `{ip}` | Player IP |
| `{locale}` | Client language |
| `{device}`, `{device_id}`, `{device_model}` | Device information |
| `{gamemode}` | Current gamemode |
| `{is_op}` | `yes` / `no` |
| `{flying}`, `{sneaking}`, `{sprinting}`, `{on_fire}`, `{alive}` | Player state |
| `{health}`, `{max_health}`, `{health_bar}` | Health |
| `{food}`, `{max_food}`, `{food_bar}` | Hunger |
| `{xp_level}`, `{level}`, `{xp_progress}`, `{xp_bar}` | Experience |

### Server

| Placeholder | Value |
| :--- | :--- |
| `{online}`, `{max}`, `{online_percent}` | Player counts |
| `{players}` | Online player list (limited by `players-list-limit`) |
| `{server_name}`, `{motd}` | Values from config |
| `{ping}`, `{ping_raw}`, `{ping_symbol}`, `{ping_bar}` | Ping with colour |
| `{tps}`, `{tps_raw}`, `{tps_avg}` | Server TPS |
| `{tick_usage}`, `{tick_usage_avg}`, `{load}` | Tick usage |
| `{memory}`, `{memory_peak}`, `{memory_max}`, `{memory_percent}` | Memory |
| `{uptime}` | Server uptime |
| `{time}`, `{date}`, `{datetime}`, `{timestamp}` | Date and time |

### World and position

| Placeholder | Value |
| :--- | :--- |
| `{world}`, `{world_folder}` | World name / folder |
| `{world_players}`, `{world_entities}`, `{world_time}` | World stats |
| `{x}`, `{y}`, `{z}` | Rounded coordinates |
| `{floor_x}`, `{floor_y}`, `{floor_z}` | Floored coordinates |
| `{chunk_x}`, `{chunk_z}` | Chunk coordinates |
| `{yaw}`, `{pitch}`, `{direction}` | Rotation and compass direction |
| `{line}` | Configurable separator line |
| `{neutral}` | Neutral colour from config |

### PlaceholderAPI

If a compatible PlaceholderAPI plugin is installed (CortexPE, NetherByte or Nozell), any `%placeholder%` is translated automatically. Disable the integration with:

```yaml
use-placeholder-api: false
```

---

## 🎨 Colours and messages

Use `§` or `&` colour codes. Ping, TPS and progress bars use the configurable colour palette:

```yaml
colors:
  good: "§a"
  medium: "§e"
  bad: "§c"
  neutral: "§7"
  bar-filled: "§a|"
  bar-empty: "§7|"
```

Every user-facing message can be changed under `messages:` and supports `{prefix}`. Messages can be translated into any language.

---

## 💾 Player preferences

Toggles and forced boards are saved in `plugins/ScoreboardX/players.yml`:

```yaml
players:
  mohammad:
    enabled: true
    board: staff
```

The file is saved on every change, on `/scoreboard save`, and when the server stops.

---

## 🔌 Developer API

Listen to the plugin events:

```php
use pocketmine\event\Listener;
use ScoreboardX\event\ScoreboardShowEvent;
use ScoreboardX\event\ScoreboardHideEvent;
use ScoreboardX\event\ScoreboardUpdateEvent;

final class MyListener implements Listener {

    public function onShow(ScoreboardShowEvent $event): void {
        // Cancel to prevent this board from appearing.
        if ($event->getPlayer()->getName() === "Steve") {
            $event->cancel();
        }
    }

    public function onUpdate(ScoreboardUpdateEvent $event): void {
        $lines = $event->getLines();
        $lines[] = "§fCoins: §6" . my_coins($event->getPlayer());
        $event->setLines($lines);
        $event->setTitle("§b§lMy Server");
    }

    public function onHide(ScoreboardHideEvent $event): void {
        // Optional cleanup.
    }
}
```

Available events:

| Event | Cancellable | Notes |
| :--- | :--- | :--- |
| `ScoreboardX\event\ScoreboardShowEvent` | ✅ | Fired before a board is shown |
| `ScoreboardX\event\ScoreboardHideEvent` | ❌ | Fired before the objective is removed |
| `ScoreboardX\event\ScoreboardUpdateEvent` | ❌ | Modify parsed lines or the title before sending |

Events are only dispatched on the main server thread, so normal PocketMine APIs are safe to use.

---

## 🐛 Debugging

Enable debug mode in `config.yml` or at runtime:

```
/scoreboard debug
```

Debug output includes:

- which board was selected for each player
- when a board is shown or hidden
- title changes
- how many lines were sent
- PlaceholderAPI errors

Check a player's current state with:

```
/scoreboard info <player>
```

### Common issues

| Problem | Fix |
| :--- | :--- |
| Sidebar does not appear | Wait 1–2 seconds after join; run `/scoreboard info <player>` and check the permission of the selected board |
| Board switches unexpectedly | Another board with a higher priority matches. Check `/scoreboard list` |
| Old config lines are ignored | The v1 config was migrated into the `default` board; edit `scoreboards.default.lines` |
| PlaceholderAPI placeholders stay raw | Make sure PlaceholderAPI is installed and enabled; run `/scoreboard reload` |
| Colours do not work | Use `§` or `&` codes inside quoted YAML strings |
| A board is empty | Check `hidden-if-empty` and whether the `lines` list is empty |
| Config edits seem to do nothing | Check the config path in the console or `/scoreboard version`; PMMP may use `plugin_data/ScoreboardX/` instead of `plugins/ScoreboardX/` |
| Red score numbers are still visible | The player did not accept the resource pack, or was already online before it was enabled; reconnect and accept the pack, and check `hide-score-numbers: true` |
| Lines end with `...` | Lower `max-line-length` (default 32) or shorten the line |
| Config edits break the server | Run `/scoreboard reload` and read the console error; restore the previous config |

---

## 🔄 Update checker

ScoreboardX can check GitHub for a newer release asynchronously. It never blocks the server thread. Disable it with:

```yaml
check-updates: false
```

Administrators receive a chat notification after joining when an update is available. `/scoreboard version` shows the latest version found on GitHub (or `not checked yet`). Tags such as `v2`, `ScoreboardX_V2` and release names such as `Scoreboard V2.0.0` are normalised to `2.0.0`, so non-standard release tags work too.

---

## 🧩 Compatibility

| Software | Version |
| :--- | :--- |
| PocketMine-MP | 5.0.0+ |
| Minecraft Bedrock | 1.21+ |
| PHP | 8.1+ |
| PlaceholderAPI | Optional |

---

## 📜 License

This project is licensed under the **MIT License**. See the [LICENSE](LICENSE) file for details.

---

## 💖 Credits

- **Author:** [Mohammad](https://github.com/Mohammad-Roozdar)
- **Inspired by:** The PocketMine-MP community

---

## ⭐ Support

If you like this plugin, please consider giving it a **star** on GitHub — it really helps!
