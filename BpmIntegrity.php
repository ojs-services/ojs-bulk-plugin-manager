<?php

/**
 * @file plugins/generic/bulkPluginManager/BpmIntegrity.php
 *
 * @class BpmIntegrity
 * @brief Compares the files of a plugin package with the files on disk.
 *
 * The diagnostic run never writes under plugins/: it extracts and copies the
 * package only into scratch folders, compares every stage with the archive's
 * own file list (count + size), retries missing files once, reads the
 * installed plugin folder without changing it, and removes its scratch
 * folders when it is done.
 */

namespace APP\plugins\generic\bulkPluginManager;

use Exception;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

class BpmIntegrity
{
    /** Pause before the retry pass, microseconds */
    public const RETRY_DELAY_US = 300000;

    /**
     * Files of a .tar.gz package: the single top folder and relative path => size.
     *
     * @return array{top: string, files: array<string,int>}
     */
    public function archiveEntries(string $archive): array
    {
        $phar = new PharData($archive);
        $files = [];
        $tops = [];
        $iterator = new RecursiveIteratorIterator($phar, RecursiveIteratorIterator::SELF_FIRST);
        foreach ($iterator as $item) {
            $path = str_replace('\\', '/', $iterator->getSubPathName());
            $this->assertSafePath($path);
            $parts = explode('/', $path);
            $tops[$parts[0]] = true;
            if ($item->isFile() && count($parts) > 1) {
                $files[implode('/', array_slice($parts, 1))] = (int) $item->getSize();
            }
        }
        unset($iterator, $phar);
        if (count($tops) !== 1) {
            throw new Exception('The package must contain exactly one top folder.');
        }
        ksort($files);
        return ['top' => (string) array_key_first($tops), 'files' => $files];
    }

    /**
     * Reject archive entries that could escape the target folder.
     */
    public function assertSafePath(string $path): void
    {
        if ($path === '' || strpos($path, "\0") !== false || $path[0] === '/'
            || preg_match('#^[A-Za-z]:#', $path) || preg_match('#(^|/)\.\.(/|$)#', $path)) {
            throw new Exception('Unsafe archive entry: ' . $path);
        }
    }

    /**
     * Compare a folder with the expected file list.
     *
     * @param array<string,int> $expected relative path => size
     */
    public function compare(string $root, array $expected): array
    {
        clearstatcache();
        $missing = [];
        $sizeMismatch = [];
        foreach ($expected as $rel => $size) {
            $path = $root . '/' . $rel;
            if (!is_file($path)) {
                $missing[] = $rel;
                continue;
            }
            $actual = (int) filesize($path);
            if ($actual !== $size) {
                $sizeMismatch[] = ['path' => $rel, 'expected' => $size, 'actual' => $actual];
            }
        }
        $extra = 0;
        if (is_dir($root)) {
            foreach ($this->listFiles($root) as $rel) {
                if (!array_key_exists($rel, $expected)) {
                    $extra++;
                }
            }
        }
        return [
            'expected' => count($expected),
            'present' => count($expected) - count($missing),
            'missing' => $missing,
            'sizeMismatch' => $sizeMismatch,
            'extra' => $extra,
            'ok' => !$missing && !$sizeMismatch,
        ];
    }

    /**
     * Relative paths of all files under a folder.
     *
     * @return string[]
     */
    public function listFiles(string $root): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            }
        }
        return $files;
    }

    /**
     * Copy the expected files from one tree to another; every copy is checked.
     *
     * @param array<string,int> $expected
     *
     * @return string[] relative paths that could not be copied
     */
    public function copyTree(string $source, string $dest, array $expected): array
    {
        $failed = [];
        foreach (array_keys($expected) as $rel) {
            if (!$this->copyFile($source . '/' . $rel, $dest . '/' . $rel)) {
                $failed[] = $rel;
            }
        }
        return $failed;
    }

    /**
     * Copy the given files once more after a short pause.
     *
     * @param string[] $paths
     *
     * @return string[] relative paths that still could not be copied
     */
    public function retry(string $source, string $dest, array $paths): array
    {
        if (!$paths) {
            return [];
        }
        usleep(self::RETRY_DELAY_US);
        clearstatcache();
        $failed = [];
        foreach ($paths as $rel) {
            if (!$this->copyFile($source . '/' . $rel, $dest . '/' . $rel)) {
                $failed[] = $rel;
            }
        }
        return $failed;
    }

    /**
     * Copy one file, creating its folder when needed.
     */
    protected function copyFile(string $source, string $dest): bool
    {
        $dir = dirname($dest);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            return false;
        }
        return @copy($source, $dest) && is_file($dest);
    }

    /**
     * Create a new, empty scratch folder under $base.
     */
    public function makeScratch(string $base, string $prefix): string
    {
        $dir = rtrim($base, '/\\') . '/' . $prefix . bin2hex(random_bytes(6));
        if (!@mkdir($dir, 0755, true)) {
            throw new Exception('Could not create a scratch folder in ' . $base);
        }
        return $dir;
    }

    /**
     * Delete a folder tree.
     */
    public function removeTree(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $file->isDir() && !$file->isLink() ? @rmdir($file->getPathname()) : @unlink($file->getPathname());
        }
        unset($iterator);
        @rmdir($dir);
    }

    /**
     * Diagnostic run. Writes only into fresh scratch folders under the given
     * bases and removes them afterwards; $installedDir is only read.
     *
     * @param array<string,string> $copyBases label => base folder for the copy stages
     */
    public function diagnose(string $archive, string $tempBase, array $copyBases, ?string $installedDir): array
    {
        $scratch = [];
        $stages = [];
        try {
            $entries = $this->archiveEntries($archive);
            $expected = $entries['files'];

            // A: extract the package into the system temporary folder
            $extractRoot = $scratch[] = $this->makeScratch($tempBase, 'bpm_diag_x_');
            $stage = ['id' => 'A', 'step' => 'extract', 'location' => 'system temp'];
            try {
                (new PharData($archive))->extractTo($extractRoot, null, true);
                $stage += $this->compare($extractRoot . '/' . $entries['top'], $expected);
            } catch (Throwable $e) {
                $stage += ['ok' => false, 'error' => $e->getMessage()];
            }
            $stages[] = $stage;
            $source = $extractRoot . '/' . $entries['top'];

            // B/C: copy file by file into each location, then retry what is missing
            $n = 0;
            foreach ($copyBases as $label => $base) {
                $n++;
                if (!is_dir($base) || !is_writable($base)) {
                    $stages[] = ['id' => 'B' . $n, 'step' => 'copy', 'location' => $label, 'skipped' => true, 'ok' => false, 'error' => 'not writable'];
                    continue;
                }
                $dest = ($scratch[] = $this->makeScratch($base, 'bpm_diag_c_')) . '/' . $entries['top'];
                $failed = $this->copyTree($source, $dest, $expected);
                $copied = $this->compare($dest, $expected);
                $stages[] = ['id' => 'B' . $n, 'step' => 'copy', 'location' => $label, 'copyFailures' => count($failed)] + $copied;
                $retryPaths = array_merge($copied['missing'], array_column($copied['sizeMismatch'], 'path'));
                $stillFailed = $this->retry($source, $dest, $retryPaths);
                $stages[] = ['id' => 'C' . $n, 'step' => 'retry', 'location' => $label, 'retried' => count($retryPaths), 'copyFailures' => count($stillFailed)]
                    + $this->compare($dest, $expected);
            }

            // I: the installed plugin folder, read only
            if ($installedDir !== null) {
                $label = 'plugins/' . basename(dirname($installedDir)) . '/' . basename($installedDir);
                $stages[] = ['id' => 'I', 'step' => 'installed', 'location' => $label, 'exists' => is_dir($installedDir)]
                    + $this->compare($installedDir, $expected);
            }

            return ['top' => $entries['top'], 'expected' => $expected, 'stages' => $stages];
        } finally {
            foreach ($scratch as $dir) {
                $this->removeTree($dir);
            }
        }
    }

    /**
     * Check a plugin folder against its manifest.json (path => size, sha256).
     *
     * @return array{ok: bool, checked: int, missing: string[], changed: string[], error?: string}
     */
    public function verifyManifest(string $pluginDir): array
    {
        $file = $pluginDir . '/manifest.json';
        if (!is_file($file)) {
            return ['ok' => false, 'checked' => 0, 'missing' => [], 'changed' => [], 'error' => 'manifest.json not found'];
        }
        $manifest = json_decode((string) file_get_contents($file), true);
        if (!is_array($manifest) || !isset($manifest['files']) || !is_array($manifest['files'])) {
            return ['ok' => false, 'checked' => 0, 'missing' => [], 'changed' => [], 'error' => 'manifest.json is not valid'];
        }
        $missing = [];
        $changed = [];
        foreach ($manifest['files'] as $rel => $info) {
            $this->assertSafePath((string) $rel);
            $path = $pluginDir . '/' . $rel;
            if (!is_file($path)) {
                $missing[] = $rel;
            } elseif (filesize($path) !== (int) ($info['size'] ?? -1) || hash_file('sha256', $path) !== ($info['sha256'] ?? '')) {
                $changed[] = $rel;
            }
        }
        return ['ok' => !$missing && !$changed, 'checked' => count($manifest['files']), 'missing' => $missing, 'changed' => $changed];
    }
}
