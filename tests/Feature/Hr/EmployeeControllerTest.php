<?php

namespace Tests\Feature\Hr;

use App\Models\Department;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_hr_employee_filters_are_preserved_through_profile_and_modal_edit(): void
    {
        $hr = User::factory()->create(['user_type' => User::TYPE_HR]);
        $department = Department::query()->create(['name' => 'ASP']);
        $employee = Employee::query()->create([
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane.doe@example.com',
            'employment_type' => 'Admin Support Personnel',
            'employment_status' => 'regular',
            'position' => 'Asset Management Office',
            'department_id' => $department->id,
            'status' => 'active',
        ]);
        $filters = [
            'search' => 'Jane',
            'department_id' => (string) $department->id,
            'employee_class' => 'regular',
            'status' => 'active',
            'position' => 'Asset Management Office',
            'page' => '1',
        ];

        $this->withSession([
            'privacy_notice_acknowledged_version' => config('privacy.notice_version'),
        ])->actingAs($hr)
            ->get(route('employees.index', $filters))
            ->assertOk()
            ->assertSee(route('employees.profile', ['employee' => $employee->id] + $filters))
            ->assertSee('name="status"', false)
            ->assertSee('window.location.search', false);

        $this->get(route('employees.profile', ['employee' => $employee->id] + $filters))
            ->assertOk()
            ->assertSee(route('employees.index', $filters));

        $this->get(route('employees.edit', ['employee' => $employee] + $filters))
            ->assertOk()
            ->assertSee('novalidate', false);

        $this->put(route('employees.update', ['employee' => $employee] + $filters), [
            'employee_id' => $employee->employee_id,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane.doe@example.com',
            'employment_type' => 'Admin Support Personnel',
            'employment_status' => 'probationary',
            'position' => 'Asset Management Office',
            'department_id' => $department->id,
            'status' => 'active',
        ])->assertRedirect(route('employees.index', $filters));

        $this->get(route('employees.index', $filters))
            ->assertOk()
            ->assertDontSee('jane.doe@example.com');
    }

    public function test_status_list_filter_does_not_invalidate_employee_update(): void
    {
        $hr = User::factory()->create(['user_type' => User::TYPE_HR]);
        $department = Department::query()->create(['name' => 'ASP']);
        $employee = Employee::query()->create([
            'first_name' => 'Taylor',
            'last_name' => 'Staff',
            'email' => 'taylor.staff@example.com',
            'employment_type' => 'Admin Support Personnel',
            'employment_status' => 'regular',
            'position' => 'Asset Management Office',
            'department_id' => $department->id,
            'status' => 'active',
        ]);
        $filters = ['status' => 'all'];

        $this->withSession([
            'privacy_notice_acknowledged_version' => config('privacy.notice_version'),
        ])->actingAs($hr)
            ->put(route('employees.update', ['employee' => $employee] + $filters), [
                'employee_id' => $employee->employee_id,
                'first_name' => 'Taylor',
                'last_name' => 'Staff',
                'email' => 'taylor.staff@example.com',
                'employment_type' => 'Admin Support Personnel',
                'employment_status' => 'regular',
                'position' => 'Asset Management Office',
                'department_id' => $department->id,
            ])
            ->assertRedirect(route('employees.index', $filters));

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'status' => 'active',
        ]);
    }

    public function test_hr_employee_edit_keeps_legacy_faculty_department_and_position_selected(): void
    {
        $hr = User::factory()->create(['user_type' => User::TYPE_HR]);
        $department = Department::query()->create(['name' => 'Legacy School']);
        $employee = Employee::query()->create([
            'first_name' => 'Alex',
            'last_name' => 'Faculty',
            'email' => 'alex.faculty@example.com',
            'employment_type' => 'Faculty',
            'employment_status' => 'regular',
            'position' => 'Instructor',
            'ranking' => 'Instructor 1',
            'department_id' => $department->id,
            'status' => 'active',
        ]);

        $this->withSession([
            'privacy_notice_acknowledged_version' => config('privacy.notice_version'),
        ])->actingAs($hr)
            ->get(route('employees.edit', $employee))
            ->assertOk()
            ->assertSee('value="'.$department->id.'" selected', false)
            ->assertSee('value="Instructor" data-employment-category="faculty" selected', false);

        $this->put(route('employees.update', $employee), [
            'employee_id' => $employee->employee_id,
            'first_name' => 'Alex',
            'last_name' => 'Faculty',
            'email' => 'alex.faculty@example.com',
            'employment_type' => 'Faculty',
            'employment_status' => 'regular',
            'position' => 'Instructor',
            'ranking' => 'Instructor 1',
            'department_id' => $department->id,
            'status' => 'active',
        ])->assertRedirect(route('employees.index'));

        $this->assertDatabaseHas('employees', [
            'id' => $employee->id,
            'department_id' => $department->id,
        ]);
    }

    public function test_hr_employee_edit_shows_validation_errors_when_update_is_rejected(): void
    {
        $hr = User::factory()->create(['user_type' => User::TYPE_HR]);
        $department = Department::query()->create(['name' => 'SAHS - School of Allied Health and Sciences']);
        $employee = Employee::query()->create([
            'first_name' => 'Alex',
            'last_name' => 'Faculty',
            'email' => 'alex.faculty@example.com',
            'employment_type' => 'Faculty',
            'employment_status' => 'regular',
            'position' => 'Instructor',
            'ranking' => 'Instructor 1',
            'department_id' => $department->id,
            'status' => 'active',
        ]);

        $response = $this->withSession([
            'privacy_notice_acknowledged_version' => config('privacy.notice_version'),
        ])->actingAs($hr)
            ->from(route('employees.edit', $employee))
            ->followingRedirects()
            ->put(route('employees.update', $employee), [
                'employee_id' => $employee->employee_id,
                'first_name' => 'Alex',
                'last_name' => 'Faculty',
                'email' => 'alex.faculty@example.com',
                'employment_type' => 'Faculty',
                'employment_status' => 'regular',
                'position' => 'Instructor',
                'department_id' => $department->id,
            ]);

        $response->assertOk()
            ->assertSee('The employee could not be saved.')
            ->assertSee('The level field is required.');
    }

    public function test_timekeeping_filters_require_explicit_submission_and_follow_dtr_navigation(): void
    {
        $hr = User::factory()->create(['user_type' => User::TYPE_HR]);
        $department = Department::query()->create(['name' => 'Timekeeping Test']);
        $employee = Employee::query()->create([
            'first_name' => 'Sam',
            'last_name' => 'Staff',
            'email' => 'sam.staff@example.com',
            'employment_type' => 'Faculty',
            'employment_status' => 'regular',
            'position' => 'Instructor',
            'department_id' => $department->id,
            'status' => 'active',
        ]);
        $filters = [
            'search' => 'Sam',
            'department_id' => (string) $department->id,
            'employee_class' => 'all',
            'attendance_range' => 'month',
            'month' => (string) now()->month,
            'year' => (string) now()->year,
        ];

        $this->withSession([
            'privacy_notice_acknowledged_version' => config('privacy.notice_version'),
        ])->actingAs($hr)
            ->get(route('timekeeping.index', $filters))
            ->assertOk()
            ->assertSee('Filter')
            ->assertSee(route('timekeeping.dtr', ['employee' => $employee->id]), false)
            ->assertSee('search=Sam', false)
            ->assertSee('department_id='.$department->id, false);
    }
}
