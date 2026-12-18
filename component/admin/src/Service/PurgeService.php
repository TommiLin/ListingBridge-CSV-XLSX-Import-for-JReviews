<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Explicit preview/confirm/batch protocol. A persisted barrier excludes import writes. */
class PurgeService
{
    private static bool $context=false;
    public const PHRASE='DELETE ALL JREVIEWS';
    /** Listings removed per request (tests may lower it) and the soft time budget of one request in seconds. */
    public static int $batchSize=40;
    private const TIME_BUDGET=4.0;
    public function __construct(private Database $db,private int $actor,private ?PurgeGateway $gateway=null){$this->gateway??=new PurgeGateway($db);}
    private static function activePath():string{return PrivateFiles::directory().'/listingbridge-purge-active.json';}
    private function path():string{return PrivateFiles::rawPath(substr(hash('sha256','purge-'.$this->actor),0,32),'purge.json');}
    private static function read(string $path):?array
    {
        if(is_link($path))throw new \RuntimeException('Invalid purge state path.');if(!is_file($path))return null;
        foreach([$path,$path.'.bak'] as $candidate){
            if(!is_file($candidate)||is_link($candidate))continue;
            try{$state=json_decode(file_get_contents(EncryptedFiles::file($candidate)),true,32,JSON_THROW_ON_ERROR);if(is_array($state)&&isset($state['actor'],$state['token']))return $state;}catch(\JsonException $ignored){}
        }
        throw new \RuntimeException('Cleanup recovery state is damaged. Stop the cleanup in ListingBridge settings, then calculate a new preview.',409);
    }
    private static function atomic(string $path,string $data):void
    {
        if(EncryptedFiles::file($path)!==$path){EncryptedFiles::put($path,$data);return;}
        if(is_link($path))throw new \RuntimeException('Invalid purge state path.');$tmp=$path.'.'.bin2hex(random_bytes(8)).'.tmp';$file=fopen($tmp,'xb');
        if(!$file)throw new \RuntimeException('Could not persist purge state.');
        try{if(fwrite($file,$data)!==strlen($data)||!fflush($file))throw new \RuntimeException('Could not persist purge state.');if(function_exists('fsync')&&!fsync($file))throw new \RuntimeException('Could not flush purge state.');fclose($file);$file=null;if(!rename($tmp,$path))throw new \RuntimeException('Could not replace purge state.');@chmod($path,0600);}finally{if(is_resource($file))fclose($file);if(is_file($tmp))unlink($tmp);}
    }
    private static function save(string $path,array $state):void
    {
        if(is_file($path)&&!is_link($path)){try{$old=json_decode(file_get_contents(EncryptedFiles::file($path)),true,32,JSON_THROW_ON_ERROR);if(is_array($old)&&isset($old['actor'],$old['token']))self::atomic($path.'.bak',ImportService::json($old));}catch(\JsonException $ignored){}}
        self::atomic($path,ImportService::json($state));
    }
    public static function assertIdle():void
    {
        if(!self::$context&&self::read(self::activePath()))throw new \RuntimeException('A JReviews cleanup is active. Resume or stop it in ListingBridge settings before importing.',409);
    }
    private function locked(callable $fn)
    {
        $previous=self::$context;self::$context=true;try{return $this->db->withLock($fn);}finally{self::$context=$previous;}
    }
    private function candidates():array
    {
        $rows=$this->db->rows('SELECT DISTINCT a.id FROM '.$this->db->table('content').' a WHERE EXISTS (SELECT 1 FROM '.$this->db->table('jreviews_content').' j WHERE j.contentid=a.id) OR EXISTS (SELECT 1 FROM '.$this->db->table('jreviews_categories')." c WHERE c.id=a.catid AND c.`option`='com_content') OR a.note LIKE 'listingbridge-import:%' OR a.note LIKE '".LegacyMigration::articleMarkerPrefix()."%' UNION SELECT contentid AS id FROM ".$this->db->table('jreviews_content')." UNION SELECT pid AS id FROM ".$this->db->table('jreviews_comments')." WHERE mode='com_content' AND pid>0 UNION SELECT listing_id AS id FROM ".$this->db->table('jreviews_media')." WHERE extension='com_content' AND listing_id>0 ORDER BY id LIMIT 100001");
        if(count($rows)>100000)throw new \RuntimeException('This cleanup supports up to 100000 listings per preview.');
        return array_map(static fn($r)=>(int)$r['id'],$rows);
    }
    private function counts(array $ids):array
    {
        $counts=['listings'=>count($ids),'reviews'=>0,'media'=>0,'jobs'=>(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_jobs'))];
        foreach(array_chunk($ids,500) as $chunk){$in=implode(',',$chunk);$counts['reviews']+=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('jreviews_comments')." WHERE mode='com_content' AND pid IN ($in)");$counts['media']+=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('jreviews_media')." WHERE extension='com_content' AND listing_id IN ($in)");}
        return $counts;
    }
    private function publicState(array $state):array
    {
        return array_intersect_key($state,array_flip(['token','actor','phase','counts','done','jobs_done','error','created','updated']));
    }
    public function status():?array
    {
        if(class_exists(\Joomla\CMS\Component\ComponentHelper::class)&&method_exists(\Joomla\CMS\Component\ComponentHelper::class,'getParams')&&!\Joomla\CMS\Component\ComponentHelper::getParams('com_listingbridge')->get('setup_completed',true))return null;
        try{
            $active=self::read(self::activePath());if($active){$path=PrivateFiles::rawPath(substr(hash('sha256','purge-'.(int)$active['actor']),0,32),'purge.json');$state=self::read($path);if($state){if(!in_array($state['phase']??'',['running','complete'],true)){$state['phase']='recovery';$state['error']='Cleanup state requires recovery. Stop it and calculate a new preview.';}return $this->publicState($state);}throw new \RuntimeException('Active cleanup state is missing.');}
            $state=self::read($this->path());return $state?$this->publicState($state):null;
        }catch(\Throwable $error){return ['token'=>isset($active['token'])?$active['token']:'recovery','actor'=>$active['actor']??$this->actor,'phase'=>'recovery','error'=>$error->getMessage(),'done'=>0,'jobs_done'=>0];}
    }
    public function preview():array
    {
        return $this->locked(function(){if(self::read(self::activePath()))throw new \RuntimeException('Another cleanup is already active.',409);$this->gateway->check();$ids=$this->candidates();$state=['token'=>bin2hex(random_bytes(16)),'actor'=>$this->actor,'phase'=>'preview','created'=>time(),'updated'=>time(),'ids'=>$ids,'counts'=>$this->counts($ids),'done'=>0,'jobs_done'=>0];self::save($this->path(),$state);return $this->publicState($state);});
    }
    private function load(string $token):array
    {
        $state=self::read($this->path());if(!$state||!hash_equals($state['token'],$token)||(int)$state['actor']!==$this->actor)throw new \RuntimeException('Cleanup preview not found.',404);return $state;
    }
    public function begin(string $token,string $phrase,bool $backup):array
    {
        return $this->locked(function()use($token,$phrase,$backup){
            $state=$this->load($token);if($state['phase']==='running'){$active=self::read(self::activePath());if(!$active||!hash_equals($active['token'],$token))throw new \RuntimeException('Cleanup barrier is missing. Recalculate the preview.',409);return $this->publicState($state);}
            if($state['phase']!=='preview'||time()-(int)$state['created']>600)throw new \RuntimeException('Cleanup preview expired. Recalculate first.',409);
            if($phrase!==self::PHRASE||!$backup)throw new \RuntimeException('Type DELETE ALL JREVIEWS and acknowledge permanent deletion and your backup.',400);
            if(self::read(self::activePath()))throw new \RuntimeException('Another cleanup is active.',409);
            $ids=$this->candidates();if($ids!==$state['ids']||$this->counts($ids)!==$state['counts'])throw new \RuntimeException('Data changed since preview. Recalculate and confirm the new counts.',409);
            $this->gateway->check();$original=$state;$state['phase']='running';$state['updated']=time();
            try{self::save($this->path(),$state);self::save(self::activePath(),['actor'=>$this->actor,'token'=>$token]);}
            catch(\Throwable $error){$active=self::read(self::activePath());if($active&&hash_equals($active['token'],$token))@EncryptedFiles::remove(self::activePath());self::save($this->path(),$original);throw $error;}
            // A destructive site cleanup invalidates every import and its rollback history.
            $this->db->update('listingbridge_jobs',['status'=>'archived','modified'=>gmdate('Y-m-d H:i:s')],"status<>'archived'");
            DebugLog::write('purge.begin',['actor'=>$this->actor,'count'=>count($ids)]);return $this->publicState($state);
        });
    }
    public function batch(string $token):array
    {
        return $this->locked(function()use($token){
            $state=$this->load($token);if($state['phase']==='complete'){$active=self::read(self::activePath());if($active&&hash_equals($active['token'],$token)&&!@EncryptedFiles::remove(self::activePath()))throw new \RuntimeException('Could not release the import barrier.');return $this->publicState($state);}
            $active=self::read(self::activePath());if($state['phase']!=='running'||!$active||!hash_equals($active['token'],$token))throw new \RuntimeException('Cleanup is not active.',409);
            unset($state['error']);$started=microtime(true);$handled=0;
            try{
                $this->db->update('listingbridge_jobs',['status'=>'archived','modified'=>gmdate('Y-m-d H:i:s')],"status<>'archived'");
                // Many listings per request within a time budget; progress is stored once per batch (the state holds every id,
                // so saving after each listing made large cleanups quadratic). A failure still saves the completed part.
                while($state['done']<count($state['ids'])&&$handled<max(1,self::$batchSize)&&microtime(true)-$started<self::TIME_BUDGET){$this->gateway->remove((int)$state['ids'][$state['done']]);$state['done']++;$handled++;}
                if($handled){$state['updated']=time();self::save($this->path(),$state);DebugLog::write('purge.listing',['actor'=>$this->actor,'done'=>$state['done'],'batch'=>$handled]);}
                if($state['done']===count($state['ids'])){
                    foreach($this->db->rows('SELECT id FROM '.$this->db->table('listingbridge_jobs').' ORDER BY id LIMIT 10') as $job){$files=PrivateFiles::purge($job['id']);if(!empty($files['pending']))break;if($files['errors'])throw new \RuntimeException(implode('; ',$files['errors']));foreach(['rows','keys'] as $table)$this->db->exec('DELETE FROM '.$this->db->table('listingbridge_'.$table).' WHERE job_id='.$this->db->q($job['id']));$this->db->exec('DELETE FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($job['id']));$state['jobs_done']++;self::save($this->path(),$state);if(microtime(true)-$started>=4)break;}
                    if(!(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_jobs'))){$this->db->exec('DELETE FROM '.$this->db->table('listingbridge_rows'));$this->db->exec('DELETE FROM '.$this->db->table('listingbridge_keys'));$state['phase']='complete';$state['ids']=[];self::save($this->path(),$state);if(!@EncryptedFiles::remove(self::activePath())&&is_file(self::activePath()))throw new \RuntimeException('Could not release the import barrier.');}
                }
            }catch(\Throwable $error){$failedId=$state['ids'][$state['done']]??null;$state['error']=($failedId?'Article #'.(int)$failedId.': ':'').$error->getMessage();$state['updated']=time();self::save($this->path(),$state);DebugLog::write('purge.error',['actor'=>$this->actor,'done'=>$state['done'],'article_id'=>$failedId],$error);}
            return $this->publicState($state);
        });
    }
    public function stop(string $token):array
    {
        return $this->locked(function()use($token){
            try{$active=self::read(self::activePath());}catch(\Throwable $error){if($token!=='recovery')throw $error;$active=['actor'=>$this->actor,'token'=>'recovery'];}
            if(!$active){if($token!=='recovery')throw new \RuntimeException('Cleanup is not active.',409);$active=['actor'=>$this->actor,'token'=>'recovery'];}
            if(!hash_equals($active['token'],$token))throw new \RuntimeException('Cleanup is not active.',409);
            $path=PrivateFiles::rawPath(substr(hash('sha256','purge-'.(int)$active['actor']),0,32),'purge.json');
            try{$state=self::read($path)??[];}catch(\Throwable $ignored){$state=[];}
            $state=array_replace($state,['actor'=>(int)$active['actor'],'token'=>$token,'phase'=>'stopped','ids'=>[],'done'=>$state['done']??0,'jobs_done'=>$state['jobs_done']??0]);self::save($path,$state);
            if(is_file(self::activePath())&&!EncryptedFiles::remove(self::activePath()))throw new \RuntimeException('Could not stop the cleanup.');if(is_file(self::activePath().'.bak'))unlink(self::activePath().'.bak');return $this->publicState($state);
        });
    }
}
