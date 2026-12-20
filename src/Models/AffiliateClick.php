<?php

namespace A2ZWeb\Affiliate\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Daily click count of one partner's link, per landing page.
 */
class AffiliateClick extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'day' => 'date',
            'clicks' => 'integer',
        ];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(AffiliatePartner::class, 'partner_user_id', 'user_id');
    }
}
