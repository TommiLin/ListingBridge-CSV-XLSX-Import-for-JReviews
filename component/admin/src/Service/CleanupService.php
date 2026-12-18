<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
/** Explicit, resumable end-of-import cleanup. Published content is never deleted. */
class CleanupService
{
    private $summarize;
    public function __construct(private Database $db,private int $user,?callable $summarize=null,private ?JReviewsMediaAdapter $media=null)
    {
        $this->summarize=$summarize;$this->media??=new JReviewsMediaAdapter;
    }
    public static function contentReferences(Database $db,string $path): bool
    {
        if($path==='')return true;
        $variants=self::referenceNeedles($path);
        $where=[];foreach($variants as $variant)$where[]='LOCATE('.$db->q($variant).",CONCAT_WS(' ',images,introtext,fulltext))>0";
        return (bool)$db->value('SELECT id FROM '.$db->table('content').' WHERE '.implode(' OR ',$where).' LIMIT 1');
    }
    private static function referenceNeedles(string $path): array
    {
        $variants=[$path,rawurlencode($path),implode('/',array_map('rawurlencode',explode('/',$path))),htmlspecialchars($path,ENT_QUOTES|ENT_HTML5,'UTF-8')];
        foreach($variants as $variant){$variants[]=str_replace('/','\\/',$variant);$variants[]=trim(json_encode($variant,JSON_UNESCAPED_SLASHES),'"');}
        return array_unique($variants);
    }
    private function protectedFile(string $jobId,string $path): bool
    {
        $where=[];foreach(self::referenceNeedles($path) as $needle)$where[]='LOCATE('.$this->db->q($needle).',r.payload)>0';
        return (bool)$this->db->value('SELECT r.id FROM '.$this->db->table('listingbridge_rows').' r JOIN '.$this->db->table('listingbridge_jobs').' j ON j.id=r.job_id WHERE r.job_id<>'.$this->db->q($jobId)." AND j.status NOT IN ('archived','cancelled') AND (".implode(' OR ',$where).') LIMIT 1');
    }
    public static function candidates(array $plan,int $articleId): array
    {
        $result=[];
        foreach($plan['media']??[] as $item){
            $mediaId=(int)($item['result']['media_id']??0);
            if($mediaId>0&&$articleId>0)$result[$mediaId]=['media_id'=>$mediaId,'listing_id'=>$articleId,'marker'=>MediaPlanner::importMarker($articleId,$item),'original_path'=>$item['result']['path']??null]+($item['result']['storage']??[]);
        }
        $before=array_column($plan['undo']['before']['media']??[],null,'media_id');
        foreach($plan['undo']['after']['media']??[] as $after){
            $id=(int)$after['media_id'];
            if(isset($before[$id])&&(int)$before[$id]['published']!==0&&(int)$after['published']===0)$result[$id]=['media_id'=>$id,'listing_id'=>$articleId]+array_intersect_key($after,array_flip(['filename','rel_path','file_extension','metadata_hash']));
        }
        return $result;
    }
    private function protectedMedia(string $jobId,int $mediaId,array $plan,bool $keepRollback): bool
    {
        if($keepRollback)return true;
        $rows=$this->db->rows('SELECT r.payload FROM '.$this->db->table('listingbridge_rows').' r JOIN '.$this->db->table('listingbridge_jobs').' j ON j.id=r.job_id WHERE r.job_id<>'.$this->db->q($jobId)." AND j.status NOT IN ('cancelled','archived') AND (LOCATE(".$this->db->q('"media_id":'.$mediaId).',r.payload)>0 OR LOCATE('.$this->db->q('"media_id": '.$mediaId).',r.payload)>0)');
        foreach($rows as $row){$payload=json_decode($row['payload'],true)?:[];if(self::containsMediaId($payload,$mediaId))return true;}
        return false;
    }
    private static function containsMediaId(array $data,int $id): bool
    {
        foreach($data as $key=>$value){if($key==='media_id'&&(int)$value===$id)return true;if(is_array($value)&&self::containsMediaId($value,$id))return true;}return false;
    }
    private function removeJoomlaOrphans(string $jobId,array $plan,int $articleId,array &$report): void
    {
        if(!defined('JPATH_SITE')||$articleId<1)return;
        foreach(['images/listingbridge',rtrim(LegacyMigration::mediaRoot(),'/')] as $mediaRoot)$this->removeJoomlaOrphansInRoot($jobId,$plan,$articleId,$report,$mediaRoot);
    }
    private function removeJoomlaOrphansInRoot(string $jobId,array $plan,int $articleId,array &$report,string $mediaRoot): void
    {
        $logicalRoot=rtrim(JPATH_SITE,'/\\').'/'.$mediaRoot;if(is_link(JPATH_SITE.'/images')||is_link($logicalRoot))return;$root=realpath($logicalRoot);if(!$root)return;
        foreach($plan['media']??[] as $item){
            if(!str_starts_with($item['target']??'','media_joomla_'))continue;
            $stem=str_replace('images/listingbridge/',$mediaRoot.'/',MediaPlanner::stem($articleId,$item));$paths=array_filter([$item['result']['path']??null,$item['before']??null]);
            foreach(['jpg','png','webp'] as $ext)$paths[]=$stem.'.'.$ext;
            foreach(array_unique($paths) as $relative){
                if(!preg_match('~^'.preg_quote($mediaRoot,'~').'/'.preg_quote((string)$articleId,'~').'/[a-f0-9]{64}(?:/[^/\\\\]+)?\.(jpg|png|webp)$~uD',$relative))continue;
                $path=JPATH_SITE.'/'.$relative;if(!is_file($path))continue;
                $real=realpath($path);if(!$real||!str_starts_with(str_replace('\\','/',$real),rtrim(str_replace('\\','/',$root),'/').'/')||is_link($path))continue;
                if(self::contentReferences($this->db,$relative)||$this->protectedFile($jobId,$relative))continue;
                $symlink=false;for($walk=dirname($path);; $walk=dirname($walk)){if(is_link($walk)){$symlink=true;break;}if($walk===$logicalRoot||dirname($walk)===$walk)break;}if($symlink)continue;
                $size=(int)filesize($path);if(!@unlink($path))throw new \RuntimeException('Could not remove unused Joomla image: '.$relative);
                $report['files']++;$report['bytes']+=$size;
                for($dir=dirname($path);$dir!==$root&&str_starts_with(str_replace('\\','/',$dir),rtrim(str_replace('\\','/',$root),'/').'/');$dir=dirname($dir)){if(is_link($dir)||!@rmdir($dir))break;}
            }
        }
    }
    public function run(string $id,bool $keepJob=false,bool $keepRollback=false,bool $removeMedia=false,bool $stopUnfinished=false): array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \RuntimeException('Invalid job identifier.',400);
        return $this->db->withLock(function()use($id,$keepJob,$keepRollback,$removeMedia,$stopUnfinished){
            $job=$this->db->row('SELECT * FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($id).' AND user_id='.$this->user);
            if(!$job)throw new \RuntimeException('Job not found.',404);
            $job['meta']=json_decode($job['meta'],true)?:[];$job['settings']=json_decode($job['settings'],true)?:[];
            if(RetentionPolicy::mode($job['settings'])==='immediate'){$keepJob=false;$keepRollback=false;}
            if(isset($job['meta']['cleanup_complete']))return ['done'=>true,'retained'=>$job['status']!=='archived','report'=>$job['meta']['cleanup_complete']];
            if(!in_array($job['status'],['finished','finished_errors','cleaning'],true)&&!($stopUnfinished&&$job['status']==='validated'&&(isset($job['meta']['run_scope'])||!empty($job['meta']['import_started']))))throw new \RuntimeException('Finish or explicitly stop the job before cleanup.',409);
            $state=$job['meta']['final_cleanup']??['previous_status'=>$job['status']==='validated'?'finished':$job['status'],'options'=>['keep_job'=>$keepJob||$keepRollback,'keep_rollback'=>$keepRollback,'remove_media'=>$removeMedia],'cursor'=>0,'media_done'=>[],'report'=>['files'=>0,'bytes'=>0,'media'=>0,'rows'=>0,'protected_media'=>0,'source_retained'=>false]];
            $options=$state['options'];$report=$state['report'];$errors=[];$started=microtime(true);$operations=0;
            $persist=function()use(&$job,&$state,&$report,$id){$state['report']=$report;$job['meta']['final_cleanup']=$state;$this->db->update('listingbridge_jobs',['status'=>'cleaning','meta'=>ImportService::json($job['meta']),'modified'=>gmdate('Y-m-d H:i:s')],'id='.$this->db->q($id));};
            $persist();
            $rows=$this->db->rows('SELECT * FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.(int)$state['cursor'].' ORDER BY id LIMIT 20');
            foreach($rows as $row){
                $plan=json_decode($row['payload'],true)?:[];
                try{
                    if($options['remove_media'])foreach(self::candidates($plan,(int)$row['article_id']) as $mediaId=>$expected){
                        if(isset($state['media_done'][$mediaId]))continue;
                        if($this->protectedMedia($id,$mediaId,$plan,$options['keep_rollback'])){$report['protected_media']++;$state['media_done'][$mediaId]=true;$persist();continue;}
                        $result=$this->media->removeUnpublished($this->db,$expected);
                        if($result==='removed')$report['media']++;elseif($result==='protected')$report['protected_media']++;
                        $state['media_done'][$mediaId]=true;$operations++;$persist();
                        if($operations>=8||microtime(true)-$started>4)return ['done'=>false,'report'=>$report];
                    }
                    if($options['remove_media']&&!$options['keep_rollback'])$this->removeJoomlaOrphans($id,$plan,(int)$row['article_id'],$report);
                    if($options['keep_job']){
                        $data=[];
                        if(!$options['keep_rollback']){
                            $summary=$this->summarize?($this->summarize)($row,$job['settings']):['action'=>$plan['action']??'skip'];
                            $data['payload']=ImportService::json(['action'=>$plan['action']??'skip','cleanup_summary'=>$summary]);
                        }
                        if(in_array($row['status'],['creating','incomplete','import_error','valid','valid_update','action_required'],true))$data['status']='skipped';
                        if($data)$this->db->update('listingbridge_rows',$data,'id='.(int)$row['id']);
                    }else $this->db->exec('DELETE FROM '.$this->db->table('listingbridge_rows').' WHERE id='.(int)$row['id'].' AND job_id='.$this->db->q($id));
                    $report['rows']++;$state['cursor']=(int)$row['id'];$state['media_done']=[];$persist();
                }catch(\Throwable $error){$errors[]=$error->getMessage();$persist();return ['done'=>false,'report'=>$report,'errors'=>$errors];}
                if(microtime(true)-$started>4)return ['done'=>false,'report'=>$report];
            }
            if((int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.(int)$state['cursor']))return ['done'=>false,'report'=>$report];
            $dependent=MaintenanceService::sourceRequired($this->db,$id)?1:0;
            $keepSource=$options['keep_job']||$dependent>0;$files=PrivateFiles::purge($id,$keepSource?$job['format']:null);
            $report['files']+=$files['files'];$report['bytes']+=$files['bytes'];$report['source_retained']=$keepSource&&is_file(PrivateFiles::directory(false).'/'.$id.'.'.$job['format']);$persist();
            if(!empty($files['pending']))return ['done'=>false,'report'=>$report];
            if($files['errors']){$persist();return ['done'=>false,'report'=>$report,'errors'=>$files['errors']];}
            $this->db->exec('DELETE FROM '.$this->db->table('listingbridge_keys').' WHERE job_id='.$this->db->q($id).' AND article_id=0');
            $this->db->update('listingbridge_keys',['status'=>'created'],'job_id='.$this->db->q($id)." AND article_id>0 AND status<>'rolled_back'");
            $meta=$keepSource?$job['meta']:[];unset($meta['final_cleanup']);$meta['cleanup_complete']=$report;
            $settings=$options['keep_job']?$job['settings']:[];$settings['save_job']=$options['keep_job'];$settings['keep_rollback']=$options['keep_rollback'];$settings['cleanup_finalized']=true;
            $values=['status'=>$options['keep_job']?$state['previous_status']:'archived','settings'=>ImportService::json($settings),'meta'=>ImportService::json($meta),'modified'=>gmdate('Y-m-d H:i:s'),'revision'=>(int)$job['revision']+1];
            if(!$options['keep_job'])$values+=['filename'=>'','headers'=>'[]','total'=>0];
            $this->db->update('listingbridge_jobs',$values,'id='.$this->db->q($id));
            DebugLog::finish($id);
            return ['done'=>true,'retained'=>$options['keep_job'],'report'=>$report];
        });
    }
}
