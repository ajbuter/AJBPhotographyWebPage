// =============================================================================
// AJB Photographs — Front-End Application Logic
// =============================================================================
//
// @author   Aiden Buter
// @contact  aiden.buter@gmail.com
// @repo     https://github.com/ajbuter/AJBPhotographyWebPage
//
// OVERVIEW
// This script drives the entire single-page application:
//   - Data management    (db object, loadDb, saveDb via REST API)
//   - Page routing       (showHome, showCategory, showAlbum)
//   - Content rendering  (renderCategoryPage, renderAlbumsGrid, renderAlbumPage)
//   - Lightbox viewer    (openLightbox, closeLightbox, lightboxNav)
//   - Admin panel        (openAdmin, createAlbum, addPhotosToAlbum)
//   - Image uploads      (handleCoverUpload, handlePhotosUpload → /api/upload)
//   - URL hash routing   (handleHash — for shareable album links)
//   - Toast notifications (showToast)
//   - Live stats         (updateStats, updateCounts)
//
// =============================================================================

// -----------------------------------------------------------------------------
// STATE — In-memory data store
// -----------------------------------------------------------------------------

/**
 * Main database object. Loaded from the server on page init via loadDb().
 * Structure: { albums: Album[] }
 *
 * Album shape:
 * {
 *   id:        string,   // "album_<timestamp>"
 *   name:      string,   // Display name
 *   category:  string,   // "sports" | "automotive" | "portraits" | "environmental"
 *   sport:     string?,  // Set when category === "sports"
 *   date:      string?,  // ISO date string "YYYY-MM-DD"
 *   tags:      string[], // Array of tag strings
 *   cover:     string?,  // URL path to cover image, e.g. "/uploads/123-cover.jpg"
 *   photos:    Photo[],  // Array of photo objects
 *   createdAt: string    // ISO timestamp
 * }
 *
 * Photo shape:
 * {
 *   id:  string,  // "p_<timestamp><random>"
 *   url: string   // URL path to image, e.g. "/uploads/123-photo.jpg"
 * }
 */
let db = { albums: [] };

/** The currently displayed category slug (e.g. "sports") */
let currentCategory = 'sports';

/** The ID of the album currently open in the album view page */
let currentAlbumId = null;

/** The currently active sport filter in the sports category ("All" or a sport name) */
let currentSportFilter = 'All';

/** The currently active tag filter in the category album view ("All" or a tag value) */
let currentTagFilter = 'All';

/** Current sort mode for the album photo grid (default: timestamp taken) */
let currentAlbumSort = 'date_taken_asc';

/** Home background carousel timer & active slide index */
let heroCarouselTimer = null;
let heroCarouselIndex = 0;

/** Minimal monochrome SVG icons used in place of emojis */
const CAMERA_ICON_SVG  = '<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>';
const COMMENT_ICON_SVG = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';

/** Array of image URLs for the currently open album — used by the lightbox */
let lightboxImages = [];

/** Array of full photo objects (in sorted order) for the currently open album */
let lightboxPhotos = [];

/** Index of the currently displayed image within lightboxImages / lightboxPhotos */
let lightboxIndex = 0;

/** Base64 or URL of the pending cover image before album is saved */
let pendingCoverDataUrl = null;

/** Pending cover URL selected in the Edit Album tab before saving */
let pendingEditCoverUrl = null;

/** Whether the cover was modified in the Edit Album tab since loading */
let pendingEditCoverChanged = false;

/** Array of URLs for photos staged for upload but not yet committed to an album */
let pendingPhotoDataUrls = [];

/** Staged JSON/CSV import files selected in the Add Photos tab */
let pendingImportFiles = { json: null, csv: null };

/** Which photo input tab is active: "upload" | "url" | "json" | "csv" | "lightroom" */
let currentPhotoTab = 'upload';

/** Set to false (or set ENABLE_COMMENTS = false in server.php) to hide commenting for all users */
const ENABLE_COMMENTS = true;

/** Server-synced comment toggle state (updated by /api/db and /api/is-admin) */
let commentsEnabled = true;

/** Whether the current visitor is on the local network (set during init) */
let isAdmin = false;

/** Returns true when commenting is enabled in both client and server config. */
function isCommentsEnabled() {
  return ENABLE_COMMENTS && commentsEnabled;
}

// -----------------------------------------------------------------------------
// DATABASE — Server-synced persistence via REST API
// -----------------------------------------------------------------------------

/**
 * Persists the current in-memory db object to the server (POST /api/db).
 * Must be awaited to ensure saves complete before any subsequent UI updates.
 * Only succeeds for local network users — server returns 401 for external requests.
 */
async function saveDb() {
  const res  = await fetch('/api/db', {
    method:  'POST',
    // headers: { 'Content-Type': 'application/json' },
    headers: { 'Content-Type': 'text/plain' },
    body:    JSON.stringify(db)
  });
  const data = await res.json();
  console.log('[db] saveDb response:', data);
}

/**
 * Escapes HTML special characters for safe DOM injection.
 * @param {string} str - Raw string
 * @returns {string} Escaped string
 */
function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

/**
 * Returns the /thumbs/ URL for local /uploads/ files, leaving external URLs intact.
 * @param {string} url - Original image URL
 * @returns {string} Thumbnail URL
 */
function getThumbUrl(url) {
  if (!url) return '';
  return url.startsWith('/uploads/') ? '/thumbs/' + url.slice('/uploads/'.length) : url;
}

/** LocalStorage helpers for tracking liked photo IDs in this browser */
function getLikedPhotoSet() {
  try {
    return new Set(JSON.parse(localStorage.getItem('ajb_liked_images') || '[]'));
  } catch {
    return new Set();
  }
}
function saveLikedPhotoSet(set) {
  try {
    localStorage.setItem('ajb_liked_images', JSON.stringify(Array.from(set)));
  } catch { /* ignore storage quota errors */ }
}

/**
 * Loads the database from the server (GET /api/db) and assigns it to the
 * global db object. Called once on page initialization before rendering.
 */
async function loadDb() {
  const res = await fetch('/api/db');
  db = await res.json();
  if (typeof db.comments_enabled === 'boolean') commentsEnabled = db.comments_enabled;
  renderHeroCarousel();
  console.log('[db] Loaded:', db);
}

// -----------------------------------------------------------------------------
// NAVIGATION BAR
// -----------------------------------------------------------------------------

/**
 * Add "scrolled" class to nav when user scrolls past 20px.
 * This triggers the box-shadow transition defined in CSS.
 */
window.addEventListener('scroll', () => {
  document.getElementById('navbar').classList.toggle('scrolled', window.scrollY > 20);
});

/**
 * Toggle the mobile navigation overlay open/closed.
 * Uses the "open" class to slide the panel in from the right.
 */
function toggleMobile() {
  document.getElementById('mobileNav').classList.toggle('open');
}

// -----------------------------------------------------------------------------
// PAGE ROUTING — SPA Navigation
// -----------------------------------------------------------------------------

// Prevent browser from restoring scroll position on Back/Forward or page refresh
if ('scrollRestoration' in history) {
  history.scrollRestoration = 'manual';
}

/** Updates location.hash without adding duplicate entries during popstate/init. */
function setRouteHash(hash, push = true) {
  if (location.hash === hash) return;
  if (push) history.pushState(null, '', hash);
  else      history.replaceState(null, '', hash);
}

/** Instantly resets window scroll to the top of the page (ignores smooth-scroll CSS). */
function scrollPageToTop() {
  window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
}

/**
 * Show the home page (hero, categories, about, contact).
 * Hides all other pages, updates stats and category counts.
 */
function showHome(pushHistory = true) {
  currentAlbumId = null;
  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  document.getElementById('homePage').classList.add('active');
  if (pushHistory && location.hash && location.hash !== '#') setRouteHash('#', true);
  updateStats();
  updateCounts();
  scrollPageToTop();
}

/**
 * Show the category page for the given category slug.
 * Resets the sport filter and triggers a full re-render.
 *
 * @param {string} cat - Category slug: "sports" | "automotive" | "portraits" | "environmental"
 */
function showCategory(cat, sportFilter = 'All', pushHistory = true, tagFilter = 'All') {
  currentAlbumId     = null;
  currentCategory    = cat;
  currentSportFilter = sportFilter;
  currentTagFilter   = tagFilter;
  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  document.getElementById('categoryPage').classList.add('active');
  renderCategoryPage(pushHistory);
  scrollPageToTop();
}

/**
 * Show the album view page for the given album ID.
 * Preserves scroll position only when staying within the same already-open album;
 * scrolls to the top when opening an album, leaving one, or refreshing.
 *
 * @param {string} albumId - The album's unique ID (e.g. "album_1776106685061")
 */
function showAlbum(albumId, pushHistory = true) {
  const albumPage = document.getElementById('albumPage');
  const sameAlbum = albumPage?.classList.contains('active') && currentAlbumId === albumId;
  currentAlbumId  = albumId;
  if (!sameAlbum) currentAlbumSort = 'date_taken_asc';
  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  albumPage.classList.add('active');
  renderAlbumPage(pushHistory);
  if (!sameAlbum) scrollPageToTop();
}

// -----------------------------------------------------------------------------
// CATEGORY PAGE RENDERING
// -----------------------------------------------------------------------------

/**
 * Metadata for each category — used to populate the category page header
 * and the empty state icons within the albums grid.
 */
const catMeta = {
  sports:        { label: 'Sports Photography',        title: 'Action &amp; <em>Sports</em>' },
  automotive:    { label: 'Automotive Photography',    title: 'Cars &amp; <em>Automotive</em>' },
  portraits:     { label: 'Portrait Photography',      title: 'Portraits &amp; <em>People</em>' },
  environmental: { label: 'Environmental Photography', title: 'Nature &amp; <em>Environment</em>' },
  events:        { label: 'Events Photography',        title: 'Events &amp; <em>Gatherings</em>' },
};

/**
 * Full list of sport types used for the Sport filter in the Sports category.
 * "All" is a special value that disables filtering.
 */
const sportsList = ['All','Football','Soccer','Basketball','Baseball','Softball','Volleyball','Track & Field','Swimming','Tennis','Other'];

/** Collects unique album tags for the current category (excluding redundant sport names). */
function getCategoryTagOptions(cat) {
  const tagsByLower = new Map();
  for (const alb of db.albums || []) {
    if (alb.category !== cat) continue;
    for (const t of alb.tags || []) {
      const clean = String(t || '').trim();
      if (!clean) continue;
      if (cat === 'sports' && alb.sport && clean.toLowerCase() === String(alb.sport).toLowerCase()) continue;
      const key = clean.toLowerCase();
      if (!tagsByLower.has(key)) tagsByLower.set(key, clean);
    }
  }
  return Array.from(tagsByLower.values()).sort((a, b) => a.localeCompare(b, undefined, { sensitivity: 'base' }));
}

/** Updates visibility of the Clear Filters button on the category page. */
function syncClearFilterBtn() {
  const btn = document.getElementById('clearAlbumFiltersBtn');
  if (!btn) return;
  const active = (currentCategory === 'sports' && currentSportFilter !== 'All') || currentTagFilter !== 'All';
  btn.style.display = active ? '' : 'none';
}

/**
 * Renders the category page header and filter controls (Sport + Tags),
 * then calls renderAlbumsGrid() to populate the album cards below.
 */
function renderCategoryPage(pushHistory = true) {
  const meta = catMeta[currentCategory];
  document.getElementById('cat-breadcrumb').textContent = meta.label;
  document.getElementById('cat-label').textContent      = meta.label;
  document.getElementById('cat-title').innerHTML        = meta.title;

  const sportSel = document.getElementById('albumSportFilter');
  if (sportSel) {
    if (currentCategory === 'sports') {
      sportSel.style.display = '';
      sportSel.innerHTML = sportsList.map(s =>
        `<option value="${escapeHtml(s)}">${s === 'All' ? 'All Sports' : escapeHtml(s)}</option>`
      ).join('');
      sportSel.value = sportsList.includes(currentSportFilter) ? currentSportFilter : 'All';
      currentSportFilter = sportSel.value;
    } else {
      sportSel.style.display = 'none';
      currentSportFilter = 'All';
    }
  }

  const tagSel = document.getElementById('albumTagFilter');
  if (tagSel) {
    const tagOpts = getCategoryTagOptions(currentCategory);
    tagSel.innerHTML = ['<option value="All">All Tags</option>']
      .concat(tagOpts.map(t => `<option value="${escapeHtml(t)}">${escapeHtml(t)}</option>`))
      .join('');
    const matchedTag = tagOpts.find(t => t.toLowerCase() === String(currentTagFilter || '').toLowerCase());
    tagSel.value = matchedTag || 'All';
    currentTagFilter = tagSel.value;
  }

  syncClearFilterBtn();
  renderAlbumsGrid(pushHistory);
}

/** Handles Sport and/or Tag filter changes in the category toolbar. */
function onAlbumFilterChange() {
  const sportSel = document.getElementById('albumSportFilter');
  const tagSel   = document.getElementById('albumTagFilter');
  currentSportFilter = (currentCategory === 'sports' && sportSel) ? (sportSel.value || 'All') : 'All';
  currentTagFilter   = tagSel ? (tagSel.value || 'All') : 'All';
  syncClearFilterBtn();
  renderAlbumsGrid(true);
}

/** Resets both Sport and Tag filters on the category page. */
function clearAlbumFilters() {
  currentSportFilter = 'All';
  currentTagFilter   = 'All';
  const sportSel = document.getElementById('albumSportFilter');
  const tagSel   = document.getElementById('albumTagFilter');
  if (sportSel) sportSel.value = 'All';
  if (tagSel)   tagSel.value   = 'All';
  syncClearFilterBtn();
  renderAlbumsGrid(true);
}

/**
 * Renders the grid of album cards for the current category and sport/tag filters.
 * Albums are sorted by date descending (most recent first).
 * Shows an empty state if no albums match the active filters.
 */
function renderAlbumsGrid(pushHistory = true) {
  let subStr = "";
  // Filter albums by current category
  let albums = db.albums.filter(a => a.category === currentCategory);

  // Filter by sport (if Sports category) and/or album tag
  if (currentCategory === 'sports' && currentSportFilter !== 'All') {
    albums = albums.filter(a => a.sport === currentSportFilter);
    subStr = "/" + currentSportFilter;
  }
  if (currentTagFilter !== 'All') {
    const tagNeedle = currentTagFilter.toLowerCase();
    albums = albums.filter(a => (a.tags || []).some(t => String(t).trim().toLowerCase() === tagNeedle));
  }

  setRouteHash("#" + currentCategory + subStr, pushHistory);

  // Sort by date descending
  albums.sort((a, b) => new Date(b.date || 0) - new Date(a.date || 0));

  document.getElementById('albums-count').textContent = `${albums.length} album${albums.length !== 1 ? 's' : ''}`;

  const grid = document.getElementById('albumsGrid');

  // Empty state — shown when no albums match the filter
  if (albums.length === 0) {
    const emptyMsg = (currentSportFilter !== 'All' || currentTagFilter !== 'All')
      ? 'No albums match the selected filters.'
      : 'No albums yet. Click "+ New Album" to get started.';
    grid.innerHTML = `
      <div class="empty-state" style="grid-column:1/-1">
        <div class="empty-state-icon">${CAMERA_ICON_SVG}</div>
        <p class="empty-state-text">${emptyMsg}</p>
      </div>`;
    return;
  }

  // Render album cards
  grid.innerHTML = albums.map(a => {
    const thumb   = a.cover || '';
    const count   = (a.photos || []).length;
    const dateStr = a.date
      ? new Date(a.date + 'T12:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' })
      : '';
    const tags = (a.tags || []).slice(0, 3).map(t => `<span class="album-tag">${escapeHtml(t)}</span>`).join('');

    return `
    <div class="album-card" onclick="showAlbum('${a.id}')">
      <div class="album-thumb">
        ${thumb
          ? `<img src="${thumb}" alt="${escapeHtml(a.name)}" loading="lazy">`
          : `<div class="album-thumb-placeholder">${CAMERA_ICON_SVG}</div>`
        }
        <span class="album-thumb-count">${count} photo${count !== 1 ? 's' : ''}</span>
      </div>
      <div class="album-info">
        <div class="album-title">${escapeHtml(a.name)}</div>
        <div class="album-meta">
          ${a.sport  ? `<span>${escapeHtml(a.sport)}</span>` : ''}
          ${dateStr  ? `<span>${dateStr}</span>`  : ''}
        </div>
        <div style="margin-bottom:0.75rem;">${tags}</div>
        <div class="album-actions">
          <button class="btn-sm btn-share" onclick="event.stopPropagation();shareAlbumById('${a.id}')">Share</button>
          ${isAdmin ? `<button class="btn-sm btn-edit-album" onclick="event.stopPropagation();openAdminEditAlbum('${a.id}')">Edit</button>` : ''}
          <button class="btn-sm btn-view">View Album →</button>
        </div>
      </div>
    </div>`;
  }).join('');
}

// -----------------------------------------------------------------------------
// ALBUM PAGE RENDERING
// -----------------------------------------------------------------------------

/**
 * Renders the album view page header (breadcrumb, title, metadata) and
 * calls renderPhotosGrid() to populate the photo tiles.
 * Redirects to home if the album ID is not found in the database.
 */
function renderAlbumPage(pushHistory = true) {
  const album = db.albums.find(a => a.id === currentAlbumId);
  if (!album) { showHome(pushHistory); return; }

  const catLabel = catMeta[album.category]?.label || album.category;

  setRouteHash(`#album/${currentAlbumId}`, pushHistory);

  // Breadcrumb — "Home › Sports Photography › Album Name"
  document.getElementById('albumBreadcrumb').innerHTML = `
    <a href="#" onclick="event.preventDefault();showHome()">Home</a> ›
    <a href="#${album.category}" onclick="event.preventDefault();showCategory('${album.category}')">${catLabel}</a> ›
    <span>${album.name}</span>
  `;

  // Split album name at last space to italicise the last word (stylistic detail)
  document.getElementById('albumPageTitle').innerHTML =
    `${album.name.replace(/(.+)( .+)$/, '$1<em>$2</em>')}`;

  const dateStr = album.date
    ? new Date(album.date + 'T12:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' })
    : '';

  document.getElementById('albumTagDisplay').textContent  = album.sport || album.category;
  document.getElementById('albumDateDisplay').textContent = dateStr;

  const sortSel = document.getElementById('albumPhotoSort');
  if (sortSel) sortSel.value = currentAlbumSort;

  renderPhotosGrid(album);
}

/**
 * Updates the active sort mode for the current album and re-renders its grid.
 * @param {string} sortKey - Selected sort option key
 */
function changeAlbumSort(sortKey) {
  currentAlbumSort = sortKey || 'date_taken_asc';
  const album = db.albums.find(a => a.id === currentAlbumId);
  if (album) renderPhotosGrid(album);
}

/**
 * Returns a sorted copy of an album's photos according to the active sort key.
 * Defaults to sorting by timestamp taken (falling back to upload_date when missing).
 *
 * @param {Array} photos - Raw photo objects
 * @param {string} sortKey - Sort key
 * @returns {Array} Sorted copy of photos
 */
function sortAlbumPhotos(photos, sortKey = 'date_taken_asc') {
  const takenTs = p => p.metadata?.date_taken ?? p.upload_date ?? 0;
  const cmpName = (a, b) => (a.file_name || '').localeCompare(b.file_name || '', undefined, { numeric: true, sensitivity: 'base' });
  return [...photos].sort((a, b) => {
    switch (sortKey) {
      case 'date_taken_desc':
        return (takenTs(b) - takenTs(a)) || ((b.upload_date || 0) - (a.upload_date || 0)) || cmpName(b, a);
      case 'upload_date_desc':
        return ((b.upload_date || 0) - (a.upload_date || 0)) || cmpName(b, a);
      case 'upload_date_asc':
        return ((a.upload_date || 0) - (b.upload_date || 0)) || cmpName(a, b);
      case 'likes_desc':
        return ((b.like_count || 0) - (a.like_count || 0)) || (takenTs(a) - takenTs(b)) || cmpName(a, b);
      case 'downloads_desc':
        return ((b.dl_count || 0) - (a.dl_count || 0)) || (takenTs(a) - takenTs(b)) || cmpName(a, b);
      case 'name_asc':
        return cmpName(a, b);
      case 'date_taken_asc':
      default:
        return (takenTs(a) - takenTs(b)) || ((a.upload_date || 0) - (b.upload_date || 0)) || cmpName(a, b);
    }
  });
}

/**
 * Renders the photo grid for the given album.
 * Also populates lightboxPhotos / lightboxImages in the exact sorted order.
 *
 * @param {Object} album - The album object from db.albums
 */
function renderPhotosGrid(album) {
  const grid   = document.getElementById('albumPhotosGrid');
  const raw    = album.photos || [];
  const photos = sortAlbumPhotos(raw, currentAlbumSort);

  const countEl = document.getElementById('albumPhotoCount');
  if (countEl) countEl.textContent = `${photos.length} photo${photos.length !== 1 ? 's' : ''}`;

  // Empty state — shown when album has no photos yet
  if (photos.length === 0) {
    grid.innerHTML = `
      <div class="empty-state" style="width:100%;">
        <div class="empty-state-icon">${CAMERA_ICON_SVG}</div>
        <p class="empty-state-text">No photos yet. Click "+ Add Photos" to get started.</p>
      </div>`;
    lightboxPhotos = [];
    lightboxImages = [];
    return;
  }

  // Build ordered arrays for lightbox navigation
  lightboxPhotos = photos;
  lightboxImages = photos.map(p => p.url);
  const likedSet     = getLikedPhotoSet();
  const showComments = isCommentsEnabled();

  // Render photo tiles — clicking opens the lightbox at that index
  grid.innerHTML = photos.map((p, i) => {
    const liked = likedSet.has(p.id);
    const likes = p.like_count || 0;
    const dls   = p.dl_count || 0;
    const cmts  = p.comment_count || 0;
    const ratio = p._ratio || (4 / 3);
    const rightStats = [];
    if (isAdmin)      rightStats.push(`<span id="tile-dl-count-${p.id}" title="Downloads">↓ ${dls}</span>`);
    if (showComments) rightStats.push(`<span id="tile-cmt-count-${p.id}" title="Comments" style="display:inline-flex;align-items:center;gap:3px;">${COMMENT_ICON_SVG} ${cmts}</span>`);
    return `
    <div class="photo-item" data-ratio="${ratio}" onclick="openLightbox(${i})">
      <img src="${getThumbUrl(p.url)}" alt="${escapeHtml(p.file_name || `Photo ${i + 1}`)}" loading="lazy"
           onload="onAlbumPhotoLoad(this, '${p.id}')">
      <div class="photo-item-stats">
        <span class="photo-stat-group">
          <button type="button" class="photo-like-btn ${liked ? 'liked' : ''}" id="tile-like-${p.id}"
                  onclick="event.stopPropagation();togglePhotoLike('${p.id}')" title="Like photo">
            <span>${liked ? '♥' : '♡'}</span>
            <span id="tile-like-count-${p.id}">${likes}</span>
          </button>
        </span>
        ${rightStats.length ? `<span class="photo-stat-group">${rightStats.join('')}</span>` : ''}
      </div>
    </div>`;
  }).join('');

  layoutAlbumRows();
}

let albumLayoutRaf = null;

/** Schedules a single animation-frame pass to justify the album photo rows. */
function scheduleAlbumLayout() {
  if (albumLayoutRaf !== null) return;
  albumLayoutRaf = requestAnimationFrame(() => {
    albumLayoutRaf = null;
    layoutAlbumRows();
  });
}

/** Updates a tile's aspect ratio when its thumbnail finishes loading and re-justifies rows. */
function onAlbumPhotoLoad(imgEl, photoId) {
  if (!imgEl.naturalWidth || !imgEl.naturalHeight) return;
  const ratio = imgEl.naturalWidth / imgEl.naturalHeight;
  const photo = findPhotoById(photoId);
  if (photo) photo._ratio = ratio;

  const tile = imgEl.closest('.photo-item');
  if (tile) {
    const prev = parseFloat(tile.dataset.ratio);
    tile.dataset.ratio = String(ratio);
    if (!Number.isFinite(prev) || Math.abs(prev - ratio) > 0.01) {
      scheduleAlbumLayout();
    }
  }
}

/**
 * Sizes .photo-item tiles inside #albumPhotosGrid into justified horizontal rows,
 * keeping each photo's natural aspect ratio and exact left-to-right sort order.
 */
function layoutAlbumRows() {
  const grid = document.getElementById('albumPhotosGrid');
  if (!grid || !document.getElementById('albumPage')?.classList.contains('active')) return;

  const containerWidth = Math.floor(grid.clientWidth);
  if (containerWidth <= 0) return;

  const items = Array.from(grid.querySelectorAll('.photo-item'))
    .filter(el => el.style.display !== 'none');
  if (!items.length) return;

  const gap     = 6;
  const targetH = containerWidth >= 900 ? 260 : (containerWidth >= 600 ? 210 : 170);

  const flushRow = (row, isLastRow) => {
    const n         = row.length;
    const available = containerWidth - gap * (n - 1);
    const ratioSum  = row.reduce((s, r) => s + r.ratio, 0);
    if (ratioSum <= 0 || available <= 0) return;

    // Incomplete final row stays at targetH instead of stretching lonely portraits full-width
    const rowH = isLastRow
      ? Math.min(targetH, Math.floor(available / ratioSum))
      : Math.max(100, Math.round(available / ratioSum));

    let usedWidth = 0;
    row.forEach((entry, idx) => {
      const w = (!isLastRow && idx === n - 1)
        ? Math.max(40, available - usedWidth)
        : Math.max(40, Math.round(entry.ratio * rowH));
      usedWidth += w;
      entry.el.style.width  = `${w}px`;
      entry.el.style.height = `${rowH}px`;
    });
  };

  let currentRow  = [];
  let rowRatioSum = 0;

  for (const el of items) {
    const rawRatio = parseFloat(el.dataset.ratio);
    const ratio = Number.isFinite(rawRatio) && rawRatio > 0
      ? Math.min(3.2, Math.max(0.35, rawRatio))
      : (4 / 3);

    currentRow.push({ el, ratio });
    rowRatioSum += ratio;

    if (rowRatioSum * targetH + gap * (currentRow.length - 1) >= containerWidth) {
      flushRow(currentRow, false);
      currentRow  = [];
      rowRatioSum = 0;
    }
  }

  if (currentRow.length > 0) {
    flushRow(currentRow, true);
  }
}

window.addEventListener('resize', scheduleAlbumLayout);

// -----------------------------------------------------------------------------
// LIGHTBOX — Viewer, EXIF metadata, Likes, Downloads, Comments
// -----------------------------------------------------------------------------

/**
 * Opens the lightbox viewer at the specified photo index.
 * @param {number} index - Index into lightboxPhotos / lightboxImages array
 */
function openLightbox(index) {
  lightboxIndex = index;
  toggleLightboxComments(false);
  updateLightbox();
  document.getElementById('lightbox').classList.add('open');
  document.body.style.overflow = 'hidden'; // Prevent background scroll
}

/**
 * Formats EXIF metadata into a single unified field inside the lightbox.
 * (Excludes date_taken display while preserving it in DB for sorting.)
 * @param {Object} meta - Metadata object from photo.metadata
 */
function renderLightboxExif(meta) {
  const el = document.getElementById('lightboxExif');
  if (!el) return;
  if (!meta) {
    el.innerHTML = '<span class="lightbox-exif-empty">No EXIF data available</span>';
    return;
  }

  const parts = [];
  if (meta.camera)        parts.push(escapeHtml(meta.camera));
  if (meta.lens)          parts.push(escapeHtml(meta.lens));
  if (meta.focal_length)  parts.push(`${meta.focal_length}mm`);
  if (meta.aperture)      parts.push(escapeHtml(meta.aperture));
  if (meta.shutter_speed) parts.push(escapeHtml(meta.shutter_speed));
  if (meta.iso)           parts.push(`ISO ${meta.iso}`);
  if (meta.exposure)      parts.push(escapeHtml(meta.exposure));

  el.innerHTML = parts.length
    ? `<span class="lightbox-exif-field">${parts.join(' · ')}</span>`
    : '<span class="lightbox-exif-empty">No EXIF data available</span>';
}

/** Syncs tile and lightbox counters for a photo object. */
function syncPhotoStatBadges(photo) {
  if (!photo) return;
  const liked        = getLikedPhotoSet().has(photo.id);
  const likes        = photo.like_count || 0;
  const dls          = photo.dl_count || 0;
  const cmts         = photo.comment_count || 0;
  const showComments = isCommentsEnabled();

  const tileLikeBtn = document.getElementById(`tile-like-${photo.id}`);
  if (tileLikeBtn) {
    tileLikeBtn.classList.toggle('liked', liked);
    tileLikeBtn.querySelector('span').textContent = liked ? '♥' : '♡';
  }
  const tileLikeCnt = document.getElementById(`tile-like-count-${photo.id}`);
  if (tileLikeCnt) tileLikeCnt.textContent = likes;
  const tileDlCnt = document.getElementById(`tile-dl-count-${photo.id}`);
  if (tileDlCnt) tileDlCnt.textContent = `↓ ${dls}`;
  const tileCmtCnt = document.getElementById(`tile-cmt-count-${photo.id}`);
  if (tileCmtCnt) tileCmtCnt.innerHTML = `${COMMENT_ICON_SVG} ${cmts}`;

  const activePhoto = lightboxPhotos[lightboxIndex];
  if (activePhoto && activePhoto.id === photo.id) {
    const lbLikeBtn = document.getElementById('lightboxLikeBtn');
    if (lbLikeBtn) lbLikeBtn.classList.toggle('liked', liked);
    const lbLikeIcon = document.getElementById('lightboxLikeIcon');
    if (lbLikeIcon) lbLikeIcon.textContent = liked ? '♥' : '♡';
    const lbLikeCnt = document.getElementById('lightboxLikeCount');
    if (lbLikeCnt) lbLikeCnt.textContent = likes;

    const lbDlCnt = document.getElementById('lightboxDlCount');
    if (lbDlCnt) {
      lbDlCnt.style.display = isAdmin ? '' : 'none';
      lbDlCnt.textContent   = dls;
    }

    const lbCmtToggle = document.getElementById('lightboxCommentToggle');
    if (lbCmtToggle) lbCmtToggle.style.display = showComments ? '' : 'none';
    const lbCmtPanel = document.getElementById('lightboxCommentsPanel');
    if (lbCmtPanel && !showComments) lbCmtPanel.classList.remove('open');

    const lbCmtCnt = document.getElementById('lightboxCommentCount');
    if (lbCmtCnt) lbCmtCnt.textContent = cmts;
    const panelCnt = document.getElementById('lightboxCommentsPanelCount');
    if (panelCnt) panelCnt.textContent = cmts;
  }
}

/**
 * Updates the lightbox to display the current lightboxIndex image,
 * EXIF metadata, like/download/comment counters, and comments if open.
 */
function updateLightbox() {
  const photo = lightboxPhotos[lightboxIndex];
  const url   = photo ? photo.url : lightboxImages[lightboxIndex];
  document.getElementById('lightboxImg').src             = url || '';
  document.getElementById('lightboxCaption').textContent = `${lightboxIndex + 1} / ${lightboxImages.length}`;

  const dl     = document.getElementById('lightboxDownload');
  dl.href      = url || '#';
  dl.download  = photo?.file_name || `ajb_photo_${lightboxIndex + 1}.jpg`;

  renderLightboxExif(photo?.metadata);
  syncPhotoStatBadges(photo);

  if (isCommentsEnabled() && document.getElementById('lightboxCommentsPanel')?.classList.contains('open') && photo) {
    loadPhotoComments(photo.id);
  }
}

/** Closes the lightbox and restores background scrolling. */
function closeLightbox() {
  document.getElementById('lightbox').classList.remove('open');
  toggleLightboxComments(false);
  document.body.style.overflow = '';
}

/**
 * Advances the lightbox by dir steps with wraparound.
 * @param {number} dir - +1 for next, -1 for previous
 */
function lightboxNav(dir) {
  if (!lightboxImages.length) return;
  lightboxIndex = (lightboxIndex + dir + lightboxImages.length) % lightboxImages.length;
  updateLightbox();
}

/** Finds a photo object by ID in the in-memory db. */
function findPhotoById(photoId) {
  for (const alb of db.albums || []) {
    const found = (alb.photos || []).find(p => p.id === photoId);
    if (found) return found;
  }
  return null;
}

/** Toggles a like on a photo and persists it to MariaDB via POST /api/interact. */
async function togglePhotoLike(photoId) {
  const likedSet = getLikedPhotoSet();
  const isLiked  = likedSet.has(photoId);
  const action   = isLiked ? 'unlike' : 'like';

  const res  = await fetch('/api/interact', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ image_id: photoId, action })
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) { showToast(data.error || 'Could not update like.'); return; }

  if (isLiked) likedSet.delete(photoId);
  else         likedSet.add(photoId);
  saveLikedPhotoSet(likedSet);

  const photo = findPhotoById(photoId);
  if (photo) {
    photo.like_count = data.like_count;
    photo.dl_count   = data.dl_count;
    syncPhotoStatBadges(photo);
  }
}

/** Toggles like on the photo currently open in the lightbox. */
function toggleLightboxLike() {
  const photo = lightboxPhotos[lightboxIndex];
  if (photo) togglePhotoLike(photo.id);
}

/** Records an individual photo download via POST /api/interact. */
async function trackPhotoDownload() {
  const photo = lightboxPhotos[lightboxIndex];
  if (!photo) return;
  try {
    const res  = await fetch('/api/interact', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ image_id: photo.id, action: 'download' })
    });
    const data = await res.json().catch(() => ({}));
    if (res.ok) {
      photo.dl_count = data.dl_count;
      syncPhotoStatBadges(photo);
    }
  } catch { /* download link should proceed even if tracking fails */ }
}

/** Opens/closes the lightbox comments panel and loads comments when opened. */
function toggleLightboxComments(forceState) {
  const panel = document.getElementById('lightboxCommentsPanel');
  if (!panel) return;
  if (!isCommentsEnabled()) { panel.classList.remove('open'); return; }
  const open = typeof forceState === 'boolean' ? forceState : !panel.classList.contains('open');
  panel.classList.toggle('open', open);
  const photo = lightboxPhotos[lightboxIndex];
  if (open && photo) loadPhotoComments(photo.id);
}

/** Fetches and renders comments for the given photo ID. */
async function loadPhotoComments(photoId) {
  if (!isCommentsEnabled()) return;
  const list = document.getElementById('lightboxCommentsList');
  if (!list) return;
  list.innerHTML = '<p class="lightbox-comment-empty">Loading comments…</p>';

  const res  = await fetch(`/api/comments?image_id=${encodeURIComponent(photoId)}`);
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    list.innerHTML = '<p class="lightbox-comment-empty">Could not load comments.</p>';
    return;
  }

  const comments = data.comments || [];
  const photo = findPhotoById(photoId);
  if (photo) {
    photo.comment_count = comments.length;
    syncPhotoStatBadges(photo);
  }

  if (comments.length === 0) {
    list.innerHTML = '<p class="lightbox-comment-empty">No comments yet. Be the first to comment!</p>';
    return;
  }

  list.innerHTML = comments.map(c => {
    const dt = c.created_at
      ? new Date(c.created_at * 1000).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' })
      : '';
    return `
      <div class="lightbox-comment-item" id="comment-${escapeHtml(c.comment_id)}">
        <div class="lightbox-comment-meta">
          <strong>${escapeHtml(c.author_name || 'Guest')}</strong>
          <span>
            <span class="lightbox-comment-date">${escapeHtml(dt)}</span>
            ${isAdmin ? `<button type="button" class="lightbox-comment-del" onclick="deleteLightboxComment('${escapeHtml(c.comment_id)}','${escapeHtml(photoId)}')" title="Delete comment">✕</button>` : ''}
          </span>
        </div>
        <div class="lightbox-comment-body">${escapeHtml(c.body)}</div>
      </div>`;
  }).join('');
}

/** Submits a new comment for the currently open lightbox photo. */
async function submitLightboxComment(e) {
  e.preventDefault();
  if (!isCommentsEnabled()) return;
  const photo = lightboxPhotos[lightboxIndex];
  if (!photo) return;

  const authorEl = document.getElementById('commentAuthorInput');
  const bodyEl   = document.getElementById('commentBodyInput');
  const body     = bodyEl.value.trim();
  if (!body) return;

  const res  = await fetch('/api/comments', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      image_id: photo.id,
      author_name: authorEl.value.trim(),
      body
    })
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) { showToast(data.error || 'Failed to post comment.'); return; }

  bodyEl.value = '';
  photo.comment_count = data.comment_count ?? ((photo.comment_count || 0) + 1);
  syncPhotoStatBadges(photo);
  await loadPhotoComments(photo.id);
}

/** Admin-only deletion of a comment from the lightbox comments panel. */
async function deleteLightboxComment(commentId, photoId) {
  const res = await fetch(`/api/comments?id=${encodeURIComponent(commentId)}`, { method: 'DELETE' });
  if (!res.ok) { showToast('Failed to delete comment.'); return; }
  await loadPhotoComments(photoId);
  showToast('Comment deleted.');
}

// Keyboard navigation — closes modals on Escape; arrow nav when lightbox is open
document.addEventListener('keydown', e => {
  const heroModal = document.getElementById('heroCarouselModal');
  if (e.key === 'Escape' && heroModal && heroModal.classList.contains('open')) {
    closeHeroCarouselAdmin();
    return;
  }
  if (!document.getElementById('lightbox').classList.contains('open')) return;
  const typing = ['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target?.tagName);
  if (e.key === 'Escape') { closeLightbox(); return; }
  if (typing) return;
  if (e.key === 'ArrowRight') lightboxNav(1);
  if (e.key === 'ArrowLeft')  lightboxNav(-1);
});

// Click on the lightbox backdrop (not the image or comments) to close
document.getElementById('lightbox').addEventListener('click', e => {
  if (e.target === document.getElementById('lightbox') || e.target.classList.contains('lightbox-main')) {
    closeLightbox();
  }
});

// -----------------------------------------------------------------------------
// ADMIN PANEL
// -----------------------------------------------------------------------------

/**
 * Opens the admin panel modal and pre-selects the correct tab.
 * Also pre-selects the current category/album if navigating from those pages.
 *
 * @param {string} tab - "album" | "photos"
 */
function openAdmin(tab) {
  document.getElementById('adminPanel').classList.add('open');
  document.body.style.overflow = 'hidden';
  populateAlbumSelect();
  switchAdminTab(tab);

  // Pre-select the current category in the New Album form
  if (currentCategory) {
    const sel = document.getElementById('albumCategory');
    if (sel) sel.value = currentCategory;
    toggleSportGroup();
  }

  // Pre-select the current album in the Add Photos form
  if (currentAlbumId) {
    const sel = document.getElementById('photoAlbumSelect');
    if (sel) sel.value = currentAlbumId;
  }
}

/**
 * Closes the admin panel and resets all pending upload state.
 */
function closeAdmin() {
  document.getElementById('adminPanel').classList.remove('open');
  document.body.style.overflow = '';
  pendingCoverDataUrl     = null;
  pendingEditCoverUrl     = null;
  pendingEditCoverChanged = false;
  pendingPhotoDataUrls    = [];
  pendingImportFiles      = { json: null, csv: null };
  document.getElementById('uploadPreview').innerHTML        = '';
  document.getElementById('editUploadPreview').innerHTML    = '';
  document.getElementById('coverPreviewWrap').style.display = 'none';
  const jsonLbl = document.getElementById('jsonImportFileName');
  const csvLbl  = document.getElementById('csvImportFileName');
  if (jsonLbl) jsonLbl.textContent = 'No file selected';
  if (csvLbl)  csvLbl.textContent  = 'No file selected';
  const jsonIn = document.getElementById('jsonImportInput');
  const csvIn  = document.getElementById('csvImportInput');
  if (jsonIn) jsonIn.value = '';
  if (csvIn)  csvIn.value  = '';
}

/**
 * Switches between the "New Album", "Add Photos", and "Edit Album" tabs in the admin panel.
 * @param {string} tab - "album" | "photos" | "edit"
 */
function switchAdminTab(tab) {
  document.querySelectorAll('#adminTabs .admin-tab').forEach((t, i) => {
    const tabs = ['album', 'photos', 'edit'];
    t.classList.toggle('active', tabs[i] === tab);
  });
  document.getElementById('tabAlbum').classList.toggle('active',  tab === 'album');
  document.getElementById('tabPhotos').classList.toggle('active', tab === 'photos');
  document.getElementById('tabEdit').classList.toggle('active',   tab === 'edit');

  if (tab === 'edit') {
    populateEditAlbumSelect();
  }
}

/**
 * Switches between the photo input sub-tabs (Upload / URL / JSON / CSV / Lightroom).
 * @param {string} tab - "upload" | "url" | "json" | "csv" | "lightroom"
 */
function switchPhotoTab(tab) {
  currentPhotoTab = tab;
  ['upload', 'url', 'json', 'csv', 'lightroom'].forEach(t => {
    const panel = document.getElementById(`photoTab${t.charAt(0).toUpperCase() + t.slice(1)}`);
    const btn   = document.getElementById(`ptab-${t}`);
    if (panel) panel.style.display = t === tab ? 'block' : 'none';
    if (btn)   btn.classList.toggle('active', t === tab);
  });
}

/** Stages a JSON or CSV file for bulk import when "Add Photos to Album" is clicked. */
function handleImportFileSelect(kind, e) {
  const file = e.target.files?.[0] || null;
  pendingImportFiles[kind] = file;
  const label = document.getElementById(`${kind}ImportFileName`);
  if (label) label.textContent = file ? `${file.name} (${Math.ceil(file.size / 1024)} KB)` : 'No file selected';
}

/**
 * Shows or hides the Sport selector based on the selected Category.
 * Only displayed when Category === "sports".
 */
document.getElementById('albumCategory').addEventListener('change', toggleSportGroup);
function toggleSportGroup() {
  const cat = document.getElementById('albumCategory').value;
  document.getElementById('sportTypeGroup').style.display = cat === 'sports' ? 'block' : 'none';
}

/** Re-extracts EXIF/IPTC metadata for all existing uploaded photos across all albums. */
async function backfillExistingExif(force = false) {
  if (force && !confirm('Force re-extract and overwrite EXIF metadata for ALL photos across ALL albums?')) return;
  const syncBtn  = document.getElementById('syncExifBtn');
  const forceBtn = document.getElementById('forceExifBtn');
  if (syncBtn)  syncBtn.disabled  = true;
  if (forceBtn) forceBtn.disabled = true;
  if (force && forceBtn) forceBtn.textContent = 'Forcing…';
  else if (syncBtn)      syncBtn.textContent  = 'Syncing…';
  try {
    const res  = await fetch('/api/backfill-exif', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ force })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) { showToast(data.error || 'EXIF sync failed.'); return; }

    await loadDb();
    if (currentAlbumId) renderAlbumPage();
    if (document.getElementById('categoryPage').classList.contains('active')) renderAlbumsGrid();
    showToast(`${force ? 'Force-updated' : 'Synced'} EXIF for ${data.updated_with_exif ?? 0} of ${data.processed_local ?? 0} local photos!`);
  } finally {
    if (syncBtn)  { syncBtn.disabled  = false; syncBtn.textContent  = '↻ Sync EXIF'; }
    if (forceBtn) { forceBtn.disabled = false; forceBtn.textContent = 'Force EXIF (All Albums)'; }
  }
}

// -----------------------------------------------------------------------------
// HOME BACKGROUND CAROUSEL & ADMIN MODAL
// -----------------------------------------------------------------------------

/** Renders the home page background carousel from db.hero_carousel (or restores gradient). */
function renderHeroCarousel() {
  const hero  = document.getElementById('hero');
  const track = document.getElementById('heroCarouselTrack');
  if (!hero || !track) return;

  if (heroCarouselTimer) {
    clearInterval(heroCarouselTimer);
    heroCarouselTimer = null;
  }

  const cfg    = db.hero_carousel || {};
  const images = Array.isArray(cfg.images) ? cfg.images : [];

  if (!cfg.enabled || images.length === 0) {
    hero.classList.remove('hero--carousel');
    track.innerHTML = '';
    return;
  }

  hero.classList.add('hero--carousel');
  heroCarouselIndex = 0;
  track.innerHTML = images.map((url, idx) =>
    `<div class="hero-carousel-slide ${idx === 0 ? 'active' : ''}" style="background-image:url('${escapeHtml(url)}')"></div>`
  ).join('');

  if (images.length > 1) {
    heroCarouselTimer = setInterval(() => {
      const slides = track.querySelectorAll('.hero-carousel-slide');
      if (slides.length < 2) return;
      slides[heroCarouselIndex]?.classList.remove('active');
      heroCarouselIndex = (heroCarouselIndex + 1) % slides.length;
      slides[heroCarouselIndex]?.classList.add('active');
    }, 5500);
  }
}

/** Opens the home background carousel admin modal. */
function openHeroCarouselAdmin() {
  const modal = document.getElementById('heroCarouselModal');
  if (!modal) return;
  renderHeroCarouselAdminModal();
  modal.classList.add('open');
  document.body.style.overflow = 'hidden';
}

/** Closes the home background carousel admin modal. */
function closeHeroCarouselAdmin() {
  const modal = document.getElementById('heroCarouselModal');
  if (!modal) return;
  modal.classList.remove('open');
  document.body.style.overflow = '';
}

/** Populates the Home Background Carousel admin modal UI from db.hero_carousel. */
function renderHeroCarouselAdminModal() {
  const cfg      = db.hero_carousel || { enabled: true, excluded_covers: [], manual_images: [], album_covers: [], images: [] };
  const toggle   = document.getElementById('heroCarouselEnabledToggle');
  const countEl  = document.getElementById('heroCarouselCount');
  const grid     = document.getElementById('heroCarouselAdminGrid');
  const exWrap   = document.getElementById('heroCarouselExcludedWrap');
  const exGrid   = document.getElementById('heroCarouselExcludedGrid');

  if (toggle) toggle.checked = cfg.enabled !== false;

  const images    = cfg.images || [];
  const manualSet = new Set(cfg.manual_images || []);
  if (countEl) countEl.textContent = `(${images.length})`;

  if (grid) {
    grid.innerHTML = images.length === 0
      ? '<p style="color:var(--muted);font-size:0.8rem;">No images in carousel.</p>'
      : images.map(url => {
          const isManual = manualSet.has(url);
          const safeUrl  = (url || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;');
          return `
            <div class="edit-photo-item" style="position:relative;">
              <img src="${getThumbUrl(url)}" alt="" style="width:100%;height:80px;object-fit:cover;border-radius:6px;border:1px solid var(--border);">
              <span class="edit-photo-badge">${isManual ? 'Custom' : 'Cover'}</span>
              <button type="button" data-url="${safeUrl}"
                      onclick="removeHeroCarouselImage(this.dataset.url, ${isManual})"
                      style="position:absolute;top:3px;right:3px;background:rgba(0,0,0,0.75);border:none;color:#fff;border-radius:50%;width:20px;height:20px;font-size:0.65rem;cursor:pointer;line-height:1;"
                      title="Remove from carousel">✕</button>
            </div>`;
        }).join('');
  }

  const excluded = cfg.excluded_covers || [];
  if (exWrap && exGrid) {
    exWrap.style.display = excluded.length ? 'block' : 'none';
    exGrid.innerHTML = excluded.map(url => {
      const safeUrl = (url || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;');
      return `
        <div class="edit-photo-item" style="position:relative;opacity:0.75;">
          <img src="${getThumbUrl(url)}" alt="" style="width:100%;height:80px;object-fit:cover;border-radius:6px;border:1px solid var(--border);">
          <button type="button" data-url="${safeUrl}"
                  onclick="restoreHeroCarouselCover(this.dataset.url)"
                  style="position:absolute;inset:auto 4px 4px 4px;background:var(--cyan);border:none;color:var(--charcoal);border-radius:4px;padding:2px 4px;font-size:0.62rem;font-weight:600;cursor:pointer;">Restore</button>
        </div>`;
    }).join('');
  }
}

/** Saves updated hero_carousel config to MariaDB and refreshes UI. */
async function saveHeroCarouselConfig(patch) {
  const cur  = db.hero_carousel || { enabled: true, excluded_covers: [], manual_images: [] };
  const body = {
    enabled:         patch.enabled ?? cur.enabled ?? true,
    excluded_covers: patch.excluded_covers ?? cur.excluded_covers ?? [],
    manual_images:   patch.manual_images ?? cur.manual_images ?? [],
  };
  const res  = await fetch('/api/hero-carousel', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body)
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) { showToast(data.error || 'Failed to update carousel.'); return false; }
  await loadDb();
  renderHeroCarouselAdminModal();
  return true;
}

/** Toggles the home background carousel on or off. */
async function toggleHeroCarouselFeature(enabled) {
  if (await saveHeroCarouselConfig({ enabled })) {
    showToast(`Home background carousel ${enabled ? 'enabled' : 'disabled'}.`);
  }
}

/** Removes an album cover (excludes it) or custom image from the home carousel. */
async function removeHeroCarouselImage(url, isManual) {
  const cur = db.hero_carousel || { excluded_covers: [], manual_images: [] };
  const manual   = (cur.manual_images || []).filter(u => u !== url);
  const excluded = [...(cur.excluded_covers || [])];
  if (!isManual && !excluded.includes(url)) excluded.push(url);
  if (await saveHeroCarouselConfig({ excluded_covers: excluded, manual_images: manual })) {
    showToast('Removed from carousel.');
  }
}

/** Restores a previously removed album cover back into the home carousel. */
async function restoreHeroCarouselCover(url) {
  const cur = db.hero_carousel || { excluded_covers: [] };
  const excluded = (cur.excluded_covers || []).filter(u => u !== url);
  if (await saveHeroCarouselConfig({ excluded_covers: excluded })) {
    showToast('Cover restored to carousel.');
  }
}

/** Uploads one or more images and appends them manually to the home carousel. */
async function addHeroCarouselFiles(e) {
  const files = Array.from(e.target.files || []);
  if (!files.length) return;
  const cur    = db.hero_carousel || { excluded_covers: [], manual_images: [] };
  const manual = [...(cur.manual_images || [])];

  for (const file of files) {
    const formData = new FormData();
    formData.append('photos', file);
    const res  = await fetch('/api/upload', { method: 'POST', body: formData });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.urls?.length) { showToast(data.error || 'Upload failed.'); continue; }
    for (const u of data.urls) {
      if (!manual.includes(u)) manual.push(u);
    }
  }
  e.target.value = '';
  if (await saveHeroCarouselConfig({ manual_images: manual })) {
    showToast('Added image(s) to carousel!');
  }
}

/** Manually adds an image URL to the home background carousel. */
async function addHeroCarouselUrl() {
  const input = document.getElementById('heroCarouselUrlInput');
  const url   = input ? input.value.trim() : '';
  if (!url) { showToast('Enter an image URL.'); return; }
  const cur      = db.hero_carousel || { excluded_covers: [], manual_images: [] };
  const manual   = [...(cur.manual_images || [])];
  const excluded = (cur.excluded_covers || []).filter(u => u !== url);
  if (!manual.includes(url)) manual.push(url);
  if (await saveHeroCarouselConfig({ excluded_covers: excluded, manual_images: manual })) {
    if (input) input.value = '';
    showToast('Image URL added to carousel!');
  }
}

document.getElementById('heroCarouselModal')?.addEventListener('click', e => {
  if (e.target === document.getElementById('heroCarouselModal')) closeHeroCarouselAdmin();
});

/**
 * Handles cover image file selection.
 * Uploads the file to /api/upload, stores the returned URL in pendingCoverDataUrl,
 * and shows a preview image.
 *
 * @param {Event} e - File input change event
 */
async function handleCoverUpload(e) {
  const file = e.target.files[0];
  if (!file) return;

  const formData = new FormData();
  formData.append('photos', file);

  const res  = await fetch('/api/upload', { method: 'POST', body: formData });
  const data = await res.json();

  pendingCoverDataUrl = data.urls[0];
  document.getElementById('coverPreviewImg').src            = pendingCoverDataUrl;
  document.getElementById('coverPreviewWrap').style.display = 'block';
}

/**
 * Handles photo file selection in the Upload Files sub-tab.
 * Sends all selected files to /api/upload in a single request.
 * Populates the pending upload preview grid with thumbnails.
 * (Legacy — replaced by handlePhotosUpload below.)
 *
 * @param {Event} e - File input change event (multiple files)
 */
async function handlePhotosUpload_notGrouped(e) {
  const files    = Array.from(e.target.files);
  const formData = new FormData();
  files.forEach(f => formData.append('photos[]', f));

  const res  = await fetch('/api/upload', { method: 'POST', body: formData });
  const data = await res.json();

  const preview = document.getElementById('uploadPreview');
  data.urls.forEach(url => {
    pendingPhotoDataUrls.push(url);
    const idx  = pendingPhotoDataUrls.length - 1;
    const item = document.createElement('div');
    item.className = 'upload-preview-item';
    item.innerHTML = `
      <img src="${url}" alt="">
      <button class="upload-preview-remove" onclick="removePendingPhoto(${idx}, this.parentElement)">✕</button>`;
    preview.appendChild(item);
  });
}

/**
 * Handles photo file selection in the Upload Files sub-tab.
 * Sends each selected file to /api/upload in a separate request.
 * Populates the pending upload preview grid with thumbnails.
 *
 * @param {Event} e - File input change event (multiple files)
 */
async function handlePhotosUpload(e) {
  const files   = Array.from(e.target.files);
  const preview = document.getElementById('uploadPreview');

  for (const file of files) {
    const formData = new FormData();
    formData.append('photos', file);

    const res  = await fetch('/api/upload', { method: 'POST', body: formData });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.urls?.length) { showToast(data.error || 'Upload failed.'); continue; }

    data.urls.forEach(url => {
      pendingPhotoDataUrls.push(url);
      const idx  = pendingPhotoDataUrls.length - 1;
      const item = document.createElement('div');
      item.className = 'upload-preview-item';
      item.innerHTML = `
        <img src="${url}" alt="">
        <button class="upload-preview-remove" onclick="removePendingPhoto(${idx}, this.parentElement)">✕</button>`;
      preview.appendChild(item);
    });
  }
}

/**
 * Removes a pending photo from the upload queue by nulling its index.
 * The null values are filtered out when addPhotosToAlbum() processes the array.
 *
 * @param {number} idx - Index in pendingPhotoDataUrls to nullify
 * @param {HTMLElement} el - The preview item element to remove from DOM
 */
function removePendingPhoto(idx, el) {
  pendingPhotoDataUrls[idx] = null;
  el.remove();
}

/**
 * Populates the album selector dropdown in the Add Photos tab
 * with all currently created albums.
 */
function populateAlbumSelect() {
  const sel = document.getElementById('photoAlbumSelect');
  if (!sel) return;
  sel.innerHTML = db.albums.length === 0
    ? '<option value="">— No albums yet, create one first —</option>'
    : db.albums.map(a => `<option value="${a.id}">${a.name} (${a.category})</option>`).join('');
}

/**
 * Creates a new album from the admin form, saves it to the database,
 * and navigates to the new album's category page.
 *
 * Validates that a name is provided before proceeding.
 */

async function createAlbum() {
  const name = document.getElementById('albumName').value.trim();
  if (!name) { showToast('Please enter an album name.'); return; }

  const category = document.getElementById('albumCategory').value;
  const sport    = category === 'sports' ? document.getElementById('albumSport').value : null;
  const date     = document.getElementById('albumDate').value;
  const tagsRaw  = document.getElementById('albumTags').value;
  const tags     = tagsRaw ? tagsRaw.split(',').map(t => t.trim()).filter(Boolean) : [];

  const res = await fetch('/api/albums', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ title: name, category_id: category, sport, date, tags, cover_url: pendingCoverDataUrl || null })
  });
  const data = await res.json();
  if (!res.ok) { showToast(data.error || 'Failed to create album.'); return; }

  if (pendingCoverDataUrl) {
    await fetch('/api/import', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        records: [{
          album_id: data.album_id,
          album_title: name,
          category_id: category,
          file_name: pendingCoverDataUrl.split('/').pop(),
          file_path: pendingCoverDataUrl
        }]
      })
    });
  }

  await loadDb();
  closeAdmin();
  showToast(`Album "${name}" created!`);

  document.getElementById('albumName').value = '';
  document.getElementById('albumDate').value = '';
  document.getElementById('albumTags').value = '';

  showCategory(category);
}

/**
 * Adds staged photos to the selected album and persists the change.
 * Supports four input modes:
 *   - "upload": Uses URLs from pendingPhotoDataUrls (uploaded via /api/upload; EXIF extracted on import)
 *   - "url":    Parses URLs pasted into the textarea, one per line
 *   - "json":   Uploads a staged JSON file to POST /api/import
 *   - "csv":    Uploads a staged CSV file to POST /api/import
 */
async function addPhotosToAlbum() {
  const albumId = document.getElementById('photoAlbumSelect').value;
  if (!albumId && currentPhotoTab !== 'json' && currentPhotoTab !== 'csv') {
    showToast('Select an album first.');
    return;
  }

  // Handle JSON / CSV file import directly via multipart POST /api/import
  if (currentPhotoTab === 'json' || currentPhotoTab === 'csv') {
    const file = pendingImportFiles[currentPhotoTab];
    if (!file) { showToast(`Select a ${currentPhotoTab.toUpperCase()} file first.`); return; }

    const formData = new FormData();
    formData.append('file', file);
    if (albumId) formData.append('album_id', albumId);

    const res  = await fetch('/api/import', { method: 'POST', body: formData });
    const data = await res.json().catch(() => ({}));
    if (!res.ok) { showToast(data.error || 'Import failed.'); return; }

    await loadDb();
    closeAdmin();
    showToast(`Imported ${data.imported_count ?? 0} record(s)!`);
    if (currentAlbumId) renderAlbumPage();
    if (document.getElementById('categoryPage').classList.contains('active')) renderAlbumsGrid();
    return;
  }

  const album = db.albums.find(a => a.id === albumId);
  if (!album) return;

  let urls = [];
  if (currentPhotoTab === 'upload') {
    urls = pendingPhotoDataUrls.filter(Boolean);
  } else if (currentPhotoTab === 'url') {
    urls = document.getElementById('photoUrls').value
      .trim().split('\n').map(u => u.trim()).filter(Boolean);
    document.getElementById('photoUrls').value = '';
  }

  if (urls.length === 0) { showToast('No photos to add.'); return; }

  const records = urls.map(url => ({
    album_id: albumId,
    album_title: album.name,
    location: album.location ?? null,
    category_id: album.category,
    file_name: (url.split('/').pop() || 'photo.jpg').split('?')[0],
    file_path: url
  }));

  const res = await fetch('/api/import', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ records })
  });
  const data = await res.json();
  if (!res.ok) { showToast(data.error || 'Failed to add photos.'); return; }

  await loadDb();
  closeAdmin();
  showToast(`Added ${urls.length} photo${urls.length !== 1 ? 's' : ''} to "${album.name}"!`);

  if (currentAlbumId === albumId) renderAlbumPage();
  if (document.getElementById('categoryPage').classList.contains('active')) renderAlbumsGrid();
}

// -----------------------------------------------------------------------------
// EDIT ALBUM — Additional functions for the Edit Album admin tab
// -----------------------------------------------------------------------------

/**
 * Opens the admin panel directly to the Edit Album tab with a specific album pre-selected.
 * Called from the Edit button on album cards.
 * @param {string} albumId - The album ID to pre-select
 */
function openAdminEditAlbum(albumId) {
  openAdmin('edit');
  setTimeout(() => {
    const sel = document.getElementById('editAlbumSelect');
    if (sel) { sel.value = albumId; loadAlbumForEdit(); }
  }, 0);
}

/**
 * Populates the album selector dropdown in the Edit Album tab.
 */
function populateEditAlbumSelect() {
  const sel = document.getElementById('editAlbumSelect');
  if (!sel) return;
  sel.innerHTML = db.albums.length === 0
    ? '<option value="">— No albums yet —</option>'
    : db.albums.map(a => `<option value="${a.id}">${a.name} (${a.category})</option>`).join('');
  if (currentAlbumId) sel.value = currentAlbumId;
  loadAlbumForEdit();
}

/**
 * Loads the selected album's data into the Edit Album form fields.
 */
function loadAlbumForEdit() {
  const sel     = document.getElementById('editAlbumSelect');
  const albumId = sel ? sel.value : null;
  const fields  = document.getElementById('editAlbumFields');

  if (!albumId) { if (fields) fields.style.display = 'none'; return; }
  const album = db.albums.find(a => a.id === albumId);
  if (!album)  { if (fields) fields.style.display = 'none'; return; }

  fields.style.display = 'block';
  document.getElementById('editAlbumName').value     = album.name     || '';
  document.getElementById('editAlbumCategory').value = album.category || 'sports';
  document.getElementById('editAlbumDate').value     = album.date     || '';
  document.getElementById('editAlbumTags').value     = (album.tags || []).join(', ');

  toggleEditSportGroup();
  if (album.sport) {
    const sportSel = document.getElementById('editAlbumSport');
    if (sportSel) sportSel.value = album.sport;
  }

  pendingEditCoverUrl     = album.cover || null;
  pendingEditCoverChanged = false;

  const coverImg = document.getElementById('editCoverCurrentImg');
  if (coverImg) coverImg.src = pendingEditCoverUrl || '';

  renderEditPhotosGrid(album);

  document.getElementById('editUploadPreview').innerHTML = '';
}

/**
 * Renders the photo thumbnail grid in the Edit Album tab and marks the active cover.
 * @param {Object} album - The album object being edited
 */
function renderEditPhotosGrid(album) {
  const grid   = document.getElementById('editPhotosGrid');
  const photos = album?.photos || [];
  document.getElementById('editPhotoCount').textContent = `(${photos.length})`;

  if (photos.length === 0) {
    grid.innerHTML = '<p style="color:var(--muted);font-size:0.8rem;">No photos yet.</p>';
    return;
  }

  grid.innerHTML = photos.map(p => {
    const isCover = p.url === pendingEditCoverUrl;
    const safeUrl = (p.url || '').replace(/&/g, '&amp;').replace(/"/g, '&quot;');
    return `
      <div class="edit-photo-item" id="edit-photo-${p.id}" style="position:relative;">
        <img src="${getThumbUrl(p.url)}" alt="" data-url="${safeUrl}"
             style="width:100%;height:80px;object-fit:cover;border-radius:6px;border:1px solid ${isCover ? 'var(--cyan)' : 'var(--border)'};cursor:pointer;"
             onclick="setEditCover('${album.id}', this.dataset.url)">
        ${isCover ? '<span class="edit-photo-badge">Cover</span>' : ''}
        <button onclick="removePhotoFromAlbum('${album.id}','${p.id}')"
                style="position:absolute;top:3px;right:3px;background:rgba(0,0,0,0.7);border:none;color:#fff;border-radius:50%;width:20px;height:20px;font-size:0.65rem;cursor:pointer;line-height:1;">✕</button>
      </div>`;
  }).join('');
}

/**
 * Shows/hides the sport selector in the Edit Album form.
 */
function toggleEditSportGroup() {
  const cat = document.getElementById('editAlbumCategory').value;
  document.getElementById('editSportTypeGroup').style.display = cat === 'sports' ? 'block' : 'none';
}

/** Stages a photo URL as the pending cover for the album being edited. */
function setEditCover(albumId, url) {
  const album = db.albums.find(a => a.id === albumId);
  if (!album) return;
  pendingEditCoverUrl     = url;
  pendingEditCoverChanged = true;
  document.getElementById('editCoverCurrentImg').src = url;
  renderEditPhotosGrid(album);
  showToast('Cover updated — save to confirm.');
}

/** Removes a single photo from an album immediately in MariaDB and updates the edit grid. */
async function removePhotoFromAlbum(albumId, photoId) {
  const prevAlbum    = db.albums.find(a => a.id === albumId);
  const removedPhoto = prevAlbum?.photos?.find(p => p.id === photoId);

  const res = await fetch('/api/delete', {
    method: 'DELETE',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ entity: 'image', id: photoId })
  });
  if (!res.ok) { showToast('Failed to delete photo.'); return; }

  await loadDb();
  const album = db.albums.find(a => a.id === albumId);
  if (removedPhoto && pendingEditCoverUrl === removedPhoto.url) {
    pendingEditCoverUrl     = album?.cover || null;
    pendingEditCoverChanged = false;
    const coverImg = document.getElementById('editCoverCurrentImg');
    if (coverImg) coverImg.src = pendingEditCoverUrl || '';
  }
  renderEditPhotosGrid(album);
  showToast('Photo deleted.');
}

/** Handles uploading a new cover image while editing an album. */
async function handleEditCoverUpload(e) {
  const file = e.target.files[0];
  if (!file) return;
  const formData = new FormData();
  formData.append('photos', file);
  const res  = await fetch('/api/upload', { method: 'POST', body: formData });
  const data = await res.json().catch(() => ({}));
  e.target.value = '';
  if (!res.ok || !data.urls?.length) { showToast(data.error || 'Failed to upload cover.'); return; }

  const url = data.urls[0];
  pendingEditCoverUrl     = url;
  pendingEditCoverChanged = true;
  document.getElementById('editCoverCurrentImg').src = url;
  const sel   = document.getElementById('editAlbumSelect');
  const album = db.albums.find(a => a.id === sel?.value);
  if (album) renderEditPhotosGrid(album);
  showToast('Cover image updated — save to confirm.');
}

/** Handles uploading additional photos while editing an album. */
async function handleEditMorePhotos(e) {
  const files   = Array.from(e.target.files);
  const preview = document.getElementById('editUploadPreview');
  const sel     = document.getElementById('editAlbumSelect');
  const album   = db.albums.find(a => a.id === sel?.value);
  if (!album) { showToast('No album selected.'); return; }

  for (const file of files) {
    const formData = new FormData();
    formData.append('photos', file);
    formData.append('album_id', album.id);
    const res  = await fetch('/api/upload', { method: 'POST', body: formData });
    const data = await res.json();
    if (!res.ok) { showToast(data.error || 'Upload failed.'); continue; }

    (data.urls || []).forEach(url => {
      const item = document.createElement('div');
      item.className = 'upload-preview-item';
      item.innerHTML = `<img src="${url}" alt="">`;
      preview.appendChild(item);
    });
  }
  await loadDb();
  const updated = db.albums.find(a => a.id === album.id);
  if (!pendingEditCoverChanged) {
    pendingEditCoverUrl = updated?.cover || null;
    const coverImg = document.getElementById('editCoverCurrentImg');
    if (coverImg) coverImg.src = pendingEditCoverUrl || '';
  }
  renderEditPhotosGrid(updated);
  showToast('Photos uploaded!');
}

/** Saves all edits from the Edit Album tab back to the database. */
async function saveAlbumEdits() {
  const sel   = document.getElementById('editAlbumSelect');
  const album = db.albums.find(a => a.id === sel?.value);
  if (!album) { showToast('No album selected.'); return; }

  const title    = document.getElementById('editAlbumName').value.trim() || album.name;
  const category = document.getElementById('editAlbumCategory').value;
  const date     = document.getElementById('editAlbumDate').value || null;

  const fields = { title, category_id: category, event_date: date };
  if (pendingEditCoverChanged) {
    fields.cover_url = pendingEditCoverUrl;
  }

  const res = await fetch('/api/edit', {
    method: 'PUT',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({
      entity: 'album',
      id: album.id,
      fields
    })
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) { showToast(data.error || 'Failed to save changes.'); return; }

  await loadDb();
  closeAdmin();
  showToast(`Album "${title}" saved!`);

  if (currentAlbumId === album.id) renderAlbumPage();
  if (document.getElementById('categoryPage').classList.contains('active')) renderAlbumsGrid();
  if (document.getElementById('homePage').classList.contains('active'))    { updateStats(); updateCounts(); }
}


/** Deletes the currently selected album from the database after confirmation. */
async function deleteAlbum() {
  const sel   = document.getElementById('editAlbumSelect');
  const album = db.albums.find(a => a.id === sel?.value);
  if (!album) return;
  if (!confirm(`Delete album "${album.name}"? This cannot be undone.`)) return;

  const res = await fetch('/api/delete', {
    method: 'DELETE',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ entity: 'album', id: album.id })
  });
  if (!res.ok) { showToast('Failed to delete album.'); return; }

  await loadDb();
  closeAdmin();
  showToast(`Album "${album.name}" deleted.`);
  showHome();
}

// -----------------------------------------------------------------------------
// SHARING — Copyable album links via URL hash routing
// -----------------------------------------------------------------------------

/** Shares the currently open album (calls shareAlbumById with currentAlbumId). */
function shareAlbum() {
  shareAlbumById(currentAlbumId);
}

/**
 * Copies a shareable URL for the given album to the clipboard.
 * URL format: https://ajbphotographs.com/#album/<albumId>
 *
 * @param {string} albumId - The album's unique ID
 */
function shareAlbumById(albumId) {
  const album = db.albums.find(a => a.id === albumId);
  if (!album) return;

  const url = `${location.origin}${location.pathname}#album/${albumId}`;

  if (navigator.clipboard) {
    navigator.clipboard.writeText(url).then(() => showToast('Album link copied to clipboard!'));
  } else {
    // Fallback for browsers without Clipboard API
    prompt('Copy this link:', url);
  }
}

// -----------------------------------------------------------------------------
// Album Downloading — Downloadable album zip 
// -----------------------------------------------------------------------------

/**
 * Triggers a ZIP download of a specific album.
 * @param {string} albumId - The album's unique ID
 */
function downloadAlbumById(albumId) {
  showToast('Preparing download, this may take a moment...');
  window.location.href = `/api/download-album?id=${albumId}`;
}

/** Downloads the currently open album */
function downloadAlbum() {
  downloadAlbumById(currentAlbumId);
}

/**
 * Handles URL hash changes for deep-linked album sharing.
 * Format: #album/<albumId>
 *
 * If the hash matches a known album ID, navigate directly to that album.
 * Otherwise, fall back to the home page.
 */
function handleHash(pushHistory = false) {
  const hash = location.hash;
  if (hash.startsWith('#album/')) {
    const albumId = hash.replace('#album/', '');
    const album   = db.albums.find(a => a.id === albumId);
    if (album) { showAlbum(albumId, pushHistory); return; }
  }
  else if (hash.startsWith('#')) {
    const category = hash.replace('#', '').replace(/\/.*/, '');
    const sub = hash.replace(/.*\//, '').replace(/%20/g," ");
    if (catMeta[category]) {
      if( (sub != hash) && sportsList.includes( sub ) ) {
      	showCategory(category, sub, pushHistory);
      } else {
      	showCategory(category, 'All', pushHistory);
      }
      return;
    }
  }
  showHome(pushHistory);
}

// Handle browser back/forward (popstate for pushState entries, hashchange for manual hash edits)
window.addEventListener('popstate', () => handleHash(false));
window.addEventListener('hashchange', () => handleHash(false));

// -----------------------------------------------------------------------------
// STATS — Live counters in the About section
// -----------------------------------------------------------------------------

/**
 * Updates the live stat counters in the About section:
 *   - Total album count
 *   - Total photo count across all albums
 */
function updateStats() {
  const total = db.albums.reduce((acc, a) => acc + (a.photos || []).length, 0);
  document.getElementById('stat-albums').textContent = db.albums.length;
  document.getElementById('stat-photos').textContent = total;
}

/**
 * Updates the album count label on each category card on the home page.
 * e.g. "Sports" shows "3 albums" based on current db state.
 */
function updateCounts() {
  ['sports', 'automotive', 'portraits', 'environmental', 'events'].forEach(cat => {
    const count = db.albums.filter(a => a.category === cat).length;
    const el    = document.getElementById(`${cat}-count`);
    if (el) el.textContent = `${count} album${count !== 1 ? 's' : ''}`;
  });
}

// -----------------------------------------------------------------------------
// TOAST NOTIFICATION
// -----------------------------------------------------------------------------

/**
 * Shows a temporary toast notification at the bottom of the screen.
 * Automatically hides after 3 seconds.
 *
 * @param {string} msg - The message to display in the toast
 */
function showToast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), 3000);
}

// -----------------------------------------------------------------------------
// BROKEN IMAGE HANDLER
// -----------------------------------------------------------------------------

/**
 * Listens for image load errors across the entire document (capture phase
 * so it fires before the error propagates to individual elements).
 *
 * When a /uploads/ image returns a 404, its container element is hidden
 * rather than leaving a broken placeholder visible to users.
 *
 * Note: This does NOT modify the database. It only hides the broken element
 * from the current DOM. Orphaned photo references remain in db.json and can
 * be cleaned up manually if needed.
 */
document.addEventListener('error', function(e) {
  if (e.target.tagName !== 'IMG') return;
  const src = e.target.getAttribute('src');
  if (!src || !src.startsWith('/uploads/')) return;

  // Hide the closest known container, or just the image itself
  const container = e.target.closest('.photo-item, .album-card, .upload-preview-item');
  if (container) {
    container.style.display = 'none';
    if (container.classList.contains('photo-item')) scheduleAlbumLayout();
  } else {
    e.target.style.display = 'none';
  }
}, true); // true = capture phase, ensures this fires for all images

// -----------------------------------------------------------------------------
// INITIALIZATION
// -----------------------------------------------------------------------------

/**
 * Application entry point — runs once when the page loads.
 *
 * Execution order:
 *   1. Load database from server
 *   2. Check if current visitor is on local network (for admin UI visibility)
 *   3. Initialize sport group visibility
 *   4. Handle URL hash for direct album links
 *   5. Show home page if no hash is present
 */
(async () => {
  // Step 1 — Hydrate db from server before rendering anything
  await loadDb();

  // Step 2 — Ask server if this visitor is on the local network & sync comment toggle
  const auth = await fetch('/api/is-admin').then(r => r.json());
  isAdmin = !!auth.admin;
  if (typeof auth.comments_enabled === 'boolean') commentsEnabled = auth.comments_enabled;

  if (!isAdmin) {
    // External visitor — hide static admin controls present at page load
    document.querySelectorAll('[onclick*="openAdmin"], [onclick*="Admin"], [data-admin-only]')
      .forEach(el => el.style.display = 'none');
  }

  // Step 3 — Initialize sport selector visibility based on default category
  toggleSportGroup();

  // Step 4 — Navigate to initial URL hash (falls back to home page and starts at top)
  handleHash(false);
})();