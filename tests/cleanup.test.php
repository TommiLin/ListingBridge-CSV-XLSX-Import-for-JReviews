<?php
// Isolated SQLite fixtures exercise the real cleanup and upload-ticket services.
require __DIR__.'/../tests-component/cli-bootstrap.php';
spl_autoload_register(function($class){$prefix='Ratework\\Component\\Rateworkimport\\Administrator\\Service\\';if(str_starts_with($class,$prefix))require __DIR__.'/../component/admin/src/Service/'.substr($class,strlen($prefix)).'.php';});
use Ratework\Component\Rateworkimport\Administrator\Service\{Database,CleanupService,PrivateFiles,ImportService,JReviewsMediaAdapter};
class FixtureDatabase extends Database {
    public PDO $pdo;
    public function __construct(){
        $this->pdo=new PDO('sqlite::memory:');$this->pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $this->pdo->sqliteCreateFunction('JSON_UNQUOTE',fn($x)=>$x);
        $this->pdo->sqliteCreateFunction('LOCATE',fn($a,$b)=>($p=strpos($b??'',$a))===false?0:$p+1);
        $this->pdo->sqliteCreateFunction('CONCAT_WS',fn($sep,...$args)=>implode($sep,array_filter($args,fn($v)=>$v!==null)));
        $this->exec('CREATE TABLE rateworkimport_jobs(id TEXT PRIMARY KEY,user_id INTEGER,filename TEXT,format TEXT,status TEXT,headers TEXT,settings TEXT,meta TEXT,created TEXT,modified TEXT,total INTEGER DEFAULT 0,revision INTEGER DEFAULT 1)');
        $this->exec('CREATE TABLE rateworkimport_rows(id INTEGER PRIMARY KEY,job_id TEXT,article_id INTEGER DEFAULT 0,status TEXT,payload TEXT)');
        $this->exec('CREATE TABLE rateworkimport_keys(id INTEGER PRIMARY KEY,job_id TEXT,article_id INTEGER,status TEXT)');
        $this->exec('CREATE TABLE content(id INTEGER PRIMARY KEY,images TEXT,introtext TEXT,fulltext TEXT)');
    }
    public function table(string $name):string{return '"'.$name.'"';}
    public function q($v):string{return $v===null?'NULL':$this->pdo->quote((string)$v);}
    public function exec(string $sql):void{$this->pdo->exec(str_replace('UTC_TIMESTAMP()-INTERVAL 1 DAY',"datetime('now','-1 day')",$sql));}
    public function rows(string $sql):array{return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);}
    public function row(string $sql):?array{return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC)?:null;}
    public function value(string $sql){return $this->pdo->query($sql)->fetchColumn();}
    public function insert(string $table,array $data):int{$this->exec('INSERT INTO '.$this->table($table).' ('.implode(',',array_keys($data)).') VALUES ('.implode(',',array_map([$this,'q'],$data)).')');return (int)$this->pdo->lastInsertId();}
    public function update(string $table,array $data,string $where):void{$set=[];foreach($data as $k=>$v)$set[]='"'.$k.'"='.$this->q($v);$this->exec('UPDATE '.$this->table($table).' SET '.implode(',',$set).' WHERE '.$where);}
    public function withLock(callable $fn){return $fn();}
}
class FixtureMedia extends JReviewsMediaAdapter {
    public array $calls=[];public bool $fail=false;
    public function removeUnpublished(Database $db,array $expected):string{$this->calls[]=$expected['media_id'];if($this->fail)throw new RuntimeException('Fixture storage failure');return 'removed';}
}
$checks=0;
function check($ok,string $message):void{global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
function rejects(callable $fn,int $code):void{try{$fn();}catch(RuntimeException $e){check($e->getCode()===$code,'Expected rejection '.$code.': '.$e->getMessage());return;}throw new RuntimeException('Expected rejection');}
function job(FixtureDatabase $db,string $id,string $status='finished',array $meta=[]):void{$db->insert('rateworkimport_jobs',['id'=>$id,'user_id'=>7,'filename'=>'fixture.xlsx','format'=>'xlsx','status'=>$status,'headers'=>'[]','settings'=>'{}','meta'=>json_encode($meta),'created'=>gmdate('Y-m-d H:i:s'),'modified'=>gmdate('Y-m-d H:i:s')]);}
function row(FixtureDatabase $db,string $id,int $number,array $plan=[]):void{$db->insert('rateworkimport_rows',['id'=>$number,'job_id'=>$id,'article_id'=>42,'status'=>'created','payload'=>json_encode($plan)]);}
function service(FixtureDatabase $db):ImportService{$r=new ReflectionClass(ImportService::class);$s=$r->newInstanceWithoutConstructor();foreach(['db'=>$db,'user'=>7] as $k=>$v)$r->getProperty($k)->setValue($s,$v);return $s;}
$db=new FixtureDatabase;$media=new FixtureMedia;$cleanup=new CleanupService($db,7,null,$media);
$id=bin2hex(random_bytes(16));$other=bin2hex(random_bytes(16));$owned=[];
$site=str_replace('\\','/',sys_get_temp_dir()).'/listingbridge-cleanup-fixture-'.bin2hex(random_bytes(8));define('JPATH_SITE',$site);$directories=[];
try{
    job($db,$id);row($db,$id,1,['undo'=>['before'=>['title'=>'old']]]);
    foreach(['xlsx','sheet.xml','strings.xml','strings.bin','strings.idx'] as $ext){$p=PrivateFiles::path($id,$ext);file_put_contents($p,'fixture');$owned[]=$p;}
    $p=PrivateFiles::path($other,'csv');file_put_contents($p,'unrelated');$owned[]=$p;
    $db->insert('content',['id'=>42,'images'=>'{}','introtext'=>'Published article','fulltext'=>'']);
    $db->insert('rateworkimport_keys',['job_id'=>$id,'article_id'=>42,'status'=>'reserved']);$db->insert('rateworkimport_keys',['job_id'=>$id,'article_id'=>0,'status'=>'reserved']);
    $r=$cleanup->run($id);check($r['done']&&!$r['retained'],'Default cleanup finishes without retention');check($r['report']['files']===5,'All XLSX private derivatives removed');check(is_file($p),'Unrelated file preserved');check(!$db->value('SELECT COUNT(*) FROM rateworkimport_rows'),'Rows removed');check($db->value('SELECT COUNT(*) FROM content')==1,'Published content preserved');check($db->value('SELECT COUNT(*) FROM rateworkimport_keys')==1,'Only duplicate-prevention ledger retained');check($cleanup->run($id)===$r,'Cleanup is idempotent');
    $id2=bin2hex(random_bytes(16));job($db,$id2);row($db,$id2,2,['undo'=>['before'=>['title'=>'old']]]);$p2=PrivateFiles::path($id2,'xlsx');file_put_contents($p2,'fixture');$owned[]=$p2;
    $cleanup->run($id2,true,false);$plan=json_decode($db->value('SELECT payload FROM rateworkimport_rows WHERE id=2'),true);check(isset($plan['cleanup_summary'])&&!isset($plan['undo']),'History without rollback strips snapshots');check(is_file($p2),'Explicit retained job keeps source');
    $id3=bin2hex(random_bytes(16));job($db,$id3);$plan=['undo'=>['before'=>['media'=>[['media_id'=>9,'published'=>1]]],'after'=>['media'=>[['media_id'=>9,'published'=>0]]]]];row($db,$id3,3,$plan);
    $r=$cleanup->run($id3,false,true,true);check($r['retained']&&$r['report']['protected_media']===1,'Rollback implies retention and protects media');check(json_decode($db->value('SELECT payload FROM rateworkimport_rows WHERE id=3'),true)===$plan,'Rollback snapshots preserved');
    $id4=bin2hex(random_bytes(16));job($db,$id4);$plan['undo']['before']['media'][0]['media_id']=10;$plan['undo']['after']['media'][0]['media_id']=10;row($db,$id4,4,$plan);$media->fail=true;$r=$cleanup->run($id4,false,false,true);check(!$r['done']&&isset($r['errors']),'Storage errors are not reported as success');check($db->value('SELECT status FROM rateworkimport_jobs WHERE id='.$db->q($id4))==='cleaning','Interrupted cleanup persists resumable state');$media->fail=false;$r=$cleanup->run($id4,false,false,true);check($r['done']&&$r['report']['media']===1,'Cleanup retries safely');
    $defaultMedia=bin2hex(random_bytes(16));job($db,$defaultMedia);row($db,$defaultMedia,5,$plan);$beforeCalls=count($media->calls);$r=$cleanup->run($defaultMedia);check($r['done']&&count($media->calls)===$beforeCalls,'Default cleanup never requests media deletion');
    $active=bin2hex(random_bytes(16));job($db,$active,'importing');rejects(fn()=>$cleanup->run($active),409);
    $s=service($db);$ticket=$s->reserveUpload()['upload_token'];$p=PrivateFiles::path($ticket,'xlsx');file_put_contents($p,'accepted');$owned[]=$p;
    $r=$s->cancelUpload($ticket);check($r['cancelled']&&!is_file($p),'Cancel purges received file');rejects(fn()=>$s->upload(null,',',false,$ticket),409);check($s->cancelUpload($ticket)['cancelled'],'Cancel is idempotent');
    $ticket=$s->reserveUpload()['upload_token'];$db->update('rateworkimport_jobs',['user_id'=>8],'id='.$db->q($ticket));rejects(fn()=>$s->cancelUpload($ticket),404);rejects(fn()=>$s->cancelUpload($active),409);
    rejects(fn()=>$s->cancelUpload('../outside'),400);
    $source=bin2hex(random_bytes(16));$repeat=bin2hex(random_bytes(16));job($db,$source);job($db,$repeat,'staged',['repeat_of'=>$source]);$p=PrivateFiles::path($source,'xlsx');file_put_contents($p,'shared source');$owned[]=$p;
    $r=$cleanup->run($source);check($r['report']['source_retained']&&is_file($p),'Dependent repeat protects its source');
    $batch=bin2hex(random_bytes(16));job($db,$batch);for($n=100;$n<123;$n++)row($db,$batch,$n);
    $r=$cleanup->run($batch);check(!$r['done']&&$r['report']['rows']===20,'Cleanup is bounded to a batch');$r=$cleanup->run($batch);check($r['done']&&$r['report']['rows']===23,'Cleanup resumes its persisted cursor');
    $expired=$s->reserveUpload()['upload_token'];$db->update('rateworkimport_jobs',['created'=>'2000-01-01 00:00:00'],'id='.$db->q($expired));rejects(fn()=>$s->upload(null,',',false,$expired),409);
    $imageJob=bin2hex(random_bytes(16));job($db,$imageJob);$item=['target'=>'media_joomla_intro','url'=>'https://example.invalid/fixture.jpg'];$relative=\Ratework\Component\Rateworkimport\Administrator\Service\MediaPlanner::stem(42,$item).'.jpg';
    foreach([$site,$site.'/images',$site.'/images/rateworkimport',$site.'/images/rateworkimport/42'] as $dir){if(!is_dir($dir))mkdir($dir);$directories[]=$dir;}
    $image=$site.'/'.$relative;file_put_contents($image,'fixture');$owned[]=$image;$item['result']=['path'=>$relative];row($db,$imageJob,200,['media'=>[$item]]);
    $db->update('content',['images'=>json_encode(['image_intro'=>$relative])],'id=42');$cleanup->run($imageJob,false,false,true);check(is_file($image),'Published Joomla image reference protected');
    $orphan=bin2hex(random_bytes(16));job($db,$orphan);row($db,$orphan,201,['media'=>[$item]]);$db->update('content',['images'=>'{}'],'id=42');$r=$cleanup->run($orphan,false,false,true);check(!is_file($image)&&$r['report']['files']===1,'Unused exact Joomla import image removed');
    $checked=bin2hex(random_bytes(16));job($db,$checked,'validated');rejects(fn()=>$cleanup->run($checked,false,false,false,true),409);
    $partial=bin2hex(random_bytes(16));job($db,$partial,'validated',['import_started'=>true]);row($db,$partial,202);row($db,$partial,203);$db->update('rateworkimport_rows',['article_id'=>0,'status'=>'action_required'],'id=203');
    rejects(fn()=>$cleanup->run($partial),409);rejects(fn()=>$cleanup->run($active,false,false,true,true),409);
    $r=$cleanup->run($partial,true,false,true,true);check($r['done']&&$r['retained'],'Explicit partial-import finish is supported');check($db->value('SELECT status FROM rateworkimport_rows WHERE id=203')==='skipped','Unresolved rows are skipped after explicit finish');check($db->value('SELECT status FROM rateworkimport_rows WHERE id=202')==='created','Imported rows remain in retained history');check($db->value('SELECT status FROM rateworkimport_jobs WHERE id='.$db->q($partial))==='finished','Retained partial job becomes terminal');
    echo 'PASS: '.$checks." cleanup, retention, failure recovery, cancellation and late-request checks\n";
}finally{foreach($owned as $p)if(is_file($p))unlink($p);foreach(array_reverse($directories) as $dir)if(is_dir($dir))rmdir($dir);}
