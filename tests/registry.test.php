<?php
require __DIR__.'/../tests-component/cli-bootstrap.php';
require __DIR__.'/../tests-component/admin/src/Testing/Suite.php';
use ListingBridge\Component\Listingbridgetests\Administrator\Testing\Suite;
$catalog=Suite::catalog();$ids=array_column($catalog,'id');
if(count($ids)!==28 || count(array_unique($ids))!==28)throw new RuntimeException('Invalid test registry');
foreach($ids as $id){$results=Suite::run(__DIR__.'/../component/admin',$id);if(count($results)!==1 || $results[0]['id']!==$id || $results[0]['status']!=='PASS')throw new RuntimeException(json_encode($results));}
if(Suite::run(__DIR__.'/../component/admin','unknown')!==[])throw new RuntimeException('Unknown test ran');
echo 'PASS: registry and independent execution of all 28 tests'.PHP_EOL;
