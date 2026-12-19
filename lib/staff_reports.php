<?php
declare(strict_types=1);
function report_period(): array {
    $tz=new DateTimeZone('Asia/Karachi');
    $today=new DateTimeImmutable('today',$tz);
    $make=static function(mixed $s,DateTimeImmutable $fallback)use($tz): DateTimeImmutable {
        if($s===null||$s==='')return $fallback;
        if(!is_string($s)||!preg_match('/\A\d{4}-\d{2}-\d{2}\z/',$s))reject('Use a report date in YYYY-MM-DD format.');
        $d=DateTimeImmutable::createFromFormat('!Y-m-d',$s,$tz);
        if(!$d||$d->format('Y-m-d')!==$s)reject('Invalid report date.');
        return $d;
    };
    $start=$make($_GET['from']??null,$today->modify('-29 days'));
    $end=$make($_GET['to']??null,$today);
    if($end<$start||(int)$start->diff($end)->days>365)reject('Select a period of up to 366 days.');
    $UTC=new DateTimeZone('UTC');
    $w=['o.created_at >= ?','o.created_at < ?'];
    $p=[$start->setTimezone($UTC)->format('Y-m-d H:i:s'),$end->modify('+1 day')->setTimezone($UTC)->format('Y-m-d H:i:s')];
    $status=$_GET['status']??'';
    if(!in_array($status,['','pending','approved','rejected','cancelled'],true))reject('Invalid report status.');
    if($status!==''){$w[]='o.status=?';$p[]=$status;}
    $id=$_GET['plan_id']??'';
    if($id!==''){
        if(!is_string($id)||!preg_match('/\A[1-9][0-9]{0,14}\z/',$id))reject('Invalid report plan.');
        $w[]='o.plan_id=?';$p[]=(int)$id;
    }
    return [['from'=>$start->format('Y-m-d'),'to'=>$end->format('Y-m-d'),'status'=>$status,'plan_id'=>$id===''?null:(int)$id],implode(' AND ',$w),$p];
}

function staff_report_routes(string $method,string $path): bool {
    $path=rtrim($path,'/');
    if(!in_array($path,['/api/staff/reports','/api/staff/reports/export','/api/staff/reports/print'],true))return false;
    if($method!=='GET')reject('Method not allowed.',405);
    $who=require_capability('finance','operations');
    $finance=has_capability($who,'finance');
    rate_limit('staff-report:'.(int)$who['id'],30);
    [$period,$where,$params]=report_period();
    $join=" FROM farm_order o LEFT JOIN rehmat_plan hp ON hp.id=o.plan_id".($finance?' LEFT JOIN farm_manualsettlement s ON s.order_id=o.id':'')." WHERE $where";
    $cash=$finance?",COALESCE(SUM(o.amount_paisa),0) amount_paisa,COALESCE(SUM(s.amount_paisa),0) settled_paisa":"";
    $result=one("SELECT COUNT(*) requests, COALESCE(SUM(o.status='approved'),0) approved,
        COALESCE(SUM(CASE WHEN o.kind='sale' AND o.status='approved' THEN o.quantity ELSE 0 END),0) eggs_sold".$cash.$join,$params);
    $summary=array_map(static fn($x)=>(int)$x,$result?:[]);
    $series=rows("SELECT DATE(CONVERT_TZ(o.created_at,'+00:00','+05:00')) day, COUNT(*) requests,
      SUM(o.status='approved') approved".$join." GROUP BY day ORDER BY day",$params);
    foreach($series as &$a){$a['requests']=(int)$a['requests'];$a['approved']=(int)$a['approved'];}unset($a);
    $limit=$path==='/api/staff/reports/export'?10000:($path==='/api/staff/reports/print'?500:200);
    $fields=$finance?',o.amount_paisa':'';
    $q=rows("SELECT o.id,o.kind,o.quantity,o.status,o.created_at,
      COALESCE(JSON_UNQUOTE(JSON_EXTRACT(o.plan_snapshot,'$.name')),hp.name,'') plan_name".$fields.$join." ORDER BY o.created_at DESC,o.id DESC LIMIT $limit",$params);
    foreach($q as &$a){
        $a['id']=(int)$a['id'];$a['quantity']=(int)$a['quantity'];$a['created_at']=iso($a['created_at']);
        if($finance)$a['amount_paisa']=(int)$a['amount_paisa'];
    }unset($a);
    if($path==='/api/staff/reports')respond(['period'=>$period,'summary'=>$summary,'series'=>$series,'rows'=>$q,'row_limit'=>$limit]);
    $head=['Order','Kind','Quantity','Status','Recorded UTC','Plan'];
    if($finance)$head[]='Quoted paisa';
    $safe_row=static fn(array $r):array=>$finance?[$r['id'],$r['kind'],$r['quantity'],$r['status'],$r['created_at'],$r['plan_name'],$r['amount_paisa']]:[$r['id'],$r['kind'],$r['quantity'],$r['status'],$r['created_at'],$r['plan_name']];
    if($path==='/api/staff/reports/export'){
        header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="rehmat-staff-report.csv"');
        $out=fopen('php://output','wb');fputcsv($out,$head,',','"','');
        foreach($q as $item){
            $line=$safe_row($item);
            foreach($line as &$cell)if(is_string($cell)&&preg_match('/\A\s*[=+\-@\r\t]/u',$cell))$cell="'".$cell;unset($cell);
            fputcsv($out,$line,',','"','');
        }
        fclose($out);exit;
    }
    $h=static fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="en"><meta charset="utf-8"><title>Rehmat staff report</title><main><h1>Rehmat staff report</h1><p>'.$h($period['from']).' to '.$h($period['to']).' (Pakistan time)</p><p>Total requests: '.$h($summary['requests']).'. Showing up to '.$limit.' rows. Use browser Print to save as PDF.</p><table><thead><tr>';
    foreach($head as $field)echo '<th scope="col">'.$h($field).'</th>';
    echo '</tr></thead><tbody>';
    foreach($q as $item){echo '<tr>';foreach($safe_row($item) as $v)echo '<td>'.$h($v).'</td>';echo '</tr>';}
    echo '</tbody></table></main></html>';exit;
}
