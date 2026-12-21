# AI Handover: SEO Boster (with SEO Pilot Integration, Rich Schema & SEMrush Live Engine)

**Project Name:** SEO Boster (with 1-Click Master Restore Safeguard, Existing Design Protection, Standalone Content & Image Updater, SEO Pilot Architecture, Rich Schema Engine, Autonomous Keyword Engine & SEMrush Live API)  
**Author / Plugin Name:** Rajvardhan Singh Rathore / SEO Boster  
**Last Updated:** 2026-12-21 IST (Asia/Kolkata)  
**Current Plugin Version:** **2.5.5** (`01-PLUGIN-INSTALL/seo-boster-v2.5.5.zip`)  
**Target Environment:** WordPress 6.0+ (PHP 7.4+), Divi 4+, Elementor Pro, ACF Pro, Rank Math SEO / Yoast SEO  

---

## 1. Context, User Preferences, and Communication Style

- **User Language & Tone:** Simple Roman Hindi / Hinglish using English technical terms. Short, direct, clear answers.
- **Punctuation Rule:** Do NOT use em dashes (—) or en dashes (–) in written replies. Use normal hyphens (-), colons, or parentheses.
- **Working Style & Philosophy:**
  - One-click and automatic by default.
  - Agency credentials pre-configured in `includes/agency-config.php` so client sites work out-of-the-box without manual typing.
  - Never let an API error stop the SEO workflow: if SEMrush returns 403 or runs out of units, seamless zero-downtime fallback to live Google Suggest engine.
  - All zip packaging MUST strictly use forward slashes (`/`) so Linux/WordPress servers extract seamlessly without "Plugin file does not exist" errors.
  - Never store raw secrets or passwords in public documents.

---

## 2. Requirements & Specification Tracking

| Req ID | Requirement Description | Source | Status |
|---|---|---|---|
| R001 | Keyword Adder: Score existing pages, place keywords in natural sentence via `the_content` filter without altering original post content. | SEO Boster v1.0.0 | Completed |
| R002 | Area Pages: Bulk generation of Service x Location landing pages into `areas-we-serve` CPT with ACF field population (61 fields). | SEO Boster v1.1.0 - 1.9.0 | Completed |
| R003 | 1-Click Site Setup: Auto-install ACF configuration, Divi Theme Builder template, Elementor template support. | SEO Boster v1.3.0 | Completed |
| R004 | Site Look & Brand Adaptation: Measure homepage typography and buttons, bake directly into Divi Theme Builder templates. | SEO Boster v1.7.0 - 1.8.5 | Completed |
| R005 | Stock Images & Dynamic Alt Tags: Magnific stock photo integration, Media Library matching, SEO file copies with localized alt text. | SEO Boster v1.8.0 - 1.8.4 | Completed |
| R006 | Dynamic Navigation & Hub Page: Multi-tier "Areas We Serve > Location > Services" dropdown and `/service-areas/` hub page. | SEO Boster v1.6.0 - 1.8.3 | Completed |
| R007 | SEMrush Bulk CSV Drop-In: 1-click query generator helper (`{Service} {City}`) and drag-and-drop CSV parser with clustering engine (Volume & KD matching). | SEO Pilot Spec (handoff.md) | Completed (v2.0.0) |
| R008 | Dual-Mode Page Architecture: Split UI into Tab 1 (Core & Service Pages Audit & Optimizer) and Tab 2 (Service Area Bulk Engine). | SEO Pilot Spec (handoff.md) | Completed (v2.0.0) |
| R009 | Rank Math 85+ Postmeta Injection: Deterministic rubric (title first 50%, desc first sentence, body first 10%, H2/H3 subheadings, keyword density 1.0-1.4%, 800-1200 words). | SEO Pilot Spec (handoff.md) | Completed (v2.0.0) |
| R010 | ACF Read-Before-Write & Non-Destructive Sync: Mode A (Smart Sync), Mode B (Score < 80 only), Mode C (Full Polish) with granular toggles. | SEO Pilot Spec (handoff.md) | Completed (v2.0.0) |
| R011 | Divi Blurb & Gallery Image Alt Fix: Shortcode parameter injection (`image_alt`) + runtime `the_content` output filter (priority 999). | SEO Pilot Spec (handoff.md) | Completed (v2.0.0) |
| R012 | Enterprise Safety & Rollback: Draft mode default, side-by-side Review & Approval Table, 1-click rollback snapshot (`_seob_backup_snapshot`). | SEO Pilot Spec (handoff.md) | Completed (v2.0.0) |
| R013 | Rich JSON-LD Schema Markup Engine on All Pages: LocalBusiness / Organization, Service schema, FAQPage schema (auto-extracted from ACF fields and Divi accordions), BreadcrumbList, WebPage schema with dedicated settings dashboard. | User Request (2026-11-20) | Completed (v2.0.0) |
| R014 | Autonomous Keyword Research & Search Volume Engine: In-plugin SEMrush alternative querying live Google Suggest API across 5 intent seeds; calculating realistic monthly Search Volume, KD% difficulty (0-100), Intent Badges, estimated CPC, with 1-click pipe to Area Pages and Keyword Adder, plus CSV export. | User Request (2026-11-20) | Completed (v2.1.0) |
| R015 | Built-in SEMrush Live API Engine & Default PAT Token: Embed agency SEMrush PAT token (`semrtkn-pat-...`) as default in `includes/agency-config.php`, live v4 API integration with 7-day metric cache, 1-click connection tester, and automatic zero-downtime fallback to live Google Suggest engine. | User Request (2026-11-20) | Completed (v2.2.0) |
| R016 | Standalone Existing Pages Content & Image Updater (`modules/content-updater/`): Separate module for existing client sites where Area Pages or normal pages already exist. Scans ACF, Divi, Elementor, and WP Block pages; flags duplicate content % & shared photos; rewrites content uniquely per page with anti-duplicate memory & creative local angles (preserving design/slugs); swaps unique photos per page (Magnific, Media Library rotation, Pexels, Custom Multi-Photo Pool); includes Zero-AI Bulk Find & Replace with Dry-Run preview and pre-update Snapshot + Batch Rollback. | User Request (2026-12-01) | Completed (v2.3.0) |
| R017 | Existing Site Design Protection & Design/Style Controls: Never override site's existing design (`builtin` template) or live navigation menu automatically on plugin install (`SEOB_AP_Design` defaults to `'existing'`, `SEOB_AP_Nav` defaults `'auto' => 0`). Inside `Content & Image Updater`, add `3. Design & Style (Keep Existing)` tab (`SEOB_CU_Designer`) with Active Design Guard, 1-click Disable Plugin Override, per-row `Edit Design` links, Optional Non-Destructive Visual & CSS Tweaks (off by default), Bulk Divi/Elementor Brand Color Swapper, and Bulk WP Page Template / Divi Layout Updater with snapshot rollback. | User Request (2026-12-01) | Completed (v2.4.0) |
| R018 | 1-Click Top Master Restore Everything Back to Original Safeguard: Prominent button at the top of `Content & Image Updater` (visible on every tab) that restores all changed content, images, SEO meta, brand colors, page templates/Divi layouts, and optional Style Tweaks back to their exact pre-change original state across single or multi-step edits, clears caches, and updates queue job states. | User Request (2026-12-01) | Completed (v2.5.0) |
| R019 | Elementor sites work out of the box (found on funtastikballoons.com, Elementor Pro + Hello Elementor): with Design = existing and no template, Area pages were empty (ACF-only content). `SEOB_AP_Design::area_has_template()` (Elementor Pro single conditions / Divi `_et_use_on`) + `ensure_design()` called before every new job; front fallback to the built-in layout when no template shows the page; Design tab warning. Elementor layout: last section linked to section_7 heading/description/background/call button; section_5_right_image is a photo (photo_fields, page copies, `used_image_fields()` reads acf-image tags of the installed Elementor template); fresh install drafts the old plugin template. `SEOB_RankMath_Bridge::in_city()` stops "in {city}" being added twice (titles, metas, image names). | User Request (2026-12-21) | Completed (v2.5.1) |
| R020 | Elementor Pro Mega Menu headers (funtastikballoons.com header = `mega-menu` widget, items in widget settings, not a WP menu): `SEOB_AP_Nav::sync_mega()` edits `_elementor_data` of every published Elementor header template: `menu_items` entry `_id = seobaws` + content box at the same index (isInner, isLocked), row container (flex wrap, row settings copied from the site's first dropdown) with one column per tree group: heading + icon-list cloned from the site's own dropdown widgets (globals kept), links to the Area pages. Inserted before the first contact/book/quote item. Called from `build_menu()` (works even without a WP menu), `remove_menu( true )` on "Remove from menu", `mega_once()` on admin_init once after update. Clears `_elementor_css`, `_elementor_element_cache`, `_elementor_page_assets` and Elementor file cache. Tested on a copy of the real header structure (insert, idempotent re-sync, exact removal). | User Request (2026-12-21) | Completed (v2.5.2) |
| R021 | Yoast/Rank Math showed 0 words, no internal links, no keyphrase on Area pages (content only in ACF). New `SEOB_AP_Editor_SEO` + `assets/js/editor-seo.js`: on areas-we-serve edit screens, builds HTML from ACF fields (live values, saved fallback) and feeds it through `YoastSEO.app.registerModification('content')` and Rank Math `rank_math_content` filter. Writer: AI keyword 2-4 words without city (`SEOB_AP_Writer::short_keyword`), must be in first sentence of section_2_description (fallback lead "Looking for ...?"), meta desc must contain keyword, `build_calibrated_desc` max 155 chars. `fix_existing()` once on admin_init (option `seob_ap_kw_fix_253`) fixes older pages without AI. Tested live on funtastikballoons.com page 4810 in the editor (not saved): textLength, internalLinks, images, introductionKeyword, keyphraseLength pass; outbound links need a manual link; density for old pages stays orange. | User Request (2026-12-21) | Completed (v2.5.3) |
| R022 | 2.5.3 regression: `wp_enqueue_script` deps listed both `yoast-seo-post-edit` and `yoast-seo-post-edit-classic`, so Yoast loaded post-edit.js twice plus classic-editor.js (console: Store "yoast-seo/editor" is already registered) and the Yoast box showed empty title/meta description. Fix: no deps, script starts after window load + 1.5s and polls. `fix_page()` no longer rebuilds meta desc/title (only focus keyword + intro lead) and stores `_seob_pre253` backup. On funtastikballoons.com 2.5.3 had rewritten 6 meta descriptions (4815, 4850, 4860, 4880, 4935, 4980; 4980 was already a 2.5.0 fallback); originals were not recoverable, so new ones in the site's style were written via REST (`_yoast_wpseo_metadesc`). All 36 slugs and SEO titles verified unchanged. | User Request (2026-12-21) | Completed (v2.5.4) |
| R023 | User's new Elementor layout `C:\\Users\\digit\\Downloads\\elementor ACF Layout.json` (copy in `05-ORIGINAL-INPUTS/elementor ACF Layout (2026-12-21).json`) is now `modules/area-pages/data/elementor-layout.json`. Same 7 sections and field keys as before; buttons already acf-url tags. Patched: last section (content[6]) background_image, heading and text-editor made dynamic (section_7_background_image / section_7_heading / section_7_description) because the file still had Rainbow Lakes AC text and photo id 2001. About Us link (funtastikballoons.com/about/) is rewritten to the install site by `adapt()` (tested). Use this structure for Elementor from now on. | User Request (2026-12-21) | Completed (v2.5.5) |

---

## 3. Decisions & Architectural Blueprint

- **D001 (Modular Architecture):** Keep SEO Boster's clean OOP module system (`SEOB_Module`, `SEOB_Plugin`). Modules remain independent cards on dashboard.
- **D002 (Integration Strategy for SEO Pilot):** All 6 pillars integrated into core and area pages modules.
- **D003 (Rich Schema Engine):** Complete schema graph injected into `wp_head`.
- **D004 (SEMrush Live API & Agency PAT Token):**
  - Configured default token in `includes/agency-config.php` (`SEOB_DEFAULT_SEMRUSH_KEY`).
  - Precedence: DB option (`seob_semrush_api_key`) -> `wp-config.php` constant (`SEOB_SEMRUSH_KEY`) -> Agency default constant (`SEOB_DEFAULT_SEMRUSH_KEY`).
  - Native v4 API endpoint: `https://api.semrush.com/apis/v4/keywords/v1/metrics` with `Authorization: Apikey <KEY>`.
  - Zero-downtime fallback: If token returns 403 (needs active API units or permissions), plugin displays a clear status and seamlessly uses the live Google Suggest engine without breaking client workflows.
  - 1-Click "Test Connection" status checker in Keyword Research admin panel.
  - Data Source badges (`SEMrush` or `Live Google`) per keyword in results table and CSV exports.
- **D005 (Standalone Existing Pages Updater & Existing Design Protection - v2.3.0 / v2.4.0):**
  - Kept completely separate in `modules/content-updater/` (`SEOB_Content_Updater`, `SEOB_CU_Analyzer`, `SEOB_CU_Transformer`, `SEOB_CU_Designer`, `SEOB_CU_Jobs`) so Area Pages creation & Core Pages modules remain untouched.
  - Default install design mode is `'existing'` (never overrides `template_include` with `single-area.php` or alters menus on install); `Area Pages > Setup` only installs SCO layout when explicitly run.
  - Supports 4 storage layers automatically: ACF fields, Divi Builder shortcodes (preserving `_builder_version`, styles, and `@ET-DC@` dynamic bindings), Elementor `_elementor_data` JSON widgets, and Gutenberg/Classic HTML.
  - Extended `SEOB_Backup_Manager` to also snapshot `_thumbnail_id`, `_elementor_data`, `_wp_page_template`, `_et_pb_page_layout`, `_et_pb_show_title`, and raw ACF postmeta values so Elementor, featured images, and page layouts restore cleanly on rollback.

- **D006 (1-Click Top Master Restore Safeguard - v2.5.0):**
  - `SEOB_Backup_Manager` refactored with `capture_snapshot()` / `apply_snapshot()`, permanent pre-first-edit baseline postmeta (`ORIGINAL_META_KEY = '_seob_cu_original_snapshot'`), `'seq' => uniqid('', true)` collision-free ordering for same-second edits, and custom photo meta (`_image|photo|banner_img|hero_img`) capture + Divi/Elementor cache clearing on rollback.
  - `SEOB_CU_Transformer::process_post()` / `find_and_replace()` and `SEOB_CU_Designer::swap_colors()` / `apply_layout_attributes()` pass `$preserve_original = true` to `create_snapshot()`.
  - `SEOB_Content_Updater::render_page()` renders the Top 1-Click Master Restore bar above the tabs switch (`admin_post_seob_cu_restore_all` -> `handle_restore_everything()` -> `restore_all_to_original()`), reverting all original snapshots (`restore_all_originals()`), resetting Style Tweaks and `SEOB_AP_Design` overrides, and marking done/active jobs via `SEOB_CU_Jobs::mark_all_rolled_back()`. `uninstall.php` removes `_seob_cu_original_snapshot`.

---

## 4. Current State & Site Inventory

- **Git Repository:** `https://github.com/rajvardhan4/SEO-BOOSTER.git` (Branch `main`, v2.5.1 pushed). Repository is PUBLIC and `includes/agency-config.php` holds the agency keys: make it private and rotate the keys.
- **Plugin Source:** `02-SOURCE-CODE/seo-boster/` (v2.5.0 - all 51 PHP files passed PHP 8.2.29 linting with 0 errors; all 8 integration tests in `06-TEST-TOOLS/test-content-updater.php` passed).
- **Installable Zip:** `01-PLUGIN-INSTALL/seo-boster-v2.5.0.zip` (265,635 bytes, 63 entries, strict POSIX forward-slash paths, 0 backslashes, verified).
- **Credentials:**
  - Magnific Agency Key: configured in `includes/agency-config.php`
  - SEMrush Agency PAT Token: configured in `includes/agency-config.php`
- **Test Sites Status:**
  - `funtastikballoons.com`: Elementor Pro + Hello Elementor child. v2.5.0 installed; job 3 made 36 draft Area pages (Birthdays etc. x Coachella Valley cities); Setup run on 2026-12-21 installed the Elementor template (ID 5050, still the 2.5.0 layout with the old client's last section). After uploading 2.5.1: Setup with "Install a fresh copy of the design". Host returns 503 under load now and then.
  - `stapaverkings.com`: Demo site (Divi + Divi Essential). 6 services x 12 locations generated. Target: Upload v2.2.0.
  - `lmgdemo2.com/maeve`: Maeve Salon (Divi + Rank Math).
  - `lmgdemo2.com/penn`: Penn Pallet (Divi). First test site (v1.3.x).
  - `inclegals.com`: Client SEO task (world-wide targeting update, 25 keywords checked).

---

## 5. Next Actions

1. Upload `01-PLUGIN-INSTALL/seo-boster-v2.5.0.zip` to any client WordPress site (Plugins > Add New > Upload Plugin > Replace current with uploaded).
2. On existing client sites where Area Pages / site pages already exist, open **SEO Boster > Content & Image Updater**:
   - Confirm the **Active Design Guard Banner** shows `Existing Site Design Preserved` (no forced plugin design on install).
   - Select pages (or click Quick Select: `Duplicate Text (>=35%)` / `Shared / No Photos`) and run unique content rewrite and/or unique photo swaps.
   - To tweak colors, font sizes, buttons, spacing, page templates, Divi layouts, or custom CSS on top of the existing design, open **3. Design & Style (Keep Existing)** tab.
   - If any unwanted change happens at any point (even after multiple edits), click the **Top 1-Click Master Restore** button right above the tabs to revert all content, images, colors, templates, and optional tweaks back to original.
