<?php

/**
 * @file plugins/generic/bulkPluginManager/BulkPluginManagerPlugin.php
 *
 * @class BulkPluginManagerPlugin
 * @brief Bulk Plugin Manager for OJS 3.4 / 3.5.
 *
 * Little work on other requests: the plugin routes its own page, adds an
 * English fallback for its own missing texts, and adds a link to the backend
 * side menu for journal managers and site administrators.
 */

namespace APP\plugins\generic\bulkPluginManager;

use APP\core\Application;
use APP\template\TemplateManager;
use PKP\core\PKPPageRouter;
use PKP\facades\Locale;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\RedirectAction;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\security\Role;
use PKP\security\Validation;

class BulkPluginManagerPlugin extends GenericPlugin
{
    /** This product's locale keys start with this */
    public const LOCALE_PREFIX = 'plugins.generic.bulkPluginManager.';

    /** Page name routed to this plugin */
    public const PAGE = 'bulkPluginManager';

    /** Registered the English fallback in this request already */
    private static bool $englishFallbackRegistered = false;

    /**
     * @copydoc Plugin::register()
     */
    public function register($category, $path, $mainContextId = null)
    {
        $success = parent::register($category, $path, $mainContextId);
        $this->registerEnglishFallback();

        if ($success && $this->getEnabled($mainContextId)) {
            Hook::add('LoadHandler', [$this, 'callbackLoadHandler']);
            Hook::add('TemplateManager::setupBackendPage', [$this, 'callbackSetupBackendPage']);
        }
        return $success;
    }

    /**
     * Backend side menu link, for journal managers and site administrators
     * (the same roles that may open the page; as in the OJS 3.3 version).
     */
    public function callbackSetupBackendPage(string $hookName, array $args): bool
    {
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        $user = $request->getUser();
        $router = $request->getRouter();
        if (!$context || !$user || !$router instanceof PKPPageRouter) {
            return Hook::CONTINUE;
        }
        if (!$user->hasRole([Role::ROLE_ID_MANAGER], $context->getId()) && !Validation::isSiteAdmin()) {
            return Hook::CONTINUE;
        }
        $templateMgr = TemplateManager::getManager($request);
        $menu = (array) $templateMgr->getState('menu');
        if (empty($menu) || isset($menu[self::PAGE])) {
            return Hook::CONTINUE;
        }
        $menu[self::PAGE] = [
            'name' => $this->getDisplayName(),
            'url' => $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, self::PAGE),
            'isCurrent' => $router->getRequestedPage($request) === self::PAGE,
            // OJS 3.5 menu entries need an icon from the core set; 3.4 ignores it
            'icon' => 'Tools',
        ];
        $templateMgr->setState(['menu' => $menu]);
        return Hook::CONTINUE;
    }

    /**
     * Route /bulkPluginManager to this plugin's handler; nothing else.
     */
    public function callbackLoadHandler(string $hookName, array $args): bool
    {
        if ($args[0] !== self::PAGE) {
            return Hook::CONTINUE;
        }
        $handler = &$args[3];
        $handler = new BulkPluginManagerHandler($this);
        return Hook::ABORT;
    }

    /**
     * @copydoc Plugin::getDisplayName()
     */
    public function getDisplayName()
    {
        return $this->text('displayName', 'Bulk Plugin Manager');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    public function getDescription()
    {
        return $this->text('description', 'Installs and updates ojs-services plugins with an integrity check, and finds missing or damaged plugin files.');
    }

    /**
     * "Open" link in the plugin list.
     */
    public function getActions($request, $actionArgs)
    {
        $actions = parent::getActions($request, $actionArgs);
        if (!$this->getEnabled() || !$request->getContext()) {
            return $actions;
        }
        $url = $request->getDispatcher()->url($request, Application::ROUTE_PAGE, null, self::PAGE);
        array_unshift($actions, new LinkAction(
            'openBulkPluginManager',
            new RedirectAction($url),
            $this->text('open', 'Open Bulk Plugin Manager')
        ));
        return $actions;
    }

    /**
     * Translated text, or the English literal when even the English locale
     * file is missing (servers that drop files from sub-folders on upload).
     */
    public function text(string $key, string $english): string
    {
        $text = __(self::LOCALE_PREFIX . $key);
        return strpos($text, '##') === 0 ? $english : $text;
    }

    /**
     * English fallback for this product's own texts (OJS 3.4/3.5 show ##key##
     * for a missing key). Only keys with this product's prefix are touched.
     */
    private function registerEnglishFallback(): void
    {
        if (self::$englishFallbackRegistered) {
            return;
        }
        self::$englishFallbackRegistered = true;
        Hook::add('Locale::translate', function (string $hookName, array $args): bool {
            $value = &$args[0];
            $key = (string) $args[1];
            $locale = (string) $args[4];
            if ($locale === 'en' || strpos($key, self::LOCALE_PREFIX) !== 0) {
                return Hook::CONTINUE;
            }
            $english = $args[3] === null
                ? Locale::get($key, (array) $args[2], 'en')
                : Locale::choice($key, (int) $args[3], (array) $args[2], 'en');
            if (strpos($english, '##') === 0) {
                return Hook::CONTINUE;
            }
            $value = $english;
            return Hook::ABORT;
        });
    }
}
