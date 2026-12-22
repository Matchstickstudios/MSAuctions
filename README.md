# Matchstick Auctions

Live player auction software for cricket tournaments, by [Matchstick Studios](https://matchstickstudios.in/).

There are two versions in this repo:

| Folder | What it is |
| --- | --- |
| `auction-platform-html/` | **Standalone app.** One file, `MatchstickAuctions.html`. Open it in Chrome or Edge; no server or database needed. |
| `auction-platform/` | **PHP + MySQL website.** Adds organiser accounts, phone bidding and player self-registration. See its own README for setup. Still uses the working name "BidArena" (change `APP_NAME` in `config.php`). |

## Standalone app

- Create auctions, teams, players and categories; import players from CSV or Google Form responses
- Player stats (matches, runs, averages, strike rate, wickets) and a consent answer; a player who says No has their photo, age, city and stats kept off the big screen and overlay
- Control room with bidding rules, SOLD / UNSOLD, undo and keyboard shortcuts
- Projector screen and green-screen stream overlay, updated live in a second window
- Results and CSV export

Data is stored only in the browser you use. Use **Backup data** on the My Auctions page to keep a copy.

## PHP version

Before putting it online, set your own database details in `auction-platform/config.php`. Do not commit real passwords.
