<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Model\ShipmentModel;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;

/**
 * The shipment methods controller.
 *
 * A shipment method is a configuration object: a name, a colour, the
 * catalogue and customer scopes it is offered in. The booked shipment rows
 * of an order are a different resource entirely, under
 * v1/alfa/orders/:id/shipments.
 *
 * @since  1.0.0
 */
class ShipmentmethodsController extends ApiController
{
    use HasApiGuards {
        displayItem as private guardedDisplayItem;
    }

    /**
     * The shipping method models this request made, for the answer's warnings.
     *
     * @var ShipmentModel[]
     * @since 2.3.0
     */
    private array $methodModels = [];

    /**
     * The content type of the item.
     *
     * @var string
     * @since  1.0.0
     */
    protected $contentType = 'shipmentmethods';

    /**
     * The default view for the display method.
     *
     * @var string
     * @since  1.0.0
     */
    protected $default_view = 'shipmentmethods';

    /**
     * Gate this resource on the 'shipments' section access.xml already declares.
     *
     *
     * @since  2.0.0
     */
    protected function aclSection(): string
    {
        return 'shipments';
    }

    /**
     * Relations the admin model clears when the key is absent from a PATCH.
     *
     * @return string[]
     *
     * @since  2.0.0
     */
    protected function preserveOnPatch(): array
    {
        return [
            'categories',
            'excluded_categories',
            'manufacturers',
            'places',
            'users',
            'usergroups',
            'taxes',
        ];
    }

    /**
     * Shipment methods list view amended to add filtering of data
     *
     * @return static A BaseController object to support chaining.
     *
     * @since  2.0.0
     */
    public function displayList()
    {
        $this->boundListPage();

        $apiFilterInfo = $this->input->get('filter', [], 'array');

        if (\array_key_exists('search', $apiFilterInfo)) {
            $this->modelState->set('filter.search', RequestScalar::member($apiFilterInfo, 'search', 'STRING', 'filter'));
        }

        if (\array_key_exists('state', $apiFilterInfo)) {
            $this->modelState->set('filter.state', RequestScalar::member($apiFilterInfo, 'state', 'INT', 'filter'));
        }

        $apiListInfo = $this->input->get('list', [], 'array');

        if (\array_key_exists('ordering', $apiListInfo)) {
            $this->modelState->set('list.ordering', RequestScalar::member($apiListInfo, 'ordering', 'STRING', 'list'));
        }

        if (\array_key_exists('direction', $apiListInfo)) {
            $this->modelState->set('list.direction', RequestScalar::member($apiListInfo, 'direction', 'STRING', 'list'));
        }

        return parent::displayList();
    }

    /**
     * The model, told whether the request confirms a delete that products' shipping lists still name beside other
     * methods: force=1 on the DELETE, as a forced order transition is asked. Without it such a delete answers 409
     * with the count; a delete that would leave a product limited to nothing answers 409 whatever is sent. So is a
     * change of the list's Change status (POST v1/alfa/shipmentmethods/state) that would leave products with no
     * published method on their lists: confirmed by force=1, as the list's confirmation button sends it again. Each
     * model is kept for the answer's warnings ({@see self::stateWarnings()}).
     *
     * @param string $name The model name.
     * @param string $prefix The class prefix.
     * @param array $config The configuration.
     *
     * @return \Joomla\CMS\MVC\Model\BaseDatabaseModel|bool
     *
     * @since  2.3.0
     */
    public function getModel($name = '', $prefix = '', $config = [])
    {
        $model = parent::getModel($name, $prefix, $config);

        if ($model instanceof ShipmentModel) {
            $model->setState('delete.confirmed', RequestScalar::bool($this->input, 'force'));
            $model->setState('unpublish.confirmed', RequestScalar::bool($this->input, 'force'));
            $this->methodModels[] = $model;
        }

        return $model;
    }

    /**
     * Answer one shipping method. After a write that took it out of the published state while products' shipping
     * lists keep no other published method, the change is made and meta.warnings says how many products cannot be
     * shipped until one of their methods is published again or they are given another, {code: no_published_method,
     * title}: the warning the back office shows before such a change.
     *
     * @param int|null $id The shipping method.
     *
     * @return static
     *
     * @since  2.3.0
     */
    public function displayItem($id = null)
    {
        $answer = $this->guardedDisplayItem($id);
        $warnings = $this->stateWarnings();

        if ($warnings !== []) {
            ApiDocument::of($this->app->getDocument())->addMeta('warnings', $warnings);
        }

        return $answer;
    }

    /**
     * The warnings of the writes this request made: one for each that took a shipping method out of the published
     * state while products' shipping lists keep no other published method, with how many products.
     *
     * @return list<array{code: string, title: string}>
     *
     * @since  2.3.0
     */
    protected function stateWarnings(): array
    {
        $warnings = [];

        foreach ($this->methodModels as $model) {
            $left = $model->leftWithoutPublished();

            if ($left > 0) {
                $warnings[] = ['code' => 'no_published_method', 'title' => Text::plural('COM_ALFA_SHIPMENT_UNPUBLISH_LEAVES_NONE', $left)];
            }
        }

        return $warnings;
    }

    /**
     * A shipping method is deleted from the trash only, as the administrator's list of shipping methods deletes it.
     *
     * @since  2.2.1
     */
    protected function deletesFromTrash(): bool
    {
        return true;
    }
}
