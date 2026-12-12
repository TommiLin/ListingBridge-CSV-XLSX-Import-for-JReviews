<?php
// Destructive protocol tests use only isolated SQLite and exact temporary fixtures.
require __DIR__.'/cleanup.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{PurgeService,PurgeGateway,PrivateFiles,Database};
class PurgeDatabase extends FixtureDatabase {
    public function __construct(){
        parent::__construct();$this->exec('ALTER TABLE content ADD catid INTEGER DEFAULT 0');$this->exec("ALTER TABLE content ADD note TEXT DEFAULT ''");
        $this->exec('CREATE TABLE jreviews_content(contentid INTEGER PRIMARY KEY)');$this->exec('CREATE TABLE jreviews_categories(id INTEGER,`option` TEXT)');
        $this->exec('CREATE TABLE jreviews_comments(id INTEGER PRIMARY KEY,pid INTEGER,mode TEXT)');$this->exec('CREATE TABLE jreviews_media(id INTEGER PRIMARY KEY,listing_id INTEGER,extension TEXT)');
        foreach(['users','categories','jreviews_fields','listingbridge_profiles'] as $table){$this->exec('CREATE TABLE '.$table.'(id INTEGER PRIMARY KEY)');$this->insert($table,['id'=>1]);}
    }
}
class FixturePurgeGateway extends PurgeGateway {
    public array $removed=[];public int $fail=0;
    public function __construct(private PurgeDatabase $fixture){parent::__construct($fixture);}
    public function check():void{}
    public function remove(int $id):void{if($id===$this->fail)throw new RuntimeException('Fixture deletion failed');$this->removed[]=$id;foreach(['content'=>'id','jreviews_content'=>'contentid','jreviews_comments'=>'pid','jreviews_media'=>'listing_id'] as $table=>$key)$this->fixture->exec('DELETE FROM '.$table.' WHERE '.$key.'='.$id);}
}
$db=new PurgeDatabase;$actor=random_int(1000000,2000000);$gateway=new FixturePurgeGateway($db);$purge=new PurgeService($db,$actor,$gateway);$planPath=PrivateFiles::path(substr(hash('sha256','purge-'.$actor),0,32),'purge.json');$active=PrivateFiles::directory().'/listingbridge-purge-active.json';
if(file_exists($active))throw new RuntimeException('An unrelated test cleanup is active; refusing to touch it.');
$source=null;
try{
    $db->insert('jreviews_categories',['id'=>9,'option'=>'com_content']);
    foreach([1=>[42,''],2=>[9,''],3=>[42,'ordinary article'],4=>[42,'listingbridge-import:fixture']] as $id=>$scope)$db->insert('content',['id'=>$id,'catid'=>$scope[0],'note'=>$scope[1]]);
    foreach([1,5] as $id)$db->insert('jreviews_content',['contentid'=>$id]);
    foreach([1,2] as $id)$db->insert('jreviews_comments',['id'=>$id,'pid'=>$id,'mode'=>'com_content']);
    foreach([1,2,5,8] as $id)$db->insert('jreviews_media',['id'=>$id,'listing_id'=>$id,'extension'=>'com_content']);
    $job=bin2hex(random_bytes(16));job($db,$job);$source=PrivateFiles::path($job,'xlsx');file_put_contents($source,'fixture');
    $state=$purge->preview();check($state['counts']===['listings'=>5,'reviews'=>2,'media'=>4,'jobs'=>1],'Preview includes listings, orphan JReviews data and incomplete cards, excluding ordinary content');check(!$gateway->removed,'Preview performs no deletion');
    rejects(fn()=>$purge->batch($state['token']),409);rejects(fn()=>$purge->begin($state['token'],'wrong',true),400);rejects(fn()=>$purge->begin($state['token'],PurgeService::PHRASE,false),400);
    $saved=json_decode(file_get_contents($planPath),true);$old=$saved;$saved['created']=time()-601;file_put_contents($planPath,json_encode($saved));rejects(fn()=>$purge->begin($state['token'],PurgeService::PHRASE,true),409);file_put_contents($planPath,json_encode($old));
    $db->insert('jreviews_comments',['id'=>3,'pid'=>1,'mode'=>'com_content']);rejects(fn()=>$purge->begin($state['token'],PurgeService::PHRASE,true),409);$db->exec('DELETE FROM jreviews_comments WHERE id=3');
    $other=new PurgeService($db,$actor+1,$gateway);rejects(fn()=>$other->begin($state['token'],PurgeService::PHRASE,true),404);
    $nativeLock=(new ReflectionClass(Database::class))->newInstanceWithoutConstructor();$nativeLock->driver=new class{public string $sql='';public bool $released=false;public function getPrefix(){return '';}public function quote($v){return "'".str_replace("'","''",$v)."'";}public function setQuery($sql){$this->sql=$sql;return $this;}public function loadResult(){if(str_contains($this->sql,'RELEASE_LOCK'))$this->released=true;return 1;}};
    $purge->begin($state['token'],PurgeService::PHRASE,true);rejects(fn()=>PurgeService::assertIdle(),409);rejects(fn()=>$nativeLock->withLock(fn()=>throw new LogicException('Must not execute import write')),409);check($nativeLock->driver->released,'Native DB lock releases after purge barrier refusal');check($db->value('SELECT status FROM listingbridge_jobs')==='archived','Confirmed cleanup invalidates import jobs before deletion');
    $gateway->fail=2;$partial=$purge->batch($state['token']);check($partial['done']===1&&isset($partial['error'])&&$partial['phase']==='running','Failure reports partial completion and retains a resumable barrier');check($db->value('SELECT COUNT(*) FROM content WHERE id=3')==1,'Ordinary article survives partial cleanup');
    $gateway->fail=0;$done=$purge->batch($state['token']);check($done['phase']==='complete'&&$done['done']===5,'Retry completes exact reviewed snapshot');check($gateway->removed===[1,2,4,5,8],'Completed listing is not repeated');PurgeService::assertIdle();
    check(!$db->value('SELECT COUNT(*) FROM listingbridge_jobs')&&!is_file($source),'Import records and exact source files are removed');
    foreach(['users','categories','jreviews_fields','listingbridge_profiles'] as $table)check($db->value('SELECT COUNT(*) FROM '.$table)==1,'Preserved '.$table);
    check($db->value('SELECT COUNT(*) FROM content')==1,'Only ordinary non-JReviews article remains');check($purge->batch($state['token'])['phase']==='complete','Completion is idempotent');
    $db->insert('content',['id'=>7,'catid'=>9]);$state=$purge->preview();$purge->begin($state['token'],PurgeService::PHRASE,true);$stopped=$other->stop($state['token']);check($stopped['phase']==='stopped','Another Super User can release an abandoned cleanup');PurgeService::assertIdle();rejects(fn()=>$purge->batch($state['token']),409);check($db->value('SELECT id FROM content WHERE id=7')==7,'Stop performs no further deletion');
    $state=$purge->preview();$purge->begin($state['token'],PurgeService::PHRASE,true);
    file_put_contents($planPath,'{"actor":');$recovered=$purge->status();check(in_array($recovered['phase'],['running','recovery'],true),'Damaged primary reads last valid checkpoint');$purge->stop($state['token']);PurgeService::assertIdle();
    file_put_contents($active,'{"actor":');if(is_file($active.'.bak'))unlink($active.'.bak');$recovery=$purge->status();check($recovery['phase']==='recovery','Settings remain readable with damaged barrier');rejects(fn()=>PurgeService::assertIdle(),409);$purge->stop('recovery');PurgeService::assertIdle();check(!is_file($active),'Explicit recovery stop releases damaged barrier');
    echo "PASS: purge preview, confirmation, expiry, scope changes, ownership, batching, failure recovery, import barrier, stop and preserved user/category/field/profile data\n";
}finally{
    if(is_file($planPath))unlink($planPath);if(is_file($active)){ $owned=json_decode(file_get_contents($active),true);if((int)($owned['actor']??0)===$actor)unlink($active);}
    if($source&&is_file($source))unlink($source);foreach([$planPath.'.bak',$active.'.bak'] as $backup)if(is_file($backup))unlink($backup);
}
