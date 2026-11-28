<?php

namespace App\Services;

use App\Models\Promotion;
use App\Support\Qty;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PromotionService
{
    public function activeForOutlet(int $outletId, ?Carbon $at = null, bool $lock = false): Collection
    {
        $query = Promotion::with(['promotionProducts.product', 'bonuses', 'outlets'])
            ->activeFor($outletId, $at);

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    /**
     * Apply the promotions supplied by the POS to already-priced allocations.
     *
     * Eligibility is checked here so an unmet promotion is simply skipped.
     */
    public function calculate(
        array $allocations,
        int $outletId,
        ?Carbon $at = null,
        bool $lock = false,
        array $promotionCodes = []
    ): array
    {
        $promotions = $this->selectedForOutlet($outletId, $promotionCodes, $at, $lock);

        return $this->apply($allocations, $promotions, $lock);
    }

    public function selectedForOutlet(int $outletId, array $promotionCodes, ?Carbon $at = null, bool $lock = false): Collection
    {
        $codes = collect($promotionCodes)
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values();

        if ($codes->isEmpty()) {
            return collect();
        }

        $query = Promotion::with(['promotionProducts.product', 'bonuses', 'outlets'])
            ->activeFor($outletId, $at)
            ->whereIn('code', $codes->all());

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get();
    }

    public function apply(array $allocations, Collection $promotions, bool $persistUsage = false): array
    {
        $availableQty = [];
        foreach ($allocations as $index => &$allocation) {
            $allocation['base_line_total'] = (int) ($allocation['base_line_total'] ?? $allocation['line_total'] ?? 0);
            $allocation['line_total'] = (int) ($allocation['line_total'] ?? $allocation['base_line_total']);
            $allocation['promotion_discount'] = (int) ($allocation['promotion_discount'] ?? 0);
            $allocation['promotion_details'] = $allocation['promotion_details'] ?? [];
            $availableQty[$index] = Qty::normalize($allocation['qty']);
        }
        unset($allocation);

        $applications = [];
        $transactionBase = array_sum(array_column($allocations, 'base_line_total'));
        foreach ($promotions as $promotion) {
            if ($promotion->min_purchase && $transactionBase < $this->money($promotion->min_purchase)) {
                continue;
            }
            // Keep a local availability map so a stackable promotion can be
            // applied after another promotion without reusing units twice
            // inside the same promotion.
            $promotionAvailableQty = $availableQty;
            $result = match ($this->normalizedType($promotion->type)) {
                'flash_sale' => $this->applyFlashSale($allocations, $promotionAvailableQty, $promotion),
                'bundle' => $this->applyBundle($allocations, $promotionAvailableQty, $promotion),
                default => ['amount' => 0, 'basis' => 0, 'quantity' => 0, 'details' => [], 'eligible' => false],
            };

            if ($result['amount'] <= 0 && ! ($result['eligible'] ?? false)) {
                continue;
            }

            if (! $promotion->stackable) {
                $availableQty = $promotionAvailableQty;
            }

            if ($persistUsage) {
                $promotion->increment('used_qty', Qty::normalize($result['quantity']));
            }

            $applications[] = [
                'promotion_id' => $promotion->id,
                'type' => $promotion->type,
                'name' => $promotion->name,
                'code' => $promotion->code,
                'basis_amount' => $result['basis'],
                'amount' => $result['amount'],
                'quantity' => $result['quantity'],
                'details' => $result['details'],
            ];
        }

        return [
            'allocations' => array_values($allocations),
            'base_subtotal' => array_sum(array_column($allocations, 'base_line_total')),
            'subtotal' => array_sum(array_column($allocations, 'line_total')),
            'promotion_total' => array_sum(array_column($allocations, 'promotion_discount')),
            'applications' => $applications,
        ];
    }

    private function applyFlashSale(array &$allocations, array &$availableQty, Promotion $promotion): array
    {
        $amount = 0;
        $basis = 0;
        $quantity = 0;
        $details = [];
        $quotaRemaining = $promotion->quota_qty === null
            ? PHP_INT_MAX
            : max(0.0, Qty::normalize((float) $promotion->quota_qty - (float) $promotion->used_qty));

        foreach ($promotion->promotionProducts as $target) {
            if (Qty::lte($quotaRemaining, 0)) {
                break;
            }

            $targetLimit = $promotion->max_qty === null
                ? PHP_INT_MAX
                : Qty::normalize($promotion->max_qty);
            foreach ($allocations as $index => &$allocation) {
                if (Qty::lte($targetLimit, 0) || Qty::lte($quotaRemaining, 0) || Qty::lte($availableQty[$index], 0)) {
                    continue;
                }
                if ((int) $allocation['product']->id !== (int) $target->product_id) {
                    continue;
                }

                $qty = Qty::normalize(min($availableQty[$index], $targetLimit, $quotaRemaining));
                if (Qty::lte($qty, 0)) {
                    continue;
                }
                $unitPrice = (int) $allocation['price']['price'];
                $discountPerUnit = $this->flashDiscountPerUnit($unitPrice, $promotion);
                if ($discountPerUnit <= 0) {
                    continue;
                }

                // Diskon dan dasar dibulatkan ke rupiah sekali per baris (qty bisa pecahan).
                $lineDiscount = Qty::money($qty, $discountPerUnit);
                $lineBasis = Qty::money($qty, $unitPrice);
                $this->applyLineDiscount($allocation, $availableQty, $index, $qty, $lineDiscount, $promotion);
                $amount += $lineDiscount;
                $basis += $lineBasis;
                $quantity = Qty::normalize($quantity + $qty);
                $targetLimit = Qty::normalize($targetLimit - $qty);
                $quotaRemaining = Qty::normalize($quotaRemaining - $qty);
                $details[] = [
                    'product_id' => $target->product_id,
                    'quantity' => $qty,
                    'basis_amount' => $lineBasis,
                    'amount' => $lineDiscount,
                ];
            }
            unset($allocation);
        }

        return [
            'amount' => $amount,
            'basis' => $basis,
            'quantity' => $quantity,
            'details' => $details,
            'eligible' => ! Qty::lte($quantity, 0),
        ];
    }

    private function applyBundle(array &$allocations, array &$availableQty, Promotion $promotion): array
    {
        $amount = 0;
        $basis = 0;
        $quantity = 0;
        $details = [];
        $bundleCount = $this->bundleCount($allocations, $availableQty, $promotion);
        if ($promotion->max_qty !== null) {
            // Jumlah paket selalu bilangan bulat.
            $bundleCount = min($bundleCount, (int) floor((float) $promotion->max_qty + Qty::EPSILON));
        }
        if ($promotion->quota_qty !== null) {
            $quotaLeft = max(0.0, (float) $promotion->quota_qty - (float) $promotion->used_qty);
            $bundleCount = min($bundleCount, (int) floor($quotaLeft + Qty::EPSILON));
        }

        for ($bundleNumber = 0; $bundleNumber < $bundleCount; $bundleNumber++) {
            $bundleLines = [];
            foreach ($promotion->promotionProducts as $target) {
                $remaining = Qty::normalize($target->required_qty);
                foreach ($allocations as $index => $allocation) {
                    if (Qty::lte($remaining, 0) || Qty::lte($availableQty[$index], 0)) {
                        continue;
                    }
                    if ((int) $allocation['product']->id !== (int) $target->product_id) {
                        continue;
                    }

                    $qty = Qty::normalize(min($availableQty[$index], $remaining));
                    $bundleLines[] = [
                        'index' => $index,
                        'qty' => $qty,
                        'base' => Qty::money($qty, (int) $allocation['price']['price']),
                    ];
                    $remaining = Qty::normalize($remaining - $qty);
                }
                if (! Qty::lte($remaining, 0)) {
                    $bundleLines = [];
                    break 2;
                }
            }

            $bundleBasis = array_sum(array_column($bundleLines, 'base'));
            // For a bundle, bundle_price stores the nominal discount for each
            // bundle. It is intentionally capped at the bundle's normal
            // subtotal so a promotion can never produce a negative total.
            $bundleDiscount = min($bundleBasis, $this->money($promotion->bundle_price));
            $bundlePrice = max(0, $bundleBasis - $bundleDiscount);
            // Unit-level callers may construct a Promotion without loading the
            // optional bonus relation. Treat that as no bonus instead of
            // triggering an unexpected database query.
            $bonuses = $promotion->relationLoaded('bonuses') ? $promotion->bonuses : collect();
            $hasBonus = $bonuses->isNotEmpty();
            if (($bundleDiscount <= 0 && ! $hasBonus) || $bundleBasis <= 0) {
                break;
            }

            $remainingDiscount = $bundleDiscount;
            foreach ($bundleLines as $position => $line) {
                $lineDiscount = $position === count($bundleLines) - 1
                    ? $remainingDiscount
                    : (int) round($bundleDiscount * $line['base'] / $bundleBasis, 0, PHP_ROUND_HALF_UP);
                $lineDiscount = min($line['base'], max(0, $lineDiscount));
                if ($lineDiscount > 0) {
                    $this->applyLineDiscount(
                        $allocations[$line['index']],
                        $availableQty,
                        $line['index'],
                        $line['qty'],
                        $lineDiscount,
                        $promotion
                    );
                } else {
                    $availableQty[$line['index']] = max(0.0, Qty::normalize($availableQty[$line['index']] - $line['qty']));
                }
                $remainingDiscount -= $lineDiscount;
            }

            $amount += $bundleDiscount;
            $basis += $bundleBasis;
            $quantity++;
            $details[] = [
                'bundle_number' => $bundleNumber + 1,
                'products' => $promotion->promotionProducts->map(fn ($target) => [
                    'product_id' => $target->product_id,
                    'required_qty' => (float) $target->required_qty,
                ])->values()->all(),
                'basis_amount' => $bundleBasis,
                'bundle_discount' => $bundleDiscount,
                'customer_total' => $bundlePrice,
                'amount' => $bundleDiscount,
                'bonuses' => $bonuses->map(fn ($bonus) => [
                    'name' => $bonus->name,
                    'qty' => Qty::normalize($bonus->qty),
                ])->values()->all(),
            ];
        }

        return [
            'amount' => $amount,
            'basis' => $basis,
            'quantity' => $quantity,
            'details' => $details,
            'eligible' => $quantity > 0,
        ];
    }

    private function bundleCount(array $allocations, array $availableQty, Promotion $promotion): int
    {
        $counts = [];
        foreach ($promotion->promotionProducts as $target) {
            $available = 0;
            foreach ($allocations as $index => $allocation) {
                if ((int) $allocation['product']->id === (int) $target->product_id) {
                    $available += $availableQty[$index];
                }
            }
            // required_qty boleh pecahan (mis. 0,5 kg), jadi batas bawahnya bukan 1.
            $required = max(0.001, (float) $target->required_qty);
            $counts[] = (int) floor(($available + Qty::EPSILON) / $required);
        }

        return empty($counts) ? 0 : min($counts);
    }

    private function flashDiscountPerUnit(int $unitPrice, Promotion $promotion): int
    {
        $value = max(0, (float) $promotion->discount_value);

        return match ($this->normalizedType($promotion->discount_type)) {
            'percentage' => min($unitPrice, (int) round($unitPrice * min(100, $value) / 100, 0, PHP_ROUND_HALF_UP)),
            'fixed_price' => max(0, $unitPrice - (int) round($value, 0, PHP_ROUND_HALF_UP)),
            default => min($unitPrice, (int) round($value, 0, PHP_ROUND_HALF_UP)),
        };
    }

    private function normalizedType(?string $type): string
    {
        return strtolower(trim((string) $type));
    }

    private function money(float|int|null $value): int
    {
        return (int) round((float) ($value ?? 0), 0, PHP_ROUND_HALF_UP);
    }

    private function applyLineDiscount(
        array &$allocation,
        array &$availableQty,
        int $index,
        float $qty,
        int $amount,
        Promotion $promotion
    ): void {
        if (Qty::lte($qty, 0) || $amount <= 0) {
            return;
        }

        $allocation['line_total'] = max(0, (int) $allocation['line_total'] - $amount);
        $allocation['promotion_discount'] += $amount;
        $allocation['promotion_details'][] = [
            'promotion_id' => $promotion->id,
            'promotion_name' => $promotion->name,
            'promotion_code' => $promotion->code,
            'quantity' => $qty,
            'amount' => $amount,
        ];
        $availableQty[$index] = max(0.0, Qty::normalize($availableQty[$index] - $qty));
    }
}