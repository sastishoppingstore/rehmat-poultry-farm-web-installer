<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/lib/common.php';
require dirname(__DIR__).'/lib/accounts.php';

function ask_setup(string $label, string $default = ''): string {
    echo $label.($default !== '' ? " [$default]" : '').': ';
    $line = fgets(STDIN);
    if ($line === false) throw new RuntimeException('Setup cancelled.');
    $value = trim($line);
    return $value === '' ? $default : $value;
}
function setup_password(): string {
    if (!function_exists('system') || !function_exists('stream_isatty') || !stream_isatty(STDIN)) {
        throw new RuntimeException('Run setup directly in an interactive SSH terminal.');
    }
    system('stty -echo', $status);
    if ($status !== 0) throw new RuntimeException('Unable to hide password input safely.');
    try {
        echo 'Database password (hidden): ';
        $line = fgets(STDIN);
        if ($line === false) throw new RuntimeException('Setup cancelled.');
        $value = rtrim($line, "\r\n");
        if ($value === '' || str_contains($value, "\0")) throw new RuntimeException('A database password is required.');
        return $value;
    } finally {
        system('stty echo');
        echo PHP_EOL;
    }
}
$stage = 'input';
$temp = null;
$schemaStarted = false;
$lock = null;
try {
    if (PHP_VERSION_ID < 80200 || !extension_loaded('pdo_mysql')) throw new RuntimeException('PHP 8.2+ and PDO MySQL are required.');
    umask(0077);
    $private = dirname(__DIR__).'/private';
    $path = $private.'/config.php';
    if (!is_writable($private) || !is_file($private.'/.htaccess')) throw new RuntimeException('The private folder or its protection file is missing or not writable.');
    $lock = fopen($private.'/.setup-lock','c');
    if (!$lock || !flock($lock,LOCK_EX|LOCK_NB)) throw new RuntimeException('Another setup is already running.');
    clearstatcache(true,$path);
    if (file_exists($path) || is_link($path)) throw new RuntimeException('Existing configuration detected. This installer will not overwrite it.');
    $origin = strtolower(rtrim(ask_setup('Website HTTPS URL, no path','https://rehmatpoultryfarm.pro'),'/'));
    if (!preg_match('/\Ahttps:\/\/[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?(?::[1-9][0-9]{0,4})?\z/D',$origin)
        || !filter_var(parse_url($origin,PHP_URL_HOST),FILTER_VALIDATE_DOMAIN,FILTER_FLAG_HOSTNAME)) {
        throw new RuntimeException('Use the full HTTPS origin, such as https://example.com.');
    }
    $host = ask_setup('Database host','localhost');
    $port = ask_setup('Database port','3306');
    $name = ask_setup('New empty database name');
    $dbUser = ask_setup('Database username');
    if (!preg_match('/\A[A-Za-z0-9.:-]{1,253}\z/',$host) ||
        !preg_match('/\A[0-9]{1,5}\z/',$port) || (int)$port<1 || (int)$port>65535 ||
        !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/',$name) || $dbUser==='' || strlen($dbUser)>128 ||
        !preg_match('/\A[A-Za-z0-9_.@-]{1,128}\z/',$dbUser)) throw new RuntimeException('Check the database host, port, name and username.');
    $dbPass = setup_password();
    $ca = ask_setup('Database TLS CA file path (Enter if not supplied)');
    if ($ca !== '' && (!is_file($ca) || !is_readable($ca))) throw new RuntimeException('Database TLS CA file is not readable.');
    $admin = user_name(['username'=>ask_setup('First admin username')]);
    $visibility = strtoupper(ask_setup('Type LIVE to open the site now, or press Enter for private preview','PREVIEW'));
    if (!in_array($visibility,['LIVE','PREVIEW'],true)) throw new RuntimeException('Choose LIVE or PREVIEW.');
    echo "This will install ONLY into the empty database '$name'.\n";
    if (ask_setup('Type INSTALL to continue') !== 'INSTALL') throw new RuntimeException('Setup cancelled. Nothing was installed.');

    $stage = 'connection';
    $opt = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::MYSQL_ATTR_MULTI_STATEMENTS=>true];
    if ($ca !== '') {
        $opt[PDO::MYSQL_ATTR_SSL_CA] = $ca;
        $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = true;
    }
    $db = new PDO("mysql:host=$host;port=$port;dbname=$name;charset=utf8mb4",$dbUser,$dbPass,$opt);
    $dbLock = 'rehmat-setup-'.substr(hash('sha256',$name),0,36);
    $q=$db->prepare('SELECT GET_LOCK(?,0)');$q->execute([$dbLock]);
    if ((int)$q->fetchColumn() !== 1) throw new RuntimeException('Another setup is using this database.');
    $q->closeCursor();
    if ($db->query('SHOW FULL TABLES')->fetchColumn() !== false) throw new RuntimeException('Database is not empty. No tables were changed. Create a new empty database.');
    $sql = file_get_contents(__DIR__.'/schema.sql');
    if (!is_string($sql) || $sql === '') throw new RuntimeException('Schema file is missing.');
    $stage = 'schema';
    $schemaStarted = true;
    $q = $db->query($sql);
    do { if ($q->columnCount() > 0) $q->fetchAll(); } while ($q->nextRowset());
    $q->closeCursor();
    if ((int)$db->query('SELECT COUNT(*) FROM auth_user')->fetchColumn() !== 0 ||
        (int)$db->query('SELECT COUNT(*) FROM farm_config')->fetchColumn() !== 1 ||
        $db->query("SHOW COLUMNS FROM rehmat_customer_preference LIKE 'staff_payout_opt_in'")->fetchColumn()===false) {
        throw new RuntimeException('Schema checks failed.');
    }
    $stage = 'configuration';
    $isPreview = $visibility === 'PREVIEW';
    $previewName = $isPreview ? 'review-'.bin2hex(random_bytes(4)) : '';
    $previewPassword = $isPreview ? bin2hex(random_bytes(16)) : '';
    $cfg = ['public_origin'=>$origin,'base'=>'','db_host'=>$host,'db_port'=>(int)$port,'db_name'=>$name,'db_user'=>$dbUser,'db_password'=>$dbPass,'db_ssl_ca'=>$ca,
        'preview_only'=>$isPreview,'preview_user'=>$previewName,'preview_hash'=>$isPreview?password_hash($previewPassword,PASSWORD_DEFAULT):'',
        'local_dev'=>false,'farm_operations'=>false,'physical_farm'=>false,'manual_transfers'=>false,'allow_unpaid_test_orders'=>false,'payout_key'=>''];
    $temp = tempnam($private,'.rehmat-conf-');
    if (!$temp || !chmod($temp,0600) || file_put_contents($temp,"<?php\nreturn ".var_export($cfg,true).";\n",LOCK_EX)===false) {
        throw new RuntimeException('Unable to write protected configuration.');
    }
    $stage = 'admin';
    $GLOBALS['rehmat_settings'] = $cfg;
    $adminPassword = bin2hex(random_bytes(16));
    create_identity($admin,$adminPassword,null,true);
    $stage = 'publish';
    if (file_exists($path) || is_link($path) || !link($temp,$path)) throw new RuntimeException('Configuration was not activated. Do not overwrite an existing configuration.');
    unlink($temp);$temp = null;
    echo "\nSetup complete. Site: $origin/\nAdmin: $origin/admin\nAdmin username: $admin\nFirst admin password: $adminPassword\n";
    if ($isPreview) echo "Private preview username: $previewName\nPrivate preview password: $previewPassword\n";
    echo "Keep credentials private and change your admin password after sign-in. Payment operations remain off.\n";
} catch (Throwable $e) {
    if ($temp && is_file($temp)) unlink($temp);
    $msg = $e instanceof PDOException ? 'Database operation failed during '.$stage.'. Check the credentials and hosting error logs.' : $e->getMessage();
    fwrite(STDERR, "Setup stopped: $msg\n");
    if ($schemaStarted) fwrite(STDERR,"Tables may have been created in the selected new DB. Do not run setup on a populated DB; check that database before retrying.\n");
    exit(1);
}
