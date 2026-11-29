# Bulk Plugin Manager for OJS 3.4 / 3.5

![Version](https://img.shields.io/badge/version-2.0.0-blue)
![OJS](https://img.shields.io/badge/OJS-3.4%20%7C%203.5-green)
![License](https://img.shields.io/badge/license-GPL--3.0-orange)

[Türkçe](README_TR.md)

Finds missing or damaged plugin files. Version 2.0 is the first release for OJS 3.4 and 3.5; it contains the integrity diagnostic. For OJS 3.3 use the 1.x line.

## What it does

- **Plugin list:** every installed plugin with its folder state: folder missing, class file missing, OJS 3.3 code that cannot load on 3.4/3.5, `version.xml` missing.
- **Diagnose:** checks one installed plugin against its ojs-services release package:
  1. downloads the package for this OJS version (the same version as installed when it exists);
  2. extracts it into the system temporary folder;
  3. copies it file by file into two temporary folders: the system temporary folder and OJS's `cache` folder, which is on the same disk as `plugins/`;
  4. compares every stage with the package's own file list (number of files and their sizes) and copies missing files once more;
  5. reads the installed plugin folder and lists missing or different files;
  6. deletes all temporary folders.

  **Nothing under `plugins/` is written or changed.** The result is shown as a table, with a short explanation, and can be downloaded as a text report.
- **Self-check:** the package contains `manifest.json`, which lists every file with its size and SHA-256. When the page opens, the plugin checks its own files against it. If the server dropped files during the upload, the page says which ones.

## Why

Some servers lose files when a plugin package is uploaded through the OJS plugin page: one file from each sub-folder, while OJS still reports success. The diagnostic shows whether this happens on your server, at which step (extracting or copying), and whether a second copy fixes it.

## Installation

1. Download `bulkPluginManager-ojs3.4-3.5-<version>.tar.gz` from [Releases](../../releases).
2. In OJS: Settings > Website > Plugins > Upload A New Plugin, or extract into `plugins/generic/`.
3. Enable **Bulk Plugin Manager** under Generic Plugins. Then use **Open Bulk Plugin Manager** in its row.

The page and its styles are in the plugin's root folder on purpose, so the tool keeps working on servers that drop files from sub-folders.

## Access

Site administrators and journal managers.

```
https://yoursite.com/index.php/JOURNAL/bulkPluginManager
```

## Optional configuration

Packages are found through the GitHub API (60 requests per hour without a token; results are cached for one hour). To raise the limit or check plugins from private repositories, add a token to `config.inc.php`:

```ini
[bulk_plugin_manager]
github_token = "ghp_your_token_here"
```

## Security

- Diagnose accepts only POST requests with a valid OJS CSRF token.
- Plugin category and name are checked against a whitelist and a strict pattern.
- Packages are downloaded only over HTTPS from `github.com/ojs-services`.
- Archive entries that could leave the target folder are rejected.

## Compatibility

OJS 3.4.0.x and 3.5.0.x. PHP 8.0 or later.

## License

[GPL v3](LICENSE)

## Author

[OJS Services](https://github.com/ojs-services)
