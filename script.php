<?php

/**
 * @package     Fero.Package
 * @subpackage  pkg_fgbackendlangswitcher
 * @author      Fero
 * @copyright   (C) 2026 Fero. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\Installer;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;

return new class () implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(
            InstallerScriptInterface::class,
            new class () implements InstallerScriptInterface {
                public function install(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function update(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function uninstall(InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function preflight(string $type, InstallerAdapter $adapter): bool
                {
                    return true;
                }

                public function postflight(string $type, InstallerAdapter $adapter): bool
                {
                    // Len pri prvej inštalácii balíka – nikdy pri update.
                    // Ak by administrátor inštanciu modulu neskôr zámerne
                    // zmazal, ďalšia aktualizácia balíka mu ju nemá vracať
                    // späť proti jeho vôli (inštancia sa nastavuje
                    // iba raz).
                    if ($type === 'install' || $type === 'discover_install') {
                        $this->createModuleInstance();
                    }

                    // Od 1.4.0 balík system plugin neobsahuje – zvyšok zo
                    // staršej verzie treba pri aktualizácii odinštalovať.
                    if ($type === 'update') {
                        $this->removeObsoletePlugin();
                    }

                    return true;
                }

                /**
                 * Zverejní existujúcu prázdnu inštanciu v pozícii "status"
                 * na všetkých stránkach administrácie.
                 */
                private function publishModuleInstance(DatabaseInterface $db, int $moduleId): void
                {
                    $update = $db->getQuery(true)
                        ->update($db->quoteName('#__modules'))
                        ->set($db->quoteName('position') . ' = ' . $db->quote('status'))
                        ->set($db->quoteName('published') . ' = 1')
                        ->set($db->quoteName('showtitle') . ' = 0')
                        ->where($db->quoteName('id') . ' = ' . $moduleId);

                    $db->setQuery($update)->execute();

                    $delete = $db->getQuery(true)
                        ->delete($db->quoteName('#__modules_menu'))
                        ->where($db->quoteName('moduleid') . ' = ' . $moduleId);

                    $db->setQuery($delete)->execute();

                    $insert = $db->getQuery(true)
                        ->insert($db->quoteName('#__modules_menu'))
                        ->columns($db->quoteName(['moduleid', 'menuid']))
                        ->values($moduleId . ', 0');

                    $db->setQuery($insert)->execute();
                }

                /**
                 * Odinštaluje plg_system_fgbackendlangswitcher (verzie do 1.3.x).
                 * Ak sa odinštalovanie nepodarí, plugin aspoň vypne.
                 */
                private function removeObsoletePlugin(): void
                {
                    $db = Factory::getContainer()->get(DatabaseInterface::class);

                    $query = $db->getQuery(true)
                        ->select($db->quoteName('extension_id'))
                        ->from($db->quoteName('#__extensions'))
                        ->where($db->quoteName('type') . ' = ' . $db->quote('plugin'))
                        ->where($db->quoteName('folder') . ' = ' . $db->quote('system'))
                        ->where($db->quoteName('element') . ' = ' . $db->quote('fgbackendlangswitcher'));

                    $id = (int) $db->setQuery($query)->loadResult();

                    if ($id <= 0) {
                        return;
                    }

                    $installer = new Installer();
                    $installer->setDatabase($db);

                    if ($installer->uninstall('plugin', $id)) {
                        return;
                    }

                    $disable = $db->getQuery(true)
                        ->update($db->quoteName('#__extensions'))
                        ->set($db->quoteName('enabled') . ' = 0')
                        ->where($db->quoteName('extension_id') . ' = ' . $id);

                    $db->setQuery($disable)->execute();
                }

                /**
                 * Vytvorí publikovanú inštanciu mod_fgbackendlangswitcher v
                 * pozícii "status" (Atum), viditeľnú na všetkých stránkach
                 * administrácie. Joomla pri inštalácii modulu sama vytvorí
                 * prázdnu nepublikovanú inštanciu bez pozície – tú zverejní.
                 * Ručne nastavené inštancie neprepisuje.
                 */
                private function createModuleInstance(): void
                {
                    $db = Factory::getContainer()->get(DatabaseInterface::class);

                    $query = $db->getQuery(true)
                        ->select($db->quoteName(['id', 'position', 'published']))
                        ->from($db->quoteName('#__modules'))
                        ->where($db->quoteName('module') . ' = ' . $db->quote('mod_fgbackendlangswitcher'));

                    $rows = $db->setQuery($query)->loadObjectList();

                    if (\count($rows) === 1 && (string) $rows[0]->position === '' && (int) $rows[0]->published === 0) {
                        $this->publishModuleInstance($db, (int) $rows[0]->id);

                        return;
                    }

                    if ($rows) {
                        return;
                    }

                    $columns = [
                        'title', 'note', 'content', 'ordering', 'position',
                        'checked_out', 'checked_out_time', 'publish_up', 'publish_down',
                        'published', 'module', 'access', 'showtitle', 'params',
                        'client_id', 'language',
                    ];

                    $values = [
                        $db->quote('FG Backend LangSwitcher'),
                        $db->quote(''),
                        $db->quote(''),
                        1,
                        $db->quote('status'),
                        0,
                        'NULL',
                        'NULL',
                        'NULL',
                        1,
                        $db->quote('mod_fgbackendlangswitcher'),
                        1,
                        0,
                        $db->quote('{}'),
                        1,
                        $db->quote('*'),
                    ];

                    $insertQuery = $db->getQuery(true)
                        ->insert($db->quoteName('#__modules'))
                        ->columns($db->quoteName($columns))
                        ->values(implode(',', $values));

                    $db->setQuery($insertQuery)->execute();

                    $moduleId = (int) $db->insertid();

                    if ($moduleId <= 0) {
                        return;
                    }

                    // menuid = 0 znamená "zobraziť na všetkých stránkach
                    // administrácie" – rovnaká konvencia ako u jadrových
                    // admin modulov (mod_menu, mod_toolbar,...).
                    $assignQuery = $db->getQuery(true)
                        ->insert($db->quoteName('#__modules_menu'))
                        ->columns($db->quoteName(['moduleid', 'menuid']))
                        ->values($moduleId . ', 0');

                    $db->setQuery($assignQuery)->execute();
                }
            }
        );
    }
};
