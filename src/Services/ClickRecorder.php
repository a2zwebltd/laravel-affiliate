<?php

namespace A2ZWeb\Affiliate\Services;

use A2ZWeb\Affiliate\Models\AffiliateClick;
use A2ZWeb\Affiliate\Models\AffiliatePartner;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Counts visits that arrive through a partner's link, per day and landing page.
 *
 * Every click counts, refreshes included: the capture middleware runs before
 * cookies are decrypted, so a repeat visit cannot be told apart. Crawlers and
 * link-preview fetchers are skipped. A failure here never breaks the page.
 */
class ClickRecorder
{
    private const BOT_PATTERN = '/bot|crawl|spider|slurp|preview|facebookexternalhit|embedly|curl|wget|python-requests|httpclient|headless|lighthouse/i';

    public function record(AffiliatePartner $partner, Request $request): void
    {
        if (! config('affiliate.track_clicks', true) || $this->isBot($request)) {
            return;
        }

        try {
            $now = now();

            AffiliateClick::query()->upsert(
                [[
                    'partner_user_id' => $partner->user_id,
                    'day' => $now->toDateString(),
                    'landing_path' => Str::limit('/'.ltrim($request->path(), '/'), 255, ''),
                    'clicks' => 1,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]],
                ['partner_user_id', 'day', 'landing_path'],
                ['clicks' => DB::raw('clicks + 1'), 'updated_at' => $now],
            );
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function isBot(Request $request): bool
    {
        $agent = (string) $request->userAgent();

        return $agent === '' || preg_match(self::BOT_PATTERN, $agent) === 1;
    }
}
