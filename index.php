<?php
$categories = [
    'sports'        => 'Sports',
    'automotive'    => 'Automotive',
    'portraits'     => 'Portraits',
    'environmental' => 'Environmental',
    'events'        => 'Events',
];
$sports = [
    'Football', 'Soccer', 'Basketball', 'Baseball', 'Softball',
    'Volleyball', 'Track & Field', 'Swimming', 'Tennis', 'Rugby', 'Other',
];
$renderOptions = static function (array $items, bool $assoc = false): void {
    foreach ($items as $k => $v) {
        $val = htmlspecialchars($assoc ? (string) $k : (string) $v, ENT_QUOTES, 'UTF-8');
        $lbl = htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
        echo "<option value=\"$val\">$lbl</option>\n";
    }
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>AJB Photographs | Aiden Buter</title>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;1,300;1,400&family=DM+Sans:wght@300;400;500&family=Bebas+Neue&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="styles.css?v=<?php echo filemtime('styles.css'); ?>">
</head>
<body>

<!-- Navigation -->
<nav id="navbar">
  <a href="#" class="nav-logo" onclick="event.preventDefault();showHome()">AJB<span>.</span></a>

  <ul class="nav-links">
    <li><a href="#work"    onclick="event.preventDefault();navigateToSection('work')">Work</a></li>
    <li><a href="#about"   onclick="event.preventDefault();navigateToSection('about')">About</a></li>
    <li><a href="#contact" onclick="event.preventDefault();navigateToSection('contact')">Contact</a></li>
  </ul>

  <a href="https://instagram.com/ajbphotographs" target="_blank" rel="noopener" class="nav-instagram">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
      <rect x="2" y="2" width="20" height="20" rx="5"/>
      <circle cx="12" cy="12" r="4"/>
      <circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/>
    </svg>
    @ajbphotographs
  </a>

  <button type="button" class="hamburger" onclick="toggleMobile()" aria-label="Open navigation menu">
    <span></span><span></span><span></span>
  </button>
</nav>

<!-- Mobile Navigation Overlay -->
<div class="mobile-nav" id="mobileNav" aria-hidden="true">
  <button type="button" class="mobile-nav-close" onclick="toggleMobile()" aria-label="Close navigation menu">✕</button>
  <a href="#"        onclick="event.preventDefault();showHome();toggleMobile()">Home</a>
  <a href="#work"    onclick="event.preventDefault();navigateToSection('work');toggleMobile()">Work</a>
  <a href="#about"   onclick="event.preventDefault();navigateToSection('about');toggleMobile()">About</a>
  <a href="#contact" onclick="event.preventDefault();navigateToSection('contact');toggleMobile()">Contact</a>
  <a href="https://instagram.com/ajbphotographs" target="_blank" rel="noopener">Instagram</a>
</div>

<!-- =========================================================================
     PAGE: HOME
========================================================================= -->
<div id="homePage" class="page active">

  <section id="hero">
    <div class="hero-bg" id="heroBg">
      <div class="hero-carousel-track" id="heroCarouselTrack"></div>
      <div class="hero-carousel-scrim"></div>
    </div>
    <div class="hero-grid"></div>
    <div class="hero-circle hero-circle-1"></div>
    <div class="hero-circle hero-circle-2"></div>

    <div class="hero-content">
      <p class="hero-eyebrow">Kansas City · Rolla, MO</p>
      <h1 class="hero-title">Aiden<em> Buter</em></h1>
      <p class="hero-subtitle">Missouri S&amp;T Athletics · Portraits · Events</p>
      <div class="hero-ctas">
        <a href="#work"    class="btn-primary"   onclick="event.preventDefault();navigateToSection('work')">View Portfolio</a>
        <a href="#contact" class="btn-secondary" onclick="event.preventDefault();navigateToSection('contact')">Get In Touch</a>
      </div>
    </div>

    <button type="button" class="hero-admin-btn" id="heroCarouselAdminBtn" data-admin-only="true" onclick="openHeroCarouselAdmin()">
      Background Carousel
    </button>

    <div class="hero-scroll" aria-hidden="true">
      <div class="hero-scroll-line"></div>
      <span>Scroll</span>
    </div>
  </section>

  <!-- Portfolio Categories -->
  <section id="work">
    <div class="container">
      <p class="section-label">Portfolio</p>
      <h2 class="section-title">Explore the<br><em>Collection</em></h2>
    </div>

    <div class="container section-body-gap">
      <div class="categories-grid categories-grid--single">
        <div class="cat-card" onclick="showCategory('sports')">
          <div class="cat-bg cat-bg-sports"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Sports</span>
            <span class="cat-count" id="sports-count">— albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
      </div>

      <div class="personal-work-label">Personal <em>Work</em></div>

      <div class="categories-grid categories-grid--three">
        <div class="cat-card" onclick="showCategory('automotive')">
          <div class="cat-bg cat-bg-auto"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Automotive</span>
            <span class="cat-count" id="automotive-count">— albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
        <div class="cat-card" onclick="showCategory('portraits')">
          <div class="cat-bg cat-bg-portrait"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Portraits</span>
            <span class="cat-count" id="portraits-count">— albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
        <div class="cat-card" onclick="showCategory('environmental')">
          <div class="cat-bg cat-bg-env"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Environmental</span>
            <span class="cat-count" id="environmental-count">— albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
        <div class="cat-card" onclick="showCategory('events')">
          <div class="cat-bg cat-bg-events"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Events</span>
            <span class="cat-count" id="events-count">— albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- About -->
  <section id="about">
    <div class="container">
      <div class="about-grid">
        <div class="about-visual">
          <div class="about-img-frame"></div>
          <div class="about-deco"></div>
        </div>

        <div class="about-text">
          <p class="section-label about-label">About the Photographer</p>
          <h2 class="about-title">Capturing<br>moments that<br><em>matter</em></h2>
          <p class="about-bio">Aiden is a photographer and student at Missouri University of Science and Technology in Rolla, MO. What started as a passion for capturing the energy of competition has grown into a full creative practice spanning sports, automotive, portraits, and the natural world.</p>
          <p class="about-bio">With a sharp eye for the decisive moment and an instinct for light, Aiden brings technical discipline and artistic vision to every frame, whether chasing the action on a football field, shooting cars at golden hour, or finding quiet power in a portrait session.</p>
          <p class="about-bio">His work has been featured alongside Missouri S&amp;T athletics and continues to grow through his Instagram page <a href="https://instagram.com/ajbphotographs" target="_blank" rel="noopener" style="color:var(--cyan)">@ajbphotographs</a>.</p>

          <div class="about-stats">
            <div>
              <span class="about-stat-num" id="stat-albums">—</span>
              <span class="about-stat-label">Albums</span>
            </div>
            <div>
              <span class="about-stat-num" id="stat-photos">—</span>
              <span class="about-stat-label">Photos</span>
            </div>
            <div>
              <span class="about-stat-num">5</span>
              <span class="about-stat-label">Categories</span>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>

  <!-- Contact -->
  <section id="contact">
    <div class="container">
      <p class="section-label">Get In Touch</p>
      <h2 class="section-title">Let's work<br><em>together</em></h2>
      <div class="contact-grid contact-grid--spaced">
        <div>
          <p class="contact-intro">
            Whether you're looking to book a session, license an image, or just want to say hello — reach out and Aiden will get back to you as soon as possible.
          </p>
          <div class="contact-info-item">
            <div class="contact-icon" aria-hidden="true">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="2" width="20" height="20" rx="5"/>
                <circle cx="12" cy="12" r="4"/>
                <circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/>
              </svg>
            </div>
            <div class="contact-info-text">
              <strong>Instagram</strong>
              <span><a href="https://instagram.com/ajbphotographs" target="_blank" rel="noopener">@ajbphotographs</a></span>
            </div>
          </div>
          <div class="contact-info-item">
            <div class="contact-icon" aria-hidden="true">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <rect x="3" y="5" width="18" height="14" rx="2"/>
                <polyline points="3 7 12 13 21 7"/>
              </svg>
            </div>
            <div class="contact-info-text">
              <strong>Email</strong>
              <span><a href="mailto:contact.ajbphotography@gmail.com">contact.ajbphotography@gmail.com</a></span>
            </div>
          </div>
          <div class="contact-info-item">
            <div class="contact-icon" aria-hidden="true">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/>
                <circle cx="12" cy="10" r="3"/>
              </svg>
            </div>
            <div class="contact-info-text">
              <strong>Location</strong>
              <span>Rolla, Missouri · Kansas City, KS</span>
            </div>
          </div>
        </div>

        <form class="contact-form" id="contactForm" onsubmit="handleContactSubmit(event)">
          <div class="form-row">
            <div class="form-group">
              <label class="form-label" for="contactFirst">First Name</label>
              <input type="text" class="form-input" id="contactFirst" placeholder="Jane" required>
            </div>
            <div class="form-group">
              <label class="form-label" for="contactLast">Last Name</label>
              <input type="text" class="form-input" id="contactLast" placeholder="Doe">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label" for="contactEmail">Email</label>
            <input type="email" class="form-input" id="contactEmail" placeholder="you@example.com" required>
          </div>
          <div class="form-group">
            <label class="form-label" for="contactSubject">Subject</label>
            <input type="text" class="form-input" id="contactSubject" placeholder="Booking inquiry…">
          </div>
          <div class="form-group">
            <label class="form-label" for="contactMessage">Message</label>
            <textarea class="form-textarea" id="contactMessage" placeholder="Tell me about your project…" required></textarea>
          </div>
          <button type="submit" class="btn-primary">Send Message</button>
        </form>
      </div>
    </div>
  </section>

  <footer>
    <div class="container">
      <p>© 2026 <strong>AJB Photographs</strong> · Aiden Buter</p>
      <p class="footer-note">All images are the property of Aiden Buter. Do not reproduce without permission.</p>
    </div>
  </footer>
</div>

<!-- =========================================================================
     PAGE: CATEGORY
========================================================================= -->
<div id="categoryPage" class="page" aria-hidden="true">
  <div class="page-header">
    <div class="container">
      <div class="breadcrumb">
        <a href="#" onclick="event.preventDefault();showHome()">Home</a>
        <span>›</span>
        <span id="cat-breadcrumb">Category</span>
      </div>
      <p class="section-label" id="cat-label">Category</p>
      <h1 class="section-title" id="cat-title">Category <em>Name</em></h1>
    </div>
  </div>

  <div class="albums-section">
    <div class="container">
      <div class="albums-toolbar">
        <span class="albums-count" id="albums-count">— albums</span>
        <div class="albums-toolbar-right">
          <button type="button" class="btn-primary btn-sm btn-compact-pad" data-admin-only="true" onclick="openAdmin('album')">+ New Album</button>
          <div class="albums-filters" id="albumsFilters">
            <span class="albums-filters-label">Filters</span>
            <select class="form-select albums-filter-select" id="albumSportFilter" onchange="onAlbumFilterChange()" style="display:none;" aria-label="Filter by sport"></select>
            <select class="form-select albums-filter-select" id="albumTagFilter" onchange="onAlbumFilterChange()" aria-label="Filter by tag"></select>
            <button type="button" class="btn-sm btn-edit-album" id="clearAlbumFiltersBtn" onclick="clearAlbumFilters()" style="display:none;">Clear</button>
          </div>
        </div>
      </div>
      <div class="albums-grid" id="albumsGrid"></div>
    </div>
  </div>
</div>

<!-- =========================================================================
     PAGE: ALBUM VIEW
========================================================================= -->
<div id="albumPage" class="page" aria-hidden="true">
  <div class="album-view-header">
    <div class="container">
      <div class="breadcrumb" id="albumBreadcrumb"></div>
      <div class="album-view-meta">
        <span class="album-tag" id="albumTagDisplay"></span>
        <span class="album-date-text" id="albumDateDisplay"></span>
      </div>
      <h1 class="section-title" id="albumPageTitle">Album <em>Name</em></h1>
      <div class="album-header-actions">
        <button type="button" class="btn-sm btn-share" onclick="shareAlbum()">Share Album</button>
        <button type="button" class="btn-sm btn-share" onclick="downloadAlbum()">Download Album</button>
        <button type="button" class="btn-primary btn-sm btn-compact-pad" data-admin-only="true" onclick="openAdmin('photos')">+ Add Photos</button>
        <button type="button" class="btn-sm btn-edit-album btn-compact-pad" data-admin-only="true" onclick="openAdmin('edit')">Edit Album</button>
      </div>
    </div>
  </div>

  <div class="container">
    <div class="album-toolbar">
      <span class="albums-count" id="albumPhotoCount">— photos</span>
      <div class="album-sort-wrap">
        <label class="album-sort-label" for="albumPhotoSort">Sort by</label>
        <select class="form-select album-sort-select" id="albumPhotoSort" onchange="changeAlbumSort(this.value)">
          <option value="date_taken_asc">Date Taken (Oldest → Newest)</option>
          <option value="date_taken_desc">Date Taken (Newest → Oldest)</option>
          <option value="upload_date_desc">Recently Uploaded</option>
          <option value="upload_date_asc">Upload Order (Oldest)</option>
          <option value="likes_desc">Most Liked</option>
          <option value="downloads_desc">Most Downloaded</option>
          <option value="name_asc">File Name (A → Z)</option>
        </select>
      </div>
    </div>
    <div class="album-photos-grid" id="albumPhotosGrid"></div>
  </div>
</div>

<!-- =========================================================================
     LIGHTBOX
========================================================================= -->
<div class="lightbox" id="lightbox" aria-hidden="true">
  <button type="button" class="lightbox-close" onclick="closeLightbox()" aria-label="Close lightbox">✕</button>
  <div class="lightbox-main">
    <div class="lightbox-stage">
      <div class="lightbox-stage-media">
        <button type="button" class="lightbox-nav lightbox-prev" onclick="lightboxNav(-1)" aria-label="Previous photo">‹</button>
        <div class="lightbox-img-wrap" id="lightboxImgWrap">
          <img class="lightbox-img" id="lightboxImg" alt="">
        </div>
        <button type="button" class="lightbox-nav lightbox-next" onclick="lightboxNav(1)" aria-label="Next photo">›</button>
      </div>
      <div class="lightbox-exif" id="lightboxExif"></div>
      <div class="lightbox-footer">
        <span class="lightbox-caption" id="lightboxCaption"></span>
        <button class="lightbox-action-btn" id="lightboxLikeBtn" type="button" onclick="toggleLightboxLike()">
          <span id="lightboxLikeIcon">♡</span>
          <span id="lightboxLikeCount">0</span>
        </button>
        <button class="lightbox-action-btn" id="lightboxCommentToggle" type="button" onclick="toggleLightboxComments()">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
          </svg>
          <span id="lightboxCommentCount">0</span>
        </button>
        <a class="btn-download" id="lightboxDownload" download onclick="trackPhotoDownload()">
          ↓ Download Full Size <span class="lightbox-dl-badge" id="lightboxDlCount">0</span>
        </a>
      </div>
    </div>

    <aside class="lightbox-comments" id="lightboxCommentsPanel">
      <div class="lightbox-comments-header">
        <span>Comments (<span id="lightboxCommentsPanelCount">0</span>)</span>
        <button type="button" class="lightbox-comments-close" onclick="toggleLightboxComments(false)" aria-label="Close comments">✕</button>
      </div>
      <div class="lightbox-comments-list" id="lightboxCommentsList"></div>
      <form class="lightbox-comment-form" onsubmit="submitLightboxComment(event)">
        <input type="text" class="lightbox-comment-input" id="commentAuthorInput" placeholder="Your name (optional)" maxlength="60">
        <div class="lightbox-comment-row">
          <textarea class="lightbox-comment-textarea" id="commentBodyInput" placeholder="Add a comment…" maxlength="1000" required></textarea>
          <button type="submit" id="lightboxCommentSubmitBtn" class="lightbox-comment-submit">Post</button>
        </div>
      </form>
    </aside>
  </div>
</div>

<!-- =========================================================================
     ADMIN PANEL
========================================================================= -->
<div class="admin-panel" id="adminPanel" data-admin-only="true" aria-hidden="true">
  <div class="admin-modal">
    <div class="admin-modal-header admin-modal-header--wrap">
      <h2 class="admin-modal-title" id="adminTitle">Admin Panel</h2>
      <div class="admin-header-tools">
        <button type="button" class="btn-sm btn-edit-album" onclick="closeAdmin();openHeroCarouselAdmin();" title="Configure Home Page Background Carousel">Home Carousel</button>
        <button type="button" class="btn-sm btn-share" id="syncExifBtn" onclick="backfillExistingExif(false)" title="Fill missing EXIF metadata across all albums">↻ Sync EXIF</button>
        <button type="button" class="btn-sm btn-edit-album" id="forceExifBtn" onclick="backfillExistingExif(true)" title="Force re-extract and overwrite EXIF metadata on all albums">Force EXIF (All Albums)</button>
        <button type="button" class="admin-close" onclick="closeAdmin()" aria-label="Close admin panel">✕</button>
      </div>
    </div>

    <div class="admin-body">
      <div class="admin-tabs" id="adminTabs">
        <button type="button" class="admin-tab active" onclick="switchAdminTab('album')">New Album</button>
        <button type="button" class="admin-tab"        onclick="switchAdminTab('photos')">Add Photos</button>
        <button type="button" class="admin-tab"        onclick="switchAdminTab('edit')">Edit Album</button>
      </div>

      <!-- Tab: New Album -->
      <div class="admin-tab-content active" id="tabAlbum">
        <div class="form-group">
          <label class="form-label" for="albumName">Album Name</label>
          <input type="text" class="form-input" id="albumName" placeholder="e.g. S&amp;T vs Mizzou — Football">
        </div>
        <div class="form-group">
          <label class="form-label" for="albumCategory">Category</label>
          <select class="form-select" id="albumCategory">
            <?php $renderOptions($categories, true); ?>
          </select>
        </div>
        <div class="form-group" id="sportTypeGroup">
          <label class="form-label" for="albumSport">Sport</label>
          <select class="form-select" id="albumSport">
            <?php $renderOptions($sports); ?>
          </select>
        </div>
        <div class="form-group">
          <label class="form-label" for="albumDate">Game / Event Date</label>
          <input type="date" class="form-input" id="albumDate">
        </div>
        <div class="form-group">
          <label class="form-label" for="albumTags">Tags (comma-separated)</label>
          <input type="text" class="form-input" id="albumTags" placeholder="e.g. NCAA, Home, 2025">
        </div>
        <div class="form-group">
          <label class="form-label">Cover Photo</label>
          <div class="upload-zone" id="coverUploadZone" onclick="document.getElementById('coverInput').click()">
            <input type="file" id="coverInput" accept="image/*" onchange="handleCoverUpload(event)" style="display:none">
            <div class="upload-zone-icon" aria-hidden="true">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            </div>
            <p class="upload-zone-text"><strong>Click to upload</strong> cover image</p>
            <p class="upload-zone-hint">JPG, PNG, WEBP</p>
          </div>
          <div id="coverPreviewWrap" class="cover-preview-wrap" style="display:none;">
            <img id="coverPreviewImg" class="cover-preview-img" alt="Cover">
          </div>
        </div>
        <button type="button" id="createAlbumBtn" class="btn-primary btn-block" onclick="createAlbum()">Create Album</button>
      </div>

      <!-- Tab: Add Photos -->
      <div class="admin-tab-content" id="tabPhotos">
        <div class="form-group">
          <label class="form-label" for="photoAlbumSelect">Select Album</label>
          <select class="form-select" id="photoAlbumSelect"></select>
        </div>

        <div class="admin-tabs admin-subtabs">
          <button type="button" class="admin-tab active" onclick="switchPhotoTab('upload')"    id="ptab-upload">Upload Files</button>
          <button type="button" class="admin-tab"        onclick="switchPhotoTab('url')"       id="ptab-url">Paste URLs</button>
          <button type="button" class="admin-tab"        onclick="switchPhotoTab('json')"      id="ptab-json">JSON Upload</button>
          <button type="button" class="admin-tab"        onclick="switchPhotoTab('csv')"       id="ptab-csv">CSV Upload</button>
          <button type="button" class="admin-tab"        onclick="switchPhotoTab('lightroom')" id="ptab-lightroom">Lightroom</button>
        </div>

        <div id="photoTabUpload" class="subtab-panel">
          <div class="upload-zone" onclick="document.getElementById('photosInput').click()">
            <input type="file" id="photosInput" accept="image/*" multiple onchange="handlePhotosUpload(event)" style="display:none">
            <div class="upload-zone-icon" aria-hidden="true">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
            </div>
            <p class="upload-zone-text"><strong>Click or drag</strong> to upload photos</p>
            <p class="upload-zone-hint">Multiple files supported · EXIF metadata extracted automatically</p>
          </div>
          <div class="upload-preview" id="uploadPreview"></div>
        </div>

        <div id="photoTabUrl" class="subtab-panel" style="display:none;">
          <div class="form-group">
            <label class="form-label" for="photoUrls">Image URLs (one per line)</label>
            <textarea class="form-textarea" id="photoUrls" style="min-height:120px;" placeholder="https://example.com/photo1.jpg&#10;https://example.com/photo2.jpg"></textarea>
          </div>
        </div>

        <div id="photoTabJson" class="subtab-panel" style="display:none;">
          <div class="upload-zone" onclick="document.getElementById('jsonImportInput').click()">
            <input type="file" id="jsonImportInput" accept=".json,application/json" onchange="handleImportFileSelect('json', event)" style="display:none">
            <div class="upload-zone-icon" aria-hidden="true">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            </div>
            <p class="upload-zone-text"><strong>Click to select</strong> a JSON file</p>
            <p class="upload-zone-hint" id="jsonImportFileName">No file selected</p>
          </div>
          <div class="lightroom-hint import-hint">
            <strong>JSON format</strong>
            Accepts <code>{"records": [...]}</code> or an array of objects with <code>file_path</code> (plus optional <code>album_id</code>, <code>file_name</code>, <code>camera</code>, <code>lens</code>, <code>aperture</code>, <code>focal_length</code>, <code>shutter_speed</code>, <code>date_taken</code>, <code>tags</code>). Missing <code>album_id</code> uses the selected album above.
            <div class="import-template-link"><a href="/api/export?format=json" target="_blank">↓ Download current JSON export template</a></div>
          </div>
        </div>

        <div id="photoTabCsv" class="subtab-panel" style="display:none;">
          <div class="upload-zone" onclick="document.getElementById('csvImportInput').click()">
            <input type="file" id="csvImportInput" accept=".csv,text/csv" onchange="handleImportFileSelect('csv', event)" style="display:none">
            <div class="upload-zone-icon" aria-hidden="true">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
            </div>
            <p class="upload-zone-text"><strong>Click to select</strong> a CSV file</p>
            <p class="upload-zone-hint" id="csvImportFileName">No file selected</p>
          </div>
          <div class="lightroom-hint import-hint">
            <strong>CSV columns</strong>
            Header row with <code>file_path</code> (and optional <code>album_id</code>, <code>file_name</code>, <code>camera</code>, <code>lens</code>, <code>exposure</code>, <code>aperture</code>, <code>focal_length</code>, <code>shutter_speed</code>, <code>date_taken</code>, <code>tags</code>). Rows without <code>album_id</code> use the selected album above.
            <div class="import-template-link"><a href="/api/export?format=csv" target="_blank">↓ Download current CSV export template</a></div>
          </div>
        </div>

        <div id="photoTabLightroom" class="subtab-panel" style="display:none;">
          <div class="lightroom-hint">
            <strong>How to import from Lightroom</strong>
            Lightroom Web share links don't expose a public API, but you can still import quickly:<br><br>
            1. Open your Lightroom Web shared album in a browser.<br>
            2. Right-click each photo → "Copy image address" and paste the URLs in the <strong>Paste URLs</strong> tab.<br>
            3. Or export photos locally and drag them into <strong>Upload Files</strong>.<br><br>
            <strong>Tip:</strong> Use Google Photos shared albums — right-click any photo → "Open image in new tab" to get a direct URL.
          </div>
          <div class="form-group">
            <label class="form-label" for="lightroomShareRef">Lightroom Web Share URL (for reference)</label>
            <input type="url" class="form-input" id="lightroomShareRef" placeholder="https://lightroom.adobe.com/shares/...">
          </div>
        </div>

        <button type="button" id="addPhotosBtn" class="btn-primary btn-block" style="margin-top:1.25rem;" onclick="addPhotosToAlbum()">Add Photos to Album</button>
      </div>

      <!-- Tab: Edit Album -->
      <div class="admin-tab-content" id="tabEdit">
        <div class="form-group">
          <label class="form-label" for="editAlbumSelect">Select Album to Edit</label>
          <select class="form-select" id="editAlbumSelect" onchange="loadAlbumForEdit()"></select>
        </div>

        <div id="editAlbumFields" style="display:none;">
          <div class="form-group">
            <label class="form-label" for="editAlbumName">Album Name</label>
            <input type="text" class="form-input" id="editAlbumName">
          </div>
          <div class="form-group">
            <label class="form-label" for="editAlbumCategory">Category</label>
            <select class="form-select" id="editAlbumCategory" onchange="toggleEditSportGroup()">
              <?php $renderOptions($categories, true); ?>
            </select>
          </div>
          <div class="form-group" id="editSportTypeGroup">
            <label class="form-label" for="editAlbumSport">Sport</label>
            <select class="form-select" id="editAlbumSport">
              <?php $renderOptions($sports); ?>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label" for="editAlbumDate">Game / Event Date</label>
            <input type="date" class="form-input" id="editAlbumDate">
          </div>
          <div class="form-group">
            <label class="form-label" for="editAlbumTags">Tags (comma-separated)</label>
            <input type="text" class="form-input" id="editAlbumTags">
          </div>

          <div class="form-group">
            <label class="form-label">Cover Photo</label>
            <div class="edit-cover-row">
              <div id="editCoverCurrentWrap" class="edit-cover-thumb-wrap">
                <img id="editCoverCurrentImg" class="edit-cover-thumb" alt="Current cover">
              </div>
              <div class="edit-cover-upload-col">
                <div class="upload-zone upload-zone--compact" onclick="document.getElementById('editCoverInput').click()">
                  <input type="file" id="editCoverInput" accept="image/*" onchange="handleEditCoverUpload(event)" style="display:none">
                  <p class="upload-zone-text" style="font-size:0.75rem;margin:0;"><strong>Click to change</strong> cover</p>
                </div>
              </div>
            </div>
            <p class="field-hint">Or click any photo below to set it as the cover.</p>
          </div>

          <div class="form-group">
            <label class="form-label">Photos <span id="editPhotoCount" class="label-count"></span></label>
            <div class="edit-photos-grid" id="editPhotosGrid"></div>
          </div>

          <div class="form-group">
            <label class="form-label">Add More Photos</label>
            <div class="upload-zone" onclick="document.getElementById('editMorePhotosInput').click()">
              <input type="file" id="editMorePhotosInput" accept="image/*" multiple onchange="handleEditMorePhotos(event)" style="display:none">
              <div class="upload-zone-icon" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
              </div>
              <p class="upload-zone-text"><strong>Click</strong> to upload more photos</p>
            </div>
            <div class="upload-preview" id="editUploadPreview"></div>
          </div>

          <div class="edit-action-row">
            <button type="button" id="saveAlbumEditsBtn" class="btn-primary" style="flex:1;padding:14px;" onclick="saveAlbumEdits()">Save Changes</button>
            <button type="button" id="deleteAlbumBtn" class="btn-delete" style="padding:14px 18px;" onclick="deleteAlbum()" title="Delete entire album">Delete</button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- =========================================================================
     HOME BACKGROUND CAROUSEL ADMIN MODAL
========================================================================= -->
<div class="admin-panel" id="heroCarouselModal" data-admin-only="true" aria-hidden="true">
  <div class="admin-modal admin-modal--wide">
    <div class="admin-modal-header">
      <h2 class="admin-modal-title">Home Background Carousel</h2>
      <button type="button" class="admin-close" onclick="closeHeroCarouselAdmin()" aria-label="Close carousel settings">✕</button>
    </div>
    <div class="admin-body">
      <div class="hero-carousel-toggle-row">
        <div>
          <strong class="hero-toggle-title">Enable Background Carousel</strong>
          <span class="hero-toggle-desc">Horizontal covers/images show on desktop landscape; tagged portrait images show on portrait/mobile screens. When off, the cyan gradient is shown.</span>
        </div>
        <label class="toggle-switch">
          <input type="checkbox" id="heroCarouselEnabledToggle" onchange="toggleHeroCarouselFeature(this.checked)">
          <span class="toggle-slider"></span>
        </label>
      </div>

      <div class="hero-admin-split">
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">Desktop / Landscape Slides <span id="heroCarouselLandscapeCount" class="label-count"></span></label>
          <div class="edit-photos-grid hero-carousel-grid" id="heroCarouselLandscapeGrid"></div>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">Portrait / Mobile Slides <span id="heroCarouselPortraitCount" class="label-count"></span></label>
          <div class="edit-photos-grid hero-carousel-grid" id="heroCarouselPortraitGrid"></div>
        </div>
      </div>

      <div class="hero-admin-section">
        <div class="hero-admin-row">
          <label class="form-label" style="margin-bottom:0;">Assign Tags to Database Covers &amp; Photos</label>
          <select class="form-select hero-inline-select" id="heroPickerAlbumSelect" onchange="renderHeroCarouselPicker()"></select>
        </div>
        <p class="field-hint" style="margin-bottom:0.65rem;">Tag any cover or album photo for Desktop Landscape, Portrait, or Both. Portrait photos are automatically skipped on wide desktop screens unless explicitly tagged Landscape.</p>
        <div class="edit-photos-grid hero-carousel-picker-grid" id="heroCarouselPickerGrid"></div>
      </div>

      <div class="hero-admin-section">
        <div class="hero-admin-row">
          <label class="form-label" style="margin-bottom:0;">Manually Upload or Add URL</label>
          <select class="form-select hero-inline-select hero-inline-select--sm" id="heroCarouselAddRole">
            <option value="auto">Auto-detect orientation</option>
            <option value="landscape">Tag as Landscape (Desktop)</option>
            <option value="portrait">Tag as Portrait (Mobile)</option>
            <option value="both">Tag as Both</option>
          </select>
        </div>
        <label class="upload-zone upload-zone--md" for="heroCarouselFileInput">
          <input type="file" id="heroCarouselFileInput" accept="image/*" multiple onchange="addHeroCarouselFiles(event)">
          <p class="upload-zone-text"><strong>Click or drop image(s)</strong> to upload to the carousel</p>
        </label>
        <div class="hero-url-row">
          <input type="url" class="form-input" id="heroCarouselUrlInput" placeholder="Or paste image URL (https://...)">
          <button type="button" class="btn-primary btn-sm hero-url-btn" onclick="addHeroCarouselUrl()">Add URL</button>
        </div>
      </div>

      <div class="form-group" id="heroCarouselExcludedWrap" style="display:none;margin-bottom:0;margin-top:1rem;">
        <label class="form-label">Excluded Album Covers</label>
        <div class="edit-photos-grid" id="heroCarouselExcludedGrid"></div>
      </div>
    </div>
  </div>
</div>

<!-- Floating Admin Button -->
<button type="button" class="admin-btn-float" data-admin-only="true" onclick="openAdmin('album')" title="Admin: Add Albums & Photos" aria-label="Open Admin Panel">
  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="12" cy="12" r="3"></circle>
    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
  </svg>
</button>

<div class="toast" id="toast" role="status" aria-live="polite"></div>

<script src="app.js?v=<?php echo filemtime('app.js'); ?>"></script>
</body>
</html>
