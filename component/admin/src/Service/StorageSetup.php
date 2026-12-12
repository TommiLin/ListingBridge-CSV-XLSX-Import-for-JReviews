<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Factory;
use Joomla\CMS\Uri\Uri;

/** Administrator-owned, resumable storage configuration and verified file conversion. */
final class StorageSetup
{
    public function __construct(private Database $db,private int $actor){}
    private function indexPath(array $pending):string
    {
        $name=$pending['index_file']??'';
        if(!preg_match('/^storage-'.preg_quote((string)$pending['token'],'/').'-[a-f0-9]{16}\.json$/D',$name))throw new \RuntimeException('Invalid storage migration index.');
        $root=StorageLocation::ensure($pending['destination'],false);$path=$root.'/'.$name;if(is_link($path))throw new \RuntimeException('Invalid storage migration index.');return $path;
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
            $row['params']['storage_pending']['files']=$index['files'];$row['params']['storage_pending']['created']=$index['created'];$row['_index_file']=$path;
        }return $row;
    }
    private function save(array $row):void
    {
        $previous=$row['_index_file']??null;$next=null;$params=$row['params'];
        if(isset($params['storage_pending'])){
            $pending=$params['storage_pending'];$pending['index_file']='storage-'.$pending['token'].'-'.bin2hex(random_bytes(8)).'.json';$pending['index_encrypted']=!empty($pending['encrypt'])||!empty($pending['old_encrypt']);
            $next=$this->indexPath($pending);$index=ImportService::json(['token'=>$pending['token'],'files'=>$pending['files'],'created'=>$pending['created']??[]]);if(strlen($index)>16*1024*1024)throw new \RuntimeException('Storage migration index exceeds 16 MiB.');
            EncryptedFiles::configure(dirname($next),$pending['index_encrypted']);
            try{EncryptedFiles::put($next,$index);}finally{EncryptedFiles::release();}
            unset($pending['files'],$pending['created']);$params['storage_pending']=$pending;
        }
        try{$this->db->update('extensions',['params'=>ImportService::json($params)],'extension_id='.(int)$row['extension_id']);}
        catch(\Throwable $error){if($next&&is_file($next))EncryptedFiles::remove($next);throw $error;}
        if($previous&&$previous!==$next&&is_file($previous))EncryptedFiles::remove($previous);
        try{Factory::getCache('_system')->clean();}catch(\Throwable $ignored){}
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
            $destination=$mode==='internal'?StorageLocation::preferred(JPATH_ROOT):(trim((string)($options['path']??''))?:StorageLocation::external(JPATH_ROOT));
            if(defined('LISTINGBRIDGE_STORAGE_PATH')){$destination=(string)LISTINGBRIDGE_STORAGE_PATH;$mode=str_starts_with(str_replace('\\','/',$destination),str_replace('\\','/',JPATH_ROOT).'/')?'internal':'external';}
            if(defined('LISTINGBRIDGE_STORAGE_PATH')&&($mode!==($options['mode']??'internal')||($mode==='external'&&trim($options['path']??'')!==''&&realpath($options['path'])!==realpath($destination))))throw new \RuntimeException('The server fixes the storage folder via LISTINGBRIDGE_STORAGE_PATH.',409);
            $destinationCreated=!is_dir($destination);$destination=StorageLocation::ensure($destination);$normalized=str_replace('\\','/',$destination);$site=rtrim(str_replace('\\','/',realpath(JPATH_ROOT)?:JPATH_ROOT),'/');if(PHP_OS_FAMILY==='Windows'){$normalized=strtolower($normalized);$site=strtolower($site);}if($mode==='external'&&($normalized===$site||str_starts_with($normalized,$site.'/')))throw new \RuntimeException('Choose a folder outside the site.',400);$source=(string)($params['storage_path']??'');if($source!==''&&realpath($source)!==false)$source=realpath($source);if($source!==''&&realpath($source)===realpath($destination))$source=$destination;
            if($source!==''&&realpath($source)===realpath($destination)&&$encrypted!==(bool)($params['encrypt_storage']??false))throw new \RuntimeException('Choose a new storage folder when changing encryption. This preserves the original files until conversion finishes.');
            // Never merge private data from another migration or site into the active store.
            if($mode==='external'&&$source!==$destination&&!defined('LISTINGBRIDGE_STORAGE_PATH')){
                foreach(new \FilesystemIterator($destination,\FilesystemIterator::SKIP_DOTS) as $entry){
                    if(!preg_match('/^(?:[a-f0-9]{32}\.|listingbridge-|storage-[a-f0-9]{32}-)/D',$entry->getFilename()))continue;
                    $destination=StorageLocation::ensure($destination.'/vault-'.bin2hex(random_bytes(16)));
                    $destinationCreated=true;
                    break;
                }
            }
            $pending=['token'=>bin2hex(random_bytes(16)),'actor'=>$this->actor,'expires'=>time()+3600,'phase'=>$mode==='internal'?'probe':'copy','source'=>$source,'destination'=>$destination,'mode'=>$mode,'encrypt'=>$encrypted,'old_encrypt'=>!empty($params['encrypt_storage']),'zero'=>filter_var($options['zero']??false,FILTER_VALIDATE_BOOLEAN),'days'=>max(1,min(30,(int)($options['days']??1))),'keep_job'=>filter_var($options['keep_job']??false,FILTER_VALIDATE_BOOLEAN),'keep_rollback'=>filter_var($options['keep_rollback']??false,FILTER_VALIDATE_BOOLEAN),'remove_media'=>filter_var($options['remove_media']??false,FILTER_VALIDATE_BOOLEAN),'previous_setup'=>$params['setup_completed']??true,'destination_created'=>$destinationCreated,'created'=>[],'cursor'=>0,'files'=>$this->files($source)];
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
            if($pending['phase']==='cleanup'){
                if($pending['cursor']<count($pending['files'])){$source=$pending['source'].'/'.$pending['files'][$pending['cursor']];if($pending['source']!==$pending['destination']&&is_file($source)&&!EncryptedFiles::remove($source))throw new \RuntimeException('Could not remove the verified old copy. Resume storage cleanup.');$pending['cursor']++;$row['params']['storage_pending']=$pending;$this->save($row);return $this->pendingPublic($pending);}
                $row['params']['setup_completed']=true;unset($row['params']['storage_pending']);$this->save($row);return ['phase'=>'complete','path'=>$pending['destination'],'settings'=>(new AppSettings($this->db))->get()];
            }
            if($pending['cursor']<count($pending['files'])){$relative=$pending['files'][$pending['cursor']];$source=$pending['source'].'/'.$relative;$target=$pending['destination'].'/'.$relative;
                if(!is_file($source)||is_link($source))throw new \RuntimeException('A source file changed during migration. Stop setup and retry.');
                if(!is_dir(dirname($target))&&!mkdir(dirname($target),0700,true))throw new \RuntimeException('Could not create the new image collection.');
                EncryptedFiles::configure($pending['source'],$pending['old_encrypt']);$plain=EncryptedFiles::file($source);$hash=hash_file('sha256',$plain);
                if(is_link($target))throw new \RuntimeException('Invalid storage copy destination.');if(is_file($target)&&$source!==$target){EncryptedFiles::release();EncryptedFiles::configure($pending['destination'],$pending['encrypt']);$existing=EncryptedFiles::file($target);if(!hash_equals($hash,hash_file('sha256',$existing)))throw new \RuntimeException('The destination contains a different file. Neither copy was overwritten.');EncryptedFiles::release();}elseif($source!==$target){EncryptedFiles::copyInto($plain,$target,$pending['encrypt']);$pending['created'][]=$relative;EncryptedFiles::release();}
                EncryptedFiles::configure($pending['destination'],$pending['encrypt']);$copy=EncryptedFiles::file($target);if(!hash_equals($hash,hash_file('sha256',$copy)))throw new \RuntimeException('Storage copy checksum mismatch. The original was preserved.');EncryptedFiles::release();
                $pending['cursor']++;$row['params']['storage_pending']=$pending;$this->save($row);return $this->pendingPublic($pending);
            }
            $row['params']=array_replace($row['params'],['storage_path'=>$pending['destination'],'storage_mode'=>$pending['mode'],'encrypt_storage'=>$pending['encrypt'],'zero_retention'=>$pending['zero'],'retention_days'=>$pending['days'],'default_keep_job'=>$pending['zero']?false:($pending['keep_job']||$pending['keep_rollback']),'default_keep_rollback'=>$pending['zero']?false:$pending['keep_rollback'],'default_remove_media'=>$pending['remove_media'],'setup_completed'=>false,'storage_generation'=>bin2hex(random_bytes(8))]);
            if($pending['zero']&&!in_array($row['params']['log_level']??'normal',['off','normal'],true))$row['params']['log_level']='normal';
            $pending['phase']='cleanup';$pending['cursor']=0;$row['params']['storage_pending']=$pending;$this->save($row);return $this->pendingPublic($pending);
        });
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
            $row['params']['setup_completed']=$pending['previous_setup'];unset($row['params']['storage_pending']);$this->save($row);
            if(isset($pending['probe'])&&is_file($pending['destination'].'/'.$pending['probe']))unlink($pending['destination'].'/'.$pending['probe']);
            if($pending['destination']!==$pending['source'])foreach(($pending['created']??[]) as $relative){$target=$pending['destination'].'/'.$relative;if(is_file($target))EncryptedFiles::remove($target);}
            if($pending['destination']!==$pending['source']&&!empty($pending['destination_created']))$this->removeEmptyCandidate($pending['destination']);
            return ['stopped'=>true,'settings'=>(new AppSettings($this->db))->get()];
        });
    }
}
