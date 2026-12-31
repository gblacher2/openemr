<?php

/**
 * PatientService::findByPid() nullable-return contract tests.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Tests\Isolated\Services;

use OpenEMR\Services\PatientService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

final class PatientServiceFindByPidTest extends TestCase
{
    public function testFindByPidDeclaresNullableArrayReturn(): void
    {
        $method = new ReflectionMethod(PatientService::class, 'findByPid');
        $returnType = $method->getReturnType();

        self::assertInstanceOf(ReflectionNamedType::class, $returnType);
        self::assertSame('array', $returnType->getName());
        self::assertTrue($returnType->allowsNull());
        self::assertStringContainsString('@return ?PatientDataRow', (string) $method->getDocComment());
    }
}
