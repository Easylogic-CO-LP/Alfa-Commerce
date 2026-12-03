<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Model\Traits;

\defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSWebApplicationInterface;
use Joomla\CMS\Factory;

/**
 * A new search or a changed filter opens an administrator list on its first page.
 *
 * Joomla keeps the page a list was on in the user state, and the list's pagination posts that page (its hidden
 * limitstart) with every submit of the list form, so a search typed on page 3 opened on page 3 of its results. The
 * filters a request brings are compared with the ones the list held, and when they differ the list starts at 0 and
 * the page the list keeps becomes the first. Ordering and page size are not filters: changing them keeps the page as
 * Joomla keeps it.
 *
 * A list's populateState() asks {@see self::requestChangesFilters()} once its context is final and before the parent's
 * populateState() replaces the held filters with the request's, and calls {@see self::startOnFirstPage()} after it
 * when the answer was yes. Only this list's page changes: the request is left as it came.
 *
 * @since  2.3.0
 */
trait ResetsPageOnFilterChangeTrait
{
    /**
     * Whether the request brings other filters than the ones the list held.
     *
     * An empty value and an absent one are the same filter: a multiple select with nothing chosen is not posted at all,
     * and the list holds every empty field the form posted. A request with no filters (a menu link, the list a toolbar
     * task returns to) changes none, and a list that held none is on its first page already: neither is compared, so a
     * field's default posted with the first submit of a fresh list (the media list's source, for example) never moves a
     * page the merchant asked for.
     *
     * Nothing here may call $this->getState(): inside populateState() that would populate the state again.
     *
     * @since  2.3.0
     */
    protected function requestChangesFilters(): bool
    {
        $app = Factory::getApplication();

        // The filters a list held are kept in the user state of a web request; a run without one (a scheduled task's
        // order email reads the form fields list) holds none.
        if (!$app instanceof CMSWebApplicationInterface) {
            return false;
        }

        $requested = $app->getInput()->get('filter', null, 'array');
        $held = $app->getUserState($this->context . '.filter');

        if (!\is_array($requested) || $held === null) {
            return false;
        }

        return self::comparableFilter($requested) !== self::comparableFilter($held);
    }

    /**
     * The list on its first page: the start the parent's populateState() read from the request becomes 0, and so does
     * the page the list keeps in the user state, so the next request without a page opens the first one too.
     *
     * @since  2.3.0
     */
    protected function startOnFirstPage(): void
    {
        $this->setState('list.start', 0);

        $app = Factory::getApplication();

        if ($app instanceof CMSWebApplicationInterface) {
            $app->setUserState($this->context . '.limitstart', 0);
        }
    }

    /**
     * A filter value as the comparison reads it: every value a string, the empty ones left out, the values of a
     * multiple select and the keys of a group each in one order, so the same choice posted by the form and held from a
     * link reads the same.
     *
     * @param mixed $value A filter value of the request or of the list's state.
     *
     * @return string|array<int|string, mixed>
     *
     * @since  2.3.0
     */
    private static function comparableFilter(mixed $value): string|array
    {
        if (!\is_array($value) && !\is_object($value)) {
            return \is_scalar($value) ? (string) $value : '';
        }

        $value = (array) $value;
        $kept = [];

        foreach ($value as $key => $member) {
            $member = self::comparableFilter($member);

            if ($member !== '' && $member !== []) {
                $kept[$key] = $member;
            }
        }

        if (!array_is_list($value)) {
            ksort($kept, SORT_STRING);

            return $kept;
        }

        $kept = array_values($kept);

        if (array_filter($kept, 'is_array') === []) {
            sort($kept, SORT_STRING);
        }

        return $kept;
    }
}
