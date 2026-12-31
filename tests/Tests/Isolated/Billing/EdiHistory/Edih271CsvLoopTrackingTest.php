<?php

/**
 * Isolated regression test for 270/271 CSV loop tracking (#15796).
 *
 * edih_271_csv_data() gated the TRN trace number with an assignment
 * (`$loopid = '2000C' || ...`) instead of a comparison. That always took
 * the branch and left $loopid as boolean true until the next HL segment,
 * so later NM1/AAA segments in the same loop matched the 2000A (payer)
 * arm. The DTP date arms also tested 2100C/2110C/2100D/2110D, loop ids
 * this function never assigns (it only tracks the HL level: 2000A-D), so
 * they only executed through that same corruption.
 *
 * The fixture is invented: fake names, fake identifiers, no patient data.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Billing\EdiHistory;

use PHPUnit\Framework\TestCase;

final class Edih271CsvLoopTrackingTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once __DIR__ . '/../../../../../library/edihistory/edih_csv_inc.php';
        require_once __DIR__ . '/../../../../../library/edihistory/edih_csv_parse.php';
    }

    /**
     * Run edih_271_csv_data() over one synthetic 271 transaction and return
     * its single claim row.
     *
     * @param list<string> $segments Segments between ST and SE, BHT first.
     * @return array<string, mixed>
     */
    private function claimRow(array $segments): array
    {
        $x12 = new class ($segments) {
            /** @param list<string> $segments */
            public function __construct(private array $segments)
            {
            }

            /** @return array{e: string, s: string} */
            public function edih_delimiters(): array
            {
                return ['e' => '*', 's' => '~'];
            }

            public function edih_filename(): string
            {
                return 'synthetic-271.edi';
            }

            /** @return list<string> */
            public function edih_segments(): array
            {
                return $this->segments;
            }

            /** @return array<string, mixed> */
            public function edih_envelopes(): array
            {
                return [
                    'ISA' => ['000000001' => ['date' => '20260101', 'receiver' => 'RECEIVERTEST']],
                    'GS' => [['icn' => '000000001', 'date' => '20260101']],
                    'ST' => [[
                        'icn' => '000000001',
                        'start' => 0,
                        'count' => count($this->segments),
                        'stn' => '0001',
                    ]],
                ];
            }

            public function edih_type(): string
            {
                return 'HB';
            }
        };

        $result = edih_271_csv_data($x12);

        self::assertArrayHasKey('000000001', $result);
        $envelope = $result['000000001'];
        self::assertIsArray($envelope);
        self::assertArrayHasKey('claim', $envelope);
        $claims = $envelope['claim'];
        self::assertIsArray($claims);
        self::assertCount(1, $claims);
        $claim = $claims[0] ?? null;
        self::assertIsArray($claim);

        $row = [];
        foreach ($claim as $key => $value) {
            self::assertIsString($key);
            $row[$key] = $value;
        }

        return $row;
    }

    public function testTrnOutsideSubscriberLoopDoesNotSetTraceOrCorruptLaterSegments(): void
    {
        $claim = $this->claimRow([
            'BHT*0022*11*REFTEST*20260101*1200',
            'HL*1**20*1',              // 2000A info source (payer)
            'NM1*PR*2*PAYERTEST*****PI*99999',
            'TRN*2*PAYER-TRACE',
            'HL*2*1*21*1',             // 2000B info receiver
            'NM1*1P*2*CLINICTEST*****XX*1234567890',
            'TRN*2*RECEIVER-TRACE',
            'HL*3*2*22*0',             // 2000C subscriber
            'TRN*2*SUBSCRIBER-TRACE',
            'NM1*IL*1*DOE*JOHN*****MI*000000001',
            'AAA*N**42*C',
            'DTP*291*D8*20260202',
        ]);

        self::assertSame('SUBSCRIBER-TRACE', $claim['Trace']);
        self::assertSame('PAYERTEST', $claim['Payer'], 'NM1 after TRN in 2000C must not overwrite Payer');
        self::assertSame('DOE, JOHN', $claim['PtName']);
        self::assertSame('R Sbr 42', $claim['Status'], 'AAA after TRN in 2000C must be labelled Sbr, not Src');
        self::assertSame('20260202', $claim['RspDate']);
    }

    public function testTrnInPayerLoopAloneLeavesTraceEmpty(): void
    {
        $claim = $this->claimRow([
            'BHT*0022*11*REFTEST*20260101*1200',
            'HL*1**20*1',
            'NM1*PR*2*PAYERTEST*****PI*99999',
            'TRN*2*PAYER-TRACE',
            'HL*2*1*21*0',
            'AAA*N**42*C',
        ]);

        self::assertSame('', $claim['Trace']);
        self::assertSame('R Rcv 42', $claim['Status']);
    }

    public function testDependentTraceAndDateAreRecorded(): void
    {
        $claim = $this->claimRow([
            'BHT*0022*11*REFTEST*20260101*1200',
            'HL*1**20*1',
            'NM1*PR*2*PAYERTEST*****PI*99999',
            'HL*2*1*21*1',
            'NM1*1P*2*CLINICTEST*****XX*1234567890',
            'HL*3*2*22*1',
            'NM1*IL*1*DOE*JOHN*****MI*000000001',
            'HL*4*3*23*0',             // 2000D dependent
            'NM1*03*1*DOE*JANE****MI*000000002',
            'TRN*2*DEPENDENT-TRACE',
            'DTP*291*D8*20260303',
        ]);

        self::assertSame('DEPENDENT-TRACE', $claim['Trace']);
        self::assertSame('DOE, JANE', $claim['PtName']);
        self::assertSame('20260303', $claim['RspDate']);
    }

    public function testDtpBeforeTrnStillRecordsResponseDate(): void
    {
        $claim = $this->claimRow([
            'BHT*0022*11*REFTEST*20260101*1200',
            'HL*1**20*1',
            'NM1*PR*2*PAYERTEST*****PI*99999',
            'HL*2*1*21*1',
            'NM1*1P*2*CLINICTEST*****XX*1234567890',
            'HL*3*2*22*0',
            'NM1*IL*1*DOE*JOHN*****MI*000000001',
            'DTP*291*D8*20260202',
            'TRN*2*SUBSCRIBER-TRACE',
        ]);

        self::assertSame('20260202', $claim['RspDate'], 'DTP in 2000C must not depend on a preceding TRN');
        self::assertSame('SUBSCRIBER-TRACE', $claim['Trace']);
    }
}
