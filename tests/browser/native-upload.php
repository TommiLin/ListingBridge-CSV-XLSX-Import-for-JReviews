<?php
// Local test router only; never an extension entry point or production endpoint.
namespace Joomla\CMS {class Factory {public static function getApplication(){return new class{public function get($key){return 'native-upload-fixture';}};}}}
namespace {
if(PHP_SAPI!=='cli-server'||!getenv('LB_NATIVE_UPLOAD_FIXTURE')||!in_array($_SERVER['REMOTE_ADDR']??'',['127.0.0.1','::1'],true)){http_response_code(404);exit;}
define('JPATH_ROOT',getenv('LB_NATIVE_UPLOAD_FIXTURE'));define('LISTINGBRIDGE_STORAGE_PATH',dirname(JPATH_ROOT).'/native-private');
spl_autoload_register(function($class){$prefix='ListingBridge\\Component\\Listingbridge\\Administrator\\Service\\';if(str_starts_with($class,$prefix))require dirname(__DIR__,2).'/component/admin/src/Service/'.substr($class,strlen($prefix)).'.php';});
use ListingBridge\Component\Listingbridge\Administrator\Service\{Database,ImportService,PrivateFiles};
class NativeUploadDB extends Database {
 public PDO $pdo;
 public function __construct(){$this->pdo=new PDO('sqlite:'.JPATH_ROOT.'/upload.sqlite');$this->pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);$this->pdo->sqliteCreateFunction('JSON_UNQUOTE',fn($x)=>$x);$this->exec('CREATE TABLE IF NOT EXISTS listingbridge_jobs(id TEXT PRIMARY KEY,user_id INTEGER,filename TEXT,format TEXT,status TEXT,headers TEXT,settings TEXT,meta TEXT,revision INTEGER,total INTEGER,modified TEXT)');$this->exec('CREATE TABLE IF NOT EXISTS listingbridge_rows(id INTEGER,job_id TEXT,article_id INTEGER,status TEXT,payload TEXT,message TEXT)');$this->exec('CREATE TABLE IF NOT EXISTS listingbridge_keys(job_id TEXT)');if(!$this->value('SELECT COUNT(*) FROM listingbridge_jobs')){$this->exec("INSERT INTO listingbridge_jobs VALUES('".str_repeat('e',32)."',7,'source.csv','csv','staged','[]','{}','{}',1,1,'2026-12-05 00:00:00')");}}
 public function table(string $name):string{return '"'.$name.'"';}public function q($v):string{return $v===null?'NULL':$this->pdo->quote((string)$v);}public function exec(string $sql):void{$this->pdo->exec($sql);}public function row(string $sql):?array{return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC)?:null;}public function value(string $sql){return $this->pdo->query($sql)->fetchColumn();}public function withLock(callable $fn){return $fn();}
 public function update(string $table,array $data,string $where):void{$set=[];foreach($data as $key=>$value)$set[]='"'.$key.'"='.$this->q($value);$this->exec('UPDATE '.$this->table($table).' SET '.implode(',',$set).' WHERE '.$where);}
}
class NativeUploadService extends ImportService {
 public function __construct(private NativeUploadDB $fixture){$r=new ReflectionClass(ImportService::class);$r->getProperty('db')->setValue($this,$fixture);$r->getProperty('user')->setValue($this,7);}
 public function status(string $id,int $page=0,string $filter='all'):array{$job=$this->fixture->row('SELECT * FROM listingbridge_jobs WHERE id='.$this->fixture->q($id));$job['settings']=json_decode($job['settings'],true);return ['job'=>$job];}
}
header('Content-Type: application/json');try{if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){echo json_encode(['ready'=>true]);exit;}$id=str_repeat('e',32);if(isset($_POST['cleanup'])){do{$report=PrivateFiles::purge($id);}while(!empty($report['pending']));echo json_encode(['cleaned'=>true]);exit;}$service=new NativeUploadService(new NativeUploadDB);$result=$service->uploadImage($id,(int)($_POST['revision']??1),$_FILES['file']??null);echo json_encode(['success'=>true,'data'=>$result]);}catch(Throwable $error){http_response_code(in_array($error->getCode(),[400,409],true)?$error->getCode():422);echo json_encode(['success'=>false,'message'=>$error->getMessage()]);}
}
