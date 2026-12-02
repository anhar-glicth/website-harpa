<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class DonorBadge extends Model
{
    protected $fillable = [
        'name',
        'min_amount',
        'min_transactions',
        'icon',
        'color',
        'description',
        'sort_order',
        'status',
    ];

    protected $casts = [
        'min_amount'       => 'float',
        'min_transactions' => 'integer',
        'sort_order'       => 'integer',
    ];

    /**
     * Ambil daftar badge aktif terurut dari tier terendah ke tertinggi.
     */
    public static function activeOrdered(): Collection
    {
        if (!Schema::hasTable('donor_badges')) {
            return collect();
        }

        return static::where('status', 'Aktif')
            ->orderBy('min_amount')
            ->orderBy('min_transactions')
            ->orderBy('sort_order')
            ->get();
    }

    /**
     * Tentukan badge tertinggi yang memenuhi syarat nominal & jumlah transaksi donasi.
     */
    public static function resolveForStats(float $totalAmount, int $totalCount = 0, ?Collection $badges = null): ?self
    {
        $collection = $badges ?? static::activeOrdered();
        if ($collection->isEmpty()) {
            return null;
        }

        $sortedDesc = $collection->sort(function (self $a, self $b) {
            if ((float) $a->min_amount !== (float) $b->min_amount) {
                return (float) $b->min_amount <=> (float) $a->min_amount;
            }
            if ((int) $a->min_transactions !== (int) $b->min_transactions) {
                return (int) $b->min_transactions <=> (int) $a->min_transactions;
            }
            return (int) $b->sort_order <=> (int) $a->sort_order;
        });

        foreach ($sortedDesc as $badge) {
            if ($totalAmount >= (float) $badge->min_amount && $totalCount >= (int) $badge->min_transactions) {
                return $badge;
            }
        }

        return $collection->sortBy('min_amount')->first();
    }

    /**
     * Hitung badge saat ini sekaligus progres menuju tier berikutnya.
     */
    public static function progressForStats(float $totalAmount, int $totalCount = 0, ?Collection $badges = null): array
    {
        $ordered = ($badges ?? static::activeOrdered())
            ->sortBy([
                ['min_amount', 'asc'],
                ['min_transactions', 'asc'],
                ['sort_order', 'asc'],
            ])
            ->values();

        $current = static::resolveForStats($totalAmount, $totalCount, $ordered);
        $next = null;

        if ($ordered->isNotEmpty()) {
            foreach ($ordered as $candidate) {
                if ((float) $candidate->min_amount > $totalAmount || (int) $candidate->min_transactions > $totalCount) {
                    $next = $candidate;
                    break;
                }
            }
        }

        $remainingAmount = $next ? max(0, (float) $next->min_amount - $totalAmount) : 0;
        $progressPercent = 100;
        if ($next && (float) $next->min_amount > 0) {
            $base = $current ? (float) $current->min_amount : 0;
            $span = max(1, (float) $next->min_amount - $base);
            $progressPercent = (int) min(100, max(0, round((($totalAmount - $base) / $span) * 100)));
        }

        return [
            'current'          => $current,
            'next'             => $next,
            'remaining_amount' => $remainingAmount,
            'progress_percent' => $progressPercent,
            'all_tiers'        => $ordered,
        ];
    }

    /**
     * Terapkan filter badge ke query donatur (users dengan role = user) secara dinamis.
     */
    public static function applyFilterToDonorsQuery(Builder $query, string $badgeName): Builder
    {
        $ordered = static::activeOrdered();
        $target = $ordered->first(fn (self $b) => strcasecmp($b->name, trim($badgeName)) === 0);
        if (!$target) {
            return $query;
        }

        $sumSql = "(SELECT COALESCE(SUM(amount), 0) FROM donations WHERE donations.user_id = users.id AND donations.payment_status = 'Success')";
        $cntSql = "(SELECT COUNT(*) FROM donations WHERE donations.user_id = users.id AND donations.payment_status = 'Success')";

        $higherBadges = $ordered->filter(function (self $other) use ($target) {
            if ((int) $other->id === (int) $target->id) {
                return false;
            }
            if ((float) $other->min_amount !== (float) $target->min_amount) {
                return (float) $other->min_amount > (float) $target->min_amount;
            }
            if ((int) $other->min_transactions !== (int) $target->min_transactions) {
                return (int) $other->min_transactions > (int) $target->min_transactions;
            }
            return (int) $other->sort_order > (int) $target->sort_order;
        });

        $lowest = $ordered->sortBy('min_amount')->first();
        $isLowest = $lowest && (int) $lowest->id === (int) $target->id;

        return $query->where(function (Builder $q) use ($target, $higherBadges, $sumSql, $cntSql, $isLowest) {
            if (!$isLowest) {
                $q->whereRaw("({$sumSql} >= ? AND {$cntSql} >= ?)", [
                    (float) $target->min_amount,
                    (int) $target->min_transactions,
                ]);
            }

            foreach ($higherBadges as $higher) {
                $q->whereRaw("NOT ({$sumSql} >= ? AND {$cntSql} >= ?)", [
                    (float) $higher->min_amount,
                    (int) $higher->min_transactions,
                ]);
            }
        });
    }

    /**
     * Kelas badge Tailwind dengan kontras WCAG AA.
     */
    public function pillClasses(): string
    {
        return match ($this->color) {
            'amber'   => 'bg-amber-50 text-amber-800 border-amber-300',
            'sky'     => 'bg-sky-50 text-[#063f5c] border-sky-300',
            'emerald' => 'bg-emerald-50 text-emerald-800 border-emerald-300',
            'indigo'  => 'bg-indigo-50 text-indigo-800 border-indigo-300',
            'rose'    => 'bg-rose-50 text-rose-800 border-rose-300',
            default   => 'bg-slate-100 text-slate-800 border-slate-300',
        };
    }

    public function textClass(): string
    {
        return match ($this->color) {
            'amber'   => 'text-amber-800',
            'sky'     => 'text-[#063f5c]',
            'emerald' => 'text-emerald-700',
            'indigo'  => 'text-indigo-700',
            'rose'    => 'text-rose-700',
            default   => 'text-slate-700',
        };
    }
}
