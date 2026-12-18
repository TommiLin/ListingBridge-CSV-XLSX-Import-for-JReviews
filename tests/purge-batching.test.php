<?php
// Cleanup removes many listings per request, stores progress once per batch and still resumes exactly after a failure.
require __DIR__.'/cleanup.test.php';

use ListingBridge\Component\Listingbridge\Administrator\Service\{PurgeService,PurgeGateway,PrivateFiles};

class BatchPurgeDatabase extends FixtureDatabase {
    public function __construct(){
        parent::__construct();$this->exec('ALTER TABLE content ADD catid INTEGER DEFAULT 0');$this->exec("ALTER TABLE content ADD note TEXT DEFAULT ''");
        $this->exec('CREATE TABLE jreviews_content(contentid INTEGER PRIMARY KEY)');$this->exec('CREATE TABLE jreviews_categories(id INTEGER,`option` TEXT)');
        $this->exec('CREATE TABLE jreviews_comments(id INTEGER PRIMARY KEY,pid INTEGER,mode TEXT)');$this->exec('CREATE TABLE jreviews_media(id INTEGER PRIMARY KEY,listing_id INTEGER,extension TEXT)');
        foreach(['users','categories','jreviews_fields','listingbridge_profiles'] as $table){$this->exec('CREATE TABLE '.$table.'(id INTEGER PRIMARY KEY)');$this->insert($table,['id'=>1]);}
    }
}
class BatchPurgeGateway extends PurgeGateway {
    public array $removed=[];public int $fail=0;
    public function __construct(private BatchPurgeDatabase $fixture){parent::__construct($fixture);}
    public function check():void{}
    public function remove(int $id):void{if($id===$this->fail)throw new RuntimeException('Fixture deletion failed');$this->removed[]=$id;foreach(['content'=>'id','jreviews_content'=>'contentid'] as $table=>$key)$this->fixture->exec('DELETE FROM '.$table.' WHERE '.$key.'='.$id);}
}
function seedListings(BatchPurgeDatabase $db,int $from,int $to):void{foreach(range($from,$to) as $id){$db->insert('content',['id'=>$id,'catid'=>42,'note'=>'']);$db->insert('jreviews_content',['contentid'=>$id]);}}
function runPurge(PurgeService $purge,string $token):int{$requests=0;do{$state=$purge->batch($token);$requests++;}while($state['phase']==='running'&&$requests<50);if($state['phase']!=='complete')throw new RuntimeException('Cleanup did not complete');return $requests;}

$actor=random_int(2000001,3000000);$db=new BatchPurgeDatabase;$gateway=new BatchPurgeGateway($db);$purge=new PurgeService($db,$actor,$gateway);
$active=PrivateFiles::directory().'/listingbridge-purge-active.json';
if(file_exists($active))throw new RuntimeException('An unrelated test cleanup is active; refusing to touch it.');
try{
    // 1. With the default batch size a small cleanup finishes in a single request (it used to take one request per five listings).
    seedListings($db,1,12);$state=$purge->preview();$purge->begin($state['token'],PurgeService::PHRASE,true);
    $first=$purge->batch($state['token']);
    check($first['phase']==='complete'&&$first['done']===12&&$gateway->removed===range(1,12),'One request removes all twelve listings');
    PurgeService::assertIdle();

    // 2. A smaller configured batch needs ceil(n / size) requests and every listing is removed exactly once, in order.
    PurgeService::$batchSize=5;seedListings($db,21,32);$gateway->removed=[];$state=$purge->preview();$purge->begin($state['token'],PurgeService::PHRASE,true);
    $one=$purge->batch($state['token']);check($one['done']===5&&$one['phase']==='running','Batch is limited by the configured size');
    $requests=1+runPurge($purge,$state['token']);check($requests===3&&$gateway->removed===range(21,32),'Twelve listings take three requests of five, five and two');
    PurgeService::assertIdle();

    // 3. A failure in the middle of a batch saves the finished part and a retry resumes without repeating anything.
    PurgeService::$batchSize=40;seedListings($db,41,50);$gateway->removed=[];$gateway->fail=45;$state=$purge->preview();$purge->begin($state['token'],PurgeService::PHRASE,true);
    $partial=$purge->batch($state['token']);
    check($partial['done']===4&&isset($partial['error'])&&str_contains($partial['error'],'#45')&&$partial['phase']==='running','Failure keeps the four completed listings and names the failing article');
    $gateway->fail=0;$done=$purge->batch($state['token']);
    check($done['phase']==='complete'&&$gateway->removed===range(41,50),'Retry removes the remaining listings and nothing twice');
    PurgeService::assertIdle();
    echo "PASS: cleanup removes many listings per request, saves progress per batch, honours the batch size and resumes exactly after a failure\n";
}finally{
    PurgeService::$batchSize=40;
    $planPath=PrivateFiles::path(substr(hash('sha256','purge-'.$actor),0,32),'purge.json');
    foreach([$planPath,$planPath.'.bak'] as $file)if(is_file($file))unlink($file);
    if(is_file($active)){$owned=json_decode(file_get_contents($active),true);if((int)($owned['actor']??0)===$actor)unlink($active);}
    if(is_file($active.'.bak'))unlink($active.'.bak');
}
