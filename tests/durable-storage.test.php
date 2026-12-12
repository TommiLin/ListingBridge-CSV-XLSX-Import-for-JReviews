<?php
require __DIR__.'/cleanup.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{StorageLocation,Database};
$root=sys_get_temp_dir().'/listingbridge-migration-test-'.bin2hex(random_bytes(8));$legacy=$root.'/legacy';$target=$root.'/durable';$id=bin2hex(random_bytes(16));$paths=[];
mkdir($root);mkdir($legacy);mkdir($target);mkdir($legacy.'/'.$id.'.media');
try{
 file_put_contents($legacy.'/'.$id.'.csv','source');file_put_contents($legacy.'/'.$id.'.media/photo.png','image');file_put_contents($legacy.'/unrelated','keep');
 StorageLocation::migrate($target,$legacy);check(file_get_contents($target.'/'.$id.'.csv')==='source'&&file_get_contents($target.'/'.$id.'.media/photo.png')==='image','Source and uploaded originals migrated');check(!is_file($legacy.'/'.$id.'.csv')&&is_file($legacy.'/unrelated'),'Only verified known copies removed');
 file_put_contents($legacy.'/'.$id.'.csv','conflict');try{StorageLocation::migrate($target,$legacy);throw new LogicException('Conflicting copy replaced');}catch(RuntimeException $expected){}check(file_get_contents($legacy.'/'.$id.'.csv')==='conflict'&&file_get_contents($target.'/'.$id.'.csv')==='source','Migration conflicts preserve both copies');
 try{StorageLocation::ensure(JPATH_ROOT.'/private');throw new LogicException('Public-root storage allowed');}catch(RuntimeException $expected){}
 $internal=JPATH_ROOT.'/tmp/listingbridge-private-'.bin2hex(random_bytes(12));$tmpExisted=is_dir(JPATH_ROOT.'/tmp');StorageLocation::ensure($internal);
 try{
  foreach(['.htaccess','web.config','index.php','index.html'] as $guard)check(is_file($internal.'/'.$guard),'Web protection file '.$guard);
  check(str_contains(file_get_contents($internal.'/.htaccess'),'Require all denied'),'Apache access denied');
  foreach([403,404] as $status)StorageLocation::verifyWebAccess($internal,static fn($relative)=>$status);
  foreach([200,301,500] as $status){try{StorageLocation::verifyWebAccess($internal,static fn($relative)=>$status);throw new LogicException('Readable/unknown storage accepted');}catch(RuntimeException $expected){}}
  try{StorageLocation::verifyWebAccess($internal,static function(){throw new RuntimeException('Connection failed');});throw new LogicException('Unverified storage accepted');}catch(RuntimeException $expected){}
  check(count(glob($internal.'/access-check-*'))===0,'Probe removed after success and failure');
  check(str_starts_with(StorageLocation::preferred(JPATH_ROOT),str_replace('\\','/',JPATH_ROOT).'/administrator/components/com_listingbridge/_storage/'),'Default inside protected component vault');
 }finally{foreach(['.htaccess','web.config','index.php','index.html'] as $guard)unlink($internal.'/'.$guard);rmdir($internal);if(!$tmpExisted)rmdir(JPATH_ROOT.'/tmp');}
 $lock=(new ReflectionClass(Database::class))->newInstanceWithoutConstructor();$lock->driver=new class{public string $sql='';public bool $wait=false,$released=false;public function getPrefix(){return '';}public function quote($v){return "'".$v."'";}public function setQuery($sql){$this->sql=$sql;return $this;}public function loadResult(){if(str_contains($this->sql,'GET_LOCK'))$this->wait=str_contains($this->sql,',5)');if(str_contains($this->sql,'RELEASE_LOCK'))$this->released=true;return 1;}};
 check($lock->withLock(fn()=>42)===42&&$lock->driver->wait&&$lock->driver->released,'Shared lock waits five seconds and releases');
 echo "PASS: durable storage migration, verified copies, conflict preservation, dedicated in-site storage, HTTP access gates, protection files and bounded shared-lock waiting\n";
}finally{
 foreach([$legacy.'/'.$id.'.csv',$legacy.'/unrelated',$target.'/'.$id.'.csv',$target.'/'.$id.'.media/photo.png',$legacy.'-migration.lock'] as $file)if(is_file($file))unlink($file);
 foreach([$legacy.'/'.$id.'.media',$target.'/'.$id.'.media',$legacy,$target,$root] as $dir)if(is_dir($dir))rmdir($dir);
}
