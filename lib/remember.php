<?php
declare(strict_types=1);
function remember_name(): string { return 'RehmatRemember_'.substr(hash('sha256',(string)$GLOBALS['rehmat_base']),0,12); }
function remember_browser(?string $value,int $expiry=0): void {
    setcookie(remember_name(),$value??'',[
        'expires'=>$value===null?1:$expiry,
        'path'=>($GLOBALS['rehmat_base']?:'').'/',
        'secure'=>!setting('local_dev',false),'httponly'=>true,'samesite'=>'Lax'
    ]);
}
function remember_parts():array {
    $value=$_COOKIE[remember_name()]??'';
    if(!is_string($value)||!preg_match('/\A([a-f0-9]{32})\.([a-f0-9]{64})\z/',$value,$m))return [null,null];
    return [$m[1],$m[2]];
}
function remember_clear(): void {
    [$selector,$proof]=remember_parts();
    if($selector&&$proof)write('DELETE FROM rehmat_remember WHERE selector=? AND token_hash=?',[$selector,hash('sha256',$proof)]);
    remember_browser(null);
}
function remember_issue(array $u): void {
    $selector=bin2hex(random_bytes(16));$proof=bin2hex(random_bytes(32));
    $until=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->modify('+30 days');
    write('DELETE FROM rehmat_remember WHERE user_id=? AND expires_at<=?',[(int)$u['id'],utc_now()]);
    write('INSERT INTO rehmat_remember(selector,token_hash,user_id,epoch,expires_at) VALUES(?,?,?,?,?)',[$selector,hash('sha256',$proof),(int)$u['id'],(int)$u['rehmat_epoch'],$until->format('Y-m-d H:i:s.u')]);
    remember_browser($selector.'.'.$proof,$until->getTimestamp());
}
function remember_resume(): void {
    if(isset($_SESSION['uid']))return;
    [$selector,$proof]=remember_parts();
    if(!$selector||!$proof)return;
    $resume=tx(function()use($selector,$proof){
        $found=one('SELECT r.user_id FROM rehmat_remember r WHERE r.selector=?',[$selector]);
        if(!$found)return null;
        $u=one('SELECT id,username,is_staff,is_active,rehmat_epoch FROM auth_user WHERE id=? FOR UPDATE',[(int)$found['user_id']]);
        $r=one('SELECT * FROM rehmat_remember WHERE selector=? AND expires_at>? FOR UPDATE',[$selector,utc_now()]);
        if(!$u||!$r||!$u['is_active']||(int)$u['rehmat_epoch']!==(int)$r['epoch']||!hash_equals($r['token_hash'],hash('sha256',$proof)))return null;
        $next=bin2hex(random_bytes(32));
        write('UPDATE rehmat_remember SET token_hash=? WHERE selector=?',[hash('sha256',$next),$selector]);
        return ['user'=>$u,'proof'=>$next,'expiry'=>(new DateTimeImmutable($r['expires_at'],new DateTimeZone('UTC')))->getTimestamp()];
    });
    if($resume){
        session_user($resume['user']);
        remember_browser($selector.'.'.$resume['proof'],$resume['expiry']);
    }
}
