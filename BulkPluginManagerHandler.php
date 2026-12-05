<?php

/**
 * @file plugins/generic/bulkPluginManager/BulkPluginManagerHandler.php
 *
 * @class BulkPluginManagerHandler
 * @brief Page and actions of Bulk Plugin Manager (OJS 3.4 / 3.5).
 *
 * index     — the page
 * plugins   — installed plugins (JSON, read only)
 * diagnose  — integrity diagnostic of one plugin (POST + CSRF, JSON);
 *             writes only into scratch folders and removes them
 * catalog   — ojs-services plugins with the package for this OJS line (JSON, read only)
 * install   — install or update one ojs-services plugin (POST + CSRF, JSON);
 *             see BpmInstaller for the order of work and the undo
 * repair    — rewrite an installed plugin's files with its installed version
 *             (site administrators only; POST + CSRF, JSON)
 */

namespace APP\plugins\generic\bulkPluginManager;

use APP\core\Application;
use APP\handler\Handler;
use APP\template\TemplateManager;
use Illuminate\Support\Facades\DB;
use PKP\core\Core;
use PKP\security\authorization\ContextRequiredPolicy;
use PKP\security\authorization\PolicySet;
use PKP\security\authorization\RoleBasedHandlerOperationPolicy;
use PKP\security\Role;
use PKP\site\VersionCheck;
use Throwable;

class BulkPluginManagerHandler extends Handler
{
    /** Plugin categories that may be inspected */
    public const CATEGORIES = ['generic', 'themes', 'blocks', 'importexport', 'reports', 'gateways', 'metadata', 'oaiMetadataFormats', 'paymethod', 'pubIds'];

    public function __construct(private BulkPluginManagerPlugin $plugin)
    {
        parent::__construct();
        // Site administrators and journal managers (the tool's purpose).
        $this->addRoleAssignment(
            [Role::ROLE_ID_SITE_ADMIN, Role::ROLE_ID_MANAGER],
            ['index', 'plugins', 'diagnose', 'catalog', 'install']
        );
        // Repair rewrites a plugin folder used by every journal: site administrators only.
        $this->addRoleAssignment([Role::ROLE_ID_SITE_ADMIN], ['repair']);
    }

    /**
     * @copydoc PKPHandler::authorize()
     */
    public function authorize($request, &$args, $roleAssignments)
    {
        $this->addPolicy(new ContextRequiredPolicy($request));
        $rolePolicy = new PolicySet(PolicySet::COMBINING_PERMIT_OVERRIDES);
        foreach ($roleAssignments as $role => $operations) {
            $rolePolicy->addPolicy(new RoleBasedHandlerOperationPolicy($request, $role, $operations));
        }
        $this->addPolicy($rolePolicy);
        return parent::authorize($request, $args, $roleAssignments);
    }

    /**
     * The page.
     */
    public function index($args, $request)
    {
        $this->_isBackendPage = true;
        $this->setupTemplate($request);

        $pluginDir = Core::getBaseDir() . '/' . $this->plugin->getPluginPath();
        $selfCheck = (new BpmIntegrity())->verifyManifest($pluginDir);
        $dispatcher = $request->getDispatcher();
        $page = BulkPluginManagerPlugin::PAGE;

        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'pageTitle' => $this->plugin->getDisplayName(),
            'pageWidth' => 'full',
            'bpmVersion' => $this->pluginVersion(),
            'bpmConfig' => json_encode([
                'csrfToken' => $this->csrfToken($request),
                'urls' => [
                    'plugins' => $dispatcher->url($request, Application::ROUTE_PAGE, null, $page, 'plugins'),
                    'diagnose' => $dispatcher->url($request, Application::ROUTE_PAGE, null, $page, 'diagnose'),
                    'catalog' => $dispatcher->url($request, Application::ROUTE_PAGE, null, $page, 'catalog'),
                    'install' => $dispatcher->url($request, Application::ROUTE_PAGE, null, $page, 'install'),
                    'repair' => $dispatcher->url($request, Application::ROUTE_PAGE, null, $page, 'repair'),
                ],
                'ojsVersion' => VersionCheck::getCurrentCodeVersion()->getVersionString(),
                'php' => PHP_VERSION,
                'selfCheck' => $selfCheck,
                'locale' => substr((string) \PKP\facades\Locale::getLocale(), 0, 2),
                'isSiteAdmin' => (bool) \PKP\security\Validation::isSiteAdmin(),
            ], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT),
        ]);
        // Styles go into the page head: the backend mounts the page content as a
        // Vue app, which drops <style> elements inside it.
        $css = @file_get_contents($pluginDir . '/bulkPluginManager.css');
        if (is_string($css) && $css !== '') {
            $templateMgr->addStyleSheet('bulkPluginManager', $css, ['inline' => true, 'contexts' => 'backend']);
        }
        // Template and styles sit in the plugin's root folder on purpose: some
        // servers drop files from sub-folders when a package is uploaded.
        $templateMgr->display('file:' . $pluginDir . '/bulkPluginManager.tpl');
    }

    /**
     * Installed plugins (read only).
     */
    public function plugins($args, $request)
    {
        $list = [];
        $rows = DB::table('versions')
            ->where('current', 1)
            ->where('product_type', 'like', 'plugins.%')
            ->orderBy('product_type')->orderBy('product')
            ->get(['product_type', 'product', 'major', 'minor', 'revision', 'build']);
        foreach ($rows as $row) {
            $category = substr($row->product_type, strlen('plugins.'));
            if (!in_array($category, self::CATEGORIES, true) || !preg_match('/^[A-Za-z0-9]+$/', $row->product)) {
                continue;
            }
            $dir = $this->pluginDir($category, $row->product);
            $list[] = [
                'category' => $category,
                'product' => $row->product,
                'folder' => basename($dir),
                'version' => "{$row->major}.{$row->minor}.{$row->revision}.{$row->build}",
                'dirExists' => is_dir($dir),
                'hasVersionXml' => is_file($dir . '/version.xml'),
                'hasClassFile' => $this->hasClassFile($dir),
                'legacy33' => $this->isLegacy33($dir),
            ];
        }
        $this->sendJson(['status' => 'ok', 'plugins' => $list]);
    }

    /**
     * Integrity diagnostic of one installed plugin against its ojs-services package.
     */
    public function diagnose($args, $request)
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            $this->sendJson(['status' => 'error', 'message' => 'Invalid request.'], 403);
        }
        $category = (string) $request->getUserVar('category');
        $product = (string) $request->getUserVar('product');
        if (!in_array($category, self::CATEGORIES, true) || !preg_match('/^[A-Za-z0-9]+$/', $product)) {
            $this->sendJson(['status' => 'error', 'message' => 'Invalid plugin.'], 400);
        }

        @set_time_limit(300);
        $integrity = new BpmIntegrity();
        $tempBase = rtrim(sys_get_temp_dir(), '/\\');
        $downloadDir = null;
        // The response is sent only after the scratch folders are removed
        // (exit would skip a finally block).
        $response = null;
        try {
            $installed = DB::table('versions')
                ->where('product_type', 'plugins.' . $category)->where('product', $product)->where('current', 1)
                ->first(['major', 'minor', 'revision', 'build']);
            $installedVersion = $installed ? "{$installed->major}.{$installed->minor}.{$installed->revision}.{$installed->build}" : null;

            $releases = new BpmReleases($this->ojsLine());
            $package = $releases->findPackage($product, $installedVersion);
            if ($package === null) {
                throw new \Exception('No ojs-services package for this plugin and OJS version was found. Plugins from private repositories can be checked only with a GitHub token ([bulk_plugin_manager] github_token in config.inc.php).');
            }

            $downloadDir = $integrity->makeScratch($tempBase, 'bpm_diag_d_');
            $archive = $releases->download($package, $downloadDir);

            // Copy stages: system temp, and a folder on the same file system as
            // plugins/ (OJS's cache folder) — never plugins/ itself.
            $copyBases = [
                'system temp' => $tempBase,
                'OJS cache folder' => Core::getBaseDir() . '/cache',
            ];
            $installedDir = $this->pluginDir($category, $product);
            $result = $integrity->diagnose($archive, $tempBase, $copyBases, $installedDir);

            $response = [
                'status' => 'ok',
                'plugin' => ['category' => $category, 'product' => $product, 'installedVersion' => $installedVersion],
                'package' => $package + ['sha256' => hash_file('sha256', $archive), 'bytes' => filesize($archive)],
                'server' => [
                    'ojs' => VersionCheck::getCurrentCodeVersion()->getVersionString(),
                    'php' => PHP_VERSION,
                    'os' => PHP_OS_FAMILY,
                    'software' => (string) ($_SERVER['SERVER_SOFTWARE'] ?? ''),
                ],
            ] + $result;
        } catch (Throwable $e) {
            error_log('BulkPluginManager diagnose ' . $category . '/' . $product . ': ' . $e->getMessage());
            $response = $this->errorResponse($e);
        } finally {
            if ($downloadDir !== null) {
                $integrity->removeTree($downloadDir);
            }
        }
        $this->sendJson($response);
    }

    /** @var array<string,array<string,string>> category => application name => folder */
    private array $folderMap = [];

    /**
     * Repair: write the installed version's package over an installed plugin
     * (missing or damaged files), in place, with the same backup, check and
     * undo as an update. Site administrators only.
     */
    public function repair($args, $request)
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            $this->sendJson(['status' => 'error', 'message' => 'Invalid request.'], 403);
        }
        $category = (string) $request->getUserVar('category');
        $product = (string) $request->getUserVar('product');
        if (!in_array($category, self::CATEGORIES, true) || !preg_match('/^[A-Za-z0-9]+$/', $product)) {
            $this->sendJson(['status' => 'error', 'message' => 'Invalid plugin.'], 400);
        }

        @set_time_limit(300);
        $integrity = new BpmIntegrity();
        $downloadDir = null;
        try {
            $installed = DB::table('versions')
                ->where('product_type', 'plugins.' . $category)->where('product', $product)->where('current', 1)
                ->first(['major', 'minor', 'revision', 'build']);
            if (!$installed) {
                throw new \Exception('OJS has no version record for this plugin, so there is nothing to repair. Nothing was changed.');
            }
            $installedVersion = "{$installed->major}.{$installed->minor}.{$installed->revision}.{$installed->build}";
            $releases = new BpmReleases($this->ojsLine());
            $package = $releases->findPackage($product, $installedVersion);
            if ($package === null || !$package['sameAsInstalled']) {
                throw new \Exception('No ojs-services package of the installed version (' . $installedVersion . ') was found, so the plugin cannot be repaired here. Nothing was changed.');
            }
            $downloadDir = $integrity->makeScratch(rtrim(sys_get_temp_dir(), '/\\'), 'bpm_rep_d_');
            $archive = $releases->download($package, $downloadDir);
            $response = (new BpmInstaller($integrity))->install($archive, $product, true)
                + ['package' => ['asset' => $package['asset'], 'repo' => $package['repo'], 'tag' => $package['tag'], 'sha256' => hash_file('sha256', $archive)]];
        } catch (Throwable $e) {
            error_log('BulkPluginManager repair ' . $category . '/' . $product . ': ' . $e->getMessage());
            $response = $this->errorResponse($e) + ['stages' => []];
        } finally {
            if ($downloadDir !== null) {
                $integrity->removeTree($downloadDir);
            }
        }
        $this->sendJson($response);
    }

    /**
     * ojs-services plugins: newest package for this OJS line and the installed
     * version (read only; GitHub answers are cached for an hour).
     */
    public function catalog($args, $request)
    {
        try {
            $releases = new BpmReleases($this->ojsLine());
            $descriptions = $releases->repoDescriptions();
            $installed = [];
            foreach (DB::table('versions')->where('current', 1)->where('product_type', 'like', 'plugins.%')
                ->get(['product_type', 'product', 'major', 'minor', 'revision', 'build']) as $row) {
                $installed[strtolower($row->product)] = "{$row->major}.{$row->minor}.{$row->revision}.{$row->build}";
            }
            $list = [];
            foreach ($releases->orgRepos() as $repo) {
                $pkg = $releases->newestInRepo($repo);
                if ($pkg === null) {
                    continue;
                }
                $current = $installed[strtolower($pkg['product'])] ?? null;
                $list[] = [
                    'repo' => $repo,
                    'product' => $pkg['product'],
                    'description' => $descriptions[$repo] ?? '',
                    'available' => $pkg['version'],
                    'line' => $pkg['line'],
                    'installed' => $current,
                    'state' => $current === null ? 'install' : (version_compare($pkg['version'], $current, '>') ? 'update' : 'current'),
                    'protected' => in_array($pkg['product'], BpmInstaller::PROTECTED_PRODUCTS, true),
                ];
            }
            usort($list, fn ($a, $b) => strcasecmp($a['product'], $b['product']));
            $this->sendJson(['status' => 'ok', 'plugins' => $list]);
        } catch (Throwable $e) {
            error_log('BulkPluginManager catalog: ' . $e->getMessage());
            $this->sendJson(['status' => 'error', 'message' => $e->getMessage()]);
        }
    }

    /**
     * Install or update one ojs-services plugin. The package is looked up on
     * the server from the repository name; no URL is taken from the request.
     */
    public function install($args, $request)
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            $this->sendJson(['status' => 'error', 'message' => 'Invalid request.'], 403);
        }
        $repo = (string) $request->getUserVar('repo');
        $product = (string) $request->getUserVar('product');
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $repo) || !preg_match('/^[A-Za-z0-9]+$/', $product)) {
            $this->sendJson(['status' => 'error', 'message' => 'Invalid plugin.'], 400);
        }

        @set_time_limit(300);
        $integrity = new BpmIntegrity();
        $downloadDir = null;
        try {
            $releases = new BpmReleases($this->ojsLine());
            if (!in_array($repo, $releases->orgRepos(), true)) {
                throw new \Exception('Unknown ojs-services repository. Nothing was changed.');
            }
            $package = $releases->newestInRepo($repo, $product);
            if ($package === null) {
                throw new \Exception('No package of this plugin for this OJS version was found. Nothing was changed.');
            }
            $downloadDir = $integrity->makeScratch(rtrim(sys_get_temp_dir(), '/\\'), 'bpm_inst_d_');
            $archive = $releases->download($package, $downloadDir);
            $response = (new BpmInstaller($integrity))->install($archive, $product)
                + ['package' => ['asset' => $package['asset'], 'repo' => $repo, 'tag' => $package['tag'], 'sha256' => hash_file('sha256', $archive)]];
        } catch (Throwable $e) {
            error_log('BulkPluginManager install ' . $repo . '/' . $product . ': ' . $e->getMessage());
            $response = $this->errorResponse($e) + ['stages' => []];
        } finally {
            if ($downloadDir !== null) {
                $integrity->removeTree($downloadDir);
            }
        }
        $this->sendJson($response);
    }

    /**
     * Folder of an installed plugin. Usually plugins/<category>/<product>, but
     * a few core plugins live in a differently named folder (counterReport in
     * plugins/reports/counter), so version.xml application names are used.
     */
    private function pluginDir(string $category, string $product): string
    {
        $root = Core::getBaseDir() . '/plugins/' . $category;
        if (!isset($this->folderMap[$category])) {
            $this->folderMap[$category] = [];
            foreach (glob($root . '/*/version.xml') ?: [] as $xml) {
                if (preg_match('#<application>\s*([A-Za-z0-9]+)\s*</application>#', (string) @file_get_contents($xml), $m)) {
                    $this->folderMap[$category][$m[1]] = basename(dirname($xml));
                }
            }
        }
        return $root . '/' . ($this->folderMap[$category][$product] ?? $product);
    }

    /**
     * Does the folder hold the plugin's class file? With a <class> in
     * version.xml that file must exist; otherwise any plugin class file.
     */
    private function hasClassFile(string $dir): bool
    {
        $xml = $dir . '/version.xml';
        if (is_file($xml) && preg_match('#<class>\s*([A-Za-z0-9_]+)\s*</class>#', (string) file_get_contents($xml), $m)) {
            return is_file($dir . '/' . $m[1] . '.php');
        }
        return is_file($dir . '/index.php') || (bool) $this->namespacedPluginFiles($dir);
    }

    /**
     * OJS 3.3 plugin (.inc.php classes only): cannot load on OJS 3.4 / 3.5.
     */
    private function isLegacy33(string $dir): bool
    {
        return (bool) glob($dir . '/*.inc.php') && !$this->namespacedPluginFiles($dir);
    }

    /**
     * Plugin class files of OJS 3.4 / 3.5 (*Plugin*.php, not *.inc.php).
     *
     * @return string[]
     */
    private function namespacedPluginFiles(string $dir): array
    {
        return array_values(array_filter(glob($dir . '/*Plugin*.php') ?: [], fn ($f) => !str_ends_with($f, '.inc.php')));
    }

    private function ojsLine(): string
    {
        $v = VersionCheck::getCurrentCodeVersion();
        return $v->getMajor() . '.' . $v->getMinor();
    }

    private function pluginVersion(): string
    {
        $xml = Core::getBaseDir() . '/' . $this->plugin->getPluginPath() . '/version.xml';
        return is_file($xml) && preg_match('#<release>([^<]+)</release>#', (string) file_get_contents($xml), $m) ? $m[1] : '';
    }

    /**
     * CSRF token: OJS 3.5 session token(), OJS 3.4 getCSRFToken().
     */
    private function csrfToken($request): string
    {
        $session = $request->getSession();
        return method_exists($session, 'token') ? (string) $session->token() : (string) $session->getCSRFToken();
    }

    /**
     * Error answer; a refused package also carries its reason code, so the page
     * can show the message in the selected language.
     */
    private function errorResponse(Throwable $e): array
    {
        $response = ['status' => 'error', 'message' => $e->getMessage()];
        if ($e instanceof BpmPackageException) {
            $response['code'] = $e->getReason();
        }
        return $response;
    }

    /**
     * Send a JSON response and stop; anything printed earlier is discarded.
     */
    private function sendJson(array $data, int $status = 200): void
    {
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}
