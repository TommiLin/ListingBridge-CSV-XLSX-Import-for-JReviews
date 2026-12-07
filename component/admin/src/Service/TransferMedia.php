<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

/** Collect and snapshot every mapped image before producing an offline transfer ZIP. */
class TransferMedia
{
    public function __construct(private Database $db,private ?ImageDownloader $decoder=null,private ?JReviewsMediaAdapter $jreviews=null){$this->decoder??=new ImageDownloader;$this->jreviews??=new JReviewsMediaAdapter;}
    private function progress(array $state):array{return ['phase'=>$state['phase'],'done'=>$state['done'],'total'=>count($state['refs']),'ready'=>$state['phase']==='ready','bytes'=>$state['bytes']];}
    private function save(array $job,array $state):array
    {
        $state['active_until']=time()+3600;$meta=$job['meta'];$meta['transfer_bundle']=$state;$json=ImportService::json($meta);if(strlen($json)>16*1024*1024)throw new \RuntimeException('Transfer media index exceeds 16 MiB.');$this->db->update('rateworkimport_jobs',['meta'=>$json],'id='.$this->db->q($job['id']));return $this->progress($state);
    }
    public function prepare(array $job):array
    {
        $state=$job['meta']['transfer_bundle']??null;
        if(!$state||($state['revision']??-1)!==(int)$job['revision'])$state=['revision'=>(int)$job['revision'],'phase'=>'reset','cursor'=>0,'refs'=>[],'files'=>[],'done'=>0,'bytes'=>0];
        if($state['phase']==='reset'){$clean=PrivateFiles::purgeCollection($job['id'],'bundle');if($clean['errors'])throw new \RuntimeException(implode('; ',$clean['errors']));if(!empty($clean['pending']))return $this->save($job,$state);$state['phase']='collect';}
        if($state['phase']==='collect'){
            $rows=$this->db->rows('SELECT id,raw_data,payload,article_id FROM '.$this->db->table('rateworkimport_rows').' WHERE job_id='.$this->db->q($job['id']).' AND id>'.(int)$state['cursor'].' ORDER BY id LIMIT 100');
            foreach($rows as $row){$state['cursor']=(int)$row['id'];$raw=json_decode($row['raw_data'],true,64,JSON_THROW_ON_ERROR);$values=array_replace($job['settings']['defaults']??[],RowPlanner::mappedValues($raw,$job['settings']));$plan=json_decode($row['payload'],true)?:[];
                foreach(MediaPlanner::TARGETS as $target)foreach(MediaPlanner::references((string)($values[$target]??''),$target) as $reference){
                    if(isset($state['refs'][$reference]))continue;if(count($state['refs'])>=LocalImages::MAX_FILES)throw new \RuntimeException('Transfer supports up to 5000 unique images.');
                    $cached=[];foreach($plan['media']??$plan['cleanup_summary']['media']??[] as $item)if($item['target']===$target&&(($item['url']??'')===$reference||($item['original_url']??'')===$reference||($item['local']['filename']??'')===$reference)){$cached=$item['result']??[];break;}
                    $state['refs'][$reference]=['cached'=>$cached,'article_id'=>(int)$row['article_id']];
                }
            }
            if(count($rows)<100)$state['phase']=$state['refs']?'download':'ready';return $this->save($job,$state);
        }
        if($state['phase']==='download'){
            $references=array_keys($state['refs']);$reference=$references[$state['done']];try{$file=$this->load($reference,$state['refs'][$reference],$job['settings']);}catch(\Throwable $error){throw new \RuntimeException('Transfer image '.DebugLog::clean($reference,300).': '.$error->getMessage(),0,$error);}
            try{
                $size=(int)$file['size'];if($state['bytes']+$size>LocalImages::MAX_TOTAL)throw new \RuntimeException('Transfer images exceed 500 MiB.');
                $name=hash('sha256',$reference).'.'.$file['extension'];$folder=LocalImages::folder('bundle',$job['id'],true);$path=$folder.'/'.$name;
                if(is_link($path)||!copy($file['path'],$path))throw new \RuntimeException('Could not snapshot transfer image.');@chmod($path,0600);
                $state['files'][]=['reference'=>$reference,'filename'=>$name,'sha256'=>hash_file('sha256',$path),'bytes'=>$size];$state['bytes']+=$size;$state['done']++;if($state['done']===count($references))$state['phase']='ready';
            }finally{if(is_resource($file['handle']))fclose($file['handle']);}
            return $this->save($job,$state);
        }
        if($state['phase']==='ready'){try{$this->ready($job);}catch(\RuntimeException $error){$state=['revision'=>(int)$job['revision'],'phase'=>'reset','cursor'=>0,'refs'=>[],'files'=>[],'done'=>0,'bytes'=>0];return $this->save($job,$state);}}
        return $this->progress($state);
    }
    private function load(string $reference,array $info,array $settings):array
    {
        $cached=$info['cached'];$relative=$cached['path']??'';
        if(defined('JPATH_SITE')&&str_starts_with($relative,'images/rateworkimport/')&&is_file(JPATH_SITE.'/'.$relative)){$local=LocalImages::describe('server',dirname($relative),basename($relative));return $this->decoder->local(LocalImages::path($local),$local['sha256']);}
        if(!empty($cached['media_id'])&&!empty($info['article_id'])){$file=$this->jreviews->exportOriginal((int)$cached['media_id'],(int)$info['article_id'],$this->decoder);if($file)return $file;}
        $source=$settings['media_source']??'url';if($source==='url')return $this->decoder->download($reference);
        $name=$settings['media_bundle_map'][$reference]??$reference;$folder=$source==='upload'?$settings['media_upload_id']:($settings['media_folder']??'');$local=LocalImages::describe($source,$folder,$name);return $this->decoder->local(LocalImages::path($local),$local['sha256']);
    }
    public function ready(array $job):array
    {
        $state=$job['meta']['transfer_bundle']??null;if(!$state||$state['phase']!=='ready'||(int)$state['revision']!==(int)$job['revision'])throw new \RuntimeException('Prepare the transfer images before downloading the package.',409);
        $files=[];foreach($state['files'] as $file){$path=LocalImages::path(['source'=>'bundle','folder'=>$job['id'],'filename'=>$file['filename']]);if(!hash_equals($file['sha256'],hash_file('sha256',$path)))throw new \RuntimeException('Transfer image snapshot changed. Rebuild the transfer package.');$files[]=$file+['path'=>$path];}return $files;
    }
}
