<?php

/**
 * Isolated RenderFormFieldHelper Test
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\OeUI;

use OpenEMR\OeUI\RenderFormFieldHelper;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RenderFormFieldHelperTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, string, string}>
     *
     * @codeCoverageIgnore Data providers run before coverage instrumentation starts.
     */
    public static function hiddenFieldValueProvider(): array
    {
        return [
            // Regression: Visit Category hidden on the new form is blanked
            // by the client-side validator, so the default must apply.
            'hidden on new, blanked value uses default' => [
                RenderFormFieldHelper::SHOW_ON_EDIT_ONLY,
                RenderFormFieldHelper::FORM_STATE_NEW,
                '',
                '9',
                '9',
            ],
            'hidden everywhere, blanked value uses default' => [
                RenderFormFieldHelper::HIDE_ALL,
                RenderFormFieldHelper::FORM_STATE_NEW,
                '',
                '9',
                '9',
            ],
            'hidden on new, posted value is kept' => [
                RenderFormFieldHelper::SHOW_ON_EDIT_ONLY,
                RenderFormFieldHelper::FORM_STATE_NEW,
                '5',
                '9',
                '5',
            ],
            'visible on new, empty value stays empty for validation' => [
                RenderFormFieldHelper::SHOW_ALL,
                RenderFormFieldHelper::FORM_STATE_NEW,
                '',
                '9',
                '',
            ],
            'visible on new only, empty value stays empty' => [
                RenderFormFieldHelper::SHOW_ON_NEW_ONLY,
                RenderFormFieldHelper::FORM_STATE_NEW,
                '',
                '9',
                '',
            ],
            'visible on edit, empty value stays empty' => [
                RenderFormFieldHelper::SHOW_ON_EDIT_ONLY,
                RenderFormFieldHelper::FORM_STATE_EDIT,
                '',
                '9',
                '',
            ],
        ];
    }

    #[DataProvider('hiddenFieldValueProvider')]
    public function testResolveHiddenFieldValue(
        string $option,
        string $mode,
        string $postedValue,
        string $defaultValue,
        string $expected
    ): void {
        $this->assertSame(
            $expected,
            RenderFormFieldHelper::resolveHiddenFieldValue($option, $mode, $postedValue, $defaultValue)
        );
    }
}
