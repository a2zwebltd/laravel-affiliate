<?php

use A2ZWeb\Affiliate\Models\AffiliatePartner;
use A2ZWeb\Affiliate\Models\AffiliatePayoutRequest;
use A2ZWeb\Affiliate\Services\PartnerStatistics;
use A2ZWeb\Affiliate\Tests\User;

/*
 * Only one payout request may be open at a time, and an approved request stays
 * open until an admin marks it paid. "You already have an open payout request"
 * left partners stuck for months without knowing their money was on its way, so
 * the card has to say which request blocks them and what happens next.
 */
function partnerWithOpenRequest(string $status): User
{
    $user = User::create(['name' => 'X', 'email' => uniqid().'@x.com']);
    AffiliatePartner::create([
        'user_id' => $user->id,
        'code' => 'CODE'.$user->id,
        'status' => AffiliatePartner::STATUS_APPROVED,
        'payout_method' => AffiliatePartner::PAYOUT_PAYPAL,
        'paypal_email' => 'pp@x.com',
    ]);

    AffiliatePayoutRequest::create([
        'partner_user_id' => $user->id,
        'status' => $status,
        'period_start' => '2026-02-01',
        'period_end' => '2026-04-30',
        'gross_amount_cents' => 73198,
        'adjustments_amount_cents' => -4000,
        'net_amount_cents' => 69198,
        'currency' => 'usd',
        'payout_method_snapshot' => ['method' => AffiliatePartner::PAYOUT_PAYPAL, 'paypal_email' => 'pp@x.com'],
        'requested_at' => '2026-06-09 05:28:26',
        'decided_at' => $status === AffiliatePayoutRequest::STATUS_APPROVED ? '2026-06-09 06:45:18' : null,
    ]);

    return $user;
}

function renderApprovedState(User $user): string
{
    $partner = AffiliatePartner::where('user_id', $user->id)->firstOrFail();

    return view('affiliate::partials.state-approved', [
        'partner' => $partner,
        'stats' => app(PartnerStatistics::class)->for($user->id),
        'currency' => 'usd',
        'payoutRequests' => AffiliatePayoutRequest::where('partner_user_id', $user->id)->with('statements')->get(),
    ])->render();
}

it('exposes the open payout request in the partner statistics', function () {
    $user = partnerWithOpenRequest(AffiliatePayoutRequest::STATUS_APPROVED);

    $stats = app(PartnerStatistics::class)->for($user->id);

    expect($stats['has_pending_payout_request'])->toBeTrue()
        ->and($stats['open_payout_request'])->toMatchArray([
            'status' => 'approved',
            'net_amount_cents' => 69198,
        ]);
});

it('tells a partner with an approved but unpaid payout that the money is on its way', function () {
    $html = renderApprovedState(partnerWithOpenRequest(AffiliatePayoutRequest::STATUS_APPROVED));

    expect($html)
        ->toContain('Your payout is on its way')
        ->toContain('691.98 USD')
        ->toContain('Jun 9, 2026')
        ->toContain('your PayPal account')
        ->toContain('PAYOUT IN PROGRESS')
        ->toContain('Approved, payment on its way')
        ->not->toContain('You already have an open payout request');
});

it('explains a pending request and how to change it', function () {
    $html = renderApprovedState(partnerWithOpenRequest(AffiliatePayoutRequest::STATUS_PENDING));

    expect($html)
        ->toContain('Your payout request is awaiting review')
        ->toContain('You requested 691.98 USD on Jun 9, 2026')
        ->toContain('cancel this request in the Payouts table below')
        ->toContain('PENDING REQUEST')
        ->not->toContain('Your payout is on its way');
});

it('shows the request form again once the payout is paid', function () {
    $user = partnerWithOpenRequest(AffiliatePayoutRequest::STATUS_PAID);

    expect(app(PartnerStatistics::class)->for($user->id)['open_payout_request'])->toBeNull()
        ->and(renderApprovedState($user))->toContain('Paid')->not->toContain('Your payout is on its way');
});
