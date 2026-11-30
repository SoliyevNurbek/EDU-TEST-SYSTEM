<?php

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'institution_id', 'student_number', 'phone', 'status', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * Spatie roles are stored for the web guard; Sanctum authenticates through it.
     */
    protected string $guard_name = 'web';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(StudentEnrollment::class, 'student_id');
    }

    public function teacherAssignments(): HasMany
    {
        return $this->hasMany(TeacherAssignment::class, 'teacher_id');
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(TestAttempt::class, 'student_id');
    }

    public function results(): HasMany
    {
        return $this->hasMany(Result::class, 'student_id');
    }

    public function isSuperadmin(): bool
    {
        return $this->hasRole(UserRole::Superadmin->value);
    }

    public function primaryRole(): ?string
    {
        foreach (UserRole::values() as $role) {
            if ($this->hasRole($role)) {
                return $role;
            }
        }

        return null;
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /**
     * Restrict a user query to the given institution (users are not globally scoped
     * because authentication must resolve them before a tenant is known).
     */
    public function scopeForInstitution(Builder $query, int $institutionId): Builder
    {
        return $query->where('institution_id', $institutionId);
    }

    /**
     * IDs of active groups this student is enrolled in.
     *
     * @return list<int>
     */
    public function activeGroupIds(): array
    {
        return $this->enrollments()
            ->where('status', 'active')
            ->pluck('group_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * @return list<int>
     */
    public function taughtSubjectIds(): array
    {
        return $this->teacherAssignments()->pluck('subject_id')->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * @return list<int>
     */
    public function taughtGroupIds(): array
    {
        return $this->teacherAssignments()->whereNotNull('group_id')->pluck('group_id')->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    public function teachesSubject(int $subjectId): bool
    {
        return in_array($subjectId, $this->taughtSubjectIds(), true);
    }
}
