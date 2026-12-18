<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Bounded startup housekeeping; never touches listings or media storage. */
class MaintenanceService
{
    public function __construct(private Database $db,private int $user){}
    public static function sourceRequired(Database $db,string $id):bool
    {
        $map=[];foreach($db->rows('SELECT id,status,settings,meta FROM '.$db->table('listingbridge_jobs')) as $job){$job['settings']=json_decode($job['settings'],true)?:[];$job['meta']=json_decode($job['meta'],true)?:[];$map[$job['id']]=$job;}
        foreach($map as $job){$live=(!in_array($job['status'],['archived','cancelled'],true)&&($job['meta']['transfer_bundle']['active_until']??0)>time())||!in_array($job['status'],['finished','archived','cancelled'],true)||(!in_array($job['status'],['archived','cancelled'],true)&&(!empty($job['settings']['save_job'])||!empty($job['settings']['keep_rollback'])));if(!$live)continue;$seen=[];while(!empty($job['meta']['repeat_of'])){$parent=$job['meta']['repeat_of'];if($parent===$id)return true;if(isset($seen[$parent])||!isset($map[$parent]))break;$seen[$parent]=true;$job=$map[$parent];}}
        return false;
    }
    public function run(string $mode='garbage',bool $confirmed=false):array
    {
        $settings=(new AppSettings($this->db))->get();
        if(!$settings['setup_completed'])return ['jobs'=>0,'rows'=>0,'files'=>0,'bytes'=>0,'more'=>false];
        $retention=RetentionPolicy::seconds($settings['retention_mode'],$settings['retention_days']);
        if(!in_array($mode,['garbage','jobs','all'],true))throw new \RuntimeException('Invalid cleanup mode.',400);
        if($mode!=='garbage'&&!$confirmed)throw new \RuntimeException('Explicit cleanup confirmation is required.',400);
        return $this->db->withLock(function()use($mode,$retention){
            if($mode!=='garbage'){
                // Cancel every job before deleting recovery data, so other tabs cannot resume it.
                $this->db->exec("UPDATE ".$this->db->table('listingbridge_jobs')." SET status='cancelled'");
            }
            $stale=EncryptedFiles::sweepTemporary();$report=['jobs'=>0,'rows'=>0,'files'=>$stale['files'],'bytes'=>$stale['bytes'],'more'=>false];$started=microtime(true);
            $jobs=$this->db->rows('SELECT id,user_id,status,format,settings,meta,modified FROM '.$this->db->table('listingbridge_jobs').' ORDER BY modified,id');$map=[];$protected=[];
            foreach($jobs as $job){$job['settings']=json_decode($job['settings'],true)?:[];$job['meta']=json_decode($job['meta'],true)?:[];$map[$job['id']]=$job;}
            foreach($map as $job){
                $live=(!in_array($job['status'],['archived','cancelled'],true)&&($job['meta']['transfer_bundle']['active_until']??0)>time())||!in_array($job['status'],['finished','finished_errors','archived','cancelled'],true)||(!in_array($job['status'],['archived','cancelled'],true)&&(!empty($job['settings']['save_job'])||!empty($job['settings']['keep_rollback'])))||$job['status']==='finished_errors';
                if(!$live)continue;$seen=[];while(!empty($job['meta']['repeat_of'])){$parent=$job['meta']['repeat_of'];if(isset($seen[$parent]))break;$seen[$parent]=true;$protected[$parent]=true;if(!isset($map[$parent]))break;$job=$map[$parent];}
            }
            foreach($map as $id=>$job){
                if($mode==='garbage'&&$this->user!==0&&(int)$job['user_id']!==$this->user)continue;
                if(!in_array($job['status'],['archived','cancelled'],true)&&($job['meta']['transfer_bundle']['active_until']??0)>time())continue;
                $expired=$job['status']==='uploading'&&strtotime($job['modified'].' UTC')<time()-$retention;
                // Startup housekeeping may sweep legacy completed jobs without retention metadata at once;
                // scheduled cleanup always applies the grace lifetime to fresh completed jobs.
                $legacyFinished=$this->user!==0&&$job['status']==='finished'&&!isset($job['settings']['retention_mode'])&&empty($job['settings']['zero_retention'])&&!array_key_exists('retention_days',$job['settings'])&&empty($job['settings']['default_keep_job'])&&empty($job['settings']['default_keep_rollback'])&&empty($job['settings']['save_job'])&&empty($job['settings']['keep_rollback'])&&empty($job['meta']['transfer_bundle']['active_until']);
                $eligible=in_array($job['status'],['archived','cancelled'],true)||$expired||$legacyFinished||RetentionPolicy::expired($job,time(),(int)($retention/86400));
                if(!$eligible||($job['status']==='archived'&&isset($protected[$id])&&!empty($job['meta']['housekeeping_complete'])))continue;
                if($job['status']==='finished_errors'&&$mode==='garbage'){
                    // Keep recovery records for writes that may have partially reached Joomla.
                    $partial=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)
                        ." AND status IN ('creating','incomplete','import_error') AND (article_id>0 OR JSON_UNQUOTE(JSON_EXTRACT(payload,'$.update_started'))='true')");
                    if($partial)continue;
                }
                if(in_array($job['status'],['finished','finished_errors'],true)){
                    // Prevent a second tab from resuming or rolling back a partly cleaned job.
                    $job['settings']['cleanup_finalized']=true;
                    $this->db->update('listingbridge_jobs',['status'=>'archived','settings'=>ImportService::json($job['settings'])],'id='.$this->db->q($id));
                    $job['status']='archived';
                }
                $rows=$this->db->rows('SELECT id FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' ORDER BY id LIMIT 100');
                foreach($rows as $row){$this->db->exec('DELETE FROM '.$this->db->table('listingbridge_rows').' WHERE id='.(int)$row['id'].' AND job_id='.$this->db->q($id));$report['rows']++;}
                if(count($rows)===100){$report['more']=true;return $report;}
                $files=PrivateFiles::purge($id,isset($protected[$id])?$job['format']:null);$report['files']+=$files['files'];$report['bytes']+=$files['bytes'];
                if(!empty($files['pending'])){$report['more']=true;return $report;}
                if($files['errors']){$report['errors']=$files['errors'];return $report;}
                $this->db->exec('DELETE FROM '.$this->db->table('listingbridge_keys').' WHERE job_id='.$this->db->q($id).' AND article_id=0');
                $this->db->update('listingbridge_keys',['status'=>'created'],'job_id='.$this->db->q($id)." AND article_id>0 AND status<>'rolled_back'");
                if(isset($protected[$id])){$this->db->update('listingbridge_jobs',['status'=>'archived','filename'=>'','headers'=>'[]','settings'=>'{}','meta'=>ImportService::json(array_intersect_key($job['meta'],array_flip(['repeat_of','delimiter','prep','sheets','styles','date1904','source_size']))+['housekeeping_complete'=>true]),'total'=>0],'id='.$this->db->q($id));}
                else{$this->db->exec('DELETE FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($id));unset($map[$id]);}
                $report['jobs']++;if($report['jobs']>=10||microtime(true)-$started>2){$report['more']=true;return $report;}
            }
            // Sweep only exact known filenames, after a grace period and a fresh DB check.
            $dir=PrivateFiles::directory();$seenFiles=0;
            foreach(scandir($dir)?:[] as $name){
                if(microtime(true)-$started>3){$report['more']=true;break;}
                if(preg_match('/^([a-f0-9]{32})\.(?:media|bundle)$/D',$name,$collection)&&is_dir($dir.'/'.$name)&&!is_link($dir.'/'.$name)&&!$this->db->value('SELECT id FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($collection[1]))){$files=PrivateFiles::purge($collection[1]);$report['files']+=$files['files'];$report['bytes']+=$files['bytes'];if($files['errors']){$report['errors']=$files['errors'];return $report;}if(!empty($files['pending'])){$report['more']=true;return $report;}continue;}
                if(preg_match('/^(?:[a-f0-9]{32}\.[a-z.]+|listingbridge-(?:[a-f0-9]{16}-)?debug\.jsonl)\.[a-f0-9]{16}\.crypto$/D',$name)&&is_file($dir.'/'.$name)&&!is_link($dir.'/'.$name)&&filemtime($dir.'/'.$name)<time()-86400){$size=filesize($dir.'/'.$name);if(EncryptedFiles::remove($dir.'/'.$name)){$report['files']++;$report['bytes']+=$size;}continue;}
                if($mode!=='garbage'&&preg_match('/^([a-f0-9]{32})\.(media|bundle)$/D',$name,$parts)&&is_dir($dir.'/'.$name)&&!is_link($dir.'/'.$name)){
                    if($this->db->value('SELECT id FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($parts[1])))continue;
                    $chunk=PrivateFiles::purgeCollection($parts[1],$parts[2]);
                    $report['files']+=$chunk['files'];$report['bytes']+=$chunk['bytes'];
                    if($chunk['errors']){$report['errors']=$chunk['errors'];return $report;}
                    if(!empty($chunk['pending'])){$report['more']=true;return $report;}
                    continue;
                }
                if(!preg_match('/^([a-f0-9]{32})\.(csv|xlsx|sheet\.xml|strings\.xml|strings\.bin|strings\.idx|zip)$/D',$name,$m))continue;
                $path=$dir.'/'.$name;if(is_link($path)||!is_file($path)||($mode==='garbage'&&filemtime($path)>time()-$retention))continue;
                if($this->db->value('SELECT id FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($m[1])))continue;
                $bytes=filesize($path);if(EncryptedFiles::remove($path)){$report['files']++;$report['bytes']+=$bytes;}else{$report['errors'][]='Could not remove stale temporary file.';return $report;}if(++$seenFiles>=100){$report['more']=true;break;}
            }
            if(!is_file($dir.'/listingbridge-purge-active.json'))foreach(scandir($dir)?:[] as $name){
                $path=$dir.'/'.$name;if(is_link($path)||!is_file($path)||($mode==='garbage'&&filemtime($path)>time()-$retention))continue;
                if(preg_match('/^(?:[a-f0-9]{32}\.purge\.json|listingbridge-purge-active\.json)(?:\.bak)?\.[a-f0-9]{16}\.tmp$/D',$name)){$size=(int)filesize($path);if(EncryptedFiles::remove($path)){$report['files']++;$report['bytes']+=$size;}continue;}
                if(str_ends_with($name,'.bak')&&!is_file(substr($path,0,-4))){
                    $backup=json_decode(file_get_contents(EncryptedFiles::file($path)),true);$known=$name==='listingbridge-purge-active.json.bak'||preg_match('/^[a-f0-9]{32}\.purge\.json\.bak$/D',$name);
                    if($known&&($name==='listingbridge-purge-active.json.bak'||in_array($backup['phase']??'',($mode==='garbage'?['complete','stopped']:['preview','complete','stopped']),true))){$size=(int)filesize($path);if(EncryptedFiles::remove($path)){$report['files']++;$report['bytes']+=$size;}}continue;
                }
                if(!preg_match('/^[a-f0-9]{32}\.purge\.json$/D',$name))continue;$state=json_decode(file_get_contents(EncryptedFiles::file($path)),true);
                if(!is_array($state)||!in_array($state['phase']??'',($mode==='garbage'?['complete','stopped']:['preview','complete','stopped']),true))continue;
                foreach([$path,$path.'.bak'] as $stateFile)if(is_file($stateFile)&&!is_link($stateFile)){$size=(int)filesize($stateFile);if(EncryptedFiles::remove($stateFile)){$report['files']++;$report['bytes']+=$size;}}
            }
            $level=(new AppSettings($this->db))->get()['log_level'];
            if($mode!=='all'&&$level!=='progressive')foreach(DebugLog::files() as $path){
                $name=basename($path);$system=$name===DebugLog::systemName()||$name==='listingbridge-debug.jsonl';$id=substr($name,0,32);
                $job=$map[$id]??null;if($level!=='off'&&!$system&&$job&&!in_array($job['status'],['finished','archived','cancelled'],true))continue;
                $handle=fopen(EncryptedFiles::file($path),'r+b');if(!$handle)continue;
                try{if(flock($handle,LOCK_EX|LOCK_NB)){$size=(int)fstat($handle)['size'];if(ftruncate($handle,0))$report['bytes']+=$size;flock($handle,LOCK_UN);}}finally{fclose($handle);}
                clearstatcache(true,$path);if(is_file($path)&&filesize($path)===0&&!is_link($path)&&EncryptedFiles::remove($path))$report['files']++;
            }
            if($mode==='all'){
                foreach(['rows','keys','profiles'] as $table){
                    $key=$table==='keys'?'fingerprint':'id';
                    $ids=$this->db->rows('SELECT '.$key.' FROM '.$this->db->table('listingbridge_'.$table).' ORDER BY '.$key.' LIMIT 100');
                    foreach($ids as $row){$this->db->exec('DELETE FROM '.$this->db->table('listingbridge_'.$table).' WHERE '.$key.'='.$this->db->q((string)$row[$key]));$report['rows']++;}
                    if(count($ids)===100){$report['more']=true;return $report;}
                }
                foreach(DebugLog::files() as $log){
                    $bytes=(int)filesize($log);
                    if(!EncryptedFiles::remove($log)){$report['errors'][]='Could not remove the debug log.';return $report;}
                    $report['files']++;$report['bytes']+=$bytes;
                }
            }
            return $report;
        });
    }
}
