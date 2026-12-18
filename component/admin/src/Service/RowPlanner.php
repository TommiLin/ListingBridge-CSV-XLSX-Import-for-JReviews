<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Filter\OutputFilter;
use Joomla\CMS\Filter\InputFilter;

/** Pure preparation and read-only validation; never creates articles/options/schema. */
class RowPlanner
{
    private Database $db;
    private Catalog $catalog;
    public function __construct(Database $db,Catalog $catalog) { $this->db=$db; $this->catalog=$catalog; }
    public function plan(array $raw,array $headers,array $settings,string $jobId,int $rowId): array
    {
        if (!$raw || count(array_filter($raw,static fn($v)=>$v!==''))===0) { return ['action'=>'skip','skip'=>true,'message'=>'Empty record.']; }
        if (count($raw)>count($headers)) { throw new \RuntimeException('The row has more columns than the header.'); }
        $match=(new UpdatePlanner($this->db,$this->catalog))->plan($raw,$headers,$settings,$jobId,$rowId);
        if ($match!==null) { return $match; }
        if(($settings['mode']??'create')==='auto'&&($settings['title_fallback']??true)&&in_array($settings['match']??'id',['id','source_key'],true)&&($settings['_id_decision']??'')!=='create'){
            $fallback=$settings;$fallback['match']='title';
            $mapped=self::mappedValues($raw,$settings);$category=!empty($settings['category_from_file'])?($mapped['catid']??''):(int)($settings['category_id']??0);if(trim((string)$category)==='')$category=(int)($settings['category_id']??0);
            if(trim((string)($mapped['title']??''))!==''&&(trim((string)$category)!==''&&trim((string)$category)!=='0')){
                $match=(new UpdatePlanner($this->db,$this->catalog))->plan($raw,$headers,$fallback,$jobId,$rowId);
                if($match!==null)return $match;
            }
        }
        $raw=array_pad($raw,count($headers),''); $data=$settings['defaults'];
        $data=array_replace($data,self::mappedValues($raw,$settings));
        $updating=isset($settings['_update_id']);
        $changed=array_flip($settings['_update_fields'] ?? []);
        $check=static fn(string $name): bool => !$updating || isset($changed[$name]);
        $title=$check('title')?trim(preg_replace('/\s+/u',' ',strip_tags((string)($data['title'] ?? '')))):(string)$data['title'];
        if ($title==='') { throw new \RuntimeException('Article title is missing.'); }
        $category=!empty($settings['category_from_file']) && empty($settings['_category_resolved'])?$this->catalog->resolveCategory($data['catid'] ?? '',(int)$settings['category_id'],$settings['category_map'] ?? []):$this->positive($data['catid'] ?? $settings['category_id'],'category'); $this->catalog->category($category);
        $owner=$check('created_by')?$this->positive($data['created_by'] ?? $settings['owner_id'],'author'):(int)($data['created_by'] ?? 0);
        if ($check('created_by') && !$this->db->value('SELECT id FROM '.$this->db->table('users').' WHERE id='.$owner.' AND block=0')) { throw new \RuntimeException('Author not found or blocked: '.$owner); }
        $state=(string)($data['state'] ?? $settings['state']);
        if (!in_array($state,['0','1'],true)) { throw new \RuntimeException('New articles may only use status 0 or 1.'); }
        $created=$check('created')?$this->date($data['created'] ?? gmdate('Y-m-d H:i:s'),false):($data['created'] ?? null);
        $publish=$check('publish_up')?$this->date($data['publish_up'] ?? $created,true):($data['publish_up'] ?? null);
        $expire=$check('publish_down')?$this->date($data['publish_down'] ?? '',true):($data['publish_down'] ?? null);
        if (($check('publish_up') || $check('publish_down')) && $publish && $expire && $publish!=='0000-00-00 00:00:00' && $expire!=='0000-00-00 00:00:00' && $publish>$expire) { throw new \RuntimeException('Publication ends before it starts.'); }
        $access=$check('access')?$this->positive($data['access'] ?? 1,'access level'):(int)($data['access'] ?? 0);
        if ($check('access') && !$this->db->value('SELECT id FROM '.$this->db->table('viewlevels').' WHERE id='.$access)) { throw new \RuntimeException('Access level not found.'); }
        $language=(string)($data['language'] ?? '*');
        if ($check('language')) {
            $language=trim($language);
            if (!$updating && $language==='') { $language='*'; }
            if ($language!=='*' && !$this->db->value('SELECT lang_id FROM '.$this->db->table('languages').' WHERE lang_code='.$this->db->q($language).' AND published=1')) { throw new \RuntimeException('Language is not installed or published: '.($language===''?'[empty]':$language)); }
        }
        $marker='listingbridge-import:'.hash('sha256',$jobId.':'.$rowId);
        $alias=OutputFilter::stringURLSafe((string)($data['alias'] ?? $title));
        if ($alias==='') { $alias='company-'.substr(hash('sha256',$title),0,12); }
        $collision=$this->db->row('SELECT id,note FROM '.$this->db->table('content').' WHERE catid='.$category.' AND alias='.$this->db->q($alias).' LIMIT 1');
        if ($collision && (int)$collision['id']!==(int)($settings['_update_id'] ?? 0) && $collision['note']!==$marker) { $alias=mb_substr($alias,0,360).'-'.substr(hash('sha256',$marker),0,12); }
        $article=['id'=>0,'title'=>$title,'alias'=>$alias,'catid'=>$category,'created_by'=>$owner,'created'=>$created,'publish_up'=>$publish,'publish_down'=>$expire,'introtext'=>$this->html((string)($data['introtext'] ?? '')),'fulltext'=>$this->html((string)($data['fulltext'] ?? '')),'metakey'=>strip_tags((string)($data['metakey'] ?? '')),'metadesc'=>strip_tags((string)($data['metadesc'] ?? '')),'state'=>(int)$state,'access'=>$access,'language'=>$language,'note'=>$marker,'featured'=>0];
        if ($updating) {
            $article=array_replace(array_intersect_key($data,array_flip(Catalog::STANDARD)),array_intersect_key($article,$changed));
            $article['id']=0;$article['note']=$marker;
        }
        $this->db->validate('content',$updating?array_intersect_key($article,$changed):array_diff_key($article,['id'=>true]));
        $fields=$this->catalog->fields($category);
        if ($settings['copy_name']) {
            foreach (['jr_name','jr_nameagensy'] as $name) { if (isset($fields[$name]) && !in_array($name,$settings['skip_fields'] ?? [],true) && (!isset($data[$name]) || $data[$name]==='')) { $data[$name]=$title; } }
        }
        $custom=[];$newOptions=[];$optionSkipped=[];$skippedOptionValues=[];$skippedFields=[];$issues=[];
        foreach ($data as $name=>$value) {
            if (!str_starts_with($name,'jr_')) { continue; }
            if (!isset($fields[$name])) { if (!empty($settings['category_from_file'])) { continue; }throw new \RuntimeException('Field does not belong to this listing type: '.$name); }
            $field=$fields[$name];
            if ($field['control_field']!=='' || $field['group_control_field']!=='') { throw new \RuntimeException('Conditional fields/groups are not supported yet: '.$name); }
            if (in_array($field['type'],['select','selectmultiple','checkboxes','radiobuttons'],true)) {
                $parts=self::options((string)$value); $values=[];
                if (in_array($field['type'],['select','radiobuttons'],true) && count($parts)>1) { throw new \RuntimeException('Only one option is allowed in this field: '.$name); }
                foreach ($parts as $part) {
                    try{$resolved=$this->resolveOption($field,$part,$settings);}catch(ActionRequired $e){$issues=array_merge($issues,$e->issues);continue;}
                    if ($resolved['action']==='skip') { $skippedOptionValues[]=['field'=>$name,'source'=>$part]; $optionSkipped[$name]=($optionSkipped[$name] ?? true)&&!empty($resolved['allow_empty']);continue; }
                    if (isset($resolved['new_option']))$newOptions[]=$resolved['new_option'];
                    $values[]=$resolved['value'];
                }
                if (!$values && $parts && isset($optionSkipped[$name])) { $skippedFields[]=$name;if($updating)continue;if($field['required']&&!$optionSkipped[$name])$issues[]=['field'=>$name,'title'=>$field['title'],'source'=>implode(', ',$parts),'kind'=>'allow_empty','sources'=>$parts,'message'=>'Required field: confirm permission to leave it empty for new articles.']; }
                $custom[$name]=$values?'*'.implode('*',array_unique($values)).'*':'';
            } elseif (in_array($field['type'],['text','textarea','website','email','integer','decimal','date'],true)) {
                $value=trim((string)$value);
                if ($field['type']==='integer' && $value!=='' && !preg_match('/^-?\d+$/D',$value)) { throw new \RuntimeException('Invalid integer: '.$name); }
                if ($field['type']==='decimal' && $value!=='' && !preg_match('/^-?\d+(?:\.\d+)?$/D',$value)) { throw new \RuntimeException('Invalid number: '.$name); }
                if ($field['type']==='email' && $value!=='' && !filter_var($value,FILTER_VALIDATE_EMAIL)) { throw new \RuntimeException('Invalid email: '.$name); }
                if ($field['type']==='website' && $value!=='' && !WebsiteUrl::valid($value)) { throw new \RuntimeException('Invalid website URL: '.$name); }
                if ($field['type']==='date' && $value!=='') { $date=$this->date($value,false); if (substr($date,11)!=='00:00:00') { throw new \RuntimeException('A date field must not include a time: '.$name); } $value=substr($date,0,10); }
                $allowHtml=in_array($field['type'],['text','textarea'],true) && !empty($field['params']['allow_html']);
                $custom[$name]=$allowHtml?$this->html($value):strip_tags($value);
                if ($value==='' && in_array($field['type'],['integer','decimal','date'],true)) { $custom[$name]=null; }
                if (($field['params']['valid_regex'] ?? '')!=='' && $custom[$name]!=='') { $this->regex($custom[$name],(string)$field['params']['valid_regex'],$name,$field['type']==='website'); }
            } else { throw new \RuntimeException('Unsupported field type: '.$name.' / '.$field['type']); }
            if ((int)$field['maxlength']>0 && mb_strlen((string)$custom[$name])>(int)$field['maxlength']) { throw new \RuntimeException('Field length exceeded: '.$name); }
        }
        if($issues)throw new ActionRequired(implode("\n",array_column($issues,'message')),$issues,['article'=>['id'=>(int)($settings['_update_id']??0),'title'=>$title,'catid'=>$category],'target_action'=>$updating?'update':'create']);
        foreach ($fields as $name=>$field) {
            if ($field['required'] && !in_array($name,$settings['skip_fields'] ?? [],true) && empty($optionSkipped[$name]) && (!$updating || array_key_exists($name,$custom)) && ($custom[$name] ?? '')==='') { throw new \RuntimeException('Required field is empty: '.$name.' ('.$field['title'].')'); }
        }
        $explicit=$custom;
        if ($updating) { $this->db->validate('jreviews_content',$custom); }
        else {
            $author=$this->db->row('SELECT email FROM '.$this->db->table('users').' WHERE id='.$owner);
            $custom=$this->db->completeJReviewsRow('jreviews_content',$custom+['email'=>(string)($author['email'] ?? '')]);
            $this->db->completeJReviewsRow('jreviews_listing_totals',[]);
        }
        $fingerprint=hash('sha256','title:'.$category.'\0'.mb_strtolower($title,'UTF-8'));
        $keys=[$fingerprint]; $source=trim((string)($data['source_key'] ?? ''));
        if (strlen($source)>500) { throw new \RuntimeException('External key is too long.'); }
        $sourceFingerprint=$source!==''?hash('sha256','source:'.$settings['source_namespace'].'\0'.$source):'';
        if ($sourceFingerprint!=='') { $keys[]=$sourceFingerprint; }
        $media=array_intersect_key($data,array_flip(Catalog::MEDIA))?(new MediaPlanner($this->db))->plan(array_replace($data,['title'=>$title]),(int)($settings['_update_id']??0),$settings['media_filename']??'keep',$settings['media_action']??'default',!empty($settings['media_main']),$marker,$settings['media_source']??'url',($settings['media_source']??'url')==='upload'?($settings['media_upload_id']??$jobId):($settings['media_folder']??''),$settings['media_bundle_map']??[]):[];
        return ['media'=>$media,'action'=>'create','skip'=>false,'article'=>$article,'custom'=>$custom,'custom_explicit'=>$explicit,'new_options'=>$newOptions,'skipped_values'=>$skippedFields,'skipped_option_values'=>$skippedOptionValues,'fingerprint'=>$fingerprint,'source_fingerprint'=>$sourceFingerprint,'keys'=>$keys,'marker'=>$marker];
    }
    public function resolveOption(array $field,string $source,array $settings): array
    {
        $rule=null;foreach ($settings['option_mapping'][$field['name']] ?? [] as $entry) { if ($entry['source']===$source) { $rule=$entry;break; } }
        $action=$rule['action'] ?? 'exact';
        if ($action==='skip')return ['action'=>'skip','allow_empty'=>!empty($rule['allow_empty'])];
        $target=$action==='map'?(string)$rule['target']:$source;
        $matches=$this->db->rows('SELECT value,control_field FROM '.$this->db->table('jreviews_fieldoptions').' WHERE fieldid='.(int)$field['fieldid'].' AND '.($action==='map'?'value='.$this->db->q($target):'(text='.$this->db->q($target).' OR value='.$this->db->q($target).')'));
        if (count($matches)===1 && trim((string)($matches[0]['control_field']??''))==='')return ['action'=>'map','value'=>$matches[0]['value']];
        if (!$matches && $action==='exact') {
            $recognition=$this->recognizeEmployeeOption($field,$source);
            if(isset($recognition['match']))return ['action'=>'map','value'=>$recognition['match']['value']];
        }
        if (!$matches && ($action==='create'||($action==='exact'&&!empty($settings['create_options'])))) {
            $label=mb_strtoupper(mb_substr($source,0,1,'UTF-8'),'UTF-8').mb_substr($source,1,null,'UTF-8');
            if ($label!==$source) {
                $matches=$this->db->rows('SELECT value,control_field FROM '.$this->db->table('jreviews_fieldoptions').' WHERE fieldid='.(int)$field['fieldid'].' AND (text='.$this->db->q($label).' OR value='.$this->db->q($label).')');
                if (count($matches)===1 && trim((string)($matches[0]['control_field']??''))==='')return ['action'=>'map','value'=>$matches[0]['value']];
                if ($matches) {
                    $message='Option not found or ambiguous: '.$field['name'].' = '.$source.'. Open Field values to map, create or skip this value.';
                    throw new ActionRequired($message,[['field'=>$field['name'],'title'=>$field['title']??$field['name'],'source'=>$source,'message'=>$message]]);
                }
            }
            $option=['fieldid'=>(int)$field['fieldid'],'text'=>$label,'value'=>'lb-'.substr(hash('sha256',$field['fieldid'].':'.$label),0,32),'control_field'=>'','control_value'=>''];
            $this->db->validate('jreviews_fieldoptions',$option);return ['action'=>'create','value'=>$option['value'],'new_option'=>$option];
        }
        $message='Option not found or ambiguous: '.$field['name'].' = '.$source.'. Open Field values to map, create or skip this value.';throw new ActionRequired($message,[['field'=>$field['name'],'title'=>$field['title']??$field['name'],'source'=>$source,'message'=>$message]]);
    }
    public function recognizeEmployeeOption(array $field,string $source,?array $options=null): array
    {
        if(($field['name']??'')!=='jr_numberofemployees')return [];
        $key=self::employeeRange($source);if($key===null)return [];
        $options??=$this->db->rows('SELECT text,value,control_field FROM '.$this->db->table('jreviews_fieldoptions').' WHERE fieldid='.(int)$field['fieldid'].' ORDER BY text,value,optionid');
        $exact=[];$similar=[];$family=static fn($kind)=>in_array($kind,['gt','gte','lower'],true)?'lower':(in_array($kind,['lt','lte','upper'],true)?'upper':$kind);
        foreach($options as $option){if(trim((string)($option['control_field']??''))!=='')continue;$target=self::employeeRange($option['text']);if($target===null)continue;if($target===$key)$exact[]=$option;elseif($family($target[0])===$family($key[0])&&array_slice($target,1)===array_slice($key,1))$similar[]=$option;}
        if(count($exact)===1)return ['match'=>$exact[0]];
        if(!$exact&&count($similar)===1)return ['suggestion'=>$similar[0]];
        return [];
    }
    public static function employeeRange(string $text): ?array
    {
        if(preg_match('/\d{10}/',$text))return null;
        $text=mb_strtolower(trim($text),'UTF-8');$text=preg_replace('/[\x{00a0}\x{202f}]/u',' ',$text);
        $text=preg_replace('/(?<=\d) (?=\d{3}(?:\D|$))/u','',$text);
        $text=preg_replace(ImportLexicon::get('pattern_0'),'',$text);
        $text=preg_replace('/\s+/u',' ',trim($text));$text=str_replace(['–','—','−'],'-',$text);
        if(preg_match(ImportLexicon::get('pattern_1'),$text,$m))return (int)$m[1]<(int)$m[2]?['range',(int)$m[1],(int)$m[2]]:null;
        if(preg_match(ImportLexicon::get('pattern_2'),$text,$m))return ['gte',(int)$m[1]];
        if(preg_match(ImportLexicon::get('pattern_3'),$text,$m))return ['lte',(int)$m[1]];
        foreach(['gte'=>ImportLexicon::get('pattern_4'),'lte'=>ImportLexicon::get('pattern_5'),'gt'=>ImportLexicon::get('pattern_6'),'lt'=>ImportLexicon::get('pattern_7'),'upper'=>ImportLexicon::get('pattern_8'),'lower'=>ImportLexicon::get('pattern_9')] as $kind=>$prefix){if(preg_match('/^'.$prefix.'\s*(\d+)$/u',$text,$m))return [$kind,(int)$m[1]];}
        return null;
    }
    public static function cleanOptionMapping($input,array $fields): array
    {
        if (!is_array($input))throw new \RuntimeException('Invalid value mapping.');
        $clean=[];$total=0;
        foreach ($input as $name=>$entries) {
            if (!isset($fields[$name])||!in_array($fields[$name]['type'],['select','selectmultiple','checkboxes','radiobuttons'],true)||!is_array($entries))throw new \RuntimeException('Invalid field for value mapping.');
            $seen=[];
            foreach ($entries as $entry) {
                if (!is_array($entry)||!is_string($entry['source']??null)||trim($entry['source'])===''||strlen($entry['source'])>4096||!in_array($entry['action']??'', ['map','create','skip'],true)||++$total>5000)throw new \RuntimeException('Invalid decision for a field value.');
                $source=trim($entry['source']);if(isset($seen[$source]))throw new \RuntimeException('Duplicate source value in mapping.');$seen[$source]=true;
                $target=$entry['target']??'';if(!is_string($target)||strlen($target)>4096||($entry['action']==='map'&&$target===''))throw new \RuntimeException('Choose an existing field option.');
                $clean[$name][]=['source'=>$source,'action'=>$entry['action'],'target'=>$target,'allow_empty'=>filter_var($entry['allow_empty']??false,FILTER_VALIDATE_BOOLEAN)];
            }
        }return $clean;
    }
    public static function optionRulesForRow(array $raw,array $settings): array
    {
        $data=array_replace($settings['defaults']??[],self::mappedValues($raw,$settings));$snapshot=[];
        foreach($settings['option_mapping']??[] as $name=>$rules){if(!isset($data[$name]))continue;try{$parts=self::options((string)$data[$name]);}catch(\Throwable $e){continue;}foreach($rules as $rule)if(in_array($rule['source'],$parts,true))$snapshot[$name][]=$rule;}
        return $snapshot;
    }
    public function duplicate(array $plan,string $jobId,int $rowId,bool $duringValidation): ?string
    {
        if (($plan['action'] ?? '')==='update') {
            if ($this->db->value('SELECT id FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($jobId).' AND id<'.$rowId.' AND fingerprint='.$this->db->q($plan['fingerprint'])." AND status IN ('valid_update','updated','creating','incomplete') LIMIT 1")) { return 'Repeated update target in this file. The first eligible row is processed; later copies are skipped.'; }
            return null;
        }
        if (!empty($plan['skip'])) { return $plan['message']; }
        foreach ($plan['keys'] as $key) {
            $record=$this->db->row('SELECT * FROM '.$this->db->table('listingbridge_keys').' WHERE fingerprint='.$this->db->q($key));
            if (!$record || ($record['job_id']===$jobId && (int)$record['row_id']===$rowId)) { continue; }
            if (self::staleKey($this->db,$record)) { continue; }
            if ($record['status']!=='created') { throw new \RuntimeException('Key reserved by unfinished job '.$record['job_id'].'. Recover that job first.'); }
            return 'Article already linked to a previous import: Joomla ID #'.(int)$record['article_id'].'. Matched: '.($key===($plan['source_fingerprint']??'')?'external source key':'title and category').'. This is the Joomla ID, not a file row number.';
        }
        $article=$plan['article'];
        $found=$this->db->rows('SELECT id,note FROM '.$this->db->table('content').' WHERE catid='.(int)$article['catid'].' AND title='.$this->db->q($article['title'])." AND (state<>-2 OR id NOT IN (SELECT article_id FROM ".$this->db->table('listingbridge_keys')." WHERE status='rolled_back')) LIMIT 2");
        foreach ($found as $row) { if ($row['note']!==$plan['marker']) { return 'Title already exists in this category; ID '.(int)$row['id']; } }
        $where='fingerprint='.$this->db->q($plan['fingerprint']);
        if ($plan['source_fingerprint']!=='') { $where.=' OR source_fingerprint='.$this->db->q($plan['source_fingerprint']); }
        if ($duringValidation && $this->db->value('SELECT id FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($jobId).' AND id<'.$rowId.' AND ('.$where.") AND status IN ('valid','created') LIMIT 1")) { return 'Repeated title or external key in this file. The first eligible row is processed; later copies are skipped.'; }
        return null;
    }
    public static function assignments(array $settings): array
    {
        if (isset($settings['field_mapping'])) { return $settings['field_mapping']; }
        $result=[];foreach ($settings['mapping'] ?? [] as $index=>$target) { if ($target!=='') { $result[$target]=(int)$index; } }
        return $result;
    }
    public static function mappedValues(array $raw,array $settings,bool $includeEmpty=false): array
    {
        $result=[];
        foreach (self::assignments($settings) as $target=>$index) {
            if (in_array($target,$settings['skip_fields'] ?? [],true)) { continue; }
            $value=$raw[(int)$index] ?? '';
            if(!empty($settings['transfer_media_only']) && in_array($target,MediaPlanner::TARGETS,true)){
                $value=self::bundledMediaValue((string)$value,$target,$settings['media_bundle_map']??[]);
                // An unavailable image is absent, including when empty fields are displayed or cleared.
                if($value===null)continue;
            }
            if ($includeEmpty || $value!=='' || (isset($settings['_include_clear']) && in_array($target,$settings['clear_fields'] ?? [],true))) { $result[$target]=$value; }
        }
        return $result;
    }
    /** Keep only references backed by files in the transfer archive. */
    public static function bundledMediaValue(string $value,string $target,array $map): ?string
    {
        if(trim($value)==='' || !$map)return null;
        try{$references=MediaPlanner::references($value,$target);}
        catch(\RuntimeException $error){return null;}
        $present=array_values(array_filter($references,static fn($reference)=>isset($map[$reference])));
        if(!$present)return null;
        if(str_starts_with(trim($value),'['))return json_encode($present,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
        return implode("\n",$present);
    }
    /** A completed journal key whose article was deleted in Joomla no longer blocks a new import. */
    public static function staleKey(Database $db,array $record): bool
    {
        if(($record['status']??'')==='rolled_back')return !$db->value('SELECT id FROM '.$db->table('content').' WHERE id='.(int)($record['article_id']??0).' AND state<>-2');
        return ($record['status'] ?? '')==='created' && (int)($record['article_id'] ?? 0)>0 && !$db->value('SELECT id FROM '.$db->table('content').' WHERE id='.(int)$record['article_id']);
    }
    private function positive($value,string $name): int
    {
        if (!preg_match('/^\d+$/D',(string)$value) || (float)$value>PHP_INT_MAX || (int)$value<1) { throw new \RuntimeException('Invalid value: '.$name); }
        return (int)$value;
    }
    private function html(string $value): string
    {
        $filter=InputFilter::getInstance(['p','br','strong','b','em','i','u','ul','ol','li','a','h2','h3','h4','blockquote','table','thead','tbody','tr','td','th','span'],['href','title','target','rel','colspan','rowspan'],0,0,1);
        return ComponentHelper::filterText($filter->clean($value,'HTML'));
    }
    private function regex(string $value,string $pattern,string $name,bool $website=false): void
    {
        if($website&&$pattern==='FILTER_VALIDATE_URL'){if(!WebsiteUrl::valid($value))throw new \RuntimeException('Field validation failed: '.$name);return;}
        $filters=['FILTER_VALIDATE_INT'=>FILTER_VALIDATE_INT,'FILTER_VALIDATE_FLOAT'=>FILTER_VALIDATE_FLOAT,'FILTER_VALIDATE_EMAIL'=>FILTER_VALIDATE_EMAIL,'FILTER_VALIDATE_URL'=>FILTER_VALIDATE_URL];
        if (isset($filters[$pattern])) { if (filter_var($value,$filters[$pattern])===false) { throw new \RuntimeException('Field validation failed: '.$name); } return; }
        if (strlen($value)>100000 || strlen($pattern)>4000) { throw new \RuntimeException('Regex validation size exceeded: '.$name); }
        $old=ini_get('pcre.backtrack_limit'); ini_set('pcre.backtrack_limit','100000');
        try { $ok=@preg_match('~'.str_replace('~','\\~',$pattern).'~iu',$value); }
        finally { ini_set('pcre.backtrack_limit',(string)$old); }
        if ($ok!==1) { throw new \RuntimeException('Field format validation failed: '.$name); }
    }
    private function date($value,bool $nullable): ?string
    {
        $value=trim((string)$value);
        if ($value==='' && $nullable) { return null; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)) { $value.=' 00:00:00'; }
        $date=\DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new \DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d H:i:s')!==$value || (int)$date->format('Y')<1900) { throw new \RuntimeException('Dates must use YYYY-MM-DD or YYYY-MM-DD HH:MM:SS (UTC).'); }
        return $value;
    }
    public static function options(string $text): array
    {
        $text=trim($text); if ($text==='') { return []; }
        if ($text[0]==='[') { $parts=json_decode($text,true,32,JSON_THROW_ON_ERROR); if (!is_array($parts) || !array_is_list($parts)) { throw new \RuntimeException('Options must be a JSON array.'); } }
        elseif ($text[0]==='*' && str_ends_with($text,'*')) { $parts=explode('*',trim($text,'*')); }
        elseif (preg_match('/[\r\n\t]/',$text)) {
            // Spreadsheet lists: blank lines and tabs separate options; commas inside labels remain intact.
            $parts=preg_split('/[\r\n\t]+/',$text);
        }
        else {
            // Import syntax: escaped comma is part of the option label.
            $parts=preg_split('/(?<!\\\\),/',$text);
            $parts=array_map(static fn($v)=>str_replace('\\,',',',$v),$parts);
        }
        foreach ($parts as $part) { if (!is_scalar($part)) { throw new \RuntimeException('Invalid option value.'); } }
        return array_values(array_filter(array_map(static fn($v)=>trim((string)$v),$parts),static fn($v)=>$v!==''));
    }
}
