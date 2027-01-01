<?php

/**
 * A sent etherFax fax still recorded as in progress is refreshed when the
 * queue is fetched for the sent list.
 *
 * sendFax() and forwardFax() record the result known at send time, often
 * InProgress, and nothing asked EtherFax again, so the sent list kept
 * showing InProgress after the fax was delivered or failed.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\Modules\FaxSMS;

use Composer\Autoload\ClassLoader;
use OpenEMR\Common\Database\QueryUtils;
use OpenEMR\Modules\FaxSMS\Controller\EtherFaxActions;
use OpenEMR\Modules\FaxSMS\EtherFax\EtherFaxClient;
use OpenEMR\Modules\FaxSMS\EtherFax\FaxResult;
use OpenEMR\Modules\FaxSMS\EtherFax\FaxStatus;
use OpenEMR\Services\Utils\SQLUpgradeService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionProperty;

final class EtherFaxSentStatusRefreshTest extends TestCase
{
    /** Marks the fixture rows (account), so cleanup removes only those. */
    private const ACCOUNT = 'e2e-test-sent-status-refresh';

    private const MODULE_DIR = '/interface/modules/custom_modules/oe-module-faxsms';

    // A date no other fixture uses, so fetching it returns only these rows.
    private const RANGE_START = '2001-02-03 00:00:00';
    private const RANGE_END = '2001-02-04 00:00:00';

    /**
     * @codeCoverageIgnore PHPUnit runs setUpBeforeClass before coverage instrumentation starts.
     */
    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $loaders = ClassLoader::getRegisteredLoaders();
        $loader = reset($loaders);
        if (!$loader instanceof ClassLoader) {
            self::fail('Composer ClassLoader not available to register module autoload prefix.');
        }
        $loader->addPsr4('OpenEMR\\Modules\\FaxSMS\\', self::root() . self::MODULE_DIR . '/src/');

        // The module's tables exist only where it is installed; table.sql is
        // what installing runs, and every statement in it is guarded.
        if (!QueryUtils::existsTable('oe_faxsms_queue')) {
            $install = new SQLUpgradeService();
            $install->setRenderOutputToScreen(false);
            $install->setThrowExceptionOnError(true);
            $install->upgradeFromSqlFile('table.sql', self::root() . self::MODULE_DIR);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->cleanUp();
    }

    protected function tearDown(): void
    {
        $this->cleanUp();
        parent::tearDown();
    }

    public function testDeliveredSentFaxIsRefreshedAndStored(): void
    {
        $id = $this->insertRow('sent-delivered', 'outbound', FaxResult::IN_PROGRESS);
        $client = $this->createMock(EtherFaxClient::class);
        $client->expects($this->once())->method('getFaxStatus')->with('sent-delivered')
            ->willReturn($this->faxStatus(FaxResult::SUCCESS, 2, 'REMOTE-ID'));

        $row = $this->fetchedRow($this->actions($client), $id);

        $this->assertSame(FaxResult::SUCCESS->value, $row->FaxResult);
        $this->assertSame('Success', $row->FaxResultText);
        $this->assertSame(2, $row->PagesDelivered);
        $this->assertSame('REMOTE-ID', $row->RemoteId);

        $stored = $this->storedDetails($id);
        $this->assertSame(FaxResult::SUCCESS->value, $stored->FaxResult);
        $this->assertSame('Success', $stored->FaxResultText);
        $this->assertSame('2001-02-03T12:05:00', $stored->CompletedOn);
        $this->assertSame(2, $stored->PagesDelivered);
        $this->assertSame('REMOTE-ID', $stored->RemoteId);
        // Patching the stored details must not drop what the list read
        // without: the sent fax's image, or the rest of the record.
        $this->assertSame('sent-image-bytes', $stored->FaxImage);
        $this->assertSame('refresh-test', $stored->Tag);
    }

    public function testFailedSentFaxIsRefreshedAndStored(): void
    {
        $id = $this->insertRow('sent-no-answer', 'outbound', FaxResult::IN_PROGRESS);
        $client = $this->createMock(EtherFaxClient::class);
        $client->expects($this->once())->method('getFaxStatus')->with('sent-no-answer')
            ->willReturn($this->faxStatus(FaxResult::NO_ANSWER, 0, ''));

        $row = $this->fetchedRow($this->actions($client), $id);

        $this->assertSame(FaxResult::NO_ANSWER->value, $row->FaxResult);
        $this->assertSame('NoAnswer', $row->FaxResultText);
        $stored = $this->storedDetails($id);
        $this->assertSame(FaxResult::NO_ANSWER->value, $stored->FaxResult);
        $this->assertSame('NoAnswer', $stored->FaxResultText);
        $this->assertSame('sent-image-bytes', $stored->FaxImage);
    }

    public function testUnreadableStatusLeavesTheRowInProgress(): void
    {
        $id = $this->insertRow('sent-unreadable', 'outbound', FaxResult::IN_PROGRESS);
        $client = $this->createMock(EtherFaxClient::class);
        $client->expects($this->once())->method('getFaxStatus')->willReturn(null);

        $row = $this->fetchedRow($this->actions($client), $id);

        $this->assertSame(FaxResult::IN_PROGRESS->value, $row->FaxResult);
        $this->assertSame(FaxResult::IN_PROGRESS->value, $this->storedDetails($id)->FaxResult);
    }

    public function testStillInProgressWithNothingNewIsNotStoredAgain(): void
    {
        $id = $this->insertRow('sent-still-going', 'outbound', FaxResult::IN_PROGRESS);
        $before = $this->storedJson($id);
        $client = $this->createMock(EtherFaxClient::class);
        $client->expects($this->once())->method('getFaxStatus')
            ->willReturn($this->faxStatus(FaxResult::IN_PROGRESS, 0, '', ''));

        $row = $this->fetchedRow($this->actions($client), $id);

        $this->assertSame(FaxResult::IN_PROGRESS->value, $row->FaxResult);
        $this->assertSame($before, $this->storedJson($id));
    }

    public function testFinishedAndReceivedFaxesAreNotPolled(): void
    {
        $sent = $this->insertRow('sent-finished', 'outbound', FaxResult::SUCCESS);
        $received = $this->insertRow('received-in-progress', 'inbound', FaxResult::IN_PROGRESS);
        $client = $this->createMock(EtherFaxClient::class);
        $client->expects($this->never())->method('getFaxStatus');

        $actions = $this->actions($client);
        $this->assertSame(FaxResult::SUCCESS->value, $this->fetchedRow($actions, $sent)->FaxResult);
        $this->assertSame(FaxResult::IN_PROGRESS->value, $this->fetchedRow($actions, $received)->FaxResult);
    }

    public function testRefreshIsCappedOldestFirst(): void
    {
        for ($i = 0; $i < 11; $i++) {
            $this->insertRow('sent-cap-' . $i, 'outbound', FaxResult::IN_PROGRESS, $i);
        }
        $polled = [];
        $client = $this->createMock(EtherFaxClient::class);
        $client->expects($this->exactly(10))->method('getFaxStatus')
            ->willReturnCallback(function (string $jobId) use (&$polled): ?FaxStatus {
                $polled[] = $jobId;
                return null;
            });

        $this->actions($client)->fetchFaxQueue(self::RANGE_START, self::RANGE_END);

        $this->assertSame(
            array_map(static fn(int $i): string => 'sent-cap-' . $i, range(0, 9)),
            $polled
        );
    }

    private function faxStatus(FaxResult $result, int $pagesDelivered, string $remoteId, string $completedOn = '2001-02-03T12:05:00'): FaxStatus
    {
        $status = new FaxStatus();
        $status->FaxResult = $result->value;
        $status->PagesDelivered = $pagesDelivered;
        $status->RemoteId = $remoteId;
        $status->CompletedOn = $completedOn;
        return $status;
    }

    private function actions(EtherFaxClient $client): EtherFaxActions
    {
        // The constructor authenticates against etherFax; fetching the
        // queue only needs the account and the client.
        $actions = (new ReflectionClass(EtherFaxActions::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(EtherFaxActions::class, 'credentials'))->setValue($actions, ['account' => self::ACCOUNT]);
        (new ReflectionProperty(EtherFaxActions::class, 'client'))->setValue($actions, $client);
        return $actions;
    }

    private function fetchedRow(EtherFaxActions $actions, int $id): \stdClass
    {
        foreach ($actions->fetchFaxQueue(self::RANGE_START, self::RANGE_END) as $row) {
            $recordId = $row->RecordId ?? null;
            if ((is_int($recordId) || is_string($recordId)) && (int)$recordId === $id) {
                return $row;
            }
        }
        $this->fail('Queue row ' . $id . ' was not fetched.');
    }

    private function insertRow(string $jobId, string $direction, FaxResult $result, int $second = 0): int
    {
        $details = new \stdClass();
        $details->JobId = $jobId;
        $details->TransactionType = $direction === 'outbound' ? 1 : 0;
        $details->CalledNumber = '5551234567';
        $details->CallingNumber = '5557654321';
        $details->Tag = 'refresh-test';
        $details->FaxResult = $result->value;
        $details->FaxResultText = $result->label();
        $details->SentOn = '2001-02-03T12:00:00-05:00';
        $details->CompletedOn = '';
        $details->PagesDelivered = 0;
        $details->RemoteId = '';
        $details->FaxImage = 'sent-image-bytes';
        $details->DocumentParams = new \stdClass();
        $details->DocumentParams->Name = 'letter.pdf';
        $details->DocumentParams->Type = 'application/pdf';
        $details->DocumentParams->Length = strlen($details->FaxImage);

        return (int)QueryUtils::sqlInsert(
            'INSERT INTO `oe_faxsms_queue` (`account`, `job_id`, `receive_date`, `deleted`, `direction`, `details_json`) VALUES (?, ?, ?, 0, ?, ?)',
            [self::ACCOUNT, $jobId, sprintf('2001-02-03 12:00:%02d', $second), $direction, json_encode($details)]
        );
    }

    private function storedJson(int $id): string
    {
        $row = QueryUtils::querySingleRow('SELECT `details_json` FROM `oe_faxsms_queue` WHERE `id` = ?', [$id]);
        $this->assertIsArray($row);
        $this->assertIsString($row['details_json']);
        return $row['details_json'];
    }

    private function storedDetails(int $id): \stdClass
    {
        $details = json_decode($this->storedJson($id));
        $this->assertInstanceOf(\stdClass::class, $details);
        return $details;
    }

    private function cleanUp(): void
    {
        QueryUtils::sqlStatementThrowException('DELETE FROM `oe_faxsms_queue` WHERE `account` = ?', [self::ACCOUNT]);
    }

    private static function root(): string
    {
        return dirname(__DIR__, 5);
    }
}
