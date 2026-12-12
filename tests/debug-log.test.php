<?php
namespace Joomla\CMS {
    class Factory {
        public static array $headers=[];
        public static function getApplication(){return new class {
            public function get($key){return 'isolated-debug-fixture';}
            public function setHeader($key,$value,$replace){Factory::$headers[$key]=$value;}
            public function sendHeaders(){}
        };}
    }
}
namespace {
define('JPATH_ROOT','listingbridge-debug-fixture-'.bin2hex(random_bytes(8)));
define('LISTINGBRIDGE_STORAGE_PATH',rtrim(sys_get_temp_dir(),'/\\').'/'.JPATH_ROOT);
spl_autoload_register(function($class){$prefix='ListingBridge\\Component\\Listingbridge\\Administrator\\Service\\';if(str_starts_with($class,$prefix))require __DIR__.'/../component/admin/src/Service/'.substr($class,strlen($prefix)).'.php';});
use ListingBridge\Component\Listingbridge\Administrator\Service\{Database,AppSettings,DebugLog,PrivateFiles};
class SettingsDatabase extends Database {
    public array $record=['extension_id'=>1,'params'=>'{"ui_language":"ru-RU","other":"preserved"}'];
    public function __construct(){}
    public function table(string $name):string{return $name;}
    public function row(string $sql):?array{return $this->record;}
    public function update(string $table,array $data,string $where):void{$this->record=array_replace($this->record,$data);}
}
function checkDebug($ok,string $message){if(!$ok)throw new RuntimeException($message);}
$db=new SettingsDatabase;$settings=new AppSettings($db);$path=DebugLog::path();$dir=PrivateFiles::directory();
try{
    checkDebug($settings->get()['log_level']==='normal','Normal is always enabled by default');
    DebugLog::write('detail',[],null,$settings);checkDebug(!is_file($path),'Normal excludes detail');
    DebugLog::write('import.started',['job_id'=>'fixture'],null,$settings);checkDebug(is_file($path),'Normal records lifecycle');
    DebugLog::finish('fixture',$settings);checkDebug(DebugLog::info()['bytes']===0,'Normal clears on completion');
    $settings->logging('maximum');checkDebug(json_decode($db->record['params'],true)['other']==='preserved','Unrelated params preserved');
    DebugLog::write('detail',['source'=>['title'=>'visible','password'=>'secret-value'],'sql'=>"SELECT * WHERE title='private-value'"],new RuntimeException('password=hidden'),$settings);
    $body=file_get_contents($path);$record=json_decode(trim($body),true);checkDebug(isset($record['trace'])&&$record['source']['title']==='visible','Maximum records detail and trace');checkDebug(!str_contains($body,'secret-value')&&!str_contains($body,'private-value')&&!str_contains($body,'password=hidden'),'Credentials and SQL literals redacted');
    ob_start();DebugLog::download();checkDebug(ob_get_clean()===$body,'Exact download');
    ob_start();DebugLog::download(['phase'=>'copy','token'=>'private-token','cursor'=>9]);$snapshot=ob_get_clean();
    checkDebug(str_contains($snapshot,'storage.pending')&&!str_contains($snapshot,'private-token'),'Pending migration diagnostics exclude secrets');
    DebugLog::finish('fixture',$settings);checkDebug(DebugLog::info()['bytes']===0,'Maximum clears on completion');DebugLog::write('detail',[],null,$settings);checkDebug(DebugLog::info()['bytes']===0,'Completion remains empty in same request');
    $settings->logging('progressive');file_put_contents($path,str_repeat('x',DebugLog::LIMIT+1));DebugLog::write('detail',[],null,$settings);DebugLog::finish('fixture',$settings);checkDebug(DebugLog::info()['bytes']>DebugLog::LIMIT,'Progressive retains past threshold and completion');
    DebugLog::clear();checkDebug(DebugLog::info()['bytes']===0,'Manual reset available');
    try{$settings->logging('unknown');throw new RuntimeException('Invalid level accepted');}catch(\RuntimeException $e){checkDebug($e->getCode()===400,'Invalid level rejected');}
    $settings->debug(true);checkDebug($settings->get()['log_level']==='maximum','Legacy compatibility');
    $a=str_repeat('a',32);$b=str_repeat('b',32);$settings->logging('maximum');DebugLog::scope($b);
    DebugLog::write('validation.source',['job_id'=>$b,'source'=>['password'=>'synthetic-sensitive']],null,$settings);
    DebugLog::write('validation.plan',['job_id'=>$b,'plan'=>['article'=>['title'=>'synthetic-sensitive']]],null,$settings);$bPath=DebugLog::path();$bBody=file_get_contents($bPath);checkDebug(!str_contains($bBody,'synthetic-sensitive'),'Source sensitivity propagates to later plan events');
    DebugLog::finish($a,$settings);checkDebug(file_get_contents($bPath)===$bBody,'Completing A preserves B diagnostics');
    DebugLog::scope($b);DebugLog::write('db.query',['sql'=>'SELECT 42, "synthetic-literal"'],null,$settings);checkDebug(!str_contains(file_get_contents($bPath),'synthetic-literal'),'No SQL literal forms are logged');
    $settings->logging('off');$before=DebugLog::info()['bytes'];DebugLog::write('api.error',[],new RuntimeException('must not log'),$settings);checkDebug(DebugLog::info()['bytes']===$before&&$before===0,'Off stops all writes and resets previous logs');
    foreach(DebugLog::files() as $file)if(is_file($file))unlink($file);DebugLog::scope(null);
    echo "PASS: normal lifecycle, maximum details, redaction, completion clearing, progressive retention, download and reset\n";
}finally{if(is_file($path))unlink($path);if(is_dir($dir))rmdir($dir);}
}
