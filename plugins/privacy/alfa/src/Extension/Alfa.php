<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Plugin\Privacy\Alfa\Extension;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Service\Cart\CartRetention;
use Alfa\Component\Alfa\Administrator\Service\Customer\AccountDeletion;
use Alfa\Component\Alfa\Administrator\Service\Customer\CustomerData;
use Alfa\Component\Alfa\Administrator\Service\Maintenance\MaintenanceState;
use Alfa\Component\Alfa\Administrator\Service\StockAlert\StockAlerts;
use Alfa\Component\Alfa\Site\Service\Cart\RecognizeKey;
use Joomla\CMS\Event\Privacy\CollectCapabilitiesEvent;
use Joomla\CMS\Event\Privacy\ExportRequestEvent;
use Joomla\CMS\Event\Privacy\RemoveDataEvent;
use Joomla\CMS\Language\Text;
use Joomla\Component\Privacy\Administrator\Plugin\PrivacyPlugin;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use RuntimeException;

/**
 * Alfa Commerce's answers to Joomla's privacy tools: what the shop keeps about a customer, given on an export request
 * ({@see CustomerData}) and deleted on a removal request by the one path a deleted account takes
 * ({@see AccountDeletion}), and, under Privacy: Capabilities, what is kept, what goes and what stays.
 *
 * The e-mail address of a request is proven. Joomla runs an export or a removal only on a confirmed request, and a
 * request is confirmed in one way: the person signed in with that address enters the token Joomla mailed to it, within
 * a day. So the address also finds what was done with it without an account.
 *
 * @since  2.3.0
 */
final class Alfa extends PrivacyPlugin implements SubscriberInterface
{
    /**
     * The events this plugin hears. A removal comes before Joomla's own plugin, which replaces the account's name and
     * address: the books keep the customer's own.
     *
     * @return array<string, string|array{0: string, 1: int}>
     *
     * @since  2.3.0
     */
    public static function getSubscribedEvents(): array
    {
        return [
            'onPrivacyCollectAdminCapabilities' => 'onPrivacyCollectAdminCapabilities',
            'onPrivacyExportRequest' => 'onPrivacyExportRequest',
            'onPrivacyRemoveData' => ['onPrivacyRemoveData', Priority::HIGH],
        ];
    }

    /**
     * Say what the shop keeps, what an export gives, what a removal deletes and what stays, and why.
     *
     * @param CollectCapabilitiesEvent $event The event.
     *
     * @since  2.3.0
     */
    public function onPrivacyCollectAdminCapabilities(CollectCapabilitiesEvent $event): void
    {
        $event->addResult([
            Text::_('PLG_PRIVACY_ALFA_CAPABILITIES') => [
                Text::_('PLG_PRIVACY_ALFA_CAPABILITY_ACCOUNT'),
                Text::_('PLG_PRIVACY_ALFA_CAPABILITY_ORDER'),
                Text::sprintf('PLG_PRIVACY_ALFA_CAPABILITY_ALERT', StockAlerts::keepDays()),
                Text::sprintf('PLG_PRIVACY_ALFA_CAPABILITY_CART', RecognizeKey::COOKIE, CartRetention::LINES_RETENTION_DAYS, CartRetention::EMPTY_RETENTION_DAYS),
                Text::_('PLG_PRIVACY_ALFA_CAPABILITY_EXPORT'),
                Text::_('PLG_PRIVACY_ALFA_CAPABILITY_REMOVAL'),
                Text::_('PLG_PRIVACY_ALFA_CAPABILITY_KEPT'),
                Text::_('PLG_PRIVACY_ALFA_CAPABILITY_RULES'),
            ],
        ]);
    }

    /**
     * Give what the shop keeps about the person of an export request, a domain for each kind of record there is.
     *
     * @param ExportRequestEvent $event The event.
     *
     * @throws RuntimeException While the shop is being cleared: an export without its data would look complete.
     *
     * @since  2.3.0
     */
    public function onPrivacyExportRequest(ExportRequestEvent $event): void
    {
        self::refuseInMaintenance();
        $domains = [];
        $data = (new CustomerData($this->getDatabase()))->of(
            userId: (int) ($event->getUser()->id ?? 0),
            email: (string) $event->getRequest()->email,
        );

        foreach ($data as $kind => $records) {
            if ($records === []) {
                continue;
            }

            $domain = $this->createDomain(name: 'alfa_' . $kind, description: 'alfa_' . $kind . '_data');

            foreach ($records as $record) {
                $domain->addItem($this->createItemFromArray(
                    data: array_map(static fn (int|string|null $value): string => self::xmlText(value: (string) $value), $record),
                    itemId: $record['id'] ?? null,
                ));
            }

            $domains[] = $domain;
        }

        $event->addResult($domains);
    }

    /**
     * Delete what the shop keeps about the person of a removal request and keep what the books need: as a deleted
     * account's, whose name and address the orders and the store credit keep. With no account, what a guest left under
     * the address: the back-in-stock requests.
     *
     * A failure is not caught: Joomla then reports it and the request stays open, nothing half done
     * ({@see AccountDeletion::forget()} is one transaction).
     *
     * @param RemoveDataEvent $event The event.
     *
     * @throws RuntimeException While the shop is being cleared.
     *
     * @since  2.3.0
     */
    public function onPrivacyRemoveData(RemoveDataEvent $event): void
    {
        self::refuseInMaintenance();
        $user = $event->getUser();

        if ($user !== null && (int) $user->id > 0) {
            AccountDeletion::forget(userId: (int) $user->id, name: (string) $user->name, email: (string) $user->email, db: $this->getDatabase());

            return;
        }

        (new StockAlerts($this->getDatabase()))->forgetCustomer(userId: 0, email: (string) $event->getRequest()->email);
    }

    /**
     * Refuse while Clear everything holds the shop's tables.
     *
     * @throws RuntimeException With the sentence for the administrator.
     *
     * @since  2.3.0
     */
    private static function refuseInMaintenance(): void
    {
        if (MaintenanceState::active()) {
            throw new RuntimeException(Text::_('PLG_PRIVACY_ALFA_MAINTENANCE'), 503);
        }
    }

    /**
     * A text as the export's file can hold it: XML has no place for control characters, and one in a customer's note
     * would leave Joomla with no file at all.
     *
     * @param string $value The text.
     *
     * @since  2.3.0
     */
    private static function xmlText(string $value): string
    {
        return (string) preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]+/u', ' ', mb_scrub($value, 'UTF-8'));
    }
}
