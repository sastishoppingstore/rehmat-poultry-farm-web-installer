<?php
declare(strict_types=1);
function customer_stats(int $id): array {
    $o=one("SELECT COALESCE(SUM(CASE WHEN kind='purchase' AND status='pending' THEN quantity ELSE 0 END),0) pending_hens,
      COALESCE(SUM(CASE WHEN kind='sale' AND status='pending' THEN quantity ELSE 0 END),0) pending_eggs,
      COALESCE(SUM(CASE WHEN kind='sale' AND status='approved' THEN quantity ELSE 0 END),0) eggs_sold 
      FROM farm_order WHERE user_id=?",[$id]);
    $l=one("SELECT COALESCE(SUM(CASE WHEN remaining_daily>0 THEN quantity ELSE 0 END),0) active_hens FROM farm_lot WHERE user_id=?",[$id]);
    $e=one("SELECT COALESCE(SUM(delta),0) credited_eggs FROM farm_entry WHERE user_id=? AND kind IN('first_egg','egg_credit')",[$id]);
    $p=one("SELECT COALESCE(SUM(CASE WHEN o.kind='purchase' THEN s.amount_paisa ELSE 0 END),0) purchased_paisa,
      COALESCE(SUM(CASE WHEN o.kind='sale' THEN s.amount_paisa ELSE 0 END),0) settled_paisa
      FROM farm_manualsettlement s JOIN farm_order o ON o.id=s.order_id WHERE o.user_id=? AND o.status='approved'",[$id]);
    return array_map(static fn($v)=>(int)$v,$o+$l+$e+$p);
}
function export_routes(string $method,string $path): bool {
    $path=rtrim($path,'/');
    if(!in_array($path,['/api/history/export','/api/staff/orders/export'],true))return false;
    if($method!=='GET')reject('Method not allowed.',405);
    $staff=$path==='/api/staff/orders/export';$u=actor($staff);
    rate_limit($staff?'export-staff':'export-history',10);
    $filter=$staff?'':'WHERE o.user_id=?';
    $query=stmt("SELECT o.id,o.kind,o.quantity,o.status,o.amount_paisa,o.created_at,CASE WHEN s.id IS NULL THEN 0 ELSE 1 END reconciled
      FROM farm_order o LEFT JOIN farm_manualsettlement s ON s.order_id=o.id $filter ORDER BY o.id DESC LIMIT 10000",$staff?[]:[(int)$u['id']]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="'.($staff?'rehmat-orders':'rehmat-my-activity').'.csv"');
    $out=fopen('php://output','wb');
    fputcsv($out,['Order ID','Request type','Quantity','Status','Quoted paisa','Created UTC','External transfer reconciled'],',','"','');
    while($r=$query->fetch()){
        $kind=in_array($r['kind'],['purchase','sale'],true)?$r['kind']:'unknown';
        $status=in_array($r['status'],['pending','approved','rejected'],true)?$r['status']:'unknown';
        fputcsv($out,[(int)$r['id'],$kind,(int)$r['quantity'],$status,(int)$r['amount_paisa'],iso($r['created_at']),$r['reconciled']?'yes':'no'],',','"','');
    }
    fclose($out);exit;
}

function admin_event(int $actor,string $kind,string $summary): void {
    write('INSERT INTO rehmat_admin_event(actor_id,kind,summary,created_at) VALUES(?,?,?,?)',[$actor,$kind,$summary,utc_now()]);
}
function audit_routes(string $method,string $path): bool {
    if(rtrim($path,'/')!=='/api/staff/audit')return false;
    if($method!=='GET')reject('Method not allowed.',405);
    $u=actor(true);
    $view=$_GET['area']??'all';
    if(!is_string($view)||!in_array($view,['all','settings','accounts','payments','points','support'],true))reject('Invalid audit filter.');
    $query="SELECT e.area,e.action,e.object_id,e.at_utc,u.username AS actor FROM (
      SELECT 'settings' area,kind action,id object_id,created_at at_utc,actor_id FROM rehmat_admin_event
      UNION ALL SELECT 'accounts',kind,user_id,created_at,actor_id FROM farm_entry WHERE actor_id IS NOT NULL AND kind NOT IN ('first_egg','egg_credit','sale_reserved','sale_refund')
      UNION ALL SELECT 'payments',CONCAT(kind,'_',status),id,decided_at,decided_by_id FROM farm_order WHERE decided_by_id IS NOT NULL AND decided_at IS NOT NULL
      UNION ALL SELECT 'points','points_adjusted',user_id,created_at,actor_id FROM farm_rewardentry WHERE actor_id IS NOT NULL
      UNION ALL SELECT 'support','staff_reply',ticket_id,created_at,author_id FROM rehmat_support_message WHERE sender='staff'
    ) e JOIN auth_user u ON e.actor_id=u.id";
    // Summaries contain no credentials, payment numbers, or private ticket messages.
    $data=rows($query.($view==='all'?'':" WHERE e.area=?")." ORDER BY e.at_utc DESC LIMIT 200",$view==='all'?[]:[$view]);
    foreach($data as &$r){$r['at_utc']=iso($r['at_utc']);$r['object_id']=(int)$r['object_id'];}
    respond(['events'=>$data]);
}
