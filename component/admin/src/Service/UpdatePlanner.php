<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

/** Matching of existing articles by Joomla ID, journal source key or title. Defaults apply only to new articles. */
class UpdatePlanner
{
    public function __construct(private Database $db,private Catalog $catalog) {}
    public function plan(array $raw,array $headers,array $settings,string $jobId,int $rowId): ?array
    {
        if (!in_array($settings['mode'] ?? 'create',['auto','update'],true)) { return null; }
        $data=RowPlanner::mappedValues($raw,array_replace($settings,['_include_clear'=>true]));
        if (!empty($settings['category_from_file']) && isset($data['catid'])) { $data['catid']=$this->catalog->resolveCategory($data['catid'],(int)$settings['category_id'],$settings['category_map'] ?? []); }
        if(!empty($settings['apply_publication'])&&!array_key_exists('state',$data))$data['state']=(string)$settings['state'];
        $match=(string)($settings['match'] ?? 'id');
        if (!in_array($match,['id','source_key','title','field'],true)) { throw new \RuntimeException('Неверный способ поиска существующих материалов.'); }
        if ($match==='id') {
            $value=trim((string)($data['id'] ?? ''));
            if ($value==='') { return $this->unmatched($settings,'Не указан ID Joomla для обновления.'); }
            if (!preg_match('/^[0-9]+$/D',$value) || (float)$value>PHP_INT_MAX || (int)$value<1) { throw new \RuntimeException('ID Joomla должен быть положительным целым числом.'); }
            $id=(int)$value;
            $current=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
            if (($settings['_id_decision'] ?? '')==='create') {
                $marker='ratework-import:'.hash('sha256',$jobId.':'.$rowId);
                if ($current && $current['note']!==$marker) { throw new \RuntimeException('ID #'.$id.' появился после выбора создания. Нужна новая проверка.'); }
                return null;
            }
            if (!$current) {
                if ($settings['mode']==='update') { return $this->unmatched($settings,'Материал Joomla #'.$id.' не найден; создание отключено.'); }
                // A file ID is a lookup key, never the primary key of a new Joomla article.
                return null;
            }
        } else {
            // Key and title lookups never ask for a decision: no match simply means a new article.
            $id=$match==='title'?$this->byTitle($data,$settings):($match==='field'?$this->byField($data,$settings):$this->bySourceKey($data,$settings,$jobId,$rowId));
            if ($id===0) { return $this->unmatched($settings,'Совпадение по ключу не найдено; создание отключено.'); }
            $current=$this->db->row('SELECT * FROM '.$this->db->table('content').' WHERE id='.$id);
            if (!$current) { return $this->unmatched($settings,'Материал удалён во время проверки; создание отключено.'); }
        }
        if (!in_array((int)$current['state'],[0,1],true)) { throw new \RuntimeException('Материал #'.$id.' находится в архиве/корзине. Сначала восстановите его в Joomla.'); }
        if (empty($settings['category_from_file']) && (int)($settings['category_id'] ?? 0)>0 && (int)$settings['category_id']!==(int)$current['catid']) { throw new \RuntimeException('Материал #'.$id.' относится к другой категории. Выбранная категория ограничивает обновление.'); }
        $heldRow=(int)$this->db->value('SELECT id FROM '.$this->db->table('rateworkimport_rows').' WHERE article_id='.$id.' AND job_id<>'.$this->db->q($jobId)." AND status IN ('creating','incomplete','import_error') LIMIT 1");
        if($heldRow){
            $holder=$this->db->row('SELECT id,job_id FROM '.$this->db->table('rateworkimport_rows').' WHERE id='.$heldRow);
            $message='Карточка относится к незавершённому импорту. Продолжите прежнее задание или очистите его с остановкой, затем повторите проверку.';
            throw new ActionRequired($message,[['kind'=>'job_conflict','field'=>'','source'=>'','message'=>$message]],['article'=>['id'=>$id,'title'=>$current['title'],'catid'=>$current['catid']],'target_action'=>'update','conflict_job'=>$holder['job_id']??'']);
        }
        $custom=$this->db->row('SELECT * FROM '.$this->db->table('jreviews_content').' WHERE contentid='.$id);
        if (!$custom) { throw new \RuntimeException('У материала #'.$id.' нет записи JReviews; автоматическое преобразование не поддержано.'); }
        if (isset($data['catid']) && (int)$data['catid']!==(int)$current['catid']) { throw new \RuntimeException('Перенос существующего материала в другую категорию этим билдом не поддержан.'); }
        $effective=array_intersect_key($current,array_flip(Catalog::STANDARD));
        unset($effective['id'],$effective['source_key']);
        foreach ($data as $name=>$val) { if (!in_array($name,['id','source_key'],true)) { $effective[$name]=$val; } }
        $next=$settings;$next['mode']='create';$next['mapping']=[];$next['field_mapping']=[];$next['defaults']=$effective;$next['copy_name']=false;
        $next['_existing_custom']=$custom;$next['_update_id']=$id;$next['_update_fields']=array_keys($data);
        $next['_category_resolved']=true;
        try{$plan=(new RowPlanner($this->db,$this->catalog))->plan(['update'],['update'],$next,$jobId,$rowId);}catch(ActionRequired $e){$e->context['matched_by']=$match;throw $e;}
        $changes=[];
        foreach ($data as $name=>$val) { if (array_key_exists($name,$plan['article']) && !in_array($name,['id','note'],true) && (string)($current[$name] ?? '')!==(string)($plan['article'][$name] ?? '')) { $changes[$name]=$plan['article'][$name]; } }
        $fields=$this->catalog->fields((int)$current['catid']);
        foreach ($plan['custom_explicit'] as $name=>$value) {
            $before=$custom[$name] ?? '';
            if (in_array($fields[$name]['type'],['selectmultiple','checkboxes'],true)) {
                $a=RowPlanner::options((string)$before);$b=RowPlanner::options((string)$value);sort($a);sort($b);$same=$a===$b;
            } elseif (in_array($fields[$name]['type'],['integer','decimal'],true) && $before!==null && $before!=='' && $value!==null && $value!=='') { $same=$this->numberKey((string)$before)===$this->numberKey((string)$value); }
            else { $same=(string)$before===(string)$value; }
            if ($same) { unset($plan['custom_explicit'][$name]); }
        }
        $plan['action']='update';$plan['article']['id']=$id;$plan['article']['note']=$current['note'];
        $matchKey=$match==='field'?($settings['match_field']??''):$match;
        $plan['article_changes']=$changes;$plan['before']=['article'=>$current,'custom'=>$custom];
        $plan['matched_by']=$match;$plan['matched_value']=$data[$matchKey]??'';
        $plan['keys']=[];$plan['source_fingerprint']='';$plan['fingerprint']=hash('sha256','update:'.$id);
        if (!$changes && !$plan['custom_explicit'] && empty($plan['new_options']) && empty($plan['media'])) {
            return ['action'=>'unchanged','skip'=>true,'message'=>'Изменений нет: выбранные значения совпадают с базой. Запись не выполняется.','article'=>['id'=>$id,'title'=>$current['title'],'catid'=>$current['catid']],'article_changes'=>[],'custom_explicit'=>[],'skipped_values'=>$plan['skipped_values'] ?? [],'skipped_option_values'=>$plan['skipped_option_values'] ?? [],'keys'=>[],'fingerprint'=>$plan['fingerprint'],'source_fingerprint'=>'','matched_by'=>$match,'matched_value'=>$plan['matched_value']];
        }
        return $plan;
    }

    private function unmatched(array $settings,string $message): ?array
    {
        return $settings['mode']==='update'?['action'=>'skip','skip'=>true,'message'=>$message]:null;
    }
    private function numberKey(string $value): string
    {
        $negative=str_starts_with($value,'-');$parts=explode('.',ltrim($value,'-'),2);
        $whole=ltrim($parts[0],'0') ?: '0';$fraction=rtrim($parts[1] ?? '','0');
        return ($negative && ($whole!=='0' || $fraction!=='')?'-':'').$whole.($fraction!==''?'.'.$fraction:'');
    }

    private function byField(array $data,array $settings): int
    {
        $name=(string)($settings['match_field'] ?? '');
        $fields=array_column($this->catalog->allFields(),null,'name');
        if (!isset($fields[$name]) || !in_array($fields[$name]['type'],['text','email','website','integer'],true)) { throw new \RuntimeException('Ключ поиска должен быть текстовым полем, email, сайтом или целым числом JReviews.'); }
        $value=trim((string)($data[$name] ?? ''));
        if ($value==='') { throw new \RuntimeException('Пустой ключ поиска: '.$name); }
        $column=$this->db->driver->quoteName($name);
        $found=$this->db->rows('SELECT c.id FROM '.$this->db->table('content').' c JOIN '.$this->db->table('jreviews_content').' j ON j.contentid=c.id WHERE j.'.$column.'='.$this->db->q($value).' ORDER BY c.id LIMIT 6');
        if (count($found)>1) { throw new \RuntimeException('Ключ '.$name.' = '.$value.' не уникален. ID Joomla: '.implode(', ',array_column($found,'id')).'. Используйте ID Joomla.'); }
        return $found?(int)$found[0]['id']:0;
    }

    /** Existing article of the journal entry written when this component created it; deleted articles free the key. */
    private function bySourceKey(array $data,array $settings,string $jobId,int $rowId): int
    {
        $source=trim((string)($data['source_key'] ?? ''));
        if ($source==='') { return 0; }
        if (strlen($source)>500) { throw new \RuntimeException('Внешний ключ слишком длинный.'); }
        $fingerprint=hash('sha256','source:'.($settings['source_namespace'] ?? 'companies').'\0'.$source);
        $record=$this->db->row('SELECT job_id,row_id,article_id,status FROM '.$this->db->table('rateworkimport_keys').' WHERE fingerprint='.$this->db->q($fingerprint));
        if (!$record || ($record['job_id']===$jobId && (int)$record['row_id']===$rowId)) { return 0; }
        if(($record['status']??'')==='rolled_back'&&RowPlanner::staleKey($this->db,$record))return 0;
        if ($record['status']!=='created') { throw new \RuntimeException('Внешний ключ занят незавершённым заданием '.$record['job_id'].'. Сначала восстановите его.'); }
        $id=(int)$record['article_id'];
        return $id>0 && $this->db->value('SELECT id FROM '.$this->db->table('content').' WHERE id='.$id) ? $id : 0;
    }
    /** One article with the same title in the target category; several matches are an error, never a guess. */
    private function byTitle(array $data,array $settings): int
    {
        $title=trim(preg_replace('/\s+/u',' ',strip_tags((string)($data['title'] ?? ''))));
        if ($title==='') { return 0; }
        $category=(string)($data['catid'] ?? $settings['category_id'] ?? 0);
        if (!preg_match('/^[1-9][0-9]*$/D',$category)) { throw new \RuntimeException('Для поиска по названию нужна категория.'); }
        $found=$this->db->rows('SELECT id FROM '.$this->db->table('content').' WHERE catid='.(int)$category.' AND title='.$this->db->q($title)." AND (state<>-2 OR id NOT IN (SELECT article_id FROM ".$this->db->table('rateworkimport_keys')." WHERE status='rolled_back')) ORDER BY id LIMIT 6");
        if (count($found)>1) { throw new \RuntimeException('Найдено несколько материалов «'.$title.'» в категории #'.$category.': '.implode(', ',array_map(static fn($row)=>'#'.(int)$row['id'],$found)).'. Обновите их по ID Joomla.'); }
        return $found?(int)$found[0]['id']:0;
    }
}
