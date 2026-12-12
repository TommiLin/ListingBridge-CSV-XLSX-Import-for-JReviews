<?php
require __DIR__.'/cli-bootstrap.php';
require __DIR__.'/admin/src/Testing/Suite.php';
$results=\ListingBridge\Component\Listingbridgetests\Administrator\Testing\Suite::run($argv[1]??__DIR__.'/../src/admin');
echo json_encode($results,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES).PHP_EOL;
exit(count(array_filter($results,static fn($r)=>$r['status']==='FAIL'))?1:0);
