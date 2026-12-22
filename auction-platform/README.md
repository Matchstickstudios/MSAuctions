# Matchstick Auctions – live player auction platform (PHP + MySQL)

Organisers create a tournament auction, add teams and players, and run the auction live
from a control room. Projector screen, OBS overlay and team-owner phone bidding update every second.

## Requirements
- PHP 7.4 or newer (8.x recommended) with `pdo_mysql` and `fileinfo`
- MySQL 5.7+ or MariaDB 10.3+
- Apache (shared hosting / cPanel / XAMPP) or any server running PHP

## Install
1. Upload the whole folder to your hosting (e.g. `public_html/`).
2. Edit `config.php`: set `APP_NAME`, the database name/user/password, and `BASE_URL`
   (`''` if the site is at the domain root, or `'/auction'` for a subfolder).
3. Open `https://yourdomain/install.php` once. It creates the tables.
4. **Delete `install.php`** from the server.
5. Open the site, create an organiser account, and click **Create new auction**.

Make sure the `uploads/` folder is writable (permission 755).

## How an auction runs
1. **Create new auction** – name, purse per team, base price, min/max squad, bid increments.
2. **Teams** – add teams; each gets a 6-digit PIN. Send the desk link + PIN on WhatsApp.
3. **Players** – add one by one, import a CSV from Excel, or open self-registration and approve sign-ups.
4. **Screens & Links** – open the projector on the venue screen; add the overlay to OBS.
5. **Control Room** – pick the next player (in order or random), take bids by clicking a team
   (or let owners bid from their phones), then SOLD / UNSOLD. Keyboard: N, R, S, U, Z.
6. **Results** – squads per team, download to Excel.

### Purse rule
A team may bid at most: `remaining purse − (min squad − players bought − 1) × default base price`,
so it can always complete its minimum squad. A team with a full squad cannot bid.

## Adding more sports later
Edit `includes/sports.php`: each sport has roles and extra player fields. Set `'enabled' => true`
and it appears in the Create Auction form. Sport-specific fields are stored as JSON in `players.extra`,
so no database change is needed.

## Files
- `assets/style.css` – the design, shared by every page (same look as the standalone app); `assets/logo.svg` – the logo
- `includes/engine.php` – all auction rules and live actions (locked transactions, safe for simultaneous bids)
- `api/state.php` – live state polled by every screen; `api/action.php` – control room; `api/bid.php` – phone bids
- `projector.php`, `overlay.php`, `bid/` – public screens (opened with the tournament's private key)
