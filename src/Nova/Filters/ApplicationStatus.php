<?php

declare(strict_types=1);

namespace A2ZWeb\Affiliate\Nova\Filters;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Laravel\Nova\Filters\Filter;
use Laravel\Nova\Http\Requests\NovaRequest;

/**
 * A partner row is created the first time a user sees their link, so most rows
 * never applied. The list opens on real applications only.
 */
class ApplicationStatus extends Filter
{
    public function name(): string
    {
        return __('Application');
    }

    public function apply(NovaRequest $request, Builder $query, mixed $value): Builder
    {
        return match ($value) {
            'applied' => $query->whereNotNull('applied_at'),
            'not_applied' => $query->whereNull('applied_at'),
            default => $query,
        };
    }

    public function options(NovaRequest $request): array
    {
        return [
            __('Applied') => 'applied',
            __('Not applied (link only)') => 'not_applied',
        ];
    }

    public function default(): string
    {
        return 'applied';
    }
}
