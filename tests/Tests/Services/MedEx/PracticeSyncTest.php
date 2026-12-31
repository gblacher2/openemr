<?php

/**
 * Tests that MedEx Practice::sync() marks queued messages DONE/SCHEDULED.
 *
 * The status UPDATEs must bind msg_uid from the medex_outgoing row; binding
 * it from a calendar row (which has no msg_uid column) made both UPDATEs
 * match zero rows.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Services\MedEx;

use MedExApi\Practice;
use OpenEMR\Common\Database\QueryUtils;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

// API.php calls error_reporting(0) when loaded; don't let that leak into the rest of the suite.
$errorReportingLevel = error_reporting();
require_once __DIR__ . '/../../../../library/MedEx/API.php';
error_reporting($errorReportingLevel);

final class PracticeSyncTest extends TestCase
{
    private const TEST_PID = 9916522;

    // msg_pc_eid is varchar(11), so the pid embedded in a 'recall_<pid>' value
    // can be at most four digits.
    private const RECALL_PID = 9165;

    /** @var list<int> */
    private array $eventIds = [];

    /** @var list<int> */
    private array $messageIds = [];

    protected function tearDown(): void
    {
        foreach ($this->messageIds as $msgUid) {
            QueryUtils::sqlStatementThrowException('DELETE FROM medex_outgoing WHERE msg_uid = ?', [$msgUid]);
        }
        foreach ($this->eventIds as $eid) {
            QueryUtils::sqlStatementThrowException(
                'DELETE FROM openemr_postcalendar_events WHERE pc_eid = ?',
                [$eid]
            );
        }
        $this->messageIds = [];
        $this->eventIds = [];
    }

    #[Test]
    public function syncMarksWithdrawnAndScheduledMessages(): void
    {
        // Queued reminder for an appointment staff already completed ('*').
        $doneEventId = $this->addAppointment(self::TEST_PID, '*', 0);
        $doneMsgUid = $this->addOutgoing((string) $doneEventId, 'To Send');

        // Recall for a patient who already has a future appointment. Recall
        // rows carry the acting user id in msg_reply, not 'To Send'.
        $futureEventId = $this->addAppointment(self::RECALL_PID, '-', 7);
        $recallMsgUid = $this->addOutgoing('recall_' . self::RECALL_PID, '1');

        $this->practice()->sync('test-token');

        $this->assertSame('DONE', $this->msgReply($doneMsgUid));
        $this->assertSame('SCHEDULED', $this->msgReply($recallMsgUid));
        $this->assertSame((string) $futureEventId, (string) QueryUtils::fetchSingleValue(
            'SELECT msg_extra_text FROM medex_outgoing WHERE msg_uid = ?',
            'msg_extra_text',
            [$recallMsgUid]
        ));
    }

    private function practice(): Practice
    {
        $curl = new class {
            public function setUrl(string $url): void
            {
            }

            /** @param mixed $data */
            public function setData($data): void
            {
            }

            public function makeRequest(): void
            {
            }

            /** @return array{messages: list<never>} */
            public function getResponse(): array
            {
                return ['messages' => []];
            }
        };

        $medEx = new class ($curl) {
            public mixed $callback = null;

            public function __construct(public object $curl)
            {
            }

            /** @param array<string, mixed> $params */
            public function getUrl(string $method, array $params = []): string
            {
                return 'https://example.invalid/' . $method;
            }
        };

        return new Practice($medEx);
    }

    private function addAppointment(int $pid, string $status, int $daysFromToday): int
    {
        $eventDate = (new \DateTimeImmutable())->modify("+$daysFromToday days")->format('Y-m-d');
        $eid = (int) QueryUtils::sqlInsert(
            <<<'SQL'
                INSERT INTO openemr_postcalendar_events (
                    pc_pid, pc_apptstatus, pc_eventdate, pc_starttime, pc_multiple
                )
                VALUES (?, ?, ?, '09:00:00', 0)
                SQL,
            [$pid, $status, $eventDate]
        );
        $this->eventIds[] = $eid;
        return $eid;
    }

    private function addOutgoing(string $pcEid, string $reply): int
    {
        $msgUid = (int) QueryUtils::sqlInsert(
            <<<'SQL'
                INSERT INTO medex_outgoing (msg_pid, msg_pc_eid, msg_type, msg_reply)
                VALUES (?, ?, 'SMS', ?)
                SQL,
            [self::TEST_PID, $pcEid, $reply]
        );
        $this->messageIds[] = $msgUid;
        return $msgUid;
    }

    private function msgReply(int $msgUid): mixed
    {
        return QueryUtils::fetchSingleValue(
            'SELECT msg_reply FROM medex_outgoing WHERE msg_uid = ?',
            'msg_reply',
            [$msgUid]
        );
    }
}
