<?php

declare(strict_types=1);

namespace A2ZWeb\Affiliate\Nova;

use A2ZWeb\Affiliate\Models\AffiliateClick as AffiliateClickModel;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Laravel\Nova\Fields\Date;
use Laravel\Nova\Fields\Number;
use Laravel\Nova\Fields\Text;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;

/**
 * Read-only daily click counts, listed on the partner's detail page.
 */
class AffiliateClick extends Resource
{
    /**
     * @var class-string<AffiliateClickModel>
     */
    public static string $model = AffiliateClickModel::class;

    public static $title = 'landing_path';

    public static $search = ['landing_path'];

    public static $displayInNavigation = false;

    public static function label(): string
    {
        return __('Link clicks');
    }

    public static function indexQuery(NovaRequest $request, Builder $query): Builder
    {
        return $query->orderByDesc('day')->orderByDesc('clicks');
    }

    public function fields(NovaRequest $request): array
    {
        return [
            Date::make(__('Day'), 'day')->sortable(),
            Text::make(__('Landing page'), 'landing_path')->sortable(),
            Number::make(__('Clicks'), 'clicks')->sortable(),
        ];
    }

    public static function authorizedToCreate(Request $request): bool
    {
        return false;
    }

    public function authorizedToUpdate(Request $request): bool
    {
        return false;
    }

    public function authorizedToDelete(Request $request): bool
    {
        return false;
    }
}
