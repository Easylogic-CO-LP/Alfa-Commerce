<?php

/**
 * @package    Alfa Commerce
 * @author     Agamemnon Fakas <info@easylogic.gr>
 * @copyright  (C) 2024-2026 Easylogic CO LP / Agamemnon Fakas. All rights reserved.
 * @license    GNU General Public License version 3 or later; see LICENSE
 */

namespace Alfa\Component\Alfa\Api\Controller;

\defined('_JEXEC') or die;

use Alfa\Component\Alfa\Administrator\Field\AlfarulesField;
use Alfa\Component\Alfa\Administrator\Menu\MenuBuilder;
use Alfa\Component\Alfa\Administrator\Service\Api\ApiTaskAccess;
use Joomla\CMS\Access\Access;
use Joomla\CMS\Factory;
use Joomla\CMS\Helper\UserGroupsHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\ApiController;
use Joomla\Database\DatabaseInterface;
use stdClass;
use Throwable;

/**
 * The Permissions tab of Alfa Commerce's Options over the REST API, read: Joomla's own GET v1/config/com_alfa answers
 * the Options' settings only, and its PATCH writes the rules ({"rules": ...}, the whole set at once), so a client
 * reads here what it sends there. Asked of a Super User of Alfa Commerce (core.admin), as the tab is shown.
 *
 * @since  3.0.0
 */
class PermissionsController extends ApiController
{
    use HasApiGuards;

    /**
     * The content type of the answer.
     *
     * @var string
     * @since  3.0.0
     */
    protected $contentType = 'permissions';

    /**
     * The view the answer uses.
     *
     * @var string
     * @since  3.0.0
     */
    protected $default_view = 'permissions';

    /**
     * What the task asks: Configure of Alfa Commerce (core.admin), which Joomla's Options screen asks to show the tab.
     *
     * @param string $task The task.
     *
     * @since  3.0.0
     */
    public function taskAccess(string $task): ?ApiTaskAccess
    {
        return $task === 'rules' ? ApiTaskAccess::asks('core.admin') : null;
    }

    /**
     * GET v1/alfa/permissions: the tab as it stands. rules is the set Alfa Commerce stores, permission => group id =>
     * 1 (allowed) or 0 (denied), a group left out inheriting: the shape PATCH v1/config/com_alfa takes as "rules",
     * which replaces the whole set, so a change sends this set back with the change made. permissions lists every
     * permission of the tab in its order (Alfa Commerce's own, then those its plugins add), with its title and
     * description. groups lists every user group (id, title, parent_id) with whether it holds Super User rights and
     * the permissions it holds here, its own settings and those it inherits together (the tab's calculated setting).
     *
     * @return static
     *
     * @since  3.0.0
     */
    public function rules()
    {
        $db = Factory::getContainer()->get(DatabaseInterface::class);
        $asset = $db->setQuery(
            $db->getQuery(true)
                ->select($db->quoteName(['id', 'rules']))
                ->from($db->quoteName('#__assets'))
                ->where($db->quoteName('name') . ' = ' . $db->quote('com_alfa')),
        )->loadObject();
        $assetId = (int) ($asset->id ?? 0);
        $stored = json_decode((string) ($asset->rules ?? '{}'), true);
        $permissions = $this->permissions();

        return $this->answer(data: [
            'id' => 1,
            'rules' => \is_array($stored) && $stored !== [] ? $stored : new stdClass(),
            'permissions' => $permissions,
            'groups' => array_map(static function (object $group) use ($permissions, $assetId): array {
                $superUsers = (bool) Access::checkGroup((int) $group->id, 'core.admin');

                return [
                    'id' => (int) $group->id,
                    'title' => (string) $group->title,
                    'parent_id' => (int) $group->parent_id,
                    'super_users' => $superUsers,
                    'holds' => array_values(array_filter(
                        array_column($permissions, 'name'),
                        static fn (string $name): bool => $superUsers || Access::checkGroup((int) $group->id, $name, $assetId ?: null) === true,
                    )),
                ];
            }, array_values(UserGroupsHelper::getInstance()->getAll())),
        ]);
    }

    /**
     * The tab's permissions in its order: Alfa Commerce's own (access.xml, its component section) and its plugins'
     * ({@see AlfarulesField::pluginActions()}), each once, ordered as the admin menu orders their screens
     * ({@see AlfarulesField::orderByMenu()}).
     *
     * @return list<array{name: string, title: string, description: string}>
     *
     * @since  3.0.0
     */
    private function permissions(): array
    {
        $rows = [];

        foreach ([...(Access::getActionsFromFile(JPATH_ADMINISTRATOR . '/components/com_alfa/access.xml', "/access/section[@name='component']/") ?: []), ...AlfarulesField::pluginActions()] as $action) {
            $rows[(string) $action->name] ??= (object) ['name' => (string) $action->name, 'title' => (string) $action->title, 'description' => (string) ($action->description ?? '')];
        }

        $rows = array_values($rows);

        try {
            $rows = AlfarulesField::orderByMenu(actions: $rows, menuOrder: (new MenuBuilder())->accessOrder());
        } catch (Throwable) {
            // Order is presentation, as on the tab: a menu that cannot be built leaves access.xml's order.
        }

        return array_map(static fn (object $row): array => [
            'name' => $row->name,
            'title' => Text::_($row->title),
            'description' => $row->description !== '' ? Text::_($row->description) : '',
        ], $rows);
    }
}
