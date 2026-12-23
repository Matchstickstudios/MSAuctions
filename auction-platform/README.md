# StrikeBid – live player auction platform (PHP + MySQL)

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
   For a subfolder, also put it in front of the three `ErrorDocument` lines in `.htaccess` (the 403, 404 and 500 pages).
3. Open `https://yourdomain/install.php` once. It creates the tables.
4. **Delete `install.php`** from the server.
5. Open the site straight away and create your organiser account. Sign-up closes after the first account
   (set `OPEN_SIGNUP` to `true` in `config.php` to let others create one). Then click **Create new auction**.

Make sure the `uploads/` folder is writable (permission 755).

## How an auction runs
1. **Create new auction** – name, purse per team, base price, min/max squad, bid increments.
2. **Teams** – add teams; each gets a 6-digit PIN. Send the desk link + PIN on WhatsApp.
   A team can have up to 5 **icon players**. They are in its squad and are not auctioned. You can change them until the auction is finished.
3. **Players** – add one by one, import a CSV from Excel, or share the registration link (see below).
4. **Links** – open the projector on the venue screen; add the overlay to OBS.
5. **Live auction** – pick the next player (in order or random), take bids by clicking a team
   (or let owners bid from their phones), then SOLD / UNSOLD. Keyboard: N, R, S, U, Z.
6. **Results** – squads per team, download to Excel.

### Player registration and fees
In **Settings**, set a registration fee. In **Links**, open registration and share the link on WhatsApp.
Players enter their details and photo, pay by QR code, and can add the Payment ID (12-digit UTR).

- **Automatic checking:** put your Razorpay API keys in `config.php` (needs the PHP `curl` extension, and QR Codes enabled
  on your Razorpay account). The site asks Razorpay whether that payment reached this auction's QR code, for the exact fee,
  is not refunded and was not used before. Then the player joins the list. All fees on the site go to that one Razorpay account.
- **Without Razorpay:** the QR code pays the organiser's UPI ID. UPI has no public way to check such payments, so players also
  can add the Payment ID and a payment screenshot (both optional), and wait in Players → Waiting approval. There is no commission. Click **Approve**, or **Not received**
  with a reason: the player sees it on their page and can send the details again, and **Tell on WhatsApp** opens a ready message.
  A screenshot can be faked, so always look for the money in your bank. **Check payments with your bank statement** (Excel or CSV,
  with 12-digit UPI numbers) does that for everyone at once. Reading `.xlsx` needs the PHP `zip` and `dom` extensions.

### Updating an existing site
Upload the new files but keep your own `config.php` (add the two `RAZORPAY_` lines). Upload and open `install.php` once
to update the database, then delete it again.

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
- `includes/statement.php`, `payments_check.php` – bank statement check; `payment_proof.php` – shows screenshots to the organiser only
- `includes/payments.php` – registration fees and Razorpay checks; `assets/qr.js` – draws the UPI QR code
- `api/state.php` – live state polled by every screen; `api/action.php` – control room; `api/bid.php` – phone bids
- `projector.php`, `overlay.php`, `bid/` – public screens (opened with the tournament's private key)
