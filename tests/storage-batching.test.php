<?php
// Batched storage migration, retention-only saves, segment rollback and compatibility with pre-1.0.9 checkpoints.
namespace Joomla\CMS {class Factory{public static int $flushes=0;public static $database;public static function getApplication(){return new class{public function get($key){return 'storage-batching-secret-fixture';}};}public static function getCache($group){return new class{public function clean(){\Joomla\CMS\Factory::$flushes++;}};}}}
namespace Joomla\CMS\Component {class ComponentHelper{public static function getParams($name){return new class{public function get($key,$default=null){$params=\Joomla\CMS\Factory::$database->params;return $params[$key]??$default;}};}}}
namespace Joomla\CMS\Uri {class Uri{public static function root(){return 'https://fixture.invalid/site/';}}}
namespace {
$root=sys_get_temp_dir().'/listingbridge-batching-'.bin2hex(random_bytes(8));mkdir($root);mkdir($root.'/site');define('JPATH_ROOT',$root.'/site');
spl_autoload_register(function($class){$prefix='ListingBridge\\Component\\Listingbridge\\Administrator\\Service\\';if(str_starts_with($class,$prefix))require __DIR__.'/../component/admin/src/Service/'.substr($class,strlen($prefix)).'.php';});
use ListingBridge\Component\Listingbridge\Administrator\Service\{Database,StorageSetup};
class BatchDatabase extends Database{public array $params=[];public int $updates=0;public bool $failNext=false;public function __construct(){$this->driver=new class{public function getPrefix(){return '';}public function quote($value){return "'".$value."'";}public function setQuery($query){return $this;}public function loadResult(){return 1;}};}public function table(string $name):string{return $name;}public function q($v):string{return "'".$v."'";}public function row(string $sql):?array{return ['extension_id'=>1,'params'=>json_encode($this->params)];}public function update(string $table,array $data,string $where):void{if($this->failNext){$this->failNext=false;throw new RuntimeException('Injected parameter write failure');}if(strlen($data['params'])>65535)throw new RuntimeException('Data too long for params');$this->updates++;$this->params=json_decode($data['params'],true);}}
function batchCheck($value,$message){if(!$value)throw new RuntimeException('FAILED: '.$message);}
function makeVault(int $files):string{$vault=JPATH_ROOT.'/administrator/components/com_listingbridge/_storage/vault-'.bin2hex(random_bytes(16));mkdir($vault,0700,true);for($i=0;$i<$files;$i++){$dir=$vault.'/'.md5('c'.intdiv($i,5)).'.media';@mkdir($dir);file_put_contents($dir.'/'.md5('i'.$i).'.jpg','image'.$i);}return realpath($vault);}
function vaultCount():int{return count(glob(JPATH_ROOT.'/administrator/components/com_listingbridge/_storage/vault-*'));}
function runToEnd(StorageSetup $setup,string $token):int{$requests=0;do{$state=$setup->batch($token);$requests++;}while($state['phase']!=='complete'&&$requests<50);return $requests;}
const FILES=600;
try{
 $source=makeVault(FILES);$db=new BatchDatabase;\Joomla\CMS\Factory::$database=$db;$db->params=['storage_path'=>$source,'storage_mode'=>'internal','encrypt_storage'=>false,'setup_completed'=>true,'retention_days'=>1,'log_level'=>'maximum'];$setup=new StorageSetup($db,7);

 // 1. Changing only retention options moves nothing and keeps the working vault.
 $saved=$setup->begin(['mode'=>'internal','encrypt'=>false,'retention_mode'=>'immediate','days'=>5]);
 batchCheck($saved['phase']==='complete'&&!empty($saved['unchanged']),'Unchanged location finishes at once');
 batchCheck($db->params['zero_retention']===true&&$db->params['retention_days']===5&&$db->params['log_level']==='normal','Retention options saved and zero retention limits logging');
 $minimal=$setup->begin(['mode'=>'internal','encrypt'=>false,'retention_mode'=>'minimal','days'=>7]);
 batchCheck($minimal['phase']==='complete'&&$db->params['retention_mode']==='minimal'&&!$db->params['zero_retention'],'Minimal retention is saved without immediate cleanup');
 batchCheck(count(glob($source.'/*.media/*'))===FILES,'No file was touched');

 // 2. A real migration uses few requests, writes progress once per batch and flushes the cache only on phase changes.
 $external=$root.'/external';$state=$setup->begin(['mode'=>'external','path'=>$external,'encrypt'=>false,'days'=>3]);
 batchCheck($state['phase']==='copy'&&$state['total']===FILES,'Migration lists every file');
 $db->updates=0;\Joomla\CMS\Factory::$flushes=0;$requests=runToEnd($setup,$state['token']);
 batchCheck($requests<=6,'600 files need only a few requests ('.$requests.')');
 batchCheck($db->updates<=6&&\Joomla\CMS\Factory::$flushes<=3,'Parameters are written per batch and the cache flushed per phase');
 batchCheck(count(glob($external.'/*.media/*'))===FILES&&count(glob($source.'/*.media/*'))===0,'All files moved and old copies removed');
 batchCheck(count(glob($external.'/storage-*'))===0&&!isset($db->params['storage_pending'])&&$db->params['storage_path']===realpath($external),'Bookkeeping files removed and the new folder is active');

 // 3. Cleanup is batched and shows progress.
 StorageSetup::$cleanupBatchSize=100;$back=makeVault(250);$db->params['storage_path']=$back;$db->params['setup_completed']=true;$db->params['storage_mode']='internal';
 $state=$setup->begin(['mode'=>'external','path'=>$root.'/external-b','encrypt'=>false]);$seen=[];do{$state=$setup->batch($state['token']);if($state['phase']==='cleanup')$seen[]=$state['done'];}while($state['phase']!=='complete');
 batchCheck(count($seen)>=2&&max($seen)>0,'Cleanup reports progress across several requests');StorageSetup::$cleanupBatchSize=1000;

 // 4. Stop rolls back everything created so far, using the per-batch segments.
 $stopRoot=$root.'/external-c';$state=$setup->begin(['mode'=>'external','path'=>$stopRoot,'encrypt'=>false]);StorageSetup::$copyBatchSize=100;$setup->batch($state['token']);$progress=$setup->batch($state['token']);
 batchCheck($progress['done']===200&&count(glob($stopRoot.'/storage-*'))>=3,'Index plus one segment per batch exist');
 $setup->stop($state['token']);
 batchCheck(!is_dir($stopRoot)&&!isset($db->params['storage_pending'])&&$db->params['setup_completed']===true,'Stop removes created files and restores the previous state');

 // 5. A checkpoint written by 1.0.8 (created list stored inside the index) can still be stopped.
 StorageSetup::$copyBatchSize=1;$legacyRoot=$root.'/external-d';$state=$setup->begin(['mode'=>'external','path'=>$legacyRoot,'encrypt'=>false]);for($i=0;$i<3;$i++)$setup->batch($state['token']);
 $pending=$db->params['storage_pending'];$created=[];foreach($pending['segments'] as $name){$segment=json_decode(file_get_contents($state['path'].'/'.$name),true);$created=array_merge($created,$segment['created']);unlink($state['path'].'/'.$name);}
 $indexFile=$state['path'].'/'.$pending['index_file'];$index=json_decode(file_get_contents($indexFile),true);$index['created']=$created;file_put_contents($indexFile,json_encode($index));$db->params['storage_pending']['segments']=[];
 batchCheck(count($created)===3,'Legacy fixture holds three created files');
 $setup->stop($state['token']);batchCheck(!is_dir($legacyRoot)&&!isset($db->params['storage_pending']),'Legacy checkpoint is rolled back on stop');
 StorageSetup::$copyBatchSize=250;

 // 5b. A batch whose progress could not be saved is repeated without losing its created files from the rollback journal.
 StorageSetup::$copyBatchSize=100;$retryRoot=$root.'/external-e';$state=$setup->begin(['mode'=>'external','path'=>$retryRoot,'encrypt'=>false]);
 $db->failNext=true;try{$setup->batch($state['token']);throw new LogicException('Expected parameter write failure');}catch(RuntimeException $expected){}
 batchCheck(($db->params['storage_pending']['cursor']??-1)===0,'Failed commit leaves the previous progress');
 $setup->batch($state['token']);$setup->stop($state['token']);batchCheck(!is_dir($retryRoot),'Stop removes files copied by the batch that failed to commit');StorageSetup::$copyBatchSize=250;

 // 6. Encrypted storage: migration and retention-only save.
 if(function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push')){
  $encrypted=$root.'/encrypted';$state=$setup->begin(['mode'=>'external','path'=>$encrypted,'encrypt'=>true,'days'=>1]);runToEnd($setup,$state['token']);
  $first=glob($encrypted.'/*.media/*')[0]??'';batchCheck($db->params['encrypt_storage']===true&&str_starts_with((string)file_get_contents($first),'LBCRYPT1'),'Migrated files are encrypted at rest');
  $again=$setup->begin(['mode'=>'external','path'=>$encrypted,'encrypt'=>true,'days'=>9]);batchCheck($again['phase']==='complete'&&$db->params['retention_days']===9&&!isset($db->params['storage_pending']),'Retention-only save also works with encryption');
 }
 echo "PASS: retention-only save without migration, reused vault, batched copy and cleanup with progress, per-batch checkpoints, safe stop and pre-1.0.9 checkpoint compatibility\n";
}finally{StorageSetup::$copyBatchSize=250;StorageSetup::$cleanupBatchSize=1000;$it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);foreach($it as $entry){if($entry->isDir()&&!$entry->isLink())rmdir($entry->getPathname());else unlink($entry->getPathname());}rmdir($root);}
}
