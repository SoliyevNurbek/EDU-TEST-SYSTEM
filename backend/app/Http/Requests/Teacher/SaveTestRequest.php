<?php

namespace App\Http\Requests\Teacher;

use App\Http\Requests\Concerns\InteractsWithTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveTestRequest extends FormRequest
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
        return [
            'subject_id' => ['required', 'integer', Rule::in($this->user()->taughtSubjectIds())],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'type' => ['required', Rule::in(['weekly', 'monthly', 'midterm', 'final', 'practice'])],
            'question_count' => ['required', 'integer', 'between:1,500'],
            'duration_minutes' => ['required', 'integer', 'between:1,600'],
            'attempt_limit' => ['required', 'integer', 'between:1,20'],
            'pass_percentage' => ['required', 'integer', 'between:0,100'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'],
            'randomize_questions' => ['required', 'boolean'],
            'randomize_options' => ['required', 'boolean'],
            'show_results' => ['required', 'boolean'],
            'question_ids' => ['sometimes', 'array', 'max:500'],
            'question_ids.*' => ['integer', 'distinct', $this->tenantExists('questions')->where('subject_id', $this->integer('subject_id'))->whereNull('deleted_at')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subject_id.in' => 'You are not assigned to this subject.',
            'question_ids.*.exists' => 'Every question must belong to the selected subject.',
        ];
    }
}
