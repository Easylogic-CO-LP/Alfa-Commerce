<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Administrator\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Controller\Traits\JsonRefusalTrait;
use Alfa\Component\Alfa\Administrator\Helper\AlfaHelper;
use Alfa\Component\Alfa\Administrator\Helper\ErrorText;
use Alfa\Component\Alfa\Administrator\Helper\RequestScalar;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaFetch;
use Alfa\Component\Alfa\Administrator\Service\Media\MediaFetchRefused;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\MVC\Controller\BaseController;
use Joomla\CMS\MVC\Factory\MVCFactoryInterface;
use Joomla\CMS\Response\JsonResponse;
use Joomla\Input\Input;
use stdClass;

/**
 * AJAX tile rendering for the MediaZone field of the item, category and manufacturer forms.
 *
 * A plain controller: there is no media record to add, edit or save, so none of
 * FormController's tasks belong here. getSource is the only task.
 *
 * @since  1.0.0
 */
class MediaController extends BaseController
{
    use JsonRefusalTrait;

    /**
     * Keep prepareExistingMedia() off the task map. It stays public only because
     * MediaZoneField calls it on an instance; it is not a request endpoint.
     *
     * @param array $config An optional associative array of configuration settings.
     * @param MVCFactoryInterface|null $factory The factory.
     * @param CMSApplicationInterface|null $app The Application for the dispatcher.
     * @param Input|null $input The Input object for the request.
     *
     * @since  2.0.0
     */
    public function __construct($config = [], ?MVCFactoryInterface $factory = null, ?CMSApplicationInterface $app = null, ?Input $input = null)
    {
        parent::__construct($config, $factory, $app, $input);

        $this->unregisterTask('prepareExistingMedia');
    }

    /**
     * Media Controller - AJAX getSource Method
     * Handles business logic and prepares data for template
     * @since  1.0.0
     */

    public function getSource()
    {
        // CSRF: this endpoint renders markup and performs an outbound URL check,
        // so it must not be reachable through a forged cross-site request.
        $this->requireToken();
        $this->requirePermission($this->mayUseMediaZone());

        $app = Factory::getApplication();

        $mediaData = RequestScalar::string($this->input->post, 'mediaData');
        $type = RequestScalar::string($this->input->post, 'type');
        $index = RequestScalar::read($this->input->post, 'identifier', 0, 'string');
        $url = RequestScalar::string($this->input->post, 'url');
        $thumbnail = RequestScalar::string($this->input->post, 'thumbnail');

        if (empty($type)) {
            echo new JsonResponse(null, Text::_('COM_ALFA_MEDIA_REQUEST_INCOMPLETE'), true);
            $app->close();
        }

        if ($type === 'url') {
            $result = $this->validateUrl($url);

            if (!$result['valid']) {
                echo new JsonResponse(null, $result['message'], true);
                $app->close();
            }
        }

        // Create clean media object
        $media = $this->prepareNewMediaObject(
            image :$mediaData,
            thumbnail: $thumbnail,
            type: $type,
            index: $index,
            url: $url,
        );

        // Render template with clean data, found by component and client: the administrator template's override in
        // html/layouts/com_alfa first, then the component's own file.
        $displayData = ['media' => $media];
        $html = LayoutHelper::render('mediazone.item', $displayData, null, ['component' => 'com_alfa', 'client' => 1]);

        echo json_encode([
            'success' => true,
            'html' => $html,
            'url' => $url,
            'http_code' => $result['http_code'] ?? null,
        ]);

        $app->close();
    }

    /**
     * Prepare new media object with all business logic
     *
     * @param string $image - Image source
     * @param string $type - 'drop' or 'picker'
     * @param int $index - File index
     * @return object - Clean media object
     * @since  1.0.0
     */
    protected function prepareNewMediaObject($image, $thumbnail, $type, $index, $url)
    {
        $params = ComponentHelper::getParams('com_alfa');

        // default url thumbnail
        $urlDefaultThumbnail = trim($params->get('media_url_thumbnail', 'media/com_alfa/images/placeholders/url.webp'));

        $media = new stdClass();

        // Generate unique ID for new media
        $media->id = 'new-' . uniqid();

        // Mark as new
        $media->isNew = true;

        $media->type = 'image';

        $thumbnail = !empty($thumbnail) ? $thumbnail : $image;

        // Set image source
        if ($type === 'drop') {
            // Blob URL from dropped file
            $media->path = $image; //blob:
            $media->thumbnail = $thumbnail;
            $media->source = $index;
        } elseif ($type === 'picker') {
            // Path from Joomla picker
            $media->path = $image;
            $media->thumbnail = $thumbnail;
            $media->source = 'picker:' . $image;
        } elseif ($type === 'url') {
            $media->path = $url;
            $media->thumbnail = empty($thumbnail) ? $urlDefaultThumbnail : $thumbnail;
            $media->source = $url;
            $media->type = 'url';
        }

        // Initialize empty values
        $media->alt = '';

        return $media;
    }

    /**
     * Normalise an existing media record for the picker: copy its path into the
     * 'source' property and mark it as not new.
     *
     * @param object $object The stored media record
     *
     * @return object The prepared media object
     * @since  1.0.0
     */
    public function prepareExistingMedia($object)
    {
        $media = new stdClass();

        $media = $object;
        $media->source = $object->path;
        $media->isNew = false;

        return $media;
    }

    /**
     * Whether an address may be added as a link. A link (a media row of type url) is shown from its address and never
     * fetched, so what is there is not judged, a picture or a page: it is a web address with a host, and it answers
     * when it is asked as the shop fetches a picture ({@see MediaFetch::status()}). A 2xx status is accessible, and so
     * is a 3xx, an address that redirects further than the shop follows.
     *
     * @param string $url The URL to validate
     * @param MediaFetch|null $fetch How the address is asked; null for the guarded requests.
     *
     * @return array Result with 'valid' (bool), 'message' (string: why it is refused, in the administrator's
     *               language; empty when valid) and 'http_code' (int|null)
     * @since  1.0.0
     */
    protected function validateUrl(string $url, ?MediaFetch $fetch = null): array
    {
        $response = ['valid' => false, 'message' => '', 'http_code' => null];

        if ((string) parse_url($url, PHP_URL_HOST) === '') {
            $response['message'] = Text::_('COM_ALFA_MEDIA_URL_INVALID');
            return $response;
        }

        if (!in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            $response['message'] = Text::_('COM_ALFA_MEDIA_URL_NOT_WEB');
            return $response;
        }

        try {
            $status = ($fetch ?? new MediaFetch())->status(url: $url);
        } catch (MediaFetchRefused $refused) {
            // The address, or one it redirects to, is not public.
            $response['message'] = $refused->reason === MediaFetchRefused::NOT_PUBLIC
                ? Text::_('COM_ALFA_MEDIA_ERROR_URL_NOT_ALLOWED')
                : Text::sprintf('COM_ALFA_MEDIA_URL_UNREACHABLE', ErrorText::of($refused));
            return $response;
        }

        $valid = $status >= 200 && $status < 400;
        $response['valid'] = $valid;
        $response['message'] = $valid ? '' : Text::sprintf('COM_ALFA_MEDIA_URL_STATUS', $status);
        $response['http_code'] = $status;

        return $response;
    }

    /**
     * May the current user work in a form that carries a MediaZone field: create or edit on
     * items, categories, manufacturers, payment methods or shipping methods.
     *
     * The request does not say which form is open, so any of the five qualifies. The tile is
     * markup only; nothing is stored until that form itself is saved under its own permission.
     *
     *
     * @since  2.0.0
     */
    private function mayUseMediaZone(): bool
    {
        $user = $this->app->getIdentity();

        foreach (['items', 'categories', 'manufacturers', 'payments', 'shipments'] as $section) {
            if (
                AlfaHelper::can(section: $section, action: 'edit', user: $user)
                || AlfaHelper::can(section: $section, action: 'create', user: $user)
            ) {
                return true;
            }
        }

        return false;
    }
}
