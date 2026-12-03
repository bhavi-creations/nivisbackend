<?php
require __DIR__.'/../common.php';require __DIR__.'/../pricing.php';header('Content-Type: application/json');
function out($v,$status=200){http_response_code($status);echo json_encode($v,JSON_UNESCAPED_UNICODE);exit;}
try {
    $db = connectDatabase($c);
} catch (PDOException $e) {
    [$reference] = databaseFailure($e);
    error_log($reference.' (SQLSTATE '.$e->getCode().', MySQL error '.(int) ($e->errorInfo[1] ?? 0).')');
    header('Cache-Control: no-store');
    out(['error' => 'Database unavailable', 'code' => $reference], 503);
}
$a=$_GET['action']??'products';$b=json_decode(file_get_contents('php://input'),true)??[];
try{if($a==='products'){$rows=$db->query('SELECT * FROM products WHERE active=1')->fetchAll();out(array_map(fn($r)=>array_merge($r,productPrice((int)$r['price_paise'])),$rows));}if(in_array($a,['categories','collections']))out($db->query('SELECT * FROM '.$a)->fetchAll());if($_SERVER['REQUEST_METHOD']!=='POST')out(['error'=>'POST required'],405);
if($a==='signup'){if(!filter_var($b['email']??'',FILTER_VALIDATE_EMAIL)||strlen($b['password']??'')<12||empty($b['name']))out(['error'=>'Invalid signup'],422);$db->prepare('INSERT INTO customers(email,password_hash,name) VALUES(?,?,?)')->execute([$b['email'],password_hash($b['password'],PASSWORD_DEFAULT),$b['name']]);out(['success'=>true],201);}
if($a==='login'){$q=$db->prepare('SELECT * FROM customers WHERE email=?');$q->execute([$b['email']??'']);$r=$q->fetch();if(!$r||!password_verify($b['password']??'',$r['password_hash']))out(['error'=>'Invalid login'],401);session_regenerate_id(true);$_SESSION['customer']=$r['id'];out(['csrf'=>csrf(),'customer_id'=>$r['id']]);}
if(!in_array($a,['quote','checkout','orders']))out(['error'=>'Unknown action'],404);
if($a==='orders'){if(empty($_SESSION['customer']))out(['error'=>'Login required'],401);$q=$db->prepare('SELECT * FROM orders WHERE customer_id=?');$q->execute([$_SESSION['customer']]);out($q->fetchAll());}
if($a==='checkout'){if(empty($_SESSION['customer']))out(['error'=>'Login required'],401);if(!hash_equals(csrf(),$b['csrf']??''))out(['error'=>'Invalid CSRF'],403);if(empty($b['address'])||($b['payment_method']??'cod')!=='cod')out(['error'=>'Address required; only COD enabled'],422);$db->beginTransaction();}
$qtys=[];foreach($b['items']??[] as $i){$id=(int)$i['product_id'];$n=$i['quantity'];if(!is_int($n)||$n<1||$n>1000)throw new InvalidArgumentException('Invalid quantity');$qtys[$id]=($qtys[$id]??0)+$n;}ksort($qtys);$items=[];foreach($qtys as $id=>$n){$q=$db->prepare('SELECT * FROM products WHERE id=? AND active=1'.($a==='checkout'?' FOR UPDATE':''));$q->execute([$id]);$r=$q->fetch();if(!$r||$r['stock']<$n)throw new InvalidArgumentException('Stock unavailable');$items[]=['id'=>$id,'quantity'=>$n,'mrp'=>(int)$r['price_paise']];}
$coupon=null;if(!empty($b['coupon'])){$q=$db->prepare('SELECT * FROM coupons WHERE code=? AND active=1 AND expires>=CURRENT_DATE');$q->execute([$b['coupon']]);$r=$q->fetch();if(!$r)throw new InvalidArgumentException('Invalid coupon');$coupon=['type'=>$r['kind']==='percent'?'percentage':'fixed','value'=>(int)$r['value']*($r['kind']==='percent'?100:1),'minimum_order'=>(int)$r['min_paise']];}$quote=orderQuote($items,$coupon,$c['shipping_paise']);if($a==='checkout'){foreach($qtys as $id=>$n)$db->prepare('UPDATE products SET stock=stock-? WHERE id=?')->execute([$n,$id]);$db->prepare('INSERT INTO orders(customer_id,total_paise,address,snapshot) VALUES(?,?,?,?)')->execute([$_SESSION['customer'],$quote['grand_total'],$b['address'],json_encode($quote)]);$quote['order_id']=$db->lastInsertId();$db->commit();}out($quote);
}catch(InvalidArgumentException $e){if($db->inTransaction())$db->rollBack();out(['error'=>$e->getMessage()],422);}catch(Throwable $e){if($db->inTransaction())$db->rollBack();out(['error'=>'Request failed'],500);}
