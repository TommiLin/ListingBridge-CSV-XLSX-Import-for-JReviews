<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

use Joomla\CMS\Factory;

/** Uses the installed JReviews 5.2+ upload pipeline, including storage and aggregates. */
class JReviewsMediaAdapter
{
    public function exportOriginal(int $mediaId,int $listingId,ImageDownloader $decoder):?array
    {
        $this->boot();$media=\JReviews\App\Models\Media::query()->withoutGlobalScopes()->where('media_id',$mediaId)->where('listing_id',$listingId)->where('extension','com_content')->first();if(!$media)return null;
        $disk=function_exists('jr_disk')?\jr_disk($media->mediaTypeForStorage()):\FWDStorage::disk('jreviews:photo');$stream=$disk->readStream($media->originalRelativePath());if(!is_resource($stream))throw new \RuntimeException('Could not read original JReviews image for transfer.');try{return $decoder->fromStream($stream);}finally{fclose($stream);}
    }
    public function refreshAggregates(int $id): void { $this->boot();(new \JReviews\App\Models\Media)->updateListingMediaAggregates($id,'com_content'); }
    public function boot(): void
    {
        if(!class_exists(\JReviews\App\Models\Media::class)) {
            $bootstrap=JPATH_SITE.'/components/com_jreviews/joomla.php';
            if(!is_file($bootstrap))throw new \RuntimeException('JReviews media: native JReviews bootstrap is unavailable.');
            if(!defined('DS'))define('DS',DIRECTORY_SEPARATOR);
            require_once $bootstrap;
            if(class_exists(\JReviews\JReviews::class))\JReviews\JReviews::s2framework_is_not_active();
        }
        if(!class_exists(\JReviews\App\Models\Media::class)||!class_exists(\JReviews\App\Models\TemporaryFile::class)||!class_exists(\FWDStorage::class))throw new \RuntimeException('JReviews media: requires the native media system from JReviews 5.2 or later.');
    }
    private function find(int $id,array $item)
    {
        $query=$this->listingPhotos($id)->whereRaw(MediaPlanner::markerSql().' = ?',[MediaPlanner::importMarker($id,$item)]);
        if(isset($item['replacement_set']))$query->where('approved',1);
        elseif(array_key_exists('policy',$item))$query->where('published',1)->where('approved',1);
        if(isset($item['expected_filename']))$query->whereRaw('BINARY filename = ?',[$item['expected_filename']]);
        $rows=$query->limit(2)->get();
        if(count($rows)>1)throw new \RuntimeException('JReviews media: ambiguous recovery marker.');
        return $rows->first();
    }
    public function existing(int $id,array $item): ?array
    {
        $this->boot();$policy=MediaPlanner::usesPolicy($item);
        $media=$this->find($id,$item);
        if(!$media)return null;
        $staged=isset($item['replacement_set']);
        $function=MediaPlanner::functionFor($item);
        if(!$staged&&((int)$media->published!==1||(int)$media->approved!==1))throw new \RuntimeException('The imported media is unpublished or not approved. Check the image in JReviews.');
        $path=$media->originalRelativePath();
        if(!\FWDStorage::disk('jreviews:photo')->exists($path))throw new \RuntimeException('The imported JReviews image file is missing from storage.');
        if($staged)return $this->stagedResult($media,$path);
        if($policy){
            \FWDDB::transaction(fn()=>$this->applyPolicy($id,$item,$media));
        }elseif((string)$media->media_function!==$function){
            if(empty($item['_replace_role'])||!in_array($function,['logo','cover'],true))throw new \RuntimeException('The role or publication status of imported media changed. Check the image in JReviews.');
            \FWDDB::transaction(function()use($media,$id,$function){
                $current=\JReviews\App\Models\Media::query()->where('media_id',$media->getKey())->lockForUpdate()->first();
                if(!$current||(int)$current->published!==1||(int)$current->approved!==1)throw new \RuntimeException('The imported media is unpublished or not approved. Check the image in JReviews.');
                \JReviews\App\Models\Media::query()->where('listing_id',$id)->where('extension','com_content')->where('media_function',$function)->update(['media_function'=>null]);
                $current->media_function=$function;
                if(!$current->save())throw new \RuntimeException('JReviews media: could not assign the image role.');
            });
        }
        $media->updateListingMediaAggregates($id,'com_content');
        return ['media_id'=>(int)$media->getKey(),'path'=>$path];
    }

    private function listingPhotos(int $id)
    {
        return \JReviews\App\Models\Media::query()->where('listing_id',$id)->where('extension','com_content')->where('review_id',0)->where('media_type','photo');
    }

    private function applyPolicy(int $id,array $item,$media,bool $new=false): void
    {
        $mediaId=(int)$media->getKey();
        $media=$this->listingPhotos($id)->where('media_id',$mediaId)->lockForUpdate()->first();
        if(!$media||(int)$media->published!==1||(int)$media->approved!==1)throw new \RuntimeException('Media is unavailable for changes.');
        $other=$this->listingPhotos($id)->where('media_id','<>',$mediaId);
        $function=MediaPlanner::functionFor($item);
        $makeMain=!empty($item['make_main']);
        if($makeMain && !(int)$media->main_media && isset($item['before_main_ids'])){
            $actual=$this->mainMediaIds($id);
            if($actual!==$item['before_main_ids'])throw new \RuntimeException('The main media changed after validation. Validate again.');
        }

        if(array_key_exists('replace_media_id',$item)){
            $replace=(int)$item['replace_media_id'];
            $old=(clone $other)->where('published',1)->where('approved',1)
                ->whereRaw("COALESCE(media_function,'') = ?",[$function])
                ->orderBy('main_media','desc')->orderBy('media_id')->lockForUpdate()->first();
            // A committed retry already assigned the slot and retired the previous photo.
            $alreadyApplied=!$new&&(string)$media->media_function===$function&&$replace
                &&!(clone $other)->where('media_id',$replace)->where('published',1)->exists();
            if(!$alreadyApplied && (int)($old?->getKey()??0)!==$replace){
                throw new \RuntimeException('The image to replace changed after validation. Validate again.');
            }
            if(!$alreadyApplied&&$old){
                $makeMain=$makeMain||(int)$old->main_media===1;
                (clone $other)->where('media_id',$replace)->update(['published'=>0,'main_media'=>0,'media_function'=>null]);
            }
        }

        if($function!==''&&(string)$media->media_function!==$function){
            (clone $other)->where('media_function',$function)->update(['media_function'=>null]);
            $this->listingPhotos($id)->where('media_id',$mediaId)->update(['media_function'=>$function]);
        }

        if($makeMain){
            $this->mainMediaQuery($id)->where('media_id','<>',$mediaId)->update(['main_media'=>0]);
            $this->listingPhotos($id)->where('media_id',$mediaId)->update(['main_media'=>1]);
        }
    }

    private function mainMediaQuery(int $id)
    {
        return \JReviews\App\Models\Media::query()->where('listing_id',$id)->where('extension','com_content')->where('review_id',0)->where('main_media',1);
    }

    private function mainMediaIds(int $id): array
    {
        $ids=[];
        foreach($this->mainMediaQuery($id)->orderBy('media_id')->lockForUpdate()->get() as $row)$ids[]=(int)$row->getKey();
        return $ids;
    }

    public function replacementFilesPresent(int $id,array $paths): bool
    {
        $this->boot();
        $disk=\FWDStorage::disk('jreviews:photo');
        $found=0;
        foreach($this->listingPhotos($id)->whereIn('media_id',array_keys($paths))->get() as $photo){
            $path=$photo->originalRelativePath();
            if($path!==$paths[(int)$photo->getKey()]||!$disk->exists($path))return false;
            $found++;
        }
        return $found===count($paths);
    }

    /** Publish the uploaded set and retire the previous media in one transaction. */
    public function replaceSet(Database $db,int $id,array $items): void
    {
        $this->boot();
        $scope=$items[0]['replacement_scope']??'photos';
        $expected=array_column($items[0]['previous_photos'],null,'media_id');
        $new=array_column($items,null,'media_id');
        if(count($new)!==count($items)||isset($new[0]))throw new \LogicException('Incomplete JReviews replacement set.');

        $listing=MediaPlanner::listingCondition($id);
        $retire=MediaPlanner::replacementCondition($scope);
        $table=$db->table('jreviews_media');
        $columns=MediaPlanner::SNAPSHOT_COLUMNS;
        $db->transaction(function()use($db,$id,$scope,$expected,$new,$listing,$retire,$table,$columns){
            $rows=$db->rows('SELECT '.$columns.',media_type,'.MediaPlanner::markerSql().' AS import_marker,('.$retire.') AS retire_media'
                .' FROM '.$table.' WHERE '.$listing.' ORDER BY media_id FOR UPDATE');
            $current=[];$applied=true;$roles=[];
            $snapshotKeys=array_fill_keys(explode(',',$columns),true);
            $mainRole=(string)($expected[array_key_first($expected)]['media_function']??'');
            foreach($rows as $row){
                $mediaId=(int)$row['media_id'];
                if(isset($new[$mediaId])){
                    $item=$new[$mediaId];
                    if($row['media_type']!=='photo'||(int)$row['approved']!==1
                        ||$row['import_marker']!==MediaPlanner::importMarker($id,$item)
                        ||($row['filename']!==($item['expected_filename']??$row['filename']))
                        ||!$this->storedFileMatches($row,$item['result'])){
                        throw new \RuntimeException('The new JReviews image is unavailable. Media replacement stopped.');
                    }
                    $new[$mediaId]['stored']=$row;
                }elseif((int)$row['retire_media']===1){
                    $current[$mediaId]=array_intersect_key($row,$snapshotKeys);
                }elseif((string)$row['media_function']!==''){
                    $roles[(string)$row['media_function']]=true;
                }
            }

            foreach($new as &$item){
                if(!isset($item['stored']))throw new \RuntimeException('The JReviews media set contains no new images.');
                $function=MediaPlanner::functionFor($item);
                if($scope==='main'){
                    $function=$item['make_main']?($expected?$mainRole:$function):'';
                    if(isset($roles[$function]))$function='';
                }
                $item['assigned_role']=$function;
                $stored=$item['stored'];
                if((int)$stored['published']!==1||(string)$stored['media_function']!==$function||(int)$stored['main_media']!==(int)$item['make_main']){
                    $applied=false;
                }
            }
            unset($item);
            if($applied&&!$current)return;
            if(!JobJournal::same($expected,$current)){
                throw new \RuntimeException('The listing media changed after validation. Replacement stopped.');
            }
            if($expected){
                $db->update('jreviews_media',['published'=>0,'media_function'=>null,'main_media'=>0],
                    $listing.' AND media_id IN ('.implode(',',array_keys($expected)).')');
            }
            foreach($new as $mediaId=>$item){
                $db->update('jreviews_media',['published'=>1,'media_function'=>$item['assigned_role']?:null,'main_media'=>(int)$item['make_main']],
                    $listing.' AND media_id='.$mediaId);
            }
        });
        $this->refreshAggregates($id);
    }

    private function storedFileMatches(array $row,array $result): bool
    {
        return !empty($result['path'])&&\FWDStorage::disk('jreviews:photo')->exists($result['path'])
            &&(!isset($result['storage'])||JobJournal::same($result['storage'],array_intersect_key($row,$result['storage'])));
    }

    private function stagedResult($media,string $path): array
    {
        return ['media_id'=>(int)$media->getKey(),'path'=>$path,'storage'=>[
            'filename'=>$media->filename,'rel_path'=>$media->rel_path,'file_extension'=>$media->file_extension,
        ]];
    }

    /** Native deletion removes originals, derivatives and empty media directories. */
    public function removeUnpublished(Database $db,array $expected): string
    {
        $this->boot();
        return \FWDDB::transaction(function()use($db,$expected){
            $media=\JReviews\App\Models\Media::query()->where('media_id',(int)$expected['media_id'])->lockForUpdate()->first();
            if(!$media){
                $path=$expected['original_path']??(isset($expected['rel_path'],$expected['filename'],$expected['file_extension'])?$expected['rel_path'].$expected['filename'].'.'.$expected['file_extension']:null);
                if($path&&\FWDStorage::disk('jreviews:photo')->exists($path))throw new \RuntimeException('An original file remains without its JReviews media record: #'.$expected['media_id']);
                return 'missing';
            }
            if((int)$media->listing_id!==(int)$expected['listing_id']||(string)$media->extension!=='com_content'||(int)$media->review_id!==0||(string)$media->media_type!=='photo')return 'protected';
            if((int)$media->published!==0||(int)$media->main_media!==0||(string)$media->media_function!=='')return 'protected';
            foreach(['filename','rel_path','file_extension'] as $key)if(isset($expected[$key])&&(string)$media->$key!==(string)$expected[$key])return 'protected';
            if(isset($expected['metadata_hash'])&&!hash_equals($expected['metadata_hash'],hash('sha256',(string)$media->getRawOriginal('metadata'))))return 'protected';
            if(isset($expected['marker'])){
                $metadata=is_array($media->metadata)?$media->metadata:(json_decode((string)$media->getRawOriginal('metadata'),true)?:[]);
                if(LegacyMigration::mediaMarker($metadata)!==$expected['marker'])return 'protected';
            }
            if(\JReviews\App\Models\Media::query()->where('media_id','<>',$media->getKey())->where('filename',$media->filename)->where('rel_path',$media->rel_path)->where('file_extension',$media->file_extension)->exists())return 'protected';
            $path=$media->originalRelativePath();
            if(CleanupService::contentReferences($db,$path))return 'protected';
            $disk=\FWDStorage::disk('jreviews:photo');
            if(!$media->delete())throw new \RuntimeException('JReviews could not delete unpublished media #'.$expected['media_id']);
            if($disk->exists($path))throw new \RuntimeException('JReviews media file still exists after deletion: #'.$expected['media_id']);
            return 'removed';
        });
    }
    public function store(int $id,array $item,array $file): array
    {
        $this->boot();if($existing=$this->existing($id,$item))return $existing;
        $user=(int)Factory::getApplication()->getIdentity()->id;
        $policy=MediaPlanner::usesPolicy($item);$marker=MediaPlanner::importMarker($id,$item);
        $staged=isset($item['replacement_set']);
        $uniquePath=$policy||$this->listingPhotos($id)->whereRaw(MediaPlanner::markerSql().' = ?',[$marker])->exists();
        $saved=false;
        $folder='lb-'.bin2hex(random_bytes(16));$base=isset($item['filename_mode'])?MediaPlanner::filename($id,$item):'image';$filename=$base.'.'.$file['extension'];$media=null;$disk=\JReviews\App\Models\TemporaryFile::disk();
        try {
            if(!$disk->putFileAs($folder,new \FWD\Illuminate\Http\File($file['path']),$filename))throw new \RuntimeException('JReviews media: could not store the temporary image.');
            \JReviews\App\Models\TemporaryFile::query()->create(['user_id'=>$user,'folder'=>$folder,'filename'=>$filename,'mime_type'=>$file['mime'],'size'=>$file['size'],'meta'=>json_encode(['mediableId'=>$id,'mediableModel'=>\JReviews\App\Models\Listing::class],JSON_THROW_ON_ERROR),'object_hash'=>hash('sha256',$folder)]);
            $media=isset($item['filename_mode'])?new ImportedJReviewsMedia:new \JReviews\App\Models\Media;
            if($media instanceof ImportedJReviewsMedia){$media->listingBridgeFilename=$base;$media->listingBridgeDirectoryKey=$uniquePath?hash('sha256',$marker.$folder):$marker;}
            $media->forceFill(['listing_id'=>$id,'review_id'=>0,'extension'=>'com_content','media_type'=>'photo','media_function'=>$staged?null:($policy?'':MediaPlanner::functionFor($item)),'main_media'=>0,'user_id'=>$user,'title'=>'','description'=>'','approved'=>1,'published'=>$staged?0:1,'access'=>$item['_access']??1,'metadata'=>['listingbridge_import'=>$marker],'tmp_id'=>$folder,'tmp_directory'=>$folder]);
            \FWDDB::transaction(function()use($media,$id,$item,$policy,$staged){
                if(!$media->save())throw new \RuntimeException('JReviews media was not saved.');
                if(isset($item['expected_filename'])&&(string)$media->filename!==$item['expected_filename']){
                    throw new \RuntimeException('JReviews saved the image under another filename. Replacement stopped.');
                }
                if(!\FWDStorage::disk('jreviews:photo')->exists($media->originalRelativePath()))throw new \RuntimeException('The JReviews file is missing from storage.');
                if($staged){
                    $this->listingPhotos($id)->where('media_id',$media->getKey())->update(['published'=>0,'main_media'=>0,'media_function'=>null]);
                }elseif($policy){
                    $this->applyPolicy($id,$item,$media,true);
                }
            });
            $saved=true;
            $path=$media->originalRelativePath();
            if(!$staged)$media->updateListingMediaAggregates($id,'com_content');
            return $staged?$this->stagedResult($media,$path):['media_id'=>(int)$media->getKey(),'path'=>$path];
        }catch(\Throwable $e){
            if($media&&!$saved&&($uniquePath||!$media->getKey())&&$media->filename&&$media->file_extension&&$media->rel_path){try{\FWDStorage::disk('jreviews:photo')->delete($media->originalRelativePath());}catch(\Throwable $cleanup){}}
            throw $e;
        }finally{
            try{$record=\JReviews\App\Models\TemporaryFile::query()->where('folder',$folder)->first();if($record)$record->delete();$disk->deleteDirectory($folder);}catch(\Throwable $cleanup){}
        }
    }
}
