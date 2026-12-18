<?php
require __DIR__.'/debug-log.test.php';
$db=new SettingsDatabase;$db->record['params']=json_encode(['ui_language'=>'ru-RU','other'=>'preserved','log_level'=>'maximum','zero_retention'=>true,'retention_days'=>7,'default_keep_job'=>false,'default_keep_rollback'=>false,'default_remove_media'=>false],JSON_UNESCAPED_UNICODE);
$settings=new \ListingBridge\Component\Listingbridge\Administrator\Service\AppSettings($db);
$migrated=$settings->get();
checkDebug($migrated['retention_mode']==='immediate'&&$migrated['zero_retention']===true,'Legacy zero retention migrates to Immediate');
$stored=json_decode($db->record['params'],true);
checkDebug(($stored['retention_mode']??'')==='immediate'&&$stored['retention_days']===7&&$stored['other']==='preserved','Migration persists once, keeps hidden preferences and unrelated params');
checkDebug($migrated['log_level']==='normal'&&$stored['log_level']==='normal','Immediate migration downgrades detailed logging');

$saved=$settings->save(['retention_mode'=>'extended','retention_days'=>30,'default_keep_job'=>true,'default_keep_rollback'=>true,'default_remove_media'=>true]);
checkDebug($saved['retention_mode']==='extended'&&$saved['retention_days']===30&&$saved['default_keep_job']===true&&$saved['default_keep_rollback']===true&&$saved['zero_retention']===false,'Atomic extended save normalizes response');
$saved=$settings->save(['retention_mode'=>'minimal']);
checkDebug($saved['retention_mode']==='minimal'&&$saved['retention_days']===30&&$saved['default_keep_job']===true&&$saved['default_keep_rollback']===true&&$saved['default_remove_media']===true,'Switching to Minimal preserves Extended preferences');
$saved=$settings->save(['log_level'=>'maximum']);checkDebug($saved['log_level']==='maximum'&&$saved['debug']===true,'Maximum allowed with Minimal');
$saved=$settings->save(['retention_mode'=>'immediate','retention_days'=>12]);checkDebug($saved['retention_mode']==='immediate'&&$saved['retention_days']===12&&$saved['default_keep_job']===true,'Switching to Immediate preserves preferences and downgrades logging');
checkDebug($saved['log_level']==='normal'&&$saved['debug']===false,'Detailed logging downgraded when Immediate arrives alone');
$saved=$settings->save(['log_level'=>'off']);checkDebug($saved['log_level']==='off','Off allowed with Immediate');
$before=$db->record['params'];
foreach([
    [['retention_mode'=>'immediate','log_level'=>'progressive'],'Immediate rejects explicit progressive logging'],
    [['retention_mode'=>'immediate','log_level'=>'maximum'],'Immediate rejects explicit maximum logging'],
    [['retention_days'=>0],'Zero days rejected'], [['retention_days'=>31],'31 days rejected'], [['retention_days'=>2.5],'Fractional days rejected'], [['retention_days'=>'abc'],'Text days rejected'],
    [['retention_mode'=>'forever'],'Unknown retention mode rejected'], [['log_level'=>'verbose'],'Unknown log level rejected'], [['ui_language'=>'de-DE'],'Unknown language rejected'], [['unknown'=>1],'Unknown field rejected'],
] as [$payload,$message]){
    $failed=false;try{$settings->save($payload);}catch(\RuntimeException $e){$failed=$e->getCode()===400;}
    checkDebug($failed,$message);checkDebug($db->record['params']===$before,$message.' atomically');
}
$saved=$settings->save(['log_level'=>'off','retention_mode'=>'extended']);checkDebug($saved['retention_mode']==='extended'&&$saved['log_level']==='off','Combined save permits off logging in Extended');
$settings->logging('progressive');$settings->updateChecks(false);$after=json_decode($db->record['params'],true);
checkDebug($after['retention_mode']==='extended'&&$after['other']==='preserved'&&$after['ui_language']==='ru-RU'&&$after['update_checks']===false,'Legacy helpers preserve mode and unrelated params');
$legacy=new SettingsDatabase;$legacy->record['params']=json_encode(['retention_days'=>5,'other'=>'kept']);
$legacySettings=new \ListingBridge\Component\Listingbridge\Administrator\Service\AppSettings($legacy);
checkDebug($legacySettings->get()['retention_mode']==='extended'&&$legacySettings->get()['retention_days']===5,'Custom legacy lifetime migrates to Extended');
$legacy=new SettingsDatabase;$legacy->record['params']=json_encode(['default_keep_job'=>true]);
$legacySettings=new \ListingBridge\Component\Listingbridge\Administrator\Service\AppSettings($legacy);
checkDebug($legacySettings->get()['retention_mode']==='extended','Legacy keep job migrates to Extended');
$legacy=new SettingsDatabase;$legacy->record['params']=json_encode(['other'=>'kept']);
$legacySettings=new \ListingBridge\Component\Listingbridge\Administrator\Service\AppSettings($legacy);
checkDebug($legacySettings->get()['retention_mode']==='minimal','Default legacy migrates to Minimal');
$legacy=new SettingsDatabase;$legacy->record['params']=json_encode(['debug_mode'=>true,'other'=>'kept']);
$legacySettings=new \ListingBridge\Component\Listingbridge\Administrator\Service\AppSettings($legacy);
$migratedDebug=$legacySettings->get();
checkDebug($migratedDebug['log_level']==='maximum'&&$migratedDebug['debug']===true&&$migratedDebug['retention_mode']==='minimal','Legacy debug_mode migrates to maximum logging and default retention');
$saved=$legacySettings->save(['update_checks'=>'false','default_remove_media'=>'0','retention_days'=>'7','retention_mode'=>'extended']);
checkDebug($saved['update_checks']===false&&$saved['default_remove_media']===false&&$saved['retention_days']===7,'String booleans and numeric strings are validated and normalized');
$saved=$legacySettings->updateChecks(false);checkDebug($saved['update_checks']===false&&$saved['log_level']==='maximum'&&$saved['retention_mode']==='extended','Legacy updateChecks helper preserves other settings');
$saved=$legacySettings->debug(false);checkDebug($saved['log_level']==='normal'&&$saved['debug']===false&&$saved['retention_mode']==='extended','Legacy debug helper toggles only logging level');
$saved=$legacySettings->debug(true);checkDebug($saved['log_level']==='maximum'&&$saved['debug']===true,'Legacy debug helper enables maximum logging');
$saved=$legacySettings->save(['retention_mode'=>'immediate','log_level'=>'off']);
checkDebug($saved['retention_mode']==='immediate'&&$saved['log_level']==='off'&&$saved['debug']===false,'Combined save permits Off logging in Immediate');
echo "PASS: atomic settings save, one-time legacy retention migration, hidden preference preservation and validation\n";
