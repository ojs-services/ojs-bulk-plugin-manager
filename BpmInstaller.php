<?php

/**
 * @file plugins/generic/bulkPluginManager/BpmInstaller.php
 *
 * @class BpmInstaller
 * @brief Installs, updates or repairs a plugin from a package, with an
 *        integrity check.
 *
 * Order of work — nothing on disk or in the database changes before step 6:
 *  1. extract the package into a scratch folder and compare it with the
 *     archive's file list (A);
 *  2. validate version.xml: product, category, folder name, OJS line;
 *  3. decide: new install, update to a higher version, or (repair mode) the
 *     installed version again;
 *  4. check that OJS starts in a separate PHP process (smoke-test baseline);
 *  5. keep a copy of the versions rows and a ZIP backup of the current folder;
 *  6. write the files in place, file by file, every copy checked (B), copy
 *     missing files once more (C); still incomplete = undo. The folder is not
 *     removed first; files the new package no longer has are deleted only
 *     after every new file is in place. OJS's copyDir / rmtree are not used:
 *     some servers lose files on that path;
 *  7. run OJS's own install / upgrade step and record the version (not in
 *     repair mode: the version stays the same);
 *  8. load the plugin in a separate PHP process; failure = undo.
 * Any error after step 6 started restores the previous folder from the ZIP
 * backup and the versions rows exactly as they were.
 */

namespace APP\plugins\generic\bulkPluginManager;

use APP\install\Install;
use APP\install\Upgrade;
use Exception;
use Illuminate\Support\Facades\DB;
use PharData;
use PKP\config\Config;
use PKP\core\Core;
use PKP\db\DAORegistry;
use PKP\site\Version;
use PKP\site\VersionCheck;
use Throwable;
use ZipArchive;

class BpmInstaller
{
    /** Products this tool never replaces (itself: the running code) */
    public const PROTECTED_PRODUCTS = ['bulkPluginManager'];

    private ?string $cliPhp = null;

    public function __construct(private BpmIntegrity $integrity)
    {
    }

    /**
     * Install or update from a local package file.
     *
     * @param string|null $expectedProduct the package must contain this product
     *
     * @return array{status: string, message: string, stages: array, ...}
     */
    public function install(string $archive, ?string $expectedProduct = null, bool $repair = false): array
    {
        $tempBase = rtrim(sys_get_temp_dir(), '/\\');
        $scratch = null;
        $undo = null;
        $stages = [];
        $info = [];
        try {
            // 1. extract and check the package
            $entries = $this->integrity->archiveEntries($archive);
            $expected = $entries['files'];
            $scratch = $this->integrity->makeScratch($tempBase, 'bpm_inst_');
            (new PharData($archive))->extractTo($scratch, null, true);
            $source = $scratch . '/' . $entries['top'];
            $stageA = ['id' => 'A', 'step' => 'extract', 'location' => 'system temp'] + $this->integrity->compare($source, $expected);
            $stages[] = $stageA;
            if (!$stageA['ok']) {
                throw new BpmInstallException('The package could not be extracted completely. Nothing was changed.');
            }

            // 2. validate version.xml
            $version = $this->readVersion($source, $entries['top'], $expectedProduct);
            $category = substr($version->getProductType(), strlen('plugins.'));
            $product = $version->getProduct();
            $info = ['category' => $category, 'product' => $product, 'version' => $version->getVersionString()];
            $this->assertLine($source);

            // 3. new install, update or repair
            $dest = Core::getBaseDir() . '/plugins/' . $category . '/' . $product;
            $installed = $this->currentVersion($version->getProductType(), $product);
            $info['installedVersion'] = $installed?->getVersionString();
            $isNew = $installed === null;
            if ($repair) {
                if ($isNew) {
                    throw new BpmInstallException('OJS has no version record for this plugin, so there is nothing to repair. Nothing was changed.');
                }
                if ($installed->compare($version) !== 0) {
                    throw new BpmInstallException('A repair uses the installed version (' . $installed->getVersionString() . '); the package is ' . $version->getVersionString() . '. Nothing was changed.');
                }
            } elseif ($isNew && is_dir($dest)) {
                throw new BpmInstallException('A folder for this plugin exists but OJS has no version record for it. Nothing was changed.');
            } elseif (!$isNew && !is_dir($dest)) {
                throw new BpmInstallException('OJS has a version record for this plugin but its folder is missing. Use Repair (site administrators). Nothing was changed.');
            } elseif (!$isNew && $installed->compare($version) >= 0) {
                throw new BpmInstallException($installed->compare($version) === 0
                    ? 'This version is already installed. To rewrite its files, use Repair (site administrators). Nothing was changed.'
                    : 'A newer version (' . $installed->getVersionString() . ') is installed. Nothing was changed.');
            }
            $info['action'] = $repair ? 'repair' : ($isNew ? 'install' : 'update');

            // 4. smoke-test baseline (before anything changes)
            $cliPhp = $this->findCliPhp($scratch);

            // 5. state needed to undo
            $versionRows = $this->captureVersionRows($version->getProductType(), $product);
            $backupZip = null;
            if (is_dir($dest)) {
                if (!class_exists(ZipArchive::class)) {
                    throw new BpmInstallException('The PHP zip extension is needed to back up the current version. Nothing was changed.');
                }
                $backupZip = $this->backupDir() . '/' . $category . '_' . $product . '_bak_' . date('YmdHis') . '.zip';
                if (!$this->zipFolder($dest, $backupZip)) {
                    throw new BpmInstallException('The current version could not be backed up. Nothing was changed.');
                }
                $info['backup'] = basename($backupZip);
            }

            // 6. write the files in place (the folder is not removed first),
            //    every copy checked; retry missing files once
            $undo = ['productType' => $version->getProductType(), 'product' => $product, 'dest' => $dest, 'zip' => $backupZip, 'rows' => $versionRows];
            $failed = $this->integrity->copyTree($source, $dest, $expected);
            $copied = $this->integrity->compare($dest, $expected);
            $stages[] = ['id' => 'B', 'step' => 'copy', 'location' => 'plugins/' . $category . '/' . $product, 'copyFailures' => count($failed)] + $copied;
            $retryPaths = array_merge($copied['missing'], array_column($copied['sizeMismatch'], 'path'));
            $stillFailed = $this->integrity->retry($source, $dest, $retryPaths);
            $final = $this->integrity->compare($dest, $expected);
            $stages[] = ['id' => 'C', 'step' => 'retry', 'location' => 'plugins/' . $category . '/' . $product, 'retried' => count($retryPaths), 'copyFailures' => count($stillFailed)] + $final;
            if (!$final['ok']) {
                $bad = array_merge($final['missing'], array_column($final['sizeMismatch'], 'path'));
                throw new BpmInstallException(count($bad) . ' file(s) could not be written to the plugin folder, even on a second try ('
                    . implode(', ', array_slice($bad, 0, 10)) . (count($bad) > 10 ? ', …' : '')
                    . '). The server may be blocking writes to the plugins/ folder');
            }
            // files of the previous version that the new package no longer has
            $info['removedOldFiles'] = $this->removeStaleFiles($dest, $expected);

            // 7. OJS's own install / upgrade step, then the version record
            if (!$repair) {
                $this->registerVersion($version, $isNew, $dest);
            }

            // 8. the plugin must load in a separate process
            if ($cliPhp !== '') {
                $smoke = $this->runSmoke($cliPhp, $scratch, 'load', $category, $product);
                $info['smokeTest'] = $smoke['ok'] ? 'passed' : 'failed';
                if (!$smoke['ok']) {
                    error_log('BulkPluginManager: smoke test failed for ' . $category . '/' . $product . ":\n" . $smoke['output']);
                    throw new BpmInstallException('The installed plugin failed to load (' . $this->smokeSummary($smoke) . ')');
                }
            } else {
                $info['smokeTest'] = 'skipped';
                error_log('BulkPluginManager: post-install smoke test skipped for ' . $category . '/' . $product);
            }

            $undo = null;
            $done = $repair ? 'Repaired ' : ($isNew ? 'Installed ' : 'Updated to ');
            return ['status' => 'ok', 'message' => $done . $version->getVersionString() . '.', 'stages' => $stages] + $info;
        } catch (Throwable $e) {
            $message = $e->getMessage();
            if ($undo !== null) {
                error_log('BulkPluginManager: install of ' . $undo['product'] . ' failed after changes began: ' . $message);
                try {
                    $restored = $this->rollback($undo, $stages);
                } catch (Throwable $r) {
                    error_log('BulkPluginManager: RESTORE FAILED for ' . $undo['product'] . ': ' . $r->getMessage());
                    $restored = 'restoring the previous state also failed (' . $r->getMessage() . ')';
                }
                $message = rtrim($message, '. ') . '; ' . $restored . '.';
                $info['rolledBack'] = true;
            } elseif (!$e instanceof BpmInstallException) {
                $message = rtrim($message, '. ') . '. Nothing was changed.';
            }
            return ['status' => 'error', 'message' => $message, 'stages' => $stages] + $info;
        } finally {
            if ($scratch !== null) {
                $this->integrity->removeTree($scratch);
            }
        }
    }

    /**
     * Delete files that are not in the new package, then folders left empty.
     *
     * @param array<string,int> $expected
     */
    private function removeStaleFiles(string $dest, array $expected): int
    {
        $removed = 0;
        foreach ($this->integrity->listFiles($dest) as $rel) {
            if (!array_key_exists($rel, $expected) && @unlink($dest . '/' . $rel)) {
                $removed++;
            }
        }
        $dirs = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dest, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $item) {
            if ($item->isDir()) {
                $dirs[] = $item->getPathname();
            }
        }
        unset($iterator);
        foreach ($dirs as $dir) {
            @rmdir($dir); // succeeds only when the folder is empty
        }
        return $removed;
    }

    /**
     * version.xml of the package: valid, an allowed category, the folder named
     * after the product, not a protected product.
     */
    private function readVersion(string $source, string $top, ?string $expectedProduct): Version
    {
        $file = $source . '/version.xml';
        if (!is_file($file)) {
            throw new BpmInstallException('The package has no version.xml. Nothing was changed.');
        }
        $version = VersionCheck::getValidPluginVersionInfo($file);
        if (!$version) {
            throw new BpmInstallException('The package\'s version.xml is not valid. Nothing was changed.');
        }
        $category = substr((string) $version->getProductType(), strlen('plugins.'));
        $product = (string) $version->getProduct();
        if (strpos((string) $version->getProductType(), 'plugins.') !== 0 || !in_array($category, BulkPluginManagerHandler::CATEGORIES, true)
            || !preg_match('/^[A-Za-z0-9]+$/', $product)) {
            throw new BpmInstallException('The package is not an installable plugin. Nothing was changed.');
        }
        if ($top !== $product) {
            throw new BpmInstallException('The package folder (' . $top . ') does not match the plugin name (' . $product . '). Nothing was changed.');
        }
        if ($expectedProduct !== null && strcasecmp($expectedProduct, $product) !== 0) {
            throw new BpmInstallException('The package contains ' . $product . ', not ' . $expectedProduct . '. Nothing was changed.');
        }
        if (in_array($product, self::PROTECTED_PRODUCTS, true)) {
            throw new BpmInstallException('Bulk Plugin Manager does not replace itself; update it from the OJS plugin page. Nothing was changed.');
        }
        return $version;
    }

    /**
     * The package must be built for this OJS line: a <compatibility> block for
     * this major.minor, or — without one — OJS 3.4/3.5 (namespaced) code.
     */
    private function assertLine(string $source): void
    {
        $xml = @simplexml_load_string((string) file_get_contents($source . '/version.xml'), 'SimpleXMLElement', LIBXML_NONET);
        $current = VersionCheck::getCurrentCodeVersion();
        $line = $current->getMajor() . '.' . $current->getMinor();
        if ($xml && isset($xml->compatibility)) {
            foreach ($xml->compatibility as $compat) {
                if (!in_array((string) $compat['application'], ['ojs2', 'ojs'], true)) {
                    continue;
                }
                foreach ($compat->version as $v) {
                    if (preg_match('/^[~^<>= ]*(\d+)\.(\d+)/', trim((string) $v), $m) && "{$m[1]}.{$m[2]}" === $line) {
                        return;
                    }
                }
            }
            throw new BpmInstallException('The package is built for a different OJS version (this site runs OJS ' . $current->getVersionString() . '). Nothing was changed.');
        }
        $class = $xml && isset($xml->class) ? trim((string) $xml->class) : '';
        $files = array_filter(array_merge($class !== '' ? [$source . '/' . $class . '.php'] : [], glob($source . '/*Plugin*.php') ?: []),
            fn ($f) => is_file($f) && !str_ends_with($f, '.inc.php'));
        foreach ($files as $f) {
            $head = (string) @file_get_contents($f, false, null, 0, 4096);
            if (preg_match('/^\s*namespace\s+APP\\\\plugins\\\\/m', $head)) {
                return;
            }
        }
        throw new BpmInstallException('The package does not contain OJS 3.4/3.5 code (it looks like an OJS 3.3 plugin). Nothing was changed.');
    }

    private function currentVersion(string $productType, string $product): ?Version
    {
        $versionDao = DAORegistry::getDAO('VersionDAO'); /** @var \PKP\site\VersionDAO $versionDao */
        $version = $versionDao->getCurrentVersion($productType, $product);
        return $version instanceof Version ? $version : null;
    }

    /**
     * OJS's own install (install.xml or the default) or upgrade (upgrade.xml)
     * step, then the version record — the same steps as the OJS plugin page.
     */
    protected function registerVersion(Version $version, bool $isNew, string $dest): void
    {
        $site = DAORegistry::getDAO('SiteDAO')->getSite();
        $params = [
            'connectionCharset' => Config::getVar('i18n', 'connection_charset'),
            'databaseDriver' => Config::getVar('database', 'driver'),
            'databaseHost' => Config::getVar('database', 'host'),
            'databasePort' => Config::getVar('database', 'port'),
            'unixSocket' => Config::getVar('database', 'unix_socket'),
            'databaseUsername' => Config::getVar('database', 'username'),
            'databasePassword' => Config::getVar('database', 'password'),
            'databaseName' => Config::getVar('database', 'name'),
            'locale' => $site->getPrimaryLocale(),
            'additionalLocales' => $site->getSupportedLocales(),
        ];
        if ($isNew) {
            $installFile = is_file($dest . '/install.xml') ? $dest . '/install.xml' : Core::getBaseDir() . '/' . PKP_LIB_PATH . '/xml/defaultPluginInstall.xml';
            $installer = new Install($params, $installFile, true);
            $installer->setCurrentVersion($version);
            if (!$installer->execute()) {
                throw new Exception('OJS could not run the plugin\'s installation step: ' . $installer->getErrorString());
            }
        } elseif (is_file($dest . '/upgrade.xml')) {
            $installer = new Upgrade($params, $dest . '/upgrade.xml', true);
            if (!$installer->execute()) {
                throw new Exception('OJS could not run the plugin\'s upgrade step: ' . $installer->getErrorString());
            }
        }
        $this->recordVersion($version);
    }

    /**
     * Make $version the current version record. When a row for exactly this
     * version is already there (a site that went back to an older version),
     * that row becomes current instead of inserting a duplicate.
     */
    private function recordVersion(Version $version): void
    {
        $match = fn () => DB::table('versions')
            ->where('product_type', $version->getProductType())->where('product', $version->getProduct())
            ->where('major', (int) $version->getMajor())->where('minor', (int) $version->getMinor())
            ->where('revision', (int) $version->getRevision())->where('build', (int) $version->getBuild());
        if ($match()->exists()) {
            DB::table('versions')->where('product_type', $version->getProductType())->where('product', $version->getProduct())
                ->update(['current' => 0]);
            $match()->update(['current' => 1]);
            return;
        }
        $version->setCurrent(1);
        DAORegistry::getDAO('VersionDAO')->insertVersion($version, true);
    }

    /**
     * Undo. With a backup (update, repair): the ZIP is extracted into a scratch
     * folder and written back into the plugin folder in place, file by file,
     * every copy checked, missing files written once more; files the backup
     * does not have (brought by the new version) are deleted afterwards. The
     * folder is not removed and recreated: some servers lose files on that
     * path. Without a backup (new install): the plugin folder is removed.
     * The versions rows are written back exactly as they were in both cases.
     *
     * @param array $stages restore stages are appended for the result table
     */
    private function rollback(array $undo, array &$stages): string
    {
        if (!$undo['zip'] || !is_file($undo['zip'])) {
            $this->integrity->removeTree($undo['dest']);
            $this->restoreVersionRows($undo['productType'], $undo['product'], $undo['rows']);
            return 'the plugin was removed';
        }

        $scratch = null;
        try {
            $zip = new ZipArchive();
            if ($zip->open($undo['zip']) !== true) {
                throw new Exception('the backup could not be opened');
            }
            $expected = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = str_replace('\\', '/', (string) $stat['name']);
                $this->integrity->assertSafePath($name);
                if (substr($name, -1) !== '/') {
                    $expected[$name] = (int) $stat['size'];
                }
            }
            $scratch = $this->integrity->makeScratch(rtrim(sys_get_temp_dir(), '/\\'), 'bpm_restore_');
            $zip->extractTo($scratch);
            $zip->close();

            $location = 'plugins/' . basename(dirname($undo['dest'])) . '/' . basename($undo['dest']);
            $this->integrity->copyTree($scratch, $undo['dest'], $expected);
            $copied = $this->integrity->compare($undo['dest'], $expected);
            $stages[] = ['id' => 'R1', 'step' => 'restore', 'location' => $location] + $copied;
            $retryPaths = array_merge($copied['missing'], array_column($copied['sizeMismatch'], 'path'));
            $this->integrity->retry($scratch, $undo['dest'], $retryPaths);
            $final = $this->integrity->compare($undo['dest'], $expected);
            $stages[] = ['id' => 'R2', 'step' => 'restoreRetry', 'location' => $location, 'retried' => count($retryPaths)] + $final;
            // files of the failed new version that the backup does not have
            $this->removeStaleFiles($undo['dest'], $expected);
        } finally {
            if ($scratch !== null) {
                $this->integrity->removeTree($scratch);
            }
            $this->restoreVersionRows($undo['productType'], $undo['product'], $undo['rows']);
        }

        if (!$final['ok']) {
            $bad = array_merge($final['missing'], array_column($final['sizeMismatch'], 'path'));
            error_log('BulkPluginManager: RESTORE INCOMPLETE for ' . $undo['product'] . ': ' . implode(', ', $bad));
            return 'the previous version could not be fully restored: ' . count($bad) . ' file(s) could not be written back ('
                . implode(', ', array_slice($bad, 0, 10)) . (count($bad) > 10 ? ', …' : '')
                . '); the backup is kept as ' . basename($undo['zip']);
        }
        return 'the previous version was restored';
    }

    private function captureVersionRows(string $productType, string $product): array
    {
        return DB::table('versions')->where('product_type', $productType)->where('product', $product)
            ->get()->map(fn ($row) => (array) $row)->all();
    }

    private function restoreVersionRows(string $productType, string $product, array $rows): void
    {
        DB::table('versions')->where('product_type', $productType)->where('product', $product)->delete();
        foreach ($rows as $row) {
            DB::table('versions')->insert($row);
        }
    }

    private function backupDir(): string
    {
        $dir = rtrim((string) Config::getVar('files', 'files_dir'), '/\\') . '/bulkPluginManager_backups';
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new BpmInstallException('The backup folder could not be created. Nothing was changed.');
        }
        return $dir;
    }

    private function zipFolder(string $dir, string $zipPath): bool
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return false;
        }
        $root = realpath($dir);
        $count = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \RecursiveDirectoryIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $file) {
            $rel = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
            $file->isDir() ? $zip->addEmptyDir($rel) : ($zip->addFile($file->getPathname(), $rel) && $count++);
        }
        return $zip->close() && is_file($zipPath) && ($count === 0 || filesize($zipPath) > 0);
    }

    /**
     * A PHP command-line binary of the same major.minor as this PHP that can
     * start this OJS installation, or '' (smoke test then skipped and logged).
     */
    private function findCliPhp(string $workDir): string
    {
        if ($this->cliPhp !== null) {
            return $this->cliPhp;
        }
        $this->cliPhp = '';
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        if (!function_exists('exec') || in_array('exec', $disabled, true)) {
            error_log('BulkPluginManager: smoke test unavailable (exec disabled)');
            return '';
        }
        $mm = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $candidates = [];
        if (PHP_SAPI === 'cli' || PHP_SAPI === 'cli-server' || preg_match('/^php[0-9.]*(-cli)?(\.exe)?$/i', basename((string) PHP_BINARY))) {
            $candidates[] = PHP_BINARY;
        }
        $ext = (string) ini_get('extension_dir');
        if ($ext !== '') {
            $base = dirname(rtrim($ext, '/\\'));
            array_push($candidates, $base . '/php.exe', $base . '/php', $base . '/bin/php');
        }
        array_push($candidates,
            PHP_BINDIR . '/php', PHP_BINDIR . '/php.exe',
            '/opt/cpanel/ea-php' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '/root/usr/bin/php',
            '/opt/alt/php' . PHP_MAJOR_VERSION . PHP_MINOR_VERSION . '/usr/bin/php',
            '/usr/bin/php' . $mm, '/usr/local/bin/php', '/usr/bin/php'
        );
        foreach (array_unique($candidates) as $php) {
            if (@is_file($php) && $this->runSmoke($php, $workDir, 'boot', '', '')['boot']) {
                return $this->cliPhp = $php;
            }
        }
        error_log('BulkPluginManager: smoke test unavailable (no PHP ' . $mm . ' CLI that can start OJS)');
        return '';
    }

    /**
     * Start OJS in a separate PHP process; mode "load" also loads the plugin.
     * A separate process: a fatal error must not stop the request that has to
     * undo the installation.
     *
     * @return array{start: bool, boot: bool, ok: bool, output: string}
     */
    private function runSmoke(string $php, string $workDir, string $mode, string $category, string $product): array
    {
        $base = Core::getBaseDir();
        $script = $workDir . '/bpm_smoke_' . $mode . '.php';
        $mm = PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION;
        $code = "<?php\n"
            . "echo 'BPM_CLI_START ' . PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . \"\\n\";\n"
            . "if (PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION !== " . var_export($mm, true) . ") { echo \"BPM_CLI_MISMATCH\\n\"; exit(3); }\n"
            . "chdir(" . var_export($base, true) . ");\n"
            . "require " . var_export($base . '/tools/bootstrap.php', true) . ";\n"
            . "class BpmSmokeTool extends \\PKP\\cliTool\\CommandLineTool {\n"
            . "  public function execute() {\n"
            . "    echo \"BPM_BOOT_OK\\n\";\n"
            . "    if (" . var_export($mode, true) . " !== 'load') return;\n"
            . "    \$p = \\PKP\\plugins\\PluginRegistry::loadPlugin(" . var_export($category, true) . ", " . var_export($product, true) . ");\n"
            . "    if (!is_object(\$p)) { echo \"BPM_SMOKE_FAIL plugin did not load\\n\"; return; }\n"
            . "    \$p->getDisplayName();\n"
            . "    echo 'BPM_SMOKE_OK ' . get_class(\$p) . \"\\n\";\n"
            . "  }\n"
            . "}\n"
            . "(new BpmSmokeTool(['bpmSmoke']))->execute();\n";
        if (@file_put_contents($script, $code) === false) {
            return ['start' => false, 'boot' => false, 'ok' => false, 'output' => 'cannot write smoke script'];
        }
        $out = [];
        $rc = 0;
        @exec(escapeshellarg($php) . ' -d display_errors=stderr -d log_errors=0 -d xdebug.mode=off ' . escapeshellarg($script) . ' 2>&1', $out, $rc);
        @unlink($script);
        $text = implode("\n", $out);
        return [
            'start' => str_contains($text, 'BPM_CLI_START') && !str_contains($text, 'BPM_CLI_MISMATCH'),
            'boot' => str_contains($text, 'BPM_BOOT_OK'),
            'ok' => str_contains($text, 'BPM_SMOKE_OK'),
            'output' => $text,
        ];
    }

    private function smokeSummary(array $smoke): string
    {
        $lines = [];
        foreach (preg_split('/\r?\n/', $smoke['output']) as $line) {
            if (preg_match('/(Fatal error|Parse error|Uncaught|Error:|BPM_SMOKE_FAIL)/i', $line)) {
                $lines[] = trim(preg_replace('/\s+/', ' ', $line));
            }
        }
        $summary = substr(implode(' | ', array_slice($lines, 0, 2)), 0, 400);
        if (!$smoke['boot']) {
            return 'OJS could not start with this plugin installed' . ($summary !== '' ? ': ' . $summary : '');
        }
        return $summary !== '' ? $summary : 'the plugin class could not be loaded';
    }
}

/**
 * A refusal with a message for the user (its text already says what changed).
 */
class BpmInstallException extends Exception
{
}
