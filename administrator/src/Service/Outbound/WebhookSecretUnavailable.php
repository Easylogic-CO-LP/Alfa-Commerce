<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Service\Outbound;

\defined('_JEXEC') or die;

use RuntimeException;

/**
 * A webhook's secret that cannot be sealed for keeping or opened to sign a request ({@see WebhookSecretVault}), with the
 * reason as a language key staff read. Nothing is sent without it.
 *
 * @since  2.3.0
 */
final class WebhookSecretUnavailable extends RuntimeException
{
    /** PHP has no sodium extension, which seals and opens the secrets. @since 2.3.0 */
    public const NO_SODIUM = 'COM_ALFA_WEBHOOK_SECRET_NO_SODIUM';

    /** The site has no secret of its own in its Global Configuration, which the key is drawn from. @since 2.3.0 */
    public const NO_SITE_SECRET = 'COM_ALFA_WEBHOOK_SECRET_NO_SITE_SECRET';

    /** The secret is kept as it was made, not sealed: the installation seals it, or staff make a new one. @since 2.3.0 */
    public const NOT_SEALED = 'COM_ALFA_WEBHOOK_SECRET_NOT_SEALED';

    /** The site's own secret does not open it (changed since, or the secret damaged): staff make a new one. @since 2.3.0 */
    public const NOT_OPENED = 'COM_ALFA_WEBHOOK_SECRET_NOT_OPENED';

    /**
     * @param string $reason One of the constants: the language key of the reason.
     *
     * @since  2.3.0
     */
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
