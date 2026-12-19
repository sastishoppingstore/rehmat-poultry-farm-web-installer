<?php
declare(strict_types=1);
require dirname(__DIR__).'/lib/common.php';
require dirname(__DIR__).'/lib/accounts.php';
require dirname(__DIR__).'/lib/remember.php';
require dirname(__DIR__).'/lib/farm.php';
require dirname(__DIR__).'/lib/rewards.php';
require dirname(__DIR__).'/lib/reports.php';
require dirname(__DIR__).'/lib/support.php';
require dirname(__DIR__).'/lib/roles.php';
require dirname(__DIR__).'/lib/plans.php';
require dirname(__DIR__).'/lib/content.php';
require dirname(__DIR__).'/lib/public_settings.php';
require dirname(__DIR__).'/lib/staff_reports.php';
require dirname(__DIR__).'/lib/preferences.php';
require dirname(__DIR__).'/lib/announcements.php';

function csrf_cookie(): void {
    setcookie('csrftoken',$_SESSION['csrf'],['expires'=>0,'path'=>($GLOBALS['rehmat_base']?:'').'/','secure'=>!setting('local_dev',false),'httponly'=>false,'samesite'=>'Strict']);
}
function headers_for_app(): void {
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header('X-Robots-Tag: noindex, nofollow, noarchive');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self'; script-src 'self'; object-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'self'");
}
function preview_session(string $base): void {
    session_name('Rehmat_'.substr(hash('sha256',$base),0,12));
    ini_set('session.use_strict_mode','1');
    ini_set('session.use_only_cookies','1');
    session_set_cookie_params(['lifetime'=>0,'path'=>$base.'/','secure'=>!setting('local_dev',false),
        'httponly'=>true,'samesite'=>'Strict']);
    session_start();
}
function preview_screen(string $action,string $token, bool $invalid=false): never {
    header('Content-Type: text/html; charset=utf-8');
    http_response_code($invalid ? 401 : 200);
    $esc=static fn(string $value): string=>htmlspecialchars($value,ENT_QUOTES,'UTF-8');
    $style=$esc($action.'style.css');
    $post=$esc($action);
    $csrf=$esc($token);
    $message=$invalid ? '<p id="notice" role="alert">Sign-in did not match. Try again.</p>' : '';
    $art=<<<'SVG'
<svg class="auth-illustration" viewBox="0 0 480 270" aria-hidden="true"><ellipse cx="242" cy="215" rx="186" ry="34" fill="#412085" fill-opacity=".45"/><circle cx="222" cy="121" r="90" fill="#b58ef1" fill-opacity=".34"/><path d="M100 177c-11-35 14-65 44-73 6-23 35-41 65-32 18 5 33 19 35 46 21 15 23 56-7 78-35 27-97 24-128-1z" fill="#fff5e4"/><path d="M99 165c-25-11-40-34-43-60 24 13 45 15 65 14-17 7-24 27-22 46z" fill="#e4d1ff"/><path d="M161 120c8-20 25-27 45-23-3 16-12 32-25 43-11-4-17-11-20-20z" fill="#f5ddb1"/><circle cx="224" cy="94" r="5" fill="#34214a"/><path d="M243 101l31 10-27 13z" fill="#ffb250"/><path d="M191 74c-7-21 2-34 13-33 8 0 11 8 12 18 8-14 18-16 23-6 3 6 2 15-4 23" fill="#fc8eac"/><path d="M150 202l-7 17m52-17l7 17m-68 0h21m37 0h23" stroke="#ffb250" stroke-width="7" stroke-linecap="round" fill="none"/><path d="M299 161c0-49 91-49 91 0" stroke="#ffd397" stroke-width="9" fill="none"/><path d="M316 172c-12-7-6-35 5-39 13-4 20 16 18 30zm22 2c-4-16 1-32 12-35 13-3 21 16 18 33zm26-9c2-11 10-23 20-23 12 0 13 13 8 23z" fill="#fff8e4"/><path d="M282 167h122l-16 47c-6 16-81 16-89 1z" fill="#d69657"/><path d="M284 168h118m-111 18h102m-96 14h93m-70-31 10 52m18-52v53m25-53-9 52" stroke="#ffce8b" stroke-width="5" fill="none" stroke-linecap="round"/><circle cx="337" cy="79" r="4" fill="#f7dbff"/><circle cx="85" cy="78" r="4" fill="#f7dbff"/><path d="M281 56v18m-9-9h18m112 35v17m-8-8h16" stroke="#f7dbff" stroke-width="3" stroke-linecap="round"/></svg>
SVG;
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Rehmat private review</title><link rel="stylesheet" href="'.$style.'"></head><body data-theme="violet"><header class="topbar"><span class="brand"><b aria-hidden="true">R</b><span>Rehmat<small>POULTRY FARM</small></span></span></header><main class="shell"><div class="auth"><section class="hero auth-hero"><p class="eyebrow">Your farm workspace</p><h1>Rehmat Poultry Farm</h1><p>Manage hens, track eggs, and review farm activity.</p>'.$art.'</section><section class="card"><h2>Rehmat private review</h2><p class="subtle">Sign in to the private test site first, then use your test account.</p>'.$message.
        '<form class="fields" action="'.$post.'" method="post"><input type="hidden" name="csrf" value="'.$csrf.'"><label class="field"><span>Review username</span><input name="username" autocomplete="username" required maxlength="72"></label><label class="field"><span>Review password</span><input name="password" type="password" autocomplete="current-password" required maxlength="72"></label><div class="actions"><button type="submit" class="btn">Open private review</button></div></form></section></div></main><footer class="footer">Rehmat Poultry Farm · Private test</footer></body></html>';
    exit;
}
function preview_form_gate(string $base): bool {
    $uri=(string)parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    if($base===''||($uri!==$base&&!str_starts_with($uri,$base.'/')))return false;
    $path=substr($uri,strlen($base));$method=strtoupper($_SERVER['REQUEST_METHOD']??'GET');
    $hash=(string)setting('preview_hash');$user=(string)setting('preview_user');
    if($hash===''||$user==='')return false;
    $route=$base.'/_private-review/';
    if($uri===$route.'style.css'&&$method==='GET'){
        header('Content-Type: text/css; charset=utf-8');
        readfile(__DIR__.'/static/app.css');exit;
    }
    if($uri===$route||$uri===$base.'/_private-review'){
        if(!in_array($method,['GET','POST'],true))reject('Method not allowed.',405);
        preview_session($base);
        if(!isset($_SESSION['token']))$_SESSION['token']=bin2hex(random_bytes(32));
        if($method==='GET')preview_screen($route,$_SESSION['token']);
        $origin=(string)($_SERVER['HTTP_ORIGIN']??'');
        $same=$origin===rtrim((string)setting('public_origin'),'/')||
            (in_array($origin,['','null'],true)&&($_SERVER['HTTP_SEC_FETCH_SITE']??'')==='same-origin');
        if(!$same||!is_string($_POST['csrf']??null)||
            !hash_equals($_SESSION['token'],$_POST['csrf']))reject('Open the private review sign-in and try again.',403);
        rate_limit('preview-'.substr(hash('sha256',$base),0,14),10);
        $u=$_POST['username']??null;$pw=$_POST['password']??null;
        if(!is_string($u)||!is_string($pw)||strlen($u)>72||strlen($pw)>72||
            !password_verify($pw,$hash)||!hash_equals($user,$u))preview_screen($route,$_SESSION['token'],true);
        session_regenerate_id(true);
        $_SESSION=['access'=>hash('sha256',$hash),'until'=>time()+7200];
        session_write_close();$_SESSION=[];
        header('Location: '.$base.'/',true,303);exit;
    }
    $cookie='Rehmat_'.substr(hash('sha256',$base),0,12);
    if(isset($_COOKIE[$cookie])){
        preview_session($base);
        $granted=is_string($_SESSION['access']??null)&&hash_equals(hash('sha256',$hash),$_SESSION['access'])
            &&is_int($_SESSION['until']??null)&&$_SESSION['until']>time();
        if($granted)return true;
        session_write_close();$_SESSION=[];session_id('');
    }
    if($method==='GET'&&in_array($path,['','/','/user/register','/user/register/'],true)
        &&empty($_SERVER['HTTP_AUTHORIZATION'])&&empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])
        &&empty($_SERVER['PHP_AUTH_USER'])){
        header('Location: '.$route,true,302);exit;
    }
    return false;
}
try {
    $f=getenv('REHMAT_CONFIG_FILE')?:dirname(__DIR__).'/private/config.php';
    if(!is_file($f))reject('Rehmat test site is not configured.',503);
    $GLOBALS['rehmat_settings']=require $f;
    if(!is_array($GLOBALS['rehmat_settings']))throw new RuntimeException('Private configuration is invalid.');
    $base=(string)setting('base','');
    if($base!==''&&!preg_match('#\A(?:/[A-Za-z0-9_-]+)+\z#',$base))throw new RuntimeException('Mount path is invalid.');
    $GLOBALS['rehmat_base']=$base;
    headers_for_app();
    $reqHost=strtolower((string)($_SERVER['HTTP_HOST']??''));
    $expected=parse_url((string)setting('public_origin'),PHP_URL_HOST);
    $expectedPort=parse_url((string)setting('public_origin'),PHP_URL_PORT);
    if(!$expected||$reqHost!==strtolower($expected.($expectedPort?':'.$expectedPort:'')))reject('Unrecognized hostname.',400);
    if(!setting('local_dev',false)&&($_SERVER['HTTPS']??'')!=='on')reject('HTTPS is required.',400);
    if (setting('preview_only',true)&&(!setting('local_dev',false)||setting('preview_form',false))&&
        !(setting('preview_form',false)&&preview_form_gate($base))){
        $authUser=(string)($_SERVER['PHP_AUTH_USER']??'');
        $authPass=(string)($_SERVER['PHP_AUTH_PW']??'');
        if($authUser===''&&$authPass===''){
            $raw=(string)($_SERVER['HTTP_AUTHORIZATION']??$_SERVER['REDIRECT_HTTP_AUTHORIZATION']??'');
            if(strlen($raw)<=2048&&preg_match('/\ABasic ([A-Za-z0-9+\/=]+)\z/i',$raw,$m)){
                $decoded=base64_decode($m[1],true);
                if(is_string($decoded)&&str_contains($decoded,':'))[$authUser,$authPass]=explode(':',$decoded,2);
            }
        }
        if(!hash_equals((string)setting('preview_user',''),$authUser)||!setting('preview_hash')||!password_verify($authPass,(string)setting('preview_hash'))){
            header('WWW-Authenticate: Basic realm="Rehmat private test"');reject('This test version is private.',401);
        }
    }
    $originPath=(string)parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH);
    if($base&&$originPath!==$base&&!str_starts_with($originPath,$base.'/'))reject('Page not found.',404);
    if($base&&$originPath===$base){header('Location: '.$base.'/',true,302);exit;}
    $path=substr($originPath,strlen($base));
    $method=strtoupper((string)($_SERVER['REQUEST_METHOD']??'GET'));
    if($method==='GET'&&preg_match('#\A/static/(app\.css|install\.css|landing\.css|app\.js|install\.js|landing\.js|features\.js|reports\.js|icon-(?:192|512)\.png)\z#',$path,$matches)){
        $file=__DIR__.'/static/'.$matches[1];
        header('Content-Type: '.match(pathinfo($file,PATHINFO_EXTENSION)){'css'=>'text/css; charset=utf-8','js'=>'application/javascript; charset=utf-8',default=>'image/png'});
        readfile($file);exit;
    }
    if($method==='GET'&&$path==='/manifest.webmanifest'){
        $cfg=cfg();$brand=(string)($cfg['site_name']?:'Rehmat Poultry Farm');
        $palette=match($cfg['theme']){'forest'=>'#145542','navy'=>'#253D73',default=>'#4c247b'};
        header('Content-Type: application/manifest+json; charset=utf-8');
        echo json_encode(['id'=>url_for('/'),'name'=>$brand,'short_name'=>'Rehmat','start_url'=>url_for('/'),'scope'=>url_for('/'),'display'=>'standalone','theme_color'=>$palette,'background_color'=>'#f7f2ff','icons'=>[['src'=>url_for('/static/icon-192.png'),'sizes'=>'192x192','type'=>'image/png','purpose'=>'any'],['src'=>url_for('/static/icon-512.png'),'sizes'=>'512x512','type'=>'image/png','purpose'=>'any maskable']]],JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        exit;
    }
    if($method==='GET'&&$path==='/service-worker.js'){
        header('Content-Type: application/javascript; charset=utf-8');
        header('Service-Worker-Allowed: '.url_for('/'));
        readfile(__DIR__.'/static/service-worker.js');
        exit;
    }
    if(session_status()!==PHP_SESSION_ACTIVE){
        session_name('Rehmat_'.substr(hash('sha256',$base),0,12));
        ini_set('session.use_strict_mode','1');
        ini_set('session.use_only_cookies','1');
        session_set_cookie_params(['lifetime'=>0,'path'=>($base?:'').'/','secure'=>!setting('local_dev',false),'httponly'=>true,'samesite'=>'Lax']);
        session_start();
    }
    if(!isset($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
    csrf_cookie();
    if($method==='GET')remember_resume();
    if($method==='POST'){
        $t=(string)($_SERVER['HTTP_X_CSRFTOKEN']??'');
        if(!hash_equals($_SESSION['csrf'],$t))reject('Your session check failed. Reload and try again.',403);
        if(isset($_SERVER['HTTP_ORIGIN'])&&$_SERVER['HTTP_ORIGIN']!==rtrim((string)setting('public_origin'),'/'))reject('Invalid request origin.',403);
    }
    if($method==='GET'&&in_array($path,['/','/user/register','/user/register/','/admin','/admin/'],true)){
        header('Content-Type: text/html; charset=utf-8');
        echo str_replace('__REHMAT_BASE__',htmlspecialchars($base,ENT_QUOTES,'UTF-8'),file_get_contents(__DIR__.'/front.html'));
        exit;
    }
    staff_guard($path,$method);
    if(str_starts_with($path,"/purchase-confirmation/") && ($u=current_user()) && $u["is_staff"])require_capability("operations","finance","accounts");
    staff_report_routes($method,$path);
    roles_routes($method,$path);
    announcement_routes($method,$path);
    content_routes($method,$path);
    plan_route($method,$path);
    support_routes($method,$path);
    export_routes($method,$path);
    audit_routes($method,$path);
    preferences_routes($method,$path);
    account_routes($method,$path);
    farm_route($method,$path);
    reward_route($method,$path);
    reject('Page not found.',404);
} catch(HttpError $e) { respond(['error'=>$e->getMessage()],$e->status); }
catch(Throwable $e) { error_log('Rehmat request failed: '.get_class($e).' '.basename($e->getFile()).':'.$e->getLine()); respond(['error'=>'The request could not be completed.'],500); }
