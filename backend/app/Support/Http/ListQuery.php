<?php

namespace App\Support\Http;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Pagination, whitelisted sorting and search for list endpoints.
 */
final class ListQuery
{
    public const MAX_PER_PAGE = 100;

    public static function paginate(Builder $query, Request $request, int $default = 25): LengthAwarePaginator
    {
        $perPage = (int) $request->query('per_page', $default);
        $perPage = max(1, min(self::MAX_PER_PAGE, $perPage));
        $page = max(1, (int) $request->query('page', 1));

        return $query->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Apply ?sort=name or ?sort=-created_at against an allowed list (field => column).
     *
     * @param  array<string, string>  $allowed
     */
    public static function sort(Builder $query, Request $request, array $allowed, string $default): Builder
    {
        $sort = (string) $request->query('sort', $default);
        $direction = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $field = ltrim($sort, '-');

        if (! array_key_exists($field, $allowed)) {
            throw ValidationException::withMessages(['sort' => ["Sorting by '{$field}' is not supported."]]);
        }

        return $query->orderBy($allowed[$field], $direction)->orderBy($query->getModel()->getQualifiedKeyName());
    }

    /**
     * Case-insensitive search across columns (?q=).
     *
     * @param  list<string>  $columns
     */
    public static function search(Builder $query, Request $request, array $columns): Builder
    {
        $term = trim((string) $request->query('q', ''));
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_substr($term, 0, 100)).'%';

        return $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                $q->orWhere($column, 'ilike', $like);
            }
        });
    }
}
