<?php
declare(strict_types=1);
function announcement_routes(string $method,string $path): bool {
    if(rtrim($path,'/')!=='/api/staff/announcements')return false;
    $u=require_capability('content');
    if($method==='GET'){
        $r=rows('SELECT id,title,body,created_at,published_at,delivered FROM rehmat_announcement ORDER BY id DESC LIMIT 100');
        foreach($r as &$x){$x['id']=(int)$x['id'];$x['delivered']=(int)$x['delivered'];$x['created_at']=iso($x['created_at']);$x['published_at']=iso($x['published_at']);}unset($x);
        respond(['announcements'=>$r]);
    }
    if($method!=='POST')reject('Method not allowed.',405);
    $d=body();$action=$d['action']??'save';$actor=(int)$u['id'];
    if($action==='save'){
        $title=sval($d,'title',90);$content=sval($d,'body',150);
        $id=array_key_exists('id',$d)?integer($d,'id',1,PHP_INT_MAX):null;
        $result=tx(function()use($id,$title,$content,$actor){
            if($id===null){
                write('INSERT INTO rehmat_announcement(title,body,author_id,created_at) VALUES(?,?,?,?)',[$title,$content,$actor,utc_now()]);
                return (int)db()->lastInsertId();
            }
            $a=one('SELECT id,published_at FROM rehmat_announcement WHERE id=? FOR UPDATE',[$id]);
            if(!$a)reject('Announcement not found.',404);
            if($a['published_at']!==null)reject('A sent announcement cannot be changed. Create a new draft instead.',409);
            write('UPDATE rehmat_announcement SET title=?,body=? WHERE id=?',[$title,$content,$id]);
            return $id;
        });
        respond(['id'=>$result,'ok'=>true]);
    }
    if($action!=='publish'||($d['confirmed']??false)!==true)reject('Confirm sending this draft to opted-in customer accounts.');
    $id=integer($d,'id',1,PHP_INT_MAX);
    $n=tx(function()use($id,$actor){
        $a=one('SELECT id,title,body,published_at FROM rehmat_announcement WHERE id=? FOR UPDATE',[$id]);
        if(!$a)reject('Announcement not found.',404);
        if($a['published_at']!==null)reject('This announcement has already been sent.',409);
        $now=utc_now();
        $n=write("INSERT INTO farm_notice(text,`read`,created_at,user_id)
             SELECT ?,0,?,u.id FROM auth_user u JOIN rehmat_customer_preference p ON p.user_id=u.id
             WHERE u.is_staff=0 AND u.is_active=1 AND p.announcements_opt_in=1",[$a['title'].' — '.$a['body'],$now]);
        write('UPDATE rehmat_announcement SET published_at=?,sent_by=?,delivered=? WHERE id=?',[$now,$actor,$n,$id]);
        admin_event($actor,'announcement_published',"Sent in-app announcement #$id to opted-in customers.");
        return $n;
    });
    respond(['ok'=>true,'delivered'=>$n]);
}
