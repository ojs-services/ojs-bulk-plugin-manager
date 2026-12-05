# Changelog — bulkPluginManager

All notable changes to this plugin. Line = supported OJS series.
Package name: `bulkPluginManager-ojs<line>-<version>.tar.gz`.

## 2.2.4.0 — 2026-12-05 — OJS 3.4–3.5
- Security fix for installing and updating OJS Services plugins. Please update.

## 2.2.3.0 — 2026-12-02 — OJS 3.4–3.5
- Link to Bulk Plugin Manager in the backend side menu, for journal managers and site administrators, while the plugin is enabled (as in the OJS 3.3 version). In languages without a translation the link text is English.

## 2.2.2.0 — 2026-11-29 — OJS 3.4–3.5
- Undo after a failed update or repair writes the previous version back in place, file by file, with every file checked and missing files written once more; files that the failed version brought are deleted afterwards. The plugin folder is no longer removed and recreated. The database version records are restored exactly as before.
- If files still cannot be written back, the message lists them, says that the previous version could not be fully restored, and names the backup file that is kept.
- A failed new install still removes the plugin.

## 2.2.1.0 — 2026-11-29 — OJS 3.4–3.5
- Update to a version that already has a database version record (a site that went back to an older version): that record becomes the current one instead of a duplicate record being inserted. Undo restores the previous current record.
- The Repair button is shown only for plugins that have an ojs-services package (for site administrators the list is loaded when the page opens); other plugins are still refused on the server.
- The plugin list shows the OJS line of each package next to its version (e.g. "2.0.1.0 · 3.4–3.5").

## 2.2.0.0 — 2026-11-29 — OJS 3.4–3.5
- Update writes the new files in place instead of removing the plugin folder first; files that the new package no longer has are deleted only after every new file is in place and checked. OJS's own copy routine is not used.
- Repair (site administrators only): rewrites an installed plugin's missing or damaged files from the package of the installed version, with the same backup, file-by-file check and automatic restore. The version record does not change.
- When files still cannot be written after the second try, the message lists them and says that the server may be blocking writes to the `plugins/` folder.

## 2.1.0.0 — 2026-11-29 — OJS 3.4–3.5
- Install and update ojs-services plugins from a list (loaded on request; the package built for this OJS version, newest first).
- Every install or update is checked file by file: the package is extracted and checked, the new files are copied one by one with every copy checked, and missing files are copied once more. A file that is still missing stops the install.
- Before the plugin folder changes, the current version is backed up (ZIP) with its database version record. If a file is still missing, OJS's own installation or upgrade step fails, the plugin does not load in a separate PHP process, or any other error occurs, the previous version and the version record are restored automatically.
- Refused, with nothing changed: packages for another OJS version (a `<compatibility>` block for another line, or OJS 3.3 code without one), a package folder that does not match the plugin name, the same or an older version, a plugin whose folder is missing, a folder without a version record, and Bulk Plugin Manager itself.

## 2.0.0.0 — 2026-11-29 — OJS 3.4–3.5
- First release for OJS 3.4 and 3.5 (one package for both).
- Plugin list with folder state: folder missing, class file missing, OJS 3.3 code that cannot load, `version.xml` missing.
- Integrity diagnostic: checks an installed plugin against its ojs-services package. The package is extracted and copied file by file into temporary folders only (system temp and OJS's cache folder), every stage is compared with the package's file list (count and size), missing files are copied once more, the installed folder is read without changes, and the temporary folders are deleted. Result table, explanation and downloadable report.
- Self-check: `manifest.json` (path, size, SHA-256 of every file); the plugin reports its own missing or changed files.
- Normal page requests do no extra work; English fallback for the plugin's own texts.

The 1.x entries below belong to the OJS 3.3 line.

## 1.12.5.1 — 2026-11-27 — OJS 3.3
- Install and update: if anything fails after the existing plugin has started to be replaced — including PHP errors, not only reported failures — the previous version (files and database version record) is restored. Before, such an error could leave the plugin removed or half-updated.
- The temporary download folder is removed after each install on Windows servers too.

## 1.12.5.0 — 2026-11-27 — OJS 3.3
- On an OJS site using a language the plugin has no translation for, the plugin's own texts (name, description, menu link) are shown in English instead of raw `##key##` placeholders. Languages with a translation (Turkish) are unchanged, and OJS's own texts are not affected.
- Animations and transitions are turned off when the operating system asks for reduced motion; the loading spinner keeps turning slowly.
- README: the installation step names the actual release file (`bulkPluginManager-ojs3.3-<version>.tar.gz`).

## 1.12.4.1 — 2026-11-14 — OJS 3.3
- The plugin's own `version.xml` declares its OJS line with a wildcard (`3.3.0.x`) instead of listing every 3.3.0 release, so new OJS 3.3 patch releases are covered without an update.
- Compatibility blocks of other plugins are matched by OJS line (major.minor): `3.3.0`, `3.3.0.x`, `3.3.0.*`, `~3.3.0` and per-release lists all match OJS 3.3; `3.4`/`3.5` blocks do not.

## 1.12.4.0 — 2026-11-14 — OJS 3.3
- OJS Services: a release is offered only if its tag or package name matches the running OJS line (e.g. `ojs3.3-…` on OJS 3.3). Among matching releases the highest version is chosen.
- GitHub source archives are no longer used as a fallback. If no package exists for this OJS version, the card says so.
- Before installing a package without a `<compatibility>` block, the code is checked: OJS 3.4/3.5 code (namespaced classes) is refused on OJS 3.3 and vice versa.
- After every install or update, OJS is started in a separate process with the new plugin loaded. If that fails, the previous version and its database version record are restored automatically.
- Fixes OJS 3.4/3.5 packages being installed on OJS 3.3 sites when a release had no `<compatibility>` block.

## 1.12.3.0 — 2026-10-13 — OJS 3.3
- Backups tab: select several backups and delete them in one step. Quick selections: all, keep the newest backup of each plugin, older than 30 days.

## 1.12.2.0 — 2026-09-30 — OJS 3.3
- OJS Services: release packages are chosen by file name (`<product>-ojs<line>-<version>.tar.gz`); the package built for the running OJS line is installed, demo builds are never installed. Releases with older asset names keep working.
- Added this changelog.

## 1.12.1.0 — 2026-09-25 — OJS 3.3
- Fixed a template error in 1.12.0.0 that prevented the page from opening.

## 1.12.0.0 — 2026-09-25 — OJS 3.3 (withdrawn)
- OJS Services: enable/disable installed plugins per journal and open their settings from the same card, using OJS's own plugin actions.
- Withdrawn because of a template error; use 1.12.1.0 or later.

## 1.11.8.0 — 2026-09-25 — OJS 3.3
- Actions no longer report a server error when the server prints PHP notices before the response; successful updates are shown as successful.

## 1.11.7.0 — 2026-09-25 — OJS 3.3
- A plugin whose own `version.xml` lists earlier 3.3.0.x patch versions is accepted on later 3.3.0.x installations; packages for another OJS series are still refused.

## 1.11.6.0 — 2026-09-25 — OJS 3.3
- PKP Gallery compatibility is evaluated exactly as OJS does, including version ranges (e.g. `~3.3.0.18`). Fixes plugins such as iThenticate appearing as "Newer" while OJS offered an update.

## 1.11.5.0 — 2026-09-08 — OJS 3.3
- OJS Services offer and install the release that matches the running OJS version.
- The Installed tab correctly detects plugins that are still available in the PKP Gallery.
- A downloaded package is verified (plugin identity and OJS compatibility) before it replaces an existing plugin.

## 1.11.4.0 — 2026-09-08 — OJS 3.3
- Internal build; superseded by 1.11.5.0.

## 1.11.3.0 — 2026-08-04 — OJS 3.3
- Clean DB works for orphaned records left by legacy plugin categories (e.g. OJS 2 citation, metadata and auth plugins).

## 1.11.2.0 — 2026-08-03 — OJS 3.3
- Clean DB verifies on the server that a plugin's files are genuinely gone before removing records, refuses installed or unreadable plugins, and writes a restorable `.sql` backup first.

## 1.11.1.0 — 2026-07-19 — OJS 3.3
- Runs inside the standard OJS backend layout with the native navigation menu; the menu link is a native OJS menu item.

## 1.11.0.0 — 2026-07-04 — OJS 3.3
- Security hardening (CSRF, archive path validation, download URL validation, safe XML parsing).
- Bulk actions on the Installed tab (Fix DB, Reinstall, Clean DB) and clearer missing/orphaned classification.
- Optional GitHub API token; improved error handling; external stylesheet.
