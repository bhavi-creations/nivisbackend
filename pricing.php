<?php
declare(strict_types=1);
// All monetary inputs and outputs are integer paise. Load prices and coupon rules from trusted database records, never from client input.
function discountAmount(int $amount, int $basisPoints): int {
    if ($amount < 0 || $basisPoints < 0 || $basisPoints > 10000) throw new InvalidArgumentException('Invalid discount');
    return intdiv($amount * $basisPoints + 5000, 10000);
}
function productPrice(int $mrp, int $discountBps = 1000): array {
    $discount = discountAmount($mrp, $discountBps);
    return ['original_price'=>$mrp,'discount_amount'=>$discount,'selling_price'=>$mrp-$discount,'discount_bps'=>$discountBps];
}
function orderQuote(array $items, ?array $coupon = null, int $shipping = 8000, int $threshold = 50000, int $discountBps = 1000): array {
    if (!$items || $shipping < 0 || $threshold < 0) throw new InvalidArgumentException('Invalid cart');
    $original = $subtotal = 0; $lines = [];
    foreach ($items as $item) {
        $qty = $item['quantity'];
        if (!is_int($qty) || $qty < 1 || $qty > 1000) throw new InvalidArgumentException('Invalid quantity');
        $price = productPrice($item['mrp'], $discountBps);
        $original += $price['original_price'] * $qty;
        $subtotal += $price['selling_price'] * $qty;
        $lines[] = array_merge($price, ['product_id'=>$item['id'], 'quantity'=>$qty,'line_total'=>$price['selling_price']*$qty]);
    }
    $couponDiscount = 0;
    if ($coupon !== null) {
        // Caller must verify active dates, eligibility, usage limits and customer restrictions in DB.
        if ($subtotal < ($coupon['minimum_order'] ?? 0)) throw new InvalidArgumentException('Coupon minimum not met');
        $couponDiscount = match ($coupon['type']) {
            'percentage' => discountAmount($subtotal, $coupon['value']),
            'fixed' => max(0, $coupon['value']),
            default => throw new InvalidArgumentException('Invalid coupon type')
        };
        $couponDiscount = min($subtotal, $couponDiscount, $coupon['maximum_discount'] ?? $subtotal);
    }
    $net = $subtotal - $couponDiscount;
    $free = $net > $threshold;
    $payableShipping = $free ? 0 : $shipping;
    return ['currency'=>'INR','money_unit'=>'paise','items'=>$lines,'original_subtotal'=>$original,'product_discount'=>$original-$subtotal,'subtotal'=>$subtotal,'coupon_discount'=>$couponDiscount,'net_subtotal'=>$net,'original_shipping'=>$shipping,'shipping_discount'=>$shipping-$payableShipping,'shipping_payable'=>$payableShipping,'free_shipping'=>$free,'grand_total'=>$net+$payableShipping];
}
