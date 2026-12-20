<?php

use A2ZWeb\Affiliate\Models\AffiliateClick;
use A2ZWeb\Affiliate\Models\AffiliatePartner;
use A2ZWeb\Affiliate\Services\PartnerStatistics;
use A2ZWeb\Affiliate\Services\ReferralAttributor;
use A2ZWeb\Affiliate\Tests\User;
use Illuminate\Http\Request;

const BROWSER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Safari/605.1.15';

function makeLinkPartner(string $status = AffiliatePartner::STATUS_APPROVED): AffiliatePartner
{
    $user = User::create(['name' => 'Partner', 'email' => 'partner@example.com']);

    return AffiliatePartner::create([
        'user_id' => $user->id,
        'code' => 'LINK1',
        'status' => $status,
        'program_joined_at' => now()->subYear(),
    ]);
}

function visitThroughLink(string $path, string $code = 'LINK1', string $agent = BROWSER_AGENT): void
{
    $request = Request::create($path, 'GET', ['aff' => $code]);
    $request->headers->set('User-Agent', $agent);

    app(ReferralAttributor::class)->captureFromRequest($request);
}

it('counts link clicks per day and landing page', function () {
    $partner = makeLinkPartner();

    visitThroughLink('/en/pricing');
    visitThroughLink('/en/pricing');
    visitThroughLink('/');

    $rows = AffiliateClick::query()->where('partner_user_id', $partner->user_id)->orderBy('landing_path')->get();

    expect($rows->pluck('clicks', 'landing_path')->all())->toBe(['/' => 1, '/en/pricing' => 2])
        ->and($rows->first()->day->toDateString())->toBe(now()->toDateString());
});

it('counts clicks for a partner who has not been approved yet', function () {
    makeLinkPartner(AffiliatePartner::STATUS_PENDING);

    visitThroughLink('/');

    expect(AffiliateClick::query()->sum('clicks'))->toBe(1);
});

it('ignores crawlers, empty user agents and unknown codes', function () {
    makeLinkPartner();

    visitThroughLink('/', agent: 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)');
    visitThroughLink('/', agent: '');
    visitThroughLink('/', code: 'NOPE');

    expect(AffiliateClick::query()->count())->toBe(0);
});

it('does not count clicks for rejected partners', function () {
    makeLinkPartner(AffiliatePartner::STATUS_REJECTED);

    visitThroughLink('/');

    expect(AffiliateClick::query()->count())->toBe(0);
});

it('records nothing when click tracking is turned off', function () {
    config()->set('affiliate.track_clicks', false);
    makeLinkPartner();

    visitThroughLink('/');

    expect(AffiliateClick::query()->count())->toBe(0);
});

it('reports clicks from the last 30 days in the partner statistics', function () {
    $partner = makeLinkPartner();

    AffiliateClick::create(['partner_user_id' => $partner->user_id, 'day' => now()->subDays(29)->toDateString(), 'landing_path' => '/', 'clicks' => 4]);
    AffiliateClick::create(['partner_user_id' => $partner->user_id, 'day' => now()->subDays(30)->toDateString(), 'landing_path' => '/', 'clicks' => 50]);
    visitThroughLink('/en');

    expect(app(PartnerStatistics::class)->for((int) $partner->user_id)['link_clicks_30_days'])->toBe(5);
});
