<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

class MediaGateway
{
    public function __construct(private Database $db,private ?ImageDownloader $downloader=null,private ?JReviewsMediaAdapter $jreviews=null,private ?ArticleGateway $articles=null)
    {
        $this->downloader??=new ImageDownloader;$this->jreviews??=new JReviewsMediaAdapter;$this->articles??=new ArticleGateway($db);
    }
    public function preflight(array $items): void
    {
        if(!$items)return;ImageDownloader::assertProcessingAvailable();
        foreach($items as $item){if(isset($item['local'])){$path=LocalImages::path($item['local']);if(!hash_equals($item['local']['sha256'],hash_file('sha256',$path)))throw new \RuntimeException('Local image changed after validation. Revalidate the job.');}else ImageDownloader::assertAvailable();}
        foreach($items as $item){
            if(isset($item['replacement_set']))$this->db->requireTransactionalTable('jreviews_media');
        }
        foreach($items as $item)if(empty($item['result'])&&str_starts_with($item['target'],'media_jr_')){$this->jreviews->boot();break;}
    }
    public function completeMediaReplacement(int $id,array $items,array $article): void
    {
        $items=array_values(array_filter($items,static fn($item)=>isset($item['replacement_set'])));
        if(!$items)return;
        $this->verifyArticle($id,['_category'=>(int)$article['catid'],'_note'=>$article['note']]);
        foreach($items as &$item)$item['media_id']=(int)($item['result']['media_id']??0);
        unset($item);
        $this->jreviews->replaceSet($this->db,$id,$items);
    }

    public function import(int $id,array $item): array
    {
        if(!in_array($item['target'],MediaPlanner::TARGETS,true))throw new \RuntimeException('Неверное назначение медиа.');
        $article=$this->verifyArticle($id,$item);
        $item['_access']=max(1,(int)($article['access']??1));
        $jr=str_starts_with($item['target'],'media_jr_');
        if($jr&&($existing=$this->jreviews->existing($id,$item)))return $existing;
        if(!$jr){
            $images=json_decode($article['images']??'{}',true)?:[];$slot=$item['target']==='media_joomla_intro'?'image_intro':'image_fulltext';$path=(string)($images[$slot]??'');
            if(MediaPlanner::importedPath($id,$item,$path)&&is_file(JPATH_SITE.'/'.$path)){$this->articles->updateImages($id,$slot,$path,$item['before']??'');return ['path'=>$path];}
        }
        $file=isset($item['local'])?$this->downloader->local(LocalImages::path($item['local']),$item['local']['sha256']):$this->downloader->download($item['url']);
        try {
            if($jr)return $this->jreviews->store($id,$item,$file);
            $relative=MediaPlanner::stem($id,$item).'.'.$file['extension'];$destination=JPATH_SITE.'/'.$relative;$directory=dirname($destination);
            if(!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory))throw new \RuntimeException('Медиа Joomla: не удалось создать каталог изображений.');
            $imagesRoot=realpath(JPATH_SITE.'/images');$resolved=realpath($directory);
            if(!$imagesRoot||!$resolved||!str_starts_with(str_replace('\\','/',$resolved).'/',rtrim(str_replace('\\','/',$imagesRoot),'/').'/')||is_link($destination))throw new \RuntimeException('Медиа Joomla: недопустимый каталог сохранения.');
            if(!is_file($destination)){
                $temporary=tempnam($directory,'rw-');if($temporary===false)throw new \RuntimeException('Медиа Joomla: не удалось создать файл.');
                try {if(!copy($file['path'],$temporary)||!rename($temporary,$destination))throw new \RuntimeException('Медиа Joomla: не удалось сохранить изображение.');chmod($destination,0644);}finally{if(is_file($temporary))unlink($temporary);}
            }
            $slot=$item['target']==='media_joomla_intro'?'image_intro':'image_fulltext';
            $this->articles->updateImages($id,$slot,$relative,$item['before']??'');
            return ['path'=>$relative];
        }finally{if(is_resource($file['handle']))fclose($file['handle']);}
    }
    private function verifyArticle(int $id,array $item): array
    {
        $article=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
        if(!$article)throw new \RuntimeException('Материал для изображения удалён.');
        if(isset($item['_category'])&&(int)$article['catid']!==(int)$item['_category'])throw new \RuntimeException('Категория материала изменилась перед загрузкой медиа.');
        if(isset($item['_note'])&&($article['note']??'')!==$item['_note'])throw new \RuntimeException('Примечание материала изменилось перед загрузкой медиа.');
        if(!empty($article['checked_out'])&&(int)$article['checked_out']!==(int)\Joomla\CMS\Factory::getApplication()->getIdentity()->id)throw new \RuntimeException('Материал редактируется другим пользователем.');
        return $article;
    }
}
