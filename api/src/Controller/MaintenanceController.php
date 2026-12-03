<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\IntegrityHelper;
use Alfa\Component\Alfa\Administrator\Helper\PackageHelper;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Helper\RequestValueRefused;
use Alfa\Component\Alfa\Administrator\Helper\WebApp;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiAddress;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiAddressListing;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRefusal;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiRouteRegistrar;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Alfa\Component\Alfa\Administrator\Service\Download\StoreProtection;
use Alfa\Component\Alfa\Administrator\Service\RefusedException;
use Alfa\Component\Alfa\Administrator\Service\Task\RunnerCronKey;
use Alfa\Component\Alfa\Administrator\Service\Task\TaskAccess;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\CMS\MVC\Controller\Exception\Save;
use RuntimeException;
use Throwable;

/**
 * The Tools page's own buttons over the REST API, each by the code its button runs and with its permission (Use
 * Maintenance Tools): the Background tab's new web-cron address, the Security tab's Recheck and its API routes page,
 * the download store's Check again and Export package. The tools of the tool registry are v1/alfa/tools.
 *
 * @since  2.3.0
 */
class MaintenanceController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the answers; each task names its own.
     *
     * @var string
     * @since  2.3.0
     */
    protected $contentType = 'maintenance';

    /**
     * The view the answers use.
     *
     * @var string
     * @since  2.3.0
     */
    protected $default_view = 'maintenance';

    /**
     * What each task asks: Use Maintenance Tools, as the Tools page and its buttons.
     *
     * @param string $task The task.
     *
     * @since  2.3.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return match ($task) {
            'cronKey', 'recheckIntegrity', 'checkDownloadStore', 'exportPackage', 'apiRoutes' => ApiTaskAccess::asks(TaskAccess::TOOLS_PERMISSION),
            default => null,
        };
    }

    /**
     * POST v1/alfa/runner/cron-key: the Background tab's Generate a new web-cron address (RunnerCronKey::replace()). A
     * new secret key replaces the old one, so the address a web-cron service may be calling stops working at once.
     * Answers the whole new address (address), the one time it is seen, and whether an address was replaced
     * (replaced); meta.message the tab's sentence. The key is never written to a log.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function cronKey()
    {
        $replaced = RunnerCronKey::kept();
        $key = RunnerCronKey::replace(userId: (int) $this->app->getIdentity()->id);
        $this->contentType = 'cronkey';
        $this->app->getDocument()->addMeta('message', Text::_('COM_ALFA_TASKS_CRON_ONCE'));

        return $this->answer(data: ['id' => 1, 'address' => RunnerCronKey::addressPrefix() . $key, 'replaced' => $replaced]);
    }

    /**
     * POST v1/alfa/integrity/recheck: the Security tab's Recheck (IntegrityHelper::recheck()): this install checked
     * now against the official release's signed checksums. Answers the verdict as the tab shows it: status (official,
     * modified, ahead, unreachable or bad_signature), the tab's sentence, the installed and the official version,
     * whether the list was the latest one rather than this version's (fell_back), the files modified, missing and
     * added (injected), the reason of a failed list and checked_at (UTC). The Security notification follows it.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function recheckIntegrity()
    {
        $verdict = IntegrityHelper::recheck();
        $this->contentType = 'integrity';
        $this->app->getDocument()->addMeta('message', Text::_('COM_ALFA_TOOLS_INTEGRITY_RECHECKED'));

        return $this->answer(data: [
            'id' => 1,
            'status' => (string) ($verdict['status'] ?? 'unreachable'),
            'sentence' => IntegrityHelper::verdictSentence(verdict: $verdict, html: false),
            'site_version' => $verdict['siteVersion'] ?? null,
            'official_version' => $verdict['officialVersion'] ?? null,
            'fell_back' => (bool) ($verdict['fellBack'] ?? false),
            'modified' => array_values((array) ($verdict['modified'] ?? [])),
            'missing' => array_values((array) ($verdict['missing'] ?? [])),
            'injected' => array_values((array) ($verdict['injected'] ?? [])),
            'reason' => $verdict['reason'] ?? null,
            'checked_at' => isset($verdict['checkedAt']) ? gmdate('Y-m-d H:i:s', (int) $verdict['checkedAt']) : null,
        ]);
    }

    /**
     * POST v1/alfa/downloads/protection/check: the download store's Check again (StoreProtection::check()): the web
     * server asked now for a test file in the store. Answers the result: state (verified, exposed, unverified, or
     * outside the public web root), the store's folder (root), the address asked (url), checked_at (UTC), detail, and
     * for a store that is exposed or unverified the warning's sentence and the nginx rule that refuses the folder; null
     * otherwise. meta.message the page's sentence. A check that failed is 500 with the page's sentence, its reason in
     * the downloads log.
     *
     * @return static
     *
     * @throws Save When the check failed (500).
     *
     * @since  2.3.0
     */
    public function checkDownloadStore()
    {
        $protection = new StoreProtection();

        try {
            $result = $protection->check();
        } catch (Throwable $e) {
            // The reason's own words go to the log, never to the answer.
            Log::add(entry: 'Download store protection: Check again failed: ' . ErrorText::of($e), priority: Log::ERROR, category: 'com_alfa.downloads');

            throw new Save(self::plain(Text::_('COM_ALFA_DOWNLOADS_PROTECTION_FAILED')), 500, $e);
        }

        $warning = $protection->sentence(result: $result, html: false);
        $this->contentType = 'downloadprotection';
        $this->app->getDocument()->addMeta('message', Text::_('COM_ALFA_DOWNLOADS_PROTECTION_CHECKED'));

        return $this->answer(data: [
            'id' => 1,
            'state' => (string) $result->state,
            'root' => (string) $result->root,
            'url' => (string) $result->url,
            'checked_at' => (string) $result->checked_at,
            'detail' => (string) $result->detail,
            'warning' => $warning,
            'rule' => $warning === null ? null : $protection->locationRule(root: (string) $result->root),
        ]);
    }

    /**
     * GET v1/alfa/package[?changed=1]: the Tools page's Export package (PackageHelper::exportArchive()), the package
     * archive of this install in the repository's layout (application/zip, as an attachment). changed=1 carries the
     * files the integrity scan finds changed against the official release only. Refused 409 with the page's sentence:
     * nothing changed (unchanged), a list that cannot be trusted (unverified), no changed file inside the package
     * (not_in_package). An export that failed is 500 with the page's sentence, its reason in the tools log.
     *
     * @throws Save When the export failed (500).
     *
     * @since  2.3.0
     */
    public function exportPackage(): void
    {
        try {
            $package = PackageHelper::exportArchive(installRoot: JPATH_ROOT, changedOnly: (int) RequestScalar::read($this->input, 'changed', 0, 'int') === 1);
        } catch (RefusedException $e) {
            $this->refuse(refusals: [$e->refusal]);

            return;
        } catch (RuntimeException $e) {
            throw new Save($e->getMessage(), 500, $e);
        }

        PackageHelper::send(app: WebApp::of($this->app), path: $package['zip'], filename: $package['filename']);
    }

    /**
     * GET v1/alfa/api-routes: the Security tab's API routes page (ApiAddressListing::report()): every endpoint of
     * Alfa Commerce and of its extensions and who may call it. filter[source] (core, or plugin. and an extension's
     * element), filter[permission] (a permission an endpoint asks, e.g. alfa.orders.view) and filter[search] (words of
     * the address) keep some endpoints, as the page's filters. Answers the summary's counts of every endpoint
     * (addresses, those extensions add, the accounts with an enabled token that hold the permission of one, the Super
     * Users among them); whether the token's sign-in and the webservices plugin are enabled and the groups the token's
     * sign-in takes; each source with its endpoints, the declarations refused and why it cannot answer now; the
     * endpoints kept, each with its methods, address, the permissions it asks (with their titles), whether the record
     * decides, the groups that hold it and their accounts with a token; and who holds each permission the endpoints
     * kept ask. A reading that fails is 500, its reason in the API log.
     *
     * @return static
     *
     * @throws Save When the endpoints could not be read (500), or a filter is a list (400).
     *
     * @since  2.3.0
     */
    public function apiRoutes()
    {
        $filters = $this->input->get('filter', [], 'array');
        $chosen = [];

        foreach (['source' => 'CMD', 'permission' => 'CMD', 'search' => 'STRING'] as $name => $type) {
            try {
                $chosen[$name] = trim((string) (RequestScalar::member($filters, $name, $type, 'filter') ?? ''));
            } catch (RequestValueRefused) {
                throw new Save('filter[' . $name . '] takes one value.', 400);
            }
        }

        try {
            $report = ApiAddressListing::report(listing: ApiAddressListing::read(), source: $chosen['source'], permission: $chosen['permission'], search: $chosen['search']);
        } catch (Throwable $e) {
            Log::add('API routes: the REST API addresses could not be read: ' . $e::class . ': ' . ErrorText::of($e), Log::ERROR, ApiRouteRegistrar::LOG);

            throw new Save(Text::_('COM_ALFA_TOOLS_API_ROUTES_UNREADABLE'), 500, $e);
        }

        $titled = static fn (array $permissions): array => array_map(
            static fn (string $name): array => ['name' => $name, 'title' => ($report['titles'][$name] ?? '') !== '' ? $report['titles'][$name] : null],
            array_values($permissions),
        );
        $account = static fn (array $row): array => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'username' => (string) $row['username'], 'super_user' => (bool) $row['superUser']];
        $group = static fn (array $row): array => [
            'id' => (int) $row['id'], 'title' => (string) $row['title'], 'super_users' => (bool) $row['superUsers'],
            'api_login' => (bool) $row['apiLogin'], 'token_group' => (bool) $row['tokenGroup'],
            'accounts' => array_map($account, array_values($row['accounts'])),
        ];
        $source = static fn (string $source, string $name, int $all, array $refused, string $unavailable): array => [
            'source' => $source,
            'name' => $name,
            'endpoints' => $all,
            'refused' => array_map(static fn (ApiRouteRefusal $refusal): array => [
                'methods' => $refusal->methods, 'pattern' => $refusal->pattern, 'rule' => $refusal->rule, 'detail' => $refusal->detail,
            ], array_values($refused)),
            'unavailable' => $unavailable !== '' ? $unavailable : null,
        ];
        $this->contentType = 'apiroutes';

        return $this->answer(data: [
            'id' => 1,
            'filtered' => $report['filtered'],
            'summary' => [
                'addresses' => $report['summary']['addresses'], 'plugins' => $report['summary']['plugins'],
                'accounts' => $report['summary']['accounts'], 'super_users' => $report['summary']['superUsers'],
            ],
            'token_sign_in' => $report['tokenPlugin'],
            'webservices' => $report['webservices'],
            'token_groups' => ['every' => $report['tokenGroups']['every'], 'titles' => array_values($report['tokenGroups']['titles'])],
            'sources' => array_merge(
                [$source(ApiAddressListing::SOURCE_CORE, Text::_('COM_ALFA_TOOLS_API_ROUTES_CORE'), $report['sections']['core']['all'], [], '')],
                array_map(static fn (array $section): array => $source($section['source'], $section['name'], $section['all'], $section['refused'], $section['unavailable']), $report['sections']['extensions']),
            ),
            'endpoints' => array_map(static fn (ApiAddress $address): array => [
                'source' => $address->source,
                'methods' => $address->methods,
                'pattern' => $address->pattern,
                'address' => $address->address,
                'permissions' => $titled($address->permissions),
                'per_record' => $address->perRecord,
                'declared' => $address->declared,
                'media_type' => $address->mediaType,
                'max_body' => $address->maxBody,
                'groups' => array_map($group, array_values($address->groups)),
                'accounts' => array_map($account, array_values($address->accounts)),
            ], $report['shown']),
            'holders' => array_map(static fn (array $holder): array => [
                'permissions' => $titled($holder['permissions']),
                'endpoints' => $holder['endpoints'],
                'groups' => array_map($group, array_values($holder['groups'])),
                'accounts' => array_map($account, array_values($holder['accounts'])),
            ], $report['holders']),
        ]);
    }

    /**
     * A sentence of the pages as plain text.
     *
     * @param string $text The sentence, with its markup.
     *
     * @since  2.3.0
     */
    private static function plain(string $text): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }
}
