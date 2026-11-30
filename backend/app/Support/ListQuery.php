<?php

namespace App\Support;

use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Applies the shared list contract used by every index endpoint:
 * ?search=  ?filter[key]=value  ?sort=column|-column  ?page=  ?per_page=
 */
final class ListQuery
{
    public const MAX_PER_PAGE = 100;

    /**
     * @param  list<string>  $searchable  columns matched with LIKE against ?search
     * @param  list<string>  $sortable  columns allowed in ?sort
     * @param  array<string, string|Closure>  $filterable  filter key => column, or Closure(Builder, value)
     */
    public static function paginate(
        Builder $query,
        Request $request,
        array $searchable = [],
        array $sortable = [],
        array $filterable = [],
        string $defaultSort = '-id',
    ): LengthAwarePaginator {
        self::apply($query, $request, $searchable, $sortable, $filterable, $defaultSort);

        $perPage = min(max((int) $request->integer('per_page', 15), 1), self::MAX_PER_PAGE);

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * @param  list<string>  $searchable
     * @param  list<string>  $sortable
     * @param  array<string, string|Closure>  $filterable
     */
    public static function apply(
        Builder $query,
        Request $request,
        array $searchable = [],
        array $sortable = [],
        array $filterable = [],
        string $defaultSort = '-id',
    ): Builder {
        $term = trim((string) $request->query('search', ''));

        if ($term !== '' && $searchable !== []) {
            $query->where(function (Builder $nested) use ($searchable, $term) {
                foreach ($searchable as $column) {
                    $nested->orWhere($column, 'like', '%'.addcslashes($term, '%_\\').'%');
                }
            });
        }

        $filters = $request->query('filter', []);

        if (is_array($filters)) {
            foreach ($filterable as $key => $target) {
                $value = $filters[$key] ?? null;

                if ($value === null || $value === '') {
                    continue;
                }

                // Only closures are callbacks: a column name such as "action" is also a global function name.
                if ($target instanceof Closure) {
                    $target($query, $value);
                } else {
                    $query->where($target, $value);
                }
            }
        }

        $sort = (string) $request->query('sort', $defaultSort);
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $column = ltrim($sort, '-');

        if (! in_array($column, [...$sortable, 'id'], true)) {
            $direction = str_starts_with($defaultSort, '-') ? 'desc' : 'asc';
            $column = ltrim($defaultSort, '-');
        }

        return $query->orderBy($query->getModel()->qualifyColumn($column), $direction);
    }
}
