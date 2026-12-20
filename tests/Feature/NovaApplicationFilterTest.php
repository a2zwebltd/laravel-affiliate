<?php

use A2ZWeb\Affiliate\Models\AffiliatePartner;
use A2ZWeb\Affiliate\Nova\Filters\ApplicationStatus;
use A2ZWeb\Affiliate\Tests\User;
use Laravel\Nova\Http\Requests\NovaRequest;
use Laravel\Nova\Resource;

if (! class_exists(Resource::class)) {
    it('covers the Nova application filter')->skip('laravel/nova is not installed.');

    return;
}

beforeEach(function () {
    foreach (['applied' => now(), 'link-only' => null] as $name => $appliedAt) {
        $user = User::create(['name' => $name, 'email' => $name.'@example.com']);
        AffiliatePartner::create([
            'user_id' => $user->id,
            'code' => strtoupper(str_replace('-', '', $name)),
            'status' => AffiliatePartner::STATUS_PENDING,
            'applied_at' => $appliedAt,
        ]);
    }
});

it('opens the partner list on real applications', function () {
    expect((new ApplicationStatus)->default())->toBe('applied');
});

it('separates applications from rows created by viewing the link', function (string $value, array $codes) {
    $query = (new ApplicationStatus)->apply(NovaRequest::create('/'), AffiliatePartner::query(), $value);

    expect($query->pluck('code')->all())->toBe($codes);
})->with([
    'applied' => ['applied', ['APPLIED']],
    'not applied' => ['not_applied', ['LINKONLY']],
    'cleared' => ['', ['APPLIED', 'LINKONLY']],
]);
