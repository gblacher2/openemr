<?php

/**
 * newInsuranceData() in library/patient.inc.php saves the subscriber's
 * second address line when the caller passes it, and leaves it null for
 * callers that do not.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\library;

use Composer\Pcre\Preg;
use OpenEMR\Core\OEGlobalsBag;
use OpenEMR\Tests\Isolated\Common\Database\FakeAuditedConnection;
use OpenEMR\Tests\Isolated\Common\Database\FakeRecordSet;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

#[Group('isolated')]
final class NewInsuranceDataStreetLine2Test extends TestCase
{
    /**
     * Runs in its own process: loading library/sql.inc.php for the real
     * sqlInsert() must not leak into other tests sharing the isolated
     * suite's process.
     */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testSavesSubscriberStreetLine2WhenPassed(): void
    {
        $columns = $this->insertAndMapColumns(
            subscriber_street: '123 Main St',
            subscriber_street_line_2: 'Apt 4'
        );

        self::assertSame('123 Main St', $columns['subscriber_street'] ?? null);
        self::assertSame('Apt 4', $columns['subscriber_street_line_2'] ?? null);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLeavesSubscriberStreetLine2NullWhenOmitted(): void
    {
        $columns = $this->insertAndMapColumns(subscriber_street: '123 Main St');

        self::assertArrayHasKey('subscriber_street_line_2', $columns);
        self::assertNull($columns['subscriber_street_line_2']);
    }

    /**
     * Call newInsuranceData() against a recording fake connection and
     * return the inserted values keyed by column name, so a bind that
     * drifted out of line with its column fails here.
     *
     * @return array<string, mixed>
     */
    private function insertAndMapColumns(
        string $subscriber_street,
        ?string $subscriber_street_line_2 = null
    ): array {
        // Keep library/sql.inc.php from connecting to a database.
        if (!defined('OPENEMR_STATIC_ANALYSIS')) {
            define('OPENEMR_STATIC_ANALYSIS', true);
        }
        require_once __DIR__ . '/../../../../library/sql.inc.php';
        require_once __DIR__ . '/../../../../library/patient.inc.php';

        $connection = new FakeAuditedConnection();
        $connection->result = new FakeRecordSet([]);
        $bag = OEGlobalsBag::getInstance();
        $bag->set('adodb', ['db' => $connection]);
        // QueryUtils::sqlInsert() returns this instead of asking the
        // connection for its last insert id.
        $bag->set('lastidado', 7);

        $result = $subscriber_street_line_2 === null
            ? \newInsuranceData(42, 'primary', subscriber_street: $subscriber_street)
            : \newInsuranceData(
                42,
                'primary',
                subscriber_street: $subscriber_street,
                subscriber_street_line_2: $subscriber_street_line_2
            );
        self::assertSame(7, $result);
        self::assertCount(1, $connection->auditedCalls);

        [$statement, $binds] = $connection->auditedCalls[0];
        self::assertIsArray($binds);
        $binds = array_values($binds);

        $matches = [];
        Preg::matchAll('/`(\w+)` = \?/', $statement, $matches);
        $columnNames = [];
        foreach ($matches[1] ?? [] as $name) {
            if (is_string($name)) {
                $columnNames[] = $name;
            }
        }
        self::assertCount(count($columnNames), $binds);

        return array_combine($columnNames, $binds);
    }
}
