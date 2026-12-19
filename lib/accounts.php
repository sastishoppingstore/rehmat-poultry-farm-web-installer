<?php
declare(strict_types=1);
function public_config(): array {
    $c=cfg(); $o=[];
    foreach(['channel_url','contact_url','group_url','ceo_url','hen_price_paisa','egg_price_paisa','plan_days','referral_points','team_label','site_name','tagline','support_note','confirmation_enabled','confirmation_title','support_enabled','theme','hen_label','min_sale_eggs','max_sale_eggs','max_purchase_hens','show_public_stats','sale_by_lot','withdrawals_enabled'] as $k) $o[$k]=$c[$k];
    foreach(['hen_price_paisa','egg_price_paisa','plan_days','referral_points','min_sale_eggs','max_sale_eggs','max_purchase_hens'] as $k)$o[$k]=(int)$o[$k];
    $o['confirmation_enabled']=(bool)$o['confirmation_enabled'];
    $o['support_enabled']=(bool)$o['support_enabled'];
    $o['show_public_stats']=(bool)$o['show_public_stats'];
    $o['sale_by_lot']=(bool)$o['sale_by_lot'];
    $o['withdrawals_enabled']=(bool)$o['withdrawals_enabled'];
    $raw=json_decode((string)$c['quick_quantities'],true) ?: [1,3,5,10];
    $o['quick_quantities']=array_values(array_filter($raw,static fn($n)=>is_int($n)&&$n<=(int)$c['max_purchase_hens'])) ?: [1];
    $o['faq_list']=json_decode((string)$c['faq_list'],true) ?: [];
    $o['page_copy']=json_decode((string)$c['page_copy']) ?: new stdClass();
    return $o;
}
function session_user(?array $u): void {
    session_regenerate_id(true);
    $_SESSION['csrf']=bin2hex(random_bytes(32));
    if($u){$_SESSION['uid']=(int)$u['id'];$_SESSION['epoch']=(int)$u['rehmat_epoch'];}
    else {unset($_SESSION['uid'],$_SESSION['epoch']);}
    csrf_cookie();
}
function raw_user(int $id): ?array {return one('SELECT * FROM auth_user WHERE id=?',[$id]);}
function account_payload(?array $u): array {
    $base=['user'=>null,'settings'=>public_config(),'eggs'=>0,'points'=>0,'farm'=>[],'orders'=>[],'history'=>[],'notifications'=>[],'money_enabled'=>false,'manual_payments'=>false,'physical_mode'=>(bool)setting('physical_farm',false),'farm_operations_enabled'=>(bool)setting('farm_operations',false)];
    $base['terms']=published_terms();
    $base['public_stats']=!$u?public_farm_stats():null;
    if(!$u)return $base;
    $uid=(int)$u['id'];$base['user']=['id'=>$uid,'username'=>$u['username'],'display_name'=>$u['first_name'],'is_staff'=>(bool)$u['is_staff'],'active'=>(bool)$u['is_active']];
    if($u['is_staff']) { $base['user']['role']=actor_role($u);$base['user']['capabilities']=actor_capabilities($u);return $base; }
    $a=one('SELECT * FROM farm_account WHERE user_id=?',[$uid]);
    if(!$a)reject('Record not found.',404);
    $t=one('SELECT COUNT(*) AS total, COALESCE(SUM(first_fulfilled_at IS NOT NULL),0) AS filled FROM farm_account WHERE referrer_id=?',[$uid]);
    return array_replace($base,['eggs'=>(int)$a['egg_balance'],'points'=>(int)$a['points_balance'],'referral_code'=>$u['username'],
        'stats'=>customer_stats($uid),'referrals_count'=>(int)$t['total'],'fulfilled_referrals_count'=>(int)$t['filled'],'manual_payments'=>(bool)setting('farm_operations',false)&&farm_manual_open(cfg()),
        'farm'=>farm_lots($uid),'orders'=>farm_orders($uid),'history'=>farm_ledger($uid),'notifications'=>farm_notices($uid)]);
}
function user_name(array $d): string {
    $v=strtolower(sval($d,'username',40));
    if(!preg_match('/\A[a-z0-9]{3,40}\z/',$v))reject('Use 3–40 letters or digits. No spaces.');
    return $v;
}
function contact_whatsapp(array $d): string {
    $p=preg_replace('/[\s-]+/','',sval($d,'whatsapp',25,false));
    if(preg_match('/\A\+923[0-9]{9}\z/',$p))$p='0'.substr($p,3);
    if($p!==''&&!preg_match('/\A03[0-9]{9}\z/',$p))reject('Enter a Pakistani WhatsApp number, or leave it blank.');
    return $p;
}
function remember_choice(array $d): bool {
    $r=$d['remember']??false;
    if(!is_bool($r))reject('Invalid remember-device choice.');
    return $r;
}
function account_password(array $d,string $username): string {
    $v=sval($d,'password',72);$l=strtolower($v);
    if(strlen($v)>72||strlen($v)<12||!preg_match('/[A-Za-z]/',$v)||!preg_match('/[^A-Za-z]/',$v)||str_contains($l,strtolower($username))||preg_match('/44123456789|password123|qwerty123|1234567890/i',$v))
        reject('Use at least 12 characters and a long, unique password unrelated to your username.');
    return $v;
}
function create_identity(string $uname,string $pass,?int $ref=null,bool $staff=false,string $phone='',?bool $super=null): int {
    try {
        return tx(function()use($uname,$pass,$ref,$staff,$phone,$super){
            write("INSERT INTO auth_user(password,is_superuser,username,first_name,last_name,is_staff,is_active,date_joined) VALUES(?,?,?,'','',?,1,?)",[password_hash($pass,PASSWORD_DEFAULT),($super??$staff)?1:0,$uname,$staff?1:0,utc_now()]);
            $uid=(int)db()->lastInsertId();
            if(!$staff)write('INSERT INTO farm_account(egg_balance,points_balance,referrer_id,user_id,whatsapp) VALUES(0,0,?,?,?)',[$ref,$uid,$phone]);
            return $uid;
        });
    }catch(PDOException $e){if(duplicate($e))reject('Unable to register with these details.',409);throw $e;}
}
function issue_recovery(int $uid): string {
    $code=bin2hex(random_bytes(16));
    write('INSERT INTO rehmat_recovery(user_id,code_hash,created_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE code_hash=VALUES(code_hash),created_at=VALUES(created_at)',[$uid,hash('sha256',$code),utc_now()]);
    return strtoupper(implode('-',str_split($code,4)));
}
function issue_reset(array $u,bool $unused=false,bool $staff_setup=false): string {
    if(!$u['is_active']||((bool)$u['is_staff']!==$staff_setup)||($staff_setup&&!empty($u['is_superuser'])))reject('Choose an active account of the correct type.',409);
    $origin=rtrim((string)setting('public_origin'),'/');
    if(!preg_match('#\Ahttps?://[A-Za-z0-9.:-]+\z#',$origin)||(!setting('local_dev',false)&&!str_starts_with($origin,'https://')))
        throw new RuntimeException('Invalid public origin.');
    $token=bin2hex(random_bytes(32));
    $ends=(new DateTimeImmutable('now',new DateTimeZone('UTC')))->modify('+30 minutes')->format('Y-m-d H:i:s.u');
    tx(function()use($u,$token,$ends,$staff_setup){
        $target=one('SELECT id FROM auth_user WHERE id=? AND is_active=1 AND is_staff=? FOR UPDATE',[(int)$u['id'],$staff_setup?1:0]);
        if(!$target)reject('Choose an active customer account.',409);
        write('DELETE FROM rehmat_reset WHERE user_id=?',[(int)$u['id']]);
        write('INSERT INTO rehmat_reset(user_id,token_hash,expires_at,created_at,purpose) VALUES(?,?,?,?,?)',[(int)$u['id'],hash('sha256',$token),$ends,utc_now(),$staff_setup?'staff_setup':'customer']);
    });
    return $origin.url_for('/').'#reset/'.(int)$u['id'].'/'.$token;
}
function redeem_password(array $u,array $d): string {
    $uid=(int)$u['id'];$pass=account_password($d,$u['username']);
    write('UPDATE auth_user SET password=?,rehmat_epoch=rehmat_epoch+1 WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),$uid]);
    write('DELETE FROM rehmat_reset WHERE user_id=?',[$uid]);
    write('DELETE FROM rehmat_remember WHERE user_id=?',[$uid]);
    return issue_recovery($uid);
}
function audit_entry(int $uid,int $actor,string $kind,string $reason): void {
    write('INSERT INTO farm_entry(kind,delta,reason,created_at,actor_id,user_id) VALUES(?,0,?,?,?,?)',[$kind,$reason,utc_now(),$actor,$uid]);
}
function account_routes(string $m,string $p): bool {
    $p=rtrim($p,'/');
    if($m==='GET'&&$p==='/api/state')respond(account_payload(current_user()));
    if($m==='POST'&&$p==='/api/register') {
        rate_limit('register',12);$d=body();$u=user_name($d);$pass=account_password($d,$u);
        $ref=strtolower(sval($d,'referral',40,false));$refid=null;
        if($ref!==''){$r=one('SELECT u.id FROM auth_user u JOIN farm_account a ON u.id=a.user_id WHERE u.username=? AND u.is_staff=0 AND u.is_active=1',[$ref]);if(!$r)reject('This invitation code was not found.');$refid=(int)$r['id'];}
        $phone=contact_whatsapp($d);$remember=remember_choice($d);
        [$uid,$code]=tx(function()use($d,$u,$pass,$refid,$phone){$terms=enforce_registration_terms($d);$new=create_identity($u,$pass,$refid,false,$phone);record_terms_acceptance($new,$terms);return [$new,issue_recovery($new)];});
        if($remember){$fresh=raw_user($uid);remember_clear();session_user($fresh);remember_issue($fresh);}
        respond(['ok'=>true,'recovery_code'=>$code],201);
    }
    if($m==='POST'&&in_array($p,['/api/login','/api/admin-login'],true)) {
        $staffOnly=$p==='/api/admin-login';
        rate_limit('login',25);$d=body();$u=one('SELECT * FROM auth_user WHERE username=?',[strtolower(sval($d,'username',150))]);$pw=sval($d,'password',128);
        $dummy='$2y$10$7rPiWB4sNcsgKmqWjYPw0uEdq2jNFA6PFrsrqJMFP4NU6iZCjKwNK';
        $ok=password_verify($pw,$u['password']??$dummy);
        if(!$ok||!$u||!$u['is_active']||($staffOnly&&!$u['is_staff']))reject('Incorrect username or password.',401);
        write('UPDATE auth_user SET last_login=? WHERE id=?',[utc_now(),(int)$u['id']]);
        $remember=remember_choice($d);remember_clear();session_user($u);if($remember&&!$u['is_staff'])remember_issue($u);respond(['ok'=>true]);
    }
    if($m==='POST'&&$p==='/api/logout') {actor();remember_clear();session_user(null);respond(['ok'=>true]);}
    if($m==='POST'&&$p==='/api/password/change') {
        $u=actor(); rate_limit('password-change',12);$d=body();$old=sval($d,'current_password',72);
        $next=account_password($d,$u['username']);
        $fresh=tx(function()use($u,$old,$next){
            $fresh=one('SELECT * FROM auth_user WHERE id=? FOR UPDATE',[(int)$u['id']]);
            if(!$fresh||!$fresh['is_active']||!password_verify($old,$fresh['password']))reject('Current password is incorrect.');
            if($old===$next)reject('Choose a different password.');
            write('UPDATE auth_user SET password=?,rehmat_epoch=rehmat_epoch+1 WHERE id=?',[password_hash($next,PASSWORD_DEFAULT),(int)$u['id']]);
            write('DELETE FROM rehmat_reset WHERE user_id=?',[(int)$u['id']]);
            write('DELETE FROM rehmat_remember WHERE user_id=?',[(int)$u['id']]);
            return raw_user((int)$u['id']);
        });
        if($fresh['is_staff'])admin_event((int)$fresh['id'],'staff_password_changed','Staff updated own password.');
        remember_clear();session_user($fresh);respond(['ok'=>true]);
    }
    if($m==='POST'&&$p==='/api/recovery/rotate'){
        $actor=actor();if($actor['is_staff'])reject('Staff recovery is handled by the hosting administrator.',403);
        rate_limit('recovery-rotate',9);$old=sval(body(),'current_password',72);
        $code=tx(function()use($actor,$old){
            $u=one('SELECT * FROM auth_user WHERE id=? AND is_active=1 AND is_staff=0 FOR UPDATE',[(int)$actor['id']]);
            if(!$u||!password_verify($old,$u['password']))reject('Current password is incorrect.');
            return issue_recovery((int)$u['id']);
        });
        respond(['ok'=>true,'recovery_code'=>$code]);
    }
    if($m==='POST'&&$p==='/api/recovery/reset'){
        rate_limit('recovery-reset',10);$d=body();
        $name=strtolower(sval($d,'username',40));$v=strtolower(str_replace(['-',' '],'',sval($d,'recovery_code',48)));
        if(!preg_match('/\A[a-f0-9]{32}\z/',$v))reject('The username or recovery code is not valid.');
        $code=tx(function()use($name,$v,$d){
            $u=one('SELECT * FROM auth_user WHERE username=? AND is_staff=0 AND is_active=1 FOR UPDATE',[$name]);
            $rec=$u?one('SELECT code_hash FROM rehmat_recovery WHERE user_id=? FOR UPDATE',[(int)$u['id']]):null;
            if(!$rec||!hash_equals($rec['code_hash'],hash('sha256',$v)))reject('The username or recovery code is not valid.');
            return redeem_password($u,$d);
        });
        remember_clear();session_user(null);respond(['ok'=>true,'recovery_code'=>$code]);
    }
    if($m==='POST'&&$p==='/api/reset/complete') {
        rate_limit('reset-complete',12);$d=body();$uid=sval($d,'uid',12);$tok=sval($d,'token',64);
        if(preg_match('/\A[0-9]{1,12}\z/',$uid)!==1||!preg_match('/\A[a-f0-9]{64}\z/',$tok))reject('Invalid or expired reset link.');
        $out=tx(function()use($uid,$tok,$d){
            $u=one('SELECT * FROM auth_user WHERE id=? AND is_active=1 FOR UPDATE',[(int)$uid]);
            $reset=one('SELECT id,purpose FROM rehmat_reset WHERE user_id=? AND token_hash=? AND expires_at>? FOR UPDATE',[(int)$uid,hash('sha256',$tok),utc_now()]);
            if(!$u||!$reset)reject('Invalid or expired reset link.');
            if($reset['purpose']==='staff_setup'&&$u['is_staff']&&!$u['is_superuser']){
                $next=account_password($d,$u['username']);
                write('UPDATE auth_user SET password=?,rehmat_epoch=rehmat_epoch+1 WHERE id=?',[password_hash($next,PASSWORD_DEFAULT),(int)$uid]);
                write('DELETE FROM rehmat_reset WHERE user_id=?',[(int)$uid]);
                admin_event((int)$uid,'staff_setup_completed','Staff invitation was claimed.');
                return ['ok'=>true,'staff_setup'=>true];
            }
            if($u['is_staff']||$reset['purpose']!=='customer')reject('Invalid or expired reset link.');
            return ['ok'=>true,'recovery_code'=>redeem_password($u,$d)];
        });
        remember_clear();session_user(null);respond($out);
    }
    if(in_array($m,['GET','POST'],true)&&$p==='/api/profile') {
        $u=actor();$uid=(int)$u['id'];$a=$u['is_staff']?null:one('SELECT whatsapp FROM farm_account WHERE user_id=?',[$uid]);$phone=$a['whatsapp']??'';
        if($m==='POST'){
            $d=body();$u['first_name']=display_name($d);
            tx(function()use($u,$uid,$d,&$phone){
                write('UPDATE auth_user SET first_name=? WHERE id=?',[$u['first_name'],$uid]);
                if(!$u['is_staff']&&array_key_exists('whatsapp',$d)){$phone=contact_whatsapp($d);write('UPDATE farm_account SET whatsapp=? WHERE user_id=?',[$phone,$uid]);}
            });
        }
        respond(['username'=>$u['username'],'display_name'=>$u['first_name'],'whatsapp'=>$phone]);
    }
    if($m==='POST'&&$p==='/api/notifications/read'){ $u=actor();write('UPDATE farm_notice SET `read`=1 WHERE user_id=?',[(int)$u['id']]);respond(['ok'=>true]);}
    if($m==='GET'&&$p==='/api/staff') {
        $operator=actor(true);
        $headers=cfg();$settings=public_config();
        if(has_capability($operator,'finance')){
            foreach(['merchant_title','merchant_method','merchant_number'] as $k)$settings[$k]=$headers[$k];
            $settings['merchant_enabled']=(bool)$headers['merchant_enabled'];$settings['transfers_available']=(bool)setting('manual_transfers',false);
        }
        $users=has_capability($operator,'accounts')?rows('SELECT u.id,u.username FROM auth_user u JOIN farm_account a ON a.user_id=u.id WHERE u.is_staff=0 ORDER BY u.username LIMIT 200'):[];
        $orders=has_capability($operator,'finance')?array_merge(farm_orders(null,true,200,0,'','pending',(int)$operator['id']),farm_orders(null,true,50,0,'','@decided',(int)$operator['id'])):[];
        respond(['users'=>$users,'orders'=>$orders,'settings'=>$settings]);
    }
    if($m==='POST'&&$p==='/api/staff/settings'){$operator=actor(true);$d=body();tx(function()use($d,$operator){one('SELECT id FROM farm_config WHERE id=1 FOR UPDATE');save_config($d);admin_event((int)$operator['id'],'settings_updated','Staff updated site settings.');});respond(['ok'=>true]);}
    if($m==='POST'&&$p==='/api/staff/users/create'){
        $a=actor(true);rate_limit('staff-create',20);$d=body();$uname=user_name($d);
        [$id,$setup]=tx(function()use($a,$uname){
            $id=create_identity($uname,bin2hex(random_bytes(28)));
            $link=issue_reset(raw_user($id));
            audit_entry($id,(int)$a['id'],'staff_created_account','Staff created a customer and generated a one-time setup link.');
            return [$id,$link];
        });
        respond(['id'=>$id,'setup_url'=>$setup],201);
    }
    if(preg_match('#\A/api/staff/users/(\d+)(?:/(profile|status|reset))?\z#',$p,$q)){
        $a=actor(true);$id=(int)$q[1];$u=one('SELECT u.* FROM auth_user u JOIN farm_account a ON u.id=a.user_id WHERE u.id=? AND u.is_staff=0',[$id]);if(!$u)reject('Record not found.',404);
        $action=$q[2]??'';
        if($m==='GET'&&$action===''){
            $p=account_payload($u);$wa=one('SELECT whatsapp FROM farm_account WHERE user_id=?',[$id]);$p['user']['whatsapp']=$wa['whatsapp']??'';respond($p);
        }
        if($m==='POST'&&$action==='profile'){
            $d=body();$display=display_name($d);$reason=sval($d,'reason',300);
            tx(function()use($id,$a,$display,$reason){write('UPDATE auth_user SET first_name=? WHERE id=?',[$display,$id]);audit_entry($id,(int)$a['id'],'staff_profile_change',$reason);});
            respond(['username'=>$u['username'],'display_name'=>$display]);
        }
        if($m==='POST'&&$action==='status'){
            $d=body();$active=$d['active']??null;$reason=sval($d,'reason',300);if(!is_bool($active))reject('Choose active or suspended.');
            tx(function()use($a,$active,$id,$reason){if(write('UPDATE auth_user SET is_active=?,rehmat_epoch=rehmat_epoch+1 WHERE id=? AND is_active<>?',[$active,$id,$active]))audit_entry($id,(int)$a['id'],$active?'account_reactivated':'account_suspended',$reason);});
            respond(['ok'=>true]);
        }
        if($m==='POST'&&$action==='reset'){
            rate_limit('staff-reset',12);$reason=sval(body(),'reason',300);
            $reset=tx(function()use($u,$a,$id,$reason){$link=issue_reset($u);audit_entry($id,(int)$a['id'],'password_reset_requested',$reason);return $link;});
            respond(['ok'=>true,'reset_url'=>$reset]);
        }
    }
    return false;
}
function display_name(array $d): string {
    $v=sval($d,'display_name',100,false); if(preg_match('/[\p{Cc}\p{Cf}]/u',$v))reject('Invalid display name.'); return $v;
}
function save_config(array $d): void {
    $fields=[];
    foreach(['channel_url','contact_url','group_url','ceo_url'] as $key){
        if(!array_key_exists($key,$d))continue;$v=sval($d,$key,200,false);
        if($v!==''&&(!filter_var($v,FILTER_VALIDATE_URL)||strtolower((string)parse_url($v,PHP_URL_SCHEME))!=='https'||parse_url($v,PHP_URL_USER)!==null||parse_url($v,PHP_URL_PASS)!==null))reject('Enter an HTTPS link without sign-in details.');
        $fields[$key]=$v;
    }
    foreach(['hen_price_paisa'=>[0,100000000],'egg_price_paisa'=>[0,100000000],'plan_days'=>[1,365],'referral_points'=>[0,10000],'min_sale_eggs'=>[1,10000],'max_sale_eggs'=>[1,10000],'max_purchase_hens'=>[1,100]] as $k=>$range)if(array_key_exists($k,$d))$fields[$k]=integer($d,$k,...$range);
    foreach(['site_name'=>80,'tagline'=>180,'support_note'=>220,'team_label'=>60,'confirmation_title'=>100,'hen_label'=>70] as $k=>$n)if(array_key_exists($k,$d))$fields[$k]=sval($d,$k,$n,in_array($k,['site_name','team_label','hen_label'],true));
    if(array_key_exists('page_copy',$d)){
        $allowed=explode(' ','home overview buy farm sell account rewards prizes notifications history register login reset team refer support checkout');$out=[];
        if(!is_array($d['page_copy'])||array_diff(array_keys($d['page_copy']),$allowed))reject('Page copy contains an invalid key.');
        foreach($d['page_copy'] as $k=>$entry){if(!is_array($entry)||array_diff(array_keys($entry),['heading','description']))reject('Invalid page copy.');$v=['heading'=>sval($entry,'heading',100,false),'description'=>sval($entry,'description',240,false)];if(array_filter($v))$out[$k]=$v;}
        $fields['page_copy']=json_encode((object)$out,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
    foreach(['merchant_enabled','confirmation_enabled','support_enabled','show_public_stats','sale_by_lot','withdrawals_enabled'] as $k)if(array_key_exists($k,$d)){if(!is_bool($d[$k]))reject("Invalid $k.");$fields[$k]=(int)$d[$k];}
    if(array_key_exists('theme',$d)) {
        if(!in_array($d['theme'],['violet','forest','navy'],true))reject('Choose Violet, Forest or Navy.');
        $fields['theme']=$d['theme'];
    }
    if(array_key_exists('faq_list',$d)){
        $list=$d['faq_list'];$clean=[];
        if(!is_array($list)||!array_is_list($list)||count($list)>12)reject('Use up to 12 FAQ entries.');
        foreach($list as $item){
            if(!is_array($item)||array_diff(array_keys($item),['question','answer']))reject('Invalid FAQ entry.');
            $clean[]=['question'=>sval($item,'question',120),'answer'=>sval($item,'answer',400)];
        }
        $fields['faq_list']=json_encode($clean,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    }
    if(array_key_exists('quick_quantities',$d)){
        $q=$d['quick_quantities'];
        if(!is_array($q)||!array_is_list($q)||count($q)>8||count($q)<1)reject('Enter 1 to 8 quick quantities.');
        foreach($q as $value)if(!is_int($value)||$value<1||$value>100)reject('Each quick quantity must be between 1 and 100.');
        $q=array_values(array_unique($q));sort($q);
        $fields['quick_quantities']=json_encode($q,JSON_THROW_ON_ERROR);
    }
    if(array_key_exists('min_sale_eggs',$fields)||array_key_exists('max_sale_eggs',$fields)){
        $c=cfg();
        if(($fields['min_sale_eggs']??$c['min_sale_eggs'])>($fields['max_sale_eggs']??$c['max_sale_eggs']))reject('Minimum egg sale may not exceed maximum egg sale.');
    }
    if(isset($fields['merchant_enabled'])){
        $fields['merchant_method']='Easypaisa';
        if(($d['merchant_method']??'Easypaisa')!=='Easypaisa')reject('Use Easypaisa.');
        $title=sval($d,'merchant_title',100,false);$num=sval($d,'merchant_number',30,false);
        if($num!==''&&!preg_match('/\A03[0-9]{9}\z/',$num))reject('Use the authorized 11-digit Easypaisa number.');
        if($fields['merchant_enabled']&&($num===''||$title===''))reject('Set the merchant number and title.');
        $fields['merchant_number']=$num;$fields['merchant_title']=$title;
    }
    if($fields){$columns=[];foreach(array_keys($fields) as $k)$columns[]=$k.'=?';write('UPDATE farm_config SET '.implode(',',$columns).' WHERE id=1',array_values($fields));}
}
