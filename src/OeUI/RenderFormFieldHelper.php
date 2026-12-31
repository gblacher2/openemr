<?php

/**
 * RenderFormFieldHelper.
 *
 * @package   OpenEMR
 * @subpackage OeUI
 * @link      https://www.open-emr.org
 * @author    Robert Down <robertdown@live.com>
 * @copyright Copyright (c) 2022-2023 Robert Down <robertdown@live.com>
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\OeUI;

/**
 * Helper class to decide if a form field should be rendered based on a variety
 * of possible settings.
 */
class RenderFormFieldHelper
{
    const SHOW_ON_NEW_ONLY = 'show_new';

    const SHOW_ON_EDIT_ONLY = 'show_edit';

    const SHOW_ALL = 'show_both';

    const HIDE_ALL = 'hide_both';

    const FORM_STATE_NEW = 'new';

    const FORM_STATE_EDIT = 'edit';

    const DEFAULT_FORM_RENDER_OPTIONS = [
        RenderFormFieldHelper::SHOW_ON_NEW_ONLY => 'Show on New Form Only',
        RenderFormFieldHelper::SHOW_ON_EDIT_ONLY => 'Show on Edit Form Only',
        RenderFormFieldHelper::SHOW_ALL => 'Show on New and Edit Form',
        RenderFormFieldHelper::HIDE_ALL => 'Hide on New and Edit Form',
    ];

    /**
     * Static function returning a boolean if the given field should be displayed
     * based on the current mode of the form.
     *
     * @param string $option The condition to test
     * @param string $mode The current state of the form field
     */
    public static function shouldDisplayFormField($option, $mode): bool
    {
        if ($option === self::SHOW_ALL) {
            return true;
        }

        if ($mode === self::FORM_STATE_NEW && $option === self::SHOW_ON_NEW_ONLY) {
            return true;
        }
        // We don't check for $option === HIDE_ALL as the default return value of this form is false
        return $mode === self::FORM_STATE_EDIT && $option === self::SHOW_ON_EDIT_ONLY;
    }

    /**
     * Resolve the value to save for a field the user could not fill in.
     *
     * When a field is hidden for the given form state, the client-side
     * validator blanks it before submit, so an empty posted value carries
     * no user intent. In that case the configured default applies instead.
     * A visible field, or any non-empty posted value, is left untouched so
     * validation can still reject a genuinely missing required value.
     *
     * @param string $option The display condition for the field
     * @param string $mode The current state of the form field
     * @param string $postedValue The value submitted for the field
     * @param string $defaultValue The configured default for the field
     */
    public static function resolveHiddenFieldValue(string $option, string $mode, string $postedValue, string $defaultValue): string
    {
        if ($postedValue === '' && !self::shouldDisplayFormField($option, $mode)) {
            return $defaultValue;
        }
        return $postedValue;
    }
}
