<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Concerns\InteractsWithTenant;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Validates a student or teacher account created or edited by an institution admin.
 */
class SaveMemberRequest extends FormRequest
{
    use InteractsWithTenant;

    public function authorize(): bool
    {
        return $this->user()?->institution_id !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $member = $this->route('student') ?? $this->route('teacher');
        $ignoreId = $member instanceof User ? $member->id : null;
        $isStudent = str_starts_with((string) $this->route()?->getName(), 'admin.students.');

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($ignoreId)],
            'student_number' => [$isStudent ? 'required' : 'nullable', 'string', 'max:64', Rule::unique('users', 'student_number')->ignore($ignoreId)],
            'phone' => ['nullable', 'string', 'max:32'],
            'status' => ['sometimes', Rule::in(['active', 'disabled'])],
            'password' => [$ignoreId === null ? 'required' : 'nullable', 'string', Password::defaults()],
            'group_id' => ['nullable', 'integer', $this->tenantExists('groups')],
        ];
    }
}
