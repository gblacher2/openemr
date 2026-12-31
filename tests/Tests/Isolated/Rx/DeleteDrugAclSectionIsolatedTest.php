<?php

/**
 * Regression test for the ACL section checked by library/deletedrug.php.
 *
 * The script is procedural and needs a session and a database to run, so this
 * test reads its tokens instead: the permission check must name the
 * "patients" section (plural), the only section that defines the "rx"
 * value. Checking a nonexistent "patient" section denied every
 * non-superuser, so prescription deletion silently did nothing for them.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @copyright Copyright (c) 2026 OpenEMR Foundation
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Rx;

use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[Group('isolated')]
final class DeleteDrugAclSectionIsolatedTest extends TestCase
{
    #[Test]
    public function deleteDrugChecksThePatientsRxWriteAcl(): void
    {
        $source = file_get_contents(__DIR__ . '/../../../../library/deletedrug.php');
        self::assertIsString($source, 'library/deletedrug.php is readable');

        $tokens = array_values(array_filter(
            \PhpToken::tokenize($source),
            static fn(\PhpToken $token): bool => !$token->isIgnorable(),
        ));

        $calls = [];
        foreach ($tokens as $i => $token) {
            if (!$token->is(T_STRING) || $token->text !== 'aclCheckCore') {
                continue;
            }
            $arguments = [];
            for ($j = $i + 1; isset($tokens[$j]) && $tokens[$j]->text !== ')'; $j++) {
                if ($tokens[$j]->is(T_CONSTANT_ENCAPSED_STRING)) {
                    $arguments[] = trim($tokens[$j]->text, "'\"");
                }
            }
            $calls[] = $arguments;
        }

        self::assertSame([['patients', 'rx', '', 'write']], $calls);
    }
}
