# Changelog

All notable changes to ScoreboardX are documented here.

## [2.0.0] - 2026-12-02

### Added

- Multiple scoreboards with priority-based selection.
- Per-board permission, world, gamemode, min-online and max-online conditions.
- Per-board display slot, sort order and update interval.
- Persistent per-player toggles and forced boards in `players.yml`.
- PlaceholderAPI soft dependency with automatic `%placeholder%` translation, including CortexPE, NetherByte and Nozell implementations.
- Animated titles per board with independent animation speed.
- More than 60 built-in placeholders, including health, food, XP, memory, TPS, tick usage, uptime, device info, direction, chunks and progress bars.
- Configurable colour palette, messages, date/time formats, bar length and player-list limit.
- `/scoreboard list`, `info`, `set`, `reset`, `save`, `toggle` and `debug` subcommands.
- Separate `scoreboardx.others` and `scoreboardx.admin` permissions.
- Runtime debug logging.
- Async GitHub update checker with administrator notification.
- Developer events: `ScoreboardShowEvent`, `ScoreboardHideEvent` and `ScoreboardUpdateEvent`.
- Automatic config migration from v1 to v2, preserving legacy lines and titles.
- Delayed refreshes after join, respawn and death.
- Automatic hiding when a board has no lines.
- Optional bundled resource pack that hides the red score numbers on the sidebar.

### Fixed

- Fixed the namespace/directory casing so the plugin loads on Linux servers.
- Fixed the missing `resources/config.yml` that caused `saveDefaultConfig()` to fail.
- Fixed flickering by no longer removing the objective on every update.
- Fixed duplicate lines being collapsed by Bedrock clients.
- Fixed stale lines remaining after the line count shrank.
- Fixed the update task interval not changing after `/scoreboard reload`.
- Fixed the scoreboard disappearing after respawn.
- Fixed the root-level v1 `title`/`lines` being ignored after upgrading.
- Fixed unsafe empty/missing values in `title.frames` and `lines`.
- Fixed long lines and titles exceeding client limits.
- Fixed player toggles being lost on restart.
- Fixed reload failures crashing the command without a readable message.
- Fixed line length/line count not being enforced.
- Fixed live lines staying frozen: changed entries are now removed before they are re-added, as Bedrock requires.
- Fixed animated titles not refreshing: the objective is recreated when the displayed title changes.
- Fixed a single bad player or placeholder cancelling the repeating scoreboard task.
- Fixed the update checker rejecting tags such as `ScoreboardX_V2`; release names are parsed too, and `/scoreboard version` now shows the latest version.
- Fixed config confusion by logging the real config path, warning about a stale copy in the other PMMP data directory, and logging the number of loaded boards.
- Fixed `/scoreboard reload` not re-showing boards immediately or re-running the update check.
- Fixed the default `max-line-length` (60) causing client-side `...` truncation; it is now 32 and old default configs are migrated.
- Fixed changed lines being truncated four characters shorter than configured.

### Changed

- New code structure: registry, manager, settings, listener, command, events and utilities.
- The objective is updated in place instead of being recreated.
- Scoreboards are now rebuilt only when something actually changed.
- The internal update task uses a configurable tick resolution.
- The default config was rewritten and fully commented.
- Documentation was rewritten for v2.
- The default line length is now 32 characters because Bedrock truncates longer sidebar lines.
- The bundled no-score resource pack is optional and controlled by `hide-score-numbers`.

### Removed

- Removed the old empty cache API stubs. Compatibility methods remain for third-party code.

---

## [1.0.0] - 2026-01-24

- One version
- Fully Configurable — Edit every line, color, and title directly from config.yml
- Zero Flickering — Smart packet handling prevents visual flicker
- Live Placeholders — Supports {player}, {online}, {max}, {ping}, {world}, {x}, {y}, {z}, {tps}, {time}, {date}, {line}
- Animated Title — Cycle through multiple frames for a dynamic sidebar title
- Clean Removal — Removes objective packets on quit to prevent ghosts
- Crash-Proof — Safety checks everywhere to prevent server crashes
- Lightweight — No dependencies required
- Optimized — Minimal overhead, high performance
