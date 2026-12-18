<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

/** Administrator-owned, resumable storage configuration and verified file conversion. */
final class StorageSetup
{
    /** Per-request limits: many files per HTTP request, bounded by a soft time budget (tests may lower the sizes). */
    public static int $copyBatchSize=250;
    public static int $cleanupBatchSize=1000;
    private const TIME_BUDGET=6.0;

    public function __construct(private Database $db,private int $actor){}
    /** Validates a private bookkeeping file name (index or created-files segment) and returns its absolute path. */
    private function privatePath(array $pending,string $name):string
    {
        if(!preg_match('/^storage-'.preg_quote((string)$pending['token'],'/').'-[a-f0-9]{16}\.json$/D',$name))throw new \RuntimeException('Invalid storage migration index.');
        $root=StorageLocation::ensure($pending['destination'],false);$path=$root.'/'.$name;if(is_link($path))throw new \RuntimeException('Invalid storage migration index.');return $path;
    }
    private function indexPath(array $pending):string{return $this->privatePath($pending,(string)($pending['index_file']??''));}
    private function budgetExceeded(float $started):bool
    {
        $limit=(int)ini_get('max_execution_time');$budget=$limit>0?min(self::TIME_BUDGET,$limit*0.4):self::TIME_BUDGET;
        return microtime(true)-$started>=$budget;
    }
    private static function insideSite(string $path):bool
    {
        $path=rtrim(str_replace('\\','/',$path),'/');$site=rtrim(str_replace('\\','/',realpath(JPATH_ROOT)?:JPATH_ROOT),'/');
        if(PHP_OS_FAMILY==='Windows'){$path=strtolower($path);$site=strtolower($site);}
        return str_starts_with($path,$site.'/');
    }
    /** Normalizes retention options coming from the administrator form. */
    private static function retention(array $options,array $existing=[]):array
    {
        if(array_key_exists('retention_mode',$options))$mode=$options['retention_mode'];
        elseif(array_key_exists('zero',$options))$mode=!empty($options['zero'])?'immediate':($existing?RetentionPolicy::mode($existing):'minimal');
        else $mode=$existing?RetentionPolicy::mode($existing):'minimal';
        if(!in_array($mode,RetentionPolicy::MODES,true))throw new \RuntimeException('Invalid retention mode.',400);
        $days=array_key_exists('days',$options)?$options['days']:(array_key_exists('retention_days',$existing)?$existing['retention_days']:1);
        $days=filter_var($days,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>RetentionPolicy::MAX_DAYS]]);
        if($days===false)throw new \RuntimeException('Retention days must be a whole number from 1 to 30.',400);
        $bool=static fn(string $key,string $saved):bool=>array_key_exists($key,$options)?filter_var($options[$key],FILTER_VALIDATE_BOOLEAN):!empty($existing[$saved]);
        return ['mode_retention'=>$mode,'zero'=>$mode==='immediate','days'=>$days,
            'keep_job'=>$bool('keep_job','default_keep_job'),
            'keep_rollback'=>$bool('keep_rollback','default_keep_rollback'),
            'remove_media'=>$bool('remove_media','default_remove_media')];
    }
    private static function applyRetention(array &$params,array $retention):void
    {
        $mode=$retention['mode_retention'];
        $params['retention_mode']=$mode;$params['zero_retention']=$mode==='immediate';$params['retention_days']=$retention['days'];
        // Extended preferences stay stored in every mode and only take effect in Extended mode.
        $params['default_keep_job']=$retention['keep_job']||$retention['keep_rollback'];
        $params['default_keep_rollback']=$retention['keep_rollback'];
        $params['default_remove_media']=$retention['remove_media'];
        if($mode==='immediate'&&!in_array($params['log_level']??'normal',['off','normal'],true))$params['log_level']='normal';
        $params['debug_mode']=in_array($params['log_level']??'normal',['maximum','progressive'],true);
        $params['settings_schema']=RetentionPolicy::SCHEMA;
    }
    private function record():array
    {
        $row=$this->db->row("SELECT extension_id,params FROM ".$this->db->table('extensions')." WHERE element='com_listingbridge' AND type='component'");
        if(!$row)throw new \RuntimeException('Component settings not found.');$row['params']=json_decode($row['params']?:'{}',true,64,JSON_THROW_ON_ERROR);
        $pending=$row['params']['storage_pending']??null;
        if(!empty($pending['index_file'])){
            $path=$this->indexPath($pending);if(!is_file($path)||filesize($path)>16*1024*1024)throw new \RuntimeException('Storage migration index is missing or too large. Original files were preserved.');
            EncryptedFiles::configure(dirname($path),!empty($pending['index_encrypted']));
            try{$index=json_decode(file_get_contents(EncryptedFiles::file($path)),true,64,JSON_THROW_ON_ERROR);}finally{EncryptedFiles::release();}
            if(($index['token']??'')!==$pending['token']||!is_array($index['files']??null)||!is_array($index['created']??null))throw new \RuntimeException('Invalid storage migration index.');
            // The index is immutable after begin(); "created" is only populated by migrations started before 1.0.9.
            $row['params']['storage_pending']['files']=$index['files'];$row['params']['storage_pending']['created']=$index['created'];$row['_index_file']=$path;
            $row['_segment_files']=[];foreach(($pending['segments']??[]) as $name)$row['_segment_files'][]=$this->privatePath($pending,(string)$name);
        }return $row;
    }
    /**
     * Persists settings. The file list is written once when a migration begins and never rewritten; progress lives in the
     * small "storage_pending" parameter. The Joomla cache is flushed only when $flushCache is true (phase changes), not per batch.
     */
    private function save(array $row,bool $flushCache=true):void
    {
        $existing=$row['_index_file']??null;$fresh=null;$params=$row['params'];
        if(isset($params['storage_pending'])){
            $pending=$params['storage_pending'];
            if($existing===null){
                $pending['index_file']='storage-'.$pending['token'].'-'.bin2hex(random_bytes(8)).'.json';$pending['index_encrypted']=!empty($pending['encrypt'])||!empty($pending['old_encrypt']);
                $fresh=$this->indexPath($pending);$index=ImportService::json(['token'=>$pending['token'],'files'=>$pending['files'],'created'=>[]]);if(strlen($index)>16*1024*1024)throw new \RuntimeException('Storage migration index exceeds 16 MiB.');
                EncryptedFiles::configure(dirname($fresh),$pending['index_encrypted']);
                try{EncryptedFiles::put($fresh,$index);}finally{EncryptedFiles::release();}
            }
            unset($pending['files'],$pending['created']);$params['storage_pending']=$pending;
        }
        try{$this->db->update('extensions',['params'=>ImportService::json($params)],'extension_id='.(int)$row['extension_id']);}
        catch(\Throwable $error){if($fresh&&is_file($fresh))EncryptedFiles::remove($fresh);throw $error;}
        if(!isset($params['storage_pending'])){
            // Migration finished or stopped: drop the index and every created-files segment.
            foreach(array_merge($existing?[$existing]:[],$row['_segment_files']??[]) as $file)if(is_file($file))EncryptedFiles::remove($file);
        }
        if($flushCache){try{Factory::getCache('_system')->clean();}catch(\Throwable $ignored){}}
    }
    private function locked(callable $work){EncryptedFiles::lockForRequest();$driver=$this->db->driver;$name=LegacyMigration::lockName($driver);if((int)$driver->setQuery('SELECT GET_LOCK('.$driver->quote($name).',5)')->loadResult()!==1)throw new \RuntimeException('Another import is running. Retry storage setup shortly.',409);try{return $work();}finally{EncryptedFiles::release();$driver->setQuery('SELECT RELEASE_LOCK('.$driver->quote($name).')')->loadResult();}}
    public function probe():array
    {
        $external=StorageLocation::external(JPATH_ROOT);$available=false;$reason='';$externalExisted=is_dir($external);$test=null;
        try{$external=StorageLocation::ensure($external);$test=$external.'/probe-'.bin2hex(random_bytes(8));if(file_put_contents($test,'test')!==4)throw new \RuntimeException('The parent directory is not writable.');unlink($test);$available=true;}catch(\Throwable $error){$reason=DebugLog::clean($error->getMessage(),600);}finally{if($test&&is_file($test))@unlink($test);if(!$externalExisted&&is_dir($external))@rmdir($external);}
        return ['external'=>['available'=>$available,'path'=>$external,'reason'=>$reason],'internal'=>['available'=>true,'path'=>JPATH_ROOT.'/administrator/components/com_listingbridge/_storage/vault-<random>'],'encryption'=>EncryptedFiles::supported(),'settings'=>(new AppSettings($this->db))->get(),'pending'=>$this->pendingPublic($this->record()['params']['storage_pending']??null)];
    }
    private function pendingPublic(?array $pending):?array{if(!$pending)return null;return ['url'=>isset($pending['probe'])?rtrim(Uri::root(),'/').'/'.ltrim(substr(str_replace('\\','/',$pending['destination']),strlen(str_replace('\\','/',JPATH_ROOT))),'/').'/'.$pending['probe']:null,'marker'=>$pending['marker']??null,'token'=>$pending['token'],'phase'=>$pending['phase'],'done'=>(int)($pending['cursor']??0),'total'=>count($pending['files']??[]),'path'=>$pending['destination'],'mode'=>$pending['mode']];}
    public function begin(array $options):array
    {
        return $this->locked(function()use($options){$row=$this->record();$params=$row['params'];if(!empty($params['storage_pending']))throw new \RuntimeException('Resume or stop the pending storage migration first.',409);
            if(!empty($params['setup_completed']))PurgeService::assertIdle();
            $mode=$options['mode']??'internal';if(!in_array($mode,['internal','external'],true))throw new \RuntimeException('Invalid storage mode.',400);
            $encrypted=filter_var($options['encrypt']??false,FILTER_VALIDATE_BOOLEAN);if($encrypted&&!EncryptedFiles::supported())throw new \RuntimeException('File encryption requires the PHP sodium extension.');
            $retention=self::retention($options,$params);
            $source=(string)($params['storage_path']??'');if($source!==''&&realpath($source)!==false)$source=realpath($source);
            $sameEncryption=$encrypted===(bool)($params['encrypt_storage']??false);
            // An internal vault that already works is reused; a new random vault is only needed for first setup, a mode switch or an encryption change.
            $reuse=$mode==='internal'&&!empty($params['setup_completed'])&&$source!==''&&is_dir($source)&&$sameEncryption&&self::insideSite($source);
            $destination=$mode==='internal'?($reuse?$source:StorageLocation::preferred(JPATH_ROOT)):(trim((string)($options['path']??''))?:StorageLocation::external(JPATH_ROOT));
            if(defined('LISTINGBRIDGE_STORAGE_PATH')){$destination=(string)LISTINGBRIDGE_STORAGE_PATH;$mode=str_starts_with(str_replace('\\','/',$destination),str_replace('\\','/',JPATH_ROOT).'/')?'internal':'external';}
            if(defined('LISTINGBRIDGE_STORAGE_PATH')&&($mode!==($options['mode']??'internal')||($mode==='external'&&trim($options['path']??'')!==''&&realpath($options['path'])!==realpath($destination))))throw new \RuntimeException('The server fixes the storage folder via LISTINGBRIDGE_STORAGE_PATH.',409);
            $destinationCreated=!is_dir($destination);$destination=StorageLocation::ensure($destination);$normalized=str_replace('\\','/',$destination);$site=rtrim(str_replace('\\','/',realpath(JPATH_ROOT)?:JPATH_ROOT),'/');if(PHP_OS_FAMILY==='Windows'){$normalized=strtolower($normalized);$site=strtolower($site);}if($mode==='external'&&($normalized===$site||str_starts_with($normalized,$site.'/')))throw new \RuntimeException('Choose a folder outside the site.',400);if($source!==''&&realpath($source)===realpath($destination))$source=$destination;
            if($source!==''&&realpath($source)===realpath($destination)&&!$sameEncryption)throw new \RuntimeException('Choose a new storage folder when changing encryption. This preserves the original files until conversion finishes.');
            // Same folder and same encryption: nothing to move, so only the retention settings are saved.
            if(!empty($params['setup_completed'])&&$source!==''&&$source===$destination&&$sameEncryption){
                self::applyRetention($row['params'],$retention);$this->save($row);
                return ['phase'=>'complete','path'=>$destination,'unchanged'=>true,'settings'=>(new AppSettings($this->db))->get()];
            }
            // Never merge private data from another migration or site into the active store.
            if($mode==='external'&&$source!==$destination&&!defined('LISTINGBRIDGE_STORAGE_PATH')){
                foreach(new \FilesystemIterator($destination,\FilesystemIterator::SKIP_DOTS) as $entry){
                    if(!preg_match('/^(?:[a-f0-9]{32}\.|listingbridge-|storage-[a-f0-9]{32}-)/D',$entry->getFilename()))continue;
                    $destination=StorageLocation::ensure($destination.'/vault-'.bin2hex(random_bytes(16)));
                    $destinationCreated=true;
                    break;
                }
            }
            $pending=array_merge(['token'=>bin2hex(random_bytes(16)),'actor'=>$this->actor,'expires'=>time()+3600,'phase'=>$mode==='internal'?'probe':'copy','source'=>$source,'destination'=>$destination,'mode'=>$mode,'encrypt'=>$encrypted,'old_encrypt'=>!empty($params['encrypt_storage']),'previous_setup'=>$params['setup_completed']??true,'destination_created'=>$destinationCreated,'segments'=>[],'cursor'=>0,'files'=>$this->files($source)],$retention);
            if($mode==='internal'){$name='probe-'.bin2hex(random_bytes(16)).'.csv';$marker=bin2hex(random_bytes(16));if(file_put_contents($destination.'/'.$name,$marker)!==strlen($marker))throw new \RuntimeException('Could not create the browser protection probe.');$pending['probe']=$name;$pending['marker']=$marker;}
            else $row['params']['setup_completed']=false;
            $row['params']['storage_pending']=$pending;try{$this->save($row);}catch(\Throwable $error){if(isset($pending['probe'])&&is_file($destination.'/'.$pending['probe']))unlink($destination.'/'.$pending['probe']);if($destinationCreated)$this->removeEmptyCandidate($destination);throw $error;}$result=$this->pendingPublic($pending);
            if(isset($pending['probe'])){$relative=ltrim(substr(str_replace('\\','/',$destination),strlen(str_replace('\\','/',JPATH_ROOT))),'/');$result['url']=rtrim(Uri::root(),'/').'/'.$relative.'/'.$pending['probe'];$result['marker']=$pending['marker'];}
            return $result;
        });
    }
    private function files(string $source):array
    {
        if($source===''||!is_dir($source))return [];$result=[];
        foreach(new \FilesystemIterator($source,\FilesystemIterator::SKIP_DOTS) as $entry){$name=$entry->getFilename();if($entry->isLink())throw new \RuntimeException('Storage migration refuses symbolic links.');
            if($entry->isDir()&&preg_match('/^[a-f0-9]{32}\.(?:media|bundle)$/D',$name)){foreach(new \FilesystemIterator($entry->getPathname(),\FilesystemIterator::SKIP_DOTS) as $image){if(!$image->isFile()||$image->isLink())throw new \RuntimeException('Unexpected private image entry.');LocalImages::filename($image->getFilename());$result[]=$name.'/'.$image->getFilename();}}
            elseif($entry->isFile()&&preg_match('/^(?:[a-f0-9]{32}\.(?:csv|xlsx|sheet\.xml|strings\.(?:xml|idx|bin)|zip|debug\.jsonl|purge\.json(?:\.bak)?)|listingbridge-(?:(?:[a-f0-9]{16}-)?debug\.jsonl|purge-active\.json(?:\.bak)?))$/D',$name))$result[]=$name;
            if(count($result)>20000)throw new \RuntimeException('Storage migration supports up to 20000 private files at once. Clean old jobs first.');
        }sort($result,SORT_STRING);return $result;
    }
    private function pending(array $row,string $token):array{$pending=$row['params']['storage_pending']??null;if(!$pending||!hash_equals($pending['token'],$token)||(int)$pending['actor']!==$this->actor)throw new \RuntimeException('Storage setup belongs to another session or administrator.',403);return $pending;}
    public function confirm(string $token,int $status,bool $readable,bool $acknowledge):array
    {
        return $this->locked(function()use($token,$status,$readable,$acknowledge){$row=$this->record();$pending=$this->pending($row,$token);if($pending['phase']!=='probe'||time()>$pending['expires'])throw new \RuntimeException('The storage probe expired. Stop setup and try again.');
            if((!in_array($status,[403,404],true)||$readable)&&(!$pending['encrypt']||!$acknowledge))throw new \RuntimeException('The server does not deny direct file access. Configure the Nginx deny rule and retry, or explicitly enable encryption and acknowledge public ciphertext exposure.');
            $probe=$pending['destination'].'/'.$pending['probe'];
            unset($pending['probe'],$pending['marker']);$pending['phase']='copy';$row['params']['storage_pending']=$pending;$row['params']['setup_completed']=false;$this->save($row);if(is_file($probe))unlink($probe);return $this->pendingPublic($pending);
        });
    }
    public function batch(string $token):array
    {
        return $this->locked(function()use($token){$row=$this->record();$pending=$this->pending($row,$token);if(!in_array($pending['phase'],['copy','cleanup'],true))throw new \RuntimeException('Complete the browser protection check first.');
            $started=microtime(true);
            return $pending['phase']==='cleanup'?$this->cleanupBatch($row,$pending,$started):$this->copyBatch($row,$pending,$started);
        });
    }
    /** Removes verified old copies in bulk; progress is stored once per request. */
    private function cleanupBatch(array $row,array $pending,float $started):array
    {
        $total=count($pending['files']);$handled=0;$failure=null;
        while($pending['cursor']<$total&&$handled<max(1,self::$cleanupBatchSize)&&!$this->budgetExceeded($started)){
            $source=$pending['source'].'/'.$pending['files'][$pending['cursor']];
            if($pending['source']!==$pending['destination']&&is_file($source)&&!EncryptedFiles::remove($source)){$failure=new \RuntimeException('Could not remove the verified old copy. Resume storage cleanup.');break;}
            $pending['cursor']++;$handled++;
        }
        if($failure===null&&$pending['cursor']>=$total){
            $row['params']['setup_completed']=true;unset($row['params']['storage_pending']);$this->save($row);
            return ['phase'=>'complete','path'=>$pending['destination'],'settings'=>(new AppSettings($this->db))->get()];
        }
        $row['params']['storage_pending']=$pending;$this->save($row,false);
        if($failure)throw $failure;
        return $this->pendingPublic($pending);
    }
    /** Copies and verifies many files per request; created files are logged in one small segment per request. */
    private function copyBatch(array $row,array $pending,float $started):array
    {
        $total=count($pending['files']);
        if($pending['cursor']>=$total){
            $row['params']=array_replace($row['params'],['storage_path'=>$pending['destination'],'storage_mode'=>$pending['mode'],'encrypt_storage'=>$pending['encrypt'],'setup_completed'=>false,'storage_generation'=>bin2hex(random_bytes(8))]);
            self::applyRetention($row['params'],$pending);
            $pending['phase']='cleanup';$pending['cursor']=0;$row['params']['storage_pending']=$pending;$this->save($row);return $this->pendingPublic($pending);
        }
        // The segment name depends on the batch number, so a batch repeated after a failed parameter commit
        // finds the earlier segment and keeps those created files in the rollback journal.
        $name='storage-'.$pending['token'].'-'.substr(hash('sha256',$pending['token'].':'.count($pending['segments']??[])),0,16).'.json';
        $created=$this->readSegment($pending,$name);$handled=0;$failure=null;
        while($pending['cursor']<$total&&$handled<max(1,self::$copyBatchSize)&&!$this->budgetExceeded($started)){
            try{$this->copyFile($pending,$pending['files'][$pending['cursor']],$created);}catch(\Throwable $error){$failure=$error;break;}
            $pending['cursor']++;$handled++;
        }
        if($created){
            // Record created files before saving progress so that stopping the migration can always roll them back.
            $path=$this->privatePath($pending,$name);
            EncryptedFiles::configure(dirname($path),!empty($pending['index_encrypted']));
            try{EncryptedFiles::put($path,ImportService::json(['token'=>$pending['token'],'created'=>$created]));}finally{EncryptedFiles::release();}
            $pending['segments'][]=$name;
        }
        $row['params']['storage_pending']=$pending;$this->save($row,false);
        if($failure)throw $failure;
        return $this->pendingPublic($pending);
    }
    private function copyFile(array $pending,string $relative,array &$created):void
    {
        $source=$pending['source'].'/'.$relative;$target=$pending['destination'].'/'.$relative;
        if(!is_file($source)||is_link($source))throw new \RuntimeException('A source file changed during migration. Stop setup and retry.');
        if(!is_dir(dirname($target))&&!mkdir(dirname($target),0700,true))throw new \RuntimeException('Could not create the new image collection.');
        EncryptedFiles::configure($pending['source'],$pending['old_encrypt']);$plain=EncryptedFiles::file($source);$hash=hash_file('sha256',$plain);
        if(is_link($target))throw new \RuntimeException('Invalid storage copy destination.');
        if(is_file($target)&&$source!==$target){EncryptedFiles::release();EncryptedFiles::configure($pending['destination'],$pending['encrypt']);$existing=EncryptedFiles::file($target);if(!hash_equals($hash,hash_file('sha256',$existing)))throw new \RuntimeException('The destination contains a different file. Neither copy was overwritten.');EncryptedFiles::release();}
        elseif($source!==$target){EncryptedFiles::copyInto($plain,$target,$pending['encrypt']);$created[]=$relative;EncryptedFiles::release();}
        EncryptedFiles::configure($pending['destination'],$pending['encrypt']);$copy=EncryptedFiles::file($target);if(!hash_equals($hash,hash_file('sha256',$copy)))throw new \RuntimeException('Storage copy checksum mismatch. The original was preserved.');EncryptedFiles::release();
    }
    /** Reads one created-files segment; a missing or damaged segment yields an empty list. */
    private function readSegment(array $pending,string $name):array
    {
        try{
            $path=$this->privatePath($pending,$name);if(!is_file($path)||filesize($path)>16*1024*1024)return [];
            EncryptedFiles::configure(dirname($path),!empty($pending['index_encrypted']));
            try{$segment=json_decode(file_get_contents(EncryptedFiles::file($path)),true,64,JSON_THROW_ON_ERROR);}finally{EncryptedFiles::release();}
            if(($segment['token']??'')!==$pending['token']||!is_array($segment['created']??null))return [];
            return array_values(array_filter($segment['created'],'is_string'));
        }catch(\Throwable $error){return [];}
    }
    /** Every file this migration created in the destination: legacy index entries plus all segments. */
    private function createdFiles(array $row,array $pending):array
    {
        $created=array_values(array_filter((array)($pending['created']??[]),'is_string'));
        foreach(($pending['segments']??[]) as $name){
            try{
                $path=$this->privatePath($pending,(string)$name);if(!is_file($path)||filesize($path)>16*1024*1024)throw new \RuntimeException('Created-files segment is missing.');
                EncryptedFiles::configure(dirname($path),!empty($pending['index_encrypted']));
                try{$segment=json_decode(file_get_contents(EncryptedFiles::file($path)),true,64,JSON_THROW_ON_ERROR);}finally{EncryptedFiles::release();}
                if(($segment['token']??'')!==$pending['token']||!is_array($segment['created']??null))throw new \RuntimeException('Invalid created-files segment.');
                foreach($segment['created'] as $relative)if(is_string($relative))$created[]=$relative;
            }catch(\Throwable $error){try{DebugLog::write('storage.stop.segment_unreadable',['segment'=>(string)$name],$error);}catch(\Throwable $ignored){}}
        }
        return array_values(array_filter($created,static fn(string $relative):bool=>$relative!==''&&$relative[0]!=='/'&&!str_contains($relative,'..')));
    }
    private function removeEmptyCandidate(string $path):void
    {
        if(!is_dir($path)||is_link($path))return;
        foreach(new \FilesystemIterator($path,\FilesystemIterator::SKIP_DOTS) as $entry)if($entry->isDir()&&!$entry->isLink()&&preg_match('/^[a-f0-9]{32}\.(?:media|bundle)$/D',$entry->getFilename()))@rmdir($entry->getPathname());
        $guards=['.htaccess','web.config','index.php','index.html','storage.crypto.lock'];
        if(array_diff(scandir($path),array_merge(['.','..'],$guards)))return;
        foreach($guards as $name)if(is_file($path.'/'.$name)&&!is_link($path.'/'.$name))unlink($path.'/'.$name);@rmdir($path);
    }
    public function stop(string $token):array
    {
        return $this->locked(function()use($token){$row=$this->record();$pending=$this->pending($row,$token);
            if($pending['phase']==='cleanup')throw new \RuntimeException('The verified storage switch is committed. Resume cleanup to finish; stopping now is unavailable.',409);
            $created=$this->createdFiles($row,$pending);
            $row['params']['setup_completed']=$pending['previous_setup'];unset($row['params']['storage_pending']);$this->save($row);
            if(isset($pending['probe'])&&is_file($pending['destination'].'/'.$pending['probe']))unlink($pending['destination'].'/'.$pending['probe']);
            if($pending['destination']!==$pending['source'])foreach($created as $relative){$target=$pending['destination'].'/'.$relative;if(is_file($target))EncryptedFiles::remove($target);}
            if($pending['destination']!==$pending['source']&&!empty($pending['destination_created']))$this->removeEmptyCandidate($pending['destination']);
            return ['stopped'=>true,'settings'=>(new AppSettings($this->db))->get()];
        });
    }
}
