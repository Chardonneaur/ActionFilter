<?php
namespace Piwik\Plugins\ActionFilter;

use Piwik\Menu\MenuAdmin;
use Piwik\Piwik;

class Menu extends \Piwik\Plugin\Menu
{
    /**
     * Add a "Action Filter" entry under Administration → Platform.
     * Superuser-only because it queries raw log tables.
     */
    public function configureAdminMenu(MenuAdmin $menu): void
    {
        if (Piwik::hasUserSuperUserAccess()) {
            $menu->addPlatformItem(
                'ActionFilter_MenuLabel',
                $this->urlForAction('index'),
                55
            );
        }
    }
}
