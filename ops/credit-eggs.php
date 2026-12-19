<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/lib/common.php';
require dirname(__DIR__).'/lib/farm.php';
$f=getenv('REHMAT_CONFIG_FILE')?:dirname(__DIR__).'/private/config.php';
if(!is_file($f))exit(1);
$GLOBALS['rehmat_settings']=require $f;
if(!setting('farm_operations',false)&&!setting('physical_farm',false))exit;
$now=utc_now();
$due=rows('SELECT DISTINCT user_id FROM farm_lot WHERE next_egg_at<=? AND remaining_daily>0 LIMIT 1000',[$now]);
$total=0;
foreach($due as $r)$total+=farm_credit_due((int)$r['user_id'],$now);
echo "Eggs credited: $total\n";
