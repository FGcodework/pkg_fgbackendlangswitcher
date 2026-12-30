<?php

/**
 * @package     FG.Module
 * @subpackage  mod_fgbackendlangswitcher
 * @author      Fero
 * @copyright   (C) 2026 Fero. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use FG\Module\Fgbackendlangswitcher\Administrator\Helper\FgbackendlangswitcherHelper as Helper;
use Joomla\CMS\Language\Text;

/** Included from default.php, which prepares $languages, $current, $makeLink, $makeLabel, $icon, $suffix. */

// Rovnaké skripty, aké používa jadrový mod_menu (rozbaľovanie podmenu).
$app->getDocument()->getWebAssetManager()
    ->useScript('metismenujs')
    ->registerAndUseScript('mod_menu.admin-menu', 'mod_menu/admin-menu.min.js', [], ['defer' => true], ['metismenujs']);
?>
<nav class="main-nav-container mod-fgbackendlangswitcher mod-fgbackendlangswitcher--menu <?php echo $suffix; ?>"
     aria-label="<?php echo Text::_('MOD_FGBACKENDLANGSWITCHER_SWITCH_LABEL'); ?>">
    <ul class="nav flex-column main-nav">
        <li class="item parent item-level-1">
            <a class="has-arrow" href="#">
                <span class="<?php echo $icon; ?> icon-fw" aria-hidden="true"></span>
                <span class="sidebar-item-title"><?php echo $current !== null ? $makeLabel($current) : Text::_('MOD_FGBACKENDLANGSWITCHER'); ?></span>
            </a>
            <ul class="collapse-level-1 mm-collapse">
                <?php foreach ($languages as $lang) : ?>
                    <li class="item item-level-2">
                        <?php if ($lang->active) : ?>
                            <a class="fg-current" aria-current="true">
                                <span class="sidebar-item-title"><strong><?php echo $makeLabel($lang); ?></strong></span>
                            </a>
                        <?php else : ?>
                            <a class="no-dropdown" href="<?php echo htmlspecialchars($makeLink($lang->tag), ENT_QUOTES, 'UTF-8'); ?>">
                                <span class="sidebar-item-title"><?php echo $makeLabel($lang); ?></span>
                            </a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
                <?php if ($showDefault && !empty($hasCustom)) : ?>
                    <li class="item item-level-2">
                        <a class="no-dropdown" href="<?php echo htmlspecialchars($makeLink(Helper::DEFAULT_MARKER), ENT_QUOTES, 'UTF-8'); ?>">
                            <span class="sidebar-item-title"><?php echo Text::_('MOD_FGBACKENDLANGSWITCHER_DEFAULT_LANGUAGE'); ?></span>
                        </a>
                    </li>
                <?php endif; ?>
            </ul>
        </li>
    </ul>
</nav>
