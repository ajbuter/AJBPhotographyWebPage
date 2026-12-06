<?php
// CS 2300 Database Project (Phase 3) — Group N715
// Web Accessible Image Database System Backend (PHP + MariaDB)
// Authors: Aiden Buter, Claude Brown, Wesley Oxman
// File: server.php
//
// PURPOSE:
//   Single front-controller API and media server that connects the GUI to MariaDB:
//     1. Role-based authentication & sessions (USER, ADMIN, GENERAL_USER)
//     2. Hierarchy browsing (COLLECTION, CATEGORY, ALBUM, IMAGE, METADATA, TAG)
//     3. Multi-table search, filtering, sorting, and image detail views
//     4. Transactional CRUD, file uploads, EXIF extraction, thumbnails, and cascading deletes
//     5. SQL aggregations (MAX, MIN, AVG, COUNT, SUM) and CSV/JSON import/export
//
// USAGE:
//   php -S localhost:3000 server.php
//   or
//   deploy behind Apache / Nginx + PHP-FPM
//
// DEMO LOGIN CREDENTIALS (via POST /api/login):
//   Admins:        admin_aiden / admin123   |  admin_wesley / admin123
//   General Users: viewer_claude / viewer123 | viewer_guest / viewer123

declare(strict_types=1);

// Paths and config constants
define('UPLOADS_DIR', __DIR__ . '/uploads');
define('THUMBS_DIR',  __DIR__ . '/thumbs');
define('UPLOADS_URL', '/uploads');
define('SITE_TIMEZONE', 'America/Chicago'); // Local capture timezone fallback when EXIF omits offset
define('ALLOW_LOCAL_AUTO_ADMIN', true); // Can set auto-admin for local IPs (DEV Mode)
define('ENABLE_COMMENTS', true); // Set to false to disable and hide commenting for all users

// Load DB config (getDb()) from config/db.php or db.php
if (file_exists(__DIR__ . '/config/db.php')) {
    require_once __DIR__ . '/config/db.php';
} elseif (file_exists(__DIR__ . '/db.php')) {
    require_once __DIR__ . '/db.php';
} else {
    http_response_code(500);
    header('Content-Type: application/json');
    echo json_encode(['error' => 'Missing config/db.php']);
    exit;
}

// check for upload and thumbnail folders 
if (!is_dir(UPLOADS_DIR)) @mkdir(UPLOADS_DIR, 0755, true);
if (!is_dir(THUMBS_DIR))  @mkdir(THUMBS_DIR, 0755, true);

// Request method and path (query string stripped)
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri    = strtok($_SERVER['REQUEST_URI'] ?? '/', '?');

// ---------------------------------------------------------------------------
// HELPER FUNCTIONS
// ---------------------------------------------------------------------------

// Send JSON response and stop
function jsonResponse(mixed $data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

// Parse JSON request body into array
function getJsonBody(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') return [];
    $d = json_decode($raw, true);
    return is_array($d) ? $d : [];
}

// Generate unique ID like "img_<time>_<random>"
function genId(string $prefix): string {
    return $prefix . '_' . time() . '_' . bin2hex(random_bytes(4));
}

// Convert number or date string to UNIX timestamp
function parseTs(mixed $val): ?int {
    if ($val === null || $val === '') return null;
    if (is_numeric($val)) return (int) $val;
    $ts = strtotime((string) $val);
    return $ts !== false ? $ts : null;
}

// Safely resolve a file inside a base dir (blocks path traversal)
function safeFile(string $baseDir, string $name): ?string {
    $base = realpath($baseDir);
    if ($base === false) return null;
    $clean = basename(urldecode($name));
    if ($clean === '' || $clean === '.' || $clean === '..') return null;
    $full = $base . DIRECTORY_SEPARATOR . $clean;
    if (is_file($full) && str_starts_with((string) realpath($full), $base)) return $full;
    return null;
}

// Create a resized JPEG thumbnail with GD
function makeThumb(string $src, string $dest, int $newWidth = 300): bool {
    if (!extension_loaded('gd') || !is_file($src)) return false;
    $info = @getimagesize($src);
    if ($info === false) return false;
    // Load source image by MIME type
    $srcImg = match ($info['mime'] ?? '') {
        'image/jpeg' => @imagecreatefromjpeg($src),
        'image/png'  => @imagecreatefrompng($src),
        'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
        default      => false,
    };
    if (!$srcImg) return false;
    $w = imagesx($srcImg);
    $h = imagesy($srcImg);
    if ($w <= 0 || $h <= 0) { imagedestroy($srcImg); return false; }
    // Scale down only, keep aspect ratio
    $tw = min($newWidth, $w);
    $th = max(1, (int) floor($h * ($tw / $w)));
    $dstImg = imagecreatetruecolor($tw, $th);
    imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $tw, $th, $w, $h);
    $ok = @imagejpeg($dstImg, $dest, 82);
    imagedestroy($srcImg);
    imagedestroy($dstImg);
    return $ok;
}

// Parse numbers or fractions like "1/250" into float
function parseFraction(mixed $v): ?float {
    if (is_numeric($v)) return (float) $v;
    if (is_string($v) && str_contains($v, '/')) {
        [$n, $d] = explode('/', $v, 2);
        if (is_numeric($n) && is_numeric($d) && (float) $d != 0.0) return (float) $n / (float) $d;
    }
    return null;
}

// Read EXIF from file (Sony/Lightroom Classic JPEG), then apply manual overrides
function extractExif(string $filePath, array $overrides = []): array {
    $meta = [
        'camera' => null, 'lens' => null, 'exposure' => null,
        'aperture' => null, 'focal_length' => null, 'shutter_speed' => null, 'date_taken' => null, 'iso' => null,
    ];
    if (function_exists('exif_read_data') && is_file($filePath)) {
        $exif = @exif_read_data($filePath, 'EXIF,IFD0', true);
        if (is_array($exif)) {
            $ifd0 = $exif['IFD0'] ?? [];
            $ex   = $exif['EXIF'] ?? [];
            // Camera = make + model
            $make  = trim((string) ($ifd0['Make'] ?? ''));
            $model = trim((string) ($ifd0['Model'] ?? ''));
            if ($model !== '') {
                $meta['camera'] = ($make !== '' && !str_starts_with(strtolower($model), strtolower($make)))
                    ? trim($make . ' ' . $model) : $model;
            }
            // Lens model
            $lens = trim((string) ($ex['UndefinedTag:0xA434'] ?? $ex['LensModel'] ?? ''));
            if ($lens !== '') $meta['lens'] = $lens;
            // Exposure compensation (EV)
            if (isset($ex['ExposureBiasValue'])) {
                $ev = parseFraction($ex['ExposureBiasValue']);
                if ($ev !== null) $meta['exposure'] = ($ev > 0 ? '+' : '') . round($ev, 1) . ' EV';
            }
            // Aperture (f-number)
            if (isset($ex['FNumber'])) {
                $f = parseFraction($ex['FNumber']);
                if ($f !== null && $f > 0) $meta['aperture'] = 'f/' . rtrim(rtrim(number_format($f, 1, '.', ''), '0'), '.');
            }
            // Focal length (mm)
            if (isset($ex['FocalLength'])) {
                $fl = parseFraction($ex['FocalLength']);
                if ($fl !== null && $fl > 0) $meta['focal_length'] = (int) round($fl);
            }
            // Shutter speed (normalize fractions like "10/2500" -> "1/250s")
            if (!empty($ex['ExposureTime'])) {
                $rawExp = trim((string) $ex['ExposureTime']);
                $expVal = parseFraction($rawExp);
                if ($expVal !== null && $expVal > 0 && $expVal < 1) {
                    $meta['shutter_speed'] = '1/' . (int) round(1 / $expVal) . 's';
                } elseif ($expVal !== null && $expVal >= 1) {
                    $meta['shutter_speed'] = round($expVal, 2) . 's';
                } else {
                    $meta['shutter_speed'] = $rawExp;
                }
            }
            // ISO sensitivity
            $isoRaw = $ex['ISOSpeedRatings'] ?? $ex['PhotographicSensitivity'] ?? null;
            if (is_array($isoRaw)) $isoRaw = reset($isoRaw);
            if (is_numeric($isoRaw) && (int) $isoRaw > 0) $meta['iso'] = (int) $isoRaw;

            // Date taken -> UNIX timestamp (honors OffsetTimeOriginal, else SITE_TIMEZONE)
            $dtRaw = $ex['DateTimeOriginal'] ?? $ifd0['DateTime'] ?? null;
            if (is_string($dtRaw) && $dtRaw !== '') {
                $norm = preg_replace('/^(\d{4}):(\d{2}):(\d{2})/', '$1-$2-$3', trim($dtRaw));
                $off  = trim((string) ($ex['OffsetTimeOriginal'] ?? $ex['UndefinedTag:0x9011'] ?? ''));
                try {
                    $tz = ($off !== '' && preg_match('/^[+-]\d{2}:\d{2}$/', $off))
                        ? new DateTimeZone($off)
                        : new DateTimeZone(SITE_TIMEZONE);
                    $meta['date_taken'] = (new DateTimeImmutable((string) $norm, $tz))->getTimestamp();
                } catch (Throwable $e) {
                    $ts = strtotime((string) $norm);
                    if ($ts !== false) $meta['date_taken'] = $ts;
                }
            }
        }
    }
    // Manual overrides from upload/import
    foreach (['camera', 'lens', 'exposure', 'aperture', 'shutter_speed'] as $k) {
        if (!empty($overrides[$k])) $meta[$k] = trim((string) $overrides[$k]);
    }
    if (!empty($overrides['focal_length'])) $meta['focal_length'] = (int) $overrides['focal_length'];
    if (!empty($overrides['iso']))          $meta['iso']          = (int) $overrides['iso'];
    if (!empty($overrides['date_taken']))   $meta['date_taken']   = parseTs($overrides['date_taken']);
    return $meta;
}

// Extract IPTC keywords (Lightroom Classic exported keywords in 2#025)
function extractIptcKeywords(string $filePath): array {
    if (!function_exists('iptcparse') || !is_file($filePath)) return [];
    $info = [];
    @getimagesize($filePath, $info);
    if (empty($info['APP13'])) return [];
    $iptc = @iptcparse($info['APP13']);
    if (!is_array($iptc) || empty($iptc['2#025'])) return [];
    return array_values(array_unique(array_filter(array_map('trim', (array) $iptc['2#025']), static fn($s) => $s !== '')));
}

// Find a tag by name/value, or create it
function getOrCreateTag(PDO $pdo, string $name, string $val): string {
    $name = trim($name);
    $val  = trim($val);
    $st = $pdo->prepare('SELECT tag_id FROM TAG WHERE tag_name = ? AND tag_value = ?');
    $st->execute([$name, $val]);
    $found = $st->fetchColumn();
    if ($found !== false) return (string) $found;
    $id = genId('tag');
    $pdo->prepare('INSERT INTO TAG (tag_id, tag_name, tag_value) VALUES (?, ?, ?)')->execute([$id, $name, $val]);
    return $id;
}

// Add a 'tags' array to each image row (one batched query)
function attachImageTags(PDO $pdo, array $images): array {
    if (!$images) return $images;
    $ids = array_values(array_unique(array_column($images, 'image_id')));
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT it.image_id, t.tag_id, t.tag_name, t.tag_value FROM Image_Tag it JOIN TAG t ON it.tag_id = t.tag_id WHERE it.image_id IN ($ph)");
    $st->execute($ids);
    $map = [];
    foreach ($st->fetchAll() as $r) {
        $map[$r['image_id']][] = ['tag_id' => $r['tag_id'], 'tag_name' => $r['tag_name'], 'tag_value' => $r['tag_value']];
    }
    foreach ($images as &$img) $img['tags'] = $map[$img['image_id']] ?? [];
    return $images;
}

// Add a 'tags' array to each album row (one batched query)
function attachAlbumTags(PDO $pdo, array $albums): array {
    if (!$albums) return $albums;
    $ids = array_values(array_unique(array_column($albums, 'album_id')));
    $ph  = implode(',', array_fill(0, count($ids), '?'));
    $st  = $pdo->prepare("SELECT atg.album_id, t.tag_id, t.tag_name, t.tag_value FROM Album_Tag atg JOIN TAG t ON atg.tag_id = t.tag_id WHERE atg.album_id IN ($ph)");
    $st->execute($ids);
    $map = [];
    foreach ($st->fetchAll() as $r) {
        $map[$r['album_id']][] = ['tag_id' => $r['tag_id'], 'tag_name' => $r['tag_name'], 'tag_value' => $r['tag_value']];
    }
    foreach ($albums as &$alb) $alb['tags'] = $map[$alb['album_id']] ?? [];
    return $albums;
}

// Ensure ALBUM has a cover_url column (call outside transactions; DDL auto-commits in MariaDB)
function ensureAlbumCoverColumn(PDO $pdo): bool {
    static $hasCol = null;
    if ($hasCol !== null) return $hasCol;
    try {
        $st = $pdo->query("SHOW COLUMNS FROM ALBUM LIKE 'cover_url'");
        if ($st && $st->fetch()) return $hasCol = true;
        $pdo->exec('ALTER TABLE ALBUM ADD COLUMN cover_url VARCHAR(512) NULL DEFAULT NULL');
        return $hasCol = true;
    } catch (Throwable $e) {
        return $hasCol = false;
    }
}

// Ensure METADATA has an iso column (call outside transactions; DDL auto-commits in MariaDB)
function ensureMetadataIsoColumn(PDO $pdo): bool {
    static $hasCol = null;
    if ($hasCol !== null) return $hasCol;
    try {
        $st = $pdo->query("SHOW COLUMNS FROM METADATA LIKE 'iso'");
        if ($st && $st->fetch()) return $hasCol = true;
        $pdo->exec('ALTER TABLE METADATA ADD COLUMN iso INT NULL DEFAULT NULL');
        return $hasCol = true;
    } catch (Throwable $e) {
        return $hasCol = false;
    }
}

// Insert or update METADATA for an image without creating duplicate rows
function upsertImageMetadata(PDO $pdo, string $imageId, array $meta, bool $hasIsoCol, ?string $metaId = null, bool $forceOverwrite = false): string {
    $chk = $pdo->prepare('SELECT meta_id FROM METADATA WHERE image_id = ? LIMIT 1');
    $chk->execute([$imageId]);
    $existingMetaId = $chk->fetchColumn();
    if ($existingMetaId !== false) {
        $assign = static fn(string $col): string => $forceOverwrite ? "$col = ?" : "$col = COALESCE(?, $col)";
        $cols = ['camera', 'lens', 'exposure', 'aperture', 'focal_length', 'shutter_speed', 'date_taken'];
        if ($hasIsoCol) $cols[] = 'iso';
        $sql = 'UPDATE METADATA SET ' . implode(', ', array_map($assign, $cols)) . ' WHERE meta_id = ?';
        $params = [$meta['camera'], $meta['lens'], $meta['exposure'], $meta['aperture'], $meta['focal_length'], $meta['shutter_speed'], $meta['date_taken']];
        if ($hasIsoCol) $params[] = $meta['iso'];
        $params[] = (string) $existingMetaId;
        $pdo->prepare($sql)->execute($params);
        return (string) $existingMetaId;
    }
    $mid = $metaId ?: genId('meta');
    $cols = 'image_id, meta_id, camera, lens, exposure, aperture, focal_length, shutter_speed, date_taken' . ($hasIsoCol ? ', iso' : '');
    $phs  = '?, ?, ?, ?, ?, ?, ?, ?, ?' . ($hasIsoCol ? ', ?' : '');
    $params = [$imageId, $mid, $meta['camera'], $meta['lens'], $meta['exposure'], $meta['aperture'], $meta['focal_length'], $meta['shutter_speed'], $meta['date_taken']];
    if ($hasIsoCol) $params[] = $meta['iso'];
    $pdo->prepare("INSERT INTO METADATA ($cols) VALUES ($phs)")->execute($params);
    return $mid;
}

// Ensure IMAGE_COMMENT table exists for per-photo visitor comments (call outside transactions)
function ensureCommentsTable(PDO $pdo): bool {
    static $ready = null;
    if ($ready !== null) return $ready;
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS IMAGE_COMMENT (
            comment_id VARCHAR(64) PRIMARY KEY,
            image_id VARCHAR(64) NOT NULL,
            author_name VARCHAR(100) NOT NULL DEFAULT "Guest",
            body TEXT NOT NULL,
            created_at BIGINT NOT NULL,
            INDEX idx_comment_image_created (image_id, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        return $ready = true;
    } catch (Throwable $e) {
        return $ready = false;
    }
}

const HERO_SYSTEM_TAG_NAMES = ['hero_carousel', 'hero_focus', 'hero_setting', 'hero_custom_landscape', 'hero_custom_portrait', 'hero_custom_both', 'hero_custom_focus'];

// Read natural pixel width, height, and orientation ('landscape' | 'portrait') for a local /uploads/ file
function getLocalImageDimensions(string $url): array {
    $empty = ['width' => null, 'height' => null, 'orientation' => null];
    if (!str_starts_with($url, '/uploads/')) return $empty;
    $local = safeFile(UPLOADS_DIR, substr($url, 9));
    if (!$local) return $empty;
    $info = @getimagesize($local);
    if (!$info || empty($info[0]) || empty($info[1])) return $empty;
    $w = (int) $info[0];
    $h = (int) $info[1];
    if (function_exists('exif_read_data')) {
        $exif = @exif_read_data($local, 'IFD0');
        $ort  = (int) ($exif['Orientation'] ?? 1);
        if (in_array($ort, [5, 6, 7, 8], true)) [$w, $h] = [$h, $w];
    }
    if ($w <= 0 || $h <= 0) return $empty;
    return ['width' => $w, 'height' => $h, 'orientation' => $w >= $h ? 'landscape' : 'portrait'];
}

// Assign or clear a system hero tag ('hero_carousel' or 'hero_focus') on an ALBUM or IMAGE
function setEntityHeroTagVal(PDO $pdo, string $entity, string $id, string $tagName, ?string $val, array $allowed): ?string {
    $norm = ($val !== null && in_array(strtolower(trim($val)), $allowed, true)) ? strtolower(trim($val)) : null;
    if ($entity === 'image') {
        $st = $pdo->prepare('DELETE it FROM Image_Tag it JOIN TAG t ON it.tag_id = t.tag_id WHERE it.image_id = ? AND LOWER(t.tag_name) = ?');
        $st->execute([$id, strtolower($tagName)]);
        if ($norm !== null) {
            $tid = getOrCreateTag($pdo, $tagName, $norm);
            $pdo->prepare('INSERT IGNORE INTO Image_Tag (image_id, tag_id) VALUES (?, ?)')->execute([$id, $tid]);
        }
    } elseif ($entity === 'album') {
        $st = $pdo->prepare('DELETE atg FROM Album_Tag atg JOIN TAG t ON atg.tag_id = t.tag_id WHERE atg.album_id = ? AND LOWER(t.tag_name) = ?');
        $st->execute([$id, strtolower($tagName)]);
        if ($norm !== null) {
            $tid = getOrCreateTag($pdo, $tagName, $norm);
            $pdo->prepare('INSERT IGNORE INTO Album_Tag (album_id, tag_id) VALUES (?, ?)')->execute([$id, $tid]);
        }
    }
    return $norm;
}

// Keep matching cover IMAGE <-> ALBUM hero tags in sync when an image matches its album cover
function syncCoverTagFromImage(PDO $pdo, string $imgId, string $tagName, ?string $normVal, array $allowed, array &$cur): void {
    $hasCov = ensureAlbumCoverColumn($pdo);
    $stCov  = $pdo->prepare('SELECT i.file_path, a.album_id' . ($hasCov ? ', a.cover_url' : '') . ' FROM IMAGE i JOIN ALBUM a ON a.album_id = i.album_id WHERE i.image_id = ?');
    $stCov->execute([$imgId]);
    if ($covRow = $stCov->fetch()) {
        $fp = (string) ($covRow['file_path'] ?? '');
        if ($hasCov && (string) ($covRow['cover_url'] ?? '') === $fp) {
            setEntityHeroTagVal($pdo, 'album', (string) $covRow['album_id'], $tagName, $normVal, $allowed);
        }
        if ($tagName === 'hero_carousel' && $fp !== '' && $normVal !== 'excluded' && in_array($fp, $cur['excluded_covers'], true)) {
            $cur['excluded_covers'] = array_values(array_filter($cur['excluded_covers'], static fn($u) => $u !== $fp));
            $cur = saveHeroCarouselCfg($pdo, $cur);
        }
    }
}

// Sync user-editable album tags (sport + label) while preserving internal hero_* tags
function syncAlbumUserTags(PDO $pdo, string $albumId, ?string $sport, ?array $tags): void {
    $pdo->prepare("DELETE atg FROM Album_Tag atg JOIN TAG t ON atg.tag_id = t.tag_id WHERE atg.album_id = ? AND LOWER(t.tag_name) NOT IN ('hero_carousel', 'hero_focus', 'hero_setting')")
        ->execute([$albumId]);
    $link = $pdo->prepare('INSERT IGNORE INTO Album_Tag (album_id, tag_id) VALUES (?, ?)');
    $cleanSport = trim((string) ($sport ?? ''));
    if ($cleanSport !== '') {
        $link->execute([$albumId, getOrCreateTag($pdo, 'sport', $cleanSport)]);
    }
    if (is_array($tags)) {
        foreach ($tags as $t) {
            if (!is_string($t)) continue;
            $t = trim($t);
            if ($t === '') continue;
            [$tn, $tv] = str_contains($t, ':') ? array_map('trim', explode(':', $t, 2)) : ['label', $t];
            if ($tn === '' || $tv === '' || in_array(strtolower($tn), HERO_SYSTEM_TAG_NAMES, true)) continue;
            if ($cleanSport !== '' && strcasecmp($tv, $cleanSport) === 0 && strtolower($tn) === 'label') continue;
            $link->execute([$albumId, getOrCreateTag($pdo, $tn, $tv)]);
        }
    }
}

// Normalize hero_carousel config array
function normalizeHeroCarouselCfg(array $raw): array {
    $cleanList = static fn(mixed $arr): array => is_array($arr)
        ? array_values(array_unique(array_filter(array_map(static fn($u) => is_string($u) ? trim($u) : '', $arr), static fn($u) => $u !== '')))
        : [];
    $manualItems = [];
    $seenManual  = [];
    $rawManual   = is_array($raw['manual_items'] ?? null) ? $raw['manual_items'] : [];
    foreach ($rawManual as $item) {
        if (!is_array($item)) continue;
        $u = trim((string) ($item['url'] ?? ''));
        $r = strtolower(trim((string) ($item['role'] ?? 'landscape')));
        if (!in_array($r, ['landscape', 'portrait', 'both'], true)) $r = 'landscape';
        $f = strtolower(trim((string) ($item['focus'] ?? 'center')));
        if (!in_array($f, ['top', 'center', 'bottom'], true)) $f = 'center';
        if ($u !== '' && !isset($seenManual[$u])) {
            $seenManual[$u] = true;
            $manualItems[]  = ['url' => $u, 'role' => $r, 'focus' => $f];
        }
    }
    // Migrate legacy manual_images strings cleanly
    foreach ($cleanList($raw['manual_images'] ?? []) as $u) {
        if (!isset($seenManual[$u])) {
            $seenManual[$u] = true;
            $manualItems[]  = ['url' => $u, 'role' => 'landscape', 'focus' => 'center'];
        }
    }
    return [
        'enabled'         => array_key_exists('enabled', $raw) ? (bool) $raw['enabled'] : true,
        'excluded_covers' => $cleanList($raw['excluded_covers'] ?? []),
        'manual_items'    => $manualItems,
        'manual_images'   => array_map(static fn($m) => $m['url'], $manualItems),
    ];
}

// Load hero_carousel config from TAG (always works) + SITE_SETTING (best-effort)
function loadHeroCarouselCfg(PDO $pdo): array {
    $cfg = ['enabled' => true, 'excluded_covers' => [], 'manual_items' => []];
    $tagOverrides = [];

    // 1. Optional SITE_SETTING JSON store
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS SITE_SETTING (
            setting_key VARCHAR(64) PRIMARY KEY,
            setting_value MEDIUMTEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $st = $pdo->prepare('SELECT setting_value FROM SITE_SETTING WHERE setting_key = ?');
        $st->execute(['hero_carousel']);
        $json = $st->fetchColumn();
        if (is_string($json) && $json !== '') {
            $decoded = json_decode($json, true);
            if (is_array($decoded)) $cfg = $decoded;
        }
    } catch (Throwable $e) {
        // Fallback below uses core TAG table without needing CREATE TABLE privilege
    }

    // 2. Merge authoritative TAG table entries (hero_setting + hero_custom_*)
    try {
        $st = $pdo->query("SELECT tag_name, tag_value FROM TAG WHERE tag_name IN ('hero_setting', 'hero_custom_landscape', 'hero_custom_portrait', 'hero_custom_both', 'hero_custom_focus')");
        foreach ($st->fetchAll() as $row) {
            $tn = strtolower((string) $row['tag_name']);
            $tv = trim((string) $row['tag_value']);
            if ($tn === 'hero_setting') {
                $tagOverrides['enabled'] = ($tv !== 'disabled' && $tv !== '0');
            } elseif ($tn === 'hero_custom_focus' && str_contains($tv, '|')) {
                [$f, $u] = explode('|', $tv, 2);
                if (in_array($f, ['top', 'center', 'bottom'], true) && $u !== '') {
                    $tagOverrides['focus_map'][$u] = $f;
                }
            } elseif (str_starts_with($tn, 'hero_custom_') && $tv !== '') {
                $role = substr($tn, strlen('hero_custom_'));
                $tagOverrides['manual_map'][$tv] = $role;
            }
        }
    } catch (Throwable $e) {}

    $normalized = normalizeHeroCarouselCfg($cfg);
    if (array_key_exists('enabled', $tagOverrides)) {
        $normalized['enabled'] = $tagOverrides['enabled'];
    }
    if (!empty($tagOverrides['manual_map']) || !empty($tagOverrides['focus_map'])) {
        $byUrl = [];
        foreach ($normalized['manual_items'] as $m) $byUrl[$m['url']] = $m;
        foreach ($tagOverrides['manual_map'] ?? [] as $u => $r) {
            $byUrl[$u] = [
                'url'   => $u,
                'role'  => $r,
                'focus' => $tagOverrides['focus_map'][$u] ?? ($byUrl[$u]['focus'] ?? 'center'),
            ];
        }
        foreach ($tagOverrides['focus_map'] ?? [] as $u => $f) {
            if (isset($byUrl[$u])) $byUrl[$u]['focus'] = $f;
        }
        $normalized = normalizeHeroCarouselCfg([
            'enabled'         => $normalized['enabled'],
            'excluded_covers' => $normalized['excluded_covers'],
            'manual_items'    => array_values($byUrl),
        ]);
    }
    return $normalized;
}

// Persist hero_carousel config cleanly into TAG (guaranteed) + SITE_SETTING (best-effort)
function saveHeroCarouselCfg(PDO $pdo, array $cfg): array {
    $clean = normalizeHeroCarouselCfg($cfg);

    // 1. Always persist toggle + short manual image URLs/focus in core TAG table
    try {
        $pdo->prepare("DELETE FROM TAG WHERE tag_name IN ('hero_setting', 'hero_custom_landscape', 'hero_custom_portrait', 'hero_custom_both', 'hero_custom_focus')")->execute();
        $pdo->prepare('INSERT INTO TAG (tag_id, tag_name, tag_value) VALUES (?, ?, ?)')
            ->execute([genId('tag'), 'hero_setting', $clean['enabled'] ? 'enabled' : 'disabled']);
        foreach ($clean['manual_items'] as $m) {
            if (strlen($m['url']) <= 95) {
                $pdo->prepare('INSERT INTO TAG (tag_id, tag_name, tag_value) VALUES (?, ?, ?)')
                    ->execute([genId('tag'), 'hero_custom_' . $m['role'], $m['url']]);
            }
            $focusVal = ($m['focus'] ?? 'center') . '|' . $m['url'];
            if (strlen($focusVal) <= 95 && ($m['focus'] ?? 'center') !== 'center') {
                $pdo->prepare('INSERT INTO TAG (tag_id, tag_name, tag_value) VALUES (?, ?, ?)')
                    ->execute([genId('tag'), 'hero_custom_focus', $focusVal]);
            }
        }
    } catch (Throwable $e) {}

    // 2. Also mirror full JSON (including long external URLs) into SITE_SETTING when available
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS SITE_SETTING (
            setting_key VARCHAR(64) PRIMARY KEY,
            setting_value MEDIUMTEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $json = json_encode($clean, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $pdo->prepare('INSERT INTO SITE_SETTING (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)')
            ->execute(['hero_carousel', $json]);
    } catch (Throwable $e) {}

    return $clean;
}

// Load nested albums & flat images with dimensions, user tags, and hero_tag resolved from MariaDB
function fetchPortfolioHierarchy(PDO $pdo): array {
    ensureAlbumCoverColumn($pdo);
    $hasIsoCol   = ensureMetadataIsoColumn($pdo);
    $hasComments = ENABLE_COMMENTS ? ensureCommentsTable($pdo) : false;
    $albumsRaw   = attachAlbumTags($pdo, $pdo->query('SELECT * FROM ALBUM ORDER BY event_date DESC')->fetchAll());
    $isoSel      = $hasIsoCol ? ', m.iso' : '';
    $imagesRaw   = attachImageTags($pdo, $pdo->query("SELECT i.*, m.meta_id, m.camera, m.lens, m.exposure, m.aperture, m.focal_length, m.shutter_speed, m.date_taken$isoSel FROM IMAGE i LEFT JOIN METADATA m ON m.image_id = i.image_id ORDER BY i.upload_date ASC")->fetchAll());
    $commentCounts = [];
    if ($hasComments) {
        foreach ($pdo->query('SELECT image_id, COUNT(*) AS cnt FROM IMAGE_COMMENT GROUP BY image_id')->fetchAll() as $cr) {
            $commentCounts[$cr['image_id']] = (int) $cr['cnt'];
        }
    }
    $photosByAlb = [];
    $allPhotos   = [];
    foreach ($imagesRaw as $img) {
        $heroTag   = null;
        $heroFocus = null;
        $userTags  = [];
        foreach ($img['tags'] as $t) {
            $tn = strtolower((string) $t['tag_name']);
            if ($tn === 'hero_carousel') {
                $heroTag = strtolower((string) $t['tag_value']);
            } elseif ($tn === 'hero_focus') {
                $heroFocus = strtolower((string) $t['tag_value']);
            } elseif (!in_array($tn, HERO_SYSTEM_TAG_NAMES, true)) {
                $userTags[] = $t;
            }
        }
        $dims = getLocalImageDimensions((string) $img['file_path']);
        $photoObj = [
            'id'            => $img['image_id'],
            'image_id'      => $img['image_id'],
            'album_id'      => $img['album_id'],
            'url'           => $img['file_path'],
            'file_name'     => $img['file_name'],
            'file_path'     => $img['file_path'],
            'file_type'     => $img['file_type'],
            'file_size'     => (int) $img['file_size'],
            'upload_date'   => (int) $img['upload_date'],
            'like_count'    => (int) $img['like_count'],
            'dl_count'      => (int) $img['dl_count'],
            'comment_count' => $commentCounts[$img['image_id']] ?? 0,
            'width'         => $dims['width'],
            'height'        => $dims['height'],
            'orientation'   => $dims['orientation'],
            'hero_tag'      => $heroTag,
            'hero_focus'    => $heroFocus,
            'tags'          => $userTags,
            'metadata'      => [
                'meta_id'       => $img['meta_id'],
                'camera'        => $img['camera'],
                'lens'          => $img['lens'],
                'exposure'      => $img['exposure'],
                'aperture'      => $img['aperture'],
                'focal_length'  => $img['focal_length'] !== null ? (int) $img['focal_length'] : null,
                'shutter_speed' => $img['shutter_speed'],
                'date_taken'    => $img['date_taken'] !== null ? (int) $img['date_taken'] : null,
                'iso'           => isset($img['iso']) && $img['iso'] !== null ? (int) $img['iso'] : null,
            ],
        ];
        $photosByAlb[$img['album_id']][] = $photoObj;
        $allPhotos[] = $photoObj;
    }

    $albums = [];
    foreach ($albumsRaw as $alb) {
        $aid = $alb['album_id'];
        $ps  = $photosByAlb[$aid] ?? [];
        $sport = null; $tagNames = []; $albHeroTag = null; $albHeroFocus = null;
        foreach ($alb['tags'] as $t) {
            $tn = strtolower((string) $t['tag_name']);
            if ($tn === 'hero_carousel') {
                $albHeroTag = strtolower((string) $t['tag_value']);
                continue;
            }
            if ($tn === 'hero_focus') {
                $albHeroFocus = strtolower((string) $t['tag_value']);
                continue;
            }
            if (in_array($tn, HERO_SYSTEM_TAG_NAMES, true)) continue;
            $tagNames[] = $t['tag_value'];
            if ($tn === 'sport') $sport = $t['tag_value'];
        }
        $cover     = !empty($alb['cover_url']) ? $alb['cover_url'] : ($ps[0]['url'] ?? null);
        $coverDims = $cover ? getLocalImageDimensions((string) $cover) : ['width' => null, 'height' => null, 'orientation' => null];
        $albums[] = [
            'id'                => $aid,
            'album_id'          => $aid,
            'name'              => $alb['title'],
            'title'             => $alb['title'],
            'category'          => $alb['category_id'],
            'category_id'       => $alb['category_id'],
            'location'          => $alb['location'],
            'sport'             => $sport,
            'date'              => $alb['event_date'] ? gmdate('Y-m-d', (int) $alb['event_date']) : null,
            'event_date'        => $alb['event_date'] !== null ? (int) $alb['event_date'] : null,
            'tags'              => $tagNames,
            'hero_tag'          => $albHeroTag,
            'hero_focus'        => $albHeroFocus,
            'cover'             => $cover,
            'cover_width'       => $coverDims['width'],
            'cover_height'      => $coverDims['height'],
            'cover_orientation' => $coverDims['orientation'],
            'photos'            => $ps,
        ];
    }
    return ['albums' => $albums, 'photos' => $allPhotos];
}

// Build resolved hero_carousel payload with separate landscape (desktop) & portrait (mobile) lists
function buildHeroCarouselPayload(array $cfg, array $albums, array $allPhotos = []): array {
    $photoByUrl = [];
    $albumNameById = [];
    foreach ($albums as $alb) $albumNameById[$alb['album_id']] = $alb['name'];
    foreach ($allPhotos as $p) {
        if (!isset($photoByUrl[$p['url']])) $photoByUrl[$p['url']] = $p;
    }

    $landscapeItems = []; $landscapeSeen = [];
    $portraitItems  = []; $portraitSeen  = [];
    $excludedItems  = []; $excludedSeen  = [];
    $allCovers      = []; $coverUrlSeen  = [];

    $addLandscape = static function(array $item) use (&$landscapeItems, &$landscapeSeen): void {
        if ($item['url'] !== '' && !isset($landscapeSeen[$item['url']])) {
            $landscapeSeen[$item['url']] = true;
            $landscapeItems[] = $item;
        }
    };
    $addPortrait = static function(array $item) use (&$portraitItems, &$portraitSeen): void {
        if ($item['url'] !== '' && !isset($portraitSeen[$item['url']])) {
            $portraitSeen[$item['url']] = true;
            $portraitItems[] = $item;
        }
    };

    // 1. Custom manual entries (uploaded directly or pasted URL)
    foreach ($cfg['manual_items'] as $m) {
        $u    = $m['url'];
        $role = $m['role'];
        $dims = getLocalImageDimensions($u);
        $item = [
            'url'         => $u,
            'source'      => 'manual',
            'role'        => $role,
            'focus'       => $m['focus'] ?? 'center',
            'orientation' => $dims['orientation'],
        ];
        if ($role === 'landscape' || $role === 'both') $addLandscape($item);
        if ($role === 'portrait'  || $role === 'both') $addPortrait($item);
    }

    // 2. Photos inside albums explicitly tagged in DB Image_Tag ('hero_carousel': landscape | portrait | both)
    foreach ($allPhotos as $p) {
        $role = $p['hero_tag'] ?? null;
        if (!$role || $role === 'excluded') continue;
        $item = [
            'url'         => $p['url'],
            'source'      => 'photo',
            'image_id'    => $p['image_id'],
            'album_id'    => $p['album_id'],
            'album_name'  => $albumNameById[$p['album_id']] ?? '',
            'role'        => $role,
            'focus'       => $p['hero_focus'] ?? null,
            'orientation' => $p['orientation'],
        ];
        if ($role === 'landscape' || $role === 'both') $addLandscape($item);
        if ($role === 'portrait'  || $role === 'both') $addPortrait($item);
    }

    // 3. Album covers (automatically included on desktop/landscape if horizontal & not excluded/portrait-only)
    $excludedSet = array_flip($cfg['excluded_covers']);
    foreach ($albums as $alb) {
        $cov = trim((string) ($alb['cover'] ?? ''));
        if ($cov === '' || isset($coverUrlSeen[$cov])) continue;
        $coverUrlSeen[$cov] = true;
        $linkedImg   = $photoByUrl[$cov] ?? null;
        $effRole     = $alb['hero_tag'] ?: ($linkedImg['hero_tag'] ?? null);
        $effFocus    = $alb['hero_focus'] ?: ($linkedImg['hero_focus'] ?? null);
        $orientation = $alb['cover_orientation'] ?? ($linkedImg['orientation'] ?? null);
        $isExcluded  = ($effRole === 'excluded') || isset($excludedSet[$cov]);

        $coverItem = [
            'url'         => $cov,
            'source'      => 'cover',
            'album_id'    => $alb['album_id'],
            'album_name'  => $alb['name'],
            'image_id'    => $linkedImg['image_id'] ?? null,
            'role'        => $isExcluded ? 'excluded' : ($effRole ?: ($orientation === 'portrait' ? 'portrait-auto-skip' : 'cover-auto')),
            'hero_tag'    => $effRole,
            'focus'       => $effFocus,
            'orientation' => $orientation,
        ];
        $allCovers[] = $coverItem;

        if ($isExcluded) {
            if (!isset($excludedSeen[$cov])) {
                $excludedSeen[$cov] = true;
                $excludedItems[]    = $coverItem;
            }
            continue;
        }
        if ($effRole === 'portrait' || $effRole === 'both') {
            $addPortrait($coverItem + ['role' => $effRole]);
        }
        if ($effRole === 'landscape' || $effRole === 'both' || ($effRole === null && $orientation !== 'portrait')) {
            $addLandscape($coverItem + ['role' => $effRole ?: 'landscape']);
        }
    }

    $landscapeUrls = array_map(static fn($i) => $i['url'], $landscapeItems);
    $portraitUrls  = array_map(static fn($i) => $i['url'], $portraitItems);
    return $cfg + [
        'album_covers'     => array_map(static fn($c) => $c['url'], $allCovers),
        'all_covers'       => $allCovers,
        'landscape_items'  => $landscapeItems,
        'portrait_items'   => $portraitItems,
        'excluded_items'   => $excludedItems,
        'landscape_images' => $landscapeUrls,
        'portrait_images'  => $portraitUrls,
        'images'           => $landscapeUrls,
    ];
}

// ---------------------------------------------------------------------------
// STATIC MEDIA ROUTES
// ---------------------------------------------------------------------------

// Serve original uploaded images
if (str_starts_with($uri, '/uploads/')) {
    $f = safeFile(UPLOADS_DIR, substr($uri, 9));
    if ($f) {
        header('Content-Type: ' . (mime_content_type($f) ?: 'application/octet-stream'));
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($f);
        exit;
    }
    http_response_code(404); exit('Not found');
}
// Serve thumbnails (generate on demand if missing)
if (str_starts_with($uri, '/thumbs/')) {
    $rel = substr($uri, 8);
    $f = safeFile(THUMBS_DIR, $rel);
    if ($f) {
        header('Content-Type: image/jpeg');
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($f);
        exit;
    }
    // No cached thumb: build one from the original
    $orig = safeFile(UPLOADS_DIR, $rel);
    if ($orig) {
        $dst = THUMBS_DIR . DIRECTORY_SEPARATOR . basename($orig);
        if (makeThumb($orig, $dst, 300) && is_file($dst)) {
            header('Content-Type: image/jpeg');
            header('Cache-Control: public, max-age=31536000, immutable');
            readfile($dst);
            exit;
        }
        // Fall back to the original if thumbnailing fails
        header('Content-Type: ' . (mime_content_type($orig) ?: 'application/octet-stream'));
        header('Cache-Control: public, max-age=31536000, immutable');
        readfile($orig);
        exit;
    }
    http_response_code(404); exit('Not found');
}
// Non-API paths fall through to the PHP built-in server (static files)
if (!str_starts_with($uri, '/api/')) return false;

// ---------------------------------------------------------------------------
// CORS & SESSION SETUP
// ---------------------------------------------------------------------------

// Allow cross-origin requests with cookies
if (!empty($_SERVER['HTTP_ORIGIN'])) {
    header('Access-Control-Allow-Origin: ' . $_SERVER['HTTP_ORIGIN']);
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
}
// Answer CORS preflight requests
if ($method === 'OPTIONS') { http_response_code(204); exit; }
// Start session with safe cookie settings
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'path' => '/']);
    session_start();
}

// ---------------------------------------------------------------------------
// AUTH HELPERS
// ---------------------------------------------------------------------------

// Get logged-in user from session (or local auto-admin if enabled)
function currentUser(): ?array { 
    if (!empty($_SESSION['user_id'])) {
        return [
            'user_id' => $_SESSION['user_id'],
            'username' => $_SESSION['username'] ?? '',
            'is_admin' => !empty($_SESSION['is_admin']),
            'role' => !empty($_SESSION['is_admin']) ? 'ADMIN' : 'GENERAL_USER',
        ];
    }
    // DEV shortcut for local/private IPs
    if (ALLOW_LOCAL_AUTO_ADMIN) {
        $ip = str_replace('::ffff:', '', $_SERVER['REMOTE_ADDR'] ?? '');
        if (in_array($ip, ['::1', '127.0.0.1', '134.22.144.19'], true) || str_starts_with($ip, '192.168.') || str_starts_with($ip, '10.')) {
            return ['user_id' => 'usr_admin_1', 'username' => 'local_admin', 'is_admin' => true, 'role' => 'ADMIN'];
        }
    }
    return null;
}
// Require any logged-in user (401 otherwise)
function requireLogin(): array {
    $u = currentUser();
    if (!$u) jsonResponse(['error' => 'Login required'], 401);
    return $u;
}
// Require an admin (403 otherwise)
function requireAdmin(): array {
    $u = requireLogin();
    if (!$u['is_admin']) jsonResponse(['error' => 'Admin required'], 403);
    return $u;
}
// Check password; upgrades legacy SHA-256 hashes to bcrypt on success
function verifyPw(PDO $pdo, string $uid, string $plain, string $stored): bool {
    if (str_starts_with($stored, 'sha256$')) {
        [$algo, $salt, $hex] = explode('$', $stored, 3);
        if (hash_equals($hex, hash('sha256', $salt . $plain))) {
            // Re-hash with PHP's password_hash and save
            $pdo->prepare('UPDATE `USER` SET password = ? WHERE user_id = ?')->execute([password_hash($plain, PASSWORD_DEFAULT), $uid]);
            return true;
        }
        return false;
    }
    return password_verify($plain, $stored);
}

// ---------------------------------------------------------------------------
// API ROUTER
// ---------------------------------------------------------------------------

try {
    $pdo = getDb();

    // POST /api/login — authenticate and start session
    if ($uri === '/api/login' && $method === 'POST') {
        $b = getJsonBody();
        // Look up user and which role table they belong to
        $st = $pdo->prepare('SELECT u.user_id, u.username, u.password, a.user_id AS admin_id, g.user_id AS gen_id FROM `USER` u LEFT JOIN ADMIN a ON u.user_id = a.user_id LEFT JOIN GENERAL_USER g ON u.user_id = g.user_id WHERE u.username = ?');
        $st->execute([trim((string) ($b['username'] ?? ''))]);
        $r = $st->fetch();
        if (!$r || !verifyPw($pdo, $r['user_id'], (string) ($b['password'] ?? ''), $r['password'])) {
            jsonResponse(['error' => 'Invalid credentials'], 401);
        }
        $isAdmin = $r['admin_id'] !== null;
        session_regenerate_id(true); // prevent session hangs
        $_SESSION['user_id'] = $r['user_id'];
        $_SESSION['username'] = $r['username'];
        $_SESSION['is_admin'] = $isAdmin;
        jsonResponse(['ok' => true, 'logged_in' => true, 'is_admin' => $isAdmin, 'admin' => $isAdmin, 'role' => $isAdmin ? 'ADMIN' : 'GENERAL_USER', 'user' => ['user_id' => $r['user_id'], 'username' => $r['username'], 'is_admin' => $isAdmin]]);
    }

    // POST /api/logout — end session
    if ($uri === '/api/logout' && $method === 'POST') {
        $_SESSION = [];
        session_destroy();
        jsonResponse(['ok' => true, 'logged_in' => false, 'is_admin' => false]);
    }

    // POST /api/register — create a new GENERAL_USER
    if ($uri === '/api/register' && $method === 'POST') {
        $b = getJsonBody();
        $u = trim((string) ($b['username'] ?? ''));
        $p = (string) ($b['password'] ?? '');
        if (strlen($u) < 3 || strlen($p) < 6) jsonResponse(['error' => 'Username >= 3 chars and password >= 6 chars'], 400);
        $uid = genId('usr');
        // Insert into USER + GENERAL_USER atomically!!!
        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO `USER` (user_id, username, password) VALUES (?, ?, ?)')->execute([$uid, $u, password_hash($p, PASSWORD_DEFAULT)]);
            $pdo->prepare('INSERT INTO GENERAL_USER (user_id) VALUES (?)')->execute([$uid]);
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        jsonResponse(['ok' => true, 'user_id' => $uid, 'username' => $u, 'role' => 'GENERAL_USER'], 201);
    }

    // GET /api/me (or /api/is-admin) — current session info
    if (($uri === '/api/me' || $uri === '/api/is-admin') && $method === 'GET') {
        $u = currentUser();
        jsonResponse(['logged_in' => $u !== null, 'admin' => (bool) ($u['is_admin'] ?? false), 'is_admin' => (bool) ($u['is_admin'] ?? false), 'comments_enabled' => ENABLE_COMMENTS, 'user' => $u]);
    }

    // GET /api/collections — collections with category/album/image counts
    if ($uri === '/api/collections' && $method === 'GET') {
        $rows = $pdo->query('SELECT col.*, COUNT(DISTINCT cat.category_id) AS category_count, COUNT(DISTINCT alb.album_id) AS album_count, COUNT(DISTINCT img.image_id) AS image_count FROM COLLECTION col LEFT JOIN CATEGORY cat ON cat.collection_id = col.collection_id LEFT JOIN ALBUM alb ON alb.category_id = cat.category_id LEFT JOIN IMAGE img ON img.album_id = alb.album_id GROUP BY col.collection_id')->fetchAll();
        jsonResponse(['collections' => $rows]);
    }

    // GET /api/categories — categories with counts 
    if ($uri === '/api/categories' && $method === 'GET') {
        $sql = 'SELECT cat.*, col.name AS collection_name, COUNT(DISTINCT alb.album_id) AS album_count, COUNT(DISTINCT img.image_id) AS image_count FROM CATEGORY cat JOIN COLLECTION col ON col.collection_id = cat.collection_id LEFT JOIN ALBUM alb ON alb.category_id = cat.category_id LEFT JOIN IMAGE img ON img.album_id = alb.album_id';
        $params = [];
        if (!empty($_GET['collection_id'])) { $sql .= ' WHERE cat.collection_id = ?'; $params[] = $_GET['collection_id']; }
        $sql .= ' GROUP BY cat.category_id';
        $st = $pdo->prepare($sql); $st->execute($params);
        jsonResponse(['categories' => $st->fetchAll()]);
    }

    // GET /api/albums — albums with tags (filter by category/location)
    if ($uri === '/api/albums' && $method === 'GET') {
        $sql = 'SELECT alb.*, cat.name AS category_name, col.collection_id, col.name AS collection_name, COUNT(DISTINCT img.image_id) AS image_count FROM ALBUM alb JOIN CATEGORY cat ON cat.category_id = alb.category_id JOIN COLLECTION col ON col.collection_id = cat.collection_id LEFT JOIN IMAGE img ON img.album_id = alb.album_id';
        $w = []; $params = [];
        if (!empty($_GET['category_id'])) { $w[] = 'alb.category_id = ?'; $params[] = $_GET['category_id']; }
        if (!empty($_GET['location']))    { $w[] = 'alb.location LIKE ?'; $params[] = '%' . $_GET['location'] . '%'; }
        if ($w) $sql .= ' WHERE ' . implode(' AND ', $w);
        $sql .= ' GROUP BY alb.album_id ORDER BY alb.event_date DESC';
        $st = $pdo->prepare($sql); $st->execute($params);
        jsonResponse(['albums' => attachAlbumTags($pdo, $st->fetchAll())]);
    }

    // GET /api/db — full nested dump for the GUI (albums > photos > metadata/tags) 
    if ($uri === '/api/db' && $method === 'GET') {
        $heroCfg     = loadHeroCarouselCfg($pdo);
        $collections = $pdo->query('SELECT * FROM COLLECTION')->fetchAll();
        $categories  = $pdo->query('SELECT * FROM CATEGORY')->fetchAll();
        $hier        = fetchPortfolioHierarchy($pdo);
        jsonResponse([
            'collections'      => $collections,
            'categories'       => $categories,
            'albums'           => $hier['albums'],
            'comments_enabled' => ENABLE_COMMENTS,
            'hero_carousel'    => buildHeroCarouselPayload($heroCfg, $hier['albums'], $hier['photos']),
        ]);
    }

    // GET/POST/PUT /api/hero-carousel — read or update home page background carousel config & DB tags
    if ($uri === '/api/hero-carousel' && in_array($method, ['GET', 'POST', 'PUT'], true)) {
        if ($method !== 'GET') {
            requireAdmin();
            $cur = loadHeroCarouselCfg($pdo);
            $b   = getJsonBody();
            $act = strtolower(trim((string) ($b['action'] ?? '')));

            if ($act === 'toggle') {
                $cur['enabled'] = !empty($b['enabled']);
                $cur = saveHeroCarouselCfg($pdo, $cur);
            } elseif ($act === 'set_image_role' || $act === 'set_image_focus') {
                $imgId = trim((string) ($b['image_id'] ?? ''));
                if ($imgId === '') jsonResponse(['error' => 'image_id required'], 400);
                $isFocus = ($act === 'set_image_focus');
                $tagName = $isFocus ? 'hero_focus' : 'hero_carousel';
                $allowed = $isFocus ? ['top', 'center', 'bottom'] : ['landscape', 'portrait', 'both', 'excluded'];
                $rawVal  = trim((string) ($b[$isFocus ? 'focus' : 'role'] ?? ''));
                $norm    = ($rawVal === '' || $rawVal === 'none' || $rawVal === 'default') ? null : $rawVal;
                $saved   = setEntityHeroTagVal($pdo, 'image', $imgId, $tagName, $norm, $allowed);
                syncCoverTagFromImage($pdo, $imgId, $tagName, $saved, $allowed, $cur);
            } elseif ($act === 'set_album_role' || $act === 'set_album_focus') {
                $albId = trim((string) ($b['album_id'] ?? ''));
                $url   = trim((string) ($b['url'] ?? ''));
                if ($albId === '') jsonResponse(['error' => 'album_id required'], 400);
                $isFocus = ($act === 'set_album_focus');
                $tagName = $isFocus ? 'hero_focus' : 'hero_carousel';
                $allowed = $isFocus ? ['top', 'center', 'bottom'] : ['landscape', 'portrait', 'both', 'excluded'];
                $rawVal  = trim((string) ($b[$isFocus ? 'focus' : 'role'] ?? ''));
                $norm    = setEntityHeroTagVal($pdo, 'album', $albId, $tagName, ($rawVal === '' || $rawVal === 'none' || $rawVal === 'default') ? null : $rawVal, $allowed);
                if ($url !== '') {
                    $stImg = $pdo->prepare('SELECT image_id FROM IMAGE WHERE album_id = ? AND file_path = ? LIMIT 1');
                    $stImg->execute([$albId, $url]);
                    $coverImgId = $stImg->fetchColumn();
                    if ($coverImgId !== false) setEntityHeroTagVal($pdo, 'image', (string) $coverImgId, $tagName, $norm, $allowed);
                    if (!$isFocus) {
                        $cur['excluded_covers'] = ($norm === 'excluded')
                            ? array_values(array_unique(array_merge($cur['excluded_covers'], [$url])))
                            : array_values(array_filter($cur['excluded_covers'], static fn($u) => $u !== $url));
                        $cur = saveHeroCarouselCfg($pdo, $cur);
                    }
                }
            } elseif ($act === 'add_manual' || $act === 'set_manual_role' || $act === 'set_manual_focus') {
                $url = trim((string) ($b['url'] ?? ''));
                if ($url === '') jsonResponse(['error' => 'url required'], 400);
                $byUrl = [];
                foreach ($cur['manual_items'] as $m) $byUrl[$m['url']] = $m;
                $existing = $byUrl[$url] ?? ['url' => $url, 'role' => 'landscape', 'focus' => 'center'];
                if ($act !== 'set_manual_focus') {
                    $role = strtolower(trim((string) ($b['role'] ?? 'auto')));
                    if (!in_array($role, ['landscape', 'portrait', 'both'], true)) {
                        $dims = getLocalImageDimensions($url);
                        $role = ($dims['orientation'] === 'portrait') ? 'portrait' : 'landscape';
                    }
                    $existing['role'] = $role;
                }
                if (array_key_exists('focus', $b)) {
                    $f = strtolower(trim((string) $b['focus']));
                    if (in_array($f, ['top', 'center', 'bottom'], true)) $existing['focus'] = $f;
                }
                $byUrl[$url]            = $existing;
                $cur['manual_items']    = array_values($byUrl);
                $cur['excluded_covers'] = array_values(array_filter($cur['excluded_covers'], static fn($u) => $u !== $url));
                $cur = saveHeroCarouselCfg($pdo, $cur);
            } elseif ($act === 'remove_manual') {
                $url = trim((string) ($b['url'] ?? ''));
                $cur['manual_items'] = array_values(array_filter($cur['manual_items'], static fn($m) => $m['url'] !== $url));
                $cur = saveHeroCarouselCfg($pdo, $cur);
            } else {
                $next = [
                    'enabled'         => array_key_exists('enabled', $b) ? (bool) $b['enabled'] : $cur['enabled'],
                    'excluded_covers' => array_key_exists('excluded_covers', $b) ? $b['excluded_covers'] : $cur['excluded_covers'],
                    'manual_items'    => array_key_exists('manual_items', $b) ? $b['manual_items'] : $cur['manual_items'],
                    'manual_images'   => array_key_exists('manual_images', $b) ? $b['manual_images'] : [],
                ];
                $cur = saveHeroCarouselCfg($pdo, $next);
            }
            $hier = fetchPortfolioHierarchy($pdo);
            jsonResponse(['ok' => true, 'hero_carousel' => buildHeroCarouselPayload($cur, $hier['albums'], $hier['photos'])]);
        }
        $cur  = loadHeroCarouselCfg($pdo);
        $hier = fetchPortfolioHierarchy($pdo);
        jsonResponse(['hero_carousel' => buildHeroCarouselPayload($cur, $hier['albums'], $hier['photos'])]);
    }

    // GET /api/search — multi-table image search with filters and sorting
    if ($uri === '/api/search' && $method === 'GET') {
        $w = []; $params = [];
        // Keyword search across file, album, camera, lens, and tag text
        if (!empty($_GET['q'])) { $kw = '%' . trim((string) $_GET['q']) . '%'; $w[] = '(i.file_name LIKE ? OR alb.title LIKE ? OR alb.location LIKE ? OR m.camera LIKE ? OR m.lens LIKE ? OR t.tag_value LIKE ?)'; array_push($params, $kw, $kw, $kw, $kw, $kw, $kw); }
        // Individual filters
        if (!empty($_GET['category_id'])) { $w[] = 'cat.category_id = ?'; $params[] = $_GET['category_id']; }
        if (!empty($_GET['album_id']))    { $w[] = 'alb.album_id = ?';    $params[] = $_GET['album_id']; }
        if (!empty($_GET['location']))    { $w[] = 'alb.location LIKE ?'; $params[] = '%' . $_GET['location'] . '%'; }
        if (!empty($_GET['camera']))      { $w[] = 'm.camera LIKE ?';     $params[] = '%' . $_GET['camera'] . '%'; }
        if (!empty($_GET['lens']))        { $w[] = 'm.lens LIKE ?';       $params[] = '%' . $_GET['lens'] . '%'; }
        if (!empty($_GET['tag_value']))   { $w[] = '(t.tag_value LIKE ? OR at_t.tag_value LIKE ?)'; $params[] = '%' . $_GET['tag_value'] . '%'; $params[] = '%' . $_GET['tag_value'] . '%'; }
        // Focal length range
        if (isset($_GET['focal_length_min']) && $_GET['focal_length_min'] !== '') { $w[] = 'm.focal_length >= ?'; $params[] = (int) $_GET['focal_length_min']; }
        if (isset($_GET['focal_length_max']) && $_GET['focal_length_max'] !== '') { $w[] = 'm.focal_length <= ?'; $params[] = (int) $_GET['focal_length_max']; }
        // Date-taken range
        if (!empty($_GET['date_taken_from'])) { $ts = parseTs($_GET['date_taken_from']); if ($ts !== null) { $w[] = 'm.date_taken >= ?'; $params[] = $ts; } }
        if (!empty($_GET['date_taken_to']))   { $ts = parseTs($_GET['date_taken_to']);   if ($ts !== null) { $w[] = 'm.date_taken <= ?'; $params[] = $ts; } }
        // Whitelisted sort column + direction
        // Fixes SQL injection!
        $dir = strtolower((string) ($_GET['order'] ?? 'desc')) === 'asc' ? 'ASC' : 'DESC';
        $orderExpr = match ($_GET['sort'] ?? 'date_taken') {
            'dl_count' => 'i.dl_count', 'like_count' => 'i.like_count', 'upload_date' => 'i.upload_date',
            'file_size' => 'i.file_size', 'event_date' => 'alb.event_date',
            'tag_value' => ($dir === 'ASC' ? 'MIN(t.tag_value)' : 'MAX(t.tag_value)'),
            default => 'm.date_taken',
        };
        $isoSel = ensureMetadataIsoColumn($pdo) ? ', m.iso' : '';
        $sql = "SELECT i.*, alb.title AS album_title, alb.location, alb.event_date, cat.category_id, cat.name AS category_name, col.collection_id, col.name AS collection_name, m.meta_id, m.camera, m.lens, m.exposure, m.aperture, m.focal_length, m.shutter_speed, m.date_taken$isoSel FROM IMAGE i JOIN ALBUM alb ON alb.album_id = i.album_id JOIN CATEGORY cat ON cat.category_id = alb.category_id JOIN COLLECTION col ON col.collection_id = cat.collection_id LEFT JOIN METADATA m ON m.image_id = i.image_id LEFT JOIN Image_Tag it ON it.image_id = i.image_id LEFT JOIN TAG t ON t.tag_id = it.tag_id LEFT JOIN Album_Tag atg ON atg.album_id = alb.album_id LEFT JOIN TAG at_t ON at_t.tag_id = atg.tag_id";
        if ($w) $sql .= ' WHERE ' . implode(' AND ', $w);
        $sql .= " GROUP BY i.image_id ORDER BY $orderExpr $dir";
        $st = $pdo->prepare($sql); $st->execute($params);
        $res = attachImageTags($pdo, $st->fetchAll());
        jsonResponse(['count' => count($res), 'results' => $res]);
    }

    // GET /api/image?id= — single image detail view
    if ($uri === '/api/image' && $method === 'GET') {
        $id = trim((string) ($_GET['id'] ?? ''));
        if ($id === '') jsonResponse(['error' => 'id required'], 400);
        $isoSel = ensureMetadataIsoColumn($pdo) ? ', m.iso' : '';
        $st = $pdo->prepare("SELECT i.*, u.username AS uploaded_by, alb.title AS album_title, alb.location, alb.event_date, cat.category_id, cat.name AS category_name, col.collection_id, col.name AS collection_name, m.meta_id, m.camera, m.lens, m.exposure, m.aperture, m.focal_length, m.shutter_speed, m.date_taken$isoSel FROM IMAGE i JOIN ALBUM alb ON alb.album_id = i.album_id JOIN CATEGORY cat ON cat.category_id = alb.category_id JOIN COLLECTION col ON col.collection_id = cat.collection_id LEFT JOIN METADATA m ON m.image_id = i.image_id LEFT JOIN `USER` u ON u.user_id = i.user_id WHERE i.image_id = ?");
        $st->execute([$id]);
        $r = $st->fetch();
        if (!$r) jsonResponse(['error' => 'Image not found'], 404);
        jsonResponse(['image' => attachImageTags($pdo, [$r])[0]]);
    }

    // POST /api/upload — admin uploads photos (saves files, thumbs, IMAGE + METADATA rows)
    if ($uri === '/api/upload' && $method === 'POST') {
        $admin = requireAdmin();
        $field = $_FILES['photos'] ?? $_FILES['file'] ?? null;
        if (empty($field)) jsonResponse(['error' => 'No files received'], 400);
        // Normalize single/multiple uploads into one list
        $files = [];
        if (is_array($field['name'])) {
            for ($i = 0; $i < count($field['name']); $i++) {
                $files[] = ['name' => $field['name'][$i], 'tmp_name' => $field['tmp_name'][$i], 'error' => $field['error'][$i], 'size' => $field['size'][$i]];
            }
        } else { $files[] = $field; }
        $albumId = trim((string) ($_POST['album_id'] ?? ''));
        $hasIsoCol = ensureMetadataIsoColumn($pdo);
        $urls = []; $created = []; $uploaded = []; $saved = []; // $saved tracks files for cleanup
        $pdo->beginTransaction();
        try {
            $insImg = $pdo->prepare('INSERT INTO IMAGE (image_id, file_name, file_path, file_type, file_size, upload_date, like_count, dl_count, album_id, user_id) VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, ?)');
            $linkT  = $pdo->prepare('INSERT IGNORE INTO Image_Tag (image_id, tag_id) VALUES (?, ?)');
            foreach ($files as $f) {
                if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) throw new RuntimeException('Upload error');
                // Clean up filename and prefix with timestamp to avoid it being ugly
                $safe = preg_replace('/[^a-zA-Z0-9._-]/', '_', basename((string) $f['name']));
                $fn   = round(microtime(true) * 1000) . '-' . $safe;
                $dest = UPLOADS_DIR . DIRECTORY_SEPARATOR . $fn;
                $thmb = THUMBS_DIR  . DIRECTORY_SEPARATOR . $fn;
                if (!move_uploaded_file($f['tmp_name'], $dest)) throw new RuntimeException('Failed to move file');
                $saved[] = $dest;
                makeThumb($dest, $thmb, 300);
                if (is_file($thmb)) $saved[] = $thmb;
                $url = UPLOADS_URL . '/' . $fn;
                $urls[] = $url;
                $sz = max(1, (int) filesize($dest));
                $mime = mime_content_type($dest) ?: 'image/jpeg';
                $meta = extractExif($dest, $_POST);
                $dims = getLocalImageDimensions($url);
                $uploaded[] = ['file_name' => $safe, 'file_path' => $url, 'file_type' => $mime, 'file_size' => $sz, 'width' => $dims['width'], 'height' => $dims['height'], 'orientation' => $dims['orientation'], 'metadata' => $meta];
                // Only create DB rows if an album was given
                if ($albumId !== '') {
                    $imgId = genId('img'); $now = time();
                    $insImg->execute([$imgId, $safe, $url, $mime, $sz, $now, $albumId, $admin['user_id']]);
                    $metaId = upsertImageMetadata($pdo, $imgId, $meta, $hasIsoCol);
                    foreach (extractIptcKeywords($dest) as $kw) {
                        $linkT->execute([$imgId, getOrCreateTag($pdo, 'keyword', $kw)]);
                    }
                    $created[] = ['image_id' => $imgId, 'meta_id' => $metaId, 'file_path' => $url, 'metadata' => $meta];
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            // Roll back DB and delete any files already written
            $pdo->rollBack();
            foreach ($saved as $p) @unlink($p);
            jsonResponse(['error' => $e->getMessage()], 400);
        }
        jsonResponse(['ok' => true, 'urls' => $urls, 'images' => $created, 'uploaded' => $uploaded], 201);
    }

    // POST /api/albums — admin creates an album (including tags if wanted)
    if ($uri === '/api/albums' && $method === 'POST') {
        requireAdmin();
        $b = getJsonBody();
        $title = trim((string) ($b['title'] ?? $b['name'] ?? ''));
        $catId = trim((string) ($b['category_id'] ?? $b['category'] ?? ''));
        if ($title === '' || $catId === '') jsonResponse(['error' => 'title and category_id required'], 400);
        $aid = trim((string) ($b['album_id'] ?? '')) ?: genId('album');
        $hasCoverCol = ensureAlbumCoverColumn($pdo);
        $coverRaw = trim((string) ($b['cover_url'] ?? $b['cover'] ?? ''));
        $coverVal = $coverRaw !== '' ? $coverRaw : null;
        $pdo->beginTransaction();
        try {
            if ($hasCoverCol) {
                $pdo->prepare('INSERT INTO ALBUM (album_id, title, location, event_date, category_id, cover_url) VALUES (?, ?, ?, ?, ?, ?)')->execute([$aid, $title, $b['location'] ?? null, parseTs($b['event_date'] ?? $b['date'] ?? null), $catId, $coverVal]);
            } else {
                $pdo->prepare('INSERT INTO ALBUM (album_id, title, location, event_date, category_id) VALUES (?, ?, ?, ?, ?)')->execute([$aid, $title, $b['location'] ?? null, parseTs($b['event_date'] ?? $b['date'] ?? null), $catId]);
            }
            $link = $pdo->prepare('INSERT IGNORE INTO Album_Tag (album_id, tag_id) VALUES (?, ?)');
            // Shortcut: sport -> "sport" tag
            if (!empty($b['sport'])) $link->execute([$aid, getOrCreateTag($pdo, 'sport', (string) $b['sport'])]);
            // Tags as "name:value" strings (or plain label)
            if (!empty($b['tags']) && is_array($b['tags'])) {
                foreach ($b['tags'] as $t) {
                    if (is_string($t) && trim($t) !== '') {
                        [$tn, $tv] = str_contains($t, ':') ? array_map('trim', explode(':', $t, 2)) : ['label', trim($t)];
                        $link->execute([$aid, getOrCreateTag($pdo, $tn, $tv)]);
                    }
                }
            }
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        jsonResponse(['ok' => true, 'album_id' => $aid], 201);
    }

    // PUT/POST /api/edit — admin edits whitelisted fields on album/image/metadata/tag
    if ($uri === '/api/edit' && ($method === 'PUT' || $method === 'POST')) {
        requireAdmin();
        $b = getJsonBody();
        $ent = strtolower(trim((string) ($b['entity'] ?? '')));
        $id  = trim((string) ($b['id'] ?? ''));
        $flds = is_array($b['fields'] ?? null) ? $b['fields'] : [];
        $hasCoverCol = ($ent === 'album') ? ensureAlbumCoverColumn($pdo) : false;
        $hasIsoCol   = ($ent === 'metadata') ? ensureMetadataIsoColumn($pdo) : false;
        // Accept "cover" as an alias for "cover_url" when editing an album
        if ($ent === 'album' && array_key_exists('cover', $flds) && !array_key_exists('cover_url', $flds)) {
            $flds['cover_url'] = $flds['cover'];
        }
        // entity => [table, primary key, editable columns]
        $albumCols = ['title', 'location', 'event_date', 'category_id'];
        if ($hasCoverCol) $albumCols[] = 'cover_url';
        $metaCols = ['camera', 'lens', 'exposure', 'aperture', 'focal_length', 'shutter_speed', 'date_taken'];
        if ($hasIsoCol) $metaCols[] = 'iso';
        $map = [
            'album'    => ['ALBUM', 'album_id', $albumCols],
            'image'    => ['IMAGE', 'image_id', ['file_name', 'file_path', 'file_type', 'file_size', 'album_id']],
            'metadata' => ['METADATA', 'image_id', $metaCols],
            'tag'      => ['TAG', 'tag_id', ['tag_name', 'tag_value']],
        ];
        if (!isset($map[$ent]) || $id === '' || !$flds) jsonResponse(['error' => 'Invalid edit payload'], 400);
        if ($ent === 'album' && array_key_exists('cover_url', $flds) && !$hasCoverCol) {
            jsonResponse(['error' => 'Album cover_url column is missing in database'], 500);
        }
        [$tbl, $pk, $allowed] = $map[$ent];
        // Build SET clause from allowed fields only
        $sets = []; $params = [];
        foreach ($flds as $k => $v) {
            if (!in_array($k, $allowed, true)) continue;
            if (in_array($k, ['event_date', 'date_taken'], true)) $v = parseTs($v);
            elseif (in_array($k, ['file_size', 'focal_length', 'iso'], true) && $v !== null && $v !== '') $v = (int) $v;
            elseif ($k === 'cover_url') {
                $v = is_string($v) ? trim($v) : '';
                $v = $v !== '' ? $v : null;
            }
            $sets[] = "$k = ?"; $params[] = $v;
        }
        if (!$sets && !($ent === 'album' && (array_key_exists('sport', $flds) || array_key_exists('tags', $flds)))) {
            jsonResponse(['error' => 'No editable fields'], 400);
        }
        $rowsAffected = 0;
        if ($sets) {
            $params[] = $id;
            $st = $pdo->prepare("UPDATE $tbl SET " . implode(', ', $sets) . " WHERE $pk = ?");
            $st->execute($params);
            $rowsAffected = $st->rowCount();
        }
        if ($ent === 'album' && (array_key_exists('sport', $flds) || array_key_exists('tags', $flds))) {
            $catVal = $flds['category_id'] ?? null;
            $sportVal = ($catVal !== null && $catVal !== 'sports') ? null : ($flds['sport'] ?? null);
            $tagsArr  = is_array($flds['tags'] ?? null) ? $flds['tags'] : null;
            syncAlbumUserTags($pdo, $id, $sportVal !== null ? (string) $sportVal : null, $tagsArr);
        }
        jsonResponse(['ok' => true, 'rows_affected' => $rowsAffected]);
    }

    // DELETE/POST /api/delete — admin deletes image/album/tag (bottom-up FK safe + file cleanup)
    if ($uri === '/api/delete' && ($method === 'DELETE' || $method === 'POST')) {
        requireAdmin();
        $b   = getJsonBody();
        $ent = strtolower(trim((string) ($b['entity'] ?? $_POST['entity'] ?? $_GET['entity'] ?? '')));
        $id  = trim((string) ($b['id'] ?? $_POST['id'] ?? $_GET['id'] ?? ''));
        if ($ent === '' || $id === '') jsonResponse(['error' => 'entity and id required'], 400);
        $hasCoverCol = ($ent === 'album' || $ent === 'image') ? ensureAlbumCoverColumn($pdo) : false;
        $hasComments = ($ent === 'album' || $ent === 'image' || $ent === 'comment') ? ensureCommentsTable($pdo) : false;
        $files = []; // collect file paths to remove from disk after commit

        // Pre-fetch related IDs / file paths before starting write transaction (avoids unclosed SELECT cursors with native prepares)
        $imgIds = [];
        if ($ent === 'image') {
            $s = $pdo->prepare('SELECT file_path FROM IMAGE WHERE image_id = ?');
            $s->execute([$id]);
            $files = $s->fetchAll(PDO::FETCH_COLUMN);
        } elseif ($ent === 'album') {
            $s = $pdo->prepare('SELECT image_id, file_path FROM IMAGE WHERE album_id = ?');
            $s->execute([$id]);
            foreach ($s->fetchAll() as $row) {
                $imgIds[] = (string) $row['image_id'];
                if (!empty($row['file_path'])) $files[] = (string) $row['file_path'];
            }
            if ($hasCoverCol) {
                $cs = $pdo->prepare('SELECT cover_url FROM ALBUM WHERE album_id = ?');
                $cs->execute([$id]);
                $cov = $cs->fetchColumn();
                $cs->closeCursor();
                if (is_string($cov) && $cov !== '') $files[] = $cov;
            }
        }

        $pdo->beginTransaction();
        try {
            if ($ent === 'image') {
                if ($hasComments) $pdo->prepare('DELETE FROM IMAGE_COMMENT WHERE image_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM Image_Tag WHERE image_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM METADATA WHERE image_id = ?')->execute([$id]);
                if ($hasCoverCol && $files) {
                    $clr = $pdo->prepare('UPDATE ALBUM SET cover_url = NULL WHERE cover_url = ?');
                    foreach ($files as $fp) $clr->execute([$fp]);
                }
                $del = $pdo->prepare('DELETE FROM IMAGE WHERE image_id = ?');
            } elseif ($ent === 'album') {
                if ($imgIds) {
                    $ph = implode(',', array_fill(0, count($imgIds), '?'));
                    if ($hasComments) $pdo->prepare("DELETE FROM IMAGE_COMMENT WHERE image_id IN ($ph)")->execute($imgIds);
                    $pdo->prepare("DELETE FROM Image_Tag WHERE image_id IN ($ph)")->execute($imgIds);
                    $pdo->prepare("DELETE FROM METADATA WHERE image_id IN ($ph)")->execute($imgIds);
                    $pdo->prepare('DELETE FROM IMAGE WHERE album_id = ?')->execute([$id]);
                }
                $pdo->prepare('DELETE FROM Album_Tag WHERE album_id = ?')->execute([$id]);
                $del = $pdo->prepare('DELETE FROM ALBUM WHERE album_id = ?');
            } elseif ($ent === 'tag') {
                $pdo->prepare('DELETE FROM Album_Tag WHERE tag_id = ?')->execute([$id]);
                $pdo->prepare('DELETE FROM Image_Tag WHERE tag_id = ?')->execute([$id]);
                $del = $pdo->prepare('DELETE FROM TAG WHERE tag_id = ?');
            } elseif ($ent === 'comment' && $hasComments) {
                $del = $pdo->prepare('DELETE FROM IMAGE_COMMENT WHERE comment_id = ?');
            } else {
                if ($pdo->inTransaction()) $pdo->rollBack();
                jsonResponse(['error' => 'Unsupported entity'], 400);
            }
            $del->execute([$id]);
            $cnt = $del->rowCount();
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }

        // Remove orphaned files and thumbnails from disk (skip any path still referenced)
        $unlinked = [];
        $chkImgRef = $pdo->prepare('SELECT COUNT(*) FROM IMAGE WHERE file_path = ?');
        $chkCovRef = $hasCoverCol ? $pdo->prepare('SELECT COUNT(*) FROM ALBUM WHERE cover_url = ?') : null;
        foreach (array_unique($files) as $fp) {
            $fpStr = (string) $fp;
            $chkImgRef->execute([$fpStr]);
            $imgRefCnt = (int) $chkImgRef->fetchColumn();
            $chkImgRef->closeCursor();
            if ($imgRefCnt > 0) continue;
            if ($chkCovRef) {
                $chkCovRef->execute([$fpStr]);
                $covRefCnt = (int) $chkCovRef->fetchColumn();
                $chkCovRef->closeCursor();
                if ($covRefCnt > 0) continue;
            }
            $unlinked[] = $fpStr;
            if (str_starts_with($fpStr, '/uploads/')) {
                $bn = basename(substr($fpStr, 9));
                @unlink(UPLOADS_DIR . DIRECTORY_SEPARATOR . $bn);
                @unlink(THUMBS_DIR  . DIRECTORY_SEPARATOR . $bn);
            }
        }
        // Keep hero_carousel references clean for actually removed files
        if ($unlinked && ($ent === 'image' || $ent === 'album')) {
            try {
                $heroCfg = loadHeroCarouselCfg($pdo);
                $removedSet = array_flip($unlinked);
                $newExcluded = array_values(array_filter($heroCfg['excluded_covers'], static fn($u) => !isset($removedSet[$u])));
                $newManual   = array_values(array_filter($heroCfg['manual_items'],    static fn($m) => !isset($removedSet[$m['url']])));
                if ($newExcluded !== $heroCfg['excluded_covers'] || $newManual !== $heroCfg['manual_items']) {
                    saveHeroCarouselCfg($pdo, ['enabled' => $heroCfg['enabled'], 'excluded_covers' => $newExcluded, 'manual_items' => $newManual]);
                }
            } catch (Throwable $e) {}
        }
        jsonResponse(['ok' => true, 'rows_deleted' => $cnt]);
    }

    // GET /api/tags — list all tags
    if ($uri === '/api/tags' && $method === 'GET') {
        jsonResponse(['tags' => $pdo->query('SELECT * FROM TAG ORDER BY tag_name, tag_value')->fetchAll()]);
    }

    // POST /api/tags — logged-in user tags an image and/or album
    if ($uri === '/api/tags' && $method === 'POST') {
        requireLogin();
        $b = getJsonBody();
        $tn = trim((string) ($b['tag_name'] ?? ''));
        $tv = trim((string) ($b['tag_value'] ?? ''));
        $iid = trim((string) ($b['image_id'] ?? ''));
        $aid = trim((string) ($b['album_id'] ?? ''));
        if ($tn === '' || $tv === '' || ($iid === '' && $aid === '')) jsonResponse(['error' => 'Missing tag fields'], 400);
        $pdo->beginTransaction();
        try {
            $tid = getOrCreateTag($pdo, $tn, $tv);
            if ($iid !== '') $pdo->prepare('INSERT IGNORE INTO Image_Tag (image_id, tag_id) VALUES (?, ?)')->execute([$iid, $tid]);
            if ($aid !== '') $pdo->prepare('INSERT IGNORE INTO Album_Tag (album_id, tag_id) VALUES (?, ?)')->execute([$aid, $tid]);
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); throw $e; }
        jsonResponse(['ok' => true, 'tag_id' => $tid], 201);
    }

    // POST /api/interact — update an image's like (like/unlike) or download counter
    if ($uri === '/api/interact' && $method === 'POST') {
        $b = getJsonBody();
        $id = trim((string) ($b['image_id'] ?? ''));
        $act = strtolower(trim((string) ($b['action'] ?? '')));
        if ($id === '' || !in_array($act, ['like', 'unlike', 'download'], true)) jsonResponse(['error' => 'Invalid action'], 400);
        $expr = match ($act) {
            'like'     => 'like_count = like_count + 1',
            'unlike'   => 'like_count = GREATEST(0, like_count - 1)',
            'download' => 'dl_count = dl_count + 1',
        };
        $st = $pdo->prepare("UPDATE IMAGE SET $expr WHERE image_id = ?");
        $st->execute([$id]);
        if ($st->rowCount() === 0) {
            // Confirm image actually exists (unlike on 0 likes may affect 0 rows)
            $chk = $pdo->prepare('SELECT image_id FROM IMAGE WHERE image_id = ?');
            $chk->execute([$id]);
            if (!$chk->fetchColumn()) jsonResponse(['error' => 'Image not found'], 404);
        }
        $r = $pdo->prepare('SELECT image_id, like_count, dl_count FROM IMAGE WHERE image_id = ?');
        $r->execute([$id]);
        jsonResponse(['ok' => true] + $r->fetch());
    }

    // GET /api/comments?image_id= — list comments for an image
    if ($uri === '/api/comments' && $method === 'GET') {
        if (!ENABLE_COMMENTS) jsonResponse(['comments' => [], 'comments_enabled' => false]);
        $iid = trim((string) ($_GET['image_id'] ?? ''));
        if ($iid === '') jsonResponse(['error' => 'image_id required'], 400);
        if (!ensureCommentsTable($pdo)) jsonResponse(['comments' => []]);
        $st = $pdo->prepare('SELECT comment_id, image_id, author_name, body, created_at FROM IMAGE_COMMENT WHERE image_id = ? ORDER BY created_at DESC');
        $st->execute([$iid]);
        jsonResponse(['comments' => $st->fetchAll(), 'comments_enabled' => true]);
    }

    // POST /api/comments — add a comment to an image
    if ($uri === '/api/comments' && $method === 'POST') {
        if (!ENABLE_COMMENTS) jsonResponse(['error' => 'Comments are disabled'], 403);
        if (!ensureCommentsTable($pdo)) jsonResponse(['error' => 'Comments table unavailable'], 500);
        $b = getJsonBody();
        $iid  = trim((string) ($b['image_id'] ?? ''));
        $body = trim((string) ($b['body'] ?? ''));
        $u    = currentUser();
        $author = trim((string) ($b['author_name'] ?? ''));
        if ($author === '') $author = ($u && !empty($u['username'])) ? (string) $u['username'] : 'Guest';
        if ($iid === '' || $body === '') jsonResponse(['error' => 'image_id and comment body required'], 400);
        if (mb_strlen($body) > 1000) jsonResponse(['error' => 'Comment must be 1000 characters or fewer'], 400);
        $author = mb_substr($author, 0, 60);
        $chk = $pdo->prepare('SELECT image_id FROM IMAGE WHERE image_id = ?');
        $chk->execute([$iid]);
        if (!$chk->fetchColumn()) jsonResponse(['error' => 'Image not found'], 404);
        $cid = genId('cmt');
        $now = time();
        $pdo->prepare('INSERT INTO IMAGE_COMMENT (comment_id, image_id, author_name, body, created_at) VALUES (?, ?, ?, ?, ?)')->execute([$cid, $iid, $author, $body, $now]);
        $cntSt = $pdo->prepare('SELECT COUNT(*) FROM IMAGE_COMMENT WHERE image_id = ?');
        $cntSt->execute([$iid]);
        jsonResponse([
            'ok' => true,
            'comment' => ['comment_id' => $cid, 'image_id' => $iid, 'author_name' => $author, 'body' => $body, 'created_at' => $now],
            'comment_count' => (int) $cntSt->fetchColumn(),
        ], 201);
    }

    // DELETE /api/comments — admin removes a comment
    if ($uri === '/api/comments' && $method === 'DELETE') {
        requireAdmin();
        if (!ENABLE_COMMENTS) jsonResponse(['error' => 'Comments are disabled'], 403);
        if (!ensureCommentsTable($pdo)) jsonResponse(['error' => 'Comments table unavailable'], 500);
        $b = getJsonBody();
        $cid = trim((string) ($b['id'] ?? $b['comment_id'] ?? $_GET['id'] ?? ''));
        if ($cid === '') jsonResponse(['error' => 'comment id required'], 400);
        $st = $pdo->prepare('DELETE FROM IMAGE_COMMENT WHERE comment_id = ?');
        $st->execute([$cid]);
        jsonResponse(['ok' => true, 'rows_deleted' => $st->rowCount()]);
    }

    // GET /api/download-album?id= — zip an album's images and add to download counts
    if ($uri === '/api/download-album' && $method === 'GET') {
        $aid = trim((string) ($_GET['id'] ?? ''));
        if ($aid === '') jsonResponse(['error' => 'id required'], 400);
        $alb = $pdo->prepare('SELECT album_id, title FROM ALBUM WHERE album_id = ?'); $alb->execute([$aid]); $a = $alb->fetch();
        if (!$a) jsonResponse(['error' => 'Album not found'], 404);
        $imgs = $pdo->prepare('SELECT file_name, file_path FROM IMAGE WHERE album_id = ?'); $imgs->execute([$aid]); $photos = $imgs->fetchAll();
        if (!$photos) jsonResponse(['error' => 'Empty album'], 404);
        $pdo->prepare('UPDATE IMAGE SET dl_count = dl_count + 1 WHERE album_id = ?')->execute([$aid]);
        // Build temp zip of the album's local files
        $zipPath = tempnam(sys_get_temp_dir(), 'alb_');
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $added = 0;
        foreach ($photos as $p) {
            if (str_starts_with($p['file_path'], '/uploads/')) {
                $f = safeFile(UPLOADS_DIR, substr($p['file_path'], 9));
                if ($f) { $zip->addFile($f, $p['file_name']); $added++; }
            }
        }
        $zip->close();
        // No real files on disk, just report the counter bump
        if ($added === 0) { @unlink($zipPath); jsonResponse(['ok' => true, 'dl_incremented' => true, 'files_in_zip' => 0]); }
        // Stream zip to client, then clean up
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . preg_replace('/[^a-zA-Z0-9_-]/', '_', $a['title']) . '.zip"');
        header('Content-Length: ' . filesize($zipPath));
        readfile($zipPath);
        @unlink($zipPath);
        exit;
    }

    // GET /api/stats — aggregate stats (overall, per album, per category)
    if ($uri === '/api/stats' && $method === 'GET') {
        // Overall; COUNT, SUM, AVG, MAX, MIN across all images
        $overall = $pdo->query('SELECT COUNT(i.image_id) AS total_images, COALESCE(SUM(i.file_size),0) AS total_file_size, ROUND(AVG(i.file_size),2) AS avg_file_size, COALESCE(SUM(i.dl_count),0) AS total_downloads, ROUND(AVG(i.like_count),2) AS avg_likes, MAX(i.like_count) AS max_likes, MIN(i.like_count) AS min_likes, MAX(i.dl_count) AS max_downloads, MIN(m.date_taken) AS earliest_date_taken, MAX(m.date_taken) AS latest_date_taken FROM IMAGE i LEFT JOIN METADATA m ON m.image_id = i.image_id')->fetch();
        // Grouped by album
        $byAlbum = $pdo->query('SELECT a.album_id, a.title, COUNT(i.image_id) AS image_count, COALESCE(SUM(i.file_size),0) AS total_file_size, ROUND(AVG(i.file_size),2) AS avg_file_size, COALESCE(SUM(i.dl_count),0) AS total_downloads, ROUND(AVG(i.like_count),2) AS avg_likes, MAX(i.like_count) AS max_likes, MIN(i.like_count) AS min_likes, MIN(m.date_taken) AS earliest_date_taken, MAX(m.date_taken) AS latest_date_taken FROM ALBUM a LEFT JOIN IMAGE i ON i.album_id = a.album_id LEFT JOIN METADATA m ON m.image_id = i.image_id GROUP BY a.album_id')->fetchAll();
        // Grouped by category
        $byCategory = $pdo->query('SELECT c.category_id, c.name AS category_name, COUNT(i.image_id) AS image_count, COALESCE(SUM(i.file_size),0) AS total_file_size, ROUND(AVG(i.file_size),2) AS avg_file_size, COALESCE(SUM(i.dl_count),0) AS total_downloads, ROUND(AVG(i.like_count),2) AS avg_likes, MAX(i.like_count) AS max_likes, MIN(i.like_count) AS min_likes FROM CATEGORY c LEFT JOIN ALBUM a ON a.category_id = c.category_id LEFT JOIN IMAGE i ON i.album_id = a.album_id GROUP BY c.category_id')->fetchAll();
        jsonResponse(['overall' => $overall, 'by_album' => $byAlbum, 'by_category' => $byCategory]);
    }

    // GET /api/export — dump image records as CSV or JSON (optional filter)
    if ($uri === '/api/export' && $method === 'GET') {
        $fmt = strtolower((string) ($_GET['format'] ?? 'json'));
        $isoSel = ensureMetadataIsoColumn($pdo) ? ', m.iso' : '';
        $sql = "SELECT col.collection_id, col.name AS collection_name, cat.category_id, cat.name AS category_name, alb.album_id, alb.title AS album_title, alb.location, alb.event_date, i.image_id, i.file_name, i.file_path, i.file_type, i.file_size, i.upload_date, i.like_count, i.dl_count, m.meta_id, m.camera, m.lens, m.exposure, m.aperture, m.focal_length, m.shutter_speed, m.iso_placeholder, m.date_taken, GROUP_CONCAT(DISTINCT CONCAT(t.tag_name, \":\", t.tag_value) SEPARATOR \"; \") AS tags FROM IMAGE i JOIN ALBUM alb ON alb.album_id = i.album_id JOIN CATEGORY cat ON cat.category_id = alb.category_id JOIN COLLECTION col ON col.collection_id = cat.collection_id LEFT JOIN METADATA m ON m.image_id = i.image_id LEFT JOIN Image_Tag it ON it.image_id = i.image_id LEFT JOIN TAG t ON t.tag_id = it.tag_id";
        $sql = str_replace(', m.iso_placeholder', $isoSel, $sql);
        $params = [];
        if (!empty($_GET['album_id'])) { $sql .= ' WHERE alb.album_id = ?'; $params[] = $_GET['album_id']; }
        $sql .= ' GROUP BY i.image_id';
        $st = $pdo->prepare($sql); $st->execute($params);
        $rows = $st->fetchAll();
        // CSV output
        if ($fmt === 'csv') {
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="n715_export.csv"');
            $out = fopen('php://output', 'w');
        if ($rows) {
            fputcsv($out, array_keys($rows[0]), ',', '"', '');
            foreach ($rows as $r) {
                fputcsv($out, $r, ',', '"', '');
            }
        }
            fclose($out); exit;
        }
        // JSON output (default)
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="n715_export.json"');
        echo json_encode(['records' => $rows], JSON_PRETTY_PRINT); exit;
    }

    // POST /api/import — admin bulk-imports records from CSV/JSON file or JSON body
    if ($uri === '/api/import' && $method === 'POST') {
        $admin = requireAdmin();
        $records = [];
        $fallbackAlbumId = trim((string) ($_POST['album_id'] ?? ''));
        // Read records from uploaded file (JSON or CSV)
        if (!empty($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $tmp = $_FILES['file']['tmp_name'];
            $ext = strtolower(pathinfo((string) $_FILES['file']['name'], PATHINFO_EXTENSION));
            if ($ext === 'json') {
                $d = json_decode((string) file_get_contents($tmp), true);
                if (is_array($d['records'] ?? null)) $records = $d['records'];
                elseif (is_array($d['urls'] ?? null)) $records = array_map(static fn($u) => ['file_path' => (string) $u], $d['urls']);
                elseif (is_array($d)) $records = $d;
            } elseif ($ext === 'csv' && ($fp = fopen($tmp, 'r')) !== false) {
                $hdr = fgetcsv($fp, 0, ',', '"', '');
                if (is_array($hdr) && isset($hdr[0])) {
                    // Strip UTF-8 BOM if exported from Excel
                    $hdr[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $hdr[0]);
                    $hdr = array_map('trim', $hdr);
                    while (($row = fgetcsv($fp, 0, ',', '"', '')) !== false) {
                        if ($row === [null] || count(array_filter($row, static fn($v) => trim((string) $v) !== '')) === 0) continue;
                        if (count($row) === count($hdr)) $records[] = array_combine($hdr, $row);
                    }
                }
                fclose($fp);
            }
        } else {
            // or read records from a raw JSON body
            $b = getJsonBody();
            $fallbackAlbumId = $fallbackAlbumId ?: trim((string) ($b['album_id'] ?? ''));
            $records = is_array($b['records'] ?? null) ? $b['records'] : $b;
        }
        if (!$records || !is_array($records)) jsonResponse(['error' => 'No import records'], 400);
        $hasIsoCol = ensureMetadataIsoColumn($pdo);
        $cnt = 0; $now = time();
        // import
        $pdo->beginTransaction();
        try {
            // Upserts so re-importing the same IDs updates without clobbering existing album titles
            $upAlb = $pdo->prepare('INSERT INTO ALBUM (album_id, title, location, event_date, category_id) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE title = IF(?, VALUES(title), title), location = COALESCE(VALUES(location), location)');
            $upImg = $pdo->prepare('INSERT INTO IMAGE (image_id, file_name, file_path, file_type, file_size, upload_date, like_count, dl_count, album_id, user_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE file_name = VALUES(file_name), file_path = VALUES(file_path)');
            $linkT = $pdo->prepare('INSERT IGNORE INTO Image_Tag (image_id, tag_id) VALUES (?, ?)');
            foreach ($records as $rec) {
                if (is_string($rec)) $rec = ['file_path' => $rec];
                if (!is_array($rec)) continue;
                // Required fields (allow album_id fallback and derive file_name from file_path if omitted)
                $aid = trim((string) ($rec['album_id'] ?? $fallbackAlbumId));
                $fp  = trim((string) ($rec['file_path'] ?? $rec['url'] ?? ''));
                $fn  = trim((string) ($rec['file_name'] ?? ''));
                if ($fn === '' && $fp !== '') {
                    $fn = basename((string) (parse_url($fp, PHP_URL_PATH) ?: $fp)) ?: 'photo.jpg';
                }
                if ($aid === '' || $fn === '' || $fp === '') throw new RuntimeException('Missing album_id, file_name, or file_path');
                $iid = trim((string) ($rec['image_id'] ?? '')) ?: genId('img');
                $mid = trim((string) ($rec['meta_id'] ?? ''))  ?: genId('meta');
                // Automatically extract EXIF from local /uploads/ files when fields are not overridden
                $localFile = str_starts_with($fp, '/uploads/') ? safeFile(UPLOADS_DIR, substr($fp, 9)) : null;
                $exifOverrides = array_filter([
                    'camera'        => $rec['camera'] ?? null,
                    'lens'          => $rec['lens'] ?? null,
                    'exposure'      => $rec['exposure'] ?? null,
                    'aperture'      => $rec['aperture'] ?? null,
                    'focal_length'  => $rec['focal_length'] ?? null,
                    'shutter_speed' => $rec['shutter_speed'] ?? null,
                    'iso'           => $rec['iso'] ?? null,
                    'date_taken'    => $rec['date_taken'] ?? null,
                ], static fn($v) => $v !== null && $v !== '');
                $meta = $localFile ? extractExif($localFile, $exifOverrides) : [
                    'camera'        => $exifOverrides['camera'] ?? null,
                    'lens'          => $exifOverrides['lens'] ?? null,
                    'exposure'      => $exifOverrides['exposure'] ?? null,
                    'aperture'      => $exifOverrides['aperture'] ?? null,
                    'focal_length'  => isset($exifOverrides['focal_length']) ? (int) $exifOverrides['focal_length'] : null,
                    'shutter_speed' => $exifOverrides['shutter_speed'] ?? null,
                    'iso'           => isset($exifOverrides['iso']) ? (int) $exifOverrides['iso'] : null,
                    'date_taken'    => isset($exifOverrides['date_taken']) ? parseTs($exifOverrides['date_taken']) : null,
                ];
                $sz   = ($rec['file_size'] ?? '') !== '' ? max(1, (int) $rec['file_size']) : ($localFile ? max(1, (int) filesize($localFile)) : 100000);
                $mime = !empty($rec['file_type']) ? (string) $rec['file_type'] : ($localFile ? (mime_content_type($localFile) ?: 'image/jpeg') : 'image/jpeg');
                $explicitTitle = trim((string) ($rec['album_title'] ?? ''));
                $explicitLoc   = isset($rec['location']) && trim((string) $rec['location']) !== '' ? trim((string) $rec['location']) : null;
                $upDate        = parseTs($rec['upload_date'] ?? $now) ?? $now;
                // Upsert album, image, then metadata
                $upAlb->execute([$aid, $explicitTitle !== '' ? $explicitTitle : 'Imported Album', $explicitLoc, parseTs($rec['event_date'] ?? null), !empty($rec['category_id']) ? (string) $rec['category_id'] : 'events', $explicitTitle !== '' ? 1 : 0]);
                $upImg->execute([$iid, $fn, $fp, $mime, $sz, $upDate, (int) ($rec['like_count'] ?? 0), (int) ($rec['dl_count'] ?? 0), $aid, $admin['user_id']]);
                upsertImageMetadata($pdo, $iid, $meta, $hasIsoCol, $mid);
                if ($localFile) {
                    foreach (extractIptcKeywords($localFile) as $kw) {
                        $linkT->execute([$iid, getOrCreateTag($pdo, 'keyword', $kw)]);
                    }
                }
                // Tags arrive as "name:value; name:value"
                if (!empty($rec['tags'])) {
                    foreach (array_filter(array_map('trim', explode(';', (string) $rec['tags']))) as $pair) {
                        [$tn, $tv] = str_contains($pair, ':') ? array_map('trim', explode(':', $pair, 2)) : ['label', $pair];
                        if ($tn !== '' && $tv !== '') $linkT->execute([$iid, getOrCreateTag($pdo, $tn, $tv)]);
                    }
                }
                $cnt++;
            }
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); jsonResponse(['error' => $e->getMessage()], 400); }
        jsonResponse(['ok' => true, 'imported_count' => $cnt], 201);
    }

    // POST /api/backfill-exif — admin extracts EXIF/IPTC for existing local images (supports force overwrite across all albums)
    if ($uri === '/api/backfill-exif' && $method === 'POST') {
        requireAdmin();
        if (!function_exists('exif_read_data')) {
            jsonResponse(['error' => 'PHP exif extension is not enabled on this server'], 500);
        }
        $b = getJsonBody();
        $force   = !empty($b['force']);
        $albumId = trim((string) ($b['album_id'] ?? ''));
        $hasIsoCol = ensureMetadataIsoColumn($pdo);
        if ($albumId !== '') {
            $st = $pdo->prepare('SELECT image_id, file_path FROM IMAGE WHERE album_id = ?');
            $st->execute([$albumId]);
            $rows = $st->fetchAll();
        } else {
            $rows = $pdo->query('SELECT image_id, file_path FROM IMAGE')->fetchAll();
        }
        $processed = 0; $updated = 0; $missing = 0;
        $pdo->beginTransaction();
        try {
            $linkT = $pdo->prepare('INSERT IGNORE INTO Image_Tag (image_id, tag_id) VALUES (?, ?)');
            foreach ($rows as $row) {
                $fp = (string) ($row['file_path'] ?? '');
                if (!str_starts_with($fp, '/uploads/')) continue;
                $localFile = safeFile(UPLOADS_DIR, substr($fp, 9));
                if (!$localFile) { $missing++; continue; }
                $processed++;
                $meta = extractExif($localFile);
                $hasAnyExif = $meta['camera'] || $meta['lens'] || $meta['aperture'] || $meta['focal_length'] || $meta['shutter_speed'] || $meta['iso'] || $meta['date_taken'];
                if ($force || $hasAnyExif) {
                    upsertImageMetadata($pdo, (string) $row['image_id'], $meta, $hasIsoCol, null, $force);
                    $updated++;
                }
                foreach (extractIptcKeywords($localFile) as $kw) {
                    $linkT->execute([(string) $row['image_id'], getOrCreateTag($pdo, 'keyword', $kw)]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        jsonResponse([
            'ok' => true,
            'force' => $force,
            'total_images' => count($rows),
            'processed_local' => $processed,
            'updated_with_exif' => $updated,
            'missing_files' => $missing,
        ]);
    }

    // No route matched
    jsonResponse(['error' => 'Not found'], 404);
} catch (PDOException $e) {
    // DB errors: 23000 = constraint violation -> 409, otherwise 500
    jsonResponse(['error' => $e->getCode() === '23000' ? 'Constraint violation' : 'Database error', 'details' => $e->getMessage()], $e->getCode() === '23000' ? 409 : 500);
} catch (Throwable $e) {
    // Catch-all for other errors
    jsonResponse(['error' => 'Server error', 'details' => $e->getMessage()], 500);
}
