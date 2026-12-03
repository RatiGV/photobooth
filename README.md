# Smart Academy Photo Booth

Standalone web photo booth (plain PHP 8.1+ and MySQL, no Composer, no build step).
Guests take 2 photos or a Boomerang GIF, the photo is placed on a 9x13 design (89x127 mm, 1051x1500 px at 300 DPI), printed, saved on the booth device and uploaded to `photos/{event-slug}/`. A QR code lets the guest download it.

## Install

1. Upload the folder to the server, for example `https://smartacademy.ge/photobooth/`. HTTPS is required (browsers allow the camera only on https).
2. Create a MySQL database and run `install.sql`. Updating an older install: run the `upgrade-*.sql` files you have not run yet (in number order).
3. Copy `config.sample.php` to `config.php` and fill in DB access and `base_url`.
4. Make `photos/` and `uploads/` writable by PHP.
5. Open `/admin/`, log in with password `admin` and change it at once (Admin > პაროლი).
6. Create an event: name, slug, gallery password, booth PIN, background (1051x1500), logo, filters, timings.
7. Open `/booth/{slug}` on the booth device and enter the PIN once.

PHP extensions: pdo_mysql, gd (thumbnails), mbstring. Upload limits: `upload_max_filesize` and `post_max_size` of at least 20M.

## Pages

| URL | Who |
|---|---|
| `/admin/` | Admin panel (password) |
| `/booth/{slug}` | Booth screen. Asks for the event's booth PIN once per device (remembered for 2 years). An admin logged in on the device skips the PIN. |
| `/gallery/{slug}` | Event gallery (gallery password) |
| `/p/{code}` | Guest page from the QR code, with download |

Short links use the rewrite rules in `.htaccess` (Apache, `mod_rewrite`). On nginx add:

```nginx
location /photobooth/ {
    rewrite ^/photobooth/booth/([a-z0-9-]+)/?$ /photobooth/booth.php?e=$1 last;
    rewrite ^/photobooth/gallery/([a-z0-9-]+)/?$ /photobooth/gallery.php?e=$1 last;
    rewrite ^/photobooth/p/([a-z0-9]+)/?$ /photobooth/p.php?c=$1 last;
}
```

Without rewrites set `'pretty_urls' => false` in `config.php` (links become `booth.php?e={slug}` etc.).

"ბუთის მოწყობილობების გამოსვლა" on the event page signs out every booth device (they need the PIN again).

## Booth behaviour

- Start screen: live camera, buttons "ფოტო" and "ბუმერანგი", filter chips (applied live).
- Face effects (live on screen, applied to every face in the frame, up to 8 people), drawn by `assets/fx.js`:
  - "კიბორგი" (cyborg): the robot half-face from `assets/fx/terminator.png` is stretched onto half of each face, with a pulsing red eye. Replace that PNG (same layout: half face, transparent background, skin edge on the left) to change the look; if the shape differs, adjust `TEX_MID` / `TEX_EDGE` in `assets/fx.js`.
  - "ცისარტყელა" (rainbow): big eyes, pink cheeks, and a sparkly rainbow from the mouth when it is open (the booth shows a hint).
  - "დიდი ღიმილი" (big smile): enlarged mouth.
  - "კიბერპანკი" (cyberpunk): neon purple/blue colour map with glowing edges, light dots and neon marks on faces.
  - "მულტფილმი" (cartoon): flat cartoon colours, outlines and big eyes.
  Face tracking is Google MediaPipe Face Landmarker (Apache-2.0), served from `assets/vendor/mediapipe/` and `assets/models/`, running on the device (works offline, photos never leave the booth for this). Enable each one per event under Admin > event > ფილტრები. Test the live preview on the Pixel Slate with your group size before the event; cyberpunk and cartoon are the heaviest.
- Photo: countdown, 2 shots, composition, result screen with QR, Print and Start over.
- Boomerang: 8-30 frames, played forward and back as a looping GIF (no print).
- After printing the booth returns to the start screen in 5 s; with no touch on the result screen it returns in 30 s (both editable per event).
- Brightness is set per event in the admin, separately for photos and Boomerang GIFs (percent, default +20%); the live preview shows the active one.
- USB print quality (high / normal / fast) is set per event in the admin and sent with each print to the print helper (v1.1+, maps to the Epson MediaType PMPHOTO_HIGH / _NORMAL / _DRAFT).
- Every photo/GIF is saved on the device. With the USB print helper (v1.2+) it is written straight to `~/PhotoBooth/{event}/` (ChromeOS Files: Linux files > PhotoBooth) with no download popup; otherwise it is a normal download to Downloads (Chrome asks once to allow multiple downloads: choose Allow).
- Offline queue: photos are stored in the browser (IndexedDB) and uploaded automatically when the internet returns. The QR is shown anyway and starts working after upload. A red "ოფლაინ" badge shows the queue size. The booth page itself is cached by a service worker, so it reloads without internet.
- The gear button (top right) opens booth settings (camera choice for the Logitech C922, fullscreen, upload queue). It can be locked with a separate settings PIN: Admin > event > "ბუთის პარამეტრების PIN" (set a new PIN, tick or untick "ჩართული" to enable or disable; an existing PIN is kept when you only toggle). The PIN is checked on the device, so it also works offline; 3 wrong tries lock it for 30 s.

## Printing on Pixel Slate (ChromeOS)

Browsers can not skip the print dialog on their own. Options, set per event in the admin:

1. **Browser** (`window.print`): page size 89x127 mm, margin 0. On Windows, Edge/Chrome started with `--kiosk-printing` prints silently. On ChromeOS the dialog appears every time unless the device is enterprise-managed. In the dialog set the Epson, paper 89x127 / 9x13, margins None, once; Chrome remembers it.
3. **USB printer through the print helper (recommended for Pixel Slate)**: a small Python helper (`tools/print-agent/pb_print_agent.py`) runs in the ChromeOS Linux container, receives the photo on `http://localhost:9180` and prints it with CUPS on the USB printer. No dialog, works offline. Setup guide (Georgian): `/tools/print-agent/`. Admin > event > print mode "USB პრინტერი ბეჭდვის დამხმარით" shows the token and a ready install command. `.htaccess` adds `http://localhost:9180` to the site's CSP `connect-src` for this folder only. After a device restart, open the Linux Terminal once so the helper starts. If the helper is not reachable the booth falls back to the print dialog.
2. **Epson Connect Email Print**: the server emails the finished JPG to the printer address (`xxx@print.epsonconnect.com`). No dialog on any device, but it needs internet and an Epson printer with Epson Connect. In Epson Connect set Email Print to photo paper 9x13, borderless, and add `mail_from` from `config.php` to the approved senders. The server must be able to send mail with PHP `mail()`. If the email fails, the booth falls back to the browser dialog.

## Storage

- Photos: `photos/{slug}/{code}.jpg` and `.gif`, thumbnails in `photos/{slug}/thumbs/`. Kept forever; delete from Admin > ფოტოები if needed.
- Event assets: `uploads/{event_id}/`.
- Guest codes are 10 random characters, so links can not be guessed.
