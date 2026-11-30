<?php

namespace App\Services\Imports;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\QuestionCategory;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Question bank import for teachers. Options are columns option_a … option_f and
 * "correct" lists the correct letters (e.g. "B" or "A,C").
 */
class QuestionImporter extends Importer
{
    private const LETTERS = ['a', 'b', 'c', 'd', 'e', 'f'];

    /**
     * @var array<string, int>|null
     */
    private ?array $subjects = null;

    public function columns(): array
    {
        return [
            'subject_code*' => 'MATH',
            'category' => 'Algebra',
            'prompt*' => '2 + 2 = ?',
            'type' => 'single_choice | multiple_choice | true_false',
            'difficulty' => 'easy | medium | hard',
            'points' => '1',
            'option_a*' => '3',
            'option_b*' => '4',
            'option_c' => '5',
            'option_d' => '6',
            'option_e' => '',
            'option_f' => '',
            'correct*' => 'B',
            'explanation' => '',
        ];
    }

    public function rules(User $actor): array
    {
        return [
            'subject_code' => ['required', 'string', 'max:32'],
            'category' => ['nullable', 'string', 'max:255'],
            'prompt' => ['required', 'string', 'max:5000'],
            'type' => ['nullable', Rule::in(QuestionType::values())],
            'difficulty' => ['nullable', Rule::in(['easy', 'medium', 'hard'])],
            'points' => ['nullable', 'integer', 'between:1,100'],
            'option_a' => ['required', 'string', 'max:1000'],
            'option_b' => ['required', 'string', 'max:1000'],
            'option_c' => ['nullable', 'string', 'max:1000'],
            'option_d' => ['nullable', 'string', 'max:1000'],
            'option_e' => ['nullable', 'string', 'max:1000'],
            'option_f' => ['nullable', 'string', 'max:1000'],
            'correct' => ['required', 'string', 'max:20'],
            'explanation' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function resolve(array $row, User $actor): array
    {
        $this->subjects ??= Subject::query()->whereIn('id', $actor->taughtSubjectIds())->pluck('id', 'code')
            ->mapWithKeys(fn ($id, $code) => [mb_strtoupper($code) => (int) $id])->all();

        $subjectId = $this->subjects[mb_strtoupper($row['subject_code'])] ?? null;

        if ($subjectId === null) {
            return ['errors' => ["Subject \"{$row['subject_code']}\" does not exist or is not assigned to you."]];
        }

        $options = [];
        foreach (self::LETTERS as $letter) {
            if (($row["option_$letter"] ?? null) !== null && $row["option_$letter"] !== '') {
                $options[$letter] = $row["option_$letter"];
            }
        }

        $correct = array_values(array_unique(array_filter(array_map(fn ($value) => strtolower(trim($value)), preg_split('/[\s,;]+/', $row['correct']) ?: []))));
        $type = QuestionType::tryFrom((string) ($row['type'] ?? '')) ?? (count($correct) > 1 ? QuestionType::MultipleChoice : QuestionType::SingleChoice);
        $errors = [];

        if (array_diff($correct, array_keys($options)) !== [] || $correct === []) {
            $errors[] = 'Column "correct" must list letters of filled options (e.g. B or A,C).';
        }
        if (! $type->allowsMultipleAnswers() && count($correct) > 1) {
            $errors[] = 'Only one correct option is allowed for this question type.';
        }
        if ($type === QuestionType::TrueFalse && count($options) !== 2) {
            $errors[] = 'True/false questions need exactly two options.';
        }

        if ($errors !== []) {
            return ['errors' => $errors];
        }

        return ['data' => [
            'subject_id' => $subjectId,
            'category' => $row['category'] ?? null,
            'prompt' => $row['prompt'],
            'type' => $type->value,
            'difficulty' => $row['difficulty'] ?? 'medium',
            'points' => (int) ($row['points'] ?? 1),
            'explanation' => $row['explanation'] ?? null,
            'options' => collect($options)->map(fn ($text, $letter) => ['text' => $text, 'is_correct' => in_array($letter, $correct, true)])->values()->all(),
        ]];
    }

    public function create(array $data, User $actor): void
    {
        $categoryId = null;

        if ($data['category']) {
            $categoryId = QuestionCategory::query()->firstOrCreate(
                ['institution_id' => $actor->institution_id, 'subject_id' => $data['subject_id'], 'name' => $data['category']],
            )->id;
        }

        $question = Question::query()->create([
            'institution_id' => $actor->institution_id,
            'subject_id' => $data['subject_id'],
            'category_id' => $categoryId,
            'created_by' => $actor->id,
            'prompt' => $data['prompt'],
            'type' => $data['type'],
            'difficulty' => $data['difficulty'],
            'points' => $data['points'],
            'explanation' => $data['explanation'],
        ]);

        foreach ($data['options'] as $index => $option) {
            $question->options()->create([...$option, 'institution_id' => $actor->institution_id, 'position' => $index + 1]);
        }
    }
}
