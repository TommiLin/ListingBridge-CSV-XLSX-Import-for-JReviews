<?php
// Retention modes exercised through the real startup housekeeping service on isolated SQLite fixtures.
require __DIR__.'/cleanup.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{MaintenanceService,PrivateFiles};
class RetentionDatabase extends FixtureDatabase{
    public function __construct(){parent::__construct();$this->pdo->sqliteCreateFunction('JSON_EXTRACT',fn($json,$path)=>null);$this->exec('CREATE TABLE extensions(extension_id INTEGER,params TEXT,element TEXT,type TEXT)');$this->insert('extensions',['extension_id'=>1,'params'=>'{"setup_completed":true,"log_level":"normal"}','element'=>'com_listingbridge','type'=>'component']);}
    public function row(string $sql):?array{return parent::row(str_replace(' FOR UPDATE','',$sql));}
    public function requireTransactionalTables():void{}
    public function transaction(callable $fn){$this->pdo->beginTransaction();try{$value=$fn();$this->pdo->commit();return $value;}catch(\Throwable $error){$this->pdo->rollBack();throw $error;}}
}
$db=new RetentionDatabase;$m=new MaintenanceService($db,7);$paths=[];
$make=function(string $status,array $settings,string $modified,array $meta=[])use($db,&$paths){
    $id=bin2hex(random_bytes(16));job($db,$id,$status);
    $db->update('listingbridge_jobs',['settings'=>json_encode($settings),'modified'=>$modified,'meta'=>json_encode($meta)],'id='.$db->q($id));
    $path=PrivateFiles::path($id,'xlsx');file_put_contents($path,'fixture');$paths[]=$path;
    return $id;
};
$exists=fn(string $id):bool=>(bool)$db->value('SELECT id FROM listingbridge_jobs WHERE id='.$db->q($id));
$drain=function()use($m){$result=$m->run();for($i=0;$result['more']&&$i<20;$i++)$result=$m->run();return $result;};
try{
    $db->update('extensions',['params'=>json_encode(['setup_completed'=>true,'log_level'=>'normal','retention_mode'=>'minimal','retention_days'=>1])],'extension_id=1');
    $minExpired=$make('finished',['retention_mode'=>'minimal'],gmdate('Y-m-d H:i:s',time()-25*3600));
    $minFresh=$make('finished',['retention_mode'=>'minimal'],gmdate('Y-m-d H:i:s',time()-23*3600));
    $failed=$make('finished_errors',['retention_mode'=>'minimal'],gmdate('Y-m-d H:i:s'));
    $saved=$make('finished',['retention_mode'=>'minimal','save_job'=>true],gmdate('Y-m-d H:i:s',time()-10*86400));
    $rollback=$make('finished',['retention_mode'=>'minimal','keep_rollback'=>true],gmdate('Y-m-d H:i:s',time()-10*86400));
    $active=$make('importing',['retention_mode'=>'minimal'],gmdate('Y-m-d H:i:s',time()-10*86400));
    $drain();
    check(!$exists($minExpired)&&!is_file(PrivateFiles::path($minExpired,'xlsx')),'Minimal retention removes finished jobs older than 24 hours');
    check($exists($minFresh)&&is_file(PrivateFiles::path($minFresh,'xlsx')),'Minimal retention keeps finished jobs younger than 24 hours');
    foreach([$failed,$saved,$rollback,$active] as $id)check($exists($id)&&is_file(PrivateFiles::path($id,'xlsx')),'Failed, saved, rollback-protected and active jobs survive Minimal cleanup');

    $db->update('extensions',['params'=>json_encode(['setup_completed'=>true,'log_level'=>'normal','retention_mode'=>'extended','retention_days'=>7])],'extension_id=1');
    $extExpired=$make('finished',['retention_mode'=>'extended','retention_days'=>7],gmdate('Y-m-d H:i:s',time()-8*86400));
    $extFresh=$make('finished',['retention_mode'=>'extended','retention_days'=>7],gmdate('Y-m-d H:i:s',time()-6*86400));
    $extDeadline=$make('finished',['retention_mode'=>'extended','retention_days'=>7],gmdate('Y-m-d H:i:s'),['retention_expires'=>time()-60]);
    $extSaved=$make('finished',['retention_mode'=>'extended','retention_days'=>7,'save_job'=>true],gmdate('Y-m-d H:i:s',time()-30*86400));
    $drain();
    check(!$exists($extExpired)&&!is_file(PrivateFiles::path($extExpired,'xlsx')),'Extended retention removes jobs older than configured days');
    check($exists($extFresh)&&$exists($extSaved),'Extended retention keeps fresh jobs and explicit save_job history');
    check(!$exists($extDeadline),'Stored retention_expires deadline takes precedence over modification time');
    check($exists($minFresh),'Existing Minimal job keeps its own effective lifetime when global mode changes to Extended');

    $db->update('extensions',['params'=>json_encode(['setup_completed'=>true,'log_level'=>'normal','retention_mode'=>'immediate','retention_days'=>30])],'extension_id=1');
    $immediate=$make('finished',['retention_mode'=>'immediate','zero_retention'=>true,'retention_days'=>30],gmdate('Y-m-d H:i:s',time()-60));
    $immediateFailed=$make('finished_errors',['retention_mode'=>'immediate','zero_retention'=>true],gmdate('Y-m-d H:i:s',time()-60));
    row($db,$immediateFailed,900,['undo'=>['fixture'=>'partial']]);$db->update('listingbridge_rows',['article_id'=>42,'status'=>'import_error'],'id=900');
    $immediateFailedClean=$make('finished_errors',['retention_mode'=>'immediate','zero_retention'=>true],gmdate('Y-m-d H:i:s',time()-60));
    $immediateSaved=$make('finished',['retention_mode'=>'immediate','zero_retention'=>true,'save_job'=>true],gmdate('Y-m-d H:i:s',time()-60));
    $drain();
    check(!$exists($immediate)&&!is_file(PrivateFiles::path($immediate,'xlsx')),'Immediate mode removes completed jobs regardless of stored retention_days');
    check($exists($immediateFailed),'Failed jobs with partial recovery rows stay available for inspection under Immediate cleanup');
    check(!$exists($immediateFailedClean),'Failed jobs without partial recovery rows expire under Immediate cleanup');
    check($exists($immediateSaved),'Explicit save_job still protects history from startup housekeeping under Immediate');
    echo "PASS: Minimal 24h, Extended N-day and Immediate retention modes drive startup housekeeping while preserving recovery, active and saved jobs\n";
}finally{foreach($paths as $path)if(is_file($path))unlink($path);}
