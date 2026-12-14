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
use Alfa\Component\Alfa\Administrator\Model\KeepsProductMethodLists;
use Alfa\Component\Alfa\Api\Helper\ApiDocument;
use Joomla\CMS\Language\Text;

/**
 * The REST API's shipping and payment methods (v1/alfa/shipmentmethods, v1/alfa/paymentmethods), for what the products'
 * and variants' own lists of the kind are warned of (KeepsProductMethodLists): a delete those lists still name beside
 * other methods is confirmed by force=1 on the DELETE, as a forced order transition is asked; without it such a delete
 * answers 409 with the count, and one that would leave a product limited to nothing answers 409 whatever is sent. So is
 * a change of the list's Change status (POST .../state) that would leave products with no published method on their
 * lists: confirmed by force=1, as the back office's confirmation button sends it again. After a write that took a
 * method out of the published state while products' lists keep no other published method, the change is made and
 * meta.warnings says how many products, {code: no_published_method, title}: the warning the back office shows before
 * such a change.
 *
 * The controller that uses it takes HasApiGuards' displayItem as guardedDisplayItem.
 *
 * @since  3.0.0
 */
trait ConfirmsMethodLists
{
    /**
     * The method models this request made, for the answer's warnings.
     *
     * @var \Alfa\Component\Alfa\Administrator\Model\KeepsProductMethodLists[]
     * @since 3.0.0
     */
    private array $methodModels = [];

    /**
     * The model, told whether the request confirms (force=1); each model of the methods is kept for the answer's
     * warnings ({@see self::stateWarnings()}).
     *
     * @param string $name The model name.
     * @param string $prefix The class prefix.
     * @param array $config The configuration.
     *
     * @return \Joomla\CMS\MVC\Model\BaseDatabaseModel|bool
     *
     * @since  3.0.0
     */
    public function getModel($name = '', $prefix = '', $config = [])
    {
        $model = parent::getModel($name, $prefix, $config);

        if ($model instanceof KeepsProductMethodLists && method_exists($model, 'setState')) {
            $model->setState('delete.confirmed', RequestScalar::bool($this->input, 'force'));
            $model->setState('unpublish.confirmed', RequestScalar::bool($this->input, 'force'));
            $this->methodModels[] = $model;
        }

        return $model;
    }

    /**
     * Answer one method, with the warnings of the writes this request made in meta.warnings.
     *
     * @param int|null $id The method.
     *
     * @return static
     *
     * @since  3.0.0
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
     * The warnings of the writes this request made: one for each that took a method out of the published state while
     * products' lists keep no other published method, with how many products.
     *
     * @return list<array{code: string, title: string}>
     *
     * @since  3.0.0
     */
    protected function stateWarnings(): array
    {
        $warnings = [];

        foreach ($this->methodModels as $model) {
            $left = $model->leftWithoutPublished();

            if ($left > 0) {
                $warnings[] = ['code' => 'no_published_method', 'title' => Text::plural($model->methodKind()->textKey('COM_ALFA_{KIND}_UNPUBLISH_LEAVES_NONE'), $left)];
            }
        }

        return $warnings;
    }
}
