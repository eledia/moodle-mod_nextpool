# Changelog

All notable changes to Nextpool (`mod_nextpool`) are documented here.
Format based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
versioning follows [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased] (version 2026112901)

### Added — cmi5 packages, course structure (M09, task225)
- `cmi5.xml` in the top folder of a ZIP makes it a cmi5 package, also next to `tincan.xml` (q213); a course structure
  file alone is accepted when every unit address is absolute (q217). The structure is checked against the cmi5
  schema (shipped in `thirdparty/cmi5`), ids must be unique, relative unit files must exist.
- External units only for https addresses on the new setting "Allowed addresses for external cmi5 units" (q207).
- Titles and descriptions keep all languages; shown in the user's language, else the first (q218).
- Parsed structures are cached per version (cache `cmi5manifest`).

### Added — cmi5 launch (M09, task226)
- `launch.php?au=<unit>` starts an assignable unit: the LRS abandons the open session of the learner in the activity,
  writes `LMS.LaunchData` and `launched`; the launch URL carries endpoint, fetch, actor, registration and activityId,
  but no credential (adr34). Learners launch in Normal mode, people without "attempt" in Browse mode (q203).
- Units in the package are delivered by `content.php` under the session key; external units start from their own
  address after the address list was checked again, else learners see that the unit is unavailable (q216).
- Units with launchMethod OwnWindow open in a new window. `return.php` brings the learner back to the activity (q208).

### Added — cmi5 completion and grade (M09, task227)
- New completion rule "cmi5": complete when every unit meets its moveOn rule (Passed, Completed, CompletedAndPassed,
  CompletedOrPassed, NotApplicable). Placing or updating to a cmi5 version sets it; the activity settings show the
  rules as text and cannot change them (q201). A switch back to TinCan restores the site default (q211).
- NotApplicable counts once the learner launched that unit in Normal mode, or any unit if all are NotApplicable (q202).
- The platform records `satisfied` once per block and for the course (cmi5 9.3.9).
- Grade: average of the units' scores, each by the grade rule of the activity (q200).

### Added — cmi5 activity page, reporting, preview, upload, privacy (M09, task228–task232)
- The activity page lists the learning units of a package with several units in its outline, each with its state,
  score, start button, a new-window hint and the server of external units (q215). Above 200 units, blocks get pages
  of at most 100 items.
- Progress overview, attempts view (state per unit), statistics and Care use the cmi5 evaluation.
- Catalogue preview of cmi5 packages in Browse mode, one chapter per unit; nothing is stored.
- "Upload content" and the catalogue accept cmi5 packages and course structure files (`.xml`), shown as
  "xAPI package (cmi5)" (q212).
- Privacy: external cmi5 units are declared as an external location.

## [2.1.0] — 2026-11-26 (version 2026111571, MATURITY_ALPHA)

### Changed — Marketplace review (MMRT-309)
- Full Moodle GPL boilerplate header with `@copyright` and `@license` in `scorm/adapter.js`, `scorm/runtime.js`,
  `templates/scorm_player.mustache` and `templates/scorm_runtime.mustache`.

### Changed — repository layout (eLeDia), Moodle 5.1 or later
- The plugin now lives in `public/mod/nextpool/` of the Nextpool repository, as the eLeDia repository layout requires;
  README, LICENSE, `.gitattributes` and `.gitignore` are in the plugin folder. Player specifications and plans moved into `docs/`; the scorm-again provenance record moved to `thirdparty/scorm-again/provenance.json`.
- `requires` raised to Moodle 5.1 (`2025100600`), `supported` is `[501, 502]`: the `public/` layout exists from 5.1.

### Added — Care timeline result provider (task180, local preparation)
- Optional latest-attempt summaries through the existing Care signal-details hook. Reuses the progress-report capability and activity separate groups; ordinary/older Care queries unchanged. No raw statement copy, new endpoint or hard Care dependency.

### Added — anonymous previews (F16)
- The catalogue preview provider serves xAPI and SCORM through signed, expiring, cookie-free addresses. Its
  xAPI receiver acknowledges and discards data; SCORM uses the pinned scorm-again runtime entirely in memory,
  with automatic commits disabled. No real learner launch or learning data is created.
- SCORM packages with several SCOs expose a chapter list. Media pause on area changes; closing discards the
  preview. Source code and provenance for the additional SCORM 1.2 runtime are documented.

### Fixed — learner experience and packages
- The removed-launch-version browser regression drains distribution and its follow-up apply task separately,
  and verifies the applied version before deleting the old version. The missing-version notice stays unchanged.
- Missing-version errors return safely through the containing player. SCORM shares the titled player toolbar,
  uses GET after starting, and keeps technical diagnostics for content managers. Descriptions, learning time,
  clear next steps, visible focus and 44-pixel targets improve the learner view.
- Package entry counts, actual decompressed sizes and metadata reads are bounded. SCORM restore reconstructs
  files and manifest from the validated archive and validates checkpoints rather than trusting backup fields.
- Learners receive an opaque version-change signal; internal version numbers remain restricted to managers.

### Documentation
- Dokumentation (task129/task149/task206): Vorschau ohne Lerndaten, Auswertung, Sicherheitsgrenzen und Betriebshinweise mit dem implementierten Stand abgeglichen.

### Added — M08 direct uploads
- Teachers can check and upload xAPI, SCORM, H5P or individual files from the Nextpool entry page. The content
  creates the appropriate Moodle activity and a course-bound catalogue item together, preserving the chosen
  section, position, visibility, licence and author. Invalid archives and missing activity permissions are
  explained before saving; required H5P libraries need library-update permission.
- New versions of course-bound SCORM, H5P and file activities have a separate upload page. Unsafe updates are
  published and offered with a reason, preserving the existing activity and learner data. Changed content in
  the course is identified. Course backups carry the type; older archives infer it from the activity.
- Direct uploads use the activity defaults; additional activity settings are edited afterwards. Returning to a
  version before M08 after uploading one of the additional types is unsupported because older code rejects
  those types in a course context. No database migration is required.



### Security
- Unpacked xAPI packages belong to the guest user, so Moodle's H5P player (`/h5p/embed.php`) no longer shows an
  `.h5p` file in a package and no longer installs the libraries in it (bug238, version 2026111510). Before, for items
  in the system or a course category context, everybody who knew the address could view such a file, without login
  unless the site forces it, and trigger the site-wide installation of its libraries. The upgrade gives packages
  unpacked before the guest user as owner and deletes H5P contents Moodle had already deployed from them; if it
  removed any, it says so (also in the upgrade log) and asks admins to check the installed H5P content types. Needs
  `local_nextpool` 2026111543.

### Fixed
- Every void takes grade and completion back, also one stored without an activity context (bug143, task145); needs
  `local_eledia_lrs` 2026111520.
- A tab that started the content before a package update keeps its package version (bug146).
- The completion rule no longer runs into an endless recursion for everybody who has not met it yet (bug235,
  regression of task144 on develop only): course pages with a Nextpool activity, placing an xAPI item and every
  incoming statement ran out of memory. The stored state now comes straight from the completion table.
- Nextpool activities support the group mode; the progress overview needs it (task124, FR-M07-04).

### Changed
- Adding the activity starts on a short page "Source" with two tiles, "From the catalogue" and "Upload content",
  when both ways are possible; the form appears only for the upload and has a link "Change source" (task170, q134).
- The upload form presets "All rights reserved" when the site has no default licence (task169).
- The activity page shows "All rights reserved" as a © icon when the item has no licence instead of hiding the
  licence (task169, replaces the behaviour of task158).

### Added
- Learning hints for LernHive Care (L07, task125): two static analytics models, installed disabled – "content
  started, no progress for more than a week" and "content not passed" – with an indicator for failed attempts.
  They count learners only and activities the learner can see.
- Callback for the Care hook `collect_signal_details` (task128): names the activities behind a hint. Without Care
  nothing changes.
- The xAPI content type delivers anonymous learning statistics per catalogue item (F15, task126); needs
  `local_nextpool` 2026111530.
- Progress overview per activity for trainers (M07, task124): page "Progress" with status, progress, result, score,
  version, last learning step and attempts per learner, filter, sorting, group mode and messaging; summary on the
  activity page. Needs `local/eledia_lrs:viewcourse`, which takes effect for the first time: check the roles before
  updating. No detailed reporting and no download.

### Fixed
- Saving the activity settings while completion is locked no longer drops the completion rule (task144, bug142).
- Grades and completion stay when the LRS retention period or a restore removes the underlying statements; only a
  void takes them back (task144, bug143, q130).

### Changed
- The learner view no longer shows a licence tag when the entry has no licence (task158).
- Settings page: defaults first, then packages, then the SCORM 2004 prototype; number settings check a minimum
  (task154).
- The evaluation of launch results (`results::evaluate()`, M03) also says whether the content was failed (a failure
  without any pass; passed once stays passed, q121) and counts the failures after the latest pass
  (`failed`, `failedattempts`); statements with the verb failed are now loaded for it. Completion and grade do not
  change (task123, version 2026111409).
- Strings (task87): the link "Open in a new window" no longer repeats "(opens in new window)" for screen readers; English
  "activity ID" instead of "activity id"; German "aktiviert/deaktiviert" for the slasharguments check and "das
  Admin-Team stellt sie unter … ein" for the missing content origin.
- Once uploading is locked, the activity settings link "Propose a new version" to the proposal page of the catalogue
  (`\local_nextpool\api::get_propose_url()`, F07 task82, M06.AC08, F07.AC09, version 2026111407, requires
  `local_nextpool` 2026111419) instead of the item page; without the capability to propose there is no link.

### Added
- One state per learner and activity for the progress overview (M07), the learning hints (L07) and the item
  statistics (F15): `mod_nextpool\local\learner_state::for_cm()` reads started, first and latest learning step,
  completed, result and score from the launch statements by the rules of completion and grade, and progress,
  attempts, learning time, version and last access from the aggregate, in batches through the LRS API;
  `learner_state::learners()` lists the active learners with `local/eledia_lrs:recorded` (no trial launches of
  teachers, no objections). Only for activities with the xAPI player (`applies()`). Plan 21 task123, FR-ALL-02,
  FR-ALL-03, FR-M07-09; version 2026111409, requires `local_eledia_lrs` 2026111501.
- Teachers can add a Nextpool activity by uploading an xAPI package (M06 task78d, TD-406, version 2026111404,
  requires `local_nextpool` 2026111410): with a storage location for direct uploads, the activity chooser opens the
  activity form, which asks "How do you want to add the content?" — "Choose from the catalogue" leads to the catalogue
  browser as before, "Upload a package" shows a file picker (one `.zip`, course upload limit), "Check package" (fills
  an empty name and description from `tincan.xml` and announces the result), licence (default: site default), author
  (default: the teacher, linked to the account while unchanged; q53) and a note on the responsibility for the content
  (U-25). Saving checks the package and the storage location first and reports problems at the file field; it then
  creates the activity together with an item available only in this course, the file in the storage location, the
  published version 1 and a placement that updates automatically (`local_nextpool\local\direct_upload`), or nothing.
  An empty name takes the title from `tincan.xml`. Without a storage location for direct uploads, adding the activity
  opens the catalogue as before. The module archetype is now `MOD_ARCHETYPE_OTHER`. New: `mod_nextpool\local\upload`,
  `package::validate_file()`; `package::validate()` also returns the description from `tincan.xml`.
- Teachers can upload a new version of their own package in the activity settings (M06 task78e, TD-407, version
  2026111406): for an activity whose catalogue item was uploaded from this course, the section "Package" shows the
  current package, "Upload a new version" (one `.zip`, course upload limit) and an optional "Changes in this version".
  Saving checks the package, an unchanged package and the storage location of the item first and reports problems at
  the file field; a package of another xAPI activity needs the confirmation "Use the package with the different
  activity id" (M06.AC07). The new version is published and applied at once; completion, grades and statements stay
  (M06.AC06). Once the editorial team made the item available outside the course, or the activity uses an item of
  another course, the section only explains that the editorial team can provide a new version, with a link to the
  catalogue item for those who can open it (M06.AC08); `nextpool_update_instance()` checks the same rule again.
  New: `upload::get_uploaded_item()`, `get_applied()`, `check_new_version()`, `add_version_from_form()`,
  `get_propose_url()` (uses `\local_nextpool\api::get_propose_url()` once F07 task82 provides it).
- Event `content_launched` logs the display mode (`display`: embed or window) of each start besides the version; this covers task19 (`content_delivered`), there is no event per package file.
- Web service `mod_nextpool_get_applied_version` (Ajax): the info page in window mode checks for a newer applied version when the person returns to it and offers a reload (U-23).
- Status check `slasharguments`: warns when file paths in URLs are off, which xAPI content needs to load its files (bug63, Q-19).

### Changed
- Slimmer player toolbar (task107): one low line without frame or background; the way back reads "← Overview", and
  full screen and "Open in a new window" are round icon buttons with tooltip and accessible name. The player region
  no longer shows a focus ring after "Start"; links, icon buttons and the content keep their visible focus ring.
- The xAPI handler checks every file before it becomes a version (`validate_package()`, task78d): imports from a
  storage location, uploads in the item form and direct uploads refuse files that are no valid TinCan package (no ZIP,
  unsafe path, above the size limit, no `tincan.xml`, not exactly one launch file) with the reason, instead of failing
  only when the version is placed or launched.
- Embedded player: a toolbar above the frame with "Back to overview" (instead of "Back to <title>"; shortened to "Overview" by task107), "Full screen" (only where the browser allows it) and "Open in a new window" as buttons with icons; the frame sits in a card with rounded corners. In window mode the start button carries an icon and a short hint that progress shows on the info page afterwards; the notice page in the new window opens the content with "Open content" instead of "Continue".
- New activity icon (`icon.svg`, `monologo.svg`) in the eLeDia line style, the same book stack as the catalogue.
- Info page redesigned for learners: licence (and version, for teachers) are small tags next to the start button; own progress shows as steps (started, then completed or passed per completion rule) with Moodle check marks, the grade as a ring with its percentage; the changelog folds away. Authors are named only for Creative Commons licences, which require attribution (M04.AC01 adjusted).
- Package files of xAPI content may be cached by the browser for a year (`Cache-Control: private, max-age=31536000, immutable`, never public): the URL holds the key of one launch, whose files never change. The resolved package version is cached per launch key (cache `contenttarget`), so a package file needs two database reads instead of six or more; the launch credential is still checked on every request. A window keeps the version it loaded its first file from; after the launched version is gone, files already in the browser cache may still show until the next file from the server shows the message of bug92 (bug46).
- Evaluating a launch after each statement loads only statements with a result or verb completed/passed, not the whole session (bug63, Q-23).
- The activity page takes the author names from `local_nextpool` (`item_manager::get_author_names()`), the same as file attributions (bug63, Q-13).
- SCORM result rules decided by the PO (q41): teachers choose per activity whether the last finished or the best attempt counts (default: last finished); retries are unlimited; the grade is `score.scaled` times the maximum grade of the activity, negative scores count as 0; a reached completion stays after a worse attempt. The upgrade moves SCORM grade items from -100..100 to 0..maximum grade and recalculates the grades.

### Fixed
- HTML pages of a package are no longer cached by the browser (`send_file()` with lifetime 0, no `immutable`): `content.php` rewrites them on delivery (compatibility script, bug99), so after an upgrade the same launch URL delivers another page. A browser that had kept the page from before the upgrade showed a Rise package blank although the fix was installed. Scripts, styles, images and other files keep the private one-year cache; new: `launcher::get_file_lifetime()`, `get_send_options()` takes the file name (bug233, version 2026111500).
- The progress ring on the info page no longer uses the `pathLength` attribute, which the Mustache lint (HTML validator) rejects; the circle has a circumference of 100 anyway (bug100).
- Articulate Rise packages (and other packages that read cookies, local storage or the service worker while loading) no longer stay blank: HTML pages of a package get a small inline script first that replaces only what the sandbox blocks (no service worker; cookies, `localStorage` and `sessionStorage` in memory for the page). The sandbox and its opaque origin stay as they are (bug99, q35).
- Teachers without the attempt capability see "Package imported (version N). Learners can start the activity." after a SCORM import instead of "No learning attempt is available" (bug90).
- When nothing can be launched, people who manage the activity see the cause and a link to fix it; learners see the general notice as before (U-21).
- The notice of a newer version in window mode names the version number only to people who may see the applied version (`mod/nextpool:viewversion`, M04.AC02); participants read it without a number (bug97).
- Package files of a launched version that no longer exists are not replaced by the current version: the content frame shows a message with a link back to the activity (HTTP 410, bug92).
- A start that waits for another request unpacking the same version reports that instead of the generic lock timeout, and uses the result of the other request (bug63, Q-18).
- After the start of embedded content the focus moves to the player region (bug63, U-24).
- The automatic completion of SCORM activities is stored; a strict comparison with `completion_info::is_enabled()` never matched (bug87).
- Deleting all grades in a course reset also deletes the learning data of Nextpool activities (launch statements, registrations, states, SCORM attempts), so grades no longer come back (q37, bug31).
- Without a valid isolated content origin the SCORM player hides the start: learners read that the content is not available yet, teachers get a notice with a link to the setting; the setting `scormorigin` is checked on save (bug83).
- Mark SCORM launcher Behat scenarios as accessibility tests so Moodle initializes Axe (bug81).
- The details list of the activity page fits into 320 px without horizontal scrolling (bug85).
- A start of an unpacked version reads only its `tincan.xml` instead of copying and checking the ZIP again (bug32).
- The info page hides a grade that is hidden in the gradebook (bug43).
- Privacy metadata link grades and completion to core and name the LRS (bug44).
- Package files of the launched version are found through the `local_nextpool` API (bug45).
- The fragment of the launch file (e.g. `index.html#/start`) reaches the package (bug47).
- The unpacked package is limited by the site's maximum upload size (`maxbytes`) instead of PHP's upload limit (bug48).
- Renaming the activity no longer recalculates all grades; only a changed maximum grade or grade rule does (bug49).
- Starting uses Post/Redirect/Get: the player page has its own URL and a reload shows it again instead of
  sending the form and creating a new credential (bug50).
- Restore keeps `timemodified` (bug62).
- The item description becomes the intro only purified (bug41).
- Grade and completion follow the learning records after the LRS transaction commits (bug63).
- People who manage the activity see why a start failed (bug63).

### Added
- Scheduled task `cleanup_scorm_attempts`: deletes SCORM attempts with the maximum age of the LRS (`local_eledia_lrs/retentiondays`), like the learning records (q41).
- Setting `maxunpackedsize` (default 500 MB): largest unpacked xAPI package when the site sets no maximum upload size (q38, bug39).
- Event `\mod_nextpool\event\content_launched` for each start (bug50).
- Experimental local SCORM 2004 4th Edition engine (scorm-again 3.4.7, MIT), disabled by default.
- Immutable package imports, versioned attempts, atomic checkpoint receipts and Prepare/Resolve crash recovery.
- Isolated HTTPS content hosts with scoped leases and Moodle access checks.
- SCORM privacy export/deletion, backup/restore, fixed lab grading/completion and a separate reconciliation task.
- Response-enforced SCORM sandbox and parent frame policies restricted to the guarded launch endpoint; valid iframe markup without suppressing HTML validation (bug80).
- Additive upgrade from the xAPI schema. The existing v1 upgrade guard remains in place.
- Capability `mod/nextpool:attempt` (students): starting and saving SCORM attempts is a write permission of
  its own, so guests with view access cannot create attempts.
- Capability `mod/nextpool:managecontent` (editing teachers, managers; RISK_XSS): import immutable SCORM
  package versions into provisioned lab activities.

The SCORM catalogue handler is pending; lab activities are created with the test generator.
Scope and limitations: `docs/13-scorm2004-integration.md`.

## [2.0.0] — unreleased (version 2026110103, MATURITY_ALPHA)

Rebuilt as the xAPI player of the Nextpool suite (M01–M04). Activities of 0.x are not migrated.

### Added
- The activity is created only by placing a catalogue item of type xAPI package (`local_nextpool`); adding it
  from the activity chooser opens the catalogue.
- Launch of TinCan packages (`tincan.xml`) with a short-lived launch credential of `local_eledia_lrs`,
  embedded in the page or in a new window.
- Package files are served by `content.php` only for an active launch credential of the activity, in a
  CSP sandbox (opaque origin), with `nosniff`, `no-referrer` and the MIME type by file extension.
- Completion rule "required status" (completed, passed, completed or passed) and grade from the highest,
  latest or first score, both from the statements of the launch; recalculated after a void.
- Info page with licence and authors; teachers see the applied version, its changelog and a waiting version.
  Names, roles, licence and version label are escaped once (bug42). Static texts are no live regions.
- The embedded player keeps the configured height but shrinks to the window (bug73); the frame title is escaped once.
- After an update an unfinished attempt starts afresh with a notice (q13); content in a new window shows the
  notice there before it starts, instead of on the next Moodle page (bug35).
- Site defaults for display, completion rule, grade rule and frame height.
- German language strings.

### Changed
- Requires Moodle 5.0 (2025041400), `local_nextpool` and `local_eledia_lrs`.
- Capabilities: `mod/nextpool:view`, `mod/nextpool:viewversion`, `mod/nextpool:addinstance`; guests no longer
  have `view`.

### Removed
- Nextcloud file activity of 0.x: WebDAV client and settings, embed modes, version pinning, teacher comments
  and their notifications, the update check task and the version cache. Nextcloud is a storage location of
  the catalogue now (`nextpoolsource_nextcloud`).
- The upgrade stops with a message while activities of 0.x exist.

## [0.2.0] — 2026-08-13

### Added
- Nextcloud app-password mode (WebDAV Basic Auth) as a warned fallback to the OAuth 2 system account.
- Activity icon.

## [0.1.0] — 2026-07-05

Initial scaffold. Not yet functional.
