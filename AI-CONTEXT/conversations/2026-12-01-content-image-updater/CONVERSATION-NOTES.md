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
