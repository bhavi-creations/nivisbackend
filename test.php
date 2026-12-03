<?php
require __DIR__.'/pricing.php';
$a=orderQuote([['id'=>1,'mrp'=>10000,'quantity'=>1]],['type'=>'percentage','value'=>1000]);
if ($a['net_subtotal']!==8100) throw new RuntimeException('Coupon test failed');
$b=orderQuote([['id'=>2,'mrp'=>70000,'quantity'=>1]]);
if ($b['shipping_payable']!==0 || $b['original_shipping']!==8000) throw new RuntimeException('Shipping test failed');
$c=orderQuote([['id'=>3,'mrp'=>50000,'quantity'=>1]],null,8000,50000,0);
if ($c['shipping_payable']!==8000) throw new RuntimeException('Boundary test failed');
echo json_encode([$a,$b,$c],JSON_PRETTY_PRINT),PHP_EOL;
