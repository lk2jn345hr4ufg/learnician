<?php

namespace App\Support;

use App\Models\Property;

/** Indicative Cyprus purchase costs for a new-build bought with VAT. */
class PurchaseCosts
{
    /** @return list<array{label:string, amount:float|array, note:string}> */
    public static function forCyprus(Property $p): array
    {
        $price = (float) $p->price;
        if ($price <= 0) {
            return [];
        }
        $vatRate = $p->vat_rate !== null ? (float) $p->vat_rate : 5.0;
        $stamp = min(20000, min($price, 170000) * 0.0015 + max(0, $price - 170000) * 0.002);

        return [
            ['label' => __('site.vat'), 'amount' => $price * $vatRate / 100, 'note' => rtrim(rtrim(number_format($vatRate, 2), '0'), '.') . '%'],
            ['label' => __('site.stamp_duty'), 'amount' => $stamp, 'note' => '0.15–0.2%'],
            ['label' => __('site.transfer_fee'), 'amount' => 0.0, 'note' => '0% (VAT)'],
            ['label' => __('site.legal_fee'), 'amount' => [$price * 0.008, $price * 0.01], 'note' => '0.8–1%'],
        ];
    }
}
