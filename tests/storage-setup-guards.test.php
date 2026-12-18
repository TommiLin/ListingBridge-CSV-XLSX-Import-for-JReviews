<?php
namespace Joomla\CMS {class Factory{public static $database;public static function getApplication(){return new class{public function get($key){return 'storage-guards-secret-fixture';}};}}}
namespace Joomla\CMS\Component {class ComponentHelper{public static function getParams($name){return new class{public function get($key,$default=null){$params=\Joomla\CMS\Factory::$database->params;return $params[$key]??$default;}};}}}
namespace Joomla\CMS\Uri {class Uri{public static function root(){return 'https://fixture.invalid/site/';}}}
namespace {
$root=sys_get_temp_dir().'/listingbridge-guards-'.bin2hex(random_bytes(8));mkdir($root);mkdir($root.'/site');mkdir($root.'/vault');
define('JPATH_ROOT',$root.'/site');
spl_autoload_register(function($class){$prefix='ListingBridge\\Component\\Listingbridge\\Administrator\\Service\\';if(str_starts_with($class,$prefix))require __DIR__.'/../component/admin/src/Service/'.substr($class,strlen($prefix)).'.php';});
use ListingBridge\Component\Listingbridge\Administrator\Service\{Database,StorageSetup,EncryptedFiles};
class GuardDatabase extends Database{
    public array $params=[];public int $updates=0;
    public function __construct(){$this->driver=new class{public function getPrefix(){return '';}public function quote($value){return "'".$value."'";}public function setQuery($query){return $this;}public function loadResult(){return 1;}};}
    public function table(string $name):string{return $name;}
    public function q($v):string{return "'".$v."'";}
    public function row(string $sql):?array{return ['extension_id'=>1,'params'=>json_encode($this->params)];}
    public function update(string $table,array $data,string $where):void{$this->updates++;$this->params=json_decode($data['params'],true);}
}
function guardCheck($value,$message){if(!$value)throw new RuntimeException($message);}
function guardRejects(callable $work,int $code,string $message):void{try{$work();}catch(RuntimeException $e){guardCheck($e->getCode()===$code,$message.' (code '.$e->getCode().'): '.$e->getMessage());return;}throw new RuntimeException($message);}
$db=new GuardDatabase;\Joomla\CMS\Factory::$database=$db;
$id=str_repeat('a',32);$vault=$root.'/vault';file_put_contents($vault.'/'.$id.'.csv',"title\nPrivate source\n");
$db->params=['storage_path'=>$vault,'storage_mode'=>'external','setup_completed'=>true,'encrypt_storage'=>false,'log_level'=>'maximum','retention_mode'=>'extended','retention_days'=>14,'default_keep_job'=>true,'default_keep_rollback'=>true,'default_remove_media'=>true,'other'=>'keep'];
$setup=new StorageSetup($db,7);
try{
    $unchanged=$setup->begin(['mode'=>'external','path'=>$vault,'encrypt'=>false,'retention_mode'=>'minimal','days'=>5,'keep_job'=>true,'keep_rollback'=>true,'remove_media'=>true]);
    guardCheck(!empty($unchanged['unchanged'])&&$unchanged['phase']==='complete','Same-folder save reports an in-place completion');
    guardCheck($db->params['retention_mode']==='minimal'&&$db->params['zero_retention']===false&&$db->params['retention_days']===5&&$db->params['log_level']==='maximum'&&$db->params['other']==='keep','In-place save applies retention and preserves hidden Extended preferences and unrelated parameters');
    guardCheck($db->params['default_keep_job']===true&&$db->params['default_keep_rollback']===true&&$db->params['default_remove_media']===true,'Hidden Extended preferences survive switching to Minimal');
    guardCheck(is_file($vault.'/'.$id.'.csv')&&!isset($db->params['storage_pending'])&&$db->updates===1,'In-place save performs one parameter update and moves no files');

    $before=$db->params;
    $rejected=false;try{$setup->begin(['mode'=>'external','path'=>JPATH_ROOT.'/inside','encrypt'=>false]);}catch(RuntimeException $error){$rejected=true;}guardCheck($rejected,'External folder inside the site must be rejected');
    guardCheck($db->params===$before,'Rejected site-internal folder leaves settings untouched');
    foreach([['retention_mode'=>'forever'],['days'=>0],['days'=>31],['days'=>'abc']] as $options){
        guardRejects(fn()=>$setup->begin(array_merge(['mode'=>'internal'],$options)),400,'Invalid retention option must be rejected');
        guardCheck($db->params===$before,'Rejected retention option leaves settings untouched');
    }

    $probe=$setup->begin(['mode'=>'internal','encrypt'=>true]);
    guardCheck($probe['phase']==='probe','Encrypted internal setup starts with a public-access probe');
    guardRejects(fn()=>$setup->confirm($probe['token'],200,true,false),0,'Encrypted setup requires explicit exposure acknowledgement when the server allows public access');
    guardCheck(isset($db->params['storage_pending'])&&$db->params['storage_pending']['phase']==='probe','Failed acknowledgement keeps the pending probe');
    $confirmed=$setup->confirm($probe['token'],200,true,true);
    guardCheck($confirmed['phase']==='copy','Explicit encrypted acknowledgement advances to copy');
    $stopped=$setup->stop($probe['token']);
    guardCheck($stopped['stopped']===true&&!isset($db->params['storage_pending'])&&$db->params['storage_path']===$vault&&is_file($vault.'/'.$id.'.csv'),'Stopping before cleanup restores working settings and preserves originals');

    $migration=$setup->begin(['mode'=>'external','path'=>$root.'/dest','encrypt'=>false]);
    guardCheck($migration['phase']==='copy','External migration begins with the copy phase');
    $phase=$setup->batch($migration['token']);
    guardCheck($phase['phase']==='copy'&&$phase['done']===1,'First batch copies the private file');
    $phase=$setup->batch($migration['token']);
    guardCheck($phase['phase']==='cleanup','Copy completion commits the switch and enters cleanup');
    guardRejects(fn()=>$setup->stop($migration['token']),409,'Stop during committed cleanup must be rejected');
    guardCheck(isset($db->params['storage_pending'])&&$db->params['storage_pending']['phase']==='cleanup','Rejected stop keeps the committed cleanup pending');
    $done=$setup->batch($migration['token']);
    guardCheck($done['phase']==='complete'&&$db->params['setup_completed']===true&&realpath($db->params['storage_path'])===realpath($root.'/dest'),'Cleanup resumes and completes the switch');
    guardCheck(!is_file($vault.'/'.$id.'.csv')&&is_file($root.'/dest/'.$id.'.csv'),'Cleanup removes the old copy only after commit');
    echo "PASS: storage guards: in-place hidden preferences, site-internal path rejection, invalid retention options, encrypted acknowledgement, ownership/cleanup stop guard\n";
}finally{
    EncryptedFiles::release();
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
    foreach($it as $entry){if($entry->isDir()&&!$entry->isLink())rmdir($entry->getPathname());else unlink($entry->getPathname());}
    rmdir($root);
}
}
