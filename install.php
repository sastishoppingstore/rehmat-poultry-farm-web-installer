<?php
declare(strict_types=1);
const REHMAT_INSTALL_HOST = 'rehmatpoultryfarm.pro';
const REHMAT_INSTALL_PATH = '/install.php';

ini_set('display_errors','0');
header('Cache-Control: no-store, max-age=0');
header('Pragma: no-cache');
header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
function ri_stop(int $status,string $message): never {
    http_response_code($status);
    echo '<!doctype html><meta charset="utf-8"><title>Rehmat setup</title>',htmlspecialchars($message,ENT_QUOTES,'UTF-8');
    exit;
}
if (PHP_SAPI==='cli') exit(1);
if (strtolower((string)($_SERVER['HTTP_HOST']??''))!==REHMAT_INSTALL_HOST || ($_SERVER['HTTPS']??'')!=='on') {
    ri_stop(403,'Open the installer at https://'.REHMAT_INSTALL_HOST.REHMAT_INSTALL_PATH);
}
$private=__DIR__.'/private';
$config=$private.'/config.php';
if (file_exists($config)||is_link($config)||file_exists($private.'/.installed')) {
    ri_stop(410,'This installer is closed. Use the normal admin login.');
}
$keyFile=$private.'/.web-setup-key.json';
$keyRaw=is_file($keyFile)&&!is_link($keyFile) ? file_get_contents($keyFile,false,null,0,512) : false;
$keySettings=is_string($keyRaw) ? json_decode($keyRaw,true) : null;
$keyHash=is_array($keySettings) ? ($keySettings['sha256']??'') : '';
$keyExpiry=is_array($keySettings) ? ($keySettings['expires']??0) : 0;
if (!is_string($keyHash)||!preg_match('/\A[a-f0-9]{64}\z/D',$keyHash)||
    !is_int($keyExpiry)||$keyExpiry<time()) {
    ri_stop(410,'The installer is not unlocked. Generate a new setup key before opening this page.');
}
if (PHP_VERSION_ID<80200 || !extension_loaded('pdo_mysql') || !is_file($private.'/.htaccess') || !is_writable($private)) {
    ri_stop(503,'Hosting setup requires PHP 8.2+, PDO MySQL and the writable protected private folder. Preserve hidden .htaccess files.');
}
$method=(string)($_SERVER['REQUEST_METHOD']??'');
if (!in_array($method,['GET','POST'],true)) { header('Allow: GET, POST'); ri_stop(405,'Method not allowed.'); }
if ((int)($_SERVER['CONTENT_LENGTH']??0)>8192) ri_stop(413,'Form too large.');
if ($method==='POST' && isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN']!=='https://'.REHMAT_INSTALL_HOST) ri_stop(403,'Open the form on the Rehmat domain.');
ini_set('session.use_strict_mode','1');
ini_set('session.use_only_cookies','1');
session_name('rehmat_new_install');
session_set_cookie_params(['lifetime'=>0,'path'=>REHMAT_INSTALL_PATH,'secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
if (!session_start()) ri_stop(503,'Setup session unavailable. Enable PHP sessions.');
$_SESSION['csrf']??=bin2hex(random_bytes(32));

function ri_post(string $key,int $max,bool $trim=true): string {
    $v=$_POST[$key]??'';
    if (!is_string($v)||strlen($v)>$max||str_contains($v,"\0")) throw new InvalidArgumentException('One of the fields is invalid.');
    return $trim ? trim($v) : $v;
}
function ri_esc(string $s): string { return htmlspecialchars($s,ENT_QUOTES,'UTF-8'); }
$unlocked=(int)($_SESSION['unlocked_until']??0)>=time() && hash_equals($keyHash,(string)($_SESSION['key_revision']??''));
$error='';
if ($method==='POST') {
    $temp=null;
    $lock=null;
    $schemaStarted=false;
    $stage='validation';
    try {
        if (!hash_equals((string)$_SESSION['csrf'],ri_post('csrf',64))) ri_stop(403,'Form expired. Reload the installer and try again.');
        if (!$unlocked) {
            $now=time();
            if ((int)($_SESSION['retry_at']??0)>$now) ri_stop(429,'Too many attempts. Wait 1 minute and reload.');
            $key=ri_post('setup_key',100);
            if (!preg_match('/\A[a-f0-9]{48}\z/D',$key) || !hash_equals($keyHash,hash('sha256',$key))) {
                $bad=(int)($_SESSION['fails']??0)+1;
                if ($bad>=6) { $_SESSION['retry_at']=$now+60; $bad=0; }
                $_SESSION['fails']=$bad;
                http_response_code(403);
                throw new InvalidArgumentException('Setup key is not correct.');
            }
            session_regenerate_id(true);
            $_SESSION=['csrf'=>bin2hex(random_bytes(32)),'unlocked_until'=>min($now+1200,$keyExpiry),'key_revision'=>$keyHash];
            header('Location: '.REHMAT_INSTALL_PATH,true,303);
            exit;
        }
        require_once __DIR__.'/lib/common.php';
        require_once __DIR__.'/lib/accounts.php';
        $host=ri_post('db_host',253);
        $port=ri_post('db_port',5);
        $name=ri_post('db_name',64);
        $dbUser=ri_post('db_user',128);
        $dbPass=ri_post('db_password',512,false);
        $admin=user_name(['username'=>ri_post('admin_user',72)]);
        $pass=ri_post('admin_password',72,false);
        $ca=ri_post('db_ssl_ca',512);
        if (!preg_match('/\A[A-Za-z0-9.:-]{1,253}\z/D',$host) ||
            !preg_match('/\A[0-9]{1,5}\z/D',$port) || (int)$port<1 || (int)$port>65535 ||
            !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D',$name) ||
            !preg_match('/\A[A-Za-z0-9_.@-]{1,128}\z/D',$dbUser) || $dbPass==='') {
            throw new InvalidArgumentException('Check the DB host, port, name, username and password.');
        }
        if ($ca!=='' && (!is_file($ca)||!is_readable($ca))) throw new InvalidArgumentException('DB TLS CA file is not readable.');
        if (strlen($pass)<12 || strlen($pass)>72 || $pass===trim($admin) ||
            !hash_equals($pass,ri_post('admin_password_again',72,false))) {
            throw new InvalidArgumentException('Admin passwords must match and contain 12–72 bytes. Do not reuse the username as a password.');
        }
        if (ri_post('confirm_empty',3)!=='yes') throw new InvalidArgumentException('Confirm this is a new empty database.');
        umask(0077);
        $lock=fopen($private.'/.setup-lock','c');
        if (!$lock||!flock($lock,LOCK_EX|LOCK_NB)) throw new InvalidArgumentException('Another setup is already running.');
        clearstatcache(true,$config);
        if (file_exists($config)||is_link($config)||file_exists($private.'/.installed')) ri_stop(410,'This installer is closed. Use /admin.');
        $latestKeyRaw=is_file($keyFile)&&!is_link($keyFile) ? file_get_contents($keyFile,false,null,0,512) : false;
        if ($keyExpiry<time() || !is_string($latestKeyRaw) || !hash_equals($keyRaw,$latestKeyRaw)) {
            throw new InvalidArgumentException('Setup key changed or expired. Reload the installer.');
        }
        $stage='database connection';
        $opt=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::MYSQL_ATTR_MULTI_STATEMENTS=>true];
        if ($ca!=='') { $opt[PDO::MYSQL_ATTR_SSL_CA]=$ca; $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]=true; }
        $sqlDb=new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",$dbUser,$dbPass,$opt);
        $q=$sqlDb->prepare('SELECT GET_LOCK(?,0)');
        $q->execute(['rehmat-setup-'.substr(hash('sha256',$name),0,36)]);
        if ((int)$q->fetchColumn()!==1) throw new InvalidArgumentException('Another installer is using this database.');
        $q->closeCursor();
        if ($sqlDb->query('SHOW FULL TABLES')->fetchColumn()!==false) throw new InvalidArgumentException('This database is not empty. No changes were made. Use a new empty database.');
        $stage='schema import';
        $schema=file_get_contents(__DIR__.'/ops/schema.sql');
        if (!is_string($schema)||$schema==='') throw new RuntimeException('Schema missing.');
        $schemaStarted=true;
        $q=$sqlDb->query($schema);
        do { if ($q->columnCount()>0) $q->fetchAll(); } while ($q->nextRowset());
        $q->closeCursor();
        if ((int)$sqlDb->query('SELECT COUNT(*) FROM auth_user')->fetchColumn()!==0 ||
            (int)$sqlDb->query('SELECT COUNT(*) FROM farm_config')->fetchColumn()!==1 ||
            $sqlDb->query("SHOW COLUMNS FROM rehmat_customer_preference LIKE 'staff_payout_opt_in'")->fetchColumn()===false) {
            throw new RuntimeException('Schema check did not pass.');
        }
        $stage='private configuration';
        $cfg=['public_origin'=>'https://'.REHMAT_INSTALL_HOST,'base'=>'','db_host'=>$host,'db_port'=>(int)$port,'db_name'=>$name,
            'db_user'=>$dbUser,'db_password'=>$dbPass,'db_ssl_ca'=>$ca,'preview_only'=>false,'preview_user'=>'','preview_hash'=>'',
            'local_dev'=>false,'farm_operations'=>false,'physical_farm'=>false,'manual_transfers'=>false,'allow_unpaid_test_orders'=>false,'payout_key'=>''];
        $temp=tempnam($private,'.rehmat-conf-');
        if (!$temp || !chmod($temp,0600) || file_put_contents($temp,"<?php\nreturn ".var_export($cfg,true).";\n",LOCK_EX)===false) {
            throw new RuntimeException('Temporary private config could not be written.');
        }
        $stage='creating the admin';
        $GLOBALS['rehmat_settings']=$cfg;
        create_identity($admin,$pass,null,true);
        $stage='activating the website';
        if (file_exists($config)||is_link($config)||!link($temp,$config)) throw new RuntimeException('Config activation failed.');
        @unlink($temp); $temp=null;
        // Config existence already locks the installer. Keep a second lock if the config is later moved.
        @file_put_contents($private.'/.installed',"Rehmat web setup complete.\n",LOCK_EX);
        @unlink($keyFile);
        $_SESSION=[];
        setcookie(session_name(),'', ['expires'=>1,'path'=>REHMAT_INSTALL_PATH,'secure'=>true,'httponly'=>true,'samesite'=>'Strict']);
        session_destroy();
        echo '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rehmat installed</title><h1>Rehmat is installed</h1><p><a href="/admin">Open Admin</a> · <a href="/">Open website</a></p><p>Setup is locked. Remove install.php in File Manager. Farm and payment operations remain off.</p></html>';
        exit;
    } catch (Throwable $e) {
        if ($temp && is_file($temp)) @unlink($temp);
        if ($lock) { flock($lock,LOCK_UN); fclose($lock); }
        if (http_response_code()<400) http_response_code(400);
        $error=($e instanceof InvalidArgumentException || $e instanceof HttpError) ? $e->getMessage() : 'Setup failed during '.$stage.'. Check the settings and hosting permissions.';
        if ($schemaStarted) $error.=' The new database may contain partially installed tables. Do not rerun on it; use a new empty database or contact your host.';
    }
}
$token=ri_esc((string)$_SESSION['csrf']);
session_write_close();
?>
<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Rehmat one-time setup</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:24px 14px;background:#f2eafa;font:16px/1.45 system-ui;color:#281337}main{margin:auto;max-width:610px;background:white;padding:22px;border-radius:18px;box-shadow:0 8px 32px #62268c21}h1{margin:0;color:#4e1475}label{display:block;margin:11px 0;font-weight:650}input:not([type=checkbox]){width:100%;display:block;font:inherit;margin-top:5px;padding:10px;border:1px solid #b797cc;border-radius:8px}small{color:#533c65}button{display:block;width:100%;background:#601590;color:#fff;font:700 16px system-ui;padding:13px;border:0;border-radius:10px;margin-top:16px}.error{padding:12px;border-radius:8px;background:#ffe3e3;color:#760b14}fieldset{border:1px solid #dbc9e6;border-radius:10px;margin:12px 0}a{color:#601590}
</style>
<main><h1>Rehmat one-time setup</h1><p>rehmatpoultryfarm.pro</p>
<?php if ($error!==''): ?><p class="error" role="alert"><?=ri_esc($error)?></p><?php endif ?>
<form method="post" action="/install.php"><input type="hidden" name="csrf" value="<?=$token?>">
<?php if (!$unlocked): ?>
<label>One-time setup key<input name="setup_key" type="password" autocomplete="off" minlength="48" maxlength="48" required></label><button>Unlock setup</button>
<?php else: ?>
<fieldset><legend>New empty MySQL database</legend>
<label>Database host<input name="db_host" value="localhost" maxlength="253" required></label>
<label>Database port<input name="db_port" value="3306" inputmode="numeric" maxlength="5" required></label>
<label>Database name<input name="db_name" maxlength="64" required></label>
<label>Database username<input name="db_user" maxlength="128" required></label>
<label>Database password<input name="db_password" type="password" autocomplete="off" maxlength="512" required></label>
<details><summary>Optional database TLS</summary><label>Hosting provider’s CA file path<input name="db_ssl_ca" maxlength="512"></label></details></fieldset>
<fieldset><legend>Your first admin</legend>
<label>Admin username<input name="admin_user" autocomplete="username" maxlength="72" required></label>
<label>Admin password<input name="admin_password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
<label>Confirm admin password<input name="admin_password_again" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
</fieldset>
<label><input type="checkbox" name="confirm_empty" value="yes" required> This is a new empty database. Publish the website when setup passes.</label>
<button>Install and open website</button>
<?php endif ?></form></main></html>
