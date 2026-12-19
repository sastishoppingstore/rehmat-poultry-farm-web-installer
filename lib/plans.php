<?php
declare(strict_types=1);

const PLAN_MAX_STOCK = 1000000;

function plan_id(mixed $raw, bool $nullable=false): ?int {
    if ($nullable && $raw===null) return null;
    if (!is_int($raw) || $raw<1 || $raw>9007199254740991) reject('Choose a valid hen plan.');
    return $raw;
}
function plan_count_ever(): bool {
    return one('SELECT id FROM rehmat_plan ORDER BY id LIMIT 1')!==null;
}
function plan_stock_entry(int $plan,?int $order,?int $actor,string $kind,int $delta,string $reason): void {
    write('INSERT INTO rehmat_plan_stock(plan_id,order_id,actor_id,kind,quantity_delta,reason,created_at) VALUES(?,?,?,?,?,?,UTC_TIMESTAMP(6))',
        [$plan,$order,$actor,$kind,$delta,$reason]);
}
function plan_row_snapshot(array $r): array {
    $p=[];
    foreach (['id','price_paisa','duration_days','max_per_order','referral_points'] as $k) $p[$k]=(int)$r[$k];
    foreach (['name','description','terms'] as $k) $p[$k]=(string)$r[$k];
    $p['daily_eggs']=1;
    return $p;
}
function plan_parse_snapshot(mixed $raw): ?array {
    if (!is_string($raw) || $raw==='') return null;
    $v=json_decode($raw,true);
    if (!is_array($v)) return null;
    foreach (['id','price_paisa','duration_days','max_per_order','referral_points','name','description','terms'] as $key)
        if (!array_key_exists($key,$v)) return null;
    return plan_row_snapshot($v);
}
function plan_path(int $id,?string $rev=null): string {
    return url_for('/api/plans/'.$id.'/image/').($rev===null?'':'?v='.rawurlencode($rev));
}
function plan_list(bool $staff): array {
    $data=rows('SELECT id,name,description,terms,price_paisa,duration_days,stock,max_per_order,referral_points,active,revision FROM rehmat_plan'.
        ($staff?'':' WHERE active=1').' ORDER BY id');
    $plans=[];
    foreach($data as $r){
        $plan=plan_row_snapshot($r);
        $plan['stock']=(int)$r['stock'];
        $plan['active']=(bool)$r['active'];
        $plan['has_image']=$r['revision']!==null;
        $plan['image_url']=$plan['has_image']?plan_path($plan['id'],(string)$r['revision']):null;
        $plans[]=$plan;
    }
    return ['plans'=>$plans,'catalog_required'=>$staff?count($data)>0:($plans!==[]||plan_count_ever())];
}
function plan_save(int $actor,array $d): array {
    $id=plan_id($d['id']??null,true);
    $name=sval($d,'name',100);
    $desc=sval($d,'description',1200,false);
    $terms=sval($d,'terms',2500,false);
    $price=integer($d,'price_paisa',1,100000000);
    $period=integer($d,'duration_days',1,365);
    $max=integer($d,'max_per_order',1,100);
    $points=integer($d,'referral_points',0,10000);
    if(!is_bool($d['active']??null))reject('Choose whether this plan is available.');
    $active=$d['active']?1:0;
    $stock=$id===null?integer($d,'stock',0,PLAN_MAX_STOCK):null;
    return tx(function()use($id,$name,$desc,$terms,$price,$period,$max,$points,$active,$stock,$actor){
        // New catalog creation and legacy-plan checkout are serialized by the config row.
        if($id===null){
            if(!one('SELECT id FROM farm_config WHERE id=1 FOR UPDATE'))reject('Rehmat configuration unavailable.',503);
            write('INSERT INTO rehmat_plan (name,description,terms,price_paisa,duration_days,stock,max_per_order,referral_points,active,created_by_id,updated_by_id,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP(6),UTC_TIMESTAMP(6))',
                [$name,$desc,$terms,$price,$period,$stock,$max,$points,$active,$actor,$actor]);
            $id=(int)db()->lastInsertId();
            if($stock>0)plan_stock_entry($id,null,$actor,'initial',$stock,'Opening inventory');
            return ['id'=>$id,'ok'=>true];
        }
        if(!one('SELECT id FROM rehmat_plan WHERE id=? FOR UPDATE',[$id]))reject('Plan not found.',404);
        // Edits cannot overwrite current availability. Adjust Stock is a separate audited transaction.
        write('UPDATE rehmat_plan SET name=?,description=?,terms=?,price_paisa=?,duration_days=?,max_per_order=?,referral_points=?,active=?,updated_by_id=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?',
            [$name,$desc,$terms,$price,$period,$max,$points,$active,$actor,$id]);
        return ['id'=>$id,'ok'=>true];
    });
}
function plan_stock_adjust(int $actor,int $id,array $d): array {
    $delta=integer($d,'delta',-PLAN_MAX_STOCK,PLAN_MAX_STOCK);
    if($delta===0)reject('Enter a non-zero inventory change.');
    $reason=sval($d,'reason',300);
    return tx(function()use($actor,$id,$delta,$reason){
        $plan=one('SELECT stock FROM rehmat_plan WHERE id=? FOR UPDATE',[$id]);
        if(!$plan)reject('Plan not found.',404);
        $held=(int)(one('SELECT COALESCE(SUM(quantity),0) n FROM farm_order WHERE plan_id=? AND plan_stock_held=1',[$id])['n']??0);
        $next=(int)$plan['stock']+$delta;
        if($next<0||$next+$held>PLAN_MAX_STOCK)reject('That change is outside the possible stock range.',409);
        write('UPDATE rehmat_plan SET stock=?,updated_by_id=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?',[$next,$actor,$id]);
        plan_stock_entry($id,null,$actor,'adjust',$delta,$reason);
        return ['id'=>$id,'stock'=>$next,'ok'=>true];
    });
}
function plan_image_update(int $actor,int $id): array {
    $ctype=strtolower($_SERVER['CONTENT_TYPE']??'');
    if(str_starts_with($ctype,'multipart/form-data;')){
        rate_limit('plan-image',15);
        $file=$_FILES['image']??null;
        if(!is_array($file))reject('Choose an image for the plan.');
        $data=sanitize_image($file);
        $revision=bin2hex(random_bytes(16));
    }else{
        if(!str_starts_with($ctype,'application/json')||(body()['remove']??null)!==true)
            reject('Choose an image or ask to remove the existing image.',415);
        $data=null;$revision=null;
    }
    tx(function()use($id,$actor,$data,$revision){
        if(!one('SELECT id FROM rehmat_plan WHERE id=? FOR UPDATE',[$id]))reject('Plan not found.',404);
        $s=db()->prepare('UPDATE rehmat_plan SET image=?,revision=?,updated_by_id=?,updated_at=UTC_TIMESTAMP(6) WHERE id=?');
        $s->bindValue(1,$data,$data===null?PDO::PARAM_NULL:PDO::PARAM_LOB);
        $s->bindValue(2,$revision,$revision===null?PDO::PARAM_NULL:PDO::PARAM_STR);
        $s->bindValue(3,$actor,PDO::PARAM_INT);$s->bindValue(4,$id,PDO::PARAM_INT);$s->execute();
    });
    return ['ok'=>true,'id'=>$id,'has_image'=>$revision!==null,'image_url'=>$revision!==null?plan_path($id,$revision):null];
}
function plan_image_output(int $id): never {
    $p=one('SELECT active,image,revision FROM rehmat_plan WHERE id=?',[$id]);
    if(!$p||$p['revision']===null||(!$p['active']&&!(current_user()['is_staff']??false)))reject('Plan image not found.',404);
    $v=$p['image'];
    if(is_resource($v))$v=stream_get_contents($v);
    if(!is_string($v))reject('Plan image not found.',404);
    header('Content-Type: image/jpeg');header('Cache-Control: private, no-store');header('X-Content-Type-Options: nosniff');
    echo $v;exit;
}
function plan_route(string $method,string $path): bool {
    $path=rtrim($path,'/');
    if($path==='/api/plans'){
        if($method!=='GET')reject('Method not allowed.',405);
        respond(plan_list(false));
    }
    if($path==='/api/staff/plans'){
        $operator=(int)actor(true)['id'];
        if($method==='GET')respond(plan_list(true));
        if($method!=='POST')reject('Method not allowed.',405);
        $d=body();
        if(($d['action']??'save')!=='save')reject('Unknown plan action.');
        respond(plan_save($operator,$d));
    }
    if(preg_match('#^/api/staff/plans/([1-9][0-9]{0,15})/(stock|image)$#D',$path,$m)){
        if($method!=='POST')reject('Method not allowed.',405);
        $operator=(int)actor(true)['id'];$id=(int)$m[1];
        if($m[2]==='stock')respond(plan_stock_adjust($operator,$id,body()));
        respond(plan_image_update($operator,$id));
    }
    if(preg_match('#^/api/plans/([1-9][0-9]{0,15})/image$#D',$path,$m)){
        if($method!=='GET')reject('Method not allowed.',405);
        plan_image_output((int)$m[1]);
    }
    return false;
}
