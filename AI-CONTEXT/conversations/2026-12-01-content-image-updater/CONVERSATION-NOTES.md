# Conversation Notes: Standalone Content & Image Updater (v2.3.0)

**Date:** 2026-12-01  
**Topic:** Separate standalone module (`Content & Image Updater`) for client sites with existing Area Pages or normal pages, making copy unique per page, swapping unique photos, and supporting Zero-AI Bulk Find & Replace + Rollback Snapshots.  
**Workspace:** `c:\Users\digit\OneDrive\Desktop\SEO-Boster-PROJECT`

---

## 1. User Request Summary (Paraphrase)
- User wants a separate module inside SEO Boster so when the plugin is installed on an existing client site where pages (especially Area Pages) are already built, the team does not have to edit every page manually.
- If a client wants different content on every page, or wants images changed across existing area pages, it should update each page uniquely (different content / different photos per page).
- Keep this feature completely separate inside the plugin from the Area Pages creator and Core Pages optimizer, release an updated plugin version (`2.3.0`), and push to GitHub.

---

## 2. Implementation Summary (`modules/content-updater/`)
- **Standalone Module (`SEOB_Content_Updater` in `class-seob-content-updater.php`):**
  - Registers its own WordPress submenu (`SEO Boster > Content & Image Updater`) and dashboard card (`content-updater`).
  - Has 4 tabs: `1. Scan & Update Existing Pages`, `2. Bulk Find & Replace (No AI)`, `3. Batch Progress & Rollback`, `4. AI & Image Keys`.
- **Analyzer (`SEOB_CU_Analyzer` in `class-seob-cu-analyzer.php`):**
  - Auto-detects public post types (`areas-we-serve` default if present, plus `page`, `post`, and CPTs) and storage layer (`ACF Fields`, `Divi Builder`, `Elementor`, `WP Blocks / Editor`).
  - Infers location/city, service, and focus keyword; detects city-masked 5-word shingle Duplicate Similarity %, thin pages (<450 words), and shared images.
- **Transformer (`SEOB_CU_Transformer` in `class-seob-cu-transformer.php`):**
  - **Content Modes:** `unique_full`, `differentiate`, `expand_seo`, `custom`, or `none` (Zero AI). Uses rotating local angles and batch anti-duplicate heading memory while preserving ACF structure, Divi attributes & `@ET-DC@` dynamic bindings, Elementor JSON layout, Gutenberg blocks (`core/heading`, `core/paragraph`, `core/list`, `core/list-item`, `core/quote`), and URL slugs.
  - **Image Modes:** `magnific`, `library` (Media Library + optional Pexels), `custom_pool` (multi-photo wp.media picker), or `none`, updating ACF image fields (+ alt tag fields + custom URL image meta), Featured Image (`_thumbnail_id`), Divi `[et_pb_image]` / `[et_pb_blurb]` / `[et_pb_gallery]` / optional backgrounds, Elementor images/galleries, and HTML `<img>` tags, with optional localized SEO filename copies.
  - **Bulk Find & Replace (No AI):** Dry-run AJAX preview + snapshot-protected replacement across Titles, Content, Elementor JSON, ACF fields, and SEO Meta.
- **Background Queue & Rollback (`SEOB_CU_Jobs` & enhanced `SEOB_Backup_Manager`):**
  - Parallel AJAX step runner (`seob_cu_step`) with WP-Cron fallback (`seob_cu_run_jobs`), Pause/Resume/Retry, and 1-click single-page or full-batch rollback.
  - `SEOB_Backup_Manager` extended to also snapshot `_thumbnail_id`, `_elementor_data`, and raw ACF postmeta keys.

---

## 3. Hardening Fixes & Verification (2026-12-01)
- Fixed `infer_location()` precedence so `City, ST | Service` titles are parsed cleanly before trailing `| ...` checks.
- Expanded ACF skip list in `extract_acf_text_fields()` to exclude emails, addresses, zip codes, coordinates, embeds, videos, CSS, and shortcodes.
- Scoped `unique_full` to existing populated ACF fields (unless page has <3 populated fields) while `expand_seo` populates empty schema slots.
- Preserved `@ET-DC@` dynamic `image_alt` bindings on Divi blurbs, added `core/list-item` Gutenberg support, preserved non-ACF URL image meta as URLs, and switched shortcode/HTML attribute swaps to `str_replace()` to avoid regex backreference hazards.
- **Checks run:**
  - PHP 8.2.29 lint across all 50 `.php` files in `02-SOURCE-CODE/seo-boster`: 0 syntax errors.
  - Integration harness `06-TEST-TOOLS/test-content-updater.php`: All 6 integration tests passed (Exit Code 0).
  - Built `01-PLUGIN-INSTALL/seo-boster-v2.3.0.zip` (`251,140` bytes) and verified via `06-TEST-TOOLS/verify-zip.ps1`: 62 entries, `seo-boster/seo-boster.php` present, 0 backslash entries.

---

## 4. Follow-Up Request & Implementation: Existing Design Protection + Design & Style Controls (v2.4.0)
- **User Request Summary (Paraphrase):**
  - User stated they do NOT want the plugin's own built-in design forced on install (`"abhi jo design ha jo plugin ko install hoti hae hoti ha wo muje nahi chaiye"`).
  - In `Content & Image Updater`, the site's already-used design must stay intact, AND if the user wants to make design changes, they should be able to do so easily (`"jjo desgin use ho rahi ha wo he ho and kuch change krna ho toh wo mein kr pau esa"`).
- **Changes Made (v2.4.0):**
  - **Root Fix (`class-seob-ap-design.php`, `class-seob-ap-style.php`, `class-seob-ap-nav.php`, `class-seob-area-pages.php`):**
    - Changed `SEOB_AP_Design::settings()` default `'mode'` from `'builtin'` to `'existing'` so activating the plugin on an existing site never overrides `areas-we-serve` templates with `single-area.php` or prints Area Pages style overrides.
    - Added `SEOB_AP_Design::keep_existing()` to switch back to `'existing'` and optionally disable previously installed plugin Divi/Elementor templates.
    - Changed `SEOB_AP_Nav::settings()` default `'auto'` to `0` on fresh install so existing site header menus are never auto-altered on activation (turns on only when Area Pages generates pages or user saves/adds menu).
  - **New Design & Style Controller (`modules/content-updater/class-seob-cu-designer.php` + Tab `3. Design & Style (Keep Existing)` in `class-seob-content-updater.php`):**
    - Active Design Guard banner on Tab 1 + Tab 3 showing exact detected design (Divi Theme Builder, Elementor Pro template, Active Theme), 1-click "Disable Plugin Template Override", and per-row `Edit Design` links (Divi Visual Builder `?et_fb=1`, Elementor editor, or WP Edit).
    - Optional Non-Destructive Visual & CSS Tweaks (all off/blank by default, scoped via `body_class` `seob-cu-styled` + `wp_head` priority 120): heading/text/link/button colors, H1/H2/body font sizes, line height, container max-width, section padding, button/image radius, hide title banner, and sanitized custom CSS, with 1-click Reset.
    - Bulk Brand Color Swapper (Divi shortcodes, Elementor JSON, optional active Divi Theme Builder body layouts) & Bulk WP Page Template / Divi Layout (`_et_pb_page_layout`, `_et_pb_show_title`) updater, both protected by `SEOB_Backup_Manager` snapshots (extended to snapshot & restore `_wp_page_template`, `_et_pb_page_layout`, `_et_pb_show_title`).
- **Checks Run (v2.4.0):**
  - PHP 8.2.29 lint across all 51 `.php` files in `02-SOURCE-CODE/seo-boster`: 0 syntax errors.
  - Integration harness `06-TEST-TOOLS/test-content-updater.php`: All 7 integration tests passed (Exit Code 0).
  - Built `01-PLUGIN-INSTALL/seo-boster-v2.4.0.zip` (`263,107` bytes) and verified via `06-TEST-TOOLS/verify-zip.ps1`: 63 entries, `seo-boster/seo-boster.php` present, 0 backslash entries.

---

## 5. Follow-Up Request & Implementation: 1-Click Top Master Restore Back to Original (v2.5.0)
- **User Request Summary (Paraphrase):**
  - If any issue happens after making updates, there must be one button right at the top so whatever content, images, colors, or design settings were changed get restored completely back to how everything originally was before changes, and push to GitHub.
- **Changes Made (v2.5.0):**
  - **Baseline Snapshot Engine (`includes/class-seob-backup-manager.php`):**
    - Refactored with `capture_snapshot()`, `apply_snapshot()`, `ORIGINAL_META_KEY = '_seob_cu_original_snapshot'`, and `'seq' => uniqid('', true)` for collision-free same-second ordering.
    - Added `$preserve_original = false` on `create_snapshot()` so the pre-first-edit baseline is permanently preserved across multi-step edits, plus `$use_original = false` on `rollback()`, `has_original_snapshot()`, `maybe_clear_original_after_single_rollback()`, `original_snapshot_post_ids()`, `restore_all_originals()`, Divi/Elementor cache clear on rollback, and custom photo meta (`_image|photo|banner_img|hero_img`) capture.
  - **Callers Updated to Preserve Original Baseline:**
    - `SEOB_CU_Transformer::process_post()` and `find_and_replace()` now call `SEOB_Backup_Manager::create_snapshot( ..., true )`.
    - `SEOB_CU_Designer::swap_colors()` and `apply_layout_attributes()` now call `SEOB_Backup_Manager::create_snapshot( $pid, true )`.
    - `SEOB_CU_Jobs::rollback_job()` calls `SEOB_Backup_Manager::maybe_clear_original_after_single_rollback()`, and added `SEOB_CU_Jobs::mark_all_rolled_back()` (pauses running jobs and marks `done` items `rolled_back`).
  - **Top 1-Click Master Restore UI & Uninstall Cleanup (`class-seob-content-updater.php`, `uninstall.php`):**
    - Rendered Master Restore bar at the very top of `SEOB_Content_Updater::render_page()` above tabs switch (visible on every tab), hooked `admin_post_seob_cu_restore_all`, added `restore_all_to_original()`, `handle_restore_everything()`, `handle_rollback_single()`, and `'restored_all'` notice.
    - Added `'_seob_cu_original_snapshot'` cleanup to `uninstall.php`.
- **Checks Run (v2.5.0):**
  - PHP 8.2.29 lint across all 51 `.php` files in `02-SOURCE-CODE/seo-boster`: 0 syntax errors.
  - Integration harness `06-TEST-TOOLS/test-content-updater.php`: All 8 integration tests passed (Exit Code 0), including Test 8 (multi-step ACF rewrite + same-second Find & Replace + Divi color swap + Style Tweaks + 1-click Master Restore restoring 2 posts/templates back to baseline).
  - Built `01-PLUGIN-INSTALL/seo-boster-v2.5.0.zip` (`265,635` bytes) and verified via `06-TEST-TOOLS/verify-zip.ps1`: 63 entries, `seo-boster/seo-boster.php` present, 0 backslash entries.
