<?php

namespace App\Http\Resources;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Shared shape for the simple academic catalog entities
 * (directions, subjects, academic years, groups, question categories).
 *
 * @mixin Model
 */
class CatalogResource extends JsonResource
{
    /**
     * @var list<string>
     */
    private const SINGLE_RELATIONS = ['direction', 'academicYear', 'subject'];

    /**
     * @var list<string>
     */
    private const COUNTS = ['enrollments_count', 'groups_count', 'questions_count', 'subjects_count'];

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $attributes = collect($this->resource->attributesToArray())
            ->except(['deleted_at', 'updated_at', ...self::COUNTS])
            ->all();

        foreach (self::SINGLE_RELATIONS as $relation) {
            if ($this->resource->relationLoaded($relation)) {
                $attributes[str($relation)->snake()->toString()] = $this->resource->getRelation($relation)?->only(['id', 'name']);
            }
        }

        if ($this->resource->relationLoaded('subjects')) {
            $attributes['subjects'] = $this->resource->getRelation('subjects')
                ->map(fn (Model $subject) => $subject->only(['id', 'name', 'code']))
                ->values();
        }

        foreach (self::COUNTS as $count) {
            if (array_key_exists($count, $this->resource->getAttributes())) {
                $attributes[$count] = (int) $this->resource->getAttribute($count);
            }
        }

        return $attributes;
    }
}
