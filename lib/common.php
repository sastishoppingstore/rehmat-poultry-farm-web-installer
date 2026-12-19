<?php
declare(strict_types=1);
final class HttpError extends RuntimeException {
    public function __construct(public readonly int $status,string $message) { parent::__construct($message); }
}
function reject(string $msg,int $status=400): never { throw new HttpError($status,$msg); }
function respond(mixed $data,int $status=200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE|JSON_THROW_ON_ERROR);
    exit;
}
function setting(string $key,mixed $default=null): mixed { return $GLOBALS['rehmat_settings'][$key] ?? $default; }
function db(): PDO {
    static $p;
    if (!$p) {
        $host=setting('db_host'); $database=setting('db_name'); $port=(int)setting('db_port',3306);
        if (!is_string($host)||!preg_match('/\A[A-Za-z0-9.:-]{1,253}\z/',$host)||!is_string($database)||!preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/',$database)||$port<1||$port>65535)
            throw new RuntimeException('Database is not configured.');
        $opt=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_STRINGIFY_FETCHES=>false];
        if ($ca=setting('db_ssl_ca')) {
            $opt[PDO::MYSQL_ATTR_SSL_CA]=$ca;
            $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT]=true;
        }
        $p=new PDO("mysql:host=$host;port=$port;dbname=$database;charset=utf8mb4",(string)setting('db_user'),(string)setting('db_password'),$opt);
        $p->exec("SET SESSION time_zone = '+00:00'");
        $p->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
    }
    return $p;
}
function stmt(string $sql,array $params=[]): PDOStatement { $s=db()->prepare($sql); foreach(array_values($params) as $i=>$v) $s->bindValue($i+1,$v, is_int($v)?PDO::PARAM_INT:(is_bool($v)?PDO::PARAM_BOOL:($v===null?PDO::PARAM_NULL:PDO::PARAM_STR)));$s->execute();return $s; }
function one(string $sql,array $params=[]): ?array { return stmt($sql,$params)->fetch()?:null; }
function rows(string $sql,array $params=[]): array { return stmt($sql,$params)->fetchAll(); }
function write(string $sql,array $params=[]): int { return stmt($sql,$params)->rowCount(); }
function tx(callable $fn): mixed {
    $p=db(); if ($p->inTransaction()) return $fn();
    $p->beginTransaction();
    try {$result=$fn();$p->commit();return $result;}catch(Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
}
function body(): array {
    static $d=null;
    if($d!==null)return $d;
    $raw=file_get_contents('php://input',false,null,0,32769);
    if($raw===false||strlen($raw)>32768)reject('Request is too large.',413);
    if($raw==='')return $d=[];
    try {$v=json_decode($raw,true,20,JSON_THROW_ON_ERROR);}catch(JsonException){reject('Invalid JSON.');}
    if(!is_array($v)||!str_starts_with(ltrim($raw),'{'))reject('Expected a JSON object.');
    return $d=$v;
}
function strlen_utf8(string $s): int { return function_exists('mb_strlen')?mb_strlen($s,'UTF-8'):preg_match_all('/./us',$s); }
function sval(array $d,string $k,int $max,bool $required=true): string {
    $v=$d[$k]??''; if(!is_string($v)||!preg_match('//u',$v)||strlen_utf8($v)>$max)reject("Invalid $k.");
    $v=in_array($k,['password','current_password'],true)?$v:trim($v);
    if($required&&$v==='')reject("Missing $k.");
    return $v;
}
function integer(array $d,string $k,int $lo,int $hi): int {
    $v=$d[$k]??null;
    if(!is_int($v)||$v<$lo||$v>$hi)reject("Invalid $k.");
    return $v;
}
function utc_now(): string { return (new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u'); }
function iso(?string $date): ?string { if($date===null||$date==='')return null; return (new DateTimeImmutable($date,new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'); }
function url_for(string $path): string { return $GLOBALS['rehmat_base'].('/'.ltrim($path,'/')); }
function cfg(): array { $r=one('SELECT * FROM farm_config WHERE id=1');if(!$r)throw new RuntimeException('Configuration row missing.');return $r; }
function notice(int $uid,string $text): void { write('INSERT INTO farm_notice(text,`read`,created_at,user_id) VALUES(?,0,?,?)',[$text,utc_now(),$uid]); }
function current_user(): ?array {
    if(!isset($_SESSION['uid'],$_SESSION['epoch']))return null;
    $u=one('SELECT id,username,first_name,is_staff,is_superuser,is_active,rehmat_epoch,rehmat_role FROM auth_user WHERE id=?',[(int)$_SESSION['uid']]);
    if(!$u||!$u['is_active']||(int)$u['rehmat_epoch']!==(int)$_SESSION['epoch']) {unset($_SESSION['uid'],$_SESSION['epoch']);return null;}
    return $u;
}
function actor(bool $staff=false): array {
    $u=current_user(); if(!$u)reject('Please sign in.',401);
    if($staff&&!$u['is_staff'])reject('Staff access required.',403);
    return $u;
}
function rate_limit(string $key,int $limit): void {
    $k=substr($key.':'.($_SERVER['REMOTE_ADDR']??'unknown'),0,120);
    tx(function()use($k,$limit){
        $now=utc_now();$later=(new DateTimeImmutable($now,new DateTimeZone('UTC')))->modify('+15 minutes')->format('Y-m-d H:i:s.u');
        write('INSERT IGNORE INTO farm_throttle(`key`,expires_at,`count`) VALUES(?,?,0)',[$k,$later]);
        $r=one('SELECT expires_at,`count` FROM farm_throttle WHERE `key`=? FOR UPDATE',[$k]);
        if($r['expires_at']<=$now)write('UPDATE farm_throttle SET expires_at=?,`count`=1 WHERE `key`=?',[$later,$k]);
        elseif((int)$r['count']>=$limit)reject('Try again in 15 minutes.',429);
        else write('UPDATE farm_throttle SET `count`=`count`+1 WHERE `key`=?',[$k]);
    });
}
function duplicate(PDOException $e): bool {return (int)($e->errorInfo[1]??0)===1062;}
