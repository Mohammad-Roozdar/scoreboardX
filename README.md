# ScoreboardX

[![PocketMine-MP](https://img.shields.io/badge/PocketMine--MP-5.0.0+-blue.svg)](https://github.com/pmmp/PocketMine-MP)
[![Minecraft](https://img.shields.io/badge/Minecraft-Bedrock%201.21.130-green.svg)](https://www.minecraft.net/)
[![Version](https://img.shields.io/badge/version-1.0.0-orange.svg)]()
[![License](https://img.shields.io/badge/license-MIT-lightgrey.svg)]()

> A modern, lightweight, and fully configurable scoreboard plugin for PocketMine-MP 5.

ScoreboardX is a professional scoreboard plugin designed for **PocketMine-MP 5.39.3** and **Minecraft Bedrock Edition 1.21.130**. It features a clean codebase, dynamic placeholders, title animation, and zero flickering — everything you need in a sidebar scoreboard.

---

## ✨ Features

- 🎨 **Fully Configurable** — Edit every line, color, and title directly from `config.yml`
- 🚫 **Zero Flickering** — Smart packet handling prevents visual flicker
- 🔄 **Live Placeholders** — Supports `{player}`, `{online}`, `{max}`, `{ping}`, `{world}`, `{x}`, `{y}`, `{z}`, `{tps}`, `{time}`, `{date}`, `{line}`
- 🎬 **Animated Title** — Cycle through multiple frames for a dynamic sidebar title
- 🧹 **Clean Removal** — Removes objective packets on quit to prevent ghosts
- 🛡️ **Crash-Proof** — Safety checks everywhere to prevent server crashes
- 🌍 **Lightweight** — No dependencies required
- ⚡ **Optimized** — Minimal overhead, high performance

---

## 📦 Installation

1. Download the latest `ScoreboardX.phar` from the [Releases](https://github.com/Mohammad-Roozdar/scoreboardX/releases) page.
2. Place the `.phar` file inside the `plugins/` folder of your PocketMine-MP server.
3. Restart the server.
4. Edit `plugins/ScoreboardX/config.yml` to customize your scoreboard.
5. Reload with `/scoreboard reload` or restart the server.

---

## 🛠️ Building from Source

If you want to build the plugin yourself:

1. Clone this repository:
   ```bash
   git clone https://github.com/Mohammad-Roozdar/ScoreboardX.git
   ```
2. Copy the `ScoreboardX` folder into your server's `plugins/` directory.
3. Use [DevTools](https://github.com/pmmp/DevTools) and run:
   ```
   /makeplugin ScoreboardX
   ```
4. The `.phar` file will be generated inside the `plugins/` folder.

---

## ⚙️ Configuration

Example `config.yml`:

```yaml
# ==========================================
#         ScoreboardX Configuration
# ==========================================

# Update interval in ticks (20 ticks = 1 second)
# Recommended: 20 (1s), 40 (2s), 10 (0.5s)
update-interval: 1

# Enable or disable the scoreboard by default on join
enabled-by-default: true

# Title animation settings
title:
  # If true, the title will cycle through the frames below
  animated: true
  # Animation update interval in ticks (20 = 1 second)
  animation-speed: 20
  # Frames of the title animation
  frames:
    - "§6§lScoreboardX"
    - "§e§lScoreboardX"
    - "§a§lScoreboardX"
    - "§b§lScoreboardX"
    - "§3§lScoreboardX"
    - "§9§lScoreboardX"

# Placeholders:
#   {player}   -> Player name
#   {online}   -> Online player count
#   {max}      -> Max player count
#   {ping}     -> Player ping (colored)
#   {world}    -> Current world name
#   {x} {y} {z} -> Player coordinates
#   {line}     -> A separator line
#   {tps}      -> Server TPS
#   {time}     -> Current real time (HH:MM:SS)
#   {date}     -> Current real date (Y/m/d)

# Scoreboard lines
lines:
  - "§7§m----------------"
  - "§fPlayer: §b{player}"
  - "§fOnline: §a{online}§7/§a{max}"
  - "§fPing: {ping}ms"
  - "§fWorld: §e{world}"
  - "§7§m----------------"
  - "§fCoordinates:"
  - "§fX: §6{x}"
  - "§fY: §6{y}"
  - "§fZ: §6{z}"
  - "§7§m----------------"
  - "§fTPS: §a{tps}"
  - "§fTime: §e{time}"
  - "§7§m----------------"
  - "§7ScoreboardX §fv2.0.0"
```

---

## 🎮 Commands

| Command | Description | Permission |
| :--- | :--- | :--- |
| `/scoreboard on [player]` | Enable the scoreboard | `scoreboardx.command` |
| `/scoreboard off [player]` | Disable the scoreboard | `scoreboardx.command` |
| `/scoreboard reload` | Reload the config | `scoreboardx.command` |
| `/scoreboard version` | Show plugin info | `scoreboardx.command` |

**Aliases:** `/sb`, `/score`

---

## 🔑 Permissions

| Permission | Default | Description |
| :--- | :--- | :--- |
| `scoreboardx.command` | `true` | Allows using the `/scoreboard` command |

---

## 📸 Preview

*(Add a screenshot here)*

---

## 🧩 Compatibility

| Software | Version |
| :--- | :--- |
| PocketMine-MP | 5.0.0+ |
| Minecraft Bedrock | 1.21.130 |
| PHP | 8.0+ |

---

## 🐛 Bug Reports & Suggestions

Found a bug or have an idea? Please open an [issue](https://github.com/Mohammad-Roozdar/ScoreboardX/issues).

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
