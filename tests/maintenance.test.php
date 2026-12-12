<?php
require __DIR__.'/cleanup.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{MaintenanceService,PrivateFiles,DebugLog};
class MaintenanceDatabase extends FixtureDatabase{
 public function row(string $sql):?array{return parent::row(str_replace(' FOR UPDATE','',$sql));}
 public function requireTransactionalTables():void{}
 public function transaction(callable $fn){$this->pdo->beginTransaction();try{$value=$fn();$this->pdo->commit();return $value;}catch(\Throwable $error){$this->pdo->rollBack();throw $error;}}

 public function __construct(){parent::__construct();$this->exec('CREATE TABLE extensions(extension_id INTEGER,params TEXT,element TEXT,type TEXT)');$this->insert('extensions',['extension_id'=>1,'params'=>'{"log_level":"normal"}','element'=>'com_listingbridge','type'=>'component']);}
}
$db=new MaintenanceDatabase;$m=new MaintenanceService($db,7);$paths=[];
try{
 $make=function($status,$settings=[])use($db,&$paths){$id=bin2hex(random_bytes(16));job($db,$id,$status);$db->update('listingbridge_jobs',['settings'=>json_encode($settings)],'id='.$db->q($id));$p=PrivateFiles::path($id,'xlsx');file_put_contents($p,'fixture');$paths[]=$p;return $id;};
 $old=$make('archived');row($db,$old,1001,['undo'=>['sensitive'=>'old']]);
 $finished=$make('finished');$active=$make('importing');$failed=$make('finished_errors');$saved=$make('finished',['save_job'=>true]);$rollback=$make('finished',['keep_rollback'=>true]);
 $expired=$make('uploading');$db->update('listingbridge_jobs',['modified'=>'2000-01-01 00:00:00'],'id='.$db->q($expired));$fresh=$make('uploading');
 $ancestor=$make('archived');$middle=$make('archived');$child=$make('validated');
 $db->update('listingbridge_jobs',['meta'=>json_encode(['repeat_of'=>$ancestor])],'id='.$db->q($middle));$db->update('listingbridge_jobs',['meta'=>json_encode(['repeat_of'=>$middle])],'id='.$db->q($child));$db->update('listingbridge_jobs',['meta'=>'{"prep":{"sheet":1},"delimiter":";"}'],'id='.$db->q($ancestor));
 $foreign=$make('finished');$db->update('listingbridge_jobs',['user_id'=>8],'id='.$db->q($foreign));
 $orphan=PrivateFiles::path(bin2hex(random_bytes(16)),'csv');file_put_contents($orphan,'orphan');touch($orphan,time()-90000);$paths[]=$orphan;
 $unknown=PrivateFiles::directory().'/unrelated-audit-fixture.txt';file_put_contents($unknown,'keep');touch($unknown,time()-90000);$paths[]=$unknown;
 $res=$m->run();while($res['more'])$res=$m->run();
 foreach([$old,$finished,$expired] as $id){check(!$db->value('SELECT id FROM listingbridge_jobs WHERE id='.$db->q($id)),'Disposable job removed');check(!is_file(PrivateFiles::path($id,'xlsx')),'Disposable source removed');}
 foreach([$active,$failed,$saved,$rollback,$fresh,$ancestor,$middle,$child,$foreign] as $id)check(is_file(PrivateFiles::path($id,'xlsx')),'Live/saved/dependent/foreign source preserved');
 check(!is_file($orphan)&&is_file($unknown),'Only exact aged orphan names removed');check(!$db->value('SELECT id FROM listingbridge_rows WHERE job_id='.$db->q($old)),'Archived processing payload removed');
 $meta=json_decode($db->value('SELECT meta FROM listingbridge_jobs WHERE id='.$db->q($ancestor)),true);check($meta['prep']['sheet']===1&&$meta['delimiter']===';','Transfer sheet/delimiter survives source retention');
 $db->update('listingbridge_jobs',['status'=>'archived'],'id='.$db->q($child));$res=$m->run();while($res['more'])$res=$m->run();foreach([$ancestor,$middle,$child] as $id)check(!is_file(PrivateFiles::path($id,'xlsx')),'Finished dependency chain reclaimed');
 $batch=$make('archived');for($n=2000;$n<2125;$n++)row($db,$batch,$n);$res=$m->run();check($res['more']&&$db->value('SELECT COUNT(*) FROM listingbridge_rows WHERE job_id='.$db->q($batch))==25,'Bounded 100-row batch');while($res['more'])$res=$m->run();check(!$db->value('SELECT id FROM listingbridge_jobs WHERE id='.$db->q($batch)),'Bounded cleanup resumes');
 $log=PrivateFiles::directory().'/listingbridge-debug.jsonl';$paths[]=$log;file_put_contents($log,'progressive-fixture');$db->update('extensions',['params'=>'{"log_level":"progressive"}'],'extension_id=1');$m->run();check(file_get_contents($log)==='progressive-fixture','Progressive never auto-clears');
 $db->update('extensions',['params'=>'{"log_level":"off"}'],'extension_id=1');$m->run();check(!is_file($log),'Off housekeeping removes old logs');
 $db->exec('ALTER TABLE listingbridge_rows ADD message TEXT');$db->exec('CREATE TABLE listingbridge_profiles(id INTEGER,title TEXT,settings TEXT,headers TEXT,user_id INTEGER)');$explicit=$make('finished',['save_job'=>true]);row($db,$explicit,3000,['undo'=>['before'=>'fixture']]);
 $s=service($db);(new ReflectionClass($s))->getProperty('catalog')->setValue($s,new \ListingBridge\Component\Listingbridge\Administrator\Service\Catalog($db));$s->cleanJobs([$explicit]);check(!is_file(PrivateFiles::path($explicit,'xlsx'))&&!$db->value('SELECT id FROM listingbridge_rows WHERE job_id='.$db->q($explicit)),'Explicit history cleanup removes retained source and snapshot rows');
 $leased=$make('finished');$db->update('listingbridge_jobs',['meta'=>json_encode(['transfer_bundle'=>['active_until'=>time()+3600]])],'id='.$db->q($leased));$m->run();check(is_file(PrivateFiles::path($leased,'xlsx')),'Active transfer lease protects otherwise disposable job');
 $freshScheduled=$make('finished');$oldScheduled=$make('finished');$db->update('listingbridge_jobs',['modified'=>'2000-01-01 00:00:00'],'id='.$db->q($oldScheduled));$scheduled=new \ListingBridge\Component\Listingbridge\Administrator\Service\MaintenanceService($db,0);$result=$scheduled->run();while($result['more'])$result=$scheduled->run();check(is_file(PrivateFiles::path($freshScheduled,'xlsx'))&&!is_file(PrivateFiles::path($oldScheduled,'xlsx')),'Scheduled cleanup applies grace period to fresh successful jobs');
 $db->insert('listingbridge_profiles',['id'=>1,'title'=>'Keep profile']);
 $db->exec('ALTER TABLE listingbridge_keys ADD fingerprint TEXT');
 $db->insert('listingbridge_keys',['fingerprint'=>str_repeat('a',64),'id'=>1,'job_id'=>$active,'article_id'=>99,'status'=>'created']);
 $contentBefore=$db->rows('SELECT * FROM content');
 try{$m->run('all');throw new RuntimeException('Missing confirmation accepted');}catch(RuntimeException $e){check($e->getCode()===400,'Explicit confirmation required');}
 check((int)$db->value('SELECT COUNT(*) FROM listingbridge_jobs')>0,'Unconfirmed cleanup changes nothing');
 $res=$m->run('jobs',true);while($res['more'])$res=$m->run('jobs',true);
 check(!(int)$db->value('SELECT COUNT(*) FROM listingbridge_jobs')&&!(int)$db->value('SELECT COUNT(*) FROM listingbridge_rows'),'Jobs mode removes active, retained, failed and foreign jobs and snapshots');
 check((int)$db->value('SELECT COUNT(*) FROM listingbridge_keys')===1&&(int)$db->value('SELECT COUNT(*) FROM listingbridge_profiles')===1,'Jobs mode preserves matching keys and profiles');
 // Match the production keys schema: its primary key is fingerprint, never id.
 $db->exec('ALTER TABLE listingbridge_keys RENAME TO fixture_old_keys');
 $db->exec('CREATE TABLE listingbridge_keys(fingerprint TEXT PRIMARY KEY,job_id TEXT,article_id INTEGER,status TEXT)');
 for($i=0;$i<1711;$i++)$db->insert('listingbridge_keys',['fingerprint'=>hash('sha256',(string)$i),'job_id'=>$active,'article_id'=>99,'status'=>'created']);
 $state=PrivateFiles::directory().'/'.str_repeat('b',32).'.purge.json';$paths[]=$state;$paths[]=$state.'.bak';file_put_contents($state,'{"phase":"preview"}');file_put_contents($state.'.bak','{"phase":"preview"}');
 $retained=$make('finished',['save_job'=>true,'keep_rollback'=>true]);
 for($i=0;$i<205;$i++)row($db,$retained,80000+$i);
 $orphan=PrivateFiles::directory().'/'.bin2hex(random_bytes(16)).'.bundle';mkdir($orphan);
 for($i=0;$i<205;$i++)file_put_contents($orphan.'/'.$i.'.png','fixture');
 $log=PrivateFiles::directory().'/'.$retained.'.debug.jsonl';file_put_contents($log,'progressive');
 $db->exec("UPDATE extensions SET params='{\"log_level\":\"progressive\"}'");
 $res=$m->run('all',true);while($res['more'])$res=$m->run('all',true);
 check(!(int)$db->value('SELECT COUNT(*) FROM listingbridge_keys')&&!(int)$db->value('SELECT COUNT(*) FROM listingbridge_profiles'),'All mode removes matching keys and profiles');
 check(!is_dir($orphan)&&!is_file($log)&&!(int)$db->value('SELECT COUNT(*) FROM listingbridge_jobs')&&!(int)$db->value('SELECT COUNT(*) FROM listingbridge_rows'),'All mode alone clears retained jobs, rows, orphan bundles and logs');
 check(!is_file($state)&&!is_file($state.'.bak'),'Explicit full cleanup removes fresh completed recovery checkpoints');
 check($contentBefore===$db->rows('SELECT * FROM content'),'Imported content unchanged');
 echo "PASS: explicit cleanup scopes, confirmation, cross-owner job removal and preserved imported content\n";
 echo "PASS: startup cleanup removes archived/completed debris and expired uploads; preserves recovery, explicit retention, live repeat chains, foreign ownership and unknown files; bounded and resumable\n";
}finally{foreach($paths as $p)if(is_file($p))unlink($p);}
