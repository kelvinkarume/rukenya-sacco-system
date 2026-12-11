<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminDateFilter
{
    private ?array $validatedFilters = null;

    public function __construct(private Request $request)
    {
    }

    public function values(): array
    {
        return $this->validatedFilters ??= $this->request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:1900,' . (now()->year + 1)],
        ]);
    }

    public function apply(Builder|Relation $query, string $column, ?string $fallbackColumn = null): Builder|Relation
    {
        $filters = $this->values();
        foreach (array_filter([$column, $fallbackColumn]) as $identifier) {
            if (! preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\.[A-Za-z_][A-Za-z0-9_]*)?$/', $identifier)) {
                throw new \InvalidArgumentException('Invalid date filter column.');
            }
        }

        $dateColumn = $fallbackColumn
            ? DB::raw("COALESCE({$column}, {$fallbackColumn})")
            : $column;

        if (!empty($filters['date_from'])) {
            $query->whereDate($dateColumn, '>=', $filters['date_from']);
        }

        if (!empty($filters['date_to'])) {
            $query->whereDate($dateColumn, '<=', $filters['date_to']);
        }

        if (!empty($filters['month'])) {
            $query->whereMonth($dateColumn, $filters['month']);
        }

        if (!empty($filters['year'])) {
            $query->whereYear($dateColumn, $filters['year']);
        }

        return $query;
    }
}
