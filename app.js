// =============================================================================
// AJB Photographs — Front-End Application Logic
// =============================================================================

let db = { albums: [] };
let currentCategory        = 'sports';
let currentAlbumId         = null;
let currentSportFilter     = 'All';
let currentTagFilter       = 'All';
let currentAlbumSort       = 'date_taken_asc';
let currentPhotoTab        = 'upload';
let heroCarouselTimer      = null;
let heroCarouselIndex      = 0;
let heroCarouselOrientMode = null;
let lightboxImages         = [];
let lightboxPhotos         = [];
let lightboxIndex          = 0;
let pendingCoverFile           = null;
let pendingCoverPreviewUrl     = null;
let pendingEditCoverUrl        = null;
let pendingEditCoverFile       = null;
let pendingEditCoverPreviewUrl = null;
let pendingEditCoverDirty      = false;
let pendingPhotoFiles          = [];
let pendingImportFiles     = { json: null, csv: null };
let commentsEnabled        = true;
let isAdmin                = false;
let toastTimer             = null;
let albumLayoutRaf         = null;

const ENABLE_COMMENTS = true;
const CATEGORIES      = ['sports', 'automotive', 'portraits', 'environmental', 'events'];
const SPORTS_LIST     = [
  'All', 'Football', 'Soccer', 'Basketball', 'Baseball', 'Softball',
  'Volleyball', 'Track & Field', 'Swimming', 'Tennis', 'Rugby', 'Other',
];
const CAT_META = {
  sports:        { label: 'Sports Photography',        title: 'Action &amp; <em>Sports</em>' },
  automotive:    { label: 'Automotive Photography',    title: 'Cars &amp; <em>Automotive</em>' },
  portraits:     { label: 'Portrait Photography',      title: 'Portraits &amp; <em>People</em>' },
  environmental: { label: 'Environmental Photography', title: 'Nature &amp; <em>Environment</em>' },
  events:        { label: 'Events Photography',        title: 'Events &amp; <em>Gatherings</em>' },
};

const CAMERA_ICON_SVG  = '<svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>';
const COMMENT_ICON_SVG = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>';

// -----------------------------------------------------------------------------
// API & UTILITY HELPERS
// -----------------------------------------------------------------------------

const $ = id => document.getElementById(id);
const isCommentsEnabled = () => ENABLE_COMMENTS && commentsEnabled;

function escapeHtml(str) {
  return String(str ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

function revokeObjectUrlSafe(url) {
  if (url && url.startsWith('blob:')) URL.revokeObjectURL(url);
}

function getThumbUrl(url) {
  if (!url) return '';
  return url.startsWith('/uploads/') ? '/thumbs/' + url.slice('/uploads/'.length) : url;
}

function findPhotoById(photoId) {
  for (const alb of db.albums || []) {
    const found = (alb.photos || []).find(p => p.id === photoId);
    if (found) return found;
  }
  return null;
}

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

async function apiJson(url, options = {}) {
  const res  = await fetch(url, options);
  const data = await res.json().catch(() => ({}));
  return { ok: res.ok, status: res.status, data };
}

async function uploadFile(file, albumId = '') {
  const formData = new FormData();
  formData.append('photos', file);
  if (albumId) formData.append('album_id', albumId);
  return apiJson('/api/upload', { method: 'POST', body: formData });
}

async function loadDb() {
  const { ok, data } = await apiJson('/api/db');
  if (!ok) { showToast(data.error || 'Could not load portfolio data.'); return false; }
  db = data && Array.isArray(data.albums) ? data : { albums: [] };
  if (typeof db.comments_enabled === 'boolean') commentsEnabled = db.comments_enabled;
  renderHeroCarousel();
  return true;
}

async function withBusyButton(btnId, busyText, fn) {
  const btn = $(btnId);
  if (btn?.disabled) return;
  const prevText = btn ? btn.textContent : '';
  if (btn) {
    btn.disabled = true;
    if (busyText) btn.textContent = busyText;
  }
  try {
    return await fn();
  } finally {
    if (btn) {
      btn.disabled = false;
      if (busyText) btn.textContent = prevText;
    }
  }
}

function refreshActiveViews() {
  if (currentAlbumId) renderAlbumPage(false);
  if ($('categoryPage')?.classList.contains('active')) renderAlbumsGrid(false);
  if ($('homePage')?.classList.contains('active')) {
    updateStats();
    updateCounts();
  }
}

function showToast(msg) {
  const t = $('toast');
  if (!t) return;
  t.textContent = msg;
  t.classList.add('show');
  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => t.classList.remove('show'), 3000);
}

// -----------------------------------------------------------------------------
// NAVIGATION & SPA ROUTING
// -----------------------------------------------------------------------------

if ('scrollRestoration' in history) history.scrollRestoration = 'manual';

window.addEventListener('scroll', () => {
  $('navbar')?.classList.toggle('scrolled', window.scrollY > 20);
});

function toggleMobile() {
  const nav = $('mobileNav');
  if (!nav) return;
  const open = nav.classList.toggle('open');
  nav.setAttribute('aria-hidden', String(!open));
}

function setRouteHash(hash, push = true) {
  if (location.hash === hash) return;
  if (push) history.pushState(null, '', hash);
  else      history.replaceState(null, '', hash);
}

function scrollPageToTop() {
  window.scrollTo({ top: 0, left: 0, behavior: 'instant' });
}

function setActivePage(activeId) {
  if ($('lightbox')?.classList.contains('open')) closeLightbox();
  document.querySelectorAll('.page').forEach(p => {
    const isActive = p.id === activeId;
    p.classList.toggle('active', isActive);
    p.setAttribute('aria-hidden', String(!isActive));
  });
}

function showHome(pushHistory = true, scrollTop = true) {
  currentAlbumId = null;
  setActivePage('homePage');
  if (pushHistory && location.hash && location.hash !== '#') setRouteHash('#', true);
  updateStats();
  updateCounts();
  if (scrollTop) scrollPageToTop();
}

function navigateToSection(sectionId) {
  const onHome = $('homePage')?.classList.contains('active');
  if (!onHome) showHome(false, false);
  setRouteHash(`#${sectionId}`, true);
  requestAnimationFrame(() => {
    $(sectionId)?.scrollIntoView({ behavior: 'smooth' });
  });
}

function showCategory(cat, sportFilter = 'All', pushHistory = true, tagFilter = 'All') {
  if (!CAT_META[cat]) { showHome(pushHistory); return; }
  currentAlbumId     = null;
  currentCategory    = cat;
  currentSportFilter = sportFilter;
  currentTagFilter   = tagFilter;
  setActivePage('categoryPage');
  renderCategoryPage(pushHistory);
  scrollPageToTop();
}

function showAlbum(albumId, pushHistory = true) {
  const albumPage = $('albumPage');
  const sameAlbum = albumPage?.classList.contains('active') && currentAlbumId === albumId;
  currentAlbumId  = albumId;
  if (!sameAlbum) currentAlbumSort = 'date_taken_asc';
  setActivePage('albumPage');
  renderAlbumPage(pushHistory);
  if (!sameAlbum) scrollPageToTop();
}

function handleHash(pushHistory = false) {
  const hash = location.hash;
  if (hash.startsWith('#album/')) {
    const albumId = hash.slice('#album/'.length);
    if ((db.albums || []).some(a => a.id === albumId)) {
      showAlbum(albumId, pushHistory);
      return;
    }
  } else if (hash === '#work' || hash === '#about' || hash === '#contact') {
    showHome(false, false);
    requestAnimationFrame(() => $(hash.slice(1))?.scrollIntoView({ behavior: 'smooth' }));
    return;
  } else if (hash.startsWith('#') && hash.length > 1) {
    const clean = hash.slice(1);
    const [cat, rawSub] = clean.split('/', 2);
    let sub = 'All';
    if (rawSub) {
      try { sub = decodeURIComponent(rawSub); } catch { sub = rawSub; }
    }
    if (CAT_META[cat]) {
      const validSports = getSportOptions();
      showCategory(cat, validSports.includes(sub) ? sub : 'All', pushHistory);
      return;
    }
  }
  showHome(pushHistory);
}

window.addEventListener('popstate',   () => handleHash(false));
window.addEventListener('hashchange', () => handleHash(false));

function handleContactSubmit(e) {
  e.preventDefault();
  e.target.reset();
  showToast('Message received! Please email contact.ajbphotography@gmail.com for fastest response.');
}

// -----------------------------------------------------------------------------
// CATEGORY PAGE & ALBUMS GRID
// -----------------------------------------------------------------------------

function getSportOptions() {
  const seen = new Set(SPORTS_LIST);
  const extra = [];
  for (const alb of db.albums || []) {
    const sp = String(alb.sport || '').trim();
    if (sp && !seen.has(sp)) {
      seen.add(sp);
      extra.push(sp);
    }
  }
  return extra.length ? [...SPORTS_LIST, ...extra] : SPORTS_LIST;
}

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

function syncClearFilterBtn() {
  const btn = $('clearAlbumFiltersBtn');
  if (!btn) return;
  const active = (currentCategory === 'sports' && currentSportFilter !== 'All') || currentTagFilter !== 'All';
  btn.style.display = active ? '' : 'none';
}

function renderCategoryPage(pushHistory = true) {
  const meta = CAT_META[currentCategory] || CAT_META.sports;
  $('cat-breadcrumb').textContent = meta.label;
  $('cat-label').textContent      = meta.label;
  $('cat-title').innerHTML        = meta.title;

  const sportSel = $('albumSportFilter');
  if (sportSel) {
    if (currentCategory === 'sports') {
      const sportOpts = getSportOptions();
      sportSel.style.display = '';
      sportSel.innerHTML = sportOpts.map(s =>
        `<option value="${escapeHtml(s)}">${s === 'All' ? 'All Sports' : escapeHtml(s)}</option>`
      ).join('');
      sportSel.value     = sportOpts.includes(currentSportFilter) ? currentSportFilter : 'All';
      currentSportFilter = sportSel.value;
    } else {
      sportSel.style.display = 'none';
      currentSportFilter     = 'All';
    }
  }

  const tagSel = $('albumTagFilter');
  if (tagSel) {
    const tagOpts = getCategoryTagOptions(currentCategory);
    tagSel.innerHTML = ['<option value="All">All Tags</option>']
      .concat(tagOpts.map(t => `<option value="${escapeHtml(t)}">${escapeHtml(t)}</option>`))
      .join('');
    tagSel.value     = tagOpts.find(t => t.toLowerCase() === String(currentTagFilter || '').toLowerCase()) || 'All';
    currentTagFilter = tagSel.value;
  }

  syncClearFilterBtn();
  renderAlbumsGrid(pushHistory);
}

function onAlbumFilterChange() {
  const sportSel = $('albumSportFilter');
  const tagSel   = $('albumTagFilter');
  currentSportFilter = (currentCategory === 'sports' && sportSel) ? (sportSel.value || 'All') : 'All';
  currentTagFilter   = tagSel ? (tagSel.value || 'All') : 'All';
  syncClearFilterBtn();
  renderAlbumsGrid(true);
}

function clearAlbumFilters() {
  currentSportFilter = 'All';
  currentTagFilter   = 'All';
  if ($('albumSportFilter')) $('albumSportFilter').value = 'All';
  if ($('albumTagFilter'))   $('albumTagFilter').value   = 'All';
  syncClearFilterBtn();
  renderAlbumsGrid(true);
}

function renderAlbumsGrid(pushHistory = true) {
  let subStr = '';
  let albums = (db.albums || []).filter(a => a.category === currentCategory);

  if (currentCategory === 'sports' && currentSportFilter !== 'All') {
    albums = albums.filter(a => a.sport === currentSportFilter);
    subStr = '/' + encodeURIComponent(currentSportFilter);
  }
  if (currentTagFilter !== 'All') {
    const tagNeedle = currentTagFilter.toLowerCase();
    albums = albums.filter(a => (a.tags || []).some(t => String(t).trim().toLowerCase() === tagNeedle));
  }

  setRouteHash('#' + currentCategory + subStr, pushHistory);
  albums.sort((a, b) => (b.date || '').localeCompare(a.date || ''));

  $('albums-count').textContent = `${albums.length} album${albums.length !== 1 ? 's' : ''}`;
  const grid = $('albumsGrid');

  if (albums.length === 0) {
    const emptyMsg = (currentSportFilter !== 'All' || currentTagFilter !== 'All')
      ? 'No albums match the selected filters.'
      : 'No albums yet.';
    grid.innerHTML = `<div class="empty-state"><div class="empty-state-icon">${CAMERA_ICON_SVG}</div><p class="empty-state-text">${emptyMsg}</p></div>`;
    return;
  }

  grid.innerHTML = albums.map(a => {
    const safeId  = escapeHtml(a.id);
    const thumb   = a.cover || '';
    const count   = (a.photos || []).length;
    const dateStr = a.date
      ? new Date(a.date + 'T12:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'short', day: 'numeric' })
      : '';
    const tags = (a.tags || []).slice(0, 3).map(t => `<span class="album-tag">${escapeHtml(t)}</span>`).join('');

    return `
      <div class="album-card" onclick="showAlbum('${safeId}')">
        <div class="album-thumb">
          ${thumb
            ? `<img src="${escapeHtml(getThumbUrl(thumb))}" alt="${escapeHtml(a.name)}" loading="lazy">`
            : `<div class="album-thumb-placeholder">${CAMERA_ICON_SVG}</div>`}
          <span class="album-thumb-count">${count} photo${count !== 1 ? 's' : ''}</span>
        </div>
        <div class="album-info">
          <div class="album-title">${escapeHtml(a.name)}</div>
          <div class="album-meta">
            ${a.sport ? `<span>${escapeHtml(a.sport)}</span>` : ''}
            ${dateStr ? `<span>${escapeHtml(dateStr)}</span>` : ''}
          </div>
          ${tags ? `<div class="album-tags-row">${tags}</div>` : ''}
          <div class="album-actions">
            <button type="button" class="btn-sm btn-share" onclick="event.stopPropagation();shareAlbumById('${safeId}')">Share</button>
            <button type="button" class="btn-sm btn-edit-album" data-admin-only="true" onclick="event.stopPropagation();openAdminEditAlbum('${safeId}')">Edit</button>
            <button type="button" class="btn-sm btn-view">View Album →</button>
          </div>
        </div>
      </div>`;
  }).join('');
}

// -----------------------------------------------------------------------------
// ALBUM PAGE & JUSTIFIED PHOTO GRID
// -----------------------------------------------------------------------------

function renderAlbumPage(pushHistory = true) {
  const album = (db.albums || []).find(a => a.id === currentAlbumId);
  if (!album) { showHome(pushHistory); return; }

  const catLabel  = CAT_META[album.category]?.label || album.category;
  const safeName  = escapeHtml(album.name);
  setRouteHash(`#album/${currentAlbumId}`, pushHistory);

  $('albumBreadcrumb').innerHTML = `
    <a href="#" onclick="event.preventDefault();showHome()">Home</a> ›
    <a href="#${escapeHtml(album.category)}" onclick="event.preventDefault();showCategory('${escapeHtml(album.category)}')">${escapeHtml(catLabel)}</a> ›
    <span>${safeName}</span>`;

  $('albumPageTitle').innerHTML = safeName.replace(/(.+)( .+)$/, '$1<em>$2</em>');
  $('albumTagDisplay').textContent  = album.sport || album.category;
  $('albumDateDisplay').textContent = album.date
    ? new Date(album.date + 'T12:00:00').toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' })
    : '';

  const sortSel = $('albumPhotoSort');
  if (sortSel) sortSel.value = currentAlbumSort;
  renderPhotosGrid(album);
}

function changeAlbumSort(sortKey) {
  currentAlbumSort = sortKey || 'date_taken_asc';
  const album = (db.albums || []).find(a => a.id === currentAlbumId);
  if (album) renderPhotosGrid(album);
}

function sortAlbumPhotos(photos, sortKey = 'date_taken_asc') {
  const takenTs = p => p.metadata?.date_taken ?? p.upload_date ?? 0;
  const cmpName = (a, b) => (a.file_name || '').localeCompare(b.file_name || '', undefined, { numeric: true, sensitivity: 'base' });
  return [...photos].sort((a, b) => {
    switch (sortKey) {
      case 'date_taken_desc':  return (takenTs(b) - takenTs(a)) || ((b.upload_date || 0) - (a.upload_date || 0)) || cmpName(b, a);
      case 'upload_date_desc': return ((b.upload_date || 0) - (a.upload_date || 0)) || cmpName(b, a);
      case 'upload_date_asc':  return ((a.upload_date || 0) - (b.upload_date || 0)) || cmpName(a, b);
      case 'likes_desc':       return ((b.like_count || 0) - (a.like_count || 0)) || (takenTs(a) - takenTs(b)) || cmpName(a, b);
      case 'downloads_desc':   return ((b.dl_count || 0) - (a.dl_count || 0)) || (takenTs(a) - takenTs(b)) || cmpName(a, b);
      case 'name_asc':         return cmpName(a, b);
      default:                 return (takenTs(a) - takenTs(b)) || ((a.upload_date || 0) - (b.upload_date || 0)) || cmpName(a, b);
    }
  });
}

function renderPhotosGrid(album) {
  const grid   = $('albumPhotosGrid');
  const photos = sortAlbumPhotos(album.photos || [], currentAlbumSort);

  const countEl = $('albumPhotoCount');
  if (countEl) countEl.textContent = `${photos.length} photo${photos.length !== 1 ? 's' : ''}`;

  if (photos.length === 0) {
    grid.innerHTML = `<div class="empty-state"><div class="empty-state-icon">${CAMERA_ICON_SVG}</div><p class="empty-state-text">No photos in this album yet.</p></div>`;
    lightboxPhotos = [];
    lightboxImages = [];
    return;
  }

  lightboxPhotos = photos;
  lightboxImages = photos.map(p => p.url);
  const likedSet     = getLikedPhotoSet();
  const showComments = isCommentsEnabled();

  grid.innerHTML = photos.map((p, i) => {
    const pid   = escapeHtml(p.id);
    const liked = likedSet.has(p.id);
    const rightStats = [];
    if (isAdmin)      rightStats.push(`<span id="tile-dl-count-${pid}" title="Downloads">↓ ${p.dl_count || 0}</span>`);
    if (showComments) rightStats.push(`<span id="tile-cmt-count-${pid}" class="photo-stat-comments" title="Comments">${COMMENT_ICON_SVG} ${p.comment_count || 0}</span>`);
    return `
      <div class="photo-item" data-ratio="${p._ratio || (4 / 3)}" onclick="openLightbox(${i})">
        <img src="${escapeHtml(getThumbUrl(p.url))}" alt="${escapeHtml(p.file_name || `Photo ${i + 1}`)}" loading="lazy" onload="onAlbumPhotoLoad(this, '${pid}')">
        <div class="photo-item-stats">
          <span class="photo-stat-group">
            <button type="button" class="photo-like-btn ${liked ? 'liked' : ''}" id="tile-like-${pid}"
                    onclick="event.stopPropagation();togglePhotoLike('${pid}')" title="Like photo">
              <span>${liked ? '♥' : '♡'}</span>
              <span id="tile-like-count-${pid}">${p.like_count || 0}</span>
            </button>
          </span>
          ${rightStats.length ? `<span class="photo-stat-group">${rightStats.join('')}</span>` : ''}
        </div>
      </div>`;
  }).join('');

  layoutAlbumRows();
}

function scheduleAlbumLayout() {
  if (albumLayoutRaf !== null) return;
  albumLayoutRaf = requestAnimationFrame(() => {
    albumLayoutRaf = null;
    layoutAlbumRows();
  });
}

function onAlbumPhotoLoad(imgEl, photoId) {
  if (!imgEl.naturalWidth || !imgEl.naturalHeight) return;
  const ratio = imgEl.naturalWidth / imgEl.naturalHeight;
  const photo = findPhotoById(photoId);
  if (photo) photo._ratio = ratio;

  const tile = imgEl.closest('.photo-item');
  if (!tile) return;
  const prev = parseFloat(tile.dataset.ratio);
  tile.dataset.ratio = String(ratio);
  if (!Number.isFinite(prev) || Math.abs(prev - ratio) > 0.01) scheduleAlbumLayout();
}

function layoutAlbumRows() {
  const grid = $('albumPhotosGrid');
  if (!grid || !$('albumPage')?.classList.contains('active')) return;
  const containerWidth = Math.floor(grid.clientWidth);
  if (containerWidth <= 0) return;

  const items = Array.from(grid.querySelectorAll('.photo-item')).filter(el => el.style.display !== 'none');
  if (!items.length) return;

  const gap     = 6;
  const targetH = containerWidth >= 900 ? 260 : (containerWidth >= 600 ? 210 : 170);

  const flushRow = (row, isLastRow) => {
    const n         = row.length;
    const available = containerWidth - gap * (n - 1);
    const ratioSum  = row.reduce((s, r) => s + r.ratio, 0);
    if (ratioSum <= 0 || available <= 0) return;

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

  let currentRow = [];
  let rowRatioSum = 0;
  for (const el of items) {
    const raw   = parseFloat(el.dataset.ratio);
    const ratio = Number.isFinite(raw) && raw > 0 ? Math.min(3.2, Math.max(0.35, raw)) : (4 / 3);
    currentRow.push({ el, ratio });
    rowRatioSum += ratio;
    if (rowRatioSum * targetH + gap * (currentRow.length - 1) >= containerWidth) {
      flushRow(currentRow, false);
      currentRow  = [];
      rowRatioSum = 0;
    }
  }
  if (currentRow.length > 0) flushRow(currentRow, true);
}

window.addEventListener('resize', scheduleAlbumLayout);

// -----------------------------------------------------------------------------
// LIGHTBOX, EXIF, LIKES, DOWNLOADS & COMMENTS
// -----------------------------------------------------------------------------

function openLightbox(index) {
  lightboxIndex = index;
  toggleLightboxComments(false);
  updateLightbox();
  const lb = $('lightbox');
  lb.classList.add('open');
  lb.setAttribute('aria-hidden', 'false');
  document.body.style.overflow = 'hidden';
}

function renderLightboxExif(meta) {
  const el = $('lightboxExif');
  if (!el) return;
  if (!meta) { el.innerHTML = '<span class="lightbox-exif-empty">No EXIF data available</span>'; return; }

  const parts = [];
  if (meta.camera)        parts.push(escapeHtml(meta.camera));
  if (meta.lens)          parts.push(escapeHtml(meta.lens));
  if (meta.focal_length)  parts.push(`${meta.focal_length}mm`);
  if (meta.aperture)      parts.push(escapeHtml(meta.aperture));
  if (meta.shutter_speed) parts.push(escapeHtml(meta.shutter_speed));
  if (meta.iso)           parts.push(`ISO ${meta.iso}`);
  if (meta.exposure)      parts.push(escapeHtml(meta.exposure));

  el.innerHTML = parts.length
    ? `<span class="lightbox-exif-field">${parts.join(' / ')}</span>`
    : '<span class="lightbox-exif-empty">No EXIF data available</span>';
}

function syncPhotoStatBadges(photo) {
  if (!photo) return;
  const liked        = getLikedPhotoSet().has(photo.id);
  const likes        = photo.like_count || 0;
  const dls          = photo.dl_count || 0;
  const cmts         = photo.comment_count || 0;
  const showComments = isCommentsEnabled();

  const tileLikeBtn = $(`tile-like-${photo.id}`);
  if (tileLikeBtn) {
    tileLikeBtn.classList.toggle('liked', liked);
    tileLikeBtn.querySelector('span').textContent = liked ? '♥' : '♡';
  }
  if ($(`tile-like-count-${photo.id}`)) $(`tile-like-count-${photo.id}`).textContent = likes;
  if ($(`tile-dl-count-${photo.id}`))   $(`tile-dl-count-${photo.id}`).textContent   = `↓ ${dls}`;
  if ($(`tile-cmt-count-${photo.id}`))  $(`tile-cmt-count-${photo.id}`).innerHTML    = `${COMMENT_ICON_SVG} ${cmts}`;

  if (lightboxPhotos[lightboxIndex]?.id !== photo.id) return;

  $('lightboxLikeBtn')?.classList.toggle('liked', liked);
  if ($('lightboxLikeIcon'))  $('lightboxLikeIcon').textContent  = liked ? '♥' : '♡';
  if ($('lightboxLikeCount')) $('lightboxLikeCount').textContent = likes;
  if ($('lightboxDlCount')) {
    $('lightboxDlCount').style.display = isAdmin ? '' : 'none';
    $('lightboxDlCount').textContent   = dls;
  }
  if ($('lightboxCommentToggle')) $('lightboxCommentToggle').style.display = showComments ? '' : 'none';
  if (!showComments) $('lightboxCommentsPanel')?.classList.remove('open');
  if ($('lightboxCommentCount'))       $('lightboxCommentCount').textContent       = cmts;
  if ($('lightboxCommentsPanelCount')) $('lightboxCommentsPanelCount').textContent = cmts;
}

function updateLightbox() {
  const photo = lightboxPhotos[lightboxIndex];
  const url   = photo ? photo.url : lightboxImages[lightboxIndex];
  const img   = $('lightboxImg');
  const wrap  = $('lightboxImgWrap');
  if (img) {
    img.onload = () => wrap?.classList.remove('is-loading');
    img.onerror = () => wrap?.classList.remove('is-loading');
    if (url) {
      if (img.getAttribute('src') !== url) {
        wrap?.classList.add('is-loading');
        img.src = url;
      }
      if (img.complete && img.naturalWidth > 0) wrap?.classList.remove('is-loading');
    } else {
      wrap?.classList.remove('is-loading');
      img.removeAttribute('src');
    }
  }
  $('lightboxCaption').textContent = `${lightboxIndex + 1} / ${lightboxImages.length}`;

  const dl    = $('lightboxDownload');
  dl.href     = url || '#';
  dl.download = photo?.file_name || `ajb_photo_${lightboxIndex + 1}.jpg`;

  renderLightboxExif(photo?.metadata);
  syncPhotoStatBadges(photo);

  if (isCommentsEnabled() && $('lightboxCommentsPanel')?.classList.contains('open') && photo) {
    loadPhotoComments(photo.id);
  }
}

function closeLightbox() {
  const lb = $('lightbox');
  lb.classList.remove('open');
  lb.setAttribute('aria-hidden', 'true');
  $('lightboxImgWrap')?.classList.remove('is-loading');
  $('lightboxImg')?.removeAttribute('src');
  toggleLightboxComments(false);
  document.body.style.overflow = '';
}

function lightboxNav(dir) {
  if (!lightboxImages.length) return;
  lightboxIndex = (lightboxIndex + dir + lightboxImages.length) % lightboxImages.length;
  updateLightbox();
}

async function togglePhotoLike(photoId) {
  const likedSet = getLikedPhotoSet();
  const isLiked  = likedSet.has(photoId);
  const { ok, data } = await apiJson('/api/interact', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ image_id: photoId, action: isLiked ? 'unlike' : 'like' }),
  });
  if (!ok) { showToast(data.error || 'Could not update like.'); return; }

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

function toggleLightboxLike() {
  const photo = lightboxPhotos[lightboxIndex];
  if (photo) togglePhotoLike(photo.id);
}

async function trackPhotoDownload() {
  const photo = lightboxPhotos[lightboxIndex];
  if (!photo) return;
  try {
    const { ok, data } = await apiJson('/api/interact', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ image_id: photo.id, action: 'download' }),
    });
    if (ok) {
      photo.dl_count = data.dl_count;
      syncPhotoStatBadges(photo);
    }
  } catch { /* download should proceed even if tracking fails */ }
}

function toggleLightboxComments(forceState) {
  const panel = $('lightboxCommentsPanel');
  if (!panel) return;
  if (!isCommentsEnabled()) { panel.classList.remove('open'); return; }
  const open  = typeof forceState === 'boolean' ? forceState : !panel.classList.contains('open');
  panel.classList.toggle('open', open);
  const photo = lightboxPhotos[lightboxIndex];
  if (open && photo) loadPhotoComments(photo.id);
}

async function loadPhotoComments(photoId) {
  if (!isCommentsEnabled()) return;
  const list = $('lightboxCommentsList');
  if (!list) return;
  list.innerHTML = '<p class="lightbox-comment-empty">Loading comments…</p>';

  const { ok, data } = await apiJson(`/api/comments?image_id=${encodeURIComponent(photoId)}`);
  if (!ok) { list.innerHTML = '<p class="lightbox-comment-empty">Could not load comments.</p>'; return; }

  const comments = data.comments || [];
  const photo    = findPhotoById(photoId);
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
    const cid = escapeHtml(c.comment_id);
    return `
      <div class="lightbox-comment-item" id="comment-${cid}">
        <div class="lightbox-comment-meta">
          <strong>${escapeHtml(c.author_name || 'Guest')}</strong>
          <span>
            <span class="lightbox-comment-date">${escapeHtml(dt)}</span>
            ${isAdmin ? `<button type="button" class="lightbox-comment-del" onclick="deleteLightboxComment('${cid}','${escapeHtml(photoId)}')" title="Delete comment">✕</button>` : ''}
          </span>
        </div>
        <div class="lightbox-comment-body">${escapeHtml(c.body)}</div>
      </div>`;
  }).join('');
}

async function submitLightboxComment(e) {
  e.preventDefault();
  if (!isCommentsEnabled()) return;
  const photo = lightboxPhotos[lightboxIndex];
  if (!photo) return;

  const authorEl = $('commentAuthorInput');
  const bodyEl   = $('commentBodyInput');
  const body     = bodyEl.value.trim();
  if (!body) return;

  await withBusyButton('lightboxCommentSubmitBtn', '…', async () => {
    const { ok, data } = await apiJson('/api/comments', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ image_id: photo.id, author_name: authorEl.value.trim(), body }),
    });
    if (!ok) { showToast(data.error || 'Failed to post comment.'); return; }

    bodyEl.value = '';
    photo.comment_count = data.comment_count ?? ((photo.comment_count || 0) + 1);
    syncPhotoStatBadges(photo);
    await loadPhotoComments(photo.id);
  });
}

async function deleteLightboxComment(commentId, photoId) {
  const { ok } = await apiJson(`/api/comments?id=${encodeURIComponent(commentId)}`, { method: 'DELETE' });
  if (!ok) { showToast('Failed to delete comment.'); return; }
  await loadPhotoComments(photoId);
  showToast('Comment deleted.');
}

document.addEventListener('keydown', e => {
  const heroModal = $('heroCarouselModal');
  if (e.key === 'Escape' && heroModal?.classList.contains('open')) {
    closeHeroCarouselAdmin();
    return;
  }
  if (!$('lightbox')?.classList.contains('open')) return;
  if (e.key === 'Escape') { closeLightbox(); return; }
  if (['INPUT', 'TEXTAREA', 'SELECT'].includes(e.target?.tagName)) return;
  if (e.key === 'ArrowRight') lightboxNav(1);
  if (e.key === 'ArrowLeft')  lightboxNav(-1);
});

$('lightbox')?.addEventListener('click', e => {
  if (e.target === $('lightbox') || e.target.classList.contains('lightbox-main')) closeLightbox();
});

// -----------------------------------------------------------------------------
// HOME BACKGROUND CAROUSEL & ADMIN MODAL
// -----------------------------------------------------------------------------

function isHeroPortraitViewport() {
  if (typeof window.matchMedia === 'function') {
    const mq = window.matchMedia('(orientation: portrait)');
    if (mq && typeof mq.matches === 'boolean') return mq.matches;
  }
  return (window.innerHeight || 0) > (window.innerWidth || 0);
}

function heroFocusToCssPos(focus, isPortraitViewport = false) {
  if (focus === 'top')    return 'center top';
  if (focus === 'bottom') return 'center bottom';
  if (focus === 'center') return 'center center';
  return isPortraitViewport ? 'center 30%' : 'center center';
}

function renderHeroCarousel() {
  const hero  = $('hero');
  const track = $('heroCarouselTrack');
  if (!hero || !track) return;

  if (heroCarouselTimer) {
    clearInterval(heroCarouselTimer);
    heroCarouselTimer = null;
  }

  const portrait = isHeroPortraitViewport();
  heroCarouselOrientMode = portrait ? 'portrait' : 'landscape';
  hero.classList.toggle('hero--portrait', portrait);
  hero.classList.toggle('hero--landscape', !portrait);

  const cfg   = db.hero_carousel || {};
  const raw   = portrait
    ? (cfg.portrait_items?.length ? cfg.portrait_items : (cfg.portrait_images || []))
    : (cfg.landscape_items?.length ? cfg.landscape_items : (cfg.landscape_images || cfg.images || []));
  const items = raw.map(s => (typeof s === 'string' ? { url: s, focus: null } : s)).filter(s => s && s.url);

  if (!cfg.enabled || items.length === 0) {
    hero.classList.remove('hero--carousel');
    track.innerHTML = '';
    return;
  }

  hero.classList.add('hero--carousel');
  heroCarouselIndex = 0;
  track.innerHTML = items.map((slide, idx) => {
    const pos = heroFocusToCssPos(slide.focus, portrait);
    return `<div class="hero-carousel-slide ${idx === 0 ? 'active' : ''}" style="background-image:url('${escapeHtml(slide.url)}');background-position:${pos}"></div>`;
  }).join('');

  if (items.length > 1) {
    heroCarouselTimer = setInterval(() => {
      const slides = track.querySelectorAll('.hero-carousel-slide');
      if (slides.length < 2) return;
      slides[heroCarouselIndex]?.classList.remove('active');
      heroCarouselIndex = (heroCarouselIndex + 1) % slides.length;
      slides[heroCarouselIndex]?.classList.add('active');
    }, 5500);
  }
}

function handleHeroOrientationChange() {
  const nextMode = isHeroPortraitViewport() ? 'portrait' : 'landscape';
  if (nextMode !== heroCarouselOrientMode) renderHeroCarousel();
}

if (typeof window.matchMedia === 'function') {
  const mqPortrait = window.matchMedia('(orientation: portrait)');
  if (mqPortrait?.addEventListener) mqPortrait.addEventListener('change', handleHeroOrientationChange);
  else if (mqPortrait?.addListener) mqPortrait.addListener(handleHeroOrientationChange);
}
window.addEventListener('resize', handleHeroOrientationChange);

async function sendHeroCarouselAction(payload) {
  const { ok, status, data } = await apiJson('/api/hero-carousel', {
    method: 'POST',
    headers: { 'Content-Type': 'text/plain' },
    body: JSON.stringify(payload),
  });
  if (!ok) { showToast(data.error || `Carousel update failed (${status}).`); return false; }
  await loadDb();
  renderHeroCarouselAdminModal();
  return true;
}

function openHeroCarouselAdmin() {
  const modal = $('heroCarouselModal');
  if (!modal) return;
  modal.classList.add('open');
  modal.setAttribute('aria-hidden', 'false');
  document.body.style.overflow = 'hidden';
  renderHeroCarouselAdminModal();
  if (!db.hero_carousel) {
    loadDb().then(() => { if (modal.classList.contains('open')) renderHeroCarouselAdminModal(); }).catch(() => {});
  }
}

function closeHeroCarouselAdmin() {
  const modal = $('heroCarouselModal');
  if (!modal) return;
  modal.classList.remove('open');
  modal.setAttribute('aria-hidden', 'true');
  document.body.style.overflow = '';
}

function buildHeroCardRoleButtons({ source, id, url, currentRole, isCover, viewMode }) {
  const safeId  = escapeHtml(id || '');
  const safeUrl = escapeHtml(url || '');
  const eff     = currentRole || '';
  const btn = (roleVal, label) => `<button type="button" class="hero-role-btn ${eff === roleVal ? 'active' : ''}" data-source="${source}" data-id="${safeId}" data-url="${safeUrl}" onclick="setHeroCarouselItemTag(this.dataset.source, this.dataset.id, this.dataset.url, '${roleVal}')">${label}</button>`;
  const offRole  = isCover ? 'excluded' : 'none';
  const offLabel = isCover ? 'Exclude' : 'Off';
  return viewMode === 'picker'
    ? [btn('landscape', 'Landscape'), btn('portrait', 'Portrait'), btn('both', 'Both'), btn(offRole, offLabel)].join('')
    : [btn('landscape', 'L'), btn('portrait', 'P'), btn('both', 'Both')].join('');
}

function buildHeroCardFocusButtons(source, id, url, currentFocus) {
  const safeId  = escapeHtml(id || '');
  const safeUrl = escapeHtml(url || '');
  const active  = currentFocus || 'center';
  const fBtn = (val, label) => `<button type="button" class="hero-role-btn ${active === val ? 'active' : ''}" data-source="${source}" data-id="${safeId}" data-url="${safeUrl}" onclick="setHeroCarouselItemFocus(this.dataset.source, this.dataset.id, this.dataset.url, '${val}')">${label}</button>`;
  return `<div class="hero-card-focus-row"><span class="hero-focus-label">Crop:</span>${fBtn('top', 'Top')}${fBtn('center', 'Center')}${fBtn('bottom', 'Bottom')}</div>`;
}

function renderHeroSlideListGrid(gridEl, countEl, items, viewKey, emptyMsg) {
  if (countEl) countEl.textContent = `(${items.length})`;
  if (!gridEl) return;
  if (!items.length) {
    gridEl.innerHTML = `<p style="color:var(--muted);font-size:0.78rem;grid-column:1/-1;padding:0.4rem 0;">${escapeHtml(emptyMsg)}</p>`;
    return;
  }
  gridEl.innerHTML = items.map(item => {
    const url     = typeof item === 'string' ? item : item.url;
    const source  = typeof item === 'string' ? 'cover' : (item.source || 'cover');
    const role    = typeof item === 'string' ? viewKey : (item.role || viewKey);
    const focus   = typeof item === 'string' ? 'center' : (item.focus || 'center');
    const pos     = heroFocusToCssPos(focus, viewKey === 'portrait');
    const id      = source === 'photo' ? (item.image_id || '') : (item.album_id || '');
    const orient  = typeof item === 'object' && item.orientation ? (item.orientation === 'portrait' ? 'Portrait' : 'Landscape') : '';
    const srcTag  = source === 'manual' ? 'Custom' : (source === 'photo' ? 'Photo' : 'Cover');
    const title   = item.album_name ? `${item.album_name} (${srcTag})` : srcTag;
    return `
      <div class="hero-card" title="${escapeHtml(title)}">
        <img src="${escapeHtml(getThumbUrl(url))}" alt="" style="object-position:${pos}">
        <span class="hero-orient-badge">${orient ? `${srcTag} · ${orient}` : srcTag}</span>
        <button type="button" class="hero-card-remove"
                data-source="${source}" data-id="${escapeHtml(id)}" data-url="${escapeHtml(url)}" data-role="${escapeHtml(role)}"
                onclick="removeHeroCarouselSlide(this.dataset.source, this.dataset.id, this.dataset.url, this.dataset.role, '${viewKey}')"
                title="Remove from ${viewKey}">✕</button>
        <div class="hero-card-meta">
          ${buildHeroCardRoleButtons({ source, id, url, currentRole: role, isCover: source === 'cover', viewMode: 'slide' })}
          ${buildHeroCardFocusButtons(source, id, url, focus)}
        </div>
      </div>`;
  }).join('');
}

function renderHeroCarouselAdminModal() {
  const cfg    = db.hero_carousel || { enabled: true, excluded_covers: [], manual_items: [], landscape_items: [], portrait_items: [], excluded_items: [] };
  const toggle = $('heroCarouselEnabledToggle');
  if (toggle) toggle.checked = cfg.enabled !== false;

  const landscapeItems = Array.isArray(cfg.landscape_items)
    ? cfg.landscape_items
    : (cfg.images || []).map(u => ({ url: u, source: 'cover', role: 'landscape' }));
  const portraitItems = Array.isArray(cfg.portrait_items) ? cfg.portrait_items : [];

  renderHeroSlideListGrid($('heroCarouselLandscapeGrid'), $('heroCarouselLandscapeCount'), landscapeItems, 'landscape', 'No desktop landscape images active yet.');
  renderHeroSlideListGrid($('heroCarouselPortraitGrid'),  $('heroCarouselPortraitCount'),  portraitItems,  'portrait',  'No portrait images tagged yet. Mobile/portrait view shows the cyan gradient until you assign Portrait below.');

  const pickerSel = $('heroPickerAlbumSelect');
  if (pickerSel) {
    const prevVal = pickerSel.value || '__covers__';
    pickerSel.innerHTML = ['<option value="__covers__">All Album Covers</option>']
      .concat((db.albums || []).map(a => `<option value="${escapeHtml(a.id)}">${escapeHtml(a.name)} (${(a.photos || []).length})</option>`))
      .join('');
    pickerSel.value = (prevVal === '__covers__' || (db.albums || []).some(a => a.id === prevVal)) ? prevVal : '__covers__';
  }
  renderHeroCarouselPicker();

  const excluded = Array.isArray(cfg.excluded_items) ? cfg.excluded_items : (cfg.excluded_covers || []).map(u => ({ url: u, album_id: '', source: 'cover' }));
  const exWrap   = $('heroCarouselExcludedWrap');
  const exGrid   = $('heroCarouselExcludedGrid');
  if (exWrap && exGrid) {
    exWrap.style.display = excluded.length ? 'block' : 'none';
    exGrid.innerHTML = excluded.map(item => {
      const url   = typeof item === 'string' ? item : item.url;
      const albId = typeof item === 'string' ? '' : (item.album_id || '');
      return `
        <div class="hero-card" style="opacity:0.8;">
          <img src="${escapeHtml(getThumbUrl(url))}" alt="">
          <button type="button" class="hero-card-restore" data-id="${escapeHtml(albId)}" data-url="${escapeHtml(url)}"
                  onclick="restoreHeroCarouselCover(this.dataset.id, this.dataset.url)">Restore Cover</button>
        </div>`;
    }).join('');
  }
}

function renderHeroCarouselPicker() {
  const grid = $('heroCarouselPickerGrid');
  const sel  = $('heroPickerAlbumSelect');
  if (!grid || !sel) return;
  const val  = sel.value || '__covers__';

  if (val === '__covers__') {
    const covers = db.hero_carousel?.all_covers || (db.albums || []).filter(a => a.cover).map(a => ({
      url: a.cover, album_id: a.id, album_name: a.name, image_id: null, orientation: a.cover_orientation, hero_tag: a.hero_tag,
    }));
    if (!covers.length) {
      grid.innerHTML = '<p style="color:var(--muted);font-size:0.78rem;grid-column:1/-1;">No album covers available yet.</p>';
      return;
    }
    grid.innerHTML = covers.map(c => {
      const orient = c.orientation === 'portrait' ? 'Portrait' : (c.orientation === 'landscape' ? 'Landscape' : 'Cover');
      const role   = c.hero_tag || (c.orientation === 'portrait' ? 'none' : 'landscape');
      const isOff  = role === 'none' || role === 'excluded';
      return `
        <div class="hero-card ${isOff ? 'hero-card--off' : ''}" title="${escapeHtml(c.album_name || '')}">
          <img src="${escapeHtml(getThumbUrl(c.url))}" alt="">
          <span class="hero-orient-badge">${orient}</span>
          <div class="hero-card-meta">${buildHeroCardRoleButtons({ source: 'cover', id: c.album_id, url: c.url, currentRole: role, isCover: true, viewMode: 'picker' })}</div>
        </div>`;
    }).join('');
    return;
  }

  const photos = (db.albums || []).find(a => a.id === val)?.photos || [];
  if (!photos.length) {
    grid.innerHTML = '<p style="color:var(--muted);font-size:0.78rem;grid-column:1/-1;">No photos in this album yet.</p>';
    return;
  }
  grid.innerHTML = photos.map(p => {
    const orient = p.orientation === 'portrait' ? 'Portrait' : (p.orientation === 'landscape' ? 'Landscape' : 'Photo');
    const role   = p.hero_tag || 'none';
    const badge  = role === 'none' && (orient === 'Landscape' || orient === 'Portrait') ? `File: ${orient}` : orient;
    return `
      <div class="hero-card ${role === 'none' ? 'hero-card--off' : ''}" title="${escapeHtml(p.file_name || '')}">
        <img src="${escapeHtml(getThumbUrl(p.url))}" alt="">
        <span class="hero-orient-badge">${badge}</span>
        <div class="hero-card-meta">${buildHeroCardRoleButtons({ source: 'photo', id: p.id, url: p.url, currentRole: role, isCover: false, viewMode: 'picker' })}</div>
      </div>`;
  }).join('');
}

async function toggleHeroCarouselFeature(enabled) {
  const toggle = $('heroCarouselEnabledToggle');
  const ok     = await sendHeroCarouselAction({ action: 'toggle', enabled: !!enabled });
  if (!ok) { if (toggle) toggle.checked = !enabled; return; }
  showToast(`Home background carousel ${enabled ? 'enabled' : 'disabled'}.`);
}

function sendHeroEntityUpdate(kind, source, id, url, value) {
  const isFocus = kind === 'focus';
  const field   = isFocus ? 'focus' : 'role';
  if (source === 'manual')       return sendHeroCarouselAction({ action: isFocus ? 'set_manual_focus' : 'set_manual_role', url, [field]: value });
  if (source === 'photo' && id)  return sendHeroCarouselAction({ action: isFocus ? 'set_image_focus'  : 'set_image_role',  image_id: id, [field]: value });
  if (id)                        return sendHeroCarouselAction({ action: isFocus ? 'set_album_focus'  : 'set_album_role',  album_id: id, url, [field]: value });
  return Promise.resolve(false);
}

async function setHeroCarouselItemTag(source, id, url, role) {
  if (await sendHeroEntityUpdate('role', source, id, url, role)) {
    const label = role === 'excluded' ? 'excluded' : (role === 'none' ? 'removed from carousel' : `tagged for ${role}`);
    showToast(`Carousel image ${label}.`);
  }
}

async function setHeroCarouselItemFocus(source, id, url, focus) {
  if (await sendHeroEntityUpdate('focus', source, id, url, focus)) showToast(`Crop anchor set to ${focus}.`);
}

async function removeHeroCarouselSlide(source, id, url, currentRole, viewKey) {
  if (currentRole === 'both') {
    await setHeroCarouselItemTag(source, id, url, viewKey === 'portrait' ? 'landscape' : 'portrait');
    return;
  }
  if (source === 'manual') {
    if (await sendHeroCarouselAction({ action: 'remove_manual', url })) showToast('Custom image removed.');
    return;
  }
  if (source === 'cover' && viewKey === 'portrait') {
    await setHeroCarouselItemTag('cover', id, url, 'default');
    return;
  }
  await setHeroCarouselItemTag(source, id, url, source === 'cover' ? 'excluded' : 'none');
}

async function restoreHeroCarouselCover(albumId, url) {
  const payload = albumId
    ? { action: 'set_album_role', album_id: albumId, url, role: 'default' }
    : { excluded_covers: (db.hero_carousel?.excluded_covers || []).filter(u => u !== url) };
  if (await sendHeroCarouselAction(payload)) showToast('Cover restored to carousel.');
}

async function addHeroCarouselFiles(e) {
  const files   = Array.from(e.target.files || []);
  if (!files.length) return;
  const reqRole = $('heroCarouselAddRole')?.value || 'auto';
  let added = 0;

  for (const file of files) {
    const { ok, data } = await uploadFile(file);
    if (!ok || !data.urls?.length) { showToast(data.error || 'Upload failed.'); continue; }
    const uploadedMeta = data.uploaded || [];
    for (let i = 0; i < data.urls.length; i++) {
      const detected  = uploadedMeta[i]?.orientation || 'landscape';
      const finalRole = reqRole === 'auto' ? detected : reqRole;
      if (await sendHeroCarouselAction({ action: 'add_manual', url: data.urls[i], role: finalRole })) added++;
    }
  }
  e.target.value = '';
  if (added > 0) showToast(`Added ${added} image${added !== 1 ? 's' : ''} to carousel!`);
}

async function addHeroCarouselUrl() {
  const input = $('heroCarouselUrlInput');
  const url   = input ? input.value.trim() : '';
  if (!url) { showToast('Enter an image URL.'); return; }
  const role  = $('heroCarouselAddRole')?.value || 'landscape';
  if (await sendHeroCarouselAction({ action: 'add_manual', url, role: role === 'auto' ? 'landscape' : role })) {
    if (input) input.value = '';
    showToast('Image URL added to carousel!');
  }
}

$('heroCarouselModal')?.addEventListener('click', e => {
  if (e.target === $('heroCarouselModal')) closeHeroCarouselAdmin();
});

// -----------------------------------------------------------------------------
// ADMIN PANEL (CREATE ALBUM, ADD PHOTOS / IMPORT, EDIT ALBUM)
// -----------------------------------------------------------------------------

function openAdmin(tab, editAlbumId = null) {
  const panel = $('adminPanel');
  panel.classList.add('open');
  panel.setAttribute('aria-hidden', 'false');
  document.body.style.overflow = 'hidden';
  populateAlbumSelect();
  switchAdminTab(tab, editAlbumId);

  if (currentCategory && $('albumCategory')) {
    $('albumCategory').value = currentCategory;
    toggleSportGroup();
  }
  if (currentAlbumId && $('photoAlbumSelect')) {
    $('photoAlbumSelect').value = currentAlbumId;
  }
}

function closeAdmin() {
  const panel = $('adminPanel');
  panel.classList.remove('open');
  panel.setAttribute('aria-hidden', 'true');
  document.body.style.overflow = '';
  revokeObjectUrlSafe(pendingCoverPreviewUrl);
  revokeObjectUrlSafe(pendingEditCoverPreviewUrl);
  pendingPhotoFiles.forEach(entry => revokeObjectUrlSafe(entry?.previewUrl));
  pendingCoverFile           = null;
  pendingCoverPreviewUrl     = null;
  pendingEditCoverUrl        = null;
  pendingEditCoverFile       = null;
  pendingEditCoverPreviewUrl = null;
  pendingEditCoverDirty      = false;
  pendingPhotoFiles          = [];
  pendingImportFiles         = { json: null, csv: null };
  $('uploadPreview').innerHTML        = '';
  $('editUploadPreview').innerHTML    = '';
  $('coverPreviewWrap').style.display = 'none';
  $('coverPreviewImg')?.removeAttribute('src');
  $('editCoverCurrentImg')?.removeAttribute('src');
  if ($('jsonImportFileName')) $('jsonImportFileName').textContent = 'No file selected';
  if ($('csvImportFileName'))  $('csvImportFileName').textContent  = 'No file selected';
  ['coverInput', 'photosInput', 'editCoverInput', 'editMorePhotosInput', 'jsonImportInput', 'csvImportInput']
    .forEach(id => { if ($(id)) $(id).value = ''; });
}

function switchAdminTab(tab, editAlbumId = null) {
  const tabs = ['album', 'photos', 'edit'];
  document.querySelectorAll('#adminTabs .admin-tab').forEach((t, i) => t.classList.toggle('active', tabs[i] === tab));
  $('tabAlbum').classList.toggle('active',  tab === 'album');
  $('tabPhotos').classList.toggle('active', tab === 'photos');
  $('tabEdit').classList.toggle('active',   tab === 'edit');
  if (tab === 'edit') populateEditAlbumSelect(editAlbumId);
}

function switchPhotoTab(tab) {
  currentPhotoTab = tab;
  ['upload', 'url', 'json', 'csv', 'lightroom'].forEach(t => {
    const panel = $(`photoTab${t.charAt(0).toUpperCase() + t.slice(1)}`);
    const btn   = $(`ptab-${t}`);
    if (panel) panel.style.display = t === tab ? 'block' : 'none';
    if (btn)   btn.classList.toggle('active', t === tab);
  });
}

function handleImportFileSelect(kind, e) {
  const file = e.target.files?.[0] || null;
  pendingImportFiles[kind] = file;
  const label = $(`${kind}ImportFileName`);
  if (label) label.textContent = file ? `${file.name} (${Math.ceil(file.size / 1024)} KB)` : 'No file selected';
}

$('albumCategory')?.addEventListener('change', toggleSportGroup);
function toggleSportGroup() {
  const cat = $('albumCategory')?.value;
  if ($('sportTypeGroup')) $('sportTypeGroup').style.display = cat === 'sports' ? 'block' : 'none';
}

function toggleEditSportGroup() {
  const cat = $('editAlbumCategory')?.value;
  if ($('editSportTypeGroup')) $('editSportTypeGroup').style.display = cat === 'sports' ? 'block' : 'none';
}

async function backfillExistingExif(force = false) {
  if (force && !confirm('Force re-extract and overwrite EXIF metadata for ALL photos across ALL albums?')) return;
  const syncBtn  = $('syncExifBtn');
  const forceBtn = $('forceExifBtn');
  if (syncBtn)  syncBtn.disabled  = true;
  if (forceBtn) forceBtn.disabled = true;
  if (force && forceBtn) forceBtn.textContent = 'Forcing…';
  else if (syncBtn)      syncBtn.textContent  = 'Syncing…';

  try {
    const { ok, data } = await apiJson('/api/backfill-exif', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ force }),
    });
    if (!ok) { showToast(data.error || 'EXIF sync failed.'); return; }
    await loadDb();
    refreshActiveViews();
    showToast(`${force ? 'Force-updated' : 'Synced'} EXIF for ${data.updated_with_exif ?? 0} of ${data.processed_local ?? 0} local photos!`);
  } finally {
    if (syncBtn)  { syncBtn.disabled  = false; syncBtn.textContent  = '↻ Sync EXIF'; }
    if (forceBtn) { forceBtn.disabled = false; forceBtn.textContent = 'Force EXIF (All Albums)'; }
  }
}

function handleCoverUpload(e) {
  const file = e.target.files?.[0];
  e.target.value = '';
  if (!file) return;
  revokeObjectUrlSafe(pendingCoverPreviewUrl);
  pendingCoverFile       = file;
  pendingCoverPreviewUrl = URL.createObjectURL(file);
  $('coverPreviewImg').src            = pendingCoverPreviewUrl;
  $('coverPreviewWrap').style.display = 'block';
}

function handlePhotosUpload(e) {
  const files   = Array.from(e.target.files || []);
  e.target.value = '';
  const preview = $('uploadPreview');
  for (const file of files) {
    const previewUrl = URL.createObjectURL(file);
    pendingPhotoFiles.push({ file, previewUrl });
    const idx  = pendingPhotoFiles.length - 1;
    const item = document.createElement('div');
    item.className = 'upload-preview-item';
    item.innerHTML = `<img src="${escapeHtml(previewUrl)}" alt=""><button type="button" class="upload-preview-remove" onclick="removePendingPhoto(${idx}, this.parentElement)">✕</button>`;
    preview.appendChild(item);
  }
}

function removePendingPhoto(idx, el) {
  revokeObjectUrlSafe(pendingPhotoFiles[idx]?.previewUrl);
  pendingPhotoFiles[idx] = null;
  el.remove();
}

function populateAlbumSelect(selectId = 'photoAlbumSelect', emptyLabel = '— No albums yet, create one first —') {
  const sel = $(selectId);
  if (!sel) return;
  sel.innerHTML = (db.albums || []).length === 0
    ? `<option value="">${emptyLabel}</option>`
    : db.albums.map(a => `<option value="${escapeHtml(a.id)}">${escapeHtml(a.name)} (${escapeHtml(a.category)})</option>`).join('');
}

async function createAlbum() {
  const name = $('albumName').value.trim();
  if (!name) { showToast('Please enter an album name.'); return; }

  const category = $('albumCategory').value;
  const sport    = category === 'sports' ? $('albumSport').value : null;
  const date     = $('albumDate').value;
  const tags     = $('albumTags').value.split(',').map(t => t.trim()).filter(Boolean);

  await withBusyButton('createAlbumBtn', 'Creating…', async () => {
    const { ok, data } = await apiJson('/api/albums', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ title: name, category_id: category, sport, date, tags }),
    });
    if (!ok) { showToast(data.error || 'Failed to create album.'); return; }

    if (pendingCoverFile) {
      const up = await uploadFile(pendingCoverFile, data.album_id);
      if (up.ok && up.data.urls?.length) {
        await apiJson('/api/edit', {
          method: 'POST',
          headers: { 'Content-Type': 'text/plain' },
          body: JSON.stringify({ entity: 'album', id: data.album_id, fields: { cover_url: up.data.urls[0] } }),
        });
      } else {
        showToast(up.data?.error || 'Album created, but cover upload failed.');
      }
    }

    await loadDb();
    closeAdmin();
    showToast(`Album "${name}" created!`);
    $('albumName').value = '';
    $('albumDate').value = '';
    $('albumTags').value = '';
    showCategory(category);
  });
}

async function addPhotosToAlbum() {
  const albumId = $('photoAlbumSelect').value;
  if (!albumId && currentPhotoTab !== 'json' && currentPhotoTab !== 'csv') {
    showToast('Select an album first.');
    return;
  }

  await withBusyButton('addPhotosBtn', 'Adding…', async () => {
    if (currentPhotoTab === 'json' || currentPhotoTab === 'csv') {
      const file = pendingImportFiles[currentPhotoTab];
      if (!file) { showToast(`Select a ${currentPhotoTab.toUpperCase()} file first.`); return; }
      const formData = new FormData();
      formData.append('file', file);
      if (albumId) formData.append('album_id', albumId);
      const { ok, data } = await apiJson('/api/import', { method: 'POST', body: formData });
      if (!ok) { showToast(data.error || 'Import failed.'); return; }

      await loadDb();
      closeAdmin();
      showToast(`Imported ${data.imported_count ?? 0} record(s)!`);
      refreshActiveViews();
      return;
    }

    const album = (db.albums || []).find(a => a.id === albumId);
    if (!album) return;

    if (currentPhotoTab === 'upload') {
      const staged = pendingPhotoFiles.filter(Boolean);
      if (staged.length === 0) { showToast('No photos to add.'); return; }
      const btn = $('addPhotosBtn');
      let added = 0;
      for (let i = 0; i < staged.length; i++) {
        if (btn) btn.textContent = `Uploading ${i + 1}/${staged.length}…`;
        const { ok, data } = await uploadFile(staged[i].file, albumId);
        if (!ok) { showToast(data.error || 'Upload failed.'); continue; }
        added += data.images?.length || data.urls?.length || 1;
      }
      if (added === 0) return;

      await loadDb();
      closeAdmin();
      showToast(`Added ${added} photo${added !== 1 ? 's' : ''} to "${album.name}"!`);
      refreshActiveViews();
      return;
    }

    if (currentPhotoTab !== 'url') return;
    const urls = $('photoUrls').value.trim().split('\n').map(u => u.trim()).filter(Boolean);
    $('photoUrls').value = '';
    if (urls.length === 0) { showToast('No photos to add.'); return; }

    const records = urls.map(url => ({
      album_id:    albumId,
      album_title: album.name,
      location:    album.location ?? null,
      category_id: album.category,
      file_name:   (url.split('/').pop() || 'photo.jpg').split('?')[0],
      file_path:   url,
    }));

    const { ok, data } = await apiJson('/api/import', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ records }),
    });
    if (!ok) { showToast(data.error || 'Failed to add photos.'); return; }

    await loadDb();
    closeAdmin();
    showToast(`Added ${urls.length} photo${urls.length !== 1 ? 's' : ''} to "${album.name}"!`);
    refreshActiveViews();
  });
}

function openAdminEditAlbum(albumId) {
  openAdmin('edit', albumId);
}

function populateEditAlbumSelect(preferredId = null) {
  populateAlbumSelect('editAlbumSelect', '— No albums yet —');
  const sel = $('editAlbumSelect');
  const targetId = preferredId || currentAlbumId;
  if (sel && targetId) sel.value = targetId;
  loadAlbumForEdit();
}

function loadAlbumForEdit() {
  const albumId = $('editAlbumSelect')?.value;
  const fields  = $('editAlbumFields');
  const album   = albumId ? (db.albums || []).find(a => a.id === albumId) : null;
  if (!album) { if (fields) fields.style.display = 'none'; return; }

  fields.style.display = 'block';
  $('editAlbumName').value     = album.name     || '';
  $('editAlbumCategory').value = album.category || 'sports';
  $('editAlbumDate').value     = album.date     || '';
  $('editAlbumTags').value     = (album.tags || []).join(', ');
  toggleEditSportGroup();
  if (album.sport && $('editAlbumSport')) {
    const sportSel = $('editAlbumSport');
    if (!Array.from(sportSel.options).some(o => o.value === album.sport)) {
      const opt = document.createElement('option');
      opt.value = album.sport;
      opt.textContent = album.sport;
      sportSel.appendChild(opt);
    }
    sportSel.value = album.sport;
  }

  revokeObjectUrlSafe(pendingEditCoverPreviewUrl);
  pendingEditCoverUrl        = album.cover || null;
  pendingEditCoverFile       = null;
  pendingEditCoverPreviewUrl = null;
  pendingEditCoverDirty      = false;
  const coverImg = $('editCoverCurrentImg');
  if (coverImg) {
    if (pendingEditCoverUrl) coverImg.src = pendingEditCoverUrl;
    else coverImg.removeAttribute('src');
  }
  renderEditPhotosGrid(album);
  $('editUploadPreview').innerHTML = '';
}

function renderEditPhotosGrid(album) {
  const grid   = $('editPhotosGrid');
  const photos = album?.photos || [];
  $('editPhotoCount').textContent = `(${photos.length})`;

  if (photos.length === 0) {
    grid.innerHTML = '<p style="color:var(--muted);font-size:0.8rem;">No photos yet.</p>';
    return;
  }

  const aid = escapeHtml(album.id);
  grid.innerHTML = photos.map(p => {
    const pid     = escapeHtml(p.id);
    const isCover = p.url === pendingEditCoverUrl;
    const role    = p.hero_tag || '';
    const isL     = role === 'landscape' || role === 'both';
    const isP     = role === 'portrait'  || role === 'both';
    const nextL   = isL ? (isP ? 'portrait' : 'none') : (isP ? 'both' : 'landscape');
    const nextP   = isP ? (isL ? 'landscape' : 'none') : (isL ? 'both' : 'portrait');
    return `
      <div class="edit-photo-item" id="edit-photo-${pid}">
        <img src="${escapeHtml(getThumbUrl(p.url))}" alt="" data-url="${escapeHtml(p.url)}"
             class="edit-photo-thumb ${isCover ? 'edit-photo-thumb--cover' : ''}"
             onclick="setEditCover('${aid}', this.dataset.url)">
        ${isCover ? '<span class="edit-photo-badge">Cover</span>' : ''}
        <button type="button" class="edit-photo-remove" onclick="removePhotoFromAlbum('${aid}','${pid}')">✕</button>
        <div class="edit-photo-role-bar">
          <button type="button" class="hero-role-btn ${isL ? 'active' : ''}" onclick="event.stopPropagation();setPhotoHeroTagInEdit('${aid}','${pid}','${nextL}')" title="Toggle Desktop Landscape carousel">L</button>
          <button type="button" class="hero-role-btn ${isP ? 'active' : ''}" onclick="event.stopPropagation();setPhotoHeroTagInEdit('${aid}','${pid}','${nextP}')" title="Toggle Mobile Portrait carousel">P</button>
        </div>
      </div>`;
  }).join('');
}

async function setPhotoHeroTagInEdit(albumId, photoId, role) {
  if (await sendHeroCarouselAction({ action: 'set_image_role', image_id: photoId, role })) {
    const updated = (db.albums || []).find(a => a.id === albumId);
    if (updated) renderEditPhotosGrid(updated);
    showToast(role === 'none' ? 'Carousel tag cleared.' : `Tagged for ${role} home carousel.`);
  }
}

function setEditCover(albumId, url) {
  const album = (db.albums || []).find(a => a.id === albumId);
  if (!album) return;
  revokeObjectUrlSafe(pendingEditCoverPreviewUrl);
  pendingEditCoverFile       = null;
  pendingEditCoverPreviewUrl = null;
  pendingEditCoverUrl        = url;
  pendingEditCoverDirty      = true;
  $('editCoverCurrentImg').src = url;
  renderEditPhotosGrid(album);
  showToast('Cover updated — save to confirm.');
}

async function removePhotoFromAlbum(albumId, photoId) {
  const prevAlbum    = (db.albums || []).find(a => a.id === albumId);
  const removedPhoto = prevAlbum?.photos?.find(p => p.id === photoId);

  const { ok, status, data } = await apiJson('/api/delete', {
    method: 'POST',
    headers: { 'Content-Type': 'text/plain' },
    body: JSON.stringify({ entity: 'image', id: photoId }),
  });
  if (!ok) {
    console.error('[deletePhoto]', status, data);
    showToast(data.details ? `${data.error || 'Delete failed'}: ${data.details}` : (data.error || 'Failed to delete photo.'));
    return;
  }

  await loadDb();
  const album = (db.albums || []).find(a => a.id === albumId);
  if (removedPhoto && pendingEditCoverUrl === removedPhoto.url) {
    pendingEditCoverUrl   = album?.cover || null;
    pendingEditCoverDirty = false;
    const coverImg = $('editCoverCurrentImg');
    if (coverImg) {
      if (pendingEditCoverUrl) coverImg.src = pendingEditCoverUrl;
      else coverImg.removeAttribute('src');
    }
  }
  renderEditPhotosGrid(album);
  refreshActiveViews();
  showToast('Photo deleted.');
}

function handleEditCoverUpload(e) {
  const file = e.target.files?.[0];
  e.target.value = '';
  if (!file) return;
  revokeObjectUrlSafe(pendingEditCoverPreviewUrl);
  pendingEditCoverFile       = file;
  pendingEditCoverPreviewUrl = URL.createObjectURL(file);
  pendingEditCoverUrl        = null;
  pendingEditCoverDirty      = true;
  $('editCoverCurrentImg').src = pendingEditCoverPreviewUrl;
  const album = (db.albums || []).find(a => a.id === $('editAlbumSelect')?.value);
  if (album) renderEditPhotosGrid(album);
  showToast('Cover image staged — save to confirm.');
}

async function handleEditMorePhotos(e) {
  const files   = Array.from(e.target.files || []);
  const preview = $('editUploadPreview');
  const album   = (db.albums || []).find(a => a.id === $('editAlbumSelect')?.value);
  if (!album) { showToast('No album selected.'); return; }

  for (const file of files) {
    const { ok, data } = await uploadFile(file, album.id);
    if (!ok) { showToast(data.error || 'Upload failed.'); continue; }
    (data.urls || []).forEach(url => {
      const item = document.createElement('div');
      item.className = 'upload-preview-item';
      item.innerHTML = `<img src="${escapeHtml(getThumbUrl(url))}" alt="">`;
      preview.appendChild(item);
    });
  }

  await loadDb();
  const updated = (db.albums || []).find(a => a.id === album.id);
  if (!pendingEditCoverDirty) {
    pendingEditCoverUrl = updated?.cover || null;
    const coverImg = $('editCoverCurrentImg');
    if (coverImg) {
      if (pendingEditCoverUrl) coverImg.src = pendingEditCoverUrl;
      else coverImg.removeAttribute('src');
    }
  }
  e.target.value = '';
  renderEditPhotosGrid(updated);
  refreshActiveViews();
  showToast('Photos uploaded!');
}

async function saveAlbumEdits() {
  const album = (db.albums || []).find(a => a.id === $('editAlbumSelect')?.value);
  if (!album) { showToast('No album selected.'); return; }

  const title    = $('editAlbumName').value.trim() || album.name;
  const category = $('editAlbumCategory').value;
  const sport    = category === 'sports' ? ($('editAlbumSport')?.value || null) : null;
  const date     = $('editAlbumDate').value || null;
  const tags     = ($('editAlbumTags')?.value || '').split(',').map(t => t.trim()).filter(Boolean);
  const fields   = { title, category_id: category, event_date: date, sport, tags };
  if (pendingEditCoverDirty) fields.cover_url = pendingEditCoverUrl;

  await withBusyButton('saveAlbumEditsBtn', 'Saving…', async () => {
    if (pendingEditCoverDirty && pendingEditCoverFile) {
      const up = await uploadFile(pendingEditCoverFile);
      if (!up.ok || !up.data.urls?.length) {
        showToast(up.data?.error || 'Failed to upload cover.');
        return;
      }
      fields.cover_url = up.data.urls[0];
    }

    const { ok, data } = await apiJson('/api/edit', {
      method: 'POST',
      headers: { 'Content-Type': 'text/plain' },
      body: JSON.stringify({ entity: 'album', id: album.id, fields }),
    });
    if (!ok) { showToast(data.error || 'Failed to save changes.'); return; }

    await loadDb();
    closeAdmin();
    showToast(`Album "${title}" saved!`);
    refreshActiveViews();
  });
}

async function deleteAlbum() {
  const album = (db.albums || []).find(a => a.id === $('editAlbumSelect')?.value);
  if (!album) { showToast('No album selected.'); return; }
  if (!confirm(`Delete album "${album.name}"? This cannot be undone.`)) return;

  await withBusyButton('deleteAlbumBtn', 'Deleting…', async () => {
    const { ok, status, data } = await apiJson('/api/delete', {
      method: 'POST',
      headers: { 'Content-Type': 'text/plain' },
      body: JSON.stringify({ entity: 'album', id: album.id }),
    });
    if (!ok) {
      console.error('[deleteAlbum]', status, data);
      showToast(data.details ? `${data.error || 'Delete failed'}: ${data.details}` : (data.error || 'Failed to delete album.'));
      return;
    }

    await loadDb();
    closeAdmin();
    showToast(`Album "${album.name}" deleted.`);
    showHome();
  });
}

// -----------------------------------------------------------------------------
// SHARING, DOWNLOADS, STATS, BROKEN IMAGE HANDLER & INIT
// -----------------------------------------------------------------------------

function shareAlbum() { shareAlbumById(currentAlbumId); }

function shareAlbumById(albumId) {
  if (!(db.albums || []).some(a => a.id === albumId)) return;
  const url = `${location.origin}${location.pathname}#album/${albumId}`;
  if (navigator.clipboard) {
    navigator.clipboard.writeText(url).then(() => showToast('Album link copied to clipboard!'));
  } else {
    prompt('Copy this link:', url);
  }
}

function downloadAlbumById(albumId) {
  if (!albumId) return;
  showToast('Preparing download, this may take a moment...');
  window.location.href = `/api/download-album?id=${encodeURIComponent(albumId)}`;
}

function downloadAlbum() { downloadAlbumById(currentAlbumId); }

function updateStats() {
  const albums = db.albums || [];
  const total  = albums.reduce((acc, a) => acc + (a.photos || []).length, 0);
  if ($('stat-albums')) $('stat-albums').textContent = albums.length;
  if ($('stat-photos')) $('stat-photos').textContent = total;
}

function updateCounts() {
  const albums = db.albums || [];
  CATEGORIES.forEach(cat => {
    const count = albums.filter(a => a.category === cat).length;
    const el    = $(`${cat}-count`);
    if (el) el.textContent = `${count} album${count !== 1 ? 's' : ''}`;
  });
}

document.addEventListener('error', e => {
  if (e.target.tagName !== 'IMG') return;
  const src = e.target.getAttribute('src');
  if (!src || (!src.startsWith('/uploads/') && !src.startsWith('/thumbs/'))) return;
  const container = e.target.closest('.photo-item, .album-card, .upload-preview-item');
  if (container) {
    container.style.display = 'none';
    if (container.classList.contains('photo-item')) scheduleAlbumLayout();
  } else {
    e.target.style.display = 'none';
  }
}, true);

(async () => {
  const [, authRes] = await Promise.all([loadDb(), apiJson('/api/is-admin')]);
  const auth = authRes?.data;
  isAdmin = !!auth?.admin;
  if (typeof auth?.comments_enabled === 'boolean') commentsEnabled = auth.comments_enabled;
  document.body.classList.toggle('is-admin', isAdmin);

  toggleSportGroup();
  handleHash(false);
})();
