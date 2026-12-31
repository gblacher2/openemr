<?php

/**
 * A payer type must be chosen before an insurance company is saved from a
 * form, so a new company does not silently default to the first type
 * ("Other HCFA", SBR09 16). See issue #15997.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Services;

use OpenEMR\Services\InsuranceCompanyService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class InsuranceCompanyPayerTypeTest extends TestCase
{
    /**
     * @return array<string, array{mixed, bool}>
     *
     * @codeCoverageIgnore Data providers run before coverage instrumentation starts.
     */
    public static function payerTypeSelections(): array
    {
        return [
            'missing' => [null, false],
            'empty option' => ['', false],
            'zero' => [0, false],
            'zero string' => ['0', false],
            'negative' => [-1, false],
            'non-numeric' => ['abc', false],
            'boolean' => [true, false],
            'first type' => [1, true],
            'posted type' => ['2', true],
            'last type' => ['26', true],
        ];
    }

    #[DataProvider('payerTypeSelections')]
    public function testPayerTypeMustBeChosen(mixed $value, bool $expected): void
    {
        $this->assertSame($expected, InsuranceCompanyService::isPayerTypeSelected($value));
    }
}
