<?php

/**
 * @package     FG.Module
 * @subpackage  mod_fgbackendlangswitcher
 * @author      Fero
 * @copyright   (C) 2026 Fero. All rights reserved.
 * @license     GNU General Public License version 2 or later; see LICENSE
 */

namespace FG\Module\Fgbackendlangswitcher\Administrator\Helper;

use Joomla\CMS\Application\AdministratorApplication;
use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Language\LanguageHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Log\Log;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Joomla\Input\Input;
use Joomla\Registry\Registry;

\defined('_JEXEC') or die;

/**
 * Helper for mod_fgbackendlangswitcher
 */
class FgbackendlangswitcherHelper
{
    /**
     * Marker value used in the URL for "reset to default language".
     */
    public const DEFAULT_MARKER = 'default';

    /**
     * URL variable name carrying the requested language tag.
     */
    public const URL_VAR = 'blswitch';

    /**
     * Joomla's own user state key for the administrator language of the
     * current session. The login form's language selector writes it, and
     * AdministratorApplication gives it priority over the profile setting.
     */
    public const STATE_KEY = 'application.lang';

    /**
     * User state key holding the language used before the last switch.
     */
    public const PREVIOUS_KEY = 'mod_fgbackendlangswitcher.previous';

    /**
     * Returns installed administrator languages with metadata, sorted by native name.
     *
     * @param   AdministratorApplication  $app  The application.
     *
     * @return  object[]  List of language objects (element, metadata, active).
     */
    public function getLanguages(AdministratorApplication $app): array
    {
        // 1 = administrator client, true = process metadata from XML manifest
        $languages = LanguageHelper::getInstalledLanguages(1, true);
        $current   = $app->getLanguage()->getTag();

        foreach ($languages as $language) {
            $meta = (array) ($language->metadata ?? []);

            $language->tag        = $language->element;
            $language->nativeName = $meta['nativeName'] ?? ($meta['name'] ?? $language->element);
            $language->engName    = $meta['name'] ?? $language->element;
            $language->rtl        = (int) ($meta['rtl'] ?? 0);
            $language->active     = ($language->element === $current);
        }

        $this->sortByNativeName($languages, $current);

        return array_values($languages);
    }

    /**
     * Sorts languages by native name, in place. Prefers an ICU Collator
     * (locale-aware, independent of the server's configured locales) and
     * falls back to strcoll() when the intl extension isn't available.
     *
     * @param   object[]  $languages    Language objects (modified in place).
     * @param   string    $currentTag   Tag of the currently active language, used to pick the collator's locale.
     *
     * @return  void
     */
    private function sortByNativeName(array &$languages, string $currentTag): void
    {
        if (\class_exists(\Collator::class)) {
            $collator = \Collator::create($currentTag);

            if ($collator !== null) {
                usort(
                    $languages,
                    static fn ($a, $b) => $collator->compare($a->nativeName, $b->nativeName)
                );

                return;
            }
        }

        // Fallback bez ext-intl: strcoll() závisí od locale nastavenej na
        // serveri (setlocale) – ak hosting nemá cieľovú locale nainštalovanú,
        // diakritika sa môže radiť podľa ASCII hodnôt namiesto abecedne.
        usort(
            $languages,
            static fn ($a, $b) => strcoll($a->nativeName, $b->nativeName)
        );
    }

    /**
     * Returns the default administrator language set in the Language Manager.
     * $app->get('language') cannot be used as the primary source: in the
     * administrator Joomla overwrites it with the currently active language.
     *
     * @return  string
     */
    public function getDefaultTag(): string
    {
        return (string) ComponentHelper::getParams('com_languages')->get('administrator', 'en-GB');
    }

    /**
     * Checks whether the user has any custom selection (session or profile),
     * i.e. whether the "Default" reset option should be offered.
     *
     * @param   AdministratorApplication  $app  The application.
     *
     * @return  boolean
     */
    public function hasCustomSelection(AdministratorApplication $app): bool
    {
        $stateTag = (string) $app->getUserState(self::STATE_KEY, '');
        $userTag  = (string) ($app->getIdentity()?->getParam('admin_language', '') ?? '');

        return $userTag !== '' || ($stateTag !== '' && $stateTag !== $this->getDefaultTag());
    }

    /**
     * Returns the language the keyboard shortcut should switch to: the
     * previously used one, otherwise the default one, otherwise the first
     * other installed language.
     *
     * @param   AdministratorApplication  $app        The application.
     * @param   array                     $languages  Result of getLanguages().
     *
     * @return  string  Language tag, or '' when there is nothing to switch to.
     */
    public function getToggleTarget(AdministratorApplication $app, array $languages): string
    {
        $others = [];

        foreach ($languages as $lang) {
            if (!$lang->active) {
                $others[] = $lang->tag;
            }
        }

        foreach ([(string) $app->getUserState(self::PREVIOUS_KEY, ''), $this->getDefaultTag()] as $tag) {
            if (\in_array($tag, $others, true)) {
                return $tag;
            }
        }

        return $others[0] ?? '';
    }

    /**
     * Processes a language switch request. Depending on the module's
     * "persist" parameter the selection is kept either for the session only
     * (temporary, using Joomla's own 'application.lang' state) or saved to
     * the user's admin_language profile parameter (permanent).
     *
     * @param   AdministratorApplication  $app     The application.
     * @param   Input                     $input   The request input.
     * @param   Registry                  $params  The module parameters.
     *
     * @return  void
     */
    public function processSwitch(AdministratorApplication $app, Input $input, Registry $params): void
    {
        $requested = $input->getCmd(self::URL_VAR, '');

        if ($requested === '') {
            return;
        }

        // CSRF ochrana (token v GET)
        if (!Session::checkToken('get')) {
            $app->enqueueMessage(Text::_('JINVALID_TOKEN_NOTICE'), 'warning');
            $this->redirectClean($app);

            return;
        }

        $user = $app->getIdentity();

        if (!$user || $user->guest) {
            return;
        }

        $persist = (bool) $params->get('persist', 0);

        $newLang = '';
        $label   = Text::_('MOD_FGBACKENDLANGSWITCHER_DEFAULT_LANGUAGE');

        if ($requested !== self::DEFAULT_MARKER) {
            $installed = LanguageHelper::getInstalledLanguages(1, true);

            if (!isset($installed[$requested])) {
                $app->enqueueMessage(Text::_('MOD_FGBACKENDLANGSWITCHER_ERROR_NOT_INSTALLED'), 'warning');
                $this->redirectClean($app);

                return;
            }

            $newLang = $requested;
            $meta    = (array) ($installed[$requested]->metadata ?? []);
            $label   = ($meta['nativeName'] ?? $requested) . ' (' . $requested . ')';
        } else {
            $label .= ' → ' . $this->getDefaultTag();
        }

        if ($persist) {
            $user->setParam('admin_language', $newLang);

            $saveError = null;

            try {
                $saved = $user->save();
            } catch (\Throwable $e) {
                $saved     = false;
                $saveError = $e->getMessage();
            }

            if (!$saved) {
                $detail = $saveError ?? 'User::save() returned false (no exception, likely validation failure).';

                $this->logError(\sprintf(
                    'Failed to save admin_language for user #%d: %s',
                    (int) $user->id,
                    $detail
                ));

                $message = Text::_('MOD_FGBACKENDLANGSWITCHER_ERROR_SAVE');

                // V debug režime (System → Global Configuration → Debug
                // System) pridaj konkrétny detail priamo do hlásenia –
                // administrátor si ho vedome zapol, takže vie, že sa
                // zobrazujú diagnostické detaily.
                if ($app->get('debug')) {
                    $message .= ' ' . Text::sprintf('MOD_FGBACKENDLANGSWITCHER_ERROR_SAVE_DEBUG', $detail);
                }

                $app->enqueueMessage($message, 'error');
                $this->redirectClean($app);

                return;
            }

            // Zrušiť jazyk session (z prihlasovacieho formulára alebo z
            // dočasného prepnutia) – inak by mal prednosť pred profilom
            // a trvalá voľba by sa prejavila až po odhlásení.
            $app->setUserState(self::STATE_KEY, null);
            $this->rememberPrevious($app, $newLang !== '' ? $newLang : $this->getDefaultTag());

            $app->enqueueMessage(Text::sprintf('MOD_FGBACKENDLANGSWITCHER_SWITCHED', $label), 'message');
        } else {
            // Dočasne: len pre túto session, profil sa nemení. "Predvolený"
            // sa ukladá ako konkrétny tag, aby prebil aj admin_language
            // z profilu.
            $app->setUserState(
                self::STATE_KEY,
                $requested === self::DEFAULT_MARKER ? $this->getDefaultTag() : $newLang
            );

            $this->rememberPrevious($app, $newLang !== '' ? $newLang : $this->getDefaultTag());

            $app->enqueueMessage(Text::sprintf('MOD_FGBACKENDLANGSWITCHER_SWITCHED_TEMP', $label), 'message');
        }

        $this->redirectClean($app);
    }

    /**
     * Stores the language that is active right now (before the switch takes
     * effect on the next request) for the keyboard shortcut.
     */
    private function rememberPrevious(AdministratorApplication $app, string $newTag): void
    {
        $current = $app->getLanguage()->getTag();

        if ($current !== $newTag) {
            $app->setUserState(self::PREVIOUS_KEY, $current);
        }
    }

    /**
     * Logs an error to mod_fgbackendlangswitcher.php in Joomla's configured
     * log directory (System → Global Configuration → Server → Log Path;
     * defaults to administrator/logs/, but can be changed). Independent
     * of the site's global *logging* configuration (which categories get
     * logged) – this uses its own dedicated file/category regardless.
     * Registered lazily – only when there's actually something to log.
     *
     * @param   string  $message  The message to log.
     *
     * @return  void
     */
    private function logError(string $message): void
    {
        static $loggerAdded = false;

        if (!$loggerAdded) {
            Log::addLogger(['text_file' => 'mod_fgbackendlangswitcher.php'], Log::ALL, ['mod_fgbackendlangswitcher']);
            $loggerAdded = true;
        }

        Log::add($message, Log::ERROR, 'mod_fgbackendlangswitcher');
    }

    /**
     * Redirects to the current URL stripped of the switcher variables,
     * so the new language is applied on the next request.
     *
     * @param   AdministratorApplication  $app  The application.
     *
     * @return  void
     */
    private function redirectClean(AdministratorApplication $app): void
    {
        $uri = clone Uri::getInstance();
        $uri->delVar(self::URL_VAR);
        $uri->delVar(Session::getFormToken());

        $app->redirect($uri->toString(['path', 'query', 'fragment']));
    }
}
