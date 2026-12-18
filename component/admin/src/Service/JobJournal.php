<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Durable before/after snapshots and conservative reversal of this component's writes. */
class JobJournal
{
    public function __construct(private Database $db,private ?ArticleGateway $articles=null,private ?JReviewsMediaAdapter $media=null,private ?PurgeGateway $purger=null)
    {
        $this->articles??=new ArticleGateway($db);$this->media??=new JReviewsMediaAdapter;
    }
    public function capture(int $id): array
    {
        return ['article'=>$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id),
            'custom'=>$this->db->row('SELECT * FROM '.$this->db->table('jreviews_content').' WHERE contentid='.$id),
            'media'=>$this->db->rows('SELECT media_id,media_function,published,approved,main_media,filename,rel_path,file_extension,SHA2(metadata,256) AS metadata_hash FROM '.$this->db->table('jreviews_media')." WHERE listing_id=".$id." AND extension='com_content' ORDER BY media_id")];
    }
    private static function normalized(array $row): array
    {
        ksort($row);foreach($row as &$value){if(is_array($value))$value=self::normalized($value);elseif($value!==null)$value=(string)$value;}unset($value);return $row;
    }
    private static function article(array $row): array
    {
        // Joomla reorders sibling articles on every new save; ordering is Joomla-managed like hits/version and never blocks rollback.
        unset($row['hits'],$row['checked_out'],$row['checked_out_time'],$row['modified'],$row['modified_by'],$row['version'],$row['ordering']);return $row;
    }
    public static function same(array $a,array $b): bool { return self::normalized($a)===self::normalized($b); }
    public function publish(int $id,array &$plan): void
    {
        $before=$this->capture($id);$this->articles->setPublication($id,1);
        $after=$this->capture($id);
        if(isset($plan['undo']['after'])){ $previous=$plan['undo']['after'];$previous['article']=self::article($previous['article']??[]);$comparable=$before;$comparable['article']=self::article($comparable['article']??[]);if(self::same($previous,$comparable))$plan['undo']['after']=$after; }
        $plan['published_by_job']=true;
    }
    private function assertRow(array $current,array $after,array $before,array $allowed): void
    {
        foreach($allowed as $key){
            if(!self::same([$current[$key]??null],[$after[$key]??null])&&!self::same([$current[$key]??null],[$before[$key]??null]))throw new \RuntimeException('A field was edited manually after import; rollback was stopped: '.$key);
            unset($current[$key],$after[$key]);
        }
        if(!self::same($current,$after))throw new \RuntimeException('The article or media changed after import. Automatic rollback was stopped.');
    }
    public function rollback(int $id,array &$plan,?callable $checkpoint=null): void
    {
        $undo=$plan['undo']??[];
        if(empty($undo['after']['article'])&&($plan['action']??'')==='create'){$owned=$this->capture($id);if(!$owned['article']||($owned['article']['note']??'')!==($plan['marker']??''))throw new \RuntimeException('The incomplete article no longer belongs to this import row.');foreach(['title','catid','created_by','introtext','fulltext'] as $field)if(isset($plan['article'][$field])&&!self::same([$plan['article'][$field]],[$owned['article'][$field]??null]))throw new \RuntimeException('The incomplete article changed after import: '.$field);$known=array_column(array_filter(array_map(static fn($item)=>$item['result']??[], $plan['media']??[])),'media_id');foreach($owned['media'] as $image)if(!in_array($image['media_id'],$known))throw new \RuntimeException('Unverified media was added to the incomplete article. Rollback stopped.');$undo['after']=$owned;}
        if(empty($undo['after']['article']))throw new \RuntimeException('This record has no post-import snapshot. Automatic rollback is unavailable.');
        $after=$undo['after'];$before=$undo['before']??[];$current=$this->capture($id);
        if(($plan['action']??'')==='create'&&!empty($plan['rollback_delete_started'])){if($current['article']&&($current['article']['note']??'')!==($plan['marker']??''))throw new \RuntimeException('The article no longer belongs to this import row.');($this->purger??new PurgeGateway($this->db))->remove($id);return;}
        if(!$current['article'])throw new \RuntimeException('The article was deleted; rollback is unavailable.');
        if(($plan['action']??'')==='create'){
            if(($current['article']['note']??'')!==($plan['marker']??''))throw new \RuntimeException('The article no longer belongs to this import record.');
            $this->assertRow(self::article($current['article']),self::article($after['article']),['state'=>$current['article']['state']??0],['state']);
            if(!self::same(array_diff_key($current['custom']??[],array_flip(['views','hits','modified','modified_by','version'])),array_diff_key($after['custom']??[],array_flip(['views','hits','modified','modified_by','version'])))||!self::same($current['media'],$after['media']))throw new \RuntimeException('JReviews data changed after creation. Rollback was stopped.');
            if((int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('jreviews_comments')." WHERE pid=$id AND mode='com_content'")>0)throw new \RuntimeException('Reviews were added after import. Creation rollback was stopped to protect them.');
            $plan['rollback_delete_started']=true;if($checkpoint)$checkpoint($plan);
            ($this->purger??new PurgeGateway($this->db))->remove($id);return;
        }
        if(empty($before['article'])||!isset($before['custom']))throw new \RuntimeException('There is no original article snapshot for rollback.');
        $articleKeys=array_keys($plan['article_changes']??[]);
        if(($after['article']['images']??'')!==($before['article']['images']??''))$articleKeys[]='images';
        if(!empty($plan['published_by_job']))$articleKeys[]='state';
        $articleKeys=array_values(array_unique($articleKeys));$customKeys=array_keys($plan['custom_explicit']??[]);
        $this->assertRow(array_intersect_key(self::article($current['article']),array_flip($articleKeys)),array_intersect_key(self::article($after['article']),array_flip($articleKeys)),$before['article'],$articleKeys);
        $this->assertRow(array_intersect_key($current['custom']??[],array_flip($customKeys)),array_intersect_key($after['custom']??[],array_flip($customKeys)),$before['custom'],$customKeys);
        $expected=array_column($after['media'],null,'media_id');$original=array_column($before['media'],null,'media_id');
        if(count($current['media'])!==count($expected))throw new \RuntimeException('The set of media changed after import. Rollback was stopped.');
        foreach($current['media'] as $row){$key=$row['media_id'];if(!isset($expected[$key]))throw new \RuntimeException('Other media was added after import. Rollback was stopped.');$destination=$original[$key]??array_replace($expected[$key],['media_function'=>null,'published'=>0,'approved'=>0,'main_media'=>0]);$this->assertRow($row,$expected[$key],$destination,['media_function','published','approved','main_media']);}
        $reverse=$plan;$reverse['before']=$after;$reverse['article_changes']=array_intersect_key($before['article'],array_flip($articleKeys));$reverse['custom_explicit']=array_intersect_key($before['custom'],array_flip($customKeys));$reverse['new_options']=[];
        $this->articles->updateExisting($reverse,true);
        if(!self::same($before['media'],$after['media'])){
            $this->db->transaction(function()use($id,$expected,$original){foreach($expected as $key=>$row){$values=isset($original[$key])?array_intersect_key($original[$key],array_flip(['media_function','published','approved','main_media'])):['media_function'=>null,'published'=>0,'approved'=>0,'main_media'=>0];$this->db->update('jreviews_media',$values,'media_id='.(int)$key.' AND listing_id='.$id);}});
            $this->media->refreshAggregates($id);
        }
    }
}
