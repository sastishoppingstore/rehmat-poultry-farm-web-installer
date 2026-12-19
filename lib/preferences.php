<?php
declare(strict_types=1);

function preference_customer(): array {
    $who=actor();
    if ($who['is_staff']) reject('Customer access required.',403);
    return $who;
}

function preference_json(string ...$keys): array {
    $type=trim(strtolower(explode(';',(string)($_SERVER['CONTENT_TYPE']??''),2)[0]));
    if ($type!=='application/json'||!empty($_FILES)) reject('Expected a JSON request.',415);
    $data=body();
    if (array_diff(array_keys($data),$keys)) reject('Unexpected preference fields.');
    return $data;
}

function preference_plain(array $data,string $key,int $max,bool $required): string {
    $text=sval($data,$key,$max,$required);
    if (preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u',$text)) reject("Enter $key on one line.");
    return $text;
}

function preference_password(array $data): string {
    $password=sval($data,'current_password',72);
    if (strlen($password)>72||str_contains($password,"\0")) reject('Invalid current password.');
    return $password;
}

function preference_payout_key(): ?string {
    if (!function_exists('sodium_crypto_secretbox') || !function_exists('sodium_crypto_secretbox_open')) return null;
    $encoded=setting('payout_key');
    if (!is_string($encoded)||!preg_match('#\A[A-Za-z0-9+/]{43}=\z#',$encoded)) return null;
    $raw=base64_decode($encoded,true);
    if ($raw===false||strlen($raw)!==SODIUM_CRYPTO_SECRETBOX_KEYBYTES||base64_encode($raw)!==$encoded) return null;
    return $raw;
}

function preference_payout_values(array $designation): array {
    if (array_diff(array_keys($designation),['title','number'])) reject('Invalid saved payout fields.');
    $number=sval($designation,'number',11);
    $title=preference_plain($designation,'title',100,true);
    if (!preg_match('/\A03[0-9]{9}\z/',$number)) reject('Enter an 11-digit Easypaisa number.');
    return ['number'=>$number,'title'=>$title];
}

function preference_encrypted_payout(array $designation,int $uid,string $key): array {
    $plain=json_encode(['purpose'=>'rehmat:payout:v1','owner_id'=>$uid]+$designation,
        JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    $nonce=random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $cipher=sodium_crypto_secretbox($plain,$nonce,$key);
    sodium_memzero($plain);
    return [$nonce,$cipher];
}

/** Internal only: callers must never print or serialize this designation. */
function preference_open_payout(?array $stored,int $uid,?string $key): ?array {
    if ($key===null||!$stored) return null;
    $nonce=$stored['payout_nonce']??null;
    $cipher=$stored['payout_cipher']??null;
    if (!is_string($nonce)||strlen($nonce)!==SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
            ||!is_string($cipher)||strlen($cipher)<SODIUM_CRYPTO_SECRETBOX_MACBYTES) return null;
    $plain=sodium_crypto_secretbox_open($cipher,$nonce,$key);
    if ($plain===false) return null;
    try {
        $values=json_decode($plain,true,8,JSON_THROW_ON_ERROR);
        if (!is_array($values)||($values['purpose']??null)!=='rehmat:payout:v1'||($values['owner_id']??null)!==$uid
                ||!is_string($values['number']??null)||!preg_match('/\A03[0-9]{9}\z/',$values['number'])
                ||!is_string($values['title']??null)||$values['title']==='') return null;
        return ['method'=>'Easypaisa','number'=>$values['number'],'title'=>$values['title']];
    } catch (JsonException) {
        return null;
    } finally {
        sodium_memzero($plain);
    }
}

/** Sale must request this explicitly. This is not a public or staff lookup. */
function saved_payout_for_order(int $uid): ?array {
    $viewer=current_user();
    if (!$viewer||$viewer['is_staff']||(int)$viewer['id']!==$uid) return null;
    $key=preference_payout_key();
    if ($key===null) return null;
    return preference_open_payout(one('SELECT payout_nonce,payout_cipher FROM rehmat_customer_preference WHERE user_id=?',[$uid]),$uid,$key);
}

function preference_state(int $uid): array {
    $prefs=one('SELECT city,announcements_opt_in,staff_payout_opt_in,payout_nonce,payout_cipher FROM rehmat_customer_preference WHERE user_id=?',[$uid]);
    $key=preference_payout_key();
    $payout=preference_open_payout($prefs,$uid,$key);
    $photo=one('SELECT revision FROM rehmat_profile_photo WHERE user_id=?',[$uid]);
    return [
        'city'=>$prefs['city']??'',
        'announcements_opt_in'=>(bool)($prefs['announcements_opt_in']??false),
        'saved_payout_available'=>$payout!==null,
        'staff_payout_opt_in'=>$payout!==null&&!empty($prefs['staff_payout_opt_in']),
        'saved_payout_masked'=>$payout===null?null:'03•••••'.substr($payout['number'],-4),
        'payout_key_ready'=>$key!==null,
        'photo_url'=>$photo?url_for('/api/preferences/photo/').'?v='.$photo['revision']:null,
    ];
}

function preference_lock_customer(array $viewer): array {
    $account=one('SELECT id,password,rehmat_epoch FROM auth_user WHERE id=? AND is_staff=0 AND is_active=1 FOR UPDATE',
        [(int)$viewer['id']]);
    if (!$account||(int)$account['rehmat_epoch']!==(int)$viewer['rehmat_epoch']) reject('Please sign in again.',401);
    return $account;
}

function preference_save(array $viewer,array $data): array {
    $uid=(int)$viewer['id'];
    $changes=[];
    if (array_key_exists('city',$data)) $changes['city']=preference_plain($data,'city',80,false);
    if (array_key_exists('announcements_opt_in',$data)) {
        if (!is_bool($data['announcements_opt_in'])) reject('Invalid announcement preference.');
        $changes['announcements_opt_in']=(int)$data['announcements_opt_in'];
    }
    $changePayout=array_key_exists('payout',$data);
    $changeConsent=array_key_exists('staff_payout_opt_in',$data);
    if($changeConsent&&($changePayout||!is_bool($data['staff_payout_opt_in'])))reject('Update payout consent separately.');
    if($changeConsent)$changes['staff_payout_opt_in']=(int)$data['staff_payout_opt_in'];
    $password=null;
    if ($changePayout) {
        rate_limit('preferences-payout:'.$uid,10);
        $password=preference_password($data);
        $changes['staff_payout_opt_in']=0;
        $designation=$data['payout'];
        if ($designation===null) {
            $changes['payout_nonce']=null;
            $changes['payout_cipher']=null;
        } else {
            if (!is_array($designation)) reject('Invalid saved payout details.');
            $key=preference_payout_key();
            if ($key===null) reject('Saving payout details is not available on this site.',503);
            [$changes['payout_nonce'],$changes['payout_cipher']]=preference_encrypted_payout(
                preference_payout_values($designation),$uid,$key
            );
        }
    } elseif ($changeConsent) {
        rate_limit('preferences-payout:'.$uid,10);
        $password=preference_password($data);
    } elseif (array_key_exists('current_password',$data)) {
        reject('A password is only needed for payout or consent changes.');
    }
    if (!$changes) reject('Choose a preference to update.');
    tx(function () use ($viewer,$uid,$changes,$changePayout,$changeConsent,$password):void {
        $account=preference_lock_customer($viewer);
        if (($changePayout||$changeConsent)&&!password_verify((string)$password,$account['password'])) reject('Current password is incorrect.',403);
        if($changeConsent&&$changes['staff_payout_opt_in']&&!saved_payout_for_order($uid))reject('Save your own payout details before allowing staff to prepare a transfer.',409);
        $hadPayout=$changePayout&&one('SELECT user_id FROM rehmat_customer_preference WHERE user_id=? AND payout_cipher IS NOT NULL',[$uid])!==null;
        $now=utc_now();
        write('INSERT IGNORE INTO rehmat_customer_preference(user_id,updated_at) VALUES(?,?)',[$uid,$now]);
        $columns=implode(',',array_map(static fn(string $key):string=>$key.'=?',array_keys($changes)));
        write('UPDATE rehmat_customer_preference SET '.$columns.',updated_at=? WHERE user_id=?',
            [...array_values($changes),$now,$uid]);
        if($changeConsent)notice($uid,$changes['staff_payout_opt_in']?'You allowed staff to prepare manual payouts to your saved account.':'You turned off staff-initiated payouts. Already-released transfers cannot be reversed.');
        if ($changePayout&&($hadPayout||$changes['payout_cipher']!==null)) {
            notice($uid,$changes['payout_cipher']===null?'Your saved payout recipient was removed.':'Your saved payout recipient was updated.');
        }
    });
    return preference_state($uid);
}

function preference_photo_get(int $uid): never {
    $photo=one('SELECT image,revision FROM rehmat_profile_photo WHERE user_id=?',[$uid]);
    if (!$photo||(isset($_GET['v'])&&(!is_string($_GET['v'])||$_GET['v']!==$photo['revision']))) reject('Photo not found.',404);
    header('Content-Type: image/jpeg');
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    echo $photo['image'];
    exit;
}

function preference_photo_change(array $viewer): array {
    $uid=(int)$viewer['id'];
    rate_limit('preferences-photo:'.$uid,12);
    $type=trim(strtolower(explode(';',(string)($_SERVER['CONTENT_TYPE']??''),2)[0]));
    if ($type==='application/json') {
        if ((preference_json('remove')['remove']??null)!==true) reject('Invalid photo removal.');
        tx(function () use ($viewer,$uid):void {
            preference_lock_customer($viewer);
            write('DELETE FROM rehmat_profile_photo WHERE user_id=?',[$uid]);
        });
    } elseif ($type==='multipart/form-data') {
        if (array_diff(array_keys($_FILES),['image'])||$_POST) reject('Only a profile image is accepted.');
        $image=sanitize_image($_FILES['image']??[]);
        tx(function () use ($viewer,$uid,$image):void {
            preference_lock_customer($viewer);
            $rev=bin2hex(random_bytes(12));
            $now=utc_now();
            if (one('SELECT user_id FROM rehmat_profile_photo WHERE user_id=?',[$uid])) {
                write('UPDATE rehmat_profile_photo SET image=?,revision=?,updated_at=? WHERE user_id=?',[$image,$rev,$now,$uid]);
            } else {
                write('INSERT INTO rehmat_profile_photo(user_id,image,revision,updated_at) VALUES(?,?,?,?)',[$uid,$image,$rev,$now]);
            }
        });
    } else reject('Upload a JPG, PNG or WebP profile image.',415);
    return preference_state($uid);
}

function preference_logout_all(array $viewer,array $data): never {
    $uid=(int)$viewer['id'];
    rate_limit('logout-all:'.$uid,10);
    $password=preference_password($data);
    tx(function () use ($viewer,$uid,$password):void {
        $account=preference_lock_customer($viewer);
        if (!password_verify($password,$account['password'])) reject('Current password is incorrect.',403);
        write('UPDATE auth_user SET rehmat_epoch=rehmat_epoch+1 WHERE id=?',[$uid]);
        write('DELETE FROM rehmat_remember WHERE user_id=?',[$uid]);
        write('DELETE FROM rehmat_reset WHERE user_id=?',[$uid]);
        notice($uid,'A password-confirmed request signed out all of your devices.');
    });
    remember_clear();
    session_user(null);
    respond(['ok'=>true]);
}

function preferences_routes(string $method,string $path): bool {
    $path=rtrim($path,'/');
    if (!in_array($path,['/api/preferences','/api/preferences/photo','/api/logout-all'],true)) return false;
    $viewer=preference_customer();
    $uid=(int)$viewer['id'];
    if ($path==='/api/preferences') {
        if ($method==='GET') respond(preference_state($uid));
        if ($method==='POST') respond(preference_save($viewer,preference_json(
            'city','announcements_opt_in','payout','staff_payout_opt_in','current_password'
        )));
    }
    if ($path==='/api/preferences/photo') {
        if ($method==='GET') preference_photo_get($uid);
        if ($method==='POST') respond(preference_photo_change($viewer));
    }
    if ($path==='/api/logout-all'&&$method==='POST') preference_logout_all($viewer,preference_json('current_password'));
    reject('Method not allowed.',405);
}
