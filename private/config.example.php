<?php
// Copy to config.php OUTSIDE the document root, or within the protected private/ directory.
return [
 'base'=>'', // e.g. /rehmat-test with NO trailing slash when mounted under a subdirectory
 'public_origin'=>'https://rehmat-test.example.invalid',
 'db_host'=>'', 'db_port'=>3306, 'db_name'=>'', 'db_user'=>'', 'db_password'=>'', 
 'db_ssl_ca'=>'', // where provider supplies a verified CA file
 'payout_key'=>'', // optional, 32 random bytes base64-encoded; private config only
 'local_dev'=>false,'preview_only'=>true,'preview_user'=>'','preview_hash'=>'',
 'farm_operations'=>false,'physical_farm'=>false,'manual_transfers'=>false,'allow_unpaid_test_orders'=>false
];
