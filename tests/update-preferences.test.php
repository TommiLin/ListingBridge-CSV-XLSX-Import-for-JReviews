<?php
require __DIR__.'/debug-log.test.php';
$db=new SettingsDatabase;$settings=new \ListingBridge\Component\Listingbridge\Administrator\Service\AppSettings($db);
checkDebug($settings->get()['update_checks']===true,'Automatic checks default on');$settings->updateChecks(false);checkDebug($settings->get()['update_checks']===false,'Permanent ignore saved');checkDebug(json_decode($db->record['params'],true)['other']==='preserved','Ignore preserves unrelated settings');$settings->updateChecks(true);checkDebug($settings->get()['update_checks']===true,'Automatic checks can be restored');echo "PASS: persistent update-check preference, safe defaults, unrelated parameter preservation and restoring checks\n";

foreach([false,0,'0','false',true,1,'1','true'] as $stored){$db->record['params']=json_encode(['update_checks'=>$stored]);$fresh=new \ListingBridge\Component\Listingbridge\Administrator\Service\AppSettings($db);checkDebug($fresh->get()['update_checks']===filter_var($stored,FILTER_VALIDATE_BOOLEAN),'Fresh request normalizes Joomla persisted booleans');}
echo "PASS: disabled checks survive reload with Joomla numeric/string boolean values\n";
