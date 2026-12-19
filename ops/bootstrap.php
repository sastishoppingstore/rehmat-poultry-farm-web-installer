<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/lib/common.php';
require dirname(__DIR__).'/lib/accounts.php';
$f=getenv('REHMAT_CONFIG_FILE')?:dirname(__DIR__).'/private/config.php';
if(!is_file($f)){fwrite(STDERR,"Missing private config.\n"); exit(1);}
$GLOBALS['rehmat_settings']=require $f;
if((int)(one('SELECT COUNT(*) n FROM auth_user WHERE is_staff=1')['n']??0))reject('Initial staff account already exists.');
echo 'Staff username: ';$username=user_name(['username'=>trim((string)fgets(STDIN))]);
$password=bin2hex(random_bytes(16));
create_identity($username,$password,null,true);
echo "One-time setup password (keep private and change immediately): $password\n";
