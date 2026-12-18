<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Factory;

/** Scoped native JReviews dependency removal followed by Joomla's article lifecycle. */
class PurgeGateway
{
    private bool $checked=false;private $model=null;private ?array $tables=null;
    public function __construct(private Database $db){}
    public function check():void
    {
        if($this->checked)return; // The dependency API cannot change within one request.
        (new JReviewsMediaAdapter)->boot();
        if(!class_exists(\JReviews\App\Models\Listing::class))throw new \RuntimeException('Native JReviews listing model is unavailable.');
        $listing=new \JReviews\App\Models\Listing;
        foreach(['media','comments','ratings','field_data','aggregates','favorites','inquiries','abuse_reports'] as $method)if(!method_exists($listing,$method))throw new \RuntimeException('Unsupported JReviews dependency API: '.$method);
        $this->checked=true;
    }
    /** One Joomla article model per request instead of one per listing. */
    private function articleModel()
    {
        if($this->model)return $this->model;
        $model=Factory::getApplication()->bootComponent('com_content')->getMVCFactory()->createModel('Article','Administrator',['ignore_request'=>true]);
        if(!$model)throw new \RuntimeException('Native Joomla article model is unavailable.');
        if(method_exists($model,'setCurrentUser'))$model->setCurrentUser(Factory::getApplication()->getIdentity());
        return $this->model=$model;
    }
    public function remove(int $id):void
    {
        $this->check();
        $article=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
        if($article&&!empty($article['checked_out'])&&(int)$article['checked_out']!==(int)Factory::getApplication()->getIdentity()->id)throw new \RuntimeException('Article #'.$id.' is checked out by another user.');
        $model=$this->articleModel();
        if($article&&(int)$article['state']!==-2){$ids=[$id];if(!$model->publish($ids,-2))throw new \RuntimeException((string)$model->getError()?:'Joomla could not trash article #'.$id);}
        $listing=\JReviews\App\Models\Listing::query()->withoutGlobalScopes()->find($id);
        if(!$listing){$listing=new \JReviews\App\Models\Listing;$listing->forceFill(['id'=>$id]);}
        // Preserve the same dependency order used by JReviews' ListingRelations trait.
        foreach($listing->media()->where('extension','com_content')->get() as $media)$this->removeMedia($media,$id);
        foreach($listing->comments()->coreExtension()->get() as $comment){
            if(method_exists($comment,'discussions'))foreach($comment->discussions()->get() as $post)if(!$post->delete())throw new \RuntimeException('Could not delete a review discussion for article #'.$id);
            if(method_exists($comment,'votes'))$comment->votes()->delete();
            if(!$comment->delete())throw new \RuntimeException('Could not delete JReviews review for article #'.$id);
        }
        $listing->ratings()->whereExtension('com_content')->delete();
        $listing->aggregates()->whereExtension('com_content')->delete();
        $listing->favorites()->delete();$listing->inquiries()->delete();$listing->abuse_reports()->delete();
        if(class_exists(\JReviews\App\Models\ListingClaim::class))foreach(\JReviews\App\Models\ListingClaim::query()->where('listing_id',$id)->get() as $claim)if(!$claim->delete())throw new \RuntimeException('Could not delete a listing claim for article #'.$id);
        if($article){$ids=[$id];if(!$model->delete($ids))throw new \RuntimeException((string)$model->getError()?:'Joomla could not delete article #'.$id);}
        $listing->field_data()->delete();
        $this->removeJoomlaOrphans($id);
        if($this->db->value('SELECT id FROM '.$this->db->table('content').' WHERE id='.$id)||$this->db->value('SELECT contentid FROM '.$this->db->table('jreviews_content').' WHERE contentid='.$id))throw new \RuntimeException('Article #'.$id.' still exists after deletion.');
        foreach(['jreviews_comments'=>"pid=$id AND mode='com_content'",'jreviews_media'=>"listing_id=$id AND extension='com_content'"] as $table=>$where)if($this->db->value('SELECT COUNT(*) FROM '.$this->db->table($table).' WHERE '.$where))throw new \RuntimeException('JReviews dependencies remain for article #'.$id.' in '.$table);
        $this->removeOwnedImages($id,$article?:[]);
    }
    private function removeMedia($media,int $id):void
    {
        // Keep the database record if storage refuses deletion, so a retry retains its path.
        if(function_exists('jr_disk')&&method_exists($media,'originalRelativePath')&&method_exists($media,'mediaTypeForStorage')&&(string)$media->filename!==''&&(string)$media->file_extension!==''){
            $disk=\jr_disk($media->mediaTypeForStorage());$path=$media->originalRelativePath();
            if($disk->exists($path)){
                if(!$disk->delete($path)||$disk->exists($path))throw new \RuntimeException('Media storage refused deletion for article #'.$id);
            }
        }
        if(!$media->delete())throw new \RuntimeException('Could not delete JReviews media for article #'.$id);
    }
    private function removeJoomlaOrphans(int $id):void
    {
        $tables=$this->tables??=$this->db->driver->getTableList(); // SHOW TABLES once per request, not once per listing
        $available=fn($table)=>in_array($this->db->driver->getPrefix().$table,$tables,true);
        $rules=[
            'content_frontpage'=>'content_id='.$id,
            'workflow_associations'=>"item_id=$id AND extension='com_content.article'",
            'associations'=>"id=$id AND context='com_content.item'",
            'contentitem_tag_map'=>"content_item_id=$id AND type_alias='com_content.article'",
            'ucm_content'=>"core_content_item_id=$id AND core_type_alias='com_content.article'",
            'history'=>'item_id='.$this->db->q('com_content.article.'.$id),
        ];
        if($available('fields_values')&&$available('fields'))$rules['fields_values']='item_id='.$this->db->q((string)$id).' AND field_id IN (SELECT id FROM '.$this->db->table('fields')." WHERE context='com_content.article')";
        if($available('ucm_base')&&$available('content_types'))$rules['ucm_base']='ucm_item_id='.$id.' AND ucm_type_id IN (SELECT type_id FROM '.$this->db->table('content_types')." WHERE type_alias='com_content.article')";
        foreach($rules as $table=>$where)if($available($table))$this->db->exec('DELETE FROM '.$this->db->table($table).' WHERE '.$where);
        $asset=new \Joomla\CMS\Table\Asset($this->db->driver);
        if($asset->loadByName('com_content.article.'.$id)&&!$asset->delete())throw new \RuntimeException((string)$asset->getError()?:'Could not remove the orphan article asset #'.$id);
    }
    private function removeOwnedImages(int $id,array $article):void
    {
        foreach(['images/listingbridge',rtrim(LegacyMigration::mediaRoot(),'/')] as $root)$this->removeImagesInRoot($id,$article,$root);
    }
    private function removeImagesInRoot(int $id,array $article,string $rootName):void
    {
        if(!defined('JPATH_SITE')||is_link(JPATH_SITE.'/images')||is_link(JPATH_SITE.'/'.$rootName))return;
        $decoded=json_decode($article['images']??'{}',true);$images=is_array($decoded)?$decoded:[];
        $paths=array_filter([$images['image_intro']??null,$images['image_fulltext']??null],'is_string');
        $folder=JPATH_SITE.'/'.$rootName.'/'.$id;$root=realpath(JPATH_SITE.'/'.$rootName);$realFolder=realpath($folder);
        if($root&&$realFolder&&!is_link($folder)&&str_starts_with(str_replace('\\','/',$realFolder),rtrim(str_replace('\\','/',$root),'/').'/')){
            $iterator=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder,\FilesystemIterator::SKIP_DOTS));
            foreach($iterator as $file)if($file->isFile()&&!$file->isLink())$paths[]=$rootName.'/'.$id.'/'.substr(str_replace('\\','/',$file->getPathname()),strlen(str_replace('\\','/',$folder))+1);
        }
        foreach(array_unique($paths) as $relative){
            if(!is_string($relative)||!preg_match('~^'.preg_quote($rootName,'~').'/'.$id.'/[a-f0-9]{64}(?:/[^/\\\\]+)?\.(jpg|png|webp)$~D',$relative))continue;
            $root=realpath(JPATH_SITE.'/'.$rootName);$path=JPATH_SITE.'/'.$relative;$real=realpath($path);
            if(!$root||!$real||!str_starts_with(str_replace('\\','/',$real),rtrim(str_replace('\\','/',$root),'/').'/'))continue;
            $linked=false;for($walk=$path;dirname($walk)!==$walk;$walk=dirname($walk)){if(is_link($walk)){$linked=true;break;}if($walk===JPATH_SITE)break;}
            if($linked||CleanupService::contentReferences($this->db,$relative))continue;
            if(!@unlink($path)&&is_file($path))throw new \RuntimeException('Could not delete owned import image for article #'.$id);
            for($dir=dirname($path);$dir!==$root&&str_starts_with(str_replace('\\','/',$dir),rtrim(str_replace('\\','/',$root),'/').'/');$dir=dirname($dir))if(!@rmdir($dir))break;
        }
    }
}
