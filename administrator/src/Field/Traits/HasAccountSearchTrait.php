<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Field\Traits;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Catalog\AccountSearch;
use Joomla\CMS\Language\Text;

/**
 * An account picker on a list field: Joomla's fancy select searching the accounts as typed, a page at a time
 * ({@see AccountSearch}), never listing every account of the site, which grows with the shop's customers. It offers the
 * form's own options and the accounts the record holds, named with one query; a held account deleted since stays
 * selected, marked ({@see HasHeldDeletedOptionsTrait}). It posts the ids selected, as a list field does. Drawn by
 * form.field.accounts, which a template overrides at html/layouts/com_alfa/form/field/accounts.php.
 *
 * The field says which accounts it picks (audience()) and the words of its search box (searchHint()).
 *
 * @since  2.3.0
 */
trait HasAccountSearchTrait
{
    use HasHeldDeletedOptionsTrait;

    /**
     * The accounts the picker searches: AccountSearch::ALL or AccountSearch::STAFF.
     *
     * @since  2.3.0
     */
    abstract protected function audience(): string;

    /**
     * The language key of the search box's words, with %d for the letters a search starts from.
     *
     * @since  2.3.0
     */
    abstract protected function searchHint(): string;

    /**
     * The form's own options, the accounts the record holds by name, then the held ones that no longer exist.
     *
     * @return array
     *
     * @since  2.3.0
     */
    protected function getOptions()
    {
        $options = parent::getOptions();
        $held = [];

        foreach ((array) $this->value as $value) {
            if (\is_scalar($value) && (int) $value > 0) {
                $held[(int) $value] = (int) $value;
            }
        }

        $labels = AccountSearch::labels(userIds: $held, audience: $this->audience());

        foreach ($held as $id) {
            if (isset($labels[$id])) {
                $options[] = (object) ['value' => (string) $id, 'text' => $labels[$id]];
            }
        }

        return $this->withHeldDeleted(options: $options);
    }

    /**
     * The list field's layout data, with the search's address (and the form's token), the letters it starts from and
     * the words of its search box.
     *
     * @return array
     *
     * @since  2.3.0
     */
    protected function getLayoutData()
    {
        return [
            ...parent::getLayoutData(),
            'url' => AccountSearch::url(audience: $this->audience()),
            'minTermLength' => AccountSearch::MIN_TERM,
            'searchHint' => Text::sprintf($this->searchHint(), AccountSearch::MIN_TERM),
        ];
    }

    /**
     * The renderer of com_alfa's layout, whichever component the page that draws the form is: the template's
     * html/layouts/com_alfa first, then the component's layouts.
     *
     * @param string $layoutId The layout.
     *
     * @since  2.3.0
     */
    protected function getRenderer($layoutId = 'default')
    {
        $renderer = parent::getRenderer($layoutId);
        $renderer->setComponent('com_alfa');
        $renderer->setClient('admin');

        return $renderer;
    }
}
