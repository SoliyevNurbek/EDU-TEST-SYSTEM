<?php

namespace App\Services\Imports;

use App\Jobs\ProcessDataImport;
use App\Models\DataImport;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PlanLimits;
use App\Support\Spreadsheet\Xlsx;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Spreadsheet imports. Every row is validated (rules, references, duplicates
 * inside the file and in the database, plan limits) before anything is written;
 * a file with any invalid row writes nothing. Files above SYNC_ROW_LIMIT rows
 * are processed by a queued job and polled through the DataImport record.
 */
class ImportService
{
    public const SYNC_ROW_LIMIT = 300;

    /**
     * @var array<string, class-string<Importer>>
     */
    public const TYPES = [
        'students' => StudentImporter::class,
        'teachers' => TeacherImporter::class,
        'groups' => GroupImporter::class,
        'questions' => QuestionImporter::class,
    ];

    public function __construct(private PlanLimits $limits, private AuditLogger $audit) {}

    public function importer(string $type): Importer
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        return app(self::TYPES[$type]);
    }

    public function template(string $type): StreamedResponse
    {
        $columns = $this->importer($type)->columns();

        return Xlsx::download("{$type}-template.xlsx", $type, array_keys($columns), [array_values($columns)]);
    }

    /**
     * Stores the upload privately and runs it now (small files) or queues it.
     */
    public function start(string $type, UploadedFile $file, User $actor): DataImport
    {
        $this->importer($type);
        $extension = strtolower($file->getClientOriginalExtension()) === 'csv' ? 'csv' : 'xlsx';
        $path = $file->storeAs('imports/'.$actor->institution_id, Str::uuid().'.'.$extension, 'local');

        $import = DataImport::query()->create([
            'institution_id' => $actor->institution_id,
            'user_id' => $actor->id,
            'type' => $type,
            'status' => 'pending',
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'file_path' => $path,
        ]);

        $rows = Xlsx::read(Storage::disk('local')->path($path), $extension)['rows'];

        if (count($rows) > self::SYNC_ROW_LIMIT) {
            $import->update(['status' => 'queued', 'total_rows' => count($rows)]);
            ProcessDataImport::dispatch($import->id);

            return $import;
        }

        return $this->process($import, $actor);
    }

    public function process(DataImport $import, User $actor): DataImport
    {
        $import->update(['status' => 'processing']);
        $disk = Storage::disk('local');

        try {
            $sheet = Xlsx::read($disk->path($import->file_path), pathinfo($import->file_path, PATHINFO_EXTENSION));
            $importer = $this->importer($import->type);
            [$prepared, $errors] = $this->validate($importer, $sheet, $actor);

            if ($errors === [] && $prepared === []) {
                $errors[] = ['line' => 0, 'errors' => ['The file contains no data rows.']];
            }

            if ($errors === []) {
                DB::transaction(function () use ($importer, $prepared, $actor) {
                    if ($importer->limitedResource() !== null) {
                        $this->limits->ensureCanAdd((int) $actor->institution_id, $importer->limitedResource(), count($prepared));
                    }

                    foreach ($prepared as $data) {
                        $importer->create($data, $actor);
                    }
                });
            }

            $import->update([
                'status' => $errors === [] ? 'completed' : 'failed',
                'total_rows' => count($sheet['rows']),
                'created_rows' => $errors === [] ? count($prepared) : 0,
                'errors' => $errors,
                'finished_at' => now(),
            ]);
        } catch (ValidationException $exception) {
            $import->update(['status' => 'failed', 'errors' => [['line' => 0, 'errors' => $exception->validator->errors()->all()]], 'finished_at' => now()]);
        } catch (Throwable $exception) {
            report($exception);
            $import->update(['status' => 'failed', 'errors' => [['line' => 0, 'errors' => ['The file could not be processed. Check that it is a valid .xlsx file.']]], 'finished_at' => now()]);
        } finally {
            $disk->delete($import->file_path);
            $import->update(['file_path' => null]);
        }

        $this->audit->record('import.'.$import->type, $import, ['status' => $import->status, 'created' => $import->created_rows], $actor);

        return $import->refresh();
    }

    /**
     * @param  array{header: list<string>, rows: array<int, array<string, string|null>>}  $sheet
     * @return array{0: list<array<string, mixed>>, 1: list<array{line: int, errors: list<string>}>}
     */
    private function validate(Importer $importer, array $sheet, User $actor): array
    {
        $missing = array_diff(
            array_map(fn ($header) => rtrim($header, '*'), array_filter(array_keys($importer->columns()), fn ($header) => str_ends_with($header, '*'))),
            $sheet['header'],
        );

        if ($missing !== []) {
            return [[], [['line' => 1, 'errors' => ['Missing required column(s): '.implode(', ', $missing).'. Download the template.']]]];
        }

        $rules = $importer->rules($actor);
        $seen = [];
        $prepared = [];
        $errors = [];

        foreach ($sheet['rows'] as $line => $row) {
            $row = array_intersect_key($row, array_flip($importer->headerKeys())) + array_fill_keys($importer->headerKeys(), null);
            $row = $importer->normalize($row);

            $rowErrors = Validator::make($row, $rules)->errors()->all();

            foreach ($importer->uniqueInFile() as $column) {
                $key = mb_strtolower((string) $row[$column]);
                if ($key !== '' && isset($seen[$column][$key])) {
                    $rowErrors[] = "Duplicate {$column} \"{$row[$column]}\" (also on line {$seen[$column][$key]}).";
                }
                $seen[$column][$key] ??= $line;
            }

            if ($rowErrors === []) {
                $resolved = $importer->resolve($row, $actor);
                $rowErrors = $resolved['errors'] ?? [];
                if ($rowErrors === []) {
                    $prepared[] = $resolved['data'];
                }
            }

            if ($rowErrors !== []) {
                $errors[] = ['line' => $line, 'errors' => array_values($rowErrors)];
            }
        }

        return [$prepared, $errors];
    }
}
