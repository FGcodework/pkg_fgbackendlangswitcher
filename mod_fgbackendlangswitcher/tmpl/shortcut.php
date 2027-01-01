<?php

/**
 * @package     FG.Module
 * @subpackage  mod_fgbackendlangswitcher
 * @author      Fero
 * @copyright   (C) 2026 Fero. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

\defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

/** Included from default.php, which prepares $toggleTag and $makeLink. */

$jsFlags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$url     = json_encode($makeLink($toggleTag), $jsFlags);
$confirm = json_encode(Text::_('MOD_FGBACKENDLANGSWITCHER_SHORTCUT_CONFIRM'), $jsFlags);

// Prepnutie znovu načíta stránku, preto sa na editačných formulároch pýta
// na potvrdenie. V textových poliach sa skratka ignoruje.
$app->getDocument()->getWebAssetManager()->addInlineScript(<<<JS
(() => {
    if (window.fgLangShortcut) {
        return;
    }

    window.fgLangShortcut = true;

    document.addEventListener('keydown', (event) => {
        if (!event.altKey || !event.shiftKey || event.ctrlKey || event.metaKey || event.repeat || event.code !== 'KeyL') {
            return;
        }

        if (event.target.closest && event.target.closest('input, textarea, select, [contenteditable="true"]')) {
            return;
        }

        event.preventDefault();

        if (document.querySelector('form.form-validate') && !window.confirm({$confirm})) {
            return;
        }

        window.location.assign({$url});
    });
})();
JS);
