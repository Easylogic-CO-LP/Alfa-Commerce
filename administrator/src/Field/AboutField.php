<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\MultilingualHelper;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\ClearData\ClearDataExtensions;
use Alfa\Component\Alfa\Administrator\Service\Setup\AlfaVersion;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Form\FormField;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Multilanguage;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Version;
use Joomla\Database\DatabaseInterface;

/**
 * The About card of the Options screen: who made Alfa Commerce, which release
 * is installed, what it runs on, whether the runtime meets its requirements,
 * how Joomla is configured and which Alfa extensions are present: a
 * read-only page the shop can hand to support as-is.
 *
 * The interface words (headings, labels, statuses, badges, buttons, hints)
 * come from the language files. What reads the same in every language stays
 * literal: the product, company and author names, the licence's name, the
 * addresses, the version numbers and the technical names (PHP, the database
 * engines, extension elements, template and language codes). The plain-text
 * support report stays English whatever the administrator's language,
 * because support reads it.
 *
 * Release is open; the environment, the PHP requirements, the Joomla
 * configuration and the installed extensions fold in native details elements,
 * closed until opened, so the tab stays short. The markup is the
 * administrator template's own vocabulary (cards, details, tables, badges).
 * The component's administrator stylesheet comes to the Options screen with
 * this card: what the screen itself needs is in it, under com_config.
 *
 * The field stores nothing: it renders no input, so the form never receives
 * a value for it.
 *
 * @since  2.0.0
 */
class AboutField extends FormField
{
    /**
     * @var string Field type.
     */
    protected $type = 'About';

    /**
     * @var bool The card carries its own heading; the form label stays empty.
     */
    protected $hiddenLabel = true;

    /**
     * @var bool The card is the description.
     */
    protected $hiddenDescription = true;

    private const PRODUCT = 'Alfa Commerce';
    private const COMPANY = 'Easylogic CO LP';
    private const COMPANY_URL = 'https://easylogic.gr';
    private const AUTHOR = 'Agamemnon Fakas';
    private const EMAIL = 'info@alfacommerce.gr';
    private const PRODUCT_URL = 'https://alfacommerce.gr';
    private const MANUAL_URL = 'https://manual.alfacommerce.gr';
    private const REPOSITORY_URL = 'https://github.com/Easylogic-CO-LP/Alfa-Commerce';
    private const ISSUES_URL = 'https://github.com/Easylogic-CO-LP/Alfa-Commerce/issues';
    private const LICENSE = 'GNU General Public License, version 3 or later';
    private const LICENSE_URL = 'https://www.gnu.org/licenses/gpl-3.0.html';
    private const FIRST_YEAR = 2024;
    private const MARK = 'media/com_alfa/images/admin/menu/alfa.svg';

    /**
     * The card renders its own heading, so the form label is empty.
     *
     * @return string
     * @since  2.0.0
     */
    protected function getLabel()
    {
        return '';
    }

    /**
     * Render the card.
     *
     * @return string
     * @since  2.0.0
     */
    protected function getInput()
    {
        // The rules of the Options screen this card stands on (admin.css, under com_config).
        $assets = WebApp::of(Factory::getApplication())->getDocument()->getWebAssetManager();
        $assets->getRegistry()->addExtensionRegistryFile('com_alfa');
        $assets->useStyle('com_alfa.admin');

        $manifest = $this->manifest();
        $extensions = $this->installedExtensions();
        $installed = $manifest['version'];
        $registered = $this->registeredVersion($extensions);
        $update = $this->availableUpdate($installed);
        $lastCheck = $this->lastUpdateCheck();
        $env = $this->environment();
        $requirements = $this->requirements();
        $joomla = $this->joomlaState();
        $updateUrl = Route::_('index.php?option=com_installer&view=update', false);
        $years = self::FIRST_YEAR . '-' . date('Y');

        $html = '<div class="about">';

        // Identity
        $html .= '<div class="card mb-3"><div class="card-body d-flex align-items-start gap-3">'
            . '<span class="d-inline-flex align-items-center justify-content-center bg-dark rounded-3 p-3 flex-shrink-0">'
            . '<img src="' . self::e(Uri::root(true) . '/' . self::MARK) . '" width="40" height="33" alt="">'
            . '</span>'
            . '<div>'
            . '<h3 class="h4 mb-1">' . self::e(self::PRODUCT)
            . ($installed !== '' ? ' <span class="badge bg-secondary font-monospace fw-normal align-middle">' . self::e($installed) . '</span>' : '')
            . '</h3>'
            . '<p class="text-muted mb-1">' . self::e(Text::_('COM_ALFA_ABOUT_TAGLINE')) . '</p>'
            . '<p class="mb-0">' . self::say('COM_ALFA_ABOUT_DEVELOPED_BY', self::link(self::COMPANY_URL, self::COMPANY))
            . ', ' . self::link('mailto:' . self::EMAIL, self::EMAIL, false)
            . '</p>'
            . '</div>'
            . '</div></div>';

        $html .= '<div class="d-flex flex-column gap-3">';

        // Release: open, it carries the update status.
        $facts = self::fact(Text::_('COM_ALFA_ABOUT_INSTALLED_VERSION'), $installed !== '' ? self::e($installed) : self::e(Text::_('COM_ALFA_ABOUT_UNKNOWN')));

        if ($registered !== '' && $registered !== $installed) {
            $facts .= self::fact(
                Text::_('COM_ALFA_ABOUT_REGISTERED_VERSION'),
                self::e($registered) . ' <span class="text-muted">' . self::e(Text::_('COM_ALFA_ABOUT_REGISTERED_VERSION_NOTE')) . '</span>',
            );
        }

        if ($update !== '') {
            $status = '<span class="badge bg-warning text-dark">' . self::e(Text::sprintf('COM_ALFA_ABOUT_UPDATE_AVAILABLE', $update)) . '</span> '
                . self::link($updateUrl, Text::_('COM_ALFA_ABOUT_UPDATE_INSTALL'), false);
        } else {
            $checked = $lastCheck !== ''
                ? Text::sprintf('COM_ALFA_ABOUT_UPDATE_LAST_CHECKED', $lastCheck)
                : Text::_('COM_ALFA_ABOUT_UPDATE_NOT_CHECKED');
            $status = '<div>' . self::e(Text::_('COM_ALFA_ABOUT_UPDATE_NONE'))
                . ' <span class="text-muted">(' . self::e($checked) . ')</span></div>'
                . self::link($updateUrl, Text::_('COM_ALFA_ABOUT_UPDATE_CHECK'), false);
        }

        $facts .= self::fact(Text::_('COM_ALFA_ABOUT_UPDATE'), $status);

        if ($manifest['server'] !== '') {
            $facts .= self::fact(Text::_('COM_ALFA_ABOUT_UPDATE_SERVER'), '<code>' . self::e($manifest['server']) . '</code>');
        }

        $facts .= self::fact(Text::_('COM_ALFA_ABOUT_LICENCE'), self::link(self::LICENSE_URL, self::LICENSE));
        $facts .= self::fact(
            Text::_('COM_ALFA_ABOUT_COPYRIGHT'),
            self::e(Text::sprintf('COM_ALFA_ABOUT_COPYRIGHT_TEXT', $years, self::COMPANY . ' / ' . self::AUTHOR)),
        );
        $html .= self::section(self::e(Text::_('COM_ALFA_ABOUT_RELEASE')), '<dl class="row mb-0">' . $facts . '</dl>', true);

        // Environment
        $html .= self::section(self::e(Text::_('COM_ALFA_ABOUT_ENVIRONMENT')), '<dl class="row mb-0">' . self::facts($env) . '</dl>');

        // Requirements
        $rows = '';

        foreach ($requirements as $req) {
            if ($req['loaded']) {
                $status = '<span class="badge bg-success">' . self::e(Text::_('COM_ALFA_ABOUT_LOADED')) . '</span>';
            } elseif ($req['required']) {
                $status = '<span class="badge bg-danger">' . self::e(Text::_('COM_ALFA_ABOUT_MISSING_REQUIRED')) . '</span>';
            } else {
                $status = '<span class="badge bg-warning text-dark">' . self::e(Text::_('COM_ALFA_ABOUT_MISSING_OPTIONAL')) . '</span>';
            }

            $rows .= '<tr><td><code>' . self::e($req['name']) . '</code></td><td>' . self::e($req['used']) . '</td><td>' . $status . '</td></tr>';
        }

        $html .= self::section(
            self::e(Text::_('COM_ALFA_ABOUT_PHP_REQUIREMENTS')),
            '<div class="table-responsive"><table class="table table-sm mb-0">'
                . '<thead><tr>'
                . '<th scope="col">' . self::e(Text::_('COM_ALFA_EXTENSIONS_COL_EXTENSION')) . '</th>'
                . '<th scope="col">' . self::e(Text::_('COM_ALFA_ABOUT_USED_FOR')) . '</th>'
                . '<th scope="col">' . self::e(Text::_('COM_ALFA_ABOUT_STATUS')) . '</th>'
                . '</tr></thead>'
                . '<tbody>' . $rows . '</tbody></table></div>',
        );

        // Joomla configuration
        $html .= self::section('Joomla', '<dl class="row mb-0">' . self::facts($joomla) . '</dl>');

        // Installed Alfa extensions
        $rows = '';

        foreach ($extensions as $row) {
            $rows .= '<tr>'
                . '<td><code>' . self::e($row->id) . '</code></td>'
                . '<td>' . self::e($row->kind) . '</td>'
                . '<td>' . ($row->version !== '' ? self::e($row->version) : '-') . '</td>'
                . '<td>' . ($row->enabled
                    ? '<span class="badge bg-success">' . self::e(Text::_('COM_ALFA_EXTENSIONS_STATE_ENABLED')) . '</span>'
                    : '<span class="badge bg-secondary">' . self::e(Text::_('COM_ALFA_EXTENSIONS_STATE_DISABLED')) . '</span>') . '</td>'
                . '</tr>';
        }

        if ($extensions === []) {
            $rows = '<tr><td colspan="4">' . self::e(Text::_('COM_ALFA_ABOUT_NO_EXTENSIONS')) . '</td></tr>';
        }

        $html .= self::section(
            self::e(Text::_('COM_ALFA_ABOUT_INSTALLED_EXTENSIONS')) . ' <span class="badge bg-secondary fw-normal ms-1">' . \count($extensions) . '</span>',
            '<div class="table-responsive"><table class="table table-sm table-hover mb-0">'
                . '<thead><tr>'
                . '<th scope="col">' . self::e(Text::_('COM_ALFA_EXTENSIONS_COL_EXTENSION')) . '</th>'
                . '<th scope="col">' . self::e(Text::_('COM_ALFA_EXTENSIONS_COL_TYPE')) . '</th>'
                . '<th scope="col">' . self::e(Text::_('COM_ALFA_EXTENSIONS_COL_VERSION')) . '</th>'
                . '<th scope="col">' . self::e(Text::_('COM_ALFA_EXTENSIONS_COL_STATE')) . '</th>'
                . '</tr></thead>'
                . '<tbody>' . $rows . '</tbody></table></div>',
        );

        // Links
        $html .= '<div class="d-flex flex-wrap gap-2">'
            . self::button(self::PRODUCT_URL, Text::_('COM_ALFA_ABOUT_LINK_PRODUCT_SITE'))
            . self::button(self::MANUAL_URL, Text::_('COM_ALFA_ABOUT_LINK_MANUAL'))
            . self::button(self::REPOSITORY_URL, Text::_('COM_ALFA_ABOUT_LINK_SOURCE'))
            . self::button(self::ISSUES_URL, Text::_('COM_ALFA_ABOUT_LINK_ISSUES'))
            . '</div>';

        // Plain-text report for support requests, in English.
        $html .= '<details class="mb-0">'
            . '<summary class="text-muted">' . self::e(Text::_('COM_ALFA_ABOUT_SUPPORT_REPORT')) . '</summary>'
            . '<pre class="bg-body-tertiary border rounded p-3 mb-0 small user-select-all">'
            . self::e($this->report($installed, $registered, $update, $lastCheck, $env, $requirements, $joomla, $extensions))
            . '</pre></details>';

        $html .= '</div></div>';

        return $html;
    }

    /**
     * Facts read from the installed manifest: the release on disk, through the
     * one reader of the installed version ({@see AlfaVersion}), and the update
     * server it announces.
     *
     * @return array{version: string, server: string} Empty strings when the manifest cannot be read
     * @since  2.0.0
     */
    private function manifest(): array
    {
        $xml = @simplexml_load_file(JPATH_ROOT . '/' . AlfaVersion::MANIFEST);

        return [
            'version' => AlfaVersion::installed()?->toString() ?? '',
            'server' => $xml && isset($xml->updateservers->server) ? trim((string) $xml->updateservers->server) : '',
        ];
    }

    /**
     * Every installed Alfa extension, as {@see ClearDataExtensions::installed()} lists them for Tools >
     * Extensions too (one listing): the component, the packages, the plugins of the `alfa*` groups or
     * an `Alfa\` namespace, the modules, with the version each registered on install. The kind is
     * worded as Tools > Extensions words it.
     *
     * @return object[] Rows with extension_id, id, kind, type, version, enabled; component first
     * @since  2.0.0
     */
    private function installedExtensions(): array
    {
        return array_map(static fn (array $row): object => (object) [
            'extension_id' => $row['extension_id'],
            'type' => $row['type'],
            'element' => $row['element'],
            'folder' => $row['folder'],
            'client_id' => $row['client_id'],
            'version' => $row['version'],
            'enabled' => $row['enabled'],
            'id' => $row['type'] === 'plugin' ? $row['folder'] . '/' . $row['element'] : $row['element'],
            'kind' => match ($row['type']) {
                'component' => Text::_('COM_ALFA_EXTENSIONS_TYPE_COMPONENT'),
                'package' => Text::_('COM_ALFA_EXTENSIONS_TYPE_PACKAGE'),
                'plugin' => Text::sprintf('COM_ALFA_EXTENSIONS_TYPE_PLUGIN', $row['folder']),
                'module' => Text::_((int) $row['client_id'] === 1 ? 'COM_ALFA_EXTENSIONS_TYPE_MODULE_ADMIN' : 'COM_ALFA_EXTENSIONS_TYPE_MODULE_SITE'),
                default => ucfirst($row['type']),
            },
        ], ClearDataExtensions::installed());
    }

    /**
     * The version the extension registry holds for the component: what the
     * update system compares against. Differs from the manifest on disk only
     * when files were copied over without the installer.
     *
     * @param object[] $extensions The rows from {@see installedExtensions()}
     *
     * @return string '' when the component is not registered
     * @since  2.0.0
     */
    private function registeredVersion(array $extensions): string
    {
        foreach ($extensions as $row) {
            if ($row->type === 'component') {
                return $row->version;
            }
        }

        return '';
    }

    /**
     * The newest com_alfa release the update system has fetched, when it is
     * newer than the installed one.
     *
     * @param string $installed The installed version
     *
     * @return string '' when nothing newer is recorded
     * @since  2.0.0
     */
    private function availableUpdate(string $installed): string
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName('version'))
            ->from($db->quoteName('#__updates'))
            ->where($db->quoteName('type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('element') . ' = ' . $db->quote('com_alfa'));

        $newest = '';

        foreach ($db->setQuery($query)->loadColumn() ?: [] as $version) {
            // A row without a version names no release.
            if (trim((string) $version) === '') {
                continue;
            }

            if ($newest === '' || AlfaVersion::of(version: (string) $version)->isNewerThan(other: $newest)) {
                $newest = (string) $version;
            }
        }

        if ($newest === '' || ($installed !== '' && !AlfaVersion::of(version: $newest)->isNewerThan(other: $installed))) {
            return '';
        }

        return $newest;
    }

    /**
     * When Joomla last asked the component's update server, in the shop's
     * timezone.
     *
     * @return string 'Y-m-d H:i', '' when the server was never queried
     * @since  2.0.0
     */
    private function lastUpdateCheck(): string
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select('MAX(' . $db->quoteName('s.last_check_timestamp') . ')')
            ->from($db->quoteName('#__update_sites', 's'))
            ->join('INNER', $db->quoteName('#__update_sites_extensions', 'se'), $db->quoteName('se.update_site_id') . ' = ' . $db->quoteName('s.update_site_id'))
            ->join('INNER', $db->quoteName('#__extensions', 'e'), $db->quoteName('e.extension_id') . ' = ' . $db->quoteName('se.extension_id'))
            ->where($db->quoteName('e.type') . ' = ' . $db->quote('component'))
            ->where($db->quoteName('e.element') . ' = ' . $db->quote('com_alfa'));

        $stamp = (int) $db->setQuery($query)->loadResult();

        if ($stamp <= 0) {
            return '';
        }

        return Factory::getDate('@' . $stamp)->setTimezone(AlfaHelper::shopTimezone())->format('Y-m-d H:i');
    }

    /**
     * The runtime the shop is on: the first thing a support request needs.
     *
     * @return array<int, array{label: string, value: string, report: string, link: string}> In display order
     * @since  2.0.0
     */
    private function environment(): array
    {
        $app = Factory::getApplication();
        $db = Factory::getContainer()->get(DatabaseInterface::class);

        $engine = (string) $db->getServerType();
        $engine = match (true) {
            method_exists($db, 'isMariaDb') && $db->isMariaDb() => 'MariaDB',
            $engine === 'mysql' => 'MySQL',
            $engine === 'postgresql' => 'PostgreSQL',
            default => ucfirst($engine),
        };

        $joomla = (new Version())->getShortVersion();
        $php = PHP_VERSION . ' (' . PHP_SAPI . ')';
        $database = $engine . ' ' . $db->getVersion();
        $server = (string) $app->getInput()->server->getString('SERVER_SOFTWARE', '');
        $memory = (string) ini_get('memory_limit');
        $upload = (string) ini_get('upload_max_filesize');
        $post = (string) ini_get('post_max_size');
        $execution = (int) ini_get('max_execution_time');
        $timezone = AlfaHelper::shopTimezone()->getName();
        $site = Uri::root();

        return [
            self::row('Joomla', $joomla, 'Joomla: ' . $joomla),
            self::row('PHP', $php, 'PHP: ' . $php),
            self::row(Text::_('COM_ALFA_ABOUT_DATABASE'), $database, 'Database: ' . $database),
            self::row(
                Text::_('COM_ALFA_ABOUT_WEB_SERVER'),
                $server !== '' ? $server : Text::_('COM_ALFA_ABOUT_UNKNOWN'),
                'Web server: ' . ($server !== '' ? $server : 'unknown'),
            ),
            self::row(Text::_('COM_ALFA_ABOUT_MEMORY_LIMIT'), $memory, 'Memory limit: ' . $memory),
            self::row(
                Text::_('COM_ALFA_ABOUT_UPLOAD_LIMIT'),
                Text::sprintf('COM_ALFA_ABOUT_UPLOAD_LIMIT_VALUE', $upload, $post),
                'Upload limit: ' . $upload . ' (post ' . $post . ')',
            ),
            self::row(
                Text::_('COM_ALFA_ABOUT_EXECUTION_TIME'),
                $execution > 0 ? $execution . ' s' : Text::_('COM_ALFA_ABOUT_UNLIMITED'),
                'Execution time: ' . ($execution > 0 ? $execution . ' s' : 'unlimited'),
            ),
            self::row(Text::_('COM_ALFA_ABOUT_TIMEZONE'), $timezone, 'Timezone: ' . $timezone),
            self::row(Text::_('COM_ALFA_ABOUT_SITE'), $site, 'Site: ' . $site, $site),
        ];
    }

    /**
     * The PHP extensions Alfa relies on, what each is used for, and whether
     * the shop can run without it.
     *
     * @return array<int, array{name: string, used: string, required: bool, loaded: bool}>
     * @since  2.0.0
     */
    private function requirements(): array
    {
        $needs = [
            ['bcmath',   'COM_ALFA_ABOUT_PHP_BCMATH',   true],
            ['intl',     'COM_ALFA_ABOUT_PHP_INTL',     true],
            ['mbstring', 'COM_ALFA_ABOUT_PHP_MBSTRING', true],
            ['gd',       'COM_ALFA_ABOUT_PHP_GD',       true],
            ['openssl',  'COM_ALFA_ABOUT_PHP_OPENSSL',  true],
            ['curl',     'COM_ALFA_ABOUT_PHP_CURL',     false],
            ['zip',      'COM_ALFA_ABOUT_PHP_ZIP',      false],
            ['fileinfo', 'COM_ALFA_ABOUT_PHP_FILEINFO', false],
        ];

        return array_map(
            static fn (array $need) => [
                'name' => $need[0],
                'used' => Text::_($need[1]),
                'required' => $need[2],
                'loaded' => \extension_loaded($need[0]),
            ],
            $needs,
        );
    }

    /**
     * The Joomla settings that decide how a support ticket is read: debugging,
     * caching, routing, templates, languages and the table prefix.
     *
     * @return array<int, array{label: string, value: string, report: string, link: string}> In display order
     * @since  2.0.0
     */
    private function joomlaState(): array
    {
        $app = Factory::getApplication();
        $debug = (bool) (int) $app->get('debug', 0);
        $reporting = (string) $app->get('error_reporting', 'default');
        $caching = (int) $app->get('caching', 0);
        $handler = (string) $app->get('cache_handler', 'file');
        $sef = (bool) (int) $app->get('sef', 1);
        $rewrite = (bool) (int) $app->get('sef_rewrite', 0);
        $multilingual = Multilanguage::isEnabled();
        $prefix = (string) $app->get('dbprefix', '');
        $siteTemplate = $this->homeTemplate(0);
        $adminTemplate = $this->homeTemplate(1);

        // The default is the one every untranslated text falls back to. When the configured
        // site language is not a published content language, another one is used, and the
        // line says so.
        $configured = (string) ComponentHelper::getParams('com_languages')->get('site', 'en-GB');
        $default = MultilingualHelper::getDefaultLanguageCode();
        $codes = [];
        $shownCodes = [];

        foreach (LanguageHelper::getContentLanguages([1]) as $language) {
            $isDefault = $language->lang_code === $default;
            $codes[] = $language->lang_code . ($isDefault ? ' (default)' : '');
            $shownCodes[] = $isDefault ? Text::sprintf('COM_ALFA_ABOUT_LANGUAGE_DEFAULT', $language->lang_code) : $language->lang_code;
        }

        $languages = ($codes !== [] ? implode(', ', $codes) : $default)
            . ($configured !== $default ? ', site language ' . $configured . ' is not a published content language' : '')
            . ($multilingual ? ', multilingual on' : ', multilingual off');
        $shownLanguages = implode(', ', array_filter([
            $shownCodes !== [] ? implode(', ', $shownCodes) : $default,
            $configured !== $default ? Text::sprintf('COM_ALFA_ABOUT_LANGUAGE_NOT_CONTENT', $configured) : '',
            Text::_($multilingual ? 'COM_ALFA_ABOUT_MULTILINGUAL_ON' : 'COM_ALFA_ABOUT_MULTILINGUAL_OFF'),
        ]));

        $cache = $caching === 0 ? 'Off' : ($caching === 1 ? 'Conservative' : 'Progressive') . ' (' . $handler . ')';
        $shownCache = match ($caching) {
            0 => Text::_('JOFF'),
            1 => Text::sprintf('COM_ALFA_ABOUT_CACHE_CONSERVATIVE', $handler),
            default => Text::sprintf('COM_ALFA_ABOUT_CACHE_PROGRESSIVE', $handler),
        };

        // Joomla's own error reporting levels are worded; a value Joomla does not offer is shown as stored.
        $shownReporting = match ($reporting) {
            'default' => Text::_('COM_ALFA_ABOUT_ERROR_REPORTING_DEFAULT'),
            'none' => Text::_('COM_ALFA_ABOUT_ERROR_REPORTING_NONE'),
            'simple' => Text::_('COM_ALFA_ABOUT_ERROR_REPORTING_SIMPLE'),
            'maximum' => Text::_('COM_ALFA_ABOUT_ERROR_REPORTING_MAXIMUM'),
            'development' => Text::_('COM_ALFA_ABOUT_ERROR_REPORTING_DEVELOPMENT'),
            default => $reporting,
        };

        return [
            self::row(Text::_('COM_ALFA_ABOUT_DEBUG'), Text::_($debug ? 'JON' : 'JOFF'), 'Debug: ' . ($debug ? 'On' : 'Off')),
            self::row(Text::_('COM_ALFA_ABOUT_ERROR_REPORTING'), $shownReporting, 'Error reporting: ' . $reporting),
            self::row(Text::_('COM_ALFA_ABOUT_SYSTEM_CACHE'), $shownCache, 'System cache: ' . $cache),
            self::row(
                Text::_('COM_ALFA_ABOUT_SEF_URLS'),
                Text::_($sef ? 'JON' : 'JOFF') . ', ' . Text::_($rewrite ? 'COM_ALFA_ABOUT_URL_REWRITING_ON' : 'COM_ALFA_ABOUT_URL_REWRITING_OFF'),
                'SEF URLs: ' . ($sef ? 'On' : 'Off') . ($rewrite ? ', URL rewriting on' : ', URL rewriting off'),
            ),
            self::row(
                Text::_('COM_ALFA_ABOUT_SITE_TEMPLATE'),
                $siteTemplate !== '' ? $siteTemplate : Text::_('COM_ALFA_ABOUT_UNKNOWN'),
                'Site template: ' . ($siteTemplate !== '' ? $siteTemplate : 'unknown'),
            ),
            self::row(
                Text::_('COM_ALFA_ABOUT_ADMIN_TEMPLATE'),
                $adminTemplate !== '' ? $adminTemplate : Text::_('COM_ALFA_ABOUT_UNKNOWN'),
                'Admin template: ' . ($adminTemplate !== '' ? $adminTemplate : 'unknown'),
            ),
            self::row(Text::_('COM_ALFA_ABOUT_LANGUAGES'), $shownLanguages, 'Languages: ' . $languages),
            self::row(Text::_('COM_ALFA_ABOUT_DATABASE_PREFIX'), $prefix, 'Database prefix: ' . $prefix),
        ];
    }

    /**
     * The default template style of one client, as "template (style title)".
     *
     * @param int $clientId 0 for the site, 1 for the administrator
     *
     * @return string '' when no default style is set
     * @since  2.0.0
     */
    private function homeTemplate(int $clientId): string
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $query = $db->getQuery(true)
            ->select($db->quoteName(['template', 'title']))
            ->from($db->quoteName('#__template_styles'))
            ->where($db->quoteName('client_id') . ' = ' . $clientId)
            ->where($db->quoteName('home') . ' = ' . $db->quote('1'));

        $style = $db->setQuery($query, 0, 1)->loadObject();

        return $style ? $style->template . ' (' . $style->title . ')' : '';
    }

    /**
     * The same facts as plain text, ready to paste into a support request. English whatever the administrator's
     * language: support reads it.
     *
     * @param string $installed Installed version
     * @param string $registered Version in the extension registry
     * @param string $update Newer release recorded, '' for none
     * @param string $lastCheck When the update server was last queried, '' for never
     * @param array<int, array{report: string}> $env Environment facts
     * @param array<int, array> $requirements PHP extension checks
     * @param array<int, array{report: string}> $joomla Joomla configuration facts
     * @param object[] $extensions Installed Alfa extensions
     *
     * @since  2.0.0
     */
    private function report(
        string $installed,
        string $registered,
        string $update,
        string $lastCheck,
        array $env,
        array $requirements,
        array $joomla,
        array $extensions,
    ): string {
        $lines = [self::PRODUCT . ' ' . ($installed !== '' ? $installed : 'unknown')];

        if ($registered !== '' && $registered !== $installed) {
            $lines[] = 'Registered version: ' . $registered;
        }

        $lines[] = $update !== '' ? 'Update available: ' . $update : 'Update: none recorded';
        $lines[] = 'Last update check: ' . ($lastCheck !== '' ? $lastCheck : 'never');

        foreach ($env as $fact) {
            $lines[] = $fact['report'];
        }

        $missing = [];

        foreach ($requirements as $req) {
            if (!$req['loaded']) {
                $missing[] = $req['name'] . ($req['required'] ? ' (required)' : ' (optional)');
            }
        }

        $lines[] = 'Missing PHP extensions: ' . ($missing !== [] ? implode(', ', $missing) : 'none');

        foreach ($joomla as $fact) {
            $lines[] = $fact['report'];
        }

        $lines[] = 'Extensions (' . \count($extensions) . '):';

        foreach ($extensions as $row) {
            $lines[] = '  ' . $row->id . '  ' . ($row->version !== '' ? $row->version : '-') . '  ' . ($row->enabled ? 'enabled' : 'disabled');
        }

        return implode("\n", $lines);
    }

    /**
     * One fact of a panel and of the support report.
     *
     * @param string $label The label on the screen, in the administrator's language
     * @param string $value The value on the screen, in the administrator's language
     * @param string $report The same fact as one English line of the support report
     * @param string $link An address the value opens, '' for none
     *
     * @return array{label: string, value: string, report: string, link: string}
     * @since  3.0.0
     */
    private static function row(string $label, string $value, string $report, string $link = ''): array
    {
        return ['label' => $label, 'value' => $value, 'report' => $report, 'link' => $link];
    }

    /**
     * The facts of a panel as term/value pairs.
     *
     * @param array<int, array{label: string, value: string, link: string}> $facts The rows from {@see row()}
     *
     * @since  3.0.0
     */
    private static function facts(array $facts): string
    {
        $html = '';

        foreach ($facts as $fact) {
            $html .= self::fact($fact['label'], $fact['link'] !== '' ? self::link($fact['link'], $fact['value']) : self::e($fact['value']));
        }

        return $html;
    }

    /**
     * One section of the tab, as a native details element: the summary is its heading, the body opens under it.
     *
     * @param string $title The heading, already HTML
     * @param string $body The content, already HTML
     * @param bool $open Whether it shows open on load
     *
     * @since  3.0.0
     */
    private static function section(string $title, string $body, bool $open = false): string
    {
        return '<details class="mb-0"' . ($open ? ' open' : '') . '>'
            . '<summary class="fw-semibold">' . $title . '</summary>'
            . $body
            . '</details>';
    }

    /**
     * One term/value pair of a facts list.
     *
     * @param string $term The label, escaped here
     * @param string $html The value, already HTML
     *
     * @since  2.0.0
     */
    private static function fact(string $term, string $html): string
    {
        return '<dt class="col-sm-4 col-lg-3 fw-normal text-muted">' . self::e($term) . '</dt><dd class="col-sm-8 col-lg-9 text-break">' . $html . '</dd>';
    }

    /**
     * A language string with HTML placed into its placeholders: the string is escaped, the pieces are not.
     *
     * @param string $key The language key
     * @param string ...$html The pieces, already HTML, in placeholder order
     *
     * @since  3.0.0
     */
    private static function say(string $key, string ...$html): string
    {
        return vsprintf(self::e(Text::_($key)), $html);
    }

    /**
     * An anchor; external ones open in a new tab.
     *
     * @param string $url The href
     * @param string $text The visible text, escaped here
     * @param bool $external Whether the target leaves the site
     *
     * @since  2.0.0
     */
    private static function link(string $url, string $text, bool $external = true): string
    {
        return '<a href="' . self::e($url) . '"' . ($external ? ' target="_blank" rel="noopener noreferrer"' : '') . '>'
            . self::e($text) . '</a>';
    }

    /**
     * An anchor styled as a small outline button.
     *
     * @param string $url The href
     * @param string $text The visible text, escaped here
     * @param bool $external Whether the target leaves the site
     *
     * @since  2.0.0
     */
    private static function button(string $url, string $text, bool $external = true): string
    {
        return '<a class="btn btn-outline-secondary btn-sm" href="' . self::e($url) . '"'
            . ($external ? ' target="_blank" rel="noopener noreferrer"' : '') . '>' . self::e($text) . '</a>';
    }

    /**
     * HTML-escape a value for output.
     *
     * @param string $text The raw text
     *
     * @since  2.0.0
     */
    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    }
}
