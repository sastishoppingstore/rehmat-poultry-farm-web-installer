<?php
declare(strict_types=1);
// For the authorized hosting administrator only. Never expose this as an HTTP installer.
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/lib/common.php';
require dirname(__DIR__).'/lib/reports.php';
$file=getenv('REHMAT_CONFIG_FILE')?:dirname(__DIR__).'/private/config.php';
if(!is_file($file)){fwrite(STDERR,"Missing private configuration.\n");exit(1);}
$GLOBALS['rehmat_settings']=require $file;
fwrite(STDOUT,'Existing staff username: ');
$username=strtolower(trim((string)fgets(STDIN)));
if(!preg_match('/\A[a-z0-9][a-z0-9_.-]{2,39}\z/',$username)){fwrite(STDERR,"Invalid username.\n");exit(1);}
try{
 $new=bin2hex(random_bytes(20));
 tx(function()use($username,$new){
    $u=one('SELECT id FROM auth_user WHERE username=? AND is_staff=1 AND is_active=1 FOR UPDATE',[$username]);
    if(!$u)reject('No active staff account matched.');
    $id=(int)$u['id'];
    write('UPDATE auth_user SET password=?,rehmat_epoch=rehmat_epoch+1 WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$id]);
    write('DELETE FROM rehmat_reset WHERE user_id=?',[$id]);
    write('DELETE FROM rehmat_recovery WHERE user_id=?',[$id]);
    write('DELETE FROM rehmat_remember WHERE user_id=?',[$id]);
    admin_event($id,'staff_cli_reset','Staff credentials rotated by an authorized hosting operator.');
 });
 fwrite(STDOUT,"New staff password (use privately and change after logging in): $new\n");
}catch(Throwable $e){
 fwrite(STDERR,($e instanceof HttpError?$e->getMessage():'Password rotation failed.')."\n");
 exit(1);
}
