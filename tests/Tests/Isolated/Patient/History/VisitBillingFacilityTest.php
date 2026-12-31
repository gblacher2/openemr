<?php

/**
 * The billing facility Visit History shows for a visit.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Gabriel Blacher
 * @copyright Copyright (c) 2026 Gabriel Blacher
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Patient\History;

use OpenEMR\Patient\History\VisitBillingFacility;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class VisitBillingFacilityTest extends TestCase
{
    public function testNameForVisitWithBillingFacility(): void
    {
        $facility = new VisitBillingFacility(
            static fn(int $id): string|false => $id === 3 ? 'Valley Medical Group' : false
        );

        $this->assertSame('Valley Medical Group', $facility->nameForVisit(['billing_facility' => 3], true));
        $this->assertSame('Valley Medical Group', $facility->nameForVisit(['billing_facility' => '3'], true));
    }

    public function testNameForVisitReadsEachFacilityOnce(): void
    {
        $reads = 0;
        $facility = new VisitBillingFacility(
            static function (int $id) use (&$reads): string|false {
                ++$reads;
                return 'Facility ' . $id;
            }
        );

        $this->assertSame('Facility 3', $facility->nameForVisit(['billing_facility' => 3], true));
        $this->assertSame('Facility 3', $facility->nameForVisit(['billing_facility' => 3], true));
        $this->assertSame('Facility 4', $facility->nameForVisit(['billing_facility' => 4], true));
        $this->assertSame(2, $reads);
    }

    public function testNameForVisitWithoutAccessDoesNotRead(): void
    {
        $facility = new VisitBillingFacility(
            static function (int $id): string|false {
                throw new \LogicException('A visit the user may not see must not be read.');
            }
        );

        $this->assertFalse($facility->nameForVisit(['billing_facility' => 3], false));
    }

    /**
     * @param array<mixed> $row
     */
    #[DataProvider('noBillingFacilityProvider')]
    public function testNameForVisitWithoutBillingFacility(array $row): void
    {
        $facility = new VisitBillingFacility(
            static function (int $id): string|false {
                throw new \LogicException('No billing facility is set, so none must be read.');
            }
        );

        $this->assertFalse($facility->nameForVisit($row, true));
    }

    /**
     * @return array<string, array{array<mixed>}>
     *
     * @codeCoverageIgnore Data providers run before coverage instrumentation starts.
     */
    public static function noBillingFacilityProvider(): array
    {
        return [
            'never set' => [['billing_facility' => 0]],
            'never set, stored as text' => [['billing_facility' => '0']],
            'column missing' => [[]],
            'null' => [['billing_facility' => null]],
            'not an id' => [['billing_facility' => 'Valley Medical Group']],
        ];
    }

    public function testNameForVisitWhenFacilityRowIsGoneOrNameless(): void
    {
        $gone = new VisitBillingFacility(static fn(int $id): string|false => false);
        $this->assertFalse($gone->nameForVisit(['billing_facility' => 3], true));

        $nameless = new VisitBillingFacility(static fn(int $id): string|false => '');
        $this->assertFalse($nameless->nameForVisit(['billing_facility' => 3], true));
    }
}
