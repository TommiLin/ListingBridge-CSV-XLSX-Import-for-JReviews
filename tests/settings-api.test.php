<?php
require __DIR__.'/update-api.test.php';
class SettingsGuardApp extends FakeApp {
    public string $operation='getsettings';
    public function getCmd($key,$default){return $key==='op'?$this->operation:$default;}
}
foreach(['storageprobe','storagebegin','storageconfirm','storagebatch','storagestop','getsettings','savesettings','storageinfo','maintenance','setupdatechecks','setloglevel','setdebug','resetdebug','downloaddebug','purgepreview','purgebegin','purgebatch','purgestop'] as $operation){
    $app=new SettingsGuardApp;$app->operation=$operation;
    $app->allowed=false;expect(false,request($app)['success']);
    $app->allowed=true;$app->method='GET';expect(false,request($app)['success']);
    $app->method='POST';\Joomla\CMS\Session\Session::$valid=false;expect(false,request($app)['success']);\Joomla\CMS\Session\Session::$valid=true;
    expect('no-store',$app->headers['Cache-Control']);
}
echo "PASS: all settings (including atomic savesettings), debug export/reset and destructive purge endpoints require Super User, POST and CSRF\n";
