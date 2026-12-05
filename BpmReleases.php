<?php

/**
 * @file plugins/generic/bulkPluginManager/BpmReleases.php
 *
 * @class BpmReleases
 * @brief Finds the ojs-services release package of a plugin for this OJS line.
 *
 * Package names follow <product>-ojs<line>[-<line>]-<version>[-demo|-yama].tar.gz.
 * Only packages whose line covers the running OJS version are used; demo
 * builds never. The release with the installed version is preferred, so the
 * installed files can be compared with exactly the package they came from.
 */

namespace APP\plugins\generic\bulkPluginManager;

use APP\core\Application;
use Exception;
use PKP\config\Config;
use PKP\core\Core;

class BpmReleases
{
    public const ORG = 'ojs-services';

    public const ASSET_PATTERN = '/^([A-Za-z0-9]+)-ojs(3\.\d+)(?:-(3\.\d+))?-(\d+(?:\.\d+){1,3})(?:-(demo|yama))?\.tar\.gz$/';

    /** Repositories that are not installable plugins */
    public const EXCLUDED_REPOS = ['ojs-bulk-plugin-manager', 'bulkPluginManager'];

    public const CACHE_TTL = 3600;

    /** Largest package that is downloaded, bytes */
    public const MAX_PACKAGE_BYTES = 52428800;

    /** Hosts a package download may be redirected to (GitHub's asset storage) */
    public const DOWNLOAD_HOSTS = ['github.com', 'objects.githubusercontent.com', 'release-assets.githubusercontent.com'];

    public function __construct(private string $ojsLine)
    {
    }

    /**
     * The package for $product: same version as installed when it exists,
     * otherwise the newest one for this OJS line.
     *
     * @return array{repo: string, tag: string, asset: string, url: string, version: string, sameAsInstalled: bool}|null
     */
    public function findPackage(string $product, ?string $installedVersion): ?array
    {
        $repos = $this->orgRepos();
        foreach ($this->candidateRepos($product, $repos) as $repo) {
            $found = $this->repoPackages($repo, $product);
            if (!$found) {
                continue;
            }
            $pick = $found[0];
            foreach ($found as $candidate) {
                if ($installedVersion !== null && version_compare($candidate['version'], $installedVersion, '==')) {
                    $pick = $candidate;
                    break;
                }
            }
            $pick['sameAsInstalled'] = $installedVersion !== null && version_compare($pick['version'], $installedVersion, '==');
            return $pick;
        }
        return null;
    }

    /**
     * Newest package of a repository for this OJS line (for install / update).
     */
    public function newestInRepo(string $repo, ?string $product = null): ?array
    {
        return $this->repoPackages($repo, $product)[0] ?? null;
    }

    /**
     * Packages of one repository for this OJS line, newest first; demo builds
     * never.
     *
     * @return array<int, array{repo: string, tag: string, asset: string, url: string, version: string, product: string}>
     */
    public function repoPackages(string $repo, ?string $product = null): array
    {
        $found = [];
        foreach ($this->repoReleases($repo) as $release) {
            if (!empty($release['draft'])) {
                continue;
            }
            foreach ((array) ($release['assets'] ?? []) as $asset) {
                $name = (string) ($asset['name'] ?? '');
                if (!preg_match(self::ASSET_PATTERN, $name, $m)
                    || ($product !== null && strcasecmp($m[1], $product) !== 0)
                    || !empty($m[5])
                    || !$this->lineCovered($m[2], $m[3] ?? '')) {
                    continue;
                }
                $found[] = [
                    'repo' => $repo,
                    'tag' => (string) ($release['tag_name'] ?? ''),
                    'asset' => $name,
                    'url' => (string) ($asset['browser_download_url'] ?? ''),
                    // GitHub's checksum of the asset ("sha256:<hex>"); required for download
                    'digest' => strtolower(trim((string) ($asset['digest'] ?? ''))),
                    'version' => $m[4],
                    'product' => $m[1],
                    // OJS line from the package name: "3.4–3.5" or "3.5"
                    'line' => !empty($m[3]) ? $m[2] . '–' . $m[3] : $m[2],
                ];
            }
        }
        usort($found, fn ($a, $b) => version_compare($b['version'], $a['version']));
        return $found;
    }

    /**
     * Repository descriptions (from the cached organisation listing).
     *
     * @return array<string, string> repo => description
     */
    public function repoDescriptions(): array
    {
        $out = [];
        for ($page = 1; $page <= 3; $page++) {
            $batch = $this->apiGet('/orgs/' . self::ORG . '/repos?per_page=100&page=' . $page, 'repos_' . $page);
            foreach ($batch as $repo) {
                $out[(string) ($repo['name'] ?? '')] = (string) ($repo['description'] ?? '');
            }
            if (count($batch) < 100) {
                break;
            }
        }
        return $out;
    }

    /**
     * Is $url the release asset $assetName of $repo at github.com/ojs-services?
     * Exactly https://github.com/ojs-services/<repo>/releases/download/<tag>/<asset>,
     * with no user, password, port, query or fragment.
     */
    public function isPackageUrl(string $url, string $repo, string $tag, string $assetName): bool
    {
        $parts = parse_url($url);
        if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || strtolower($parts['host'] ?? '') !== 'github.com'
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['query']) || isset($parts['fragment'])
            || strpos($url, '#') !== false || strpos($url, '?') !== false) {
            return false;
        }
        if (!preg_match('#^/' . self::ORG . '/([A-Za-z0-9._-]+)/releases/download/([^/]+)/([^/]+\.tar\.gz)$#', (string) ($parts['path'] ?? ''), $m)) {
            return false;
        }
        return $repo !== '' && $m[1] === $repo
            && rawurldecode($m[2]) === $tag
            && $m[3] === $assetName
            && preg_match(self::ASSET_PATTERN, $assetName) === 1;
    }

    /**
     * Download a package into $dir and check it against GitHub's checksum.
     * Only the exact release asset URL of the package's repository; redirects
     * only over HTTPS to GitHub's download hosts.
     *
     * @param array{repo: string, tag: string, asset: string, url: string, digest?: string} $package
     *
     * @throws BpmPackageException when the package is refused (nothing was changed)
     */
    public function download(array $package, string $dir): string
    {
        $url = (string) ($package['url'] ?? '');
        $assetName = (string) ($package['asset'] ?? '');
        if (!$this->isPackageUrl($url, (string) ($package['repo'] ?? ''), (string) ($package['tag'] ?? ''), $assetName)) {
            throw new BpmPackageException('badUrl', 'Only ojs-services release packages are downloaded. Nothing was changed.');
        }
        $digest = strtolower(trim((string) ($package['digest'] ?? '')));
        if (!preg_match('/^sha256:[0-9a-f]{64}$/', $digest)) {
            throw new BpmPackageException('noChecksum', 'The package has no checksum to verify, so it is not installed. Nothing was changed.');
        }

        $file = $dir . '/' . $assetName;
        $refused = false;
        try {
            Application::get()->getHttpClient()->request('GET', $url, [
                'sink' => $file,
                'timeout' => 120,
                'headers' => ['User-Agent' => 'OJS-Bulk-Plugin-Manager'],
                'allow_redirects' => [
                    'max' => 5,
                    'strict' => true,
                    'protocols' => ['https'],
                    'on_redirect' => function ($request, $response, $uri) use (&$refused) {
                        if (strtolower($uri->getScheme()) !== 'https' || !in_array(strtolower($uri->getHost()), static::DOWNLOAD_HOSTS, true)) {
                            $refused = true;
                            throw new Exception('redirected to an untrusted address');
                        }
                    },
                ],
            ]);
        } catch (\Throwable $e) {
            @unlink($file);
            if ($refused || stripos($e->getMessage(), 'allowed redirect protocols') !== false) {
                throw new BpmPackageException('untrustedRedirect', 'The download was redirected to an untrusted address. Nothing was changed.');
            }
            throw new Exception('The package could not be downloaded. Nothing was changed.');
        }
        $size = is_file($file) ? filesize($file) : 0;
        if ($size < 100 || $size > self::MAX_PACKAGE_BYTES) {
            @unlink($file);
            throw new Exception('The package could not be downloaded. Nothing was changed.');
        }
        if (!hash_equals($digest, 'sha256:' . hash_file('sha256', $file))) {
            @unlink($file);
            throw new BpmPackageException('checksumMismatch', 'Package checksum mismatch. Nothing was changed.');
        }
        return $file;
    }

    /**
     * Does the package line (or range) cover the running OJS line?
     */
    public function lineCovered(string $from, string $to): bool
    {
        $to = $to !== '' ? $to : $from;
        return version_compare($this->ojsLine, $from, '>=') && version_compare($this->ojsLine, $to, '<=');
    }

    /**
     * Repositories most likely to hold $product, best first: exact name, then
     * names containing it (e.g. ojs-journal-metrics for journalMetrics).
     *
     * @param string[] $repos
     *
     * @return string[]
     */
    public function candidateRepos(string $product, array $repos): array
    {
        $norm = fn (string $s) => strtolower(preg_replace('/[^A-Za-z0-9]/', '', $s));
        $p = $norm($product);
        $exact = $contains = [];
        foreach ($repos as $repo) {
            $r = $norm($repo);
            if ($r === $p) {
                $exact[] = $repo;
            } elseif ($p !== '' && str_contains($r, $p)) {
                $contains[] = $repo;
            }
        }
        return array_merge($exact, $contains);
    }

    /**
     * Names of the organisation's active repositories.
     *
     * @return string[]
     */
    public function orgRepos(): array
    {
        $names = [];
        for ($page = 1; $page <= 3; $page++) {
            $batch = $this->apiGet('/orgs/' . self::ORG . '/repos?per_page=100&page=' . $page, 'repos_' . $page);
            foreach ($batch as $repo) {
                if (!empty($repo['archived']) || !empty($repo['disabled'])
                    || in_array($repo['name'] ?? '', self::EXCLUDED_REPOS, true)) {
                    continue;
                }
                $names[] = (string) $repo['name'];
            }
            if (count($batch) < 100) {
                break;
            }
        }
        return $names;
    }

    /**
     * Releases of one repository (newest 100).
     */
    public function repoReleases(string $repo): array
    {
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $repo)) {
            return [];
        }
        return $this->apiGet('/repos/' . self::ORG . '/' . $repo . '/releases?per_page=100', 'rel_' . $repo);
    }

    /**
     * GitHub API GET with a one-hour cache in OJS's cache folder.
     */
    private function apiGet(string $path, string $cacheKey): array
    {
        $cacheFile = Core::getBaseDir() . '/cache/bpm_gh_' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $cacheKey) . '.json';
        if (is_file($cacheFile) && time() - filemtime($cacheFile) < self::CACHE_TTL) {
            $data = json_decode((string) @file_get_contents($cacheFile), true);
            if (is_array($data)) {
                return $data;
            }
        }
        $headers = ['User-Agent' => 'OJS-Bulk-Plugin-Manager', 'Accept' => 'application/vnd.github+json'];
        $token = trim((string) Config::getVar('bulk_plugin_manager', 'github_token', ''));
        if ($token !== '') {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        try {
            $response = Application::get()->getHttpClient()->request('GET', 'https://api.github.com' . $path, [
                'headers' => $headers,
                'timeout' => 20,
            ]);
            $data = json_decode((string) $response->getBody(), true);
        } catch (\Throwable $e) {
            // rate limit or network: fall back to an older cached copy when there is one
            $data = is_file($cacheFile) ? json_decode((string) @file_get_contents($cacheFile), true) : null;
            if (!is_array($data)) {
                throw new Exception('GitHub could not be reached: ' . $e->getMessage());
            }
            return $data;
        }
        if (!is_array($data)) {
            return [];
        }
        @file_put_contents($cacheFile, json_encode($data));
        return $data;
    }
}
