<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Plans image operations without downloading files or changing the site. */
class MediaPlanner
{
    public const TARGETS=['media_jr_logo','media_jr_cover','media_jr_gallery','media_joomla_intro','media_joomla_full'];
    public const ACTIONS=['default','replace','append','replace_main','replace_all'];
    public const SNAPSHOT_COLUMNS='media_id,filename,rel_path,file_extension,media_function,main_media,published,approved';

    public static function functionFor(array $item): string
    {
        return $item['target']==='media_jr_gallery'||($item['policy']??'default')==='append'?'':substr($item['target'],9);
    }

    public static function jreviewsMarker(int $id,array $item): string
    {
        $target=$item['target'];
        if(($item['policy']??'default')==='append'&&$target!=='media_jr_gallery')$target.=':append';
        return self::key($id,$target,$item['url']);
    }

    public static function listingCondition(int $id): string
    {
        return "listing_id=".$id." AND extension='com_content' AND review_id=0";
    }

    public static function replacementCondition(string $scope): string
    {
        return match($scope){
            'main' => 'main_media=1',
            'all' => "(published<>0 OR main_media<>0 OR COALESCE(media_function,'')<>'')",
            'photos' => "media_type='photo' AND (published=1 OR main_media=1 OR COALESCE(media_function,'')<>'')",
        };
    }

    public static function importMarker(int $id,array $item): string
    {
        $marker=self::jreviewsMarker($id,$item);
        return isset($item['replacement_set'])?hash('sha256',$marker.":".$item['replacement_set']):$marker;
    }

    public static function filename(int $id,array $item): string
    {
        return MediaNamer::baseName($item['filename_mode'],$item['original_url']??$item['url'],$item['filename_title']??'',self::key($id,$item['target'],$item['url']));
    }

    public static function usesPolicy(array $item): bool
    {
        return ($item['policy']??'default')!=='default'||!empty($item['make_main']);
    }

    private array $bundleHistory=[];
    private array $bundlePhotos=[];
    public function __construct(private Database $db) {}
    public static function key(int $id,string $target,string $url): string { return hash('sha256',$id."\0".$target."\0".$url); }
    public static function markerSql(): string { return LegacyMigration::mediaMarkerSql(); }
    public static function stem(int $id,array $item): string
    {
        $key=self::key($id,$item['target'],$item['url']);$path='images/listingbridge/'.$id.'/'.$key;
        return isset($item['filename_mode'])?$path.'/'.MediaNamer::baseName($item['filename_mode'],$item['original_url']??$item['url'],$item['filename_title']??'',$key):$path;
    }
    public static function importedPath(int $id,array $item,string $path): bool
    {
        $base='images/listingbridge/'.$id.'/'.self::key($id,$item['target'],$item['url']);
        return (bool)preg_match('~^'.preg_quote($base,'~').'(?:/[^/\\\\]+)?\.(?:jpg|png|webp)$~D',$path)||(bool)preg_match('~^'.preg_quote(LegacyMigration::mediaRoot().$id.'/'.self::key($id,$item['target'],$item['url']),'~').'(?:/[^/\\\\]+)?\.(?:jpg|png|webp)$~D',$path);
    }
    public static function references(string $text,string $target):array
    {
        $text=trim($text);if($text==='')return [];
        try{$urls=str_starts_with($text,'[')?json_decode($text,true,32,JSON_THROW_ON_ERROR):preg_split('/\R/u',$text);}catch(\JsonException $error){throw new \RuntimeException('Invalid image JSON array.');}
        if(!is_array($urls)||!array_is_list($urls))throw new \RuntimeException('Images require a string or a JSON string array.');foreach($urls as $url)if(!is_string($url))throw new \RuntimeException('Image references must be strings.');
        $urls=array_values(array_unique(array_filter(array_map('trim',$urls),static fn($url)=>$url!=='')));if(count($urls)>($target==='media_jr_gallery'?10:1))throw new \RuntimeException('Use one image per single-image field or up to 10 gallery images.');return $urls;
    }
    /** Reuse a verified attached legacy image identity when the packaged bytes are unchanged. */
    private function previousBundleIdentity(int $id,string $target,string $reference,string $sha,array $images):?string
    {
        if($id<1)return null;
        $history=$this->bundleHistory[$id]??=$this->db->rows('SELECT payload FROM '.$this->db->table('listingbridge_rows').' WHERE article_id='.$id." AND status IN ('created','updated') ORDER BY id DESC LIMIT 20");
        foreach($history as $row){$plan=json_decode($row['payload'],true)?:[];
            foreach($plan['media']??[] as $done){
                if(($done['target']??'')!==$target||($done['original_url']??'')!==$reference||!preg_match('/^[a-f0-9]{64}$/D',$done['local']['sha256']??'')||($done['url']??'')==='')continue;
                $identity=hash_equals($done['local']['sha256'],$sha)?$done['url']:'local://bundle/'.rawurlencode($reference).'?sha256='.$sha;
                if(str_starts_with($target,'media_joomla_')){$slot=$target==='media_joomla_intro'?'image_intro':'image_fulltext';$path=$done['result']['path']??'';if($path!==''&&($images[$slot]??'')===$path&&defined('JPATH_SITE')&&is_file(JPATH_SITE.'/'.$path)&&self::importedPath($id,$done,$path))return $identity;}
                else{
                    $photos=$this->bundlePhotos[$id]??=$this->db->rows('SELECT media_id,filename,'.self::markerSql().' AS import_marker FROM '.$this->db->table('jreviews_media').' WHERE '.self::listingCondition($id)." AND media_type='photo' AND published=1 AND approved=1");
                    foreach($photos as $photo)if((int)$photo['media_id']===(int)($done['result']['media_id']??0)&&$photo['import_marker']===self::importMarker($id,$done)&&$photo['filename']===self::filename($id,$done))return $identity;
                }
            }
        }return null;
    }
    public function plan(array $data,int $id=0,string $filenameMode='keep',string $policy='default',bool $makeMain=false,string $rowMarker='',string $source='url',string $folder='',array $bundleMap=[]): array
    {
        $items=[];$images=[];$mainAssigned=false;
        $makeMain=$makeMain||$policy==='replace_main';
        $replacementScope=match($policy){'replace_all'=>'all','replace_main'=>'main',default=>null};
        if(!$id&&$replacementScope!==null)$policy='default';
        $replaceSet=$id>0&&$replacementScope!==null;
        $replacementPrepared=false;
        if($id && array_intersect_key($data,array_flip(self::TARGETS))) {
            $current=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
            $images=json_decode($current['images']??'{}',true) ?: [];
        }
        foreach(self::TARGETS as $target) {
            $text=trim((string)($data[$target]??''));if($text==='')continue;
            $urls=self::references($text,$target);
            foreach($urls as $index=>$url) {
                $local=null;if($source==='url')ImageDownloader::validateUrl($url);else{$reference=$url;$local=LocalImages::describe($source,$folder,$bundleMap[$url]??$url);if(isset($bundleMap[$reference])){if(preg_match('~^https?://~i',$reference)){ImageDownloader::validateUrl($reference);$url=$reference;}else $url='local://bundle/'.rawurlencode($reference).'?sha256='.$local['sha256'];}else $url='local://'.$source.'/'.rawurlencode($folder).'/'.rawurlencode($reference).'?sha256='.$local['sha256'];}
                if($local&&isset($bundleMap[$urls[$index]])&&$id)$url=$this->previousBundleIdentity($id,$target,$urls[$index],$local['sha256'],$images)??$url;
                $item=['target'=>$target,'url'=>$url,'before'=>'','filename_mode'=>$filenameMode,'filename_title'=>(string)($data['title']??'')];
                if($local){$item['local']=$local;if(isset($bundleMap[$urls[$index]]))$item['original_url']=$urls[$index];}
                if(str_starts_with($target,'media_joomla_')) {
                    $slot=$target==='media_joomla_intro'?'image_intro':'image_fulltext';$item['before']=(string)($images[$slot]??'');
                    if($id&&self::importedPath($id,$item,$item['before'])&&defined('JPATH_SITE')&&is_file(JPATH_SITE.'/'.$item['before']))continue;
                } else {
                    $item['policy']=$policy;
                    $item['make_main']=$makeMain&&!$mainAssigned;
                    if($item['make_main'])$mainAssigned=true;
                    $item['expected_filename']=self::filename($id,$item);
                    if($replaceSet){
                        if($rowMarker==='')throw new \LogicException('Missing replacement set identifier.');
                        $item['replacement_set']=$rowMarker;
                        if(!$replacementPrepared){
                            $item['replacement_scope']=$replacementScope;
                            $item['previous_photos']=$this->replacementSnapshot($id,$replacementScope);
                            $replacementPrepared=true;
                        }
                    } elseif($id&&!$this->planJReviewsPhoto($id,$item,$index===0))continue;
                }
                $items[]=$item;
            }
        }
        if($replacementPrepared&&$this->replacementAlreadyApplied($id,$items,$replacementScope)){
            return array_values(array_filter($items,static fn($item)=>!isset($item['replacement_set'])));
        }
        return $items;
    }

    private function replacementAlreadyApplied(int $id,array $items,string $scope): bool
    {
        $wanted=array_values(array_filter($items,static fn($item)=>isset($item['replacement_set'])));
        $active=$this->db->rows('SELECT '.self::SNAPSHOT_COLUMNS.',media_type,'.self::markerSql().' AS import_marker FROM '
            .$this->db->table('jreviews_media').' WHERE '.self::listingCondition($id).' AND '.self::replacementCondition('all').' ORDER BY media_id');
        $active=array_column($active,null,'media_id');
        $mainIds=[];
        foreach($active as $mediaId=>$media)if((int)$media['main_media']!==0)$mainIds[]=(int)$mediaId;
        if(count($active)<count($wanted)||($scope==='all'&&count($active)!==count($wanted))
            ||($scope==='main'&&count($mainIds)!==1))return false;

        // Keep older successful jobs usable too: their media marker contains the original row ID.
        $before=PHP_INT_MAX;
        do{
            $rows=$this->db->rows('SELECT id,payload FROM '.$this->db->table('listingbridge_rows')
                .' WHERE article_id='.$id.' AND id<'.$before." AND status='updated'"
                ." AND JSON_EXTRACT(payload,'$.media[0]') IS NOT NULL ORDER BY id DESC LIMIT 20");
            foreach($rows as $row){
                $before=(int)$row['id'];
                $payload=json_decode($row['payload'],true,64,JSON_THROW_ON_ERROR);
                $previous=array_values(array_filter($payload['media']??[],static fn($item)=>isset($item['replacement_set'])));
                if(count($previous)!==count($wanted)||($previous[0]['replacement_scope']??null)!==$scope)continue;
                $after=array_column($payload['undo']['after']['media']??[],null,'media_id');
                $matches=self::matchedReplacement($id,$wanted,$previous,$active,$after,$mainIds,$scope);
                if($matches&&(new JReviewsMediaAdapter)->replacementFilesPresent($id,$matches))return true;
            }
        }while(count($rows)===20);
        return false;
    }

    /** Match a completed plan to the media currently attached to this card. */
    private static function matchedReplacement(int $id,array $wanted,array $previous,array $active,array $after,array $mainIds,string $scope): array
    {
        $matches=[];
        foreach($wanted as $index=>$item){
            $done=$previous[$index];
            foreach(['target','url','expected_filename','make_main'] as $key){
                if(($done[$key]??null)!==$item[$key])return [];
            }
            $mediaId=(int)($done['result']['media_id']??0);
            $current=$active[$mediaId]??null;
            $role=$scope==='all'?self::functionFor($item):(string)($after[$mediaId]['media_function']??'');
            if(!$current||isset($matches[$mediaId])||$current['media_type']!=='photo'
                ||(int)$current['published']!==1||(int)$current['approved']!==1
                ||(int)$current['main_media']!==(int)$item['make_main']
                ||$current['filename']!==$item['expected_filename']
                ||$current['import_marker']!==self::importMarker($id,$done)
                ||($scope==='main'&&$item['make_main']&&$mainIds!==[$mediaId])
                ||(($scope==='all'||isset($after[$mediaId])||!$item['make_main'])&&(string)$current['media_function']!==$role)
                ||empty($done['result']['path']))return [];
            $matches[$mediaId]=$done['result']['path'];
        }
        return $matches;
    }

    private function replacementSnapshot(int $id,string $scope): array
    {
        return $this->db->rows('SELECT '.self::SNAPSHOT_COLUMNS.' FROM '.$this->db->table('jreviews_media')
            .' WHERE '.self::listingCondition($id).' AND '.self::replacementCondition($scope).' ORDER BY media_id');
    }

    private function planJReviewsPhoto(int $id,array &$item,bool $firstInTarget): bool
    {
        $listing=' FROM '.$this->db->table('jreviews_media')." WHERE listing_id=".$id." AND extension='com_content' AND review_id=0";
        $active=$listing." AND media_type='photo' AND published=1 AND approved=1";
        $function=self::functionFor($item);
        $role=" AND COALESCE(media_function,'')=".$this->db->q($function);
        $existing=$this->db->rows('SELECT media_id,main_media'.$active.$role.' AND '.self::markerSql().'='.$this->db->q(self::jreviewsMarker($id,$item))." AND BINARY filename=".$this->db->q($item['expected_filename']).' LIMIT 2');
        if(count($existing)===1&&(!$item['make_main']||(int)$existing[0]['main_media']===1))return false;
        $item['existing_media_id']=count($existing)===1?(int)$existing[0]['media_id']:0;
        if($item['make_main']){
            $item['before_main_ids']=array_map('intval',array_column($this->db->rows('SELECT media_id'.$listing.' AND main_media=1 ORDER BY media_id'),'media_id'));
        }
        $replace=$item['policy']==='replace'&&($function!==''||$firstInTarget)&&!$item['existing_media_id'];
        if($replace||($function!==''&&$item['policy']==='default'&&!$item['existing_media_id'])){
            $item['before_media']=$this->db->row('SELECT media_id,filename,rel_path,file_extension,main_media'.$active.$role.' ORDER BY main_media DESC, media_id LIMIT 1')?:null;
        }
        if($replace)$item['replace_media_id']=(int)($item['before_media']['media_id']??0);
        return true;
    }
}
