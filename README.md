# StrikeBid

Live player auction software for cricket tournaments, by [Matchstick Studios](https://matchstickstudios.in/).

There are two versions in this repo:

| Folder | What it is |
| --- | --- |
| `auction-platform-html/` | **Standalone app.** One file, `MatchstickAuctions.html`. Open it in Chrome or Edge; no server or database needed. |
| `auction-platform/` | **PHP + MySQL website.** Adds organiser accounts, phone bidding and player self-registration. See its own README for setup. |

## Standalone app

- Create auctions, teams, players and categories; import players from CSV or Google Form responses
- Add and edit teams and players in a popup, with a consent answer; a player who says No has their photo, age and city kept off the big screen and overlay
- Give each team up to 5 **icon players**: they are in its squad and are not auctioned, and can be changed until the auction is finished
- Archive a player instead of deleting: they leave the auction but keep all their details in the **Archived** tab, and one click brings them back
- Delete a player for good with the **Delete** button in the Players section. If they are already in a team, they leave its squad and the money goes back to the team
- In **Players**, tick players (or **Select all**) and press **Download with photos** to get an Excel file with their photo, name, base price, sold price and team (in Google Sheets: File > Import > Upload). **Open in Google Sheets** pastes the same list without photos.
- In **Results**, press **Final result with photos** to get one Excel file of every team's players with photo, the logo and name of the team each was sold to, sold price and base price, followed by the unsold players.
- The live auction popup and the big screen show each photo as the player sent it in the sign-up form (standalone app: while logged in; the browser itself keeps a small copy of each photo, to have room for every player).
- Works like an app on a phone: tabs at the bottom, popups from the bottom, and **Install app** when it is opened from a web address
- **Try a sample auction**: one click fills an auction with made-up teams, players and sign-ups, so every feature can be tested safely
- **Try an IPL-style auction**: 13 teams (ten named, three for you to name), 195 made-up players in sets, ₹125 Cr per team and IPL-style bid steps; one button can auction everyone who is left. In the standalone app, a link ending in `#/ipl` opens it directly
- Live auction page with bidding rules, SOLD / UNSOLD, undo and keyboard shortcuts
- Projector screen and green-screen stream overlay, updated live in a second window
- Results and CSV export

Data is stored only in the browser you use. Use **Backup and restore** on the My Auctions page to keep a copy.

## PHP version

Before putting it online, set your own database details in `auction-platform/config.php`. Do not commit real passwords.

## Online saving and player sign-up on GitHub Pages (free, with Appwrite Cloud)

The standalone app can take player registrations: one link per auction, details and photo, a UPI QR code for the fee,
an optional Payment ID and screenshot, and approval in the **Sign-ups** tab. The data is stored in your own Appwrite project.

1. Create a project at cloud.appwrite.io.
2. **Functions > Create function > Manual**: runtime **Node.js 22**, entrypoint `index.js`, no build command.
   Upload a `.tar.gz` of the two files in `auction-platform-html/appwrite-function/`:

   ```bash
   tar -czf appwrite-upload.tar.gz -C auction-platform-html/appwrite-function index.js package.json
   ```

3. In the function's **Settings**: set **Execute access** to **Any**, and under **Scopes** turn on read and write for
   databases, tables, columns, indexes, rows, buckets and files. The function checks every request itself; the tables and pictures stay private.
4. **Auth > Users > Create user**: your email and a strong password. Open the user and add the label `organiser`.
   Only users with this label can see sign-ups.
5. Add a **Web** platform with the hostname of your site, for example `matchstickstudios.github.io` (needed for the organiser login).
6. Copy the function's web address from its **Domains** tab into `CLOUD` near the top of the script in `MatchstickAuctions.html`.
   It is meant to be public. Never put an API key or password in that file.
7. Publish the file as `index.html`, together with `manifest.webmanifest`, `sw.js`, `404.html` and the `icon-*.png` files beside it (they make the site installable; `404.html` is what GitHub Pages shows for a wrong address). Open it from its web address, open your auction's **Sign-ups** tab, log in and create the link.
   The first login makes the tables and the picture storage.

### Online saving

Press **Log in** at the top of the site once on each phone or computer. From then on every auction, with its teams, players,
photos and bids, saves online by itself, and the same auctions show on every device where you are logged in.

- Each auction is also kept in the browser, so bidding goes on without internet. The top of the page shows **Not online**, and the changes are sent when the internet is back.
- What you add, change or delete on one device shows on the others within a few seconds (up to 20 seconds on a page nobody has used for 10 minutes).
- Changes made on two devices at the same time are put together. When both cannot be true, such as one player sold to two teams, the change that was saved online first is kept on every device, and a message says so.
- The last 20 saves of each auction stay in the `saves` table. Deleting an auction deletes them and its photos.
- Without a login, everything stays in that browser only, as before.
- After updating `index.js`, upload the function again (step 2) before publishing the page. The first login adds the new tables.

Free projects pause after a week without use: open the Appwrite console to start one again.
