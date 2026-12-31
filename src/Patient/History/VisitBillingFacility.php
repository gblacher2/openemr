<?php

/**
 * The billing facility Visit History shows for each of a patient's visits.
 *
 * @package   OpenEMR
 * @link      https://www.open-emr.org
 * @author    Gabriel Blacher
 * @copyright Copyright (c) 2026 Gabriel Blacher
 * @license   https://github.com/openemr/openemr/blob/master/LICENSE GNU General Public License 3
 */

declare(strict_types=1);

namespace OpenEMR\Patient\History;

use OpenEMR\Common\Database\QueryUtils;

/**
 * A biller scanning Visit History for the visit that went out under the wrong
 * billing facility reads it here instead of opening each visit. One instance
 * serves the whole list: visits billed from the same facility read its name
 * once. A visit the user may not see (its sensitivity or its calendar
 * category) is not read at all.
 */
final class VisitBillingFacility
{
    /** @var \Closure(int): (string|false) */
    private \Closure $readName;

    /** @var array<int, string|false> facility id => its name, false when it has none to show */
    private array $names = [];

    /**
     * @param null|callable(int): (string|false) $readName reads a facility's name by id;
     *                                                     the stored name, when not given
     */
    public function __construct(?callable $readName = null)
    {
        $this->readName = $readName === null
            ? static fn(int $id): string|false => self::readStoredName($id)
            : \Closure::fromCallable($readName);
    }

    /**
     * The name to show for a visit's billing facility, or false when the user
     * may not see the visit, no billing facility is set, or its facility row
     * is gone or nameless.
     *
     * @param array<mixed> $row the visit's form_encounter row
     */
    public function nameForVisit(array $row, bool $hasAccess): string|false
    {
        if (!$hasAccess) {
            return false;
        }
        $id = self::facilityId($row['billing_facility'] ?? null);
        if ($id === null) {
            return false;
        }
        if (!array_key_exists($id, $this->names)) {
            $name = ($this->readName)($id);
            $this->names[$id] = $name === '' ? false : $name;
        }
        return $this->names[$id];
    }

    /**
     * The stored billing facility id: a positive int, stored as an int or as
     * digits. Anything else (0 for never set, null, text) is no facility.
     */
    private static function facilityId(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }
        if (is_string($value) && ctype_digit($value)) {
            $id = (int) $value;
            return $id > 0 ? $id : null;
        }
        return null;
    }

    private static function readStoredName(int $id): string|false
    {
        $sql = <<<'SQL'
            SELECT name FROM facility WHERE id = ?
            SQL;
        $name = QueryUtils::fetchSingleValue($sql, 'name', [$id]);
        return is_string($name) && $name !== '' ? $name : false;
    }
}
