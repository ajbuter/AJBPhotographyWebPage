<!DOCTYPE html>
<!--
  =============================================================================
  AJB Photographs — Portfolio Front-End
  =============================================================================

  @file        index.php
  @project     AJBPhotographyWebPage
  @repository  https://github.com/ajbuter/AJBPhotographyWebPage
  @author      Aiden Buter
  @contact     aiden.buter@gmail.com
  @created     2026

  -----------------------------------------------------------------------------
  PURPOSE
  -----------------------------------------------------------------------------
  This is the main HTML shell for the AJB Photographs portfolio website.
  All CSS lives in styles.css; all JavaScript lives in app.js.

  The site allows Aiden to showcase his photography work organized by category
  (Sports, Automotive, Portraits, Environmental) and by album within each
  category. Visitors can browse albums, view photos in a full-screen lightbox,
  download individual images, and share album links.

  Admin features (creating albums, uploading photos) are only visible to users
  on the local network, as determined by a server-side IP check (/api/is-admin).

  -----------------------------------------------------------------------------
  ARCHITECTURE
  -----------------------------------------------------------------------------
  The front-end operates as a pseudo-SPA using CSS visibility toggling to
  switch between three "pages":
    - Home Page    (#homePage)      — Hero, category grid, about, contact
    - Category Page (#categoryPage) — Album grid filtered by category/sport
    - Album Page   (#albumPage)     — Photo grid for a single album

  State is stored in a single in-memory object (db) which is hydrated from
  the server on page load (GET /api/db) and persisted back after any mutation
  (POST /api/db).

  -----------------------------------------------------------------------------
  KEY FEATURES
  -----------------------------------------------------------------------------
    - Responsive layout (mobile, tablet, desktop)
    - Smooth CSS animations and hover transitions
    - Full-screen photo lightbox with keyboard navigation
    - URL hash routing for shareable album links (#album/album_123)
    - Admin panel (local network only) for album/photo management
    - Image upload via file picker (sent to server /api/upload)
    - Image URL paste import
    - Sport sub-filtering within the Sports category
    - Toast notification system for user feedback
    - Broken image auto-hide via capture-phase error listener

  -----------------------------------------------------------------------------
  DEPENDENCIES (all loaded via CDN — no local install required)
  -----------------------------------------------------------------------------
    Google Fonts:
      - Cormorant Garamond (serif display)
      - DM Sans (body / UI)
      - Bebas Neue (logo / headings)

  -----------------------------------------------------------------------------
  SERVER INTEGRATION
  -----------------------------------------------------------------------------
    GET  /api/db        Load full database on page init
    POST /api/db        Persist database after mutations
    POST /api/upload    Upload image files, receive URL paths
    GET  /api/is-admin  Check if visitor is on local network

  =============================================================================
-->
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>AJB Photographs | Aiden Buter</title>

  <!-- Google Fonts — loaded via CDN, no local install needed -->
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:ital,wght@0,300;0,400;0,600;1,300;1,400&family=DM+Sans:wght@300;400;500&family=Bebas+Neue&display=swap" rel="stylesheet">

  <!-- Site stylesheet -->
  <link rel="stylesheet" href="styles.css?v=<?php echo filemtime('styles.css'); ?>">
</head>
<body>

<!-- =============================================================================
     NAVIGATION BAR
     Fixed top bar with logo, desktop links, Instagram CTA, and mobile hamburger.
     The "scrolled" class is added by JS when the user scrolls past 20px.
============================================================================= -->
<nav id="navbar">
  <!-- Logo — clicking returns to the home page -->
  <a href="#" class="nav-logo" onclick="showHome()">AJB<span>.</span></a>

  <!-- Desktop navigation links — scroll to section on the home page -->
  <ul class="nav-links">
    <li><a href="#work"    onclick="showHome(); setTimeout(()=>document.getElementById('work').scrollIntoView({behavior:'smooth'}),100)">Work</a></li>
    <li><a href="#about"   onclick="showHome(); setTimeout(()=>document.getElementById('about').scrollIntoView({behavior:'smooth'}),100)">About</a></li>
    <li><a href="#contact" onclick="showHome(); setTimeout(()=>document.getElementById('contact').scrollIntoView({behavior:'smooth'}),100)">Contact</a></li>
  </ul>

  <!-- Instagram follow button -->
  <a href="https://instagram.com/ajbphotographs" target="_blank" class="nav-instagram">
    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
      <rect x="2" y="2" width="20" height="20" rx="5"/>
      <circle cx="12" cy="12" r="4"/>
      <circle cx="17.5" cy="6.5" r="1" fill="currentColor" stroke="none"/>
    </svg>
    @ajbphotographs
  </a>

  <!-- Hamburger icon — visible on mobile, triggers mobile nav overlay -->
  <div class="hamburger" onclick="toggleMobile()">
    <span></span><span></span><span></span>
  </div>
</nav>


<!-- =============================================================================
     MOBILE NAVIGATION OVERLAY
     Full-screen nav that slides in from the right on mobile viewports.
============================================================================= -->
<div class="mobile-nav" id="mobileNav">
  <button class="mobile-nav-close" onclick="toggleMobile()">✕</button>
  <a href="#hero"    onclick="showHome();toggleMobile()">Home</a>
  <a href="#work"    onclick="showHome();toggleMobile();setTimeout(()=>document.getElementById('work').scrollIntoView({behavior:'smooth'}),100)">Work</a>
  <a href="#about"   onclick="showHome();toggleMobile();setTimeout(()=>document.getElementById('about').scrollIntoView({behavior:'smooth'}),100)">About</a>
  <a href="#contact" onclick="showHome();toggleMobile();setTimeout(()=>document.getElementById('contact').scrollIntoView({behavior:'smooth'}),100)">Contact</a>
  <a href="https://instagram.com/ajbphotographs" target="_blank">Instagram</a>
</div>


<!-- =============================================================================
     PAGE: HOME
     Contains: Hero, Work/Categories, About, Contact, Footer
============================================================================= -->
<div id="homePage" class="page active">

  <!-- HERO SECTION -->
  <section id="hero">
    <!-- Layered background elements (gradient or cover carousel, grid, glow orbs) -->
    <div class="hero-bg" id="heroBg">
      <div class="hero-carousel-track" id="heroCarouselTrack"></div>
      <div class="hero-carousel-scrim"></div>
    </div>
    <div class="hero-grid"></div>
    <div class="hero-circle hero-circle-1"></div>
    <div class="hero-circle hero-circle-2"></div>

    <!-- Main hero text — all elements animate in with staggered delays -->
    <div class="hero-content">
      <p class="hero-eyebrow">Kansas City · Rolla, MO</p>
      <h1 class="hero-title">Aiden<em> Buter</em></h1>
      <p class="hero-subtitle">Missouri S&T Athletics · Portraits · Events</p>
      <div class="hero-ctas">
        <a href="#work"    class="btn-primary"  onclick="setTimeout(()=>document.getElementById('work').scrollIntoView({behavior:'smooth'}),50)">View Portfolio</a>
        <a href="#contact" class="btn-secondary" onclick="setTimeout(()=>document.getElementById('contact').scrollIntoView({behavior:'smooth'}),50)">Get In Touch</a>
      </div>
    </div>

    <!-- Admin-only button to configure the home page background carousel -->
    <button type="button" class="hero-admin-btn" id="heroCarouselAdminBtn" data-admin-only="true" onclick="openHeroCarouselAdmin()">
      Background Carousel
    </button>

    <!-- Animated scroll prompt at the bottom of the hero -->
    <div class="hero-scroll">
      <div class="hero-scroll-line"></div>
      <span>Scroll</span>
    </div>
  </section>


  <!-- WORK / CATEGORIES SECTION
       Five clickable cards: Sports, Automotive, Portraits, Environmental, Events.
       Each card calls showCategory(name) to navigate to the category page. -->
  <section id="work">
    <div class="container">
      <p class="section-label">Portfolio</p>
      <h2 class="section-title">Explore the<br><em>Collection</em></h2>
    </div>

    <div class="container" style="margin-top:2rem;">

      <!-- ROW 1: Sports (full-width) -->
      <div class="categories-grid categories-grid--single">
        <div class="cat-card" onclick="showCategory('sports')">
          <div class="cat-bg cat-bg-sports"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Sports</span>
            <span class="cat-count" id="sports-count">0 albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
      </div>

      <!-- Section divider label -->
      <div class="personal-work-label">Personal <em>Work</em></div>

      <!-- ROW 2: Automotive, Portraits, Environmental, Events -->
      <div class="categories-grid categories-grid--three">
        <div class="cat-card" onclick="showCategory('automotive')">
          <div class="cat-bg cat-bg-auto"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Automotive</span>
            <span class="cat-count" id="automotive-count">0 albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
        <div class="cat-card" onclick="showCategory('portraits')">
          <div class="cat-bg cat-bg-portrait"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Portraits</span>
            <span class="cat-count" id="portraits-count">0 albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
        <div class="cat-card" onclick="showCategory('environmental')">
          <div class="cat-bg cat-bg-env"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Environmental</span>
            <span class="cat-count" id="environmental-count">0 albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
        <div class="cat-card" onclick="showCategory('events')">
          <div class="cat-bg cat-bg-events"></div>
          <div class="cat-pattern"></div>
          <div class="cat-overlay"></div>
          <div class="cat-info">
            <span class="cat-name">Events</span>
            <span class="cat-count" id="events-count">0 albums</span>
            <div class="cat-arrow">→</div>
          </div>
        </div>
      </div>

    </div>
  </section>


  <!-- ABOUT SECTION -->
  <section id="about">
    <div class="container">
      <div class="about-grid">

        <!-- Left — decorative image placeholder frame -->
        <div class="about-visual">
          <div class="about-img-frame"></div>
          <div class="about-deco"></div>
        </div>

        <!-- Right — biography text and live stats -->
        <div class="about-text">
          <p class="section-label about-label">About the Photographer</p>
          <h2 class="about-title">Capturing<br>moments that<br><em>matter</em></h2>
          <p class="about-bio">Aiden is a photographer and student at Missouri University of Science and Technology in Rolla, MO. What started as a passion for capturing the energy of competition has grown into a full creative practice spanning sports, automotive, portraits, and the natural world.</p>
          <p class="about-bio">With a sharp eye for the decisive moment and an instinct for light, Aiden brings technical discipline and artistic vision to every frame, whether chasing the action on a football field, shooting cars at golden hour, or finding quiet power in a portrait session.</p>
          <p class="about-bio">His work has been featured alongside Missouri S&T athletics and continues to grow through his Instagram page <a href="https://instagram.com/ajbphotographs" target="_blank" style="color:var(--cyan)">@ajbphotographs</a>.</p>

          <!-- Live statistics — populated by updateStats() on page load and navigation -->
          <div class="about-stats">
            <div>
              <span class="about-stat-num" id="stat-albums">0</span>
              <span class="about-stat-label">Albums</span>
            </div>
            <div>
              <span class="about-stat-num" id="stat-photos">0</span>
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


  <!-- CONTACT SECTION
       Left side: contact info items. Right side: contact form (UI only — no backend). -->
  <section id="contact">
    <div class="container">
      <p class="section-label">Get In Touch</p>
      <h2 class="section-title">Let's work<br><em>together</em></h2>
      <div class="contact-grid" style="margin-top:3rem;">

        <!-- Contact info items -->
        <div>
          <p style="color:var(--muted);line-height:1.8;margin-bottom:2rem;font-size:0.95rem;">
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
              <span><a href="https://instagram.com/ajbphotographs" target="_blank">@ajbphotographs</a></span>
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
            <div class="contact-icon">📍</div>
            <div class="contact-info-text">
              <strong>Location</strong>
              <span>Rolla, Missouri · Kansas City, KS</span>
            </div>
          </div>
        </div>

        <!-- Contact form — currently triggers a toast on submit (no backend email handler) -->
        <!-- TODO: Wire up to an email sending service (e.g. Resend, Formspree, Nodemailer) -->
        <div class="contact-form">
          <div class="form-row">
            <div class="form-group">
              <label class="form-label">First Name</label>
              <input type="text" class="form-input" placeholder="Jane">
            </div>
            <div class="form-group">
              <label class="form-label">Last Name</label>
              <input type="text" class="form-input" placeholder="Doe">
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">Email</label>
            <input type="email" class="form-input" placeholder="you@example.com">
          </div>
          <div class="form-group">
            <label class="form-label">Subject</label>
            <input type="text" class="form-input" placeholder="Booking inquiry…">
          </div>
          <div class="form-group">
            <label class="form-label">Message</label>
            <textarea class="form-textarea" placeholder="Tell me about your project…"></textarea>
          </div>
          <button class="btn-primary" onclick="showToast('Message sent! Aiden will be in touch soon.')">Send Message</button>
        </div>

      </div>
    </div>
  </section>


  <!-- FOOTER -->
  <footer>
    <div class="container">
      <p>© 2026 <strong>AJB Photographs</strong> · Aiden Buter</p>
      <p style="margin-top:8px;font-size:0.7rem;">All images are the property of Aiden Buter. Do not reproduce without permission.</p>
    </div>
  </footer>

</div><!-- end #homePage -->


<!-- =============================================================================
     PAGE: CATEGORY
     Rendered dynamically by renderCategoryPage(). Shows album grid filtered
     by the selected category, with optional sport sub-filter tabs for Sports.
============================================================================= -->
<div id="categoryPage" class="page">
  <div class="page-header">
    <div class="container">
      <!-- Breadcrumb — "Home › Sports Photography" -->
      <div class="breadcrumb">
        <a href="#" onclick="showHome()">Home</a>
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
          <!-- New Album button — positioned left of filters for admins -->
          <button class="btn-primary btn-sm" data-admin-only="true" style="padding:10px 22px;" onclick="openAdmin('album')">+ New Album</button>
          <div class="albums-filters" id="albumsFilters">
            <span class="albums-filters-label">Filters</span>
            <select class="form-select albums-filter-select" id="albumSportFilter" onchange="onAlbumFilterChange()" style="display:none;" aria-label="Filter by sport"></select>
            <select class="form-select albums-filter-select" id="albumTagFilter" onchange="onAlbumFilterChange()" aria-label="Filter by tag"></select>
            <button type="button" class="btn-sm btn-edit-album" id="clearAlbumFiltersBtn" onclick="clearAlbumFilters()" style="display:none;">Clear</button>
          </div>
        </div>
      </div>
      <!-- Album cards are injected here by renderAlbumsGrid() -->
      <div class="albums-grid" id="albumsGrid"></div>
    </div>
  </div>
</div>


<!-- =============================================================================
     PAGE: ALBUM VIEW
     Rendered dynamically by renderAlbumPage(). Shows the full photo grid for
     a single album, with breadcrumb, metadata, and share/add-photos actions.
============================================================================= -->
<div id="albumPage" class="page">
  <div class="album-view-header">
    <div class="container">
      <!-- Dynamic breadcrumb — "Home › Sports › Album Name" -->
      <div class="breadcrumb" id="albumBreadcrumb"></div>
      <div class="album-view-meta">
        <span class="album-tag"   id="albumTagDisplay"></span>
        <span style="font-size:0.75rem;color:var(--muted);" id="albumDateDisplay"></span>
      </div>
      <h1 class="section-title" id="albumPageTitle">Album <em>Name</em></h1>
      <div style="display:flex;gap:1rem;margin-top:1.5rem;flex-wrap:wrap;">
        <button class="btn-sm btn-share" onclick="shareAlbum()"> Share Album</button>
        <button class="btn-sm btn-share" onclick="downloadAlbum()"> Download Album</button>
        <!-- Add Photos button — only visible to local network users -->
        <button class="btn-primary btn-sm" style="padding:10px 22px;" onclick="openAdmin('photos')">+ Add Photos</button>
        <!-- Edit Album button — only visible to local network users -->
        <button class="btn-sm btn-edit-album" onclick="openAdmin('edit')" style="padding:10px 22px;">Edit Album</button>
      </div>
    </div>
  </div>
  <div class="container">
    <!-- Album photo count & sort bar -->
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
    <!-- Photo grid injected by renderPhotosGrid() -->
    <div class="album-photos-grid" id="albumPhotosGrid"></div>
  </div>
</div>


<!-- =============================================================================
     LIGHTBOX
     Full-screen image viewer with prev/next navigation, EXIF metadata,
     likes, download count, comments drawer, and download link.
     Opened by openLightbox(index). Closed by clicking backdrop or pressing Esc.
============================================================================= -->
<div class="lightbox" id="lightbox">
  <button class="lightbox-close"            onclick="closeLightbox()">✕</button>
  <button class="lightbox-nav lightbox-prev" onclick="lightboxNav(-1)">‹</button>
  <div class="lightbox-main">
    <div class="lightbox-stage">
      <div class="lightbox-img-wrap">
        <img class="lightbox-img" id="lightboxImg" src="" alt="">
      </div>
      <!-- EXIF metadata bar — dynamically populated from photo.metadata -->
      <div class="lightbox-exif" id="lightboxExif"></div>
      <div class="lightbox-footer">
        <!-- "1 / 12" counter updated by updateLightbox() -->
        <span class="lightbox-caption" id="lightboxCaption"></span>
        <!-- Like button & count -->
        <button class="lightbox-action-btn" id="lightboxLikeBtn" type="button" onclick="toggleLightboxLike()">
          <span id="lightboxLikeIcon">♡</span>
          <span id="lightboxLikeCount">0</span>
        </button>
        <!-- Comments toggle button & count -->
        <button class="lightbox-action-btn" id="lightboxCommentToggle" type="button" onclick="toggleLightboxComments()">
          <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>
          </svg>
          <span id="lightboxCommentCount">0</span>
        </button>
        <!-- Direct download link — href, download attribute, and count updated dynamically -->
        <a class="btn-download" id="lightboxDownload" download onclick="trackPhotoDownload()">
          ↓ Download Full Size <span class="lightbox-dl-badge" id="lightboxDlCount">0</span>
        </a>
      </div>
    </div>

    <!-- Comments drawer — toggled by #lightboxCommentToggle -->
    <aside class="lightbox-comments" id="lightboxCommentsPanel">
      <div class="lightbox-comments-header">
        <span>Comments (<span id="lightboxCommentsPanelCount">0</span>)</span>
        <button type="button" class="lightbox-comments-close" onclick="toggleLightboxComments(false)">✕</button>
      </div>
      <div class="lightbox-comments-list" id="lightboxCommentsList"></div>
      <form class="lightbox-comment-form" onsubmit="submitLightboxComment(event)">
        <input type="text" class="lightbox-comment-input" id="commentAuthorInput" placeholder="Your name (optional)" maxlength="60">
        <div class="lightbox-comment-row">
          <textarea class="lightbox-comment-textarea" id="commentBodyInput" placeholder="Add a comment…" maxlength="1000" required></textarea>
          <button type="submit" class="lightbox-comment-submit">Post</button>
        </div>
      </form>
    </aside>
  </div>
  <button class="lightbox-nav lightbox-next" onclick="lightboxNav(1)">›</button>
</div>


<!-- =============================================================================
     ADMIN PANEL
     Modal overlay for creating albums and uploading photos.
     Only shown to local network users (hidden via JS after /api/is-admin check).
============================================================================= -->
<div class="admin-panel" id="adminPanel">
  <div class="admin-modal">

    <!-- Panel header with title, EXIF backfill actions, and close button -->
    <div class="admin-modal-header" style="gap:0.75rem;flex-wrap:wrap;">
      <h2 class="admin-modal-title" id="adminTitle">Admin Panel</h2>
      <div style="display:flex;align-items:center;gap:0.5rem;flex-wrap:wrap;">
        <button type="button" class="btn-sm btn-edit-album" onclick="closeAdmin(); openHeroCarouselAdmin();" title="Configure Home Page Background Carousel">Home Carousel</button>
        <button type="button" class="btn-sm btn-share" id="syncExifBtn" onclick="backfillExistingExif(false)" title="Fill missing EXIF metadata across all albums">↻ Sync EXIF</button>
        <button type="button" class="btn-sm btn-edit-album" id="forceExifBtn" onclick="backfillExistingExif(true)" title="Force re-extract and overwrite EXIF metadata on all albums">Force EXIF (All Albums)</button>
        <button class="admin-close" onclick="closeAdmin()">✕</button>
      </div>
    </div>

    <div class="admin-body">

      <!-- Tab switcher: New Album | Add Photos | Edit Album -->
      <div class="admin-tabs" id="adminTabs">
        <button class="admin-tab active" onclick="switchAdminTab('album')">New Album</button>
        <button class="admin-tab"        onclick="switchAdminTab('photos')">Add Photos</button>
        <button class="admin-tab"        onclick="switchAdminTab('edit')">Edit Album</button>
      </div>

      <!-- ================================================================
           TAB: NEW ALBUM
           Fields: Name, Category, Sport (conditional), Date, Tags, Cover
      ================================================================ -->
      <div class="admin-tab-content active" id="tabAlbum">

        <div class="form-group">
          <label class="form-label">Album Name</label>
          <input type="text" class="form-input" id="albumName" placeholder="e.g. S&T vs Mizzou — Football">
        </div>

        <div class="form-group">
          <label class="form-label">Category</label>
          <!-- Changing this triggers toggleSportGroup() to show/hide the sport select -->
          <select class="form-select" id="albumCategory">
            <option value="sports">Sports</option>
            <option value="automotive">Automotive</option>
            <option value="portraits">Portraits</option>
            <option value="environmental">Environmental</option>
            <option value="events">Events</option>
          </select>
        </div>

        <!-- Sport selector — only visible when Category = "sports" -->
        <div class="form-group" id="sportTypeGroup">
          <label class="form-label">Sport</label>
          <select class="form-select" id="albumSport">
            <option value="Football">Football</option>
            <option value="Soccer">Soccer</option>
            <option value="Basketball">Basketball</option>
            <option value="Baseball">Baseball</option>
            <option value="Softball">Softball</option>
            <option value="Volleyball">Volleyball</option>
            <option value="Track & Field">Track &amp; Field</option>
            <option value="Swimming">Swimming</option>
            <option value="Tennis">Tennis</option>
            <option value="Rugby">Rugby</option>
            <option value="Other">Other</option>
          </select>
        </div>

        <div class="form-group">
          <label class="form-label">Game / Event Date</label>
          <input type="date" class="form-input" id="albumDate">
        </div>

        <div class="form-group">
          <label class="form-label">Tags (comma-separated)</label>
          <input type="text" class="form-input" id="albumTags" placeholder="e.g. NCAA, Home, 2025">
        </div>

        <!-- Cover photo upload — file is sent to /api/upload, URL stored in pendingCoverDataUrl -->
        <div class="form-group">
          <label class="form-label">Cover Photo</label>
          <div class="upload-zone" id="coverUploadZone" onclick="document.getElementById('coverInput').click()">
            <input type="file" id="coverInput" accept="image/*" onchange="handleCoverUpload(event)" style="display:none">
            <div class="upload-zone-icon" aria-hidden="true">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/></svg>
            </div>
            <p class="upload-zone-text"><strong>Click to upload</strong> cover image</p>
            <p class="upload-zone-text" style="font-size:0.7rem;margin-top:4px;color:var(--muted)">JPG, PNG, WEBP</p>
          </div>
          <!-- Preview of the selected cover image — hidden until a file is chosen -->
          <div id="coverPreviewWrap" style="margin-top:0.75rem;display:none;">
            <img id="coverPreviewImg" style="width:100%;max-height:160px;object-fit:cover;border-radius:8px;" src="" alt="Cover">
          </div>
        </div>

        <button class="btn-primary" style="width:100%;padding:14px;" onclick="createAlbum()">Create Album</button>
      </div>


      <!-- ================================================================
           TAB: ADD PHOTOS
           Three sub-tabs: Upload Files | Paste URLs | Lightroom hint
      ================================================================ -->
      <div class="admin-tab-content" id="tabPhotos">

        <!-- Album selector — populated by populateAlbumSelect() -->
        <div class="form-group">
          <label class="form-label">Select Album</label>
          <select class="form-select" id="photoAlbumSelect"></select>
        </div>

        <!-- Sub-tab switcher: Upload Files | Paste URLs | JSON | CSV | Lightroom -->
        <div class="admin-tabs" style="margin-top:1rem;margin-bottom:0;flex-wrap:wrap;">
          <button class="admin-tab active" onclick="switchPhotoTab('upload')"    id="ptab-upload">Upload Files</button>
          <button class="admin-tab"        onclick="switchPhotoTab('url')"       id="ptab-url">Paste URLs</button>
          <button class="admin-tab"        onclick="switchPhotoTab('json')"      id="ptab-json">JSON Upload</button>
          <button class="admin-tab"        onclick="switchPhotoTab('csv')"       id="ptab-csv">CSV Upload</button>
          <button class="admin-tab"        onclick="switchPhotoTab('lightroom')" id="ptab-lightroom">Lightroom</button>
        </div>

        <!-- SUB-TAB: Upload Files — sends files to /api/upload -->
        <div id="photoTabUpload" style="margin-top:1rem;">
          <div class="upload-zone" onclick="document.getElementById('photosInput').click()">
            <input type="file" id="photosInput" accept="image/*" multiple onchange="handlePhotosUpload(event)" style="display:none">
            <div class="upload-zone-icon" aria-hidden="true">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
            </div>
            <p class="upload-zone-text"><strong>Click or drag</strong> to upload photos</p>
            <p class="upload-zone-text" style="font-size:0.7rem;margin-top:4px;color:var(--muted)">Multiple files supported · EXIF metadata extracted automatically</p>
          </div>
          <!-- Thumbnail grid of pending uploads — populated by handlePhotosUpload() -->
          <div class="upload-preview" id="uploadPreview"></div>
        </div>

        <!-- SUB-TAB: Paste URLs — for importing from external image sources -->
        <div id="photoTabUrl" style="display:none;margin-top:1rem;">
          <div class="form-group">
            <label class="form-label">Image URLs (one per line)</label>
            <textarea class="form-textarea" id="photoUrls" style="min-height:120px;"
              placeholder="https://example.com/photo1.jpg&#10;https://example.com/photo2.jpg"></textarea>
          </div>
        </div>

        <!-- SUB-TAB: JSON Upload — bulk import via /api/import -->
        <div id="photoTabJson" style="display:none;margin-top:1rem;">
          <div class="upload-zone" onclick="document.getElementById('jsonImportInput').click()">
            <input type="file" id="jsonImportInput" accept=".json,application/json" onchange="handleImportFileSelect('json', event)" style="display:none">
            <div class="upload-zone-icon" aria-hidden="true">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            </div>
            <p class="upload-zone-text"><strong>Click to select</strong> a JSON file</p>
            <p class="upload-zone-text" id="jsonImportFileName" style="font-size:0.72rem;margin-top:4px;color:var(--muted)">No file selected</p>
          </div>
          <div class="lightroom-hint" style="margin-top:0.75rem;margin-bottom:0;">
            <strong>JSON format</strong>
            Accepts <code>{"records": [...]}</code> or an array of objects with <code>file_path</code> (plus optional <code>album_id</code>, <code>file_name</code>, <code>camera</code>, <code>lens</code>, <code>aperture</code>, <code>focal_length</code>, <code>shutter_speed</code>, <code>date_taken</code>, <code>tags</code>). Missing <code>album_id</code> uses the selected album above.
            <div style="margin-top:0.5rem;">
              <a href="/api/export?format=json" target="_blank" style="color:var(--cyan-dark);font-weight:500;">↓ Download current JSON export template</a>
            </div>
          </div>
        </div>

        <!-- SUB-TAB: CSV Upload — bulk import via /api/import -->
        <div id="photoTabCsv" style="display:none;margin-top:1rem;">
          <div class="upload-zone" onclick="document.getElementById('csvImportInput').click()">
            <input type="file" id="csvImportInput" accept=".csv,text/csv" onchange="handleImportFileSelect('csv', event)" style="display:none">
            <div class="upload-zone-icon" aria-hidden="true">
              <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="9" y1="21" x2="9" y2="9"/></svg>
            </div>
            <p class="upload-zone-text"><strong>Click to select</strong> a CSV file</p>
            <p class="upload-zone-text" id="csvImportFileName" style="font-size:0.72rem;margin-top:4px;color:var(--muted)">No file selected</p>
          </div>
          <div class="lightroom-hint" style="margin-top:0.75rem;margin-bottom:0;">
            <strong>CSV columns</strong>
            Header row with <code>file_path</code> (and optional <code>album_id</code>, <code>file_name</code>, <code>camera</code>, <code>lens</code>, <code>exposure</code>, <code>aperture</code>, <code>focal_length</code>, <code>shutter_speed</code>, <code>date_taken</code>, <code>tags</code>). Rows without <code>album_id</code> use the selected album above.
            <div style="margin-top:0.5rem;">
              <a href="/api/export?format=csv" target="_blank" style="color:var(--cyan-dark);font-weight:500;">↓ Download current CSV export template</a>
            </div>
          </div>
        </div>

        <!-- SUB-TAB: Lightroom — instructions for importing from Adobe Lightroom Web -->
        <div id="photoTabLightroom" style="display:none;margin-top:1rem;">
          <div class="lightroom-hint">
            <strong>How to import from Lightroom</strong>
            Lightroom Web share links don't expose a public API, but you can still import quickly:<br><br>
            1. Open your Lightroom Web shared album in a browser.<br>
            2. Right-click each photo → "Copy image address" and paste the URLs in the <strong>Paste URLs</strong> tab.<br>
            3. Or export photos locally and drag them into <strong>Upload Files</strong>.<br><br>
            <strong>Tip:</strong> Use Google Photos shared albums — right-click any photo → "Open image in new tab" to get a direct URL.
          </div>
          <div class="form-group">
            <label class="form-label">Lightroom Web Share URL (for reference)</label>
            <input type="url" class="form-input" placeholder="https://lightroom.adobe.com/shares/...">
          </div>
        </div>

        <button class="btn-primary" style="width:100%;padding:14px;margin-top:1.25rem;" onclick="addPhotosToAlbum()">Add Photos to Album</button>
      </div>


      <!-- ================================================================
           TAB: EDIT ALBUM
           Fields: Select album, Name, Category, Sport, Date, Tags, Cover,
           photo removal grid, and delete album.
      ================================================================ -->
      <div class="admin-tab-content" id="tabEdit">

        <!-- Album selector -->
        <div class="form-group">
          <label class="form-label">Select Album to Edit</label>
          <select class="form-select" id="editAlbumSelect" onchange="loadAlbumForEdit()"></select>
        </div>

        <!-- Edit fields — shown after album is selected -->
        <div id="editAlbumFields" style="display:none;">

          <div class="form-group">
            <label class="form-label">Album Name</label>
            <input type="text" class="form-input" id="editAlbumName">
          </div>

          <div class="form-group">
            <label class="form-label">Category</label>
            <select class="form-select" id="editAlbumCategory" onchange="toggleEditSportGroup()">
              <option value="sports">Sports</option>
              <option value="automotive">Automotive</option>
              <option value="portraits">Portraits</option>
              <option value="environmental">Environmental</option>
              <option value="events">Events</option>
            </select>
          </div>

          <div class="form-group" id="editSportTypeGroup">
            <label class="form-label">Sport</label>
            <select class="form-select" id="editAlbumSport">
              <option value="Football">Football</option>
              <option value="Soccer">Soccer</option>
              <option value="Basketball">Basketball</option>
              <option value="Baseball">Baseball</option>
              <option value="Softball">Softball</option>
              <option value="Volleyball">Volleyball</option>
              <option value="Track & Field">Track &amp; Field</option>
              <option value="Swimming">Swimming</option>
              <option value="Tennis">Tennis</option>
              <option value="Rugby">Rugby</option>
              <option value="Other">Other</option>
            </select>
          </div>

          <div class="form-group">
            <label class="form-label">Game / Event Date</label>
            <input type="date" class="form-input" id="editAlbumDate">
          </div>

          <div class="form-group">
            <label class="form-label">Tags (comma-separated)</label>
            <input type="text" class="form-input" id="editAlbumTags">
          </div>

          <!-- Cover photo update -->
          <div class="form-group">
            <label class="form-label">Cover Photo</label>
            <div style="display:flex;gap:0.75rem;align-items:center;flex-wrap:wrap;">
              <div id="editCoverCurrentWrap" style="flex-shrink:0;">
                <img id="editCoverCurrentImg" style="width:80px;height:60px;object-fit:cover;border-radius:6px;border:1px solid var(--border);" src="" alt="Current cover">
              </div>
              <div style="flex:1;min-width:140px;">
                <div class="upload-zone" style="padding:12px;" onclick="document.getElementById('editCoverInput').click()">
                  <input type="file" id="editCoverInput" accept="image/*" onchange="handleEditCoverUpload(event)" style="display:none">
                  <p class="upload-zone-text" style="font-size:0.75rem;margin:0;"><strong>Click to change</strong> cover</p>
                </div>
              </div>
            </div>
            <!-- Or pick from existing photos -->
            <p style="font-size:0.72rem;color:var(--muted);margin-top:0.5rem;">Or click any photo below to set it as the cover.</p>
          </div>

          <!-- Photo management grid -->
          <div class="form-group">
            <label class="form-label">Photos <span id="editPhotoCount" style="color:var(--muted);font-weight:400;"></span></label>
            <div class="edit-photos-grid" id="editPhotosGrid"></div>
          </div>

          <!-- Add more photos to this album -->
          <div class="form-group">
            <label class="form-label">Add More Photos</label>
            <div class="upload-zone" onclick="document.getElementById('editMorePhotosInput').click()">
              <input type="file" id="editMorePhotosInput" accept="image/*" multiple onchange="handleEditMorePhotos(event)" style="display:none">
              <div class="upload-zone-icon" style="font-size:1.4rem;" aria-hidden="true">
                <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"/><circle cx="12" cy="13" r="4"/></svg>
              </div>
              <p class="upload-zone-text"><strong>Click</strong> to upload more photos</p>
            </div>
            <div class="upload-preview" id="editUploadPreview"></div>
          </div>

          <!-- Save / Delete row -->
          <div style="display:flex;gap:0.75rem;margin-top:0.5rem;">
            <button type="button" class="btn-primary" style="flex:1;padding:14px;" onclick="saveAlbumEdits()">Save Changes</button>
            <button type="button" class="btn-delete" style="padding:14px 18px;" onclick="deleteAlbum()" title="Delete entire album">Delete</button>
          </div>

        </div><!-- end #editAlbumFields -->
      </div><!-- end #tabEdit -->

    </div><!-- end .admin-body -->
  </div><!-- end .admin-modal -->
</div><!-- end #adminPanel -->


<!-- =============================================================================
     HOME BACKGROUND CAROUSEL ADMIN MODAL
     Admin-only modal on the home page to toggle the hero background carousel,
     assign Desktop (Landscape) vs Mobile (Portrait) tags in the database,
     manually upload/add images, and remove/restore album cover images.
============================================================================= -->
<div class="admin-panel" id="heroCarouselModal">
  <div class="admin-modal admin-modal--wide">
    <div class="admin-modal-header">
      <h2 class="admin-modal-title">Home Background Carousel</h2>
      <button type="button" class="admin-close" onclick="closeHeroCarouselAdmin()">✕</button>
    </div>
    <div class="admin-body">
      <div class="hero-carousel-toggle-row">
        <div>
          <strong style="display:block;font-size:0.9rem;color:var(--charcoal);">Enable Background Carousel</strong>
          <span style="font-size:0.75rem;color:var(--muted);">Horizontal covers/images show on desktop landscape; tagged portrait images show on portrait/mobile screens. When off, the cyan gradient is shown.</span>
        </div>
        <label class="toggle-switch">
          <input type="checkbox" id="heroCarouselEnabledToggle" onchange="toggleHeroCarouselFeature(this.checked)">
          <span class="toggle-slider"></span>
        </label>
      </div>

      <div class="hero-admin-split">
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">Desktop / Landscape Slides <span id="heroCarouselLandscapeCount" style="color:var(--muted);font-weight:400;"></span></label>
          <div class="edit-photos-grid hero-carousel-grid" id="heroCarouselLandscapeGrid"></div>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">Portrait / Mobile Slides <span id="heroCarouselPortraitCount" style="color:var(--muted);font-weight:400;"></span></label>
          <div class="edit-photos-grid hero-carousel-grid" id="heroCarouselPortraitGrid"></div>
        </div>
      </div>

      <div class="form-group" style="margin-top:1.25rem;padding-top:1.25rem;border-top:1px solid var(--border);">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:0.75rem;flex-wrap:wrap;margin-bottom:0.6rem;">
          <label class="form-label" style="margin-bottom:0;">Assign Tags to Database Covers &amp; Photos</label>
          <select class="form-select" id="heroPickerAlbumSelect" onchange="renderHeroCarouselPicker()" style="width:auto;min-width:210px;padding:6px 10px;font-size:0.8rem;"></select>
        </div>
        <p style="font-size:0.74rem;color:var(--muted);margin-bottom:0.65rem;">Tag any cover or album photo for Desktop Landscape, Portrait, or Both. Portrait photos are automatically skipped on wide desktop screens unless explicitly tagged Landscape.</p>
        <div class="edit-photos-grid hero-carousel-picker-grid" id="heroCarouselPickerGrid"></div>
      </div>

      <div class="form-group" style="margin-top:1.25rem;padding-top:1.25rem;border-top:1px solid var(--border);">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:0.75rem;flex-wrap:wrap;margin-bottom:0.6rem;">
          <label class="form-label" style="margin-bottom:0;">Manually Upload or Add URL</label>
          <select class="form-select" id="heroCarouselAddRole" style="width:auto;padding:6px 10px;font-size:0.78rem;">
            <option value="auto">Auto-detect orientation</option>
            <option value="landscape">Tag as Landscape (Desktop)</option>
            <option value="portrait">Tag as Portrait (Mobile)</option>
            <option value="both">Tag as Both</option>
          </select>
        </div>
        <label class="upload-zone" for="heroCarouselFileInput" style="display:block;padding:1.1rem;">
          <input type="file" id="heroCarouselFileInput" accept="image/*" multiple onchange="addHeroCarouselFiles(event)">
          <p class="upload-zone-text"><strong>Click or drop image(s)</strong> to upload to the carousel</p>
        </label>
        <div style="display:flex;gap:0.5rem;margin-top:0.75rem;">
          <input type="url" class="form-input" id="heroCarouselUrlInput" placeholder="Or paste image URL (https://...)">
          <button type="button" class="btn-primary btn-sm" style="padding:10px 18px;white-space:nowrap;" onclick="addHeroCarouselUrl()">Add URL</button>
        </div>
      </div>

      <div class="form-group" id="heroCarouselExcludedWrap" style="display:none;margin-bottom:0;margin-top:1rem;">
        <label class="form-label">Excluded Album Covers</label>
        <div class="edit-photos-grid" id="heroCarouselExcludedGrid"></div>
      </div>
    </div>
  </div>
</div>


<!-- Floating admin gear button — hidden for external visitors by JS init -->
<button class="admin-btn-float" onclick="openAdmin('album')" title="Admin: Add Albums & Photos" aria-label="Open Admin Panel">
  <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    <circle cx="12" cy="12" r="3"></circle>
    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
  </svg>
</button>

<!-- Toast notification element — shown/hidden by showToast() -->
<div class="toast" id="toast"></div>


<!-- Application logic -->
<script src="app.js?v=<?php echo filemtime('app.js'); ?>"></script>
</body>
</html>