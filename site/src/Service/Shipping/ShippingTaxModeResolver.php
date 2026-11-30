<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Site\Service\Shipping;

use Joomla\CMS\Factory;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use UnexpectedValueException;

defined('_JEXEC') or die;

/**
 * How a shipment's charge is taxed: its method's Shipping tax setting.
 *
 * THE ONLY READER OF THE SETTING. Each shipping method owns its mode
 * (#__alfa_shipments.shipping_tax_mode), and shipping money asks this service, never
 * the method row itself. There is no shop-level default and no inheritance.
 *
 * @since  2.3.0
 */
final class ShippingTaxModeResolver
{
    /**
     * The tax mode for this shipment: its method's own.
     *
     * A shipment that names no method, or a method that no longer exists, owns no
     * taxes (ShippingTaxResolver) and is taxed by no goods either: it is fixed, so its
     * charge is untaxed. A stored value that is none of the three can only come from a
     * write outside Alfa: it is refused, so the method prices nothing rather than a
     * charge taxed by a rule nobody chose (checkout withdraws the method and logs why).
     *
     * @param ShipmentPricingContext $context The shipment being priced.
     *
     * @throws UnexpectedValueException When the method stores a mode that is none of the three.
     *
     * @since  2.3.0
     */
    public function resolve(ShipmentPricingContext $context): ShippingTaxMode
    {
        return self::ofMethod(methodId: $context->methodId);
    }

    /**
     * The tax mode of a shipping method, by its id.
     *
     * @param int $methodId The shipping method; 0 for none.
     *
     * @throws UnexpectedValueException When the method stores a mode that is none of the three.
     *
     * @since  2.3.0
     */
    public static function ofMethod(int $methodId): ShippingTaxMode
    {
        if ($methodId <= 0) {
            return ShippingTaxMode::Fixed;
        }

        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $stored = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName('shipping_tax_mode'))
                ->from($db->quoteName('#__alfa_shipments'))
                ->where($db->quoteName('id') . ' = :methodId')
                ->bind(':methodId', $methodId, ParameterType::INTEGER),
        )->loadResult();

        if ($stored === null) {
            return ShippingTaxMode::Fixed;
        }

        return ShippingTaxMode::tryFrom((string) $stored)
            ?? throw new UnexpectedValueException(sprintf(
                'Shipping method #%d stores the shipping tax "%s", which is none of fixed, proportional and highest.',
                $methodId,
                (string) $stored,
            ));
    }
}
