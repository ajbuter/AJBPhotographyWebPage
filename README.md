# AJB Photographs — Architecture, Usage & Deployment Guide

Portfolio web application for **AJB Photographs** (Aiden Buter), built with a vanilla HTML/CSS/JS single-page front end and a single-file PHP + MariaDB backend deployed on IONOS hosting.

---

## 1. Project Structure

| File | Purpose |
| :--- | :--- |
| [index.php](index.php) | HTML shell for the 3-page SPA (`#homePage`, `#categoryPage`, `#albumPage`), lightbox, and admin modals. Dynamically builds category/sport `<select>` options and appends cache-busting `filemtime()` query strings to CSS/JS. |
| [app.js](app.js) | Client-side routing, category/sport/tag filtering, justified photo grid layout, lightbox with EXIF/likes/comments/downloads, hero carousel renderer, and admin UI actions. |
| [styles.css](styles.css) | Complete stylesheet, design tokens (`:root` variables), responsive breakpoints, and `body:not(.is-admin) [data-admin-only]` visibility gating. |
| [server.php](server.php) | PHP front-controller handling all `/api/*` endpoints, `/thumbs/*` on-demand JPEG thumbnailing, `/uploads/*` serving (in local dev), EXIF/IPTC extraction, sessions, and MariaDB queries. |
| [config/db.php](config/db.php) | Shared PDO connection factory (`getDb()`) for MariaDB/MySQL (`utf8mb4`, native prepared statements, exception mode). |
| [.htaccess](.htaccess) | Apache rewrite rules for IONOS: blocks `/config/`, routes `/api/*` and `/thumbs/*` to `server.php`. |
| `.gitignore` | Excludes runtime/local-only files (`uploads/`, `thumbs/`, `db.json`, `deprecated/`, `.DS_Store`). |

---

## 2. How the Site Works

### Front-End Flow
1. **Initial Hydration**: On load, [app.js](app.js) runs two requests:
   - `GET /api/db` — fetches `albums`, `collections`, `categories`, `comments_enabled`, and `hero_carousel` configuration.
   - `GET /api/is-admin` — checks whether the current visitor is an admin (either via PHP session or local/trusted IP) and toggles `document.body.classList.add('is-admin')`. Admin controls stay hidden via CSS until confirmed.
2. **Hash Routing**:
   - `#` or empty → Home page (`#homePage`)
   - `#work`, `#about`, `#contact` → Home page scrolled smoothly to that section
   - `#sports`, `#sports/Basketball`, `#automotive`, etc. → Category page (`#categoryPage`)
   - `#album/<album_id>` → Album view (`#albumPage`)
3. **Justified Album Grid & Thumbnails**:
   - Grid tiles load `/thumbs/<filename>` (300px wide JPEGs generated on demand and cached in `thumbs/`) rather than full-resolution originals.
   - As thumbnails finish loading (`onload`), `layoutAlbumRows()` computes balanced horizontal row widths using each image's natural aspect ratio while preserving the active sort order (7 sort modes: Date Taken asc/desc, Upload Date desc/asc, Most Liked, Most Downloaded, File Name A–Z).
4. **Lightbox, Interactions & Downloads**:
   - Clicking a photo opens `#lightbox` with the full-resolution `/uploads/<filename>` image, formatted EXIF (`camera / lens / focal length / aperture / shutter / ISO / EV`), like button (`POST /api/interact`), optional comments drawer (`/api/comments`), and full-size download link.
   - Visitors can also download an entire album as a `.zip` via `GET /api/download-album?id=<album_id>`.
   - Likes are tracked per browser in `localStorage` (`ajb_liked_images`) and persisted as aggregate counts in `IMAGE.like_count`.

### Admin Features & Authentication
Admin capabilities are protected server-side by `requireAdmin()` in [server.php](server.php):
- **Session Login (`POST /api/login`)**: Verifies credentials against the `USER` and `ADMIN` tables (supporting bcrypt `password_verify` and auto-upgrading legacy `sha256$` hashes) and stores `$_SESSION['user_id']` / `$_SESSION['is_admin']`.
- **Local / Dev Auto-Admin (`ALLOW_LOCAL_AUTO_ADMIN`)**: When `ALLOW_LOCAL_AUTO_ADMIN` is `true` in [server.php](server.php), requests from `127.0.0.1`, `::1`, `192.168.*`, `10.*`, or the configured trusted IP (`134.22.144.19`) are automatically treated as `ADMIN`.
  > **Security note:** For public production domains, consider setting `ALLOW_LOCAL_AUTO_ADMIN` to `false` once you add a login trigger or authenticate via `/api/login`, so shared campus/NAT IPs cannot inherit admin access.
- **Admin Actions**:
  - **New Album / Edit Album / Delete Album**: Create albums with sport/custom tags and cover photos; edit metadata, swap covers, remove individual photos, or cascade-delete an entire album and its orphaned disk files.
  - **Add Photos / Bulk Import**: Stage image previews locally (`URL.createObjectURL`) and upload on submit via `POST /api/upload` (validates extensions/MIME, generates 300px EXIF-oriented thumbnails, extracts EXIF + IPTC keywords — leaving zero orphaned files if cancelled), paste external URLs, or import JSON/CSV manifests (`POST /api/import`).
  - **Sync / Force EXIF (`POST /api/backfill-exif`)**: Re-scans `/uploads/` files on disk to fill missing `METADATA` fields (`Sync EXIF`, preserving existing non-null edits) or overwrite all fields (`Force EXIF`), plus link IPTC `keyword` tags.
  - **Home Background Carousel (`#heroCarouselModal`)**: Toggle the hero photo carousel on/off, assign `landscape` / `portrait` / `both` / `excluded` roles and `top` / `center` / `bottom` crop anchors to album covers, album photos, or custom slides.

---

## 3. How It Interacts with IONOS Hosting

### Request Routing (Apache + `.htaccess`)
On IONOS shared/managed web hosting, Apache sits in front of PHP and uses [.htaccess](.htaccess):
```apache
RewriteEngine On
RewriteRule ^config/ - [F,L]
RewriteRule ^api/.*$ /server.php [L]
RewriteRule ^thumbs/.*$ /server.php [L]
```
- **Static assets (`index.php`, `styles.css`, `app.js`, `/uploads/*`)**: Served directly by Apache without booting [server.php](server.php) (fast, zero PHP overhead for full-size images).
- **`/config/*`**: Blocked with HTTP `403 Forbidden` so `config/db.php` can never be downloaded directly.
- **`/api/*` and `/thumbs/*`**: Rewritten internally to `server.php`. When `/thumbs/<file>` is requested and not yet cached on disk, `server.php` generates a 300px JPEG thumbnail from `uploads/<file>`, caches it in `thumbs/`, and serves it with `Cache-Control: public, max-age=31536000, immutable`.

### Server & PHP Requirements on IONOS
Ensure your IONOS hosting plan uses **PHP 8.0+** (PHP 8.1/8.2+ recommended) with these extensions enabled:
- `pdo_mysql` — MariaDB connection
- `gd` — thumbnail generation (`makeThumb`)
- `exif` — reading camera/lens/shutter/ISO/orientation (`exif_read_data`)
- `zip` — album ZIP downloads (`ZipArchive`)
- `mbstring` & `fileinfo` — UTF-8 comment handling and MIME detection

### Writable Directories & Git Deployments
- `uploads/` and `thumbs/` live on the IONOS webspace filesystem alongside `index.php` and `server.php` and are **ignored by Git** (`.gitignore`).
- Deploying new code (`git pull` or SFTP upload) updates PHP/JS/CSS without overwriting uploaded photos.
- Make sure `uploads/` and `thumbs/` have `0755` permissions so PHP can write uploaded photos and generated thumbnails.
- If you upload large batches of high-res JPEGs from Lightroom, adjust IONOS PHP limits (via IONOS control panel or `php.ini` / `.user.ini`) as needed:
  - `upload_max_filesize = 32M`
  - `post_max_size = 64M`
  - `max_execution_time = 120`

### Environment Variables vs. `config/db.php`
[config/db.php](config/db.php) checks `getenv('DB_HOST')`, `DB_PORT`, `DB_NAME`, `DB_USER`, and `DB_PASS` first, and falls back to the IONOS MariaDB credentials configured in that file (`db5022005240.hosting-data.io:3306`, database `dbs16389798`).
To override credentials without committing secrets to Git, add `SetEnv` directives in `.htaccess` (if permitted by your IONOS Apache tier) or configure them in your environment, and keep `config/db.php` free of production passwords in public repositories.

### Contact Form Note
The `#contact` form in [index.php](index.php) currently validates required fields client-side, resets the form, and displays a confirmation toast directing visitors to `contact.ajbphotography@gmail.com`. To send emails directly from IONOS, wire `handleContactSubmit()` in [app.js](app.js) to a `POST /api/contact` endpoint in [server.php](server.php) (using PHPMailer/SMTP or IONOS `mail()`) or a form service such as Formspree or Resend.

---

## 4. MariaDB Database Architecture

All persistent state lives in IONOS MariaDB (accessed via PDO in [config/db.php](config/db.php) with `utf8mb4` and `PDO::ATTR_EMULATE_PREPARES => false`).

### Core Tables
- **`USER` (`user_id`, `username`, `password`)** — Stores hashed user accounts (`password_hash`, with automatic migration from legacy `sha256$` hashes).
- **`ADMIN` (`user_id`)** & **`GENERAL_USER` (`user_id`)** — Role tables linked 1:1 to `USER`.
- **`COLLECTION` (`collection_id`, `name`, ...)** → **`CATEGORY` (`category_id`, `collection_id`, `name`, ...)** — Top-level portfolio taxonomy (`sports`, `automotive`, `portraits`, `environmental`, `events`).
- **`ALBUM` (`album_id`, `title`, `location`, `event_date`, `category_id`, `cover_url`)** — Individual shoots/events. `cover_url` is auto-added if missing (`ensureAlbumCoverColumn()`).
- **`IMAGE` (`image_id`, `file_name`, `file_path`, `file_type`, `file_size`, `upload_date`, `like_count`, `dl_count`, `album_id`, `user_id`)** — One row per photo. `file_path` stores `/uploads/<filename>` for local uploads or external URLs.
- **`METADATA` (`meta_id`, `image_id`, `camera`, `lens`, `exposure`, `aperture`, `focal_length`, `shutter_speed`, `date_taken`, `iso`)** — 1:1 EXIF metadata for each image. `iso` is auto-added if missing (`ensureMetadataIsoColumn()`).
- **`TAG` (`tag_id`, `tag_name`, `tag_value`)**, **`Album_Tag` (`album_id`, `tag_id`)**, **`Image_Tag` (`image_id`, `tag_id`)** — Flexible tagging:
  - User tags: `sport` (e.g., `Basketball`), `label` (album tags), `keyword` (IPTC keywords from Lightroom).
  - System hero carousel tags: `hero_carousel` (`landscape` | `portrait` | `both` | `excluded`), `hero_focus` (`top` | `center` | `bottom`), `hero_setting` (`enabled` | `disabled`), and `hero_custom_*` (manual slides).

### Auto-Created Feature Tables
Checked cleanly via `SHOW TABLES LIKE` and created on demand if absent:
- **`IMAGE_COMMENT` (`comment_id`, `image_id`, `author_name`, `body`, `created_at`)** — Visitor comments displayed in the lightbox drawer. Can be disabled globally by setting `ENABLE_COMMENTS` to `false` in both [server.php](server.php) and [app.js](app.js).
- **`SITE_SETTING` (`setting_key`, `setting_value`)** — Stores JSON configuration such as `hero_carousel` (mirrored alongside `TAG` entries so long external URLs and `excluded_covers` persist cleanly).

### Cascading Deletes & Disk Cleanup
`DELETE /api/delete` executes bottom-up inside a database transaction (`IMAGE_COMMENT` → `Image_Tag` → `METADATA` → `IMAGE` → `Album_Tag` → `ALBUM`). After commit, `server.php` verifies that deleted `file_path` / `cover_url` paths are no longer referenced by any remaining `IMAGE` or `ALBUM` row before unlinking files from `uploads/` and `thumbs/` and pruning `hero_carousel` references.

---

## 5. Local Development & API Reference

### Running Locally
```bash
php -S localhost:3000 server.php
```
Ensure the `DB_*` environment variables (or `config/db.php`) point to a reachable MariaDB instance. PHP's built-in server handles `/uploads/*`, `/thumbs/*`, and `/api/*` through `server.php`, and falls through (`return false`) for `index.php`, `app.js`, and `styles.css`.

### API Endpoints Summary

| Method & Path | Auth | Description |
| :--- | :--- | :--- |
| `GET /api/db` | Public | Full portfolio payload (`collections`, `categories`, `albums`, `hero_carousel`, `comments_enabled`). Disk dimensions are computed for covers/carousel slides publicly, and for all photos when admin or `?dims=1`. |
| `GET /api/me`, `GET /api/is-admin` | Public | Returns `{ logged_in, admin, is_admin, comments_enabled, user }`. |
| `POST /api/login`, `POST /api/logout`, `POST /api/register` | Public | Session authentication and general user registration. |
| `GET /api/collections`, `GET /api/categories`, `GET /api/albums` | Public | Filtered/aggregated hierarchy queries. |
| `POST /api/albums` | Admin | Create a new album with optional `sport`, `tags`, and `cover_url`. |
| `GET /api/search` | Public | Multi-table search (`q`, `category_id`, `album_id`, `location`, `camera`, `lens`, `tag_value`, `focal_length_min/max`, `date_taken_from/to`, `sort`, `order`). |
| `GET /api/image?id=...` | Public | Single image details + metadata + tags. |
| `POST /api/upload` | Admin | Upload image(s) (`jpg`, `jpeg`, `png`, `webp`, `gif`), generate 300px thumbnails, extract EXIF/IPTC, and optionally insert into an album. |
| `PUT/POST /api/edit` | Admin | Whitelisted updates for `album`, `image`, `metadata`, or `tag`. |
| `DELETE/POST /api/delete` | Admin | Transactional delete for `album`, `image`, `tag`, or `comment` + orphaned file cleanup. |
| `GET/POST/PUT /api/hero-carousel` | GET: Public / Write: Admin | Read or mutate home background carousel state, slide roles, and crop focus anchors. |
| `POST /api/interact` | Public | Increment/decrement `like_count` (`like` / `unlike`) or increment `dl_count` (`download`). |
| `GET/POST /api/comments`, `DELETE /api/comments` | GET/POST: Public / DELETE: Admin | Read, post, or moderate photo comments. |
| `GET /api/download-album?id=...` | Public | Streams a `.zip` of all local photos in an album and increments `dl_count`. |
| `GET /api/stats` | Public | SQL aggregations (`COUNT`, `SUM`, `AVG`, `MIN`, `MAX`) overall, by album, and by category. |
| `GET /api/export?format=json\|csv` | Public | Exports image + metadata + tag records as JSON or CSV. |
| `POST /api/import` | Admin | Bulk upserts album/image/metadata/tag records from uploaded JSON/CSV or JSON body. |
| `POST /api/backfill-exif` | Admin | Extracts/overwrites EXIF and IPTC keywords for existing `/uploads/` files. |
