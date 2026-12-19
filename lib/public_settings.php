<?php
declare(strict_types=1);

function published_terms(bool $locked=false): ?array {
    $row=one("SELECT id,details FROM rehmat_content WHERE kind='policies' AND published=1 AND slug IN ('terms','terms-and-conditions') ORDER BY (slug='terms') DESC,id DESC LIMIT 1".($locked?' FOR UPDATE':''));
    if(!$row)return null;
    $d=json_decode($row['details'],true);
    if(!is_array($d)||empty($d['title'])||empty($d['body']))return null;
    return ['id'=>(int)$row['id'],'title'=>(string)$d['title'],'body'=>(string)$d['body'],
        'version'=>hash('sha256',(int)$row['id']."\n".$d['title']."\n".$d['body'])];
}
function enforce_registration_terms(array $data): ?array {
    // Config lock serializes first-time publication of terms with registration.
    one('SELECT id FROM farm_config WHERE id=1 FOR UPDATE');
    $terms=published_terms(true);
    if(!$terms)return null;
    if(($data['terms_accepted']??false)!==true||!is_string($data['terms_version']??null)||!hash_equals($terms['version'],$data['terms_version']))
        reject('Read and accept the current terms of the farm before registering. Reload if they changed.',409);
    return $terms;
}
function record_terms_acceptance(int $uid,?array $terms): void {
    if(!$terms)return;
    write('INSERT INTO rehmat_terms_acceptance(user_id,content_id,version,title,body,accepted_at) VALUES(?,?,?,?,?,?)',
        [$uid,$terms['id'],$terms['version'],$terms['title'],$terms['body'],utc_now()]);
}
function public_farm_stats(): ?array {
    if(empty(cfg()['show_public_stats']))return null;
    $r=one("SELECT
      (SELECT COUNT(*) FROM farm_account a JOIN auth_user u ON u.id=a.user_id WHERE u.is_active=1 AND u.is_staff=0) customers,
      (SELECT COALESCE(SUM(quantity),0) FROM farm_lot WHERE remaining_daily>0) active_hens,
      (SELECT COALESCE(SUM(delta),0) FROM farm_entry WHERE kind IN ('first_egg','egg_credit') AND delta>0) verified_eggs,
      (SELECT COALESCE(SUM(o.quantity),0) FROM farm_order o JOIN farm_manualsettlement s ON s.order_id=o.id WHERE o.kind='sale' AND o.status='approved') sold_eggs,
      (SELECT COUNT(*) FROM farm_order o JOIN farm_manualsettlement s ON s.order_id=o.id WHERE o.kind='purchase' AND o.status='approved') fulfilled_orders");
    return array_map(static fn($x)=>(int)$x,$r?:[]);
}
