<?php

namespace A2ZWeb\Affiliate\Services;

use A2ZWeb\Affiliate\Contracts\RevenueResolver;
use A2ZWeb\Affiliate\Events\MonthClosed;
use A2ZWeb\Affiliate\Models\AffiliateAdjustment;
use A2ZWeb\Affiliate\Models\AffiliateCommission;
use A2ZWeb\Affiliate\Models\AffiliatePartner;
use A2ZWeb\Affiliate\Models\AffiliateReferral;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use InvalidArgumentException;

class MonthlyCloser
{
    public function __construct(
        private readonly RevenueResolver $revenueResolver,
        private readonly CommissionCalculator $calculator,
        private readonly PartnerStatistics $statistics,
    ) {}

    public function closeMonth(int $year, int $month, ?int $onlyPartnerUserId = null): int
    {
        $this->guardMonth($year, $month);

        $partners = AffiliatePartner::query()
            ->where('status', AffiliatePartner::STATUS_APPROVED)
            ->when($onlyPartnerUserId, fn ($q) => $q->where('user_id', $onlyPartnerUserId))
            ->get();

        $touched = 0;

        foreach ($partners as $partner) {
            if (! $this->partnerEligibleForMonth($partner, $year, $month)) {
                continue;
            }

            $rateBp = $partner->effectiveRevenueShareBp();

            $referrals = AffiliateReferral::query()
                ->where('partner_user_id', $partner->user_id)
                ->get();

            foreach ($referrals as $referral) {
                if (! $this->referralWithinWindow($referral, $year, $month)) {
                    continue;
                }

                $sourceCents = $this->revenueResolver->revenueForUserInMonth(
                    (int) $referral->referred_user_id,
                    $year,
                    $month
                );

                $row = AffiliateCommission::query()
                    ->where('partner_user_id', $partner->user_id)
                    ->where('referred_user_id', $referral->referred_user_id)
                    ->where('period_year', $year)
                    ->where('period_month', $month)
                    ->first();

                // No revenue and nothing recorded: nothing to do. No revenue but an
                // existing closed row (fully refunded since the last close): fall
                // through so the row drops to zero instead of keeping the old amount.
                if ($sourceCents <= 0 && ! $row) {
                    continue;
                }

                if ($row && in_array($row->status, [AffiliateCommission::STATUS_REQUESTED, AffiliateCommission::STATUS_PAID], true)) {
                    continue;
                }

                $sourceCents = max(0, $sourceCents);
                $commissionCents = $this->calculator->commissionCents($sourceCents, $rateBp);

                AffiliateCommission::query()->updateOrCreate([
                    'partner_user_id' => $partner->user_id,
                    'referred_user_id' => $referral->referred_user_id,
                    'period_year' => $year,
                    'period_month' => $month,
                ], [
                    'source_amount_cents' => $sourceCents,
                    'commission_amount_cents' => $commissionCents,
                    'commission_rate_bp' => $rateBp,
                    'currency' => config('affiliate.currency', 'usd'),
                    'status' => AffiliateCommission::STATUS_CLOSED,
                    'closed_at' => Carbon::now(),
                ]);

                $touched++;
            }

            $touched += $this->reconcileRefunds($partner, $year, $month);

            $this->statistics->forget((int) $partner->user_id);
        }

        Event::dispatch(new MonthClosed($year, $month, $touched));

        return $touched;
    }

    public function recalcPartner(int $partnerUserId): int
    {
        $partner = AffiliatePartner::query()->where('user_id', $partnerUserId)->firstOrFail();

        $start = $partner->program_joined_at
            ? Carbon::parse($partner->program_joined_at)->startOfMonth()
            : Carbon::parse($partner->decided_at ?? $partner->created_at)->startOfMonth();

        $end = Carbon::now()->subMonthNoOverflow()->startOfMonth();

        $totalTouched = 0;
        $cursor = $start->copy();

        DB::transaction(function () use ($partner, $start) {
            AffiliateCommission::query()
                ->where('partner_user_id', $partner->user_id)
                ->where('status', AffiliateCommission::STATUS_CLOSED)
                ->whereRaw('(period_year * 100 + period_month) < ?', [$start->year * 100 + $start->month])
                ->delete();
        });

        while ($cursor->lessThanOrEqualTo($end)) {
            $totalTouched += $this->closeMonth($cursor->year, $cursor->month, (int) $partner->user_id);
            $cursor->addMonthNoOverflow();
        }

        $this->statistics->forget((int) $partner->user_id);

        return $totalTouched;
    }

    /**
     * Refunds land after a month is closed. Re-check the last
     * `affiliate.refund_reconciliation_months` months (and the closing month's
     * already-requested rows) against current revenue:
     *
     * - a still-`closed` commission is recalculated in place;
     * - a `requested`/`paid` commission can't change any more, so the refunded part
     *   becomes an automatic subtraction adjustment dated in the month being closed,
     *   which nets it off the partner's next payout.
     *
     * Idempotent: a re-run only books the part not already clawed back.
     */
    private function reconcileRefunds(AffiliatePartner $partner, int $year, int $month): int
    {
        $lookback = max(0, (int) config('affiliate.refund_reconciliation_months', 3));

        if ($lookback === 0) {
            return 0;
        }

        $closing = Carbon::create($year, $month, 1);
        $from = $closing->copy()->subMonthsNoOverflow($lookback);

        $rows = AffiliateCommission::query()
            ->where('partner_user_id', $partner->user_id)
            ->whereRaw('(period_year * 100 + period_month) BETWEEN ? AND ?', [
                $from->year * 100 + $from->month,
                $closing->year * 100 + $closing->month,
            ])
            ->get();

        $touched = 0;

        foreach ($rows as $row) {
            $isClosingMonth = (int) $row->period_year === $year && (int) $row->period_month === $month;
            $locked = in_array($row->status, [AffiliateCommission::STATUS_REQUESTED, AffiliateCommission::STATUS_PAID], true);

            // The closing month's still-closed rows were just written by closeMonth().
            if ($isClosingMonth && ! $locked) {
                continue;
            }

            $current = max(0, $this->revenueResolver->revenueForUserInMonth(
                (int) $row->referred_user_id,
                (int) $row->period_year,
                (int) $row->period_month,
            ));

            if (! $locked) {
                if ($current !== (int) $row->source_amount_cents) {
                    $row->update([
                        'source_amount_cents' => $current,
                        'commission_amount_cents' => $this->calculator->commissionCents($current, (int) $row->commission_rate_bp),
                    ]);
                    $touched++;
                }

                continue;
            }

            $marker = sprintf(
                'Automatic refund reconciliation: referred user #%d, %04d-%02d',
                $row->referred_user_id,
                $row->period_year,
                $row->period_month,
            );

            $alreadyClawedBack = (int) AffiliateAdjustment::query()
                ->where('partner_user_id', $partner->user_id)
                ->where('type', AffiliateAdjustment::TYPE_SUBTRACTION)
                ->where('reason', $marker)
                ->sum('amount_cents');

            $refunded = (int) $row->source_amount_cents - $current - $alreadyClawedBack;

            if ($refunded <= 0) {
                continue;
            }

            AffiliateAdjustment::create([
                'partner_user_id' => $partner->user_id,
                'period_year' => $year,
                'period_month' => $month,
                'type' => AffiliateAdjustment::TYPE_SUBTRACTION,
                'amount_cents' => $refunded,
                'commission_rate_bp' => (int) $row->commission_rate_bp,
                'currency' => $row->currency ?? config('affiliate.currency', 'usd'),
                'reason' => $marker,
                // System-generated: no admin made this adjustment.
                'admin_user_id' => 0,
                'status' => AffiliateAdjustment::STATUS_CLOSED,
            ]);

            $touched++;
        }

        return $touched;
    }

    private function partnerEligibleForMonth(AffiliatePartner $partner, int $year, int $month): bool
    {
        $joinedAt = $partner->program_joined_at
            ?? $partner->decided_at
            ?? $partner->created_at;

        $monthFloor = Carbon::create($year, $month, 1)->endOfMonth();

        return Carbon::parse($joinedAt)->lessThanOrEqualTo($monthFloor);
    }

    private function referralWithinWindow(AffiliateReferral $referral, int $year, int $month): bool
    {
        $mode = config('affiliate.commission_window.mode', 'lifetime');
        if ($mode === 'lifetime') {
            return true;
        }

        $months = (int) config('affiliate.commission_window.months', 12);
        $cutoff = Carbon::parse($referral->attributed_at)->addMonthsNoOverflow($months);
        $monthEnd = Carbon::create($year, $month, 1)->endOfMonth();

        return $monthEnd->lessThanOrEqualTo($cutoff);
    }

    private function guardMonth(int $year, int $month): void
    {
        $now = Carbon::now();
        $target = Carbon::create($year, $month, 1)->endOfMonth();

        if ($target->greaterThanOrEqualTo($now->startOfMonth())) {
            throw new InvalidArgumentException('Cannot close current or future month — affiliate windows operate on closed past months only.');
        }
    }
}
