<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
umask(0077);
$private=dirname(__DIR__).'/private';
$path=$private.'/.web-setup-key.json';
$lock=fopen($private.'/.setup-lock','c');
if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) {
    fwrite(STDERR,"Another setup is active or the private folder is not writable.\n"); exit(1);
}
if (file_exists($private.'/config.php') || is_link($private.'/config.php') || file_exists($private.'/.installed')) {
    fwrite(STDERR,"This installation is already configured. Its setup key cannot be reissued.\n"); exit(1);
}
if (is_link($path) || (file_exists($path) && ($argv[1]??'')!=='--rotate')) {
    fwrite(STDERR,"A key already exists. Use --rotate to expire it and issue another.\n"); exit(1);
}
$key=bin2hex(random_bytes(24));
$payload=json_encode(['sha256'=>hash('sha256',$key),'expires'=>time()+7*86400],JSON_THROW_ON_ERROR)."\n";
$tmp=tempnam($private,'.key-temp-');
if (!$tmp || dirname($tmp)!==realpath($private) || !chmod($tmp,0600) ||
    file_put_contents($tmp,$payload,LOCK_EX)!==strlen($payload)||!rename($tmp,$path)) {
    if (is_string($tmp)&&is_file($tmp)) @unlink($tmp);
    fwrite(STDERR,"Could not write private key settings. Nothing was issued.\n");exit(1);
}
echo "One-time setup key (7 days, keep private): $key\n";
