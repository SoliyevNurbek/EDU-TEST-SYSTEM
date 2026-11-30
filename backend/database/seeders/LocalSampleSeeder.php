<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\AcademicYear;
use App\Models\Direction;
use App\Models\Group;
use App\Models\Institution;
use App\Models\Question;
use App\Models\Subject;
use App\Models\SubscriptionPlan;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\MemberService;
use Illuminate\Database\Seeder;

/**
 * Local-development sample institution so the SPA can be exercised end to end.
 * Only run by DatabaseSeeder when APP_ENV=local; never in production.
 * All sample accounts use the password "password".
 */
class LocalSampleSeeder extends Seeder
{
    public function run(MemberService $members): void
    {
        if (Institution::query()->where('code', 'SAMPLE')->exists()) {
            return;
        }

        $institution = Institution::query()->create(['name' => 'Sample College', 'code' => 'SAMPLE', 'status' => 'active']);
        $institution->settings()->create(['settings' => []]);
        $institution->subscriptions()->create([
            'subscription_plan_id' => SubscriptionPlan::query()->where('code', 'premium')->value('id'),
            'status' => 'active',
            'starts_at' => now()->subDay()->toDateString(),
        ]);

        $year = AcademicYear::query()->create(['institution_id' => $institution->id, 'name' => now()->year.'-'.(now()->year + 1), 'starts_at' => now()->startOfYear(), 'ends_at' => now()->endOfYear()->addMonths(6), 'is_current' => true]);
        $direction = Direction::query()->create(['institution_id' => $institution->id, 'name' => 'Exact sciences', 'code' => 'EXACT']);
        $subject = Subject::query()->create(['institution_id' => $institution->id, 'name' => 'Mathematics', 'code' => 'MATH']);
        $direction->subjects()->attach($subject->id, ['institution_id' => $institution->id]);
        $group = Group::query()->create(['institution_id' => $institution->id, 'direction_id' => $direction->id, 'academic_year_id' => $year->id, 'name' => 'M-101']);

        $members->create($institution->id, UserRole::Admin, ['name' => 'Sample Admin', 'email' => 'admin@sample.test', 'password' => 'password']);
        $teacher = $members->create($institution->id, UserRole::Teacher, ['name' => 'Sample Teacher', 'email' => 'teacher@sample.test', 'password' => 'password']);
        TeacherAssignment::query()->create(['institution_id' => $institution->id, 'teacher_id' => $teacher->id, 'subject_id' => $subject->id, 'group_id' => $group->id]);
        $members->create($institution->id, UserRole::Student, ['name' => 'Sample Student', 'email' => 'student@sample.test', 'student_number' => 'ST000001', 'password' => 'password', 'group_id' => $group->id]);

        Question::factory()->count(10)->withOptions()->create([
            'institution_id' => $institution->id,
            'subject_id' => $subject->id,
            'created_by' => $teacher->id,
        ]);

        if (! User::query()->role(UserRole::Superadmin->value)->exists()) {
            User::query()->create(['name' => 'Local Superadmin', 'email' => 'superadmin@sample.test', 'password' => 'password', 'status' => 'active'])
                ->assignRole(UserRole::Superadmin->value);
        }
    }
}
