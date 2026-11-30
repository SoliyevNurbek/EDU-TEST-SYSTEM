<?php

namespace App\Http\Requests\Teacher;

use App\Enums\QuestionType;
use App\Http\Requests\Concerns\InteractsWithTenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SaveQuestionRequest extends FormRequest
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
            'category_id' => ['nullable', 'integer', $this->tenantExists('question_categories')->where('subject_id', $this->integer('subject_id'))],
            'prompt' => ['required', 'string', 'max:5000'],
            'type' => ['required', Rule::in(QuestionType::values())],
            'difficulty' => ['required', Rule::in(['easy', 'medium', 'hard'])],
            'points' => ['required', 'integer', 'between:1,100'],
            'explanation' => ['nullable', 'string', 'max:5000'],
            'options' => ['required', 'array', 'min:2', 'max:10'],
            'options.*.text' => ['required', 'string', 'max:1000'],
            'options.*.is_correct' => ['required', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['subject_id.in' => 'You are not assigned to this subject.'];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $options = collect($this->input('options', []));
            $correct = $options->filter(fn ($option) => filter_var($option['is_correct'] ?? false, FILTER_VALIDATE_BOOLEAN))->count();
            $type = QuestionType::tryFrom((string) $this->input('type'));

            if ($correct === 0) {
                $validator->errors()->add('options', 'Mark at least one option as correct.');
            }

            if ($type !== null && ! $type->allowsMultipleAnswers() && $correct > 1) {
                $validator->errors()->add('options', 'Only one option can be correct for this question type.');
            }

            if ($type === QuestionType::TrueFalse && $options->count() !== 2) {
                $validator->errors()->add('options', 'True/false questions need exactly two options.');
            }
        }];
    }
}
