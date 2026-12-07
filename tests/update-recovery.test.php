<?php
// SQLite and gateway fixtures exercise patch protection and real retry/batch orchestration.
require __DIR__.'/cleanup.test.php';
use Ratework\Component\Rateworkimport\Administrator\Service\{Database,ArticleGateway,ImportService,Catalog,JobJournal};
class RecoveryDatabase extends FixtureDatabase {
    public function __construct(){
        parent::__construct();
        foreach(['catid INTEGER DEFAULT 2',"note TEXT DEFAULT ''",'checked_out INTEGER DEFAULT 0','state INTEGER DEFAULT 1','hits INTEGER DEFAULT 0',"modified TEXT DEFAULT ''",'version INTEGER DEFAULT 1',"title TEXT DEFAULT 'Original'"] as $column)$this->exec('ALTER TABLE content ADD '.$column);
        foreach(['row_number INTEGER DEFAULT 1',"fingerprint TEXT DEFAULT ''","source_fingerprint TEXT DEFAULT ''","raw_data TEXT DEFAULT '[]'","message TEXT DEFAULT ''"] as $column)$this->exec('ALTER TABLE rateworkimport_rows ADD '.$column);
        foreach(['validation_cursor INTEGER DEFAULT 0','import_cursor INTEGER DEFAULT 0'] as $column)$this->exec('ALTER TABLE rateworkimport_jobs ADD '.$column);
        $this->exec('ALTER TABLE rateworkimport_keys ADD row_id INTEGER DEFAULT 0');
        $this->exec('CREATE TABLE categories(id INTEGER PRIMARY KEY,extension TEXT,asset_id INTEGER)');
        $this->exec('CREATE TABLE assets(id INTEGER PRIMARY KEY,name TEXT,parent_id INTEGER,lft INTEGER,rgt INTEGER)');
        $this->insert('categories',['id'=>2,'extension'=>'com_content','asset_id'=>3]);
        $this->insert('assets',['id'=>1,'name'=>'root.1','parent_id'=>0,'lft'=>0,'rgt'=>100]);
        $this->insert('assets',['id'=>3,'name'=>'com_content.category.2','parent_id'=>1,'lft'=>1,'rgt'=>90]);
        $this->exec('CREATE TABLE jreviews_content(contentid INTEGER PRIMARY KEY,jr_name TEXT,views INTEGER DEFAULT 0)');
        $this->pdo->sqliteCreateFunction('JSON_LENGTH',fn($v)=>$v===null?0:count(json_decode($v,true)?:[]));
    }
    public function row(string $sql):?array{return parent::row(str_replace(' FOR UPDATE','',$sql));}
    public function transaction(callable $fn){$this->pdo->beginTransaction();try{$r=$fn();$this->pdo->commit();return $r;}catch(Throwable $e){$this->pdo->rollBack();throw $e;}}
    public function validate(string $table,array $data):void{}
    public function requireTransactionalTables():void{}
}
$db=new RecoveryDatabase;$db->insert('content',['id'=>42,'images'=>'{}','introtext'=>'original','fulltext'=>'']);$db->insert('jreviews_content',['contentid'=>42,'jr_name'=>'Before']);
$before=['article'=>$db->row('SELECT * FROM content WHERE id=42'),'custom'=>$db->row('SELECT * FROM jreviews_content WHERE contentid=42')];
$patch=['action'=>'update','article'=>['id'=>42],'article_changes'=>[],'custom_explicit'=>['jr_name'=>'After'],'before'=>$before,'new_options'=>[]];
$db->update('content',['hits'=>9,'modified'=>'2026-12-04 12:00:00','version'=>2,'introtext'=>'Unrelated edit'],'id=42');$db->update('jreviews_content',['views'=>8],'contentid=42');
$gateway=new ArticleGateway($db);check($gateway->updateExisting($patch,false)===42,'Unrelated article and JReviews counters do not block a mapped patch');
check($db->value('SELECT jr_name FROM jreviews_content WHERE contentid=42')==='After','Mapped custom field updated');check($db->value('SELECT introtext FROM content WHERE id=42')==='Unrelated edit','Unmapped content preserved');
check($gateway->updateExisting($patch,true)===42,'Already applied mapped value is idempotent');
$db->update('jreviews_content',['jr_name'=>'Manual edit'],'contentid=42');try{$gateway->updateExisting($patch,false);throw new LogicException('Expected mapped conflict');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'jr_name'),'Mapped custom conflict names the exact field');}
$articlePatch=$patch;$articlePatch['custom_explicit']=[];$articlePatch['article_changes']=['title'=>'Imported'];$db->update('content',['title'=>'Manual title'],'id=42');try{$gateway->updateExisting($articlePatch,false);throw new LogicException('Expected article conflict');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'title'),'Mapped article conflict remains protected');}
$db->update('content',['state'=>-2],'id=42');try{$gateway->updateExisting($patch,false);throw new LogicException('Expected trash guard');}catch(RuntimeException $e){check(str_contains($e->getMessage(),'корзине'),'Trashed article remains protected');}$db->update('content',['state'=>1],'id=42');
class RecoveryCatalog extends Catalog {public function check():void{}}
class RecoveryGateway extends ArticleGateway {public int $writes=0;public function updateExisting(array $plan,bool $resume):int{$this->writes++;return (int)$plan['article']['id'];}}
class RecoveryJournal extends JobJournal {public function capture(int $id):array{return ['article'=>['id'=>$id],'custom'=>[],'media'=>[]];}}
class RecoveryImport extends ImportService {
    public RecoveryGateway $gateway;public RecoveryJournal $history;
    protected function articleGateway():ArticleGateway{return $this->gateway;}
    protected function journal():JobJournal{return $this->history;}
    public function status(string $id,int $page=0,string $filter='all'):array{
        $db=(new ReflectionClass(ImportService::class))->getProperty('db')->getValue($this);$job=$db->row('SELECT * FROM rateworkimport_jobs WHERE id='.$db->q($id));$counts=[];foreach($db->rows('SELECT status,COUNT(*) AS qty FROM rateworkimport_rows WHERE job_id='.$db->q($id).' GROUP BY status') as $row)$counts[$row['status']]=(int)$row['qty'];
        $job['settings']=json_decode($job['settings'],true);$job['counts']=$counts;$job['runnable']=['create'=>0,'update'=>($counts['valid_update']??0)+($counts['incomplete']??0)+($counts['creating']??0),'all'=>0];$job['runnable']['all']=$job['runnable']['update'];return ['job'=>$job];
    }
}
$db=new RecoveryDatabase;$id=bin2hex(random_bytes(16));job($db,$id,'importing',['import_started'=>true,'run_scope'=>'update','run_total'=>3]);$db->update('rateworkimport_jobs',['settings'=>'{"defaults":{}}','import_cursor'=>2],'id='.$db->q($id));
$stored=['action'=>'update','article'=>['id'=>42],'article_changes'=>[],'custom_explicit'=>[],'media'=>[],'update_started'=>true,'content_done'=>true,'undo'=>['before'=>['article'=>['id'=>42],'custom'=>[],'media'=>[]]]];
row($db,$id,1,$stored);$db->update('rateworkimport_rows',['status'=>'updated','message'=>'Completed successfully'],'id=1');
$partialStored=$stored;$partialStored['article']['id']=43;row($db,$id,2,$partialStored);$db->update('rateworkimport_rows',['status'=>'incomplete','article_id'=>43],'id=2');
$fresh=$stored;$fresh['article']['id']=44;unset($fresh['update_started'],$fresh['content_done'],$fresh['undo']);row($db,$id,3,$fresh);$db->update('rateworkimport_rows',['status'=>'valid_update','article_id'=>0],'id=3');
$s=(new ReflectionClass(RecoveryImport::class))->newInstanceWithoutConstructor();$reflection=new ReflectionClass(ImportService::class);foreach(['db'=>$db,'user'=>7,'catalog'=>new RecoveryCatalog($db)] as $key=>$value)$reflection->getProperty($key)->setValue($s,$value);$s->gateway=new RecoveryGateway($db);$s->history=new RecoveryJournal($db);
$filter=$reflection->getMethod('resultFilterSql')->invoke($s,'errors');check((int)$db->value('SELECT COUNT(*) FROM rateworkimport_rows WHERE job_id='.$db->q($id).$filter)===1,'Successful update message is excluded from error filter');
$r=$s->retry($id,1);check($r['job']['status']==='validating','Paused import enters revalidation');check($db->value('SELECT status FROM rateworkimport_rows WHERE id=2')==='incomplete','Retry preserves incomplete state');check(json_decode($db->value('SELECT payload FROM rateworkimport_rows WHERE id=2'),true)===$partialStored,'Retry preserves snapshot and content completion flag');
$r=$s->validateBatch($id,(int)$r['job']['revision']);check($r['job']['status']==='validated'&&$r['job']['runnable']['update']===2,'Revalidation leaves both partial and untouched rows runnable');
$r=$s->beginImport($id,(int)$r['job']['revision'],'update');$r=$s->importBatch($id,(int)$r['job']['revision']);check($r['job']['status']==='finished','Import can finish after pause and error recheck');check(($r['job']['counts']['updated']??0)===3,'All rows finish successfully');check($s->gateway->writes===1,'Completed content and successful rows are not written again');check($db->value('SELECT message FROM rateworkimport_rows WHERE id=1')==='Completed successfully','Successful message and row are not reset');
$legacy=bin2hex(random_bytes(16));job($db,$legacy,'validating',['import_started'=>true]);$db->update('rateworkimport_jobs',['settings'=>'{"defaults":{}}'],'id='.$db->q($legacy));$legacyPlan=$partialStored;$legacyPlan['article']['id']=46;row($db,$legacy,5,$legacyPlan);$db->update('rateworkimport_rows',['status'=>'staged','article_id'=>46],'id=5');$r=$s->validateBatch($legacy,1);check($r['job']['runnable']['update']===1&&$db->value('SELECT status FROM rateworkimport_rows WHERE id=5')==='incomplete','Legacy staged partial row recovers to runnable state');
$untouched=bin2hex(random_bytes(16));job($db,$untouched,'finished_errors');row($db,$untouched,6,[]);$db->update('rateworkimport_rows',['status'=>'error','article_id'=>0,'message'=>'Validation error'],'id=6');$s->retry($untouched,1);check($db->value('SELECT status FROM rateworkimport_rows WHERE id=6')==='staged','Untouched errors are still replanned');
class ParentErrorGateway extends RecoveryGateway {public int $attempts=0;public function heldArticle(array $plan,int $knownId):int{$this->attempts++;throw new RuntimeException('Invalid parent ID.');}}
$structural=bin2hex(random_bytes(16));job($db,$structural,'importing',['run_scope'=>'create']);$db->update('rateworkimport_jobs',['settings'=>'{"defaults":{}}'],'id='.$db->q($structural));
$createPlan=['action'=>'create','article'=>['id'=>0,'catid'=>2,'title'=>'New parent fixture'],'custom_explicit'=>[],'keys'=>[],'fingerprint'=>'fixture-create','source_fingerprint'=>'','marker'=>'owned-parent','related_done'=>true,'undo'=>['unavailable'=>true]];
foreach([10,11] as $number){row($db,$structural,$number,$createPlan);$db->update('rateworkimport_rows',['status'=>'valid'],'id='.$number);}
$s->gateway=new ParentErrorGateway($db);try{$s->importBatch($structural,1);throw new LogicException('Expected parent failure');}catch(RuntimeException $error){check($error->getCode()===409&&str_contains($error->getMessage(),'Invalid parent ID'),'Structural native save error stops batch');}
check($s->gateway->attempts===1&&$db->value('SELECT status FROM rateworkimport_rows WHERE id=11')==='valid','Parent failure does not cascade to subsequent rows');
$db->update('categories',['asset_id'=>999],'id=2');$db->update('rateworkimport_jobs',['import_cursor'=>0],'id='.$db->q($structural));try{$s->importBatch($structural,2);throw new LogicException('Expected ACL failure');}catch(RuntimeException $error){check($error->getCode()===409&&str_contains($error->getMessage(),'asset_id=999'),'Category ACL preflight stops before a new row is created');}check($s->gateway->attempts===1,'No native save after failed category preflight');$db->update('categories',['asset_id'=>3],'id=2');
echo "PASS: mapped-field conflict protection, unrelated changes, idempotence, pause/recheck/resume and no repeated completed writes\n";
