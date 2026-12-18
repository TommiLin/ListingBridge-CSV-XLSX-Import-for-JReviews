<?php
require __DIR__.'/../component/admin/src/Service/RetentionPolicy.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\RetentionPolicy as R;
function verifyRetention($ok,$message){if(!$ok)throw new RuntimeException($message);}
$now=1700000000;
verifyRetention(R::mode([])==='minimal','Default mode');
verifyRetention(R::deadline(['retention_mode'=>'minimal'],$now)===$now+86400,'24-hour deadline');
verifyRetention(R::deadline(['retention_mode'=>'extended','retention_days'=>7],$now)===$now+604800,'Extended deadline');
verifyRetention(R::deadline(['retention_mode'=>'immediate'],$now)===$now,'Immediate deadline');
verifyRetention(R::deadline(['retention_mode'=>'minimal','save_job'=>true],$now)===null,'Saved job has no deadline');
$job=['status'=>'finished_errors','settings'=>['retention_mode'=>'minimal'],'meta'=>['retention_expires'=>$now+86400],'modified'=>gmdate('Y-m-d H:i:s',$now)];
verifyRetention(!R::expired($job,$now+86399)&&R::expired($job,$now+86400),'Expiry boundary');
$job['status']='importing';verifyRetention(!R::expired($job,$now+999999),'Active imports never expire');
$job['status']='finished';$job['settings']['keep_rollback']=true;verifyRetention(!R::expired($job,$now+999999),'Explicit rollback retention protected');
echo "PASS: retention modes, expiry boundary, active and saved job protection.\n";
