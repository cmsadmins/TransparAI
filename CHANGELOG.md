# Changelog

## 1.1.14 (2026-12-22)

- Uploads processed in the browser (WordPress 7.1+, Chromium): the sizes made by the browser reach the
  attachment only with the metadata save that ends the upload, after the filters the writer uses. They
  stayed without a declaration until the hourly sweep. The files are now checked once more when the
  metadata is stored; the e2e gate runs the whole REST sequence for JPEG, PNG, WebP and AVIF.
- Content Credentials: the general box hash (`c2pa.hash.boxes`) is verified for JPEG files. Every box of
  the file has to be listed in order, and only the Exif or XMP segment may be left out of the hash.
- Content Credentials: a file whose total hash fails but whose manifest lists several parts
  (`c2pa.hash.multi-asset`) is reported as not checkable instead of changed.
- File inspector: shows the address of a manifest that is only stored online (`dcterms:provenance`). It is
  not fetched and does not count as evidence of AI.
- PHP 8.5 and 8.6: no more deprecation notices (`imagedestroy()`, a class constant called `NAMESPACE`).
  `TransparAI_REST::NAMESPACE` is now `TransparAI_REST::ROUTE_NAMESPACE`. CI covers PHP 8.6.
- Activity log names the scan scope in words, the export section is shorter, the example label can be
  translated. Tested with WordPress 7.2.
- Admin menu: a one-colour icon. WordPress paints every fill of a menu icon, which turned the logo into a
  solid block.

## 1.1.13 (2026-11-10)

- EU AI Act: timeline per Regulation (EU) 2026/1744 (Articles 111(4) and 113 as amended): 2 December 2026
  for Article 50(2) marking by generators placed on the market before 2 August 2026 and the new Article 5
  bans, 2 December 2027 for Annex III high-risk, 2 August 2028 for Annex I high-risk (was 2 August 2027).
  Article 4 texts follow the new wording: measures that support AI literacy, no specific level required.
  Readme FAQ names the German supervisory authorities.
- Content Credentials: ES256/384/512 only with P-256/P-384/P-521 keys (RFC 9053), EdDSA only with an
  Ed25519 subjectPublicKeyInfo, Ed25519 certificate signatures without parameters (RFC 8410).
- Dashboard: rating hint two weeks after the first finished scan or setup, a plain link, hideable per user.
- Admin accessibility (WCAG 2.2 AA): orange text uses a darker step of the same hue, dark text on orange
  surfaces, darker success green, accessible names for every select, visible labels for the badge controls,
  EU icon fields only for the EU icon style, attachment fields tied to their labels, 24px checkbox targets.
  Activity log counts changed settings instead of listing option keys.

## 1.1.12 (2026-10-21)

- Content Credentials: time stamps signed with an EC key (Google's time stamp authority on every Gemini
  image) failed verification, because the OID prefix that selects the key type was stored as UTF-8 text
  instead of raw bytes. The whole signature counted as invalid and every such image went to the review
  queue instead of being labeled. Regression fixture `gemini-tsa-es256.jpg`.
- Content Credentials: a manifest signed by a certificate on the C2PA trust list keeps its declared source
  type at full confidence when the data hash no longer matches. Image optimizers re-encode JPEGs losslessly
  (baseline to progressive) and keep the manifest; before, such images went to review. Untrusted or invalid
  signatures are still demoted. The evidence names the re-encoding.
- Signatures: "DALL·E" with the middle dot was never matched, the pattern held the two UTF-8 bytes of the
  dot in a byte character class. Same fix for the opt-in filename hints.

## 1.1.11 (2026-10-16)

- Content Credentials: the data hash check now holds the exclusions to C2PA 2.4 section 15.12.1. A
  manifest whose exclusions leave image data out of the hash (store to end of file, the whole file, a
  second range outside the allowed Exif and XMP payloads) or do not cover the manifest store is reported
  as not matching, with its own explanation in the inspection panel. Before, such a manifest matched any
  picture behind the excluded range.
- Link preview: an opt-in setting under Badge draws a 1200 x 630 copy of a post's AI-labeled featured
  image with the badge exactly as configured (text, style, colours, opacity, size, position, EU icon) and
  hands it to social networks as og:image, through the filters of Yoast SEO, Rank Math and All in One SEO
  or with its own tags on sites without an SEO plugin. The copy carries the IPTC declaration in its XMP,
  the original stays untouched. Drawn with GD in a cron event; Open Sans Regular and Bold (SIL OFL 1.1)
  and PNG copies of the EU icons ship for that.
- AI systems: operator details per system (purpose, provider, model, affected people, human review, data
  processed), edited on the AI Systems page and included in the audit report, the JSON export and
  `wp transparai systems` (column documented).
- Three more languages ship with the plugin: Brazilian Portuguese (pt_BR), Swiss German (de_CH, formal,
  derived from formal German with ss for ß) and Belgian Dutch (nl_BE, derived from Dutch). 19 locales in total.

## 1.1.10 (2026-10-09)

- C2PA verification checks every issuer on the chain: intermediates and the trust anchor must be
  CA certificates allowed to sign certificates (basicConstraints, keyUsage keyCertSign, path length)
  and valid at the verification time. Before, a signer certificate could issue another signer
  certificate and the result still read trusted, and an expired anchor still vouched. The signer
  profile now also refuses keyCertSign, anyExtendedKeyUsage, timeStamping and OCSPSigning and
  non-positive serial numbers; RSA-PSS certificates must use MGF1 with the PSS hash; the RFC 3161
  TSA certificate must carry the timeStamping usage. Test PKI in `tests/fixtures/c2pa/pki/`.
- Content Credentials in plain text (C2PA 2.4 section A.8): `.txt` uploads are scanned for the
  `C2PATXT` wrapper (U+FEFF plus variation selectors), read and verified like image manifests.
  Emoji selectors stay text, a second wrapper or a length mismatch counts as malformed. Nothing is
  written into text files.
- Audit export as JSON: the settings page and the dashboard offer the complete report record
  (document hash, compliance summary, log) as a download next to the CSV, the same record as
  `GET /report` and `wp transparai report`.
- Add an opt-in native browser tooltip showing the full label on icon-only image overlays. Server-rendered badges work without JavaScript; custom labels, generator names and human-made labels are preserved. Caption lines and explicit below/hidden placements are excluded.

## 1.1.9 (2026-10-07)

- Full C2PA signature verification (`TransparAI_C2PA_Verify`), on PHP 7.4 to 8.5 without libraries:
  the COSE_Sign1 signature over the claim for ES256/384/512 (OpenSSL), PS256/384/512 (own
  EMSA-PSS check, PHP's OpenSSL has no PSS mode) and Ed25519 (sodium); the hashes of every
  referenced assertion; the signer profile (EKU, no CA); the chain up to the bundled C2PA trust
  list (`data/c2pa/`, CC BY 4.0); RFC 3161 time stamps in `sigTst2` and `sigTst` (also stored as a
  whole TimeStampResp) with imprint, CMS signature, messageDigest and TSA chain. Certificate
  signatures are checked by hand because `openssl_x509_verify()` handles RSA only on PHP 7.4.
  Verdict trusted / untrusted / invalid with reason, stored in `_transparai_c2pa` (`sig`,
  `sig_reason`, `issuer`, `tst`, `tsa`, `tsa_trusted`), shown in the attachment panel, the media
  list and WP-CLI; an invalid manifest sends an AI declaration to review. Filters
  `transparai_c2pa_trust_anchors` and `transparai_c2pa_tsa_anchors` add own anchors. Not
  checked: revocation, ingredients, BMFF hashes.
- Setup assistant (`TransparAI_Wizard`, TransparAI, Setup): three screens instead of the settings card.
  What the site uses (the six assessment questions, the chatbot answer follows), the visible label
  with live preview, the detection policy and the file options folded away, then the library scan
  with a summary. Each screen is saved on the server through the regular sanitizer, no JavaScript
  needed; activation and every "open setup" link lead there, the menu entry disappears once the
  setup is finished. Everything the assistant does not ask about keeps its default.
- Small images with the badge size set to "large" or "small" showed the full label next to the short
  one and the badge grew wider than the image (author avatars, 100 px). The size rules
  (`.trai-size-large .trai-badge`) outranked the mini variant, so its `font-size: 0` never applied.
  The mini and tiny rules now carry the doubled class and win. Found on afaik.de.

## 1.1.8 (2026-10-06)

- Elementor backgrounds are labeled server-side: `elementor/frontend/before_render` notes a labeled
  classic background image (desktop, tablet or mobile, overlay groups included) on the element wrapper,
  and `wrap_backgrounds()` in the content filter turns the marker into a badge host with the badge as
  its first child. Page caches keep the badge, and the optional URL-map script skips hosts labeled this
  way (`data-trai-bg` carries the upload path it keys on). Needs the "CSS backgrounds" setting, as before.
- The anchoring rules (`position` of wrapper and badge, fill and contents modes) are repeated in an
  inline style block next to the stylesheet link. Optimizers that defer, merge or prune `front.css`
  leave inline styles alone; without those rules the badge drops into the text flow. Filter
  `transparai_critical_css`, an empty string removes the block.
- Detection reads WAV: RIFF chunk `C2PA` and the Adobe `_PMX` chunk (XMP) at the top level, same
  walker as WebP. FLAC files with a leading ID3 tag go through the MP3 branch. The MP3 branch hands the
  GEOB manifest store to the claim generator rule and accepts ID3v2.4 frame sizes written as plain
  integers (iTunes). The audio/video scan list adds `audio/wav`, `audio/x-wav`, `audio/flac`, `audio/x-flac`.
- The block editor's crop and rotate save a new attachment through the image editor, which strips the
  in-file declaration and knew nothing of the original's label. `wp_edited_image_metadata` now copies
  the label state (flag, type, source, human declaration, review state); the flag hook writes the new
  file and the following metadata update writes its sizes, also with auto repair off.
- ShortPixel, Imagify, Smush and EWWW completion actions trigger the fingerprint check immediately
  instead of on the next hourly sweep (`transparai_optimizer_hooks` filters the list).
- Media library list: per-file actions in the AI column (mark, confirm, dismiss, re-check, remove the
  "not AI" declaration) and a fix for Gutenberg saves rejected with `rest_cannot_update` because the
  editor sent the server-managed content review stamp back (both by Kai Spriestersbach, PR #4 and #5).

## 1.1.7 (2026-10-02)

- Fill images: themes that size an image against its container (`width/height` in percent,
  `object-fit: cover`, a positioned frame such as a hero) lost that sizing to our wrapper, which
  became the image's parent; the image shrank to its own aspect ratio and left an empty strip.
  `fitWraps()` in `front.js` compares the image box with and without the wrapper and, for exactly
  that pattern (the unwrapped image covers its positioned parent), switches the wrapper to
  `display: contents` (`trai-wrap--contents`). The badge then anchors to the theme's frame.
  Found on datapart-factoring.de.
- Overlay guard order: free corners first, raising second, caption line last. Raising first put
  badges on top of site content that covers one corner (a call-to-action box over a hero image).
  An image badge now also counts as covered when an opaque panel smaller than the image lies
  between it and the image, including panels drawn in `::before`/`::after` and images with
  `pointer-events: none` (the first element containing the image ends the search).
- The guard re-runs after `transitionend` and `animationend`, so scroll-reveal animations (AOS)
  no longer leave it judging a layout that is still moving.

## 1.1.6 (2026-10-02)

- Content Credentials are read in full. A new `TransparAI_C2PA` class walks the JUMBF manifest
  store with a minimal CBOR decoder, checks the `c2pa.hash.data` assertion against the file bytes
  and reads the signer's certificate subject, the claim generator and the first action time. The
  plugin's own XMP and IIM additions are taken out of the bytes before hashing, so the verdict is
  the same before and after a file is labeled or unlabeled (`TransparAI_Writer::without_own_marks()`).
  A manifest whose hash does not cover the bytes no longer labels automatically but goes to the
  review queue. The facts are stored per attachment in `_transparai_c2pa` independent of the
  label state, and shown in the attachment panel, the media list, REST (`c2pa`) and WP-CLI, always
  as "according to the manifest, not verified". No COSE signature, certificate chain or trust list
  is checked, on purpose: that needs PHP 8.3 or a large library.
- The attachment panel names how many size variants lost the Content Credentials of the original
  (`inspect()` reports `c2pa` per file), and a scan fingerprint (`_transparai_scan_fp`) marks
  attachments whose files changed since the detector last looked at them.
- Badge style "Official EU icon": the Commission's SVGs from 10 June 2026, bundled unchanged under
  `assets/img/eu/` with source, checksum and terms in `SOURCE.md`. Fully AI-generated or Partially
  AI-modified by label type, or the basic icon, in black or white. Referenced as images because the
  SVGs carry their own stylesheets with generic class names; the readable text stays in the markup
  for screen readers and caption lines.
- The AI column in the media list is sortable; named `meta_query` clauses joined with OR keep
  unlabeled files in the list.
- Privacy policy guide entry (`TransparAI_Privacy`), network activation and `wp_initialize_site`
  schedule the repair sweep, uninstall queries all sites instead of the first 100.
- Dismissible note above the review queue with the three questions that decide whether a detected
  image needs a visible label.
- Three real signed fixtures (c2patool test certificate) under `tests/fixtures/c2pa/` back the
  new tests.

## 1.1.5 (2026-09-24)

- Divi support. Divi renders its modules as shortcodes inside `the_content`, so the badge already
  reached image, gallery, blurb, slider and fullwidth header modules; what was missing were the
  background images. Divi writes those into a generated stylesheet rather than onto the element,
  so the optional front-end script now also looks at sections, rows, columns, slides and modules.
  Divi puts `et_pb_module` on every module, which covers module backgrounds at one node per module
  instead of resolving styles for every nested wrapper.
- Divi parallax keeps its layout. Divi paints a parallax background into an absolutely positioned
  layer inside the section; hosting a badge there would force `position: relative` onto that layer
  and drop the image out of place, so the badge goes to the section instead.
- No badges inside the Divi Visual Builder, the Backend Builder or a module preview, the same rule
  that already applied to the Elementor and WPBakery editors. The Backend Builder needed its own
  check because it loads the front end into an iframe, where the admin check does not apply.
- Images generated by Divi AI are labeled at the source, like those from AI Engine, AI Power,
  Elementor AI and WordPress AI.
- Background badges no longer change a builder's spacing. The badge is inserted as the first child
  of its surface rather than the last, because builders drop the trailing margin of the last element
  in a container through `:last-child` and appending quietly put that margin back. In Divi's image
  containers, which zero their line height and expect the image as their only child, the wrapper now
  stands in for the image as a block, so no gap opens below it. Both effects were Divi's; the same
  measurement across Gutenberg, WPBakery and Elementor shows no shift there, with or without the
  change.
- Fixed: a background image could be badged twice in one stack. The check for an already labeled
  ancestor only looked at the nearest one, so a section and a column showing the same file both got
  a badge whenever the row between them showed a different one. Not specific to one builder: the same
  three-level nesting reproduces it in Elementor. Every page builder is compared against itself with
  the plugin switched off now, which is what surfaced both this and the spacing issue above.

## 1.1.4 (2026-09-18)

- The visible badge takes a background colour, a text colour and an opacity, next to the four
  styles it already had. Both colour fields start out empty, and an empty field means the badge
  keeps the colour of its style, so an existing site looks exactly as before until someone picks
  a colour. The text colour also draws the border (outline style, "Human made" badge), the values
  reach the front end as the custom properties `--trai-badge-bg`, `--trai-badge-fg` and
  `--trai-badge-opacity`, and nothing is emitted at all while the settings are on their defaults.
- A contrast rating sits next to the colour fields, because a disclosure nobody can read is not a
  disclosure. It rates the badge text against its fill while you pick, using the WCAG threshold of
  4.5 to 1 for the badge's text size, and names the verdict in words instead of leaving the colour
  to carry it. Badge fills are see-through and land on photos that cannot be known in advance, so
  the badge is rated on a white photo and on a black one and the worse of the two counts.

## 1.1.3 (2026-09-17)

- Setup card: the first-run card carried its own controls for the badge look and for file writing,
  directly above the settings tabs that own those very options. Both appeared twice on one screen,
  and the two forms wrote the same option through different paths (admin-post versus the Settings
  API), so saving one overwrote the other. Steps two and three now open the matching section, the
  card keeps the library scan and the finish button, and the setup journal that existed only for
  those two forms is gone with them.

## 1.1.2 (2026-09-15)

- Ten more bundled catalogs: pl_PL, pt_PT, sv_SE, da_DK, fi, cs_CZ, ro_RO, el, hu_HU and de_DE_formal,
  next to de_DE, fr_FR, es_ES, it_IT and nl_NL. Every catalog carries the localized plugin name.
- The readme is translated for all fifteen locales and submitted to translate.wordpress.org, so the
  localized plugin directory pages show title, short description and description in the reader's language.

## 1.1.1 (2026-09-15)

- Footer notices: the page notice for labeled media, the chatbot notice in its footer variant and the
  AI systems notice in its footer style print as one paragraph (`.trai-page-notice`, one span per
  source) instead of three stacked lines; new filter `transparai_footer_notices`. The chatbot footer
  line lost the `trai-chat-notice` class, which had styled it as a fixed corner box instead of a line.
- The page notice and the Schema.org output for labeled media no longer depend on the visible badge:
  with the badge off they still print, while the badge markup, script and alt-text addition stay off.
- Badge: the icon-only style and the mini variant on small images lost their short label in overlay
  mode (the em-based width cap collapsed to 0 at font-size 0 and clipped the "AI" chip away); both are
  exempt from the cap now.
- Settings: the "Appearance" row of the Visible badge tab shows the live badge preview from the setup
  card, including the size; the setup card preview uses the stored size instead of always medium.
- Defaults: the badge label also goes into the alt text of labeled images (`badge_alt_append`),
  the text note reaches RSS items (`feed_notice`, the in-page note skips feeds), the chatbot notice
  prefers the first bot message and falls back to the widget badge (`chatbot_output` = `chat`), and
  the AI systems visitor notice is on so that marking a system visible is one step (`systems_notice`;
  nothing prints while no system is visible). Stored settings are not changed.
- Blocks: five server-rendered blocks, each with its own `block.json` ("AI Notice" now with all
  five styles and several per post, "AI Image Label" with a media picker and the Human made label,
  "AI Systems Notice", "AI Systems List" with categories, "Chatbot AI Notice"), one shared editor
  script (`blocks/editor.js`) and one render path with the shortcode (`TransparAI_Notice::resolve()`);
  shortcode type `chatbot`. A placed AI Notice block marks the note as placed, so block theme
  templates no longer show it twice. New value `manual` ("only where a block or shortcode is placed")
  for `content_notice_position` and `systems_notice_style`.
- Admin screens: the disclaimer card sits at the end of every screen above the footer (the
  one-time "I understand" notice stays under the title); the settings page opens with the tabs,
  the library scan lives in the "Automatic detection" tab and the library counters on the
  Dashboard and the AI Images screen.
- Compliance module: top-level admin menu "TransparAI" with Dashboard, Assessment, AI Systems,
  AI Content, AI Images and Settings (`TransparAI_Dashboard`); Media keeps a link.
  Readiness score 0 to 100 with a traffic light over five checks (`TransparAI_Compliance::factors()`),
  six-question self-assessment with the Article 4 checklist on the same screen (option
  `transparai_compliance`, with name and date of the last save), EU AI Act timeline with the dates of Regulation (EU) 2024/1689
  Article 113, recent activity from the site log. Two WordPress dashboard widgets: "Readiness" with the
  score, the open checks and the next EU AI Act date, "Numbers" with labeled, queued, human-declared and
  unscanned media, AI-written posts by level, AI systems, last scan and the latest activity; every
  number links to its screen. The library counters carry the human-made count (`stats()["human"]`).
- AI systems registry (`TransparAI_Systems`, `data/ai-systems.json` with 130 wordpress.org plugins):
  installed and network-active plugins are matched locally, chatbots an AI answers in are merged
  from the chatbot list, "possibly AI" suggestions from plugin headers, manual declarations,
  per-system visibility for a visitor notice (footer line, badge or dismissible banner; options
  `systems_notice`, `systems_notice_style`, `systems_notice_text`), rescan on plugin activation.
  Filters `transparai_systems_registry` and `transparai_systems_notice`, shortcode type `systems`.
  Nothing is fetched.
- Text notice: styles block, inline, banner (dismissible, no storage), badge and modal (native
  dialog) via `content_notice_style`; position `both`; optional title badge (`content_title_badge`)
  and `[AI]` feed title prefix (`feed_title_prefix`). The shortcode and the block accept every style.
- Front end: Bricks Builder image badges (`bricks/frontend/render_element`) and the public filter
  `transparai_label_media` for markup a theme renders itself.
- Front end: the human-made badge is wrapped once, like the AI badge (the idempotency guard now
  matches every `trai-badge` variant); badges on images narrower than 48 px are hidden by the
  front-end script (icons, tracking pixels), the in-file and structured-data disclosure stays.
- Report: `TransparAI_Meta::report()`, the print view and `GET /report` carry the compliance
  summary and the site log; the document hash covers the facts, not the log or save timestamps;
  fourth limitation added. New CLI commands `wp transparai score`, `content` (list posts with an AI level, set or
  remove it), `assessment` (show, answer, tick), `systems` with `systems-declare`, `systems-undeclare`
  and `systems-visible`, and `report` (the audit record as JSON); `status --status=labeled`.
- Settings screen moved to `admin.php?page=transparai-settings` with tabs (badge, AI-written text,
  chatbot, AI systems, detection, file metadata, uninstall); status, scan and footer cards are
  shared with the AI Images screen. `wpml-config.xml` now lists every notice text.
- readme and plugin header: name is "TransparAI: EU AI Act Compliance, AI Disclosure & AI Image
  Detection", tags `eu ai act, ai compliance, ai disclosure, ai transparency, c2pa`; the Plugin
  Name msgid stays untranslated on purpose. Catalogs regenerated for de, es, fr, it, nl.
- Tests: `ComplianceTest`, `SystemsTest`, `PublishedTextTest` (no em dashes, no emojis, no remote
  requests outside the delivery check), new cases in `NoticeTest`, `FrontendTest`, `ReportRestTest`,
  `SetupTest`, `AdminLabelsTest`; ten new e2e checks.

## 1.0.3 (2026-09-14)

- Chatbot disclosure (`TransparAI_Chatbot`, `data/chatbots.json` with 44 vendors and their staffing):
  options `chatbot_answer`, `chatbot_staffing`, `chatbot_notice_text`, `chatbot_output`; the notice is on
  only with answer yes and staffing ai|mixed. Detection without any HTTP request: active plugin
  directories plus class checks, theme files and snippet options (1 MB cap each), the scripts
  `wp_scripts()` registered on a front-end page (hourly, kept 30 days), and a client report from an
  administrator's browser (`wp_ajax_transparai_chatbot_seen`, nonce, ids validated against the bundled
  list). Output: `mwai_chatbot_params` prepends the notice to AI Engine's first message idempotently,
  `chatbot.js` places a fixed note next to the detected launcher (MutationObserver, 30-second stop),
  or a server-rendered footer line. `transparai_chatbot_vendors` and `transparai_chatbot_notice` filters.
- Setup (`TransparAI_Setup`, admin only): activation sets a 30-second transient, `admin_init`
  redirects to the settings page once, guarded against AJAX, network admin, missing capability,
  `activate-multi` and a finished setup. The card renders inside the settings page: step 1 triggers the
  existing scan loop, steps 2 and 3 post through `admin_post_transparai_setup` and only ever touch
  their own keys (`STEP_KEYS`); each apply snapshots the previous values into
  `transparai_setup_journal` (cap 20) and `undo()` restores exactly that snapshot. Finish sets
  `transparai_setup_done`, "Not now" is user meta. Front-end styles are loaded on the settings page
  for the live badge preview.
- REST API `transparai/v1` (`TransparAI_REST`): `GET /media` (paginated, status enum), `GET|POST
  /media/{id}` (detail with history and file state; actions flag|unflag|confirm|dismiss|human_*),
  `POST /media/{id}/scan`, `GET /report`. Args declared with enum/minimum/maximum so the server
  validates before the handler; route gate `upload_files`, per-object `edit_post` in the permission
  callback; report needs `manage_options`. No public route.
- History: `HISTORY_LIMIT` 50, entries carry `p` (state before: ai|detected|dismissed|human) and `n`
  (display name, survives user deletion); `record()` takes the previous state, every mutator passes
  it. `history_text()` renders one line per file for exports. Site log option `transparai_log`
  (cap 200): settings-saved (changed keys), scan-started/finished, sweep-finished, bulk-*.
- Report: `TransparAI_Meta::report()` is the canonical record (counts, items with history,
  `guidance_basis`, `limitations`, `truncated` at 5000, `document_hash` = sha256 over the sorted
  facts without timestamps). `audit_rows()` pages through 200-row queries instead of
  `posts_per_page => -1`. CSV export: BOM, `;`, formula guard, history column; new print view
  (`admin_post_transparai_print`) with hash, basis, limitations and print-to-PDF.
- WooCommerce (`TransparAI_WooCommerce`, no-op without the plugin): `woocommerce_available_variation`
  hands the label state of the variation image to front.js (`TransparAI_Frontend::public_label()`),
  which listens to `found_variation`/`reset_data` instead of watching `src`; an explicit null for
  variations without an own image removes the parent's badge. Lightbox clones (PhotoSwipe
  `.pswp__zoom-wrap`, core `.wp-lightbox-overlay`) get a badge layer from a page-built map keyed by
  normalized upload path. `woocommerce_email_header`/`_footer` mute all badge output, the product
  summary prints the text note at priority 45 and marks it placed so the description tab does not
  repeat it. HPOS compatibility declared via `FeaturesUtil`.
- Non-AI declaration per attachment (`_transparai_human` = `digitalCapture` | `digitalCreation`):
  `mark_human()` clears label and detection, `flag()` clears the declaration, the scanner's
  `planned_status()` returns `skipped` for declared media. Writer: `write_type()`/`expected_token()`
  decide what a file should carry; a declaration is only written into files without a foreign
  source type (`has_foreign_dst()`), `file_is_marked()` takes the expected token, the repair sweep
  covers declared media via the new `labeled` meta query and accepts any declaration for them.
  Front end: structured data always, `trai-badge--human` only with `human_badge`. Media library:
  select in the attachment field, grid and list filter `human`, three native bulk actions,
  `wp transparai human`, `status --status=human`.
- AI-written text: the per-post checkbox became a disclosure level (`none`, `assisted`, `generated`,
  `generated_reviewed`), stored in the same meta key; the old `'1'` reads as `generated`. Block
  editor panel over the entity store (saves with the post, lands in revisions), classic meta box
  hidden there via `__back_compat_meta_box`, Quick Edit with a data marker in the list column so a
  Quick Edit save never resets the level, Bulk Edit through the core `bulk_edit_posts` hook (offered
  from WordPress 6.3, where that hook exists), sortable column via a LEFT JOIN, list filter.
- Review stamp (`_transparai_content_review`): reviewer, date and a sha256 over title, content,
  featured image and embedded attachments with their AI label, set through the meta hooks so every
  save path is covered. `is_review_current()` compares it and the list says "changed since review".
- `TransparAI_Notice` is the single render path for the note: automatic note at `the_content` 30
  with the full guard stack, `[transparai_notice]` shortcode, server-rendered `transparai/notice`
  block (block.json, hand-written ES5 editor script, no build step), excerpt and feed variants
  (`the_content_feed`, `the_excerpt_rss`, `rss2_item` with `dc:description`). Placing the block or
  shortcode switches the automatic note off (`has_block()` plus rendered marker).
- JSON-LD: `Article`/`WebPage` node for AI-written posts, stable `@id` on every node, and the source
  type as both the Schema.org enumeration and the IPTC URI in `additionalProperty`; printed with
  `wp_print_inline_script_tag()` and the HEX flags. Footer output no longer depends on the badge
  switch for the text node.

## 1.0.2 (2026-09-08)

- Fixed: the library scan stopped after its first batch on sites where another plugin or the theme
  calls `wp_enqueue_media()` on the plugin page. Both admin surfaces localize the same script handle
  and object name, and `wp_localize_script()` replaces a registered object instead of merging into
  it, so the media-library set overwrote the settings set and `labels.scanProgress` was gone. The
  progress callback then died on its first `.replace()` and never requested the next batch, without
  a visible error. There is one shared label set now, and `AdminLabelsTest` fails if a string
  `admin.js` uses is missing from it.
- Fixed: PNG files were only searched for metadata within the first 512 KB. PNG allows metadata
  chunks after the image data, so a generated 4K image carried its declaration outside that window
  and stayed undetected. Chunks are read from disk now, seeking over the image data, which also
  keeps the memory cost independent of the file size (a 42 MB PNG parses in 2 MB).
- Fixed: Microsoft signs images from Bing Image Creator, Designer and Copilot with the claim
  generator `Microsoft Responsible AI Provenance`, which no rule matched, so certain AI images only
  reached the review queue. Conversely `designer` matched any editor carrying that word, Affinity
  Designer included. Both replaced by exact needles.
- The file inspection panel now says whether the attachment is labeled at all. A file without a
  declaration was reported as "declaration missing" even when nothing was supposed to be written
  into it, which read like a defect instead of the normal state.

## 1.0.1 (2026-09-08)

- Fixed: the hourly integrity sweep was scheduled from the activation hook alone, and that hook fires
  once for a network-wide activation. Every site created in the network afterwards kept no schedule at
  all, so an AI declaration stripped by an image optimizer was never repaired there and nothing said
  so. `TransparAI_Repair::init()` now schedules the sweep itself; the call is idempotent and also
  recovers sites whose cron entry was lost in a migration or a restored backup.
- Per-file history in `_transparai_history`: label, review decision, repair and failed write are
  recorded with time, event, editor and source, capped at the last ten events per file. Read it with
  `TransparAI_Meta::history()` and `TransparAI_Meta::last_change()`.
- Audit export as CSV from the plugin page (`admin-post.php?action=transparai_export`), built from
  `TransparAI_Meta::audit_rows()`, the same rows `wp transparai status` prints. Both now carry the
  last event, its time and the user behind it.
- File inspection in the attachment details ("Show file metadata"): every size with its state, the
  declared digital source type, the full detection evidence, the history and the raw XMP packet of
  the main file, read live from disk through the new `TransparAI_Writer::inspect()`.
- Optional delivery check (`TransparAI_Delivery`, setting `delivery_check`, off by default): fetches
  one image over its own public URL and compares the delivered bytes with the file on disk, which is
  the only way to see that an optimizing CDN re-encodes images and drops the declaration on the way
  out. Runs on click or through `wp transparai verify-delivery [<id>...] [--sample=<n>]`, never on a
  schedule, and refuses any URL whose host is not this site. The readme sections External services
  and Privacy describe it, since the previous wording promised no HTTP request at all.
- Translations shipped for German, French, Spanish, Italian and Dutch (`.po`, `.mo` and `.l10n.php`);
  `.distignore` no longer excludes the compiled catalogs from the release ZIP.
- Fixed before release, found in browser testing: `delivery_check` was missing from the boolean list
  in `TransparAI_Options::sanitize()`, so the setting could not be switched on at all; a test now
  walks the defaults so the next on/off setting cannot be forgotten the same way.
- Fixed before release: `wp transparai verify-delivery` reported success even when every request had
  failed. Intact, stripped and not-comparable results are counted apart, in the CLI and in the sample
  summary on the plugin page.
- Confirming a detection whose file cannot be written now says so immediately instead of at the next
  page load.
- Fixed before release: the catalog build matched translations by their position in the `.pot`, and
  regenerating that file after adding a string shifted every entry behind it, so a handful of strings
  carried the neighbouring translation in all five languages. Matching happens by msgid now, and the
  catalogs are verified against the source strings (placeholders and length) before they ship.

## 1.0.0 (2026-09-08)

Initial release. The list below is the complete feature set as shipped; entries marked Fixed or
Hardened come from the pre-release hardening pass and never affected a published version.

- Fixed: an AI declaration was missed when WordPress' big-image scaling re-encoded the upload into the "-scaled" attached file (which drops all metadata) or an image optimizer such as Imagify stripped it. The scan now falls back to the untouched pre-scale original next to the scaled file, where the declaration survives; the evidence names the original file when it was the source.
- Long overlay badge labels (a generator name like "Google C2PA Core Generator Library") are now capped at 16em with an ellipsis even on large images; hovering or tapping the media expands the badge to the full label.
- Optional badge start date: only media uploaded on or after the configured date get the visible front-end badge, so the labeling can be introduced on an existing site without retroactively badging older content. Earlier media stay labeled in the admin only; the machine-readable file metadata is unaffected. Empty (the default) badges all labeled media as before.
- Overlay guard for the visible badge: the front-end script now checks the real paint order at each badge (hit test, no z-index guessing) and, only when a theme layer actually covers it, raises the badge, moves it to a free corner or, as the last resort, shows it as a caption line below the image. On by default, can be turned off under Visible badge.
- Badge stacking level raised from a fixed `z-index: 2` to the CSS custom property `--trai-badge-z` (default `30`): above typical theme chrome, still far below lightbox and modal layers, tunable globally or per container.
- Per-image badge override: a "Badge position" select in the attachment details (four corners, caption line below the image, or hide the visible badge for this image). Hiding never touches the in-file metadata or the JSON-LD output. Stored as `_transparai_badge_pos`, REST-registered, page caches are purged on change.
- CSS utility classes `trai-badge-top-left`, `trai-badge-top-right`, `trai-badge-bottom-left`, `trai-badge-bottom-right`, `trai-badge-below` and `trai-badge-hidden`: put one on any container (every builder allows custom classes) to reposition or hide the badges inside it. Manual placements are exempt from the overlay guard, and `trai-badge-manual` opts a subtree out of the guard without changing the position.
- New filters `transparai_badge_html` and `transparai_badge_wrap_classes` for customizing the badge markup and wrapper classes per attachment.
- Fixed: with the icon-only style, a caption line showed the full label and the abbreviation next to each other ("AI-generated" plus "AI"). The abbreviation exists for overlay badges that have to fit on the media and is now left out wherever the badge is a caption line, which includes video and audio badges.
- Fixed: with the outline style, a caption line kept the light border and the dark glow meant for sitting on top of an image, which showed up as a stray box around the text on the page background.
- Fixed: a C2PA manifest declaring the legacy term compositeSynthetic was treated as fully generated instead of composite, so the wrong DigitalSourceType was written into the file. Both the XMP and the C2PA path now read one vocabulary table, and the IPTC-IIM path matches the longest term first, which removes an ordering trap between the overlapping terms.
- Fixed: media the scan deliberately leaves alone (labeled by hand, previously dismissed, or a confidence level switched off) was counted as "clean" in the scan summaries of the admin and WP-CLI. Both now report it as skipped, from one shared tally.
- Fixed: `wp transparai scan --dry-run` predicted its own outcome instead of asking the scanner, so with a non-default confidence setting or on a partly labeled library the preview did not match the real run. It now uses the same decision, and reports unreadable files as unreadable rather than clean.
- Fixed: reading a compressed PNG iTXt block during a write called zlib without checking it exists, which is a fatal error on a PHP build without zlib. The read path had that guard, and both now share one implementation.
- Hardened: the temporary file of an atomic write carries a unique name, so a repair sweep and an editor action touching the same file at the same moment cannot meet on one temp path.
- Fixed: a setting stored as something other than a string, as WP-CLI, a migration or another plugin can leave it, ended the page in a fatal error while the footer was being written, which cut off everything after the structured data. Settings are now read defensively.
- Fixed: `wp transparai status --format=ids` printed "Array" once per row instead of the attachment IDs, which made it useless for piping into another command. It now prints the plain ID list.

- Schema.org JSON-LD per page: `ImageObject`/`VideoObject`/`AudioObject` with the IPTC `digitalSourceType` (and the generator as `creator`) for every labeled medium rendered on the page, so search engines read the declaration straight from the markup.
- Optional site-wide disclosure note at the end of pages containing labeled media, and a per-post "This content is AI-generated" checkbox that puts a configurable note ahead of AI-written content.
- XMP writing extended to AVIF (top-level XMP uuid box, exiftool-verified), size variants and auto-repair included; video/audio containers stay read-only on purpose.
- Page caches (WP Rocket, LiteSpeed, W3 Total Cache, WP Super Cache, WP Fastest Cache, SiteGround Optimizer, Cache Enabler, Breeze, Nginx Helper, Hummingbird) are purged when a label changes, so cached pages never serve an outdated badge state.
- WooCommerce validated end to end: shop loop, product gallery with thumbnails and lightbox copies, negative probes stay clean.
- WPML/Polylang support via wpml-config.xml (badge and notice texts, content flag copied to translations).

- Automatic AI detection: C2PA/Content Credentials (JPEG APP11/JUMBF, PNG caBX, WebP, MP4/MOV uuid boxes, `.c2pa` sidecars), IPTC digital source type in XMP (element, attribute and rdf list forms) and IPTC-IIM, PNG generator chunks (A1111 `parameters`, ComfyUI `prompt`/`workflow`, NovelAI, InvokeAI, SwarmUI, Fooocus), EXIF/XMP generator signatures with word-boundary matching, JPEG COM segments, MP3 ID3v2 "aigc" declarations.
- Camera rule: C2PA presence alone never auto-labels, since Leica, Sony and Nikon embed Content Credentials in real photos.
- Confidence levels (certain, likely, hint) with configurable behavior per level, a review queue with confirm and dismiss (single and bulk), stored evidence per detection.
- Batched library scan (AJAX, time-budgeted, pausable) plus a per-file re-check.
- Visible badge: overlay or caption mode, 4 positions, 3 sizes, dark, light, outline and icon-only styles, optional generator name, optional alt text note. Rendered server-side (page-cache safe) for blocks (image, gallery, cover, media-text, featured image, video, audio), classic content, template images, text widgets and Elementor incl. Theme Builder. Optional CSS background labeling.
- Machine-readable labeling: IPTC digital source type as XMP for JPEG (APP1), PNG (iTXt) and WebP (RIFF incl. VP8X handling), all size variants, XMP merge that preserves foreign packets, optional IPTC-IIM mirror (JPEG, only when no foreign IPTC block exists), atomic validated writes. Failed writes are surfaced on the attachment instead of failing silently.
- Auto-repair: file fingerprinting plus an hourly integrity sweep restores metadata stripped by image optimizers or thumbnail regeneration.
- WP-CLI: `scan`, `flag`, `unflag`, `status` (table, csv and json export), `write-meta`, `verify-meta --repair`.
- Integrations: AI Engine, AI Power, Elementor AI, WordPress AI; public `transparai_mark_ai` action and detection filters.
- No external requests of any kind.
- Admin design aligned with the CMS-ADMINS design system: scoped `--trai-*` tokens, orange accent for review states, progress and focus; front-end badges stay neutral by design. wp.org icon and banner in the same palette.
- The experimental front-end option now also labels images printed without an attachment ID (ACF image fields returned as URL or array, sliders, page-builder templates) by matching their src against the labeled files, size variants and the -scaled marker included.
- Page-builder support: the server-side wrap now resolves images by class or by src/data-src against the labeled files (page-cache safe), core-rendered builder images get their attachment class restored, WPBakery helper images are tagged via `vc_wpb_getimagesize`, and badges are never injected into the Elementor or WPBakery editing screens. Covers Elementor widgets, galleries, carousels and Theme Builder templates as well as WPBakery rows, single images, galleries and grids.
- Every image module of both builders validated one by one (Elementor free and Pro: image, carousel, basic and Pro gallery, image box, video overlay, testimonial, slides, media carousel, flip box, call to action, hotspot, posts; WPBakery: single image incl. style variants, gallery, carousel, row and column backgrounds, parallax, hoverbox, masonry media grid). The background script now also reads `data-thumbnail` and `.swiper-slide-bg` surfaces, relabels media that appears after page load (lazy galleries, AJAX grids) through a debounced observer, keeps one badge per surface and file, and overlay badges can no longer grow wider than the media they sit on.
