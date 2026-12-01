<?php

namespace App\Services;

use App\Models\Employee;
use Illuminate\Support\Collection;

/**
 * Matches an uploaded attendance/leave row to a registered employee, entirely
 * in memory. Match priority:
 *   1. Exact employee_id
 *   2. Employee ID without dashes ("23-8061" == "238061")
 *   3. Name: "Lastname, Firstname" or "Firstname Lastname"
 */
class EmployeeRecordMatcher
{
    private Collection $employees;

    private Collection $byExactId;

    /** @var array<string, Employee> */
    private array $byNormalizedId = [];

    /** @var array<string, array<int, Employee>> */
    private array $byNameIndex = [];

    public function __construct(Collection $employees)
    {
        $this->employees = $employees;
        $this->byExactId = $employees->keyBy('employee_id');

        foreach ($employees as $employee) {
            $this->byNormalizedId[Employee::normalizeEmployeeId($employee->employee_id)] = $employee;
            $this->byNameIndex[mb_strtolower(trim((string) $employee->last_name))][] = $employee;
        }
    }

    /**
     * @param  array{employee_id?:?string, name?:?string}  $record
     */
    public function match(array $record): ?Employee
    {
        return self::find($record, $this->byExactId, $this->byNormalizedId, $this->byNameIndex);
    }

    /**
     * Match an ASP DTR name without consulting the PDF's employee ID.
     *
     * @param  array{employee_id?:?string, name?:?string}  $record
     */
    public function matchAspByName(array $record): ?Employee
    {
        if (empty($record['name'])) {
            return null;
        }

        $matches = $this->employees
            ->filter(fn (Employee $employee): bool => $this->isAspEmployee($employee))
            ->filter(fn (Employee $employee): bool => $this->matchesName($record['name'], $employee))
            ->values();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function isAspEmployee(Employee $employee): bool
    {
        return strcasecmp(trim((string) $employee->employment_type), 'Admin Support Personnel') === 0
            || strcasecmp(trim((string) $employee->department?->name), 'ASP') === 0;
    }

    private function matchesName(string $name, Employee $employee): bool
    {
        $name = trim($name);
        $storedName = trim($employee->first_name.' '.$employee->last_name);

        if ($this->normalizeName($name) === $this->normalizeName($storedName)) {
            return true;
        }

        if (str_contains($name, ',')) {
            [$lastName, $firstNames] = array_map('trim', explode(',', $name, 2));
        } else {
            $parts = preg_split('/\s+/', $name);
            $lastName = (string) end($parts);
            $firstNames = (string) reset($parts);
        }

        $firstName = (string) (preg_split('/\s+/', trim($firstNames))[0] ?? '');

        return $this->normalizeName($lastName) === $this->normalizeName($employee->last_name)
            && str_starts_with($this->normalizeName($employee->first_name), $this->normalizeName($firstName));
    }

    private function normalizeName(string $name): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower(trim($name))) ?? '';
    }

    /**
     * @param  array{employee_id?:?string, name?:?string}  $record
     * @param  array<string, Employee>  $byNormalizedId
     * @param  array<string, array<int, Employee>>  $byNameIndex
     */
    public static function find(array $record, Collection $byExactId, array $byNormalizedId, array $byNameIndex): ?Employee
    {
        if (! empty($record['employee_id'])) {
            $exactId = trim($record['employee_id']);

            if ($byExactId->has($exactId)) {
                return $byExactId->get($exactId);
            }

            $normalizedId = Employee::normalizeEmployeeId($exactId);

            if (isset($byNormalizedId[$normalizedId])) {
                return $byNormalizedId[$normalizedId];
            }
        }

        if (empty($record['name'])) {
            return null;
        }

        $name = trim($record['name']);

        if (str_contains($name, ',')) {
            [$last, $first] = array_map('trim', explode(',', $name, 2));
            $firstWord = trim(explode(' ', $first)[0] ?? $first);
            $lastKey = mb_strtolower($last);

            foreach ($byNameIndex[$lastKey] ?? [] as $employee) {
                if (str_starts_with(mb_strtolower($employee->first_name), mb_strtolower($firstWord))) {
                    return $employee;
                }
            }

            return null;
        }

        $parts = preg_split('/\s+/', $name);

        if (count($parts) >= 2) {
            $firstName = mb_strtolower($parts[0]);
            $lastName = mb_strtolower(end($parts));

            foreach ($byNameIndex[$lastName] ?? [] as $employee) {
                if (mb_strtolower($employee->first_name) === $firstName) {
                    return $employee;
                }
            }
        }

        return null;
    }
}
