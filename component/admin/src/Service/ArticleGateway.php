<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

use Joomla\CMS\Factory;

/** Create through Joomla; do not assume its native plugin/ACL lifecycle is one SQL transaction. */
class ArticleGateway
{
    private Database $db;
    public function __construct(Database $db) { $this->db=$db; }
    private function model()
    {
        $app=Factory::getApplication();
        $model=$app->bootComponent('com_content')->getMVCFactory()->createModel('Article','Administrator',['ignore_request'=>true]);
        if (!$model) { throw new \RuntimeException('Штатная модель материалов Joomla недоступна.'); }
        if (method_exists($model,'setCurrentUser')) { $model->setCurrentUser($app->getIdentity()); }
        return $model;
    }
    /** Update only mapped nonempty cells; snapshot was persisted before the first write. */
    public function updateExisting(array $plan,bool $resume): int
    {
        $id=(int)$plan['article']['id'];
        $current=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
        $custom=$this->db->row('SELECT * FROM '.$this->db->table('jreviews_content').' WHERE contentid='.$id);
        $before=$plan['before'];
        if (!$current || !$custom) { throw new \RuntimeException('Материал #'.$id.' или его данные JReviews удалены после проверки. Выберите действие заново в новом задании.'); }
        if ((int)$current['catid']!==(int)$before['article']['catid'] || $current['note']!==$before['article']['note']) { throw new \RuntimeException('Категория или примечание материала изменились после проверки.'); }
        if (!empty($current['checked_out']) && (int)$current['checked_out']!==(int)Factory::getApplication()->getIdentity()->id) { throw new \RuntimeException('Материал редактируется другим пользователем.'); }
        // Protect the approved patch, not counters or unrelated fields updated by Joomla/JReviews.
        if(!in_array((int)$current['state'],[0,1],true))throw new \RuntimeException('Материал находится в архиве или корзине. Обновление остановлено.');
        $this->checkPatch($current,$before['article'],$plan['article_changes']);
        $this->checkPatch($custom,$before['custom'],$plan['custom_explicit']);
        $data=$current;$changed=false;
        foreach ($plan['article_changes'] as $name=>$value) { if (!self::same($current[$name] ?? null,$value)) { $changed=true; } $data[$name]=$value; }
        if ($changed) {
            $model=$this->model();$model->setState('article.id',$id);
            if (!$model->save($data)) { throw new \RuntimeException((string)$model->getError() ?: 'Joomla не обновила материал.'); }
        }
        $saved=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
        if (!$saved || (int)$saved['catid']!==(int)$before['article']['catid'] || $saved['note']!==$before['article']['note']) { throw new \RuntimeException('Плагин изменил категорию/примечание или удалил материал.'); }
        foreach ($plan['article_changes'] as $name=>$value) { if (!self::same($saved[$name] ?? null,$value)) { throw new \RuntimeException('Joomla/workflow изменили импортируемое поле: '.$name); } }
        $this->db->transaction(function() use($id,$plan,$before) {
            $this->ensureOptions($plan);
            $current=$this->db->row('SELECT * FROM '.$this->db->table('jreviews_content').' WHERE contentid='.$id.' FOR UPDATE');
            if (!$current) { throw new \RuntimeException('Запись JReviews удалена во время обновления.'); }
            $this->checkPatch($current,$before['custom'],$plan['custom_explicit']);
            if ($plan['custom_explicit']) { $this->db->validate('jreviews_content',$plan['custom_explicit']);$this->db->update('jreviews_content',$plan['custom_explicit'],'contentid='.$id); }
        });
        return $id;
    }
    private function checkPatch(array $current,array $before,array $changes): void
    {
        foreach ($changes as $name=>$value) { if (!self::same($current[$name] ?? null,$before[$name] ?? null) && !self::same($current[$name] ?? null,$value)) { throw new \RuntimeException('Поле изменено после проверки/прерывания: '.$name.'. Автоматическая перезапись остановлена.'); } }
    }
    public function setPublication(int $id,int $state): void
    {
        if(!in_array($state,[0,1,-2],true))throw new \RuntimeException('Неверный статус публикации.');
        $current=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
        if(!$current)throw new \RuntimeException('Материал удалён.');
        if(!empty($current['checked_out'])&&(int)$current['checked_out']!==(int)Factory::getApplication()->getIdentity()->id)throw new \RuntimeException('Материал редактируется другим пользователем.');
        if((int)$current['state']===$state)return;
        if(!in_array((int)$current['state'],[0,1],true))throw new \RuntimeException('Материал в архиве или корзине. Публикация остановлена.');
        $current['state']=$state;$model=$this->model();$model->setState('article.id',$id);
        if(!$model->save($current))throw new \RuntimeException((string)$model->getError()?:'Joomla не сохранила статус публикации.');
        if((int)$this->db->value('SELECT state FROM '.$this->db->table('content').' WHERE id='.$id)!==$state)throw new \RuntimeException('Workflow изменил статус публикации. Проверьте материал.');
    }
    public function updateImages(int $id,string $slot,string $path,string $before): void
    {
        if(!in_array($slot,['image_intro','image_fulltext'],true))throw new \RuntimeException('Неверное назначение изображения Joomla.');
        $current=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
        if(!$current)throw new \RuntimeException('Материал для изображения удалён.');
        if(!empty($current['checked_out'])&&(int)$current['checked_out']!==(int)Factory::getApplication()->getIdentity()->id)throw new \RuntimeException('Материал редактируется другим пользователем.');
        $images=json_decode($current['images']?:'{}',true,32,JSON_THROW_ON_ERROR);
        if(!is_array($images))throw new \RuntimeException('Повреждены настройки изображений Joomla.');
        $value=(string)($images[$slot]??'');
        if($value!==$before&&$value!==$path)throw new \RuntimeException('Изображение Joomla изменено после проверки. Автоматическая перезапись остановлена.');
        if($value===$path)return;
        $images[$slot]=$path;$current['images']=json_encode($images,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $model=$this->model();$model->setState('article.id',$id);
        if(!$model->save($current))throw new \RuntimeException((string)$model->getError()?:'Joomla не сохранила изображение.');
        $saved=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);$verified=json_decode($saved['images']??'{}',true);
        if(($verified[$slot]??'')!==$path)throw new \RuntimeException('Joomla или плагин изменили импортируемое изображение.');
    }
    private static function same($a,$b): bool { return (string)$a===(string)$b; }
    public function heldArticle(array $plan,int $knownId): int
    {
        $article=$plan['article'];
        CategoryAssets::assertValid($this->db,(int)$article['catid']);
        $matches=$this->db->rows('SELECT * FROM '.$this->db->table('content').' WHERE note='.$this->db->q($plan['marker']).' AND catid='.(int)$article['catid'].' LIMIT 2');
        if (count($matches)>1) { throw new \RuntimeException('Неоднозначный маркер восстановления; требуется ручная проверка.'); }
        if ($matches) {
            $found=$matches[0];
            if (($knownId && (int)$found['id']!==$knownId) || $found['title']!==$article['title'] || (int)$found['created_by']!==(int)$article['created_by']) { throw new \RuntimeException('Карточка изменена после прерывания импорта. Автовосстановление остановлено.'); }
            $this->verifyOwned((int)$found['id'],$plan);
            if(($found['publish_up']??'')==='9999-12-31 23:59:59'||empty($found['asset_id'])){
                $held=$found;$held['state']=0;$held['publish_up']=null;$held['publish_down']=null;
                $model=$this->model();$model->setState('article.id',(int)$found['id']);
                $this->saveHeld($model,$held,$plan);
                $this->ensureHeld((int)$found['id'],$plan);
                if(!$this->db->value('SELECT item_id FROM '.$this->db->table('workflow_associations')." WHERE extension='com_content.article' AND item_id=".(int)$found['id'])&&method_exists($model,'workflowCleanupBatchMove'))$model->workflowCleanupBatchMove((int)$found['id'],(int)$found['id']);
            }
            return (int)$found['id'];
        }
        if ($knownId) { throw new \RuntimeException('Созданный материал удалён или изменён. Автоматическое повторное создание заблокировано.'); }
        $data=$article;
        // Hold publication until the JReviews relations are complete. This is separate from requested defaults.
        $data['id']=0; $data['state']=0; $data['publish_up']=null; $data['publish_down']=null;
        $data+=['images'=>'{}','urls'=>'{}','attribs'=>'{}','metadata'=>'{}'];
        $model=$this->model(); $model->setState('article.id',0);
        $this->saveHeld($model,$data,$plan);
        $id=(int)$model->getState('article.id');
        if (!$id) { $id=(int)$this->db->value('SELECT id FROM '.$this->db->table('content').' WHERE note='.$this->db->q($plan['marker']).' AND catid='.(int)$article['catid'].' ORDER BY id DESC LIMIT 1'); }
        if (!$id) { throw new \RuntimeException('Joomla не вернула ID материала. Повторный запуск проверит маркер восстановления.'); }
        $this->ensureHeld($id,$plan);
        return $id;
    }
    private function saveHeld($model,array $data,array $plan): void
    {
        try{if(!$model->save($data))throw new \RuntimeException((string)$model->getError()?:'Joomla не сохранила материал.');}
        catch(\Throwable $error){
            $rows=$this->db->rows('SELECT id,note,title,created_by FROM '.$this->db->table('content').' WHERE note='.$this->db->q($plan['marker']).' AND catid='.(int)$plan['article']['catid'].' LIMIT 2');
            if(count($rows)===1&&$rows[0]['title']===$plan['article']['title']&&(int)$rows[0]['created_by']===(int)$plan['article']['created_by'])$this->db->update('content',['state'=>0],'id='.(int)$rows[0]['id']);
            throw $error;
        }
    }
    private function ensureHeld(int $id,array $plan): void
    {
        $saved=$this->verifyOwned($id,$plan);
        if((int)$saved['state']!==0){
            // Compensate an unexpected publication before reporting the plugin/workflow failure.
            $this->db->update('content',['state'=>0],'id='.$id);
            throw new \RuntimeException('Workflow или плагин опубликовал незавершённый материал. Материал снят с публикации; импорт остановлен.');
        }
    }
    public function completeRelated(int $id,array $plan): void
    {
        $this->verifyOwned($id,$plan);
        $this->ensureOptions($plan);
        $existing=$this->db->row('SELECT * FROM '.$this->db->table('jreviews_content').' WHERE contentid='.$id.' FOR UPDATE');
        if ($existing) {
            // Native plugins may have supplied defaults: keep values not mapped in this import.
            $values=array_merge($existing,$plan['custom_explicit'],['contentid'=>$id]);
            $this->db->validate('jreviews_content',$values); $this->db->update('jreviews_content',$values,'contentid='.$id);
        } else { $this->db->insert('jreviews_content',array_merge($plan['custom'],['contentid'=>$id])); }
        if (!$this->db->value('SELECT listing_id FROM '.$this->db->table('jreviews_listing_totals')." WHERE extension='com_content' AND listing_id=".$id.' FOR UPDATE')) {
            $this->db->insert('jreviews_listing_totals',$this->db->completeJReviewsRow('jreviews_listing_totals',['listing_id'=>$id,'extension'=>'com_content']));
        }
    }
    private function ensureOptions(array $plan): void
    {
        foreach ($plan['new_options'] ?? [] as $option) {
            $matches=$this->db->rows('SELECT value,control_field FROM '.$this->db->table('jreviews_fieldoptions').' WHERE fieldid='.(int)$option['fieldid'].' AND (text='.$this->db->q($option['text']).' OR value='.$this->db->q($option['value']).') FOR UPDATE');
            if ($matches) {
                if (count($matches)!==1 || $matches[0]['value']!==$option['value'] || trim((string)($matches[0]['control_field']??''))!=='') { throw new \RuntimeException('Вариант списка изменился после проверки: '.$option['text'].'. Нужна новая проверка.'); }
                continue;
            }
            $option=array_replace($this->db->defaults('jreviews_fieldoptions'),$option);
            $option['ordering']=1+(int)$this->db->value('SELECT MAX(ordering) FROM '.$this->db->table('jreviews_fieldoptions').' WHERE fieldid='.(int)$option['fieldid']);
            $this->db->validate('jreviews_fieldoptions',$option);
            $this->db->insert('jreviews_fieldoptions',$option);
        }
    }
    public function finish(int $id,array $plan): void
    {
        $current=$this->verifyOwned($id,$plan);
        foreach (['introtext','fulltext'] as $name) {
            if ($current[$name]!==$plan['article'][$name]) { throw new \RuntimeException('Текст созданного материала отличается от источника (плагин или ручная правка). Публикация остановлена: '.$name); }
        }
        // Only update the article owned by this exact import row, never a previously existing card.
        $data=$current;
        foreach (['state','publish_up','publish_down'] as $name) { $data[$name]=$plan['article'][$name]; }
        $model=$this->model(); $model->setState('article.id',$id);
        if (!$model->save($data)) { throw new \RuntimeException((string)$model->getError() ?: 'Не удалось завершить материал.'); }
        $saved=$this->verifyOwned($id,$plan);
        if ((int)$saved['state']!==(int)$plan['article']['state'] || ($saved['publish_up'] ?? '')!==($plan['article']['publish_up'] ?? '') || ($saved['publish_down'] ?? '')!==($plan['article']['publish_down'] ?? '')) {
            throw new \RuntimeException('Workflow/плагин Joomla изменил статус или даты. Проверьте созданный материал вручную.');
        }
        // Native JReviews listings in the supplied database inherit category ACL with asset_id=0.
        if ((int)$saved['asset_id']>0 && !$this->db->value('SELECT id FROM '.$this->db->table('assets').' WHERE id='.(int)$saved['asset_id'].' AND name='.$this->db->q('com_content.article.'.$id))) { throw new \RuntimeException('Не найдена указанная связь ACL asset.'); }
        if (!$this->db->value('SELECT item_id FROM '.$this->db->table('workflow_associations')." WHERE extension='com_content.article' AND item_id=".$id)) { throw new \RuntimeException('Нет связи Joomla workflow. Проверьте workflow категории.'); }
    }
    private function verifyOwned(int $id,array $plan): array
    {
        $current=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
        if (!$current || $current['note']!==$plan['marker'] || (int)$current['catid']!==(int)$plan['article']['catid'] || $current['title']!==$plan['article']['title'] || (int)$current['created_by']!==(int)$plan['article']['created_by']) {
            throw new \RuntimeException('Материал не принадлежит этой записи импорта либо изменён вручную.');
        }
        if (!empty($current['checked_out']) && (int)$current['checked_out']!==(int)Factory::getApplication()->getIdentity()->id) { throw new \RuntimeException('Материал редактируется другим пользователем.'); }
        return $current;
    }
}
