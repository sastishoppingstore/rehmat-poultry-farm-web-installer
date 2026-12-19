<?php
declare(strict_types=1);

/* Farm transactions. All timestamps are UTC. No money is sent by this application. */
function farm_fail(string $message, int $status=400): never { reject($message,$status); }
function farm_db(): PDO { return db(); }
function farm_flags(): array {
    return [
        'physical'=>(bool)setting('physical_farm',false),
        'manual'=>(bool)setting('manual_transfers',false),
        'qa'=>(bool)setting('allow_unpaid_test_orders',false),
        'operations'=>(bool)setting('farm_operations',false),
    ];
}
function farm_config(bool $lock=false): array {
    if (!$lock) return cfg();
    return one('SELECT * FROM farm_config WHERE id=1 FOR UPDATE')??reject('Rehmat configuration is not provisioned.',503);
}
function farm_manual_open(array $c): bool {
    $flags=farm_flags();
    return $flags['physical'] && $flags['manual'] && (bool)$c['merchant_enabled']
        && trim((string)$c['merchant_title'])!=='' && preg_match('/^03[0-9]{9}$/D',(string)$c['merchant_number'])===1;
}
function farm_stmt(string $sql,array $p=[]): PDOStatement {
    $s=farm_db()->prepare($sql);
    foreach(array_values($p) as $i=>$v){
        $type=is_int($v)?PDO::PARAM_INT:(is_null($v)?PDO::PARAM_NULL:PDO::PARAM_STR);
        $s->bindValue($i+1,$v,$type);
    }
    $s->execute(); return $s;
}
function farm_one(string $sql,array $p=[]): ?array {
    $r=farm_stmt($sql,$p)->fetch(PDO::FETCH_ASSOC); return $r===false?null:$r;
}
function farm_all(string $sql,array $p=[]): array { return farm_stmt($sql,$p)->fetchAll(PDO::FETCH_ASSOC); }
function farm_now(): string { return utc_now(); }
function farm_iso(?string $x): ?string { return iso($x); }
function farm_date(string $x): DateTimeImmutable { return new DateTimeImmutable($x,new DateTimeZone('UTC')); }
function farm_tx(callable $fn): mixed { return tx($fn); }
function farm_s(array $d,string $k,int $n,bool $required=true): string { return sval($d,$k,$n,$required); }
function farm_i(array $d,string $k,int $min,int $max): int { return integer($d,$k,$min,$max); }
function farm_require_method(string $got,string $expected): void {
    if($got!==$expected)farm_fail('Method not allowed.',405);
}
function farm_reference(string $input): string {
    $v=strtoupper(ltrim(trim($input),'#'));
    if(preg_match('/^[A-Z0-9][A-Z0-9-]{3,79}$/D',$v)!==1)farm_fail('Enter a valid transfer reference containing letters, numbers or dashes.');
    return $v;
}
function farm_phone(string $v): string {
    if(preg_match('/^03[0-9]{9}$/D',$v)!==1)farm_fail('Enter an 11-digit Easypaisa number starting with 03.');
    return $v;
}
function farm_path(string $uri): string {
    return url_for($uri);
}
function farm_account(int $uid,bool $lock=true): array {
    $a=farm_one('SELECT * FROM farm_account WHERE user_id=?'.($lock?' FOR UPDATE':''),[$uid]);
    if(!$a)farm_fail('Customer account required.',403);
    return $a;
}
function farm_post(array &$a,string $kind,int $delta,string $reason,?int $actor=null): void {
    $new=(int)$a['egg_balance']+$delta;
    if($new<0||$new>1000000000000)farm_fail('This would put the egg balance outside its permitted range.');
    $a['egg_balance']=$new;
    farm_stmt('UPDATE farm_account SET egg_balance=? WHERE user_id=?',[$new,(int)$a['user_id']]);
    farm_stmt('INSERT INTO farm_entry(user_id,actor_id,kind,delta,reason,created_at) VALUES(?,?,?,?,?,UTC_TIMESTAMP(6))',
        [(int)$a['user_id'],$actor,$kind,$delta,$reason]);
}
/* The caller holds the account row lock. Only independently verified credits are
 * attributed to lots; an older or simulated balance is never assigned by guesswork. */
function farm_debit_lots(array $account,int $qty,?int $lotId,?int $orderId): void {
    $uid=(int)$account['user_id'];$balance=(int)$account['egg_balance'];
    if($qty>$balance)farm_fail('This request exceeds your available egg balance.',409);
    if($lotId!==null){
        $lot=farm_one('SELECT id,sellable_eggs FROM farm_lot WHERE id=? AND user_id=? FOR UPDATE',[$lotId,$uid]);
        if(!$lot)farm_fail('Farm lot not found.',404);
        if((int)$lot['sellable_eggs']<$qty)farm_fail('This farm lot does not have that many available eggs.',409);
        $debits=[[$lotId,$qty]];
    }else{
        $lots=farm_all('SELECT id,sellable_eggs FROM farm_lot WHERE user_id=? AND sellable_eggs>0 ORDER BY id FOR UPDATE',[$uid]);
        $tracked=array_sum(array_column($lots,'sellable_eggs'));
        if($tracked>$balance)farm_fail('The egg balances require reconciliation before proceeding.',409);
        $left=max(0,$qty-($balance-$tracked));$debits=[];
        foreach($lots as $lot){
            if($left===0)break;
            $take=min($left,(int)$lot['sellable_eggs']);$left-=$take;
            $debits[]=[(int)$lot['id'],$take];
        }
    }
    foreach($debits as [$id,$take]){
        if(farm_stmt('UPDATE farm_lot SET sellable_eggs=sellable_eggs-? WHERE id=? AND user_id=? AND sellable_eggs>=?',[$take,$id,$uid,$take])->rowCount()!==1)
            farm_fail('This farm lot does not have that many available eggs.',409);
        if($orderId!==null)farm_stmt('INSERT INTO rehmat_sale_allocation(order_id,lot_id,quantity) VALUES(?,?,?)',[$orderId,$id,$take]);
    }
}

function farm_release_sale(array &$a,array $o,int $actor): void {
    $pk=(int)$o['id'];$qty=(int)$o['quantity'];
    $allocations=farm_all('SELECT lot_id,quantity FROM rehmat_sale_allocation WHERE order_id=? AND released_at IS NULL ORDER BY lot_id FOR UPDATE',[$pk]);
    foreach($allocations as $allocation){
        $lotId=(int)$allocation['lot_id'];$take=(int)$allocation['quantity'];
        if(farm_stmt('UPDATE farm_lot SET sellable_eggs=sellable_eggs+? WHERE id=? AND user_id=?',[$take,$lotId,(int)$a['user_id']])->rowCount()!==1)
            throw new LogicException('Sale allocation owner changed.');
    }
    if($allocations)farm_stmt('UPDATE rehmat_sale_allocation SET released_at=UTC_TIMESTAMP(6) WHERE order_id=? AND released_at IS NULL',[$pk]);
    farm_post($a,'sale_refund',$qty,"Released eggs for sale #{$pk}",$actor);
}

function farm_can_cancel_sale(array $o): bool {
    return $o['kind']==='sale'&&$o['status']==='pending'&&$o['sale_payout_started_at']===null
        &&(!(bool)$o['checkout_required']||(bool)$o['sale_new']);
}
function farm_can_begin_payout(array $o): bool {
    $flags=farm_flags();
    return $o['kind']==='sale'&&$o['status']==='pending'&&(bool)$o['checkout_required']&&$o['sale_payout_started_at']===null
        &&$flags['operations']&&$flags['physical']&&$flags['manual'];
}

function farm_notify(int $uid,string $body): void {
    farm_stmt('INSERT INTO farm_notice(user_id,text,`read`,created_at) VALUES(?,?,0,UTC_TIMESTAMP(6))',[$uid,$body]);
}
function farm_is_duplicate(PDOException $e): bool {
    return (int)($e->errorInfo[1]??0)===1062;
}

function farm_lots(int $uid): array {
    $list=farm_all('SELECT l.id,l.quantity,l.purchased_at,l.next_egg_at,l.verified_available,l.sellable_eggs,l.plan_days,l.remaining_daily,o.plan_snapshot FROM farm_lot l JOIN farm_order o ON o.id=l.order_id WHERE l.user_id=? ORDER BY l.id',[$uid]);
    foreach($list as &$r){
        foreach(['id','quantity','verified_available','sellable_eggs'] as $k)$r[$k]=(int)$r[$k];
        foreach(['plan_days','remaining_daily'] as $k)$r[$k]=$r[$k]===null?null:(int)$r[$k];
        $r['purchased_at']=farm_iso($r['purchased_at']);
        $r['next_egg_at']=!$r['remaining_daily']?null:farm_iso($r['next_egg_at']);
        $r['plan']=plan_parse_snapshot($r['plan_snapshot']);unset($r['plan_snapshot']);
    }
    return $list;
}
function farm_orders(?int $uid=null,bool $staff=false,int $limit=30,int $offset=0,string $kind='',string $status='',?int $viewerId=null): array {
    if($uid===null&&!$staff)throw new LogicException('Unscoped customer order query');
    $where=[];$p=[];
    if($uid!==null){$where[]='o.user_id=?';$p[]=$uid;}
    if($kind!==''){$where[]='o.kind=?';$p[]=$kind;}
    if($status==='@decided')$where[]="o.status<>'pending'";
    elseif($status!==''){$where[]='o.status=?';$p[]=$status;}
    $sort=$staff && $status==='pending'?'o.id ASC':($staff&&$status==='@decided'?'o.decided_at DESC,o.id DESC':'o.id DESC');
    $cols='o.id,o.user_id,o.kind,o.status,o.quantity,o.amount_paisa,o.created_at,o.reason,o.decided_at,o.decided_by_id,o.plan_days,o.plan_snapshot,o.checkout_required,o.settlement_reference,o.sale_lot_id,o.sale_new,o.sale_payout_started_at,o.sale_payout_started_by_id, p.reference AS proof_reference,l.id AS lot_id';
    if($staff)$cols.=',o.payout_title,o.payout_number,o.payout_method,u.username';
    $limit=max(1,min(200,$limit));$offset=max(0,min(30000000,$offset));
    $r=farm_all('SELECT '.$cols.' FROM farm_order o LEFT JOIN farm_paymentproof p ON p.order_id=o.id LEFT JOIN farm_lot l ON l.order_id=o.id JOIN auth_user u ON u.id=o.user_id'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY '.$sort.' LIMIT '.$limit.' OFFSET '.$offset,$p);
    $enabled=farm_flags()['physical']&&(bool)farm_config()['confirmation_enabled'];
    foreach($r as &$row){
        foreach(['id','user_id','quantity','amount_paisa'] as $f)$row[$f]=(int)$row[$f];
        $row['plan_days']=$row['plan_days']===null?null:(int)$row['plan_days'];
        $row['plan']=plan_parse_snapshot($row['plan_snapshot']);unset($row['plan_snapshot']);
        $row['checkout_required']=(bool)$row['checkout_required'];
        $row['payout_paid']=$row['kind']==='sale'&&$row['status']==='approved'&&$row['checkout_required']
            &&trim((string)$row['settlement_reference'])!=='';
        $row['confirmation_available']=$enabled&&$row['kind']==='purchase'&&$row['status']==='approved'
            &&$row['checkout_required']&&$row['lot_id']!==null&&$row['decided_by_id']!==null&&$row['decided_at']!==null&&trim((string)$row['settlement_reference'])!=='';
        $row['created_at']=farm_iso($row['created_at']);$row['decided_at']=farm_iso($row['decided_at']);
        $proof=$row['proof_reference'];$row['proof_status']=$proof!==null?'submitted':'missing';
        $row['sale_lot_id']=$row['sale_lot_id']===null?null:(int)$row['sale_lot_id'];
        $row['payout_started']=$row['sale_payout_started_at']!==null;
        $row['can_cancel']=!$staff&&(farm_can_cancel_sale($row)||($row['kind']==='purchase'&&$row['status']==='pending'&&$row['checkout_required']&&$proof===null));
        if($staff){
            $row['can_begin_payout']=farm_can_begin_payout($row);
            $row['payout_assigned_to_you']=$viewerId!==null&&$row['payout_started']&&(int)$row['sale_payout_started_by_id']===$viewerId;
            if($row['kind']==='sale'&&$row['checkout_required']&&!$row['payout_assigned_to_you'])
                $row['payout_title']=$row['payout_number']=$row['payout_method']='';
        }
        unset($row['sale_new'],$row['sale_payout_started_at'],$row['sale_payout_started_by_id']);
        if($staff){$row['payment_reference']=$proof;$row['proof_url']=$proof!==null?farm_path('/api/staff/orders/'.$row['id'].'/proof/'):null;}
        else unset($row['settlement_reference']);
        unset($row['lot_id'],$row['proof_reference'],$row['decided_by_id']);
    }
    return $r;
}
function farm_ledger(int $uid,int $limit=30,int $offset=0): array {
    $limit=max(1,min(50,$limit));$offset=max(0,min(30000000,$offset));
    $rows=farm_all('SELECT kind,delta,reason,created_at FROM farm_entry WHERE user_id=? ORDER BY id DESC LIMIT '.$limit.' OFFSET '.$offset,[$uid]);
    foreach($rows as &$r){$r['delta']=(int)$r['delta'];$r['created_at']=farm_iso($r['created_at']);} return $rows;
}
function farm_notices(int $uid): array {
    $rows=farm_all('SELECT id,text,`read`,created_at FROM farm_notice WHERE user_id=? ORDER BY id DESC LIMIT 50',[$uid]);
    foreach($rows as &$r){$r['id']=(int)$r['id'];$r['read']=(bool)$r['read'];$r['created_at']=farm_iso($r['created_at']);} return $rows;
}
function farm_credit_due(int $uid,?string $now=null): int {
    return farm_tx(function() use($uid,$now){
        $a=farm_account($uid);$flags=farm_flags();
        if(!$flags['physical']&&!$flags['qa'])return 0;
        $time=farm_date($now??farm_now());$total=0;
        $lots=farm_all('SELECT * FROM farm_lot WHERE user_id=? AND next_egg_at<=? AND remaining_daily>0 ORDER BY id FOR UPDATE',[$uid,$time->format('Y-m-d H:i:s.u')]);
        foreach($lots as $l){
            $q=(int)$l['quantity']; if($q<1)continue;
            $due=farm_date($l['next_egg_at']); $age=$time->getTimestamp()-$due->getTimestamp();
            // DATETIME microseconds are checked in SQL; adjust exact day boundaries using microseconds too.
            if((int)$time->format('u')<(int)$due->format('u'))$age--;
            $days=min(intdiv(max(0,$age),86400)+1,(int)$l['remaining_daily']);
            if($flags['physical'])$days=min($days,intdiv((int)$l['verified_available'],$q));
            if($days===0)continue;
            $delta=$q*$days;$total+=$delta;
            farm_post($a,'egg_credit',$delta,'Farm lot #'.$l['id'].": {$days} completed day(s)");
            farm_stmt('UPDATE farm_lot SET remaining_daily=remaining_daily-?,verified_available=verified_available-?,sellable_eggs=sellable_eggs+?,next_egg_at=? WHERE id=?',
                [$days,$flags['physical']?$delta:0,$flags['physical']?$delta:0,$due->modify("+".($days*86400)." seconds")->format('Y-m-d H:i:s.u'),(int)$l['id']]);
        }
        if($total>0)farm_notify($uid,"{$total} egg(s) credited to your farm balance.");
        return $total;
    });
}
function farm_order_create(int $uid,array $d,?array $staffRecipient=null): array {
    $flags=farm_flags();
    if(!$flags['operations'])farm_fail('Farm orders are not open yet.',403);
    $kind=farm_s($d,'kind',8); if(!in_array($kind,['purchase','sale'],true))farm_fail('Invalid order type.');
    $q=farm_i($d,'quantity',1,$kind==='purchase'?100:10000);
    return farm_tx(function()use($uid,$d,$kind,$q,$flags,$staffRecipient){
        $a=farm_account($uid);
        if(farm_one("SELECT id FROM farm_order WHERE user_id=? AND kind=? AND status='pending' LIMIT 1",[$uid,$kind]))
            farm_fail('You already have a pending request of this type.',409);
        $c=farm_config(true);
        if($kind==='sale'&&!$staffRecipient&&!$c['withdrawals_enabled'])farm_fail('New withdrawal requests are paused. Your history remains available.',403);
        if($kind==='sale'&&($q<(int)$c['min_sale_eggs']||$q>(int)$c['max_sale_eggs']))farm_fail("Choose {$c['min_sale_eggs']} to {$c['max_sale_eggs']} eggs per sale request.");
        $saleLotId=null;
        if($kind==='sale'&&(bool)$c['sale_by_lot'])$saleLotId=farm_i($d,'lot_id',1,PHP_INT_MAX);
        elseif(array_key_exists('lot_id',$d))farm_fail('The farm sale method has changed. Refresh and try again.',409);
        $price=(int)$c[$kind==='purchase'?'hen_price_paisa':'egg_price_paisa'];
        $period=$kind==='purchase'?(int)$c['plan_days']:null;
        $points=$kind==='purchase'?(int)$c['referral_points']:0;
        $snapshot=null;
        if($kind==='purchase'){
            if(plan_count_ever()){
                $pid=plan_id($d['plan_id']??null);
                $catalog=farm_one('SELECT id,name,description,terms,price_paisa,duration_days,max_per_order,referral_points,active,stock FROM rehmat_plan WHERE id=? FOR UPDATE',[$pid]);
                if(!$catalog||!(bool)$catalog['active'])farm_fail('This hen plan is not available.',409);
                $snapshot=plan_row_snapshot($catalog);
                if($q>$snapshot['max_per_order'])farm_fail("Choose no more than {$snapshot['max_per_order']} hens for this plan.");
                if($q>(int)$catalog['stock'])farm_fail('Not enough hens are currently available on this plan.',409);
                $price=$snapshot['price_paisa'];$period=$snapshot['duration_days'];$points=$snapshot['referral_points'];
            }else{
                if(array_key_exists('plan_id',$d))farm_fail('This hen plan is not available.',409);
                if($q>(int)$c['max_purchase_hens'])farm_fail("Choose no more than {$c['max_purchase_hens']} hens per request.");
            }
            if($period<1||$period>365)farm_fail('The farm has not configured a plan duration yet.',409);
        }
        if($price<1)farm_fail('This rate is not configured yet.',409);
        $manual=farm_manual_open($c);
        if($staffRecipient&&($kind!=='sale'||!$manual))farm_fail('Manual payouts are not enabled.',403);
        if(!$manual&&!$flags['qa'])farm_fail('Farm transfers are not configured. Contact the farm before ordering.',403);
        $mt=$mn=$mm=$pt=$pn=$pm='';
        if($manual&&$kind==='purchase'){
            $mt=$c['merchant_title'];$mn=$c['merchant_number'];$mm=$c['merchant_method'];
        }elseif($manual){
            if(array_key_exists('use_saved_payout',$d)&&!is_bool($d['use_saved_payout']))farm_fail('Choose a valid payout preference.');
            if(($d['use_saved_payout']??false)===true){
                foreach(['payout_method','payout_title','payout_number'] as $field)
                    if(array_key_exists($field,$d))farm_fail('Choose either your saved payout or enter a new one.');
                $saved=$staffRecipient??saved_payout_for_order($uid);
                if(!$saved)farm_fail('Your saved Easypaisa payout is unavailable. Enter the details again.',409);
                $pt=farm_s(['title'=>$saved['title']],'title',100);$pn=farm_phone($saved['number']);
            }else{
                if(farm_s($d,'payout_method',20)!=='Easypaisa')farm_fail('Choose Easypaisa for an egg sale payout.');
                $pt=farm_s($d,'payout_title',100);$pn=farm_phone(farm_s($d,'payout_number',30));
            }
            $pm='Easypaisa';
        }
        $catalogId=$snapshot['id']??null;
        $encoded=$snapshot===null?null:json_encode($snapshot,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
        farm_stmt("INSERT INTO farm_order(user_id,kind,status,quantity,amount_paisa,checkout_required,merchant_method,merchant_title,merchant_number,payout_method,payout_title,payout_number,settlement_reference,referral_points,plan_days,created_at,decided_at,decided_by_id,reason,plan_id,plan_snapshot,plan_stock_held,sale_lot_id,sale_new) VALUES(?,?,'pending',?,?,?,?,?,?,?,?,?,'',?,?,UTC_TIMESTAMP(6),NULL,NULL,'',?,?,?,?,?)",
            [$uid,$kind,$q,$price*$q,$manual?1:0,$mm,$mt,$mn,$pm,$pt,$pn,$points,$period,$catalogId,$encoded,$snapshot!==null?1:0,$saleLotId,$kind==='sale'?1:0]);
        $id=(int)farm_db()->lastInsertId();
        if($catalogId!==null){
            if(farm_stmt('UPDATE rehmat_plan SET stock=stock-? WHERE id=? AND stock>=?',[$q,$catalogId,$q])->rowCount()!==1)
                farm_fail('Not enough hens are currently available on this plan.',409);
            plan_stock_entry($catalogId,$id,$uid,'hold',-$q,'Reserved hens during checkout');
        }
        if($kind==='sale'){
            farm_debit_lots($a,$q,$saleLotId,$id);
            farm_post($a,'sale_reserved',-$q,"Reserved for egg sale #{$id}");
        }
        farm_notify($uid,$manual&&$kind==='purchase'?"Purchase #{$id} needs payment proof.":"Request #{$id} is awaiting staff review.");
        return ['id'=>$id,'status'=>'pending','checkout_required'=>$manual&&$kind==='purchase','plan'=>$snapshot,'sale_lot_id'=>$saleLotId,'can_cancel'=>$kind==='sale'||$manual];
    });
}

function farm_purchase_for_owner(int $uid,int $pk,bool $lock=false): array {
    $o=farm_one("SELECT * FROM farm_order WHERE id=? AND user_id=? AND kind='purchase' AND checkout_required=1".($lock?' FOR UPDATE':''),[$pk,$uid]);
    if(!$o)farm_fail('Order not found.',404);
    return $o;
}
function farm_checkout(int $uid,int $pk): array {
    $o=farm_purchase_for_owner($uid,$pk);
    $show=$o['status']==='pending'&&farm_manual_open(farm_config());
    return ['id'=>$pk,'amount_paisa'=>(int)$o['amount_paisa'],'quantity'=>(int)$o['quantity'],'status'=>$o['status'],
        'merchant_title'=>$show?$o['merchant_title']:'','merchant_number'=>$show?$o['merchant_number']:'',
        'merchant_method'=>$o['merchant_method'],'payment_available'=>$show,'plan'=>plan_parse_snapshot($o['plan_snapshot']),
        'can_submit_proof'=>$o['status']==='pending'&&farm_flags()['manual'],
        'proof_status'=>farm_one('SELECT id FROM farm_paymentproof WHERE order_id=?',[$pk])?'submitted':'missing'];
}
function farm_proof(int $uid,int $pk): array {
    if(!farm_flags()['manual'])farm_fail('Proof uploads are closed. Contact farm support if you already paid.',403);
    rate_limit('purchase-proof',20);
    if(!str_starts_with(strtolower($_SERVER['CONTENT_TYPE']??''),'multipart/form-data;'))farm_fail('Attach a JPG, PNG or WebP receipt.',415);
    $o=farm_purchase_for_owner($uid,$pk);
    if($o['status']!=='pending')farm_fail('This purchase has a final status.',409);
    $k=farm_reference(farm_s($_POST,'reference',81));
    $f=$_FILES['image']??null;
    if(!is_array($f))farm_fail('Attach an image of the transfer receipt.');
    $bin=sanitize_image($f);
    try{
        farm_tx(function()use($uid,$pk,$k,$bin){
            $o=farm_purchase_for_owner($uid,$pk,true);
            if($o['status']!=='pending')farm_fail('This purchase has a final status.',409);
            if(farm_one('SELECT id FROM farm_paymentproof WHERE order_id=?',[$pk]))
                farm_fail('Proof is already submitted. Contact farm support to correct it.',409);
            $s=farm_db()->prepare('INSERT INTO farm_paymentproof(order_id,reference,image,submitted_at) VALUES (?,?,?,UTC_TIMESTAMP(6))');
            $s->bindValue(1,$pk,PDO::PARAM_INT);$s->bindValue(2,$k,PDO::PARAM_STR);$s->bindValue(3,$bin,PDO::PARAM_LOB);$s->execute();
            farm_notify($uid,"Proof received for purchase #{$pk}. Awaiting reconciliation.");
        });
    }catch(PDOException $e){
        if(!farm_is_duplicate($e))throw $e;
        farm_fail('This transfer reference is already on a request.',409);
    }
    return ['ok'=>true,'proof_status'=>'submitted'];
}
function farm_proof_image(int $pk): never {
    $item=farm_one('SELECT image FROM farm_paymentproof WHERE order_id=?',[$pk]);
    if(!$item)farm_fail('Payment proof not found.',404);
    $v=$item['image'];if(is_resource($v))$v=stream_get_contents($v);
    if(!is_string($v))farm_fail('Payment proof not found.',404);
    header('Content-Type: image/jpeg');header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $v;exit;
}
function farm_release_plan_reservation(array $o,int $actor,string $reason): void {
    if($o['plan_id']===null||!(bool)$o['plan_stock_held'])return;
    $planId=(int)$o['plan_id'];$orderId=(int)$o['id'];$q=(int)$o['quantity'];
    if(!farm_one('SELECT id FROM rehmat_plan WHERE id=? FOR UPDATE',[$planId]))farm_fail('The inventory record was not found.',409);
    if(farm_stmt('UPDATE farm_order SET plan_stock_held=0 WHERE id=? AND plan_stock_held=1',[$orderId])->rowCount()!==1)return;
    farm_stmt('UPDATE rehmat_plan SET stock=stock+? WHERE id=?',[$q,$planId]);
    plan_stock_entry($planId,$orderId,$actor,'release',$q,$reason);
}
function farm_cancel(int $uid,int $pk): array {
    $status=farm_tx(function()use($uid,$pk){
        $a=farm_account($uid);
        $o=farm_one('SELECT * FROM farm_order WHERE id=? AND user_id=? FOR UPDATE',[$pk,$uid]);
        if(!$o)farm_fail('Order not found.',404);
        if($o['kind']==='sale'){
            if(!farm_can_cancel_sale($o))farm_fail('This sale can no longer be cancelled here. Contact farm support.',409);
            farm_stmt("UPDATE farm_order SET status='cancelled',reason='Customer cancelled before payout processing.',decided_at=UTC_TIMESTAMP(6) WHERE id=?",[$pk]);
            farm_release_sale($a,$o,$uid);
            farm_notify($uid,"Egg sale #{$pk} was cancelled and its eggs were returned to your available balance.");
            return 'cancelled';
        }
        if($o['kind']!=='purchase'||!(bool)$o['checkout_required'])farm_fail('Order not found.',404);
        if($o['status']!=='pending'||farm_one('SELECT id FROM farm_paymentproof WHERE order_id=?',[$pk]))
            farm_fail('This purchase can no longer be cancelled here.',409);
        farm_release_plan_reservation($o,$uid,'Customer cancelled unpaid checkout');
        farm_stmt("UPDATE farm_order SET status='rejected',reason='Customer cancelled before submitting payment evidence.',decided_at=UTC_TIMESTAMP(6) WHERE id=?",[$pk]);
        return 'rejected';
    });
    return ['ok'=>true,'status'=>$status];
}
function farm_begin_payout(int $operator,int $pk): array {
    farm_tx(function()use($operator,$pk){
        $sale=farm_one("SELECT user_id FROM farm_order WHERE id=? AND kind='sale'",[$pk]);
        if(!$sale)farm_fail('Egg sale not found.',404);
        $uid=(int)$sale['user_id'];farm_account($uid);
        $o=farm_one('SELECT * FROM farm_order WHERE id=? FOR UPDATE',[$pk]);
        if(!$o)farm_fail('Egg sale not found.',404);
        if(!farm_can_begin_payout($o))farm_fail('This sale is not available for payout processing.',409);
        farm_stmt('UPDATE farm_order SET sale_payout_started_at=UTC_TIMESTAMP(6),sale_payout_started_by_id=? WHERE id=?',[$operator,$pk]);
        farm_notify($uid,"Farm staff began reviewing payout for sale #{$pk}. No transfer has been confirmed yet.");
    });
    return ['ok'=>true,'payout_started'=>true];
}
function farm_record_settlement(array $o,array $d,int $actor): string {
    $v=farm_reference(farm_s($d,'settlement_reference',81));
    $amount=(int)$o['amount_paisa'];
    if(($d['verified_paisa']??null)!==$amount)farm_fail('Confirm the exact amount shown on the external merchant statement.');
    $id=(int)$o['id'];
    if($o['kind']==='purchase'){
        $proof=farm_one('SELECT reference FROM farm_paymentproof WHERE order_id=?',[$id]);
        if(!$proof||$proof['reference']!==$v)farm_fail('Verified statement reference must match the submitted purchase proof.');
    }
    try{
        farm_stmt('INSERT INTO farm_manualsettlement(order_id,reference,verified_by_id,verified_at,amount_paisa) VALUES(?,?,?,UTC_TIMESTAMP(6),?)',[$id,$v,$actor,$amount]);
    }catch(PDOException $e){
        if(!farm_is_duplicate($e))throw $e;
        farm_fail('That reference has already been used for a settlement.');
    }
    return $v;
}
function farm_decide(int $operator,int $pk,array $d): array {
    $flags=farm_flags();
    if(!$flags['operations'])farm_fail('Farm orders are not open yet.',403);
    $decision=farm_s($d,'decision',7);
    if(!in_array($decision,['approve','reject'],true))farm_fail('Invalid decision.');
    $reason=farm_s($d,'reason',300);
    farm_tx(function()use($operator,$pk,$d,$decision,$reason,$flags){
        $tiny=farm_one('SELECT user_id FROM farm_order WHERE id=?',[$pk]);
        if(!$tiny)farm_fail('Order not found.',404);
        $uid=(int)$tiny['user_id'];$a=farm_account($uid);
        $o=farm_one('SELECT * FROM farm_order WHERE id=? FOR UPDATE',[$pk]);
        if(!$o)farm_fail('Order not found.',404);
        if($o['status']!=='pending')farm_fail('This request already has a decision.',409);
        $approve=$decision==='approve';$purchase=$o['kind']==='purchase';$q=(int)$o['quantity'];
        $plan=(int)$o['plan_days'];$storedReference=(string)$o['settlement_reference'];
        if($purchase&&$approve){
            if($plan<1||$plan>365)farm_fail('This older request has no agreed duration; reject and reissue it.',409);
            if($flags['physical'])farm_i($d,'first_eggs',$q,$q);
        }
        if(!$purchase&&(bool)$o['checkout_required']){
            if($o['sale_payout_started_at']!==null&&(int)$o['sale_payout_started_by_id']!==$operator)
                farm_fail('The staff member who started this payout must reconcile it.',409);
            if($approve&&$o['sale_payout_started_at']===null)farm_fail('Start payout processing before recording an external payment.',409);
            if(!$approve&&($o['sale_payout_started_at']!==null||!(bool)$o['sale_new'])&&($d['no_payout_sent']??null)!==true)
                farm_fail('Confirm from the external statement that no payout was sent before rejecting.',409);
        }
        if($approve){
            if((bool)$o['checkout_required']){
                if(!$flags['manual'])farm_fail('Manual reconciliation is disabled on this server.',403);
                $storedReference=farm_record_settlement($o,$d,$operator);
            }elseif(!$flags['qa'])farm_fail('No verified transfer is attached to this order.',409);
        }
        $now=farm_now();$next=farm_date($now)->modify('+86400 seconds')->format('Y-m-d H:i:s.u');
        $state=$approve?'approved':'rejected';
        if($purchase && $o['plan_id']!==null){
            if($approve){
                // The original hold permanently consumes stock; finishing an approved order must not restore it.
                if(farm_stmt('UPDATE farm_order SET plan_stock_held=0 WHERE id=? AND plan_stock_held=1',[$pk])->rowCount()!==1)
                    farm_fail('This plan reservation is no longer active.',409);
            }else{
                farm_release_plan_reservation($o,$operator,'Staff rejected the purchase');
            }
        }
        farm_stmt('UPDATE farm_order SET status=?,reason=?,decided_at=?,decided_by_id=?,settlement_reference=? WHERE id=?',
            [$state,$reason,$now,$operator,$storedReference,$pk]);
        if($purchase&&$approve){
            farm_stmt('INSERT INTO farm_lot (user_id,order_id,quantity,purchased_at,next_egg_at,verified_available,plan_days,remaining_daily,sellable_eggs) VALUES (?,?,?,?,?,0,?,?,?)',
                [$uid,$pk,$q,$now,$next,$plan,$plan-1,$flags['physical']&&(bool)$o['checkout_required']&&$storedReference!==''?$q:0]);
            farm_post($a,'first_egg',$q,"First eggs for purchase #{$pk}",$operator);
            // Inviter points are non-cash. Simulation orders are never rewarded.
            if($flags['physical'] && (bool)$o['checkout_required'] && $storedReference!==''){
                reward_first_fulfillment($a,$o,$now);
                reward_farm_milestones($uid,'hens');
            }
        }
        if(!$purchase&&!$approve)farm_release_sale($a,$o,$operator);
        if(!$purchase&&$approve&&$storedReference!==''){
            $paid=number_format(((int)$o['amount_paisa'])/100,2,'.',',');
            farm_notify($uid,"Egg payment #{$pk}: PKR {$paid} marked sent after staff verified the external transfer.");
        }else{farm_notify($uid,"Request #{$pk} {$state}. This site logs external transfers but does not send money.");}
    });
    return ['ok'=>true];
}
function farm_adjust(int $operator,int $uid,array $d): array {
    $flags=farm_flags();
    if(!$flags['operations'])farm_fail('Farm adjustments are not open yet.',403);
    $delta=farm_i($d,'delta',-100000,100000);if($delta===0)farm_fail('Adjustment cannot be zero.');
    if($flags['physical']&&$delta>0)farm_fail('Positive credits require a verified collection for a farm lot.',409);
    $reason=farm_s($d,'reason',300);
    farm_tx(function()use($operator,$uid,$delta,$reason){
        if(!farm_one('SELECT id FROM auth_user WHERE id=? AND is_staff=0',[$uid]))farm_fail('Customer not found.',404);
        $a=farm_account($uid);
        if($delta<0)farm_debit_lots($a,-$delta,null,null);
        farm_post($a,'staff_adjustment',$delta,$reason,$operator);
        farm_notify($uid,sprintf('Staff recorded an egg balance adjustment of %+d.',$delta));
    });
    return ['ok'=>true];
}
function farm_collect(int $operator,int $id,array $d): array {
    if(!farm_flags()['physical'])farm_fail('Verified collection mode is not enabled.',403);
    $q=farm_i($d,'quantity',1,10000);$ref=farm_s($d,'reference',100);
    try{
        $credited=farm_tx(function()use($operator,$id,$q,$ref){
            $tiny=farm_one('SELECT user_id FROM farm_lot WHERE id=?',[$id]);
            if(!$tiny)farm_fail('Farm lot not found.',404);
            $uid=(int)$tiny['user_id'];farm_account($uid);
            $l=farm_one('SELECT * FROM farm_lot WHERE id=? FOR UPDATE',[$id]);
            if(!$l)farm_fail('Farm lot not found.',404);
            if(!(int)$l['remaining_daily'])farm_fail('This plan has no remaining egg collections.',409);
            if((int)$l['verified_available']+$q>(int)$l['remaining_daily']*(int)$l['quantity'])
                farm_fail('This quantity exceeds the remaining allowance for this plan.');
            farm_stmt('INSERT INTO farm_collection(lot_id,actor_id,quantity,reference,created_at) VALUES(?,?,?,?,UTC_TIMESTAMP(6))',[$id,$operator,$q,$ref]);
            farm_stmt('UPDATE farm_lot SET verified_available=verified_available+? WHERE id=?',[$q,$id]);
            reward_farm_milestones($uid,'eggs');
            return farm_credit_due($uid);
        });
    }catch(PDOException $e){
        if(!farm_is_duplicate($e))throw $e;
        farm_fail('This collection reference already exists.',409);
    }
    return ['ok'=>true,'credited'=>$credited];
}
function farm_history(int $uid,array $query): array {
    $v=$query['page']??'1';
    if(!is_string($v)||preg_match('/^[0-9]{1,7}$/D',$v)!==1||($page=(int)$v)<1||$page>1000000)farm_fail('Invalid page.');
    $kind=$query['kind']??'';$status=$query['status']??'';
    if(!in_array($kind,['','purchase','sale'],true)||!in_array($status,['','pending','approved','rejected','cancelled'],true))
        farm_fail('Invalid history filter.');
    $offset=($page-1)*30;
    $orders=farm_orders($uid,false,31,$offset,$kind,$status);
    $ledger=($kind!==''||$status!=='')?[]:farm_ledger($uid,31,$offset);
    return ['orders'=>array_slice($orders,0,30),'history'=>array_slice($ledger,0,30),'page'=>$page,'has_more'=>max(count($orders),count($ledger))>30];
}
function farm_confirmation(?array $u,int $id): never {
    if(!$u || !(bool)($u['is_active']??false)||!farm_flags()['physical'])farm_fail('Purchase confirmation not found.',404);
    $cfg=farm_config();if(!(bool)$cfg['confirmation_enabled'])farm_fail('Purchase confirmation not found.',404);
    $p=[$id];$owner='';
    if(!(bool)$u['is_staff']){$owner=' AND o.user_id=?';$p[]=(int)$u['id'];}
    $r=farm_one("SELECT o.id,o.decided_at,l.quantity FROM farm_order o
        JOIN farm_lot l ON l.order_id=o.id AND l.user_id=o.user_id AND l.quantity=o.quantity
        JOIN farm_manualsettlement s ON s.order_id=o.id AND s.reference=o.settlement_reference AND s.amount_paisa=o.amount_paisa
        WHERE o.id=? AND o.kind='purchase' AND o.status='approved' AND o.checkout_required=1
          AND o.decided_at IS NOT NULL AND o.decided_by_id IS NOT NULL AND o.settlement_reference<>''".$owner,$p);
    if(!$r)farm_fail('Purchase confirmation not found.',404);
    $h=static fn(string $s)=>htmlspecialchars($s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    $title=$h(trim((string)$cfg['confirmation_title'])?:'Farm purchase confirmation');
    $brand=$h(trim((string)$cfg['site_name'])?:'Rehmat Poultry Farm');
    $verified=farm_date($r['decided_at'])->setTimezone(new DateTimeZone('Asia/Karachi'));
    $stamp=$h($verified->format(DATE_ATOM));$date=$h($verified->format('d F Y, H:i T'));$qty=(int)$r['quantity'];
    header('Content-Type: text/html; charset=utf-8');header('Cache-Control: private, no-store');
    echo "<!doctype html><html lang=\"en\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><meta name=\"robots\" content=\"noindex,nofollow,noarchive\"><title>{$title} | {$brand}</title></head><body><main><header><p>{$brand}</p><h1>{$title}</h1></header><dl><dt>Order</dt><dd>#{$id}</dd><dt>Hens fulfilled</dt><dd>{$qty}</dd><dt>Verified on</dt><dd><time datetime=\"{$stamp}\">{$date}</time></dd></dl><p>Farm-issued purchase confirmation only. This is not a government or investment certificate.</p><p>Use your browser’s Print command to print or save this confirmation as a PDF.</p></main></body></html>";
    exit;
}
function farm_param_id(string $v): int {
    $id=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if($id===false)farm_fail('Record not found.',404);
    return $id;
}
function farm_route(string $method,string $path): bool {
    $path=rtrim($path,'/');
    if($path==='/api/orders'){
        farm_require_method($method,'POST'); $uid=(int)actor()['id'];
        respond(farm_order_create($uid,body()),201);
    }
    if($path==='/api/history'){
        farm_require_method($method,'GET'); $uid=(int)actor()['id'];
        respond(farm_history($uid,$_GET));
    }
    if($path==='/api/notifications/read'){
        farm_require_method($method,'POST'); $uid=(int)actor()['id'];
        farm_stmt('UPDATE farm_notice SET `read`=1 WHERE user_id=? AND `read`=0',[$uid]);respond(['ok'=>true]);
    }
    if(preg_match('~^/api/orders/(\d+)/(checkout|proof|cancel)$~D',$path,$m)){
        $id=farm_param_id($m[1]);$uid=(int)actor()['id'];
        switch($m[2]){
            case 'checkout': farm_require_method($method,'GET');respond(farm_checkout($uid,$id));
            case 'proof': farm_require_method($method,'POST');respond(farm_proof($uid,$id),201);
            case 'cancel': farm_require_method($method,'POST');respond(farm_cancel($uid,$id));
        }
    }
    if($path==='/api/staff/orders/payout-schedule'){
        farm_require_method($method,'GET');require_capability('finance');
        $c=farm_config();$open=farm_flags()['operations']&&farm_manual_open($c);
        $minimum=max(1,(int)$c['min_sale_eggs']);$rate=(int)$c['egg_price_paisa'];
        $rows=farm_all("SELECT * FROM (SELECT u.id,u.username,u.first_name,
            COALESCE(SUM(l.sellable_eggs),0) verified_available,
            MIN(CASE WHEN l.remaining_daily>0 THEN l.next_egg_at END) next_collection,
            EXISTS(SELECT 1 FROM farm_order o WHERE o.user_id=u.id AND o.kind='sale' AND o.status='pending') pending_payment
            FROM auth_user u JOIN rehmat_customer_preference p ON p.user_id=u.id
            JOIN farm_lot l ON l.user_id=u.id
            WHERE u.is_staff=0 AND u.is_active=1 AND p.staff_payout_opt_in=1 AND p.payout_cipher IS NOT NULL
            GROUP BY u.id,u.username,u.first_name) AS payout_queue
            WHERE verified_available>0 OR next_collection IS NOT NULL
            ORDER BY (verified_available>0 AND pending_payment=0) DESC,next_collection IS NULL,next_collection,id LIMIT 200");
        foreach($rows as &$r){
            $r['id']=(int)$r['id'];$r['verified_available']=(int)$r['verified_available'];
            $r['estimated_paisa']=$r['verified_available']*$rate;$r['next_collection']=farm_iso($r['next_collection']);
            $r['state']=$r['pending_payment']?'Pending':($open&&$r['verified_available']>=$minimum&&$rate>0?'Ready to prepare':'Waiting');
            unset($r['pending_payment']);
        }unset($r);
        respond(['schedule'=>$rows,'payout_operations'=>$open]);
    }
    if($path==='/api/staff/orders/prepare-customer-payout'){
        farm_require_method($method,'POST');
        $operator=(int)require_capability('finance')['id'];$d=body();
        $id=farm_i($d,'customer_id',1,PHP_INT_MAX);$qty=farm_i($d,'quantity',1,10000);
        $reason=farm_s($d,'reason',240);
        if(($d['confirmed']??false)!==true)farm_fail('Confirm that you are preparing a manual payout, not marking it paid.');
        $prepared=farm_tx(function ()use($operator,$id,$qty,$reason,$d){
            if(!one('SELECT id FROM auth_user WHERE id=? AND is_staff=0 AND is_active=1 FOR UPDATE',[$id]))farm_fail('Active customer not found.',404);
            $pref=one('SELECT staff_payout_opt_in,payout_nonce,payout_cipher FROM rehmat_customer_preference WHERE user_id=? FOR UPDATE',[$id]);
            if(empty($pref['staff_payout_opt_in']))farm_fail('This customer has not allowed staff-initiated payouts.',403);
            $recipient=preference_open_payout($pref,$id,preference_payout_key());
            if(!$recipient)farm_fail('No valid saved payout recipient is available.',409);
            $order=['kind'=>'sale','quantity'=>$qty,'use_saved_payout'=>true];
            if(array_key_exists('lot_id',$d))$order['lot_id']=farm_i($d,'lot_id',1,PHP_INT_MAX);
            $r=farm_order_create($id,$order,$recipient);
            audit_entry($id,$operator,'staff_payout_prepared',$reason);
            return $r;
        });
        respond($prepared,201);
    }
    if(preg_match('~^/api/staff/orders/(\d+)/begin-payout$~D',$path,$m)){
        farm_require_method($method,'POST');$operator=(int)actor(true)['id'];
        respond(farm_begin_payout($operator,farm_param_id($m[1])));
    }
    if(preg_match('~^/api/staff/orders/(\d+)(/proof)?$~D',$path,$m)){
        $id=farm_param_id($m[1]);$operator=(int)actor(true)['id'];
        if(isset($m[2])){farm_require_method($method,'GET');farm_proof_image($id);}
        farm_require_method($method,'POST');respond(farm_decide($operator,$id,body()));
    }
    if(preg_match('~^/api/staff/lots/(\d+)/collection$~D',$path,$m)){
        farm_require_method($method,'POST');$id=farm_param_id($m[1]);$operator=(int)actor(true)['id'];
        respond(farm_collect($operator,$id,body()));
    }
    if(preg_match('~^/api/staff/users/(\d+)/adjust$~D',$path,$m)){
        farm_require_method($method,'POST');$uid=farm_param_id($m[1]);$operator=(int)actor(true)['id'];
        respond(farm_adjust($operator,$uid,body()));
    }
    if(preg_match('~^/purchase-confirmation/(\d+)$~D',$path,$m)){
        farm_require_method($method,'GET');farm_confirmation(current_user(),farm_param_id($m[1]));
    }
    return false;
}
