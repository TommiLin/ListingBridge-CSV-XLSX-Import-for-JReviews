<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Read-only storage inventory; logical database bytes are not physical disk savings. */
class StorageService
{
    public function __construct(private Database $db){}
    public function inspect():array
    {
        $groups=[];foreach(['sources','temporary','logs','state','images','database'] as $key)$groups[$key]=['bytes'=>0,'count'=>0];$incomplete=false;$started=microtime(true);
        $dir=PrivateFiles::directory(false);
        if(is_dir($dir))foreach(scandir($dir)?:[] as $name){if(in_array($name,['.htaccess','web.config','index.php','index.html','storage.crypto.lock'],true))continue;$path=$dir.'/'.$name;if(is_dir($path)&&!is_link($path)&&preg_match('/^[a-f0-9]{32}\.(?:media|bundle)$/D',$name)){foreach(new \FilesystemIterator($path,\FilesystemIterator::SKIP_DOTS) as $image)if($image->isFile()&&!$image->isLink()){$groups['sources']['bytes']+=$image->getSize();$groups['sources']['count']++;}continue;}if(!is_file($path)||is_link($path))continue;
            $key=preg_match('/^[a-f0-9]{32}\.(csv|xlsx)$/D',$name)?'sources':(str_ends_with($name,'.jsonl')?'logs':(str_contains($name,'purge')?'state':'temporary'));
            $groups[$key]['count']++;$groups[$key]['bytes']+=(int)filesize($path);
        }
        if(defined('JPATH_SITE')){
            $root=JPATH_SITE.'/images/listingbridge';
            if(is_dir($root)&&!is_link(JPATH_SITE.'/images')&&!is_link($root)){
                $walk=function($path)use(&$walk,&$groups,&$incomplete,$started){foreach(new \FilesystemIterator($path,\FilesystemIterator::SKIP_DOTS) as $item){if(microtime(true)-$started>2||$groups['images']['count']>=50000){$incomplete=true;return;}if($item->isLink())continue;if($item->isDir())$walk($item->getPathname());elseif($item->isFile()){$groups['images']['count']++;$groups['images']['bytes']+=$item->getSize();}if($incomplete)return;}};
                $walk($root);
            }
        }
        $database=[];
        foreach(['jobs'=>['filename','headers','settings','meta'],'rows'=>['raw_data','payload','message'],'keys'=>['fingerprint','marker'],'profiles'=>['title','settings','headers']] as $table=>$columns){
            $sum=implode('+',array_map(static fn($column)=>'COALESCE(OCTET_LENGTH(`'.$column.'`),0)',$columns));$row=$this->db->row('SELECT COUNT(*) AS records,COALESCE(SUM('.$sum.'),0) AS bytes FROM '.$this->db->table('listingbridge_'.$table));
            $database[$table]=['count'=>(int)($row['records']??0),'bytes'=>(int)($row['bytes']??0)];$groups['database']['count']+=$database[$table]['count'];$groups['database']['bytes']+=$database[$table]['bytes'];
        }
        $physical=null;try{$names=array_map(fn($name)=>$this->db->q($this->db->driver->getPrefix().'listingbridge_'.$name),['jobs','rows','keys','profiles']);$tables=$this->db->rows('SHOW TABLE STATUS WHERE Name IN ('.implode(',',$names).')');if($tables){$physical=0;foreach($tables as $table)$physical+=(int)($table['Data_length']??0)+(int)($table['Index_length']??0);}}catch(\Throwable $ignored){}
        $scheduled=null;try{$scheduled=$this->db->row('SELECT id,state,last_execution,next_execution,last_exit_code FROM '.$this->db->table('scheduler_tasks')." WHERE type='listingbridge.cleanup' ORDER BY id LIMIT 1");if($scheduled)$scheduled['plugin_enabled']=(bool)$this->db->value('SELECT enabled FROM '.$this->db->table('extensions')." WHERE type='plugin' AND folder='task' AND element='listingbridge'");}catch(\Throwable $ignored){}
        return ['scheduled_cleanup'=>$scheduled,'storage_path'=>$dir,'groups'=>$groups,'database'=>$database,'database_allocated_bytes'=>$physical,'total_bytes'=>array_sum(array_column($groups,'bytes')),'incomplete'=>$incomplete,'measured_at'=>gmdate('c'),'media_scope'=>'Only images/listingbridge; external and native JReviews storage are not included.'];
    }
}
