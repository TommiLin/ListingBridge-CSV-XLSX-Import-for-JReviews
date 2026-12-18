<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

use Joomla\CMS\Factory;

class ImportService
{
    public const RESULT_FILTERS=['staged'=>['staged'],'skipped_only'=>['skipped'],'all'=>[],'create'=>['valid'],'update'=>['valid_update'],'unchanged'=>['unchanged'],'skipped'=>['skipped','duplicate'],'duplicates'=>['duplicate'],'action'=>['action_required'],'errors'=>['source_error','error','import_error','incomplete','action_error'],'rolledback'=>['rolled_back'],'created'=>['created'],'updated'=>['updated'],'missing'=>['missing'],'pending'=>['staged','creating']];
    private const MATCHED=['id'=>'matched by Joomla ID','source_key'=>'matched by external key in the import journal','title'=>'matched by title within the category','field'=>'matched by JReviews field'];
    private Database $db;
    private Catalog $catalog;
    private int $user;
    public function __construct()
    {
        $this->db=new Database(); $this->catalog=new Catalog($this->db);
        $this->user=(int)Factory::getApplication()->getIdentity()->id;
    }
    public function catalog(): array
    {
        $categories=[]; $fields=[]; $allFields=[]; $categoryErrors=[]; $categoryWarnings=[]; $warnings=[];
        try {
            $this->catalog->check();
            $allFields=$this->catalog->allFields();
            $categories=$this->catalog->categories();
            foreach ($categories as $category) {
                $key=(string)$category['id'];
                try { $fields[$key]=$this->catalog->publicFields((int)$category['id']); }
                catch (\Throwable $e) { $fields[$key]=[]; $categoryErrors[$key]=mb_substr($e->getMessage(),0,1800); }
                try{CategoryAssets::assertValid($this->db,(int)$category['id']);}catch(\Throwable $e){$categoryWarnings[$key]=mb_substr($e->getMessage(),0,1800);}
            }
        } catch (\Throwable $e) { $warnings[]='Destination configuration needs review: '.mb_substr($e->getMessage(),0,1800).' The file can be uploaded and parsed; writes are available after fixing the destination.'; }

        if (!class_exists(\ZipArchive::class) || !extension_loaded('simplexml')) { $warnings[]='XLSX is unavailable: PHP zip and SimpleXML are required. You can use CSV.'; }
        return ['categories'=>$categories,'fields'=>$fields,'global_fields'=>$allFields,'setup'=>class_exists(\Joomla\CMS\Component\ComponentHelper::class)?(new AppSettings($this->db))->get():null,'category_errors'=>(object)$categoryErrors,'category_warnings'=>(object)$categoryWarnings,'standard'=>array_merge(Catalog::STANDARD,Catalog::MEDIA),'user_id'=>$this->user,'warnings'=>$warnings,
            'jobs'=>$this->db->rows('SELECT id,filename,status,total,created FROM '.$this->db->table('listingbridge_jobs').' WHERE user_id='.$this->user." AND status NOT IN ('archived','uploading','cancelled') AND COALESCE(JSON_UNQUOTE(JSON_EXTRACT(settings,'$.save_job')),'false')='true' ORDER BY created DESC LIMIT 40"),
            'cleanup_jobs'=>$this->db->rows('SELECT id,filename,status,total,created FROM '.$this->db->table('listingbridge_jobs').' WHERE user_id='.$this->user." AND status NOT IN ('archived','uploading','cancelled') ORDER BY created DESC"),
            'profiles'=>$this->db->rows('SELECT id,title,settings,headers FROM '.$this->db->table('listingbridge_profiles').' WHERE user_id='.$this->user.' ORDER BY id DESC')];
    }
    private function job(string $id): array
    {
        PrivateFiles::path($id,'csv');
        $job=$this->db->row('SELECT * FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($id).' AND user_id='.$this->user);
        if (!$job) { throw new \RuntimeException('Job not found or owned by another user.',404); }
        if (in_array($job['status'],['archived','cancelled'],true)) { throw new \RuntimeException('This job has been cleared. Processing has stopped.',409); }
        foreach (['headers','settings','meta'] as $name) { $job[$name]=json_decode($job[$name],true,64,JSON_THROW_ON_ERROR); }
        return $job;
    }
    private function update(string $id,array $changes): void
    {
        foreach (['headers','settings','meta'] as $name) { if (isset($changes[$name])) { $changes[$name]=self::json($changes[$name]); } }
        $changes['modified']=gmdate('Y-m-d H:i:s');
        $this->db->update('listingbridge_jobs',$changes,'id='.$this->db->q($id).' AND user_id='.$this->user);
    }
    public function upload(?array $file,string $delimiter,bool $saveJob=false,?string $uploadToken=null): array
    {
        if($uploadToken!==null)return $this->db->withLock(function()use($file,$delimiter,$saveJob,$uploadToken){$this->assertUploadTicket($uploadToken);return $this->uploadSource($file,$delimiter,$saveJob,$uploadToken);});
        return $this->db->withLock(fn()=>$this->uploadSource($file,$delimiter,$saveJob));
    }
    private function uploadSource(?array $file,string $delimiter,bool $saveJob,?string $uploadToken=null): array
    {
        $this->verifyUpload($file);
        $size=filesize($file['tmp_name']);
        if (!$size || $size>TransferPackage::SOURCE_LIMIT) { throw new \RuntimeException('Select a nonempty file up to 50 MiB.'); }
        $format=strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION));
        if (!in_array($format,['csv','xlsx'],true)) { throw new \RuntimeException('CSV and XLSX are supported. Save XLS as XLSX or CSV first.'); }
        if (!in_array($delimiter,['auto',',',';',"\t",'|'],true)) { throw new \RuntimeException('Invalid delimiter.'); }
        $id=$uploadToken??bin2hex(random_bytes(16)); $path=PrivateFiles::path($id,$format);
        if (!move_uploaded_file($file['tmp_name'],$path)) { throw new \RuntimeException('Could not save the file in the temporary directory.'); }
        return $this->registerSource($id,$format,(string)$file['name'],$delimiter,$saveJob,[],$uploadToken!==null);
    }

    public function uploadImage(string $id,int $revision,?array $file):array
    {
        return $this->db->withLock(function()use($id,$revision,$file){
            $job=$this->job($id);if((int)$job['revision']!==$revision||!$this->canConfigure($job))throw new \RuntimeException('Image uploads require an editable job. Refresh its status.',409);
            $this->verifyUpload($file);$name=LocalImages::filename((string)$file['name']);$size=filesize($file['tmp_name']);
            if(!$size||$size>ImageDownloader::MAX_BYTES)throw new \RuntimeException('Each image must be non-empty and at most 20 MiB.');
            $directory=LocalImages::folder('upload',$id,true);$count=0;$total=0;foreach(new \FilesystemIterator($directory,\FilesystemIterator::SKIP_DOTS) as $entry){if($entry->isLink()||!$entry->isFile())throw new \RuntimeException('Unexpected upload collection entry.');$count++;if($entry->getFilename()!==$name)$total+=$entry->getSize();}
            $path=EncryptedFiles::file($directory.'/'.$name);if((!is_file($path)&&$count>=LocalImages::MAX_FILES)||$total+$size>LocalImages::MAX_TOTAL)throw new \RuntimeException('Image folder limit: 5000 files or 500 MiB.');
            if(is_link($path))throw new \RuntimeException('Invalid image destination.');
            if(!move_uploaded_file($file['tmp_name'],$path))throw new \RuntimeException('Could not store uploaded image.');@chmod($path,0600);
            $this->db->update('listingbridge_rows',['status'=>'staged','payload'=>'[]','message'=>''],'job_id='.$this->db->q($id)." AND status<>'source_error'");
            $settings=$job['settings'];$settings['media_upload_id']=$id;$settings['media_source']='upload';
            $this->update($id,['settings'=>$settings,'status'=>'staged','revision'=>$revision+1]);return $this->status($id);
        });
    }
    public function reserveUpload(): array
    {
        return $this->db->withLock(function(){
            $this->db->exec('DELETE FROM '.$this->db->table('listingbridge_jobs')." WHERE user_id=".$this->user." AND status='cancelled' AND modified<UTC_TIMESTAMP()-INTERVAL 1 DAY AND JSON_EXTRACT(meta,'$.files_removed')=true");
            $id=bin2hex(random_bytes(16));$now=gmdate('Y-m-d H:i:s');
            $this->db->insert('listingbridge_jobs',['id'=>$id,'user_id'=>$this->user,'filename'=>'','format'=>'pending','status'=>'uploading','headers'=>'[]','settings'=>self::json(['save_job'=>false]),'meta'=>self::json(['upload_ticket'=>true]),'created'=>$now,'modified'=>$now]);
            return ['upload_token'=>$id];
        });
    }
    private function assertUploadTicket(string $id): void
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \RuntimeException('Invalid upload token.',400);
        $row=$this->db->row('SELECT id,status,created FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($id).' AND user_id='.$this->user);
        if(!$row||$row['status']!=='uploading'||strtotime($row['created'].' UTC')<time()-86400)throw new \RuntimeException('Upload cancelled, expired or already completed.',409);
    }
    public function cancelUpload(string $id): array
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \RuntimeException('Invalid upload token.',400);
        return $this->db->withLock(function()use($id){
            $row=$this->db->row('SELECT * FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($id).' AND user_id='.$this->user);
            if(!$row)throw new \RuntimeException('Upload not found.',404);
            if(!in_array($row['status'],['uploading','uploaded','preparing','staged','configured','validating','validated','cancelled'],true))throw new \RuntimeException('This upload has already started importing. Use job cleanup instead.',409);
            if((int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND article_id>0'))throw new \RuntimeException('Imported content exists; upload cancellation cannot delete it.',409);
            if((int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_jobs')." WHERE JSON_UNQUOTE(JSON_EXTRACT(meta,'$.repeat_of'))=".$this->db->q($id)))throw new \RuntimeException('Another job depends on this source.',409);
            // A durable tombstone prevents a late multipart request from registering the file again.
            $this->update($id,['status'=>'cancelled','headers'=>[],'settings'=>['save_job'=>false],'meta'=>['upload_ticket'=>true,'files_removed'=>false],'total'=>0]);
            $report=PrivateFiles::purge($id);
            if(!$report['errors']){
                $this->db->exec('DELETE FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id));
                $this->db->exec('DELETE FROM '.$this->db->table('listingbridge_keys').' WHERE job_id='.$this->db->q($id).' AND article_id=0');
            }
            $this->update($id,['meta'=>['upload_ticket'=>true,'files_removed'=>!$report['errors']&&empty($report['pending']),'cleanup'=>$report]]);
            return ['cancelled'=>true,'cleanup'=>$report];
        });
    }
    private function verifyUpload(?array $file): void
    {
        if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) { throw new \RuntimeException('Upload failed. Check PHP upload_max_filesize and post_max_size.'); }
    }

    private function retentionDefaults():array
    {
        $settings=(new AppSettings($this->db))->get();
        return ['retention_mode'=>$settings['retention_mode'],'retention_days'=>$settings['retention_days'],
            'zero_retention'=>$settings['retention_mode']==='immediate','default_keep_job'=>$settings['default_keep_job'],
            'default_keep_rollback'=>$settings['default_keep_rollback'],'default_remove_media'=>$settings['default_remove_media']];
    }
    private function registerSource(string $id,string $format,string $name,string $delimiter,bool $saveJob,array $transfer=[],bool $reserved=false): array
    {
        $retention=$this->retentionDefaults();$extended=$retention['retention_mode']==='extended';$saveJob=$retention['retention_mode']==='immediate'?false:($saveJob||($extended&&($retention['default_keep_job']||$retention['default_keep_rollback'])));
        $path=PrivateFiles::path($id,$format);
        @chmod($path,0600);
        try {
            if(!in_array($delimiter,['auto',',',';',"\t",'|'],true))throw new \RuntimeException('Invalid delimiter.');
            $meta=['prep'=>null,'source_size'=>filesize($path)];
            if ($format==='xlsx') { $meta=array_merge($meta,(new XlsxFile($id))->inspect()); }
            else { $meta['delimiter']=$delimiter==='auto'?CsvFile::detect($path):$delimiter; }
            if($transfer){
                if($format==='xlsx'&&!isset($meta['sheets'][$transfer['sheet']]))throw new \RuntimeException('Transfer worksheet was not found.');
                $meta['transfer']=$transfer;
            }
            $filename=mb_substr(preg_replace('/[^\p{L}\p{N} ._()-]/u','_',basename($name)) ?: 'import.'.$format,0,250);
            $now=gmdate('Y-m-d H:i:s');
            $settings=['mapping'=>[],'defaults'=>[],'category_id'=>0,'owner_id'=>$this->user,'state'=>0,'copy_name'=>true,'source_namespace'=>'companies','mode'=>'auto','match'=>'id','save_job'=>$saveJob,'keep_rollback'=>$extended?$retention['default_keep_rollback']:false,'zero_retention'=>$retention['retention_mode']==='immediate','retention_mode'=>$retention['retention_mode'],'retention_days'=>$retention['retention_days'],'default_remove_media'=>$retention['default_remove_media']];
            $values=['id'=>$id,'user_id'=>$this->user,'filename'=>$filename,'format'=>$format,'status'=>'uploaded','headers'=>'[]','settings'=>self::json($settings),'meta'=>self::json($meta),'created'=>$now,'modified'=>$now];
            if($reserved){$this->assertUploadTicket($id);$this->db->update('listingbridge_jobs',$values,'id='.$this->db->q($id).' AND user_id='.$this->user);}else $this->db->insert('listingbridge_jobs',$values);
        } catch (\Throwable $e) { @unlink($path); throw $e; }
        return $this->status($id);
    }
    public function prepare(string $id,int $revision,?int $sheet=null): array
    {
        return $this->db->withLock(function() use($id,$revision,$sheet) {
            $job=$this->job($id);
            if ((int)$job['revision']!==$revision || !in_array($job['status'],['uploaded','preparing'],true)) { return $this->status($id); }
            $meta=$job['meta']; $headers=$job['headers']; $total=(int)$job['total']; $xlsx=null;
            if($job['format']==='xlsx'&&$meta['prep']===null&&!isset($meta['transfer'])&&count($meta['sheets']??[])>1&&($sheet===null||$sheet<0))throw new \RuntimeException('Choose an XLSX worksheet before parsing the file.',400);
            $sheet=$sheet===null||$sheet<0?0:$sheet;
            if ($job['format']==='xlsx') { $xlsx=new XlsxFile($id); }
            if ($meta['prep']===null) { $meta['prep']=$xlsx?$xlsx->extract($meta['transfer']['sheet']??$sheet,$meta):['phase'=>'rows','offset'=>0,'row_count'=>0,'sheet'=>0]; }
            if ($meta['prep']['phase']==='strings') {
                $meta['prep']=$xlsx->indexStrings($meta['prep']);
                $this->update($id,['meta'=>$meta,'status'=>'preparing','revision'=>$revision+1]);
                return $this->status($id);
            }
            $prep=$meta['prep'];
            $reader=$xlsx?new XmlFragments(PrivateFiles::path($id,'sheet.xml'),'row',(int)$prep['offset']):new CsvFile(PrivateFiles::path($id,'csv'),$meta['delimiter']);
            if (!$xlsx && $prep['offset']>0) { $reader->seek((int)$prep['offset']); }
            $done=false;
            $this->db->transaction(function() use($id,$revision,&$job,&$meta,&$prep,&$headers,&$total,&$done,$reader,$xlsx) {
                $start=microtime(true);
                for ($i=0;$i<200 && microtime(true)-$start<5;$i++) {
                    $source=$reader->read();
                    if ($source===null) { $done=true; break; }
                    $prep['row_count']++; $ordinal=(int)$prep['row_count']; $error='';
                    try {
                        $raw=$xlsx?$xlsx->row($source,$meta):$source;
                        if (!$raw || count(array_filter($raw,static fn($v)=>$v!==''))===0) { continue; }
                        if (!$headers) {
                            if (count($raw)>250) { throw new \RuntimeException('More than 250 columns.'); }
                            $headers=array_map(static fn($value)=>mb_substr(trim($value),0,200),$raw);
                            $meta['header_record']=$ordinal; continue;
                        }
                        if (count($raw)>count($headers)) {
                            $extras=array_slice($raw,count($headers));
                            if (count(array_filter($extras,static fn($v)=>$v!==''))) { throw new \RuntimeException('The row has more columns than the header.'); }
                            $raw=array_slice($raw,0,count($headers));
                        }
                        $raw=array_pad($raw,count($headers),'');
                    } catch (\Throwable $e) {
                        if (!$headers) { throw $e; }
                        $raw=[]; $error=mb_substr($e->getMessage(),0,1500);
                    }
                    $this->db->insert('listingbridge_rows',['job_id'=>$id,'row_number'=>$ordinal,'raw_data'=>self::json($raw),'status'=>$error!==''?'source_error':'staged','payload'=>'[]','message'=>$error]); $total++;
                }
                $prep['offset']=$reader->position(); $meta['prep']=$prep;
                if ($done && (!$headers || !$total)) { throw new \RuntimeException('No headers or data to import.'); }
                $this->update($id,['meta'=>$meta,'headers'=>$headers,'total'=>$total,'revision'=>$revision+1,'status'=>$done?'staged':'preparing']);
            });
            unset($reader);
            if($done&&RetentionPolicy::mode($job['settings'])==='immediate'){
                // Immediate mode never keeps the source after parsing; staged rows are the recovery record.
                // Keep transfer media collections intact until the import has consumed them.
                PrivateFiles::purge($id,'zip');
            }
            return $this->status($id);
        });
    }
    public function configure(string $id,array $input,int $revision): array
    {
        return $this->db->withLock(function() use($id,$input,$revision) {
            $job=$this->job($id);
            if ((int)$job['revision']!==$revision) { throw new \RuntimeException('Settings changed. Refresh job status.',409); }
            if (!$this->canConfigure($job)) { throw new \RuntimeException('Settings are locked after writes begin. Upload a new job to change the mapping.'); }
            $this->catalog->check();
            $this->db->requireTransactionalTables();
            $mode=(string)($input['mode'] ?? 'create');
            if (!in_array($mode,['create','auto','update'],true)) { throw new \RuntimeException('Invalid import mode.'); }
            $match=(string)($input['match'] ?? 'id');
            if (!in_array($match,['id','source_key','title','field'],true)) { throw new \RuntimeException('Invalid matching method.'); }
            if ($mode==='create') { $match='id'; }
            if (isset($input['field_mapping']) && !is_array($input['field_mapping'])) { throw new \RuntimeException('Invalid field mapping.'); }
            $assignments=RowPlanner::assignments($input);
            $categoryFromFile=filter_var($input['category_from_file'] ?? false,FILTER_VALIDATE_BOOLEAN);
            $usesIds=$mode!=='create' && $match==='id' && array_key_exists('id',$assignments);
            $category=filter_var($input['category_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$category && !$usesIds && !($categoryFromFile && isset($assignments['catid'])) && !($mode==='update' && $match!=='title')) { throw new \RuntimeException('Select a category or map the category column from the file.'); }
            if ($category) { $this->catalog->category((int)$category); }
            $categoryMap=$categoryFromFile?($input['category_map'] ?? []):[];
            if (!is_array($categoryMap) || !array_is_list($categoryMap) || count($categoryMap)>1000) { throw new \RuntimeException('Invalid category correspondence table.'); }
            $categorySources=[];$cleanCategoryMap=[];
            foreach ($categoryMap as $entry) {
                if (!is_array($entry) || !is_string($entry['source'] ?? null) || trim($entry['source'])==='' || mb_strlen($entry['source'])>500) { throw new \RuntimeException('Invalid category identifier in the source file.'); }
                $source=trim($entry['source']);$destination=filter_var($entry['category_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
                if (!$destination || in_array($source,$categorySources,true)) { throw new \RuntimeException('Duplicate or invalid category assignment: '.$source); }
                $this->catalog->fields((int)$destination);$categorySources[]=$source;$cleanCategoryMap[]=['source'=>$source,'category_id'=>(int)$destination];
            }
            $owner=filter_var($input['owner_id'] ?? null,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
            if (!$owner) { throw new \RuntimeException('Specify an author for new articles.'); }
            $state=(string)($input['state'] ?? '0'); if (!in_array($state,['0','1'],true)) { throw new \RuntimeException('Invalid publication status.'); }
            $allowed=array_merge(Catalog::STANDARD,Catalog::MEDIA,$category && !$categoryFromFile?array_keys($this->catalog->fields((int)$category)):array_column($this->catalog->allFields(),'name'));
            if ($mode==='create' || $match!=='id') { $allowed=array_values(array_diff($allowed,['id'])); }
            $defaults=$input['defaults'] ?? [];
            if (!is_array($defaults)) { throw new \RuntimeException('Invalid mapping.'); }
            $clean=[]; $seen=[];
            foreach ($assignments as $target=>$index) {
                if (!ctype_digit((string)$index) || (int)$index>=count($job['headers']) || !is_string($target)) { throw new \RuntimeException('Invalid column number.'); }
                if ($target==='') { continue; }
                if (!in_array($target,$allowed,true)) { throw new \RuntimeException('Field '.$target.' is not available for category #'.$category.'. Choose a field of this listing type or another category.'); }
                if (in_array($target,$seen,true)) { throw new \RuntimeException('Duplicate destination field: '.$target); }
                $seen[]=$target; $clean[(int)$index]=$target;
            }
            if ($categoryFromFile && !in_array('catid',$seen,true)) { throw new \RuntimeException('Map the category column from the file.'); }
            $skipFields=$input['skip_fields'] ?? [];
            if (!is_array($skipFields)) { throw new \RuntimeException('Invalid list of skipped fields.'); }
            foreach ($skipFields as $name) {
                if (!is_string($name) || !str_starts_with($name,'jr_') || !in_array($name,$allowed,true) || in_array($name,$seen,true) || isset($defaults[$name])) { throw new \RuntimeException('Invalid field skip: '.(is_scalar($name)?$name:'')); }
            }
            $cleanDefaults=[];
            foreach ($defaults as $field=>$value) {
                if ($field==='id' || !in_array($field,$allowed,true) || !is_string($value) || strlen($value)>1024*1024) { throw new \RuntimeException('Invalid default value: '.$field); }
                if ($value!=='') { $cleanDefaults[$field]=$value; }
            }
            if ($mode!=='update' && !$usesIds && !in_array('title',$seen,true) && !isset($cleanDefaults['title'])) { throw new \RuntimeException('Map a column to the article title.'); }
            if ($mode==='update' && $match==='id' && !in_array('id',$seen,true)) { throw new \RuntimeException('Map a column to the Joomla ID for ID matching.'); }
            if ($mode!=='create' && $match==='source_key' && !in_array('source_key',$seen,true)) { throw new \RuntimeException('Map a column to External source key for external-key matching.'); }
            if ($mode!=='create' && $match==='title' && !in_array('title',$seen,true)) { throw new \RuntimeException('Map a column to the article title for title matching.'); }
            $matchField=(string)($input['match_field'] ?? '');
            if ($mode!=='create' && $match==='field') {
                $fields=array_column($this->catalog->allFields(),null,'name');
                if (!isset($fields[$matchField]) || !in_array($fields[$matchField]['type'],['text','email','website','integer'],true) || !in_array($matchField,$seen,true)) { throw new \RuntimeException('Select and map a JReviews matching field: text, email, website or integer.'); }
            }
            $clearFields=$input['clear_fields'] ?? [];
            if (!is_array($clearFields)) { throw new \RuntimeException('Invalid clearing rules.'); }
            $clearable=array_merge(['introtext','fulltext','metakey','metadesc','publish_up','publish_down'],array_filter($allowed,static fn($name)=>str_starts_with($name,'jr_')));
            foreach ($clearFields as $name) { if (!is_string($name) || !in_array($name,$seen,true) || !in_array($name,$clearable,true) || ($match==='field' && $name===$matchField)) { throw new \RuntimeException('This field cannot be cleared by an empty cell: '.(is_scalar($name)?$name:'')); } }
            $namespace=(string)($input['source_namespace'] ?? 'companies');
            if (!preg_match('/^[A-Za-z0-9_.-]{1,60}$/D',$namespace)) { throw new \RuntimeException('Source namespace: 1-60 Latin letters, digits, periods, hyphens or underscores.'); }
            $optionMapping=RowPlanner::cleanOptionMapping($input['option_mapping'] ?? [],array_column($this->catalog->allFields(),null,'name'));
            $filenameMode=$input['media_filename']??'keep';if(!is_string($filenameMode)||!in_array($filenameMode,['keep','title','numeric'],true))throw new \RuntimeException('Invalid media filename mode.');
            $mediaAction=$input['media_action']??'default';
            if(!is_string($mediaAction)||!in_array($mediaAction,MediaPlanner::ACTIONS,true))throw new \RuntimeException('Invalid image import policy.');
            $mediaSource=$input['media_source']??'url';if(!in_array($mediaSource,['url','server','upload'],true))throw new \RuntimeException('Unknown image source.');
            $mediaFolder=trim((string)($input['media_folder']??''));$uploadId=(string)($input['media_upload_id']??$id);
            if($mediaSource==='server'&&empty($job['meta']['transfer']))LocalImages::folder('server',$mediaFolder);
            if($mediaSource==='upload'){
                if(!preg_match('/^[a-f0-9]{32}$/D',$uploadId))throw new \RuntimeException('Invalid uploaded image collection.');
                if($uploadId!==$id){$ancestor=$job['meta']['repeat_of']??null;$seen=[];$allowed=false;while($ancestor&&!isset($seen[$ancestor])){$seen[$ancestor]=true;if($ancestor===$uploadId){$allowed=true;break;}$parent=$this->db->row('SELECT meta FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($ancestor).' AND user_id='.$this->user);$ancestor=$parent?(json_decode($parent['meta'],true)['repeat_of']??null):null;}if(!$allowed)throw new \RuntimeException('Upload the image folder for this job.');}

            }
            $settings=['media_bundle_map'=>!empty($input['media_bundle_clear'])?[]:((($job['settings']['media_bundle_map']??null)&&$mediaSource==='upload')?$job['settings']['media_bundle_map']:(($job['meta']['transfer']['settings']['media_bundle_map']??null)&&$mediaSource==='upload'?$job['meta']['transfer']['settings']['media_bundle_map']:[])),'media_source'=>$mediaSource,'media_folder'=>$mediaSource==='server'?$mediaFolder:'','media_upload_id'=>$mediaSource==='upload'?$uploadId:'','media_action'=>$mediaAction,'media_main'=>filter_var($input['media_main']??false,FILTER_VALIDATE_BOOLEAN),'apply_publication'=>filter_var($input['apply_publication']??false,FILTER_VALIDATE_BOOLEAN),'media_filename'=>$filenameMode,'title_fallback'=>filter_var($input['title_fallback']??true,FILTER_VALIDATE_BOOLEAN),'option_mapping'=>$optionMapping,'mapping'=>$clean,'field_mapping'=>$assignments,'skip_fields'=>array_values(array_unique($skipFields)),'defaults'=>$cleanDefaults,'category_id'=>(int)$category,'category_from_file'=>$categoryFromFile,'category_map'=>$categoryFromFile?$cleanCategoryMap:[],'zero_retention'=>RetentionPolicy::mode($job['settings'])==='immediate','keep_rollback'=>RetentionPolicy::mode($job['settings'])==='immediate'?false:!empty($job['settings']['keep_rollback']),'default_remove_media'=>!empty($job['settings']['default_remove_media']),'save_job'=>RetentionPolicy::mode($job['settings'])==='immediate'?false:filter_var($job['settings']['save_job']??false,FILTER_VALIDATE_BOOLEAN),'owner_id'=>(int)$owner,'state'=>(int)$state,'copy_name'=>filter_var($input['copy_name'] ?? true,FILTER_VALIDATE_BOOLEAN),'source_namespace'=>$namespace,'mode'=>$mode,'match'=>$match,'match_field'=>$matchField,'clear_fields'=>array_values(array_unique($clearFields)),'create_options'=>filter_var($input['create_options'] ?? false,FILTER_VALIDATE_BOOLEAN)];
            $this->db->transaction(function() use($id,$settings,$revision,$job) {
                // Keep transfer provenance after the temporary manifest is discarded.
                $settings['retention_mode']=RetentionPolicy::mode($job['settings']);
                $settings['zero_retention']=$settings['retention_mode']==='immediate';
                $settings['retention_days']=RetentionPolicy::days($job['settings']);
                $settings['transfer_media_only']=isset($job['meta']['transfer']) || !empty($job['settings']['transfer_media_only']);
                if($settings['transfer_media_only']){
                    foreach(MediaPlanner::TARGETS as $target){
                        if(!array_key_exists($target,$settings['defaults']))continue;
                        $value=RowPlanner::bundledMediaValue((string)$settings['defaults'][$target],$target,$settings['media_bundle_map']);
                        if($value===null)unset($settings['defaults'][$target]);
                        else $settings['defaults'][$target]=$value;
                    }
                }
                $this->db->update('listingbridge_rows',['status'=>'staged','payload'=>'[]','message'=>'','fingerprint'=>'','source_fingerprint'=>'','article_id'=>0],'job_id='.$this->db->q($id)." AND status<>'source_error'");
                $meta=$this->job($id)['meta'];unset($meta['transfer']);$meta['media_progress']=['total'=>0,'done'=>0];$this->update($id,['meta'=>$meta,'settings'=>$settings,'revision'=>$revision+1,'status'=>'configured','validation_cursor'=>0,'import_cursor'=>0]);
            });
            return $this->status($id);
        });
    }
    public function validateBatch(string $id,int $revision): array
    {
        return $this->db->withLock(function() use($id,$revision) {
            $job=$this->job($id);
            if ((int)$job['revision']!==$revision || !in_array($job['status'],['configured','validating'],true)) { return $this->status($id); }
            $rows=$this->db->rows('SELECT * FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.(int)$job['validation_cursor'].' ORDER BY id LIMIT 100');
            $planner=new RowPlanner($this->db,$this->catalog); $start=microtime(true); $cursor=(int)$job['validation_cursor'];
            foreach ($rows as $row) {
                if (microtime(true)-$start>6) { break; }
                $cursor=(int)$row['id'];
                if (in_array($row['status'],['created','updated','valid','valid_update','unchanged','duplicate','skipped','source_error','rolled_back','action_error'],true)) { continue; }
                if(self::hasWrittenState($row)){
                    $stored=json_decode($row['payload'],true)?:[];
                    if(in_array($stored['action']??'', ['create','update'],true)&&!empty($stored['article'])){
                        if(!in_array($row['status'],['creating','incomplete','import_error'],true))$this->db->update('listingbridge_rows',['status'=>'incomplete'],'id='.$cursor);
                    }else $this->db->update('listingbridge_rows',['status'=>'error','message'=>'The saved plan for this started row is missing. Resume stopped; this row needs review.'],'id='.$cursor);
                    continue;
                }
                try {
                    DebugLog::write('validation.source',['job_id'=>$id,'row_id'=>$cursor,'source'=>DebugLog::source($job['headers'],json_decode($row['raw_data'],true)?:[])]);
                    $plan=$this->planRow($planner,$row,$job);if(!array_key_exists('option_mapping_snapshot',$plan))$plan['option_mapping_snapshot']=RowPlanner::optionRulesForRow(json_decode($row['raw_data'],true)?:[],$job['settings']);
                    DebugLog::write('validation.plan',['job_id'=>$id,'row_id'=>$cursor,'plan'=>$plan]);
                    $duplicate=$planner->duplicate($plan,$id,$cursor,true);
                    $kind=match($plan['action'] ?? '') {'missing'=>'missing','skip'=>'skipped','unchanged'=>'unchanged','update'=>'valid_update',default=>'valid'};
                    $changes=['status'=>in_array($kind,['missing','skipped','unchanged'],true)?$kind:($duplicate!==null?'duplicate':$kind),'payload'=>self::json($plan),'fingerprint'=>$plan['fingerprint'] ?? '','source_fingerprint'=>$plan['source_fingerprint'] ?? '','message'=>in_array($kind,['missing','skipped','unchanged'],true)?$plan['message']:($duplicate ?? ($kind==='valid_update'?'Validated: update article #'.(int)$plan['article']['id'].' ('.self::MATCHED[$plan['matched_by'] ?? 'id'].'; selected fields only).':'Validated: create a new article. Joomla will assign its ID automatically.'))];
                } catch (ActionRequired $e) { $changes=['status'=>'action_required','payload'=>self::json(['action'=>'requires_action','issues'=>$e->issues]+$e->context),'fingerprint'=>'','source_fingerprint'=>'','message'=>mb_substr($e->getMessage(),0,1800)];
                } catch (\Throwable $e) { DebugLog::write('validation.row.error',['job_id'=>$id,'row_id'=>$cursor,'revision'=>$revision],$e);$changes=['status'=>'error','payload'=>'[]','fingerprint'=>'','source_fingerprint'=>'','message'=>mb_substr($e->getMessage(),0,1800)]; }
                $this->db->update('listingbridge_rows',$changes,'id='.$cursor);
            }
            $remaining=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.$cursor);
            if(!$remaining)$this->settleDuplicates($id);
            $this->update($id,['validation_cursor'=>$cursor,'status'=>$remaining?'validating':'validated','revision'=>$revision+1]);if(!$remaining)$this->refreshMediaProgress($id);
            return $this->status($id);
        });
    }
    public function importBatch(string $id,int $revision): array
    {
        return $this->db->withLock(function() use($id,$revision) {
            $job=$this->job($id);
            if ((int)$job['revision']!==$revision || !in_array($job['status'],['validated','importing'],true)) { return $this->status($id); }
            $this->catalog->check();
            $this->db->requireTransactionalTables();
            $scope=$job['meta']['run_scope'] ?? 'all';$scopeSql=$this->importScopeSql($scope);
            if ($scope!=='update' && $this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND status='missing'")) { throw new \RuntimeException('Some IDs were not found. Choose creation or skipping for them first.'); }
            $rows=$this->db->rows('SELECT * FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.(int)$job['import_cursor'].$scopeSql.' ORDER BY id LIMIT 10');
            $checkedCategories=[];foreach($rows as $candidate){$approved=json_decode($candidate['payload'],true)?:[];$categoryId=(int)($approved['article']['catid']??0);if($categoryId>0&&!isset($checkedCategories[$categoryId])){CategoryAssets::assertValid($this->db,$categoryId);$checkedCategories[$categoryId]=true;}}
            if ($rows && empty($job['meta']['import_started'])) { $job['meta']['import_started']=true;$this->update($id,['meta'=>$job['meta']]); }
            $planner=new RowPlanner($this->db,$this->catalog); $gateway=$this->articleGateway(); $start=microtime(true); $cursor=(int)$job['import_cursor'];
            foreach ($rows as $row) {
                if (microtime(true)-$start>6) { break; }
                $cursor=(int)$row['id']; $plan=null; $articleId=(int)$row['article_id'];
                try {
                    $stored=json_decode($row['payload'],true) ?: [];
                    DebugLog::write('import.row.start',['job_id'=>$id,'row_id'=>$cursor,'article_id'=>$articleId,'source'=>DebugLog::source($job['headers'],json_decode($row['raw_data'],true)?:[]),'plan'=>$stored]);
                    if(!empty($stored['media']))$this->mediaGateway()->preflight($stored['media']);
                    if (($stored['action'] ?? '')==='update') {
                        $plan=$stored;$resume=!empty($stored['update_started']);$plan['update_started']=true;
                        $articleId=(int)$plan['article']['id'];
                        if(!isset($plan['undo']))$plan['undo']=!empty($stored['update_started'])?['unavailable'=>true]:['before'=>$this->journal()->capture($articleId)];
                        $this->db->update('listingbridge_rows',['status'=>'creating','article_id'=>$articleId,'payload'=>self::json($plan),'message'=>'Updating an existing article.'],'id='.$cursor);
                        if(empty($plan['content_done'])){$gateway->updateExisting($plan,$resume);$plan['content_done']=true;$this->db->update('listingbridge_rows',['payload'=>self::json($plan)],'id='.$cursor);}
                        if(!$this->importMedia($articleId,$plan,$cursor,$id)){$cursor--;break;}
                        if(empty($plan['undo']['unavailable']))$plan['undo']['after']=$this->journal()->capture($articleId);
                        $this->db->update('listingbridge_rows',['payload'=>self::json($plan),'status'=>'updated','message'=>'Selected fields updated according to the preview.'],'id='.$cursor);
                        DebugLog::write('import.row.done',['job_id'=>$id,'row_id'=>$cursor,'article_id'=>$articleId,'status'=>'updated','plan'=>$plan]);
                        $this->update($id,['import_cursor'=>$cursor,'status'=>'importing']);
                        continue;
                    }
                    $plan=$stored;
                    if (($plan['action'] ?? '')!=='create' || empty($plan['article'])) { throw new \RuntimeException('No validated creation plan. Validate again.'); }
                    // Recheck current schema/options/matching without replacing the approved plan or moving its dates.
                    $checkJob=$job;if(array_key_exists('option_mapping_snapshot',$plan))$checkJob['settings']['option_mapping']=$plan['option_mapping_snapshot'];
                    $checkJob['settings']['defaults']=array_replace($job['settings']['defaults'],array_diff_key($plan['article'],array_flip(!empty($job['settings']['category_from_file'])?['id','note','featured','catid']:['id','note','featured'])));
                    $fresh=$this->planRow($planner,$row,$checkJob);
                    if (($fresh['action'] ?? '')!=='create' || $fresh['article']!==$plan['article'] || $fresh['custom_explicit']!==$plan['custom_explicit'] || $fresh['keys']!==$plan['keys']) { throw new \RuntimeException('Destination data changed after the preview. Create a new job for a current validation.'); }
                    if (($plan['action'] ?? '')==='update' || ($plan['action'] ?? '')==='missing') { throw new \RuntimeException('The row action changed after validation. Create a new job.'); }
                    $duplicate=$planner->duplicate($plan,$id,$cursor,false);
                    if ($duplicate!==null) { $this->db->update('listingbridge_rows',['status'=>'duplicate','message'=>$duplicate],'id='.$cursor); continue; }
                    if(!isset($plan['undo']))$plan['undo']=(!empty($stored['related_done'])||!empty($row['article_id']))?['unavailable'=>true]:['before'=>['article'=>null,'custom'=>null,'media'=>[]]];
                    $this->reserve($id,$cursor,$plan);
                    $articleId=$gateway->heldArticle($plan,$articleId);
                    $this->db->update('listingbridge_rows',['article_id'=>$articleId,'status'=>'creating','message'=>'Article created; adding JReviews data.'],'id='.$cursor);
                    if(empty($plan['related_done']))$this->db->transaction(function() use($gateway,$articleId,$plan,$cursor) {
                        $gateway->completeRelated($articleId,$plan);
                        $this->db->update('listingbridge_keys',['article_id'=>$articleId,'status'=>'prepared'],'row_id='.$cursor);
                    });
                    $plan['related_done']=true;$this->db->update('listingbridge_rows',['payload'=>self::json($plan)],'id='.$cursor);
                    if(!$this->importMedia($articleId,$plan,$cursor,$id)){$cursor--;break;}
                    $gateway->finish($articleId,$plan);
                    if(empty($plan['undo']['unavailable']))$plan['undo']['after']=$this->journal()->capture($articleId);
                    $this->db->transaction(function() use($articleId,$cursor,$plan) {
                        $this->db->update('listingbridge_keys',['article_id'=>$articleId,'status'=>'created'],'row_id='.$cursor);
                        $this->db->update('listingbridge_rows',['payload'=>self::json($plan),'article_id'=>$articleId,'status'=>'created','message'=>'Joomla article and JReviews data created.'],'id='.$cursor);
                    });
                } catch (\Throwable $e) {
                    DebugLog::write('import.row.error',['job_id'=>$id,'row_id'=>$cursor,'article_id'=>$articleId,'revision'=>$revision],$e);
                    if (!$articleId && $plan && empty($plan['skip'])) { $articleId=(int)$this->db->value('SELECT id FROM '.$this->db->table('content').' WHERE note='.$this->db->q($plan['marker']).' AND catid='.(int)$plan['article']['catid'].' LIMIT 1'); }
                    $status=$articleId?'incomplete':'import_error';
                    $this->db->update('listingbridge_rows',['article_id'=>$articleId,'status'=>$status,'message'=>mb_substr($e->getMessage(),0,1800)],'id='.$cursor);
                    $this->db->update('listingbridge_keys',['article_id'=>$articleId,'status'=>'incomplete'],'row_id='.$cursor);
                    if(CategoryAssets::parentError($e->getMessage())){$this->update($id,['import_cursor'=>$cursor,'status'=>'importing','revision'=>$revision+1]);throw new \RuntimeException('Joomla rejected a parent reference (Invalid parent ID). Import stopped to avoid creating more incomplete articles. Check the Joomla category asset structure.',409,$e);}
                }
                DebugLog::write('import.row.state',['job_id'=>$id,'row_id'=>$cursor,'article_id'=>$articleId,'plan'=>$plan]);
                // Each row has its own durable state. Lost responses never repeat a completed article.
                $this->update($id,['import_cursor'=>$cursor,'status'=>'importing']);
            }
            $remaining=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.$cursor.$scopeSql);
            $otherReady=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND status IN ('valid','valid_update','action_required')");
            $bad=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND status IN ('source_error','error','incomplete','import_error')");
            $this->update($id,['import_cursor'=>$cursor,'revision'=>$revision+1,'status'=>$remaining?'importing':($otherReady?'validated':($bad?'finished_errors':'finished'))]);
            try { Factory::getCache('com_content')->clean(); } catch (\Throwable $e) { /* Saved rows must remain resumable. */ }
            DebugLog::write('import.batch',['job_id'=>$id,'done'=>$cursor,'status'=>$remaining?'importing':($otherReady?'validated':($bad?'finished_errors':'finished'))]);
            if(!$remaining&&!$otherReady){
                $meta=$this->job($id)['meta'];
                $retentionSettings=$job['settings'];
                if($bad&&RetentionPolicy::mode($retentionSettings)==='immediate'){$retentionSettings['retention_mode']='minimal';$retentionSettings['zero_retention']=false;}
                $meta['retention_expires']=RetentionPolicy::deadline($retentionSettings,time());
                $this->update($id,['meta'=>$meta]);
            }
            $result=$this->status($id);if(!$remaining&&!$otherReady){DebugLog::finish($id);if(!$bad&&RetentionPolicy::mode($job['settings'])==='immediate'){(new CleanupService($this->db,$this->user))->run($id,false,false,false);$result=$this->status($id);}}return $result;
        });
    }
    protected function journal(): JobJournal { return new JobJournal($this->db,$this->articleGateway()); }
    private function settleDuplicates(string $id): void
    {
        $rows=$this->db->rows("SELECT id,`row_number`,status,article_id,fingerprint,source_fingerprint,JSON_UNQUOTE(JSON_EXTRACT(payload,'$.article.id')) AS planned_id FROM ".$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND status IN ('valid','valid_update','created','updated','creating','incomplete') ORDER BY CASE WHEN status IN ('created','updated','creating','incomplete') THEN 0 ELSE 1 END,id");
        $seen=[];
        foreach($rows as $row){
            $keys=[];foreach(['fingerprint','source_fingerprint'] as $name)if(!empty($row[$name]))$keys[]=$row[$name];
            $target=(int)($row['article_id']?:($row['planned_id']??0));if($target)$keys[]='article:'.$target;
            $winner=null;foreach($keys as $key)if(isset($seen[$key])){$winner=$seen[$key];break;}
            if($winner!==null&&in_array($row['status'],['valid','valid_update'],true)){
                $this->db->update('listingbridge_rows',['status'=>'duplicate','message'=>'Duplicate in this file. Selected source row #'.(int)$winner.'; this extra row was skipped.'],'id='.(int)$row['id']);
            }else foreach($keys as $key)$seen[$key]=$row['row_number'];
        }
    }
    protected function articleGateway(): ArticleGateway { return new ArticleGateway($this->db); }
    protected function mediaGateway(): MediaGateway { return new MediaGateway($this->db); }
    private function importMedia(int $articleId,array &$plan,int $rowId,string $jobId): bool
    {
        foreach($plan['media']??[] as $index=>$item){
            if(!empty($item['result']))continue;
            DebugLog::write('media.start',['job_id'=>$job['id']??'', 'row_id'=>$rowId,'article_id'=>$articleId,'media'=>$item]);
            try{$item['_replace_role']=($plan['action']??'')==='update';$item['_category']=(int)$plan['article']['catid'];$item['_note']=$plan['article']['note'];$plan['media'][$index]['result']=$this->mediaGateway()->import($articleId,$item);unset($plan['media'][$index]['error']);DebugLog::write('media.done',['row_id'=>$rowId,'article_id'=>$articleId,'media'=>$plan['media'][$index]['result']]);}catch(\Throwable $e){$plan['media'][$index]['error']=mb_substr($e->getMessage(),0,1800);$this->db->update('listingbridge_rows',['payload'=>self::json($plan)],'id='.$rowId);throw $e;}
            $done=count(array_filter($plan['media'],static fn($media)=>!empty($media['result'])));$plan['media_progress']=['done'=>$done,'total'=>count($plan['media'])];
            $this->db->transaction(function()use($jobId,$rowId,$plan,$done){
                $meta=$this->job($jobId)['meta'];$meta['media_progress']['done']=(int)($meta['media_progress']['done']??0)+1;
                $this->db->update('listingbridge_rows',['payload'=>self::json($plan),'message'=>'Media: processed '.$done.' of '.count($plan['media']).'.'],'id='.$rowId);$this->update($jobId,['meta'=>$meta]);
            });
            if($done!==count($plan['media']))return false;
            break;
        }
        $this->mediaGateway()->completeMediaReplacement($articleId,$plan['media']??[],$plan['article']);
        return true;
    }
    private function refreshMediaProgress(string $id): void
    {
        $progress=$this->db->row("SELECT SUM(COALESCE(JSON_LENGTH(JSON_EXTRACT(payload,'$.media')),0)) AS total,SUM(COALESCE(JSON_EXTRACT(payload,'$.media_progress.done'),0)) AS done FROM ".$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND status IN ('valid','valid_update','creating','incomplete','import_error','created','updated')") ?: [];
        $meta=$this->job($id)['meta'];$meta['media_progress']=['total'=>(int)($progress['total']??0),'done'=>(int)($progress['done']??0)];$this->update($id,['meta'=>$meta]);
    }
    private function importScopeSql(string $scope): string
    {
        if (!in_array($scope,['all','create','update'],true)) { throw new \RuntimeException('Unknown execution scope.'); }
        if ($scope==='all') { return " AND status IN ('valid','valid_update','creating','incomplete','import_error')"; }
        return " AND (status=".$this->db->q($scope==='create'?'valid':'valid_update')." OR (status IN ('creating','incomplete','import_error') AND JSON_UNQUOTE(JSON_EXTRACT(payload,'$.action'))=".$this->db->q($scope).'))';
    }
    public function beginImport(string $id,int $revision,string $scope): array
    {
        $this->importScopeSql($scope);
        return $this->db->withLock(function() use($id,$revision,$scope) {
            $job=$this->job($id);
            if ((int)$job['revision']!==$revision || !in_array($job['status'],['validated','importing','finished','finished_errors'],true)) { throw new \RuntimeException('Complete data validation first.',409); }
            if(!empty($job['settings']['cleanup_finalized']))throw new \RuntimeException('This job was finalized. Create a new job instead.',409);
            $ready=$this->status($id)['job']['runnable'];
            if(($scope==='all'&&(!$ready['create']||!$ready['update']))||($scope!=='all'&&!$ready[$scope]))throw new \RuntimeException('The selected run does not have ready records of every required type. Choose an available action.');
            DebugLog::write('import.started',['job_id'=>$id,'count'=>$ready[$scope],'status'=>$scope]);
            $meta=$job['meta'];$meta['run_scope']=$scope;$meta['run_total']=$ready[$scope];
            $this->update($id,['meta'=>$meta,'import_cursor'=>0,'status'=>'importing','revision'=>$revision+1]);$this->refreshMediaProgress($id);return $this->status($id);
        });
    }
    private function planRow(RowPlanner $planner,array $row,array $job): array
    {
        $stored=json_decode($row['payload'],true) ?: [];
        if ((($stored['action'] ?? '')==='update' && !empty($stored['update_started'])) || (($stored['action']??'')==='create' && (!empty($stored['related_done'])||!empty($row['article_id'])))) { return $stored; }
        $settings=$job['settings'];
        if (($stored['id_decision'] ?? '')==='create') { $settings['_id_decision']='create'; }
        $plan=$planner->plan(json_decode($row['raw_data'],true,64,JSON_THROW_ON_ERROR),$job['headers'],$settings,$job['id'],(int)$row['id']);
        if (isset($stored['id_decision'])) { $plan['id_decision']=$stored['id_decision']; }
        return $plan;
    }
    public function resolveMissing(string $id,int $revision,string $choice,int $rowId): array
    {
        return $this->db->withLock(function() use($id,$revision,$choice,$rowId) {
            $job=$this->job($id);
            if ($job['settings']['mode']==='update' && $choice==='create') { throw new \RuntimeException('Creation is disabled in update-only mode.'); }
            if ((int)$job['revision']!==$revision) { throw new \RuntimeException('Status changed. Refresh the job.',409); }
            if ($job['status']!=='validated' || !in_array($choice,['create','skip'],true)) { throw new \RuntimeException('Finish validation and choose creation or skipping.'); }
            $where='job_id='.$this->db->q($id)." AND status='missing'".($rowId>0?' AND id='.$rowId:'');
            $this->db->transaction(function() use($where,$choice,$id,$revision) {
                foreach ($this->db->rows('SELECT id,payload FROM '.$this->db->table('listingbridge_rows').' WHERE '.$where) as $row) {
                    $plan=json_decode($row['payload'],true) ?: [];$plan['id_decision']=$choice;
                    $this->db->update('listingbridge_rows',['payload'=>self::json($plan),'status'=>$choice==='skip'?'skipped':'staged','message'=>$choice==='skip'?'Skipped by user choice.':'Creation with a new Joomla ID selected; required fields need validation.'],'id='.(int)$row['id']);
                }
                $this->update($id,['status'=>'validating','validation_cursor'=>0,'import_cursor'=>0,'revision'=>$revision+1]);
            });
            return $this->status($id);
        });
    }
    private function reserve(string $jobId,int $rowId,array $plan): void
    {
        $this->db->transaction(function() use($jobId,$rowId,$plan) {
            foreach ($plan['keys'] as $key) {
                $existing=$this->db->row('SELECT job_id,row_id,status,article_id FROM '.$this->db->table('listingbridge_keys').' WHERE fingerprint='.$this->db->q($key).' FOR UPDATE');
                if ($existing) {
                    if ($existing['job_id']===$jobId && (int)$existing['row_id']===$rowId) { continue; }
                    if (!RowPlanner::staleKey($this->db,$existing)) { throw new \RuntimeException('The key is already reserved by another import.'); }
                    $this->db->update('listingbridge_keys',['job_id'=>$jobId,'row_id'=>$rowId,'article_id'=>0,'status'=>'creating','marker'=>$plan['marker'],'created'=>gmdate('Y-m-d H:i:s')],'fingerprint='.$this->db->q($key));
                    continue;
                }
                $this->db->insert('listingbridge_keys',['fingerprint'=>$key,'job_id'=>$jobId,'row_id'=>$rowId,'status'=>'creating','marker'=>$plan['marker'],'created'=>gmdate('Y-m-d H:i:s')]);
            }
            $this->db->update('listingbridge_rows',['status'=>'creating','payload'=>self::json($plan),'fingerprint'=>$plan['fingerprint'],'source_fingerprint'=>$plan['source_fingerprint'],'message'=>'Key reserved.'],'id='.$rowId);
        });
    }
    public function resolveOptions(string $id,int $revision,$mapping): array
    {
        return $this->db->withLock(function()use($id,$revision,$mapping){
            $job=$this->job($id);if((int)$job['revision']!==$revision)throw new \RuntimeException('Job changed. Refresh the status.',409);
            if(!in_array($job['status'],['validated','importing','finished','finished_errors'],true))throw new \RuntimeException('Finish the current validation or import first.');
            $clean=RowPlanner::cleanOptionMapping($mapping,array_column($this->catalog->allFields(),null,'name'));$old=$job['settings'];$settings=$old;$settings['option_mapping']=$clean;
            $this->db->transaction(function()use($id,$revision,$settings,$old){
                $last=0;$reset=0;
                do{
                    $rows=$this->db->rows('SELECT * FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.$last." AND status IN ('action_required','error','valid','valid_update','creating','incomplete','import_error') ORDER BY id LIMIT 100");
                    foreach($rows as $row){$last=(int)$row['id'];$plan=json_decode($row['payload'],true)?:[];
                        if(in_array($row['status'],['action_required','error'],true)&&empty($row['article_id'])&&empty($plan['update_started'])){
                            $this->db->update('listingbridge_rows',['status'=>'staged','payload'=>'[]','fingerprint'=>'','source_fingerprint'=>'','message'=>''],'id='.$last);$reset++;
                        }elseif(!array_key_exists('option_mapping_snapshot',$plan)){
                            $plan['option_mapping_snapshot']=RowPlanner::optionRulesForRow(json_decode($row['raw_data'],true)?:[],$old);$this->db->update('listingbridge_rows',['payload'=>self::json($plan)],'id='.$last);
                        }
                    }
                }while(count($rows)===100);
                if(!$reset)throw new \RuntimeException('No rows are waiting for field-value decisions.');
                $this->update($id,['settings'=>$settings,'validation_cursor'=>0,'status'=>'validating','revision'=>$revision+1]);
            });return $this->status($id);
        });
    }
    public function repeatJob(string $id,int $revision): array
    {
        return $this->db->withLock(function()use($id,$revision){
            PrivateFiles::path($id,'csv');
            $previous=$this->db->row('SELECT * FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($id).' AND user_id='.$this->user);
            if($previous&&$previous['status']==='archived'&&(int)$previous['revision']===$revision+1){
                $previousMeta=json_decode($previous['meta'],true,64,JSON_THROW_ON_ERROR)?:[];
                if(!empty($previousMeta['cleanup']['repeated_as']))return $this->status($previousMeta['cleanup']['repeated_as']);
            }
            $job=$this->job($id);
            if((int)$job['revision']!==$revision||!in_array($job['status'],['validated','finished','finished_errors','importing'],true))throw new \RuntimeException('Stop job processing and refresh its status first.',409);
            $broken=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' r JOIN '.$this->db->table('content').' a ON a.id=r.article_id LEFT JOIN '.$this->db->table('jreviews_content').' c ON c.contentid=r.article_id WHERE r.job_id='.$this->db->q($id)." AND r.status IN ('creating','incomplete','import_error') AND c.contentid IS NULL");
            if($broken)throw new \RuntimeException('Some articles have incomplete JReviews relations. Resume the previous job first; repeat has not stopped it.');
            $this->db->requireTransactionalTables();$newId=bin2hex(random_bytes(16));
            $this->db->transaction(function()use($job,$newId,$id){
                $settings=$job['settings'];unset($settings['cleanup_finalized'],$settings['keep_rollback']);$settings['save_job']=false;$settings['mode']='auto';$meta=['repeat_of'=>$id,'sheets'=>[]];
                $this->db->insert('listingbridge_jobs',['id'=>$newId,'user_id'=>$this->user,'filename'=>$job['filename'],'format'=>$job['format'],'headers'=>self::json($job['headers']),'settings'=>self::json($settings),'meta'=>self::json($meta),'total'=>$job['total'],'status'=>'configured','revision'=>0,'validation_cursor'=>0,'import_cursor'=>0,'created'=>gmdate('Y-m-d H:i:s'),'modified'=>gmdate('Y-m-d H:i:s')]);
                $this->db->exec('INSERT INTO '.$this->db->table('listingbridge_rows')." (job_id,`row_number`,raw_data,status,payload,message) SELECT ".$this->db->q($newId).",`row_number`,raw_data,CASE WHEN status='source_error' THEN 'source_error' ELSE 'staged' END,'[]',CASE WHEN status='source_error' THEN message ELSE '' END FROM ".$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' ORDER BY id');
                // Stop old pending work atomically before allowing its replacement to validate.
                $this->archiveJob($job,['repeated_as'=>$newId]);
            });
            return $this->status($newId);
        });
    }
    public function beginJobAction(string $id,int $revision,string $action): array
    {
        if(!in_array($action,['publish','rollback'],true))throw new \RuntimeException('Unknown job action.');
        return $this->db->withLock(function()use($id,$revision,$action){
            $job=$this->job($id);
            if((int)$job['revision']!==$revision||!in_array($job['status'],['validated','finished','finished_errors','importing'],true))throw new \RuntimeException('Stop job processing and refresh its status first.',409);
            if(!empty($job['settings']['cleanup_finalized'])&&($action!=='rollback'||empty($job['settings']['keep_rollback'])))throw new \RuntimeException('This action is unavailable after final cleanup.',409);
            if(empty($this->status($id)['job']['actions'][$action]))throw new \RuntimeException('No eligible records for this action. Rollback requires import snapshots.');
            $actionWhere=$this->jobActionWhere($action);
            $total=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND article_id>0 AND status IN ('created','updated','action_error','incomplete','import_error','creating')".$actionWhere);
            $meta=$job['meta'];$meta['job_action']=['type'=>$action,'run'=>bin2hex(random_bytes(12)),'cursor'=>0,'done'=>0,'errors'=>0,'total'=>$total];
            $this->update($id,['meta'=>$meta,'status'=>$action==='publish'?'publishing':'rolling_back','revision'=>$revision+1]);return $this->status($id);
        });
    }
    public function jobActionBatch(string $id,int $revision): array
    {
        return $this->db->withLock(function()use($id,$revision){
            $job=$this->job($id);$action=$job['meta']['job_action']??[];
            if((int)$job['revision']!==$revision||!in_array($job['status'],['publishing','rolling_back'],true))return $this->status($id);
            $this->db->requireTransactionalTables();$cursor=(int)$action['cursor'];$type=$action['type'];$start=microtime(true);
            $where='job_id='.$this->db->q($id)." AND article_id>0 AND status IN ('created','updated','action_error','incomplete','import_error','creating')".$this->jobActionWhere($type);
            $rows=$this->db->rows('SELECT * FROM '.$this->db->table('listingbridge_rows').' WHERE '.$where.' AND id>'.$cursor.' ORDER BY id LIMIT 10');
            foreach($rows as $row){
                if(microtime(true)-$start>6)break;$cursor=(int)$row['id'];$plan=json_decode($row['payload'],true,64,JSON_THROW_ON_ERROR)?:[];
                $original=$plan['lifecycle_original_status']??$row['status'];$plan['lifecycle_original_status']=$original;
                try{
                    DebugLog::write('job.action.row',['job_id'=>$id,'row_id'=>$cursor,'article_id'=>(int)$row['article_id'],'stage'=>$type]);
                    if($type==='rollback')$this->journal()->rollback((int)$row['article_id'],$plan,function($saved)use($cursor){$this->db->update('listingbridge_rows',['payload'=>self::json($saved)],'id='.$cursor);});else $this->journal()->publish((int)$row['article_id'],$plan);
                    $plan['lifecycle'][$type]=['run'=>$action['run'],'status'=>'done','at'=>gmdate('Y-m-d H:i:s')];
                    $this->db->update('listingbridge_rows',['payload'=>self::json($plan),'status'=>$type==='rollback'?'rolled_back':$original,'message'=>$type==='rollback'?(($plan['action']??'')==='create'?'Created article and its owned dependencies were deleted.':'Mapped values were restored from the rollback snapshot.'):'Article published.'],'id='.$cursor);
                    if($type==='rollback'&&($plan['action']??'')==='create')$this->db->update('listingbridge_keys',['status'=>'rolled_back'],'row_id='.$cursor);
                    DebugLog::write('job.action.completed',['job_id'=>$id,'row_id'=>$cursor,'article_id'=>(int)$row['article_id'],'stage'=>$type]);$action['done']++;
                }catch(\Throwable $e){DebugLog::write('job.action.failed',['job_id'=>$id,'row_id'=>$cursor,'article_id'=>(int)$row['article_id'],'stage'=>$type],$e);$message=mb_substr($e->getMessage(),0,1800);$plan['lifecycle'][$type]=['run'=>$action['run'],'status'=>'error','message'=>$message];$this->db->update('listingbridge_rows',['payload'=>self::json($plan),'status'=>'action_error','message'=>$message],'id='.$cursor);$action['errors']++;}
                $action['cursor']=$cursor;$meta=$job['meta'];$meta['job_action']=$action;$this->update($id,['meta'=>$meta]);
            }
            $left=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE '.$where.' AND id>'.$cursor);
            $action['cursor']=$cursor;$meta=$job['meta'];$meta['job_action']=$action;
            $this->update($id,['meta'=>$meta,'revision'=>$revision+1,'status'=>$left?$job['status']:($action['errors']?'finished_errors':'finished')]);
            try{Factory::getCache('com_content')->clean();}catch(\Throwable $ignored){}
            return $this->status($id);
        });
    }
    private function jobActionWhere(string $action): string
    {
        return $action==='rollback'?" AND (JSON_EXTRACT(payload,'$.undo.after') IS NOT NULL OR JSON_UNQUOTE(JSON_EXTRACT(payload,'$.action'))='create')":"";
    }
    private function archiveJob(array $job,array $extra=[]): void
    {
        $id=$job['id'];$meta=is_array($job['meta'])?$job['meta']:(json_decode($job['meta'],true,64,JSON_THROW_ON_ERROR)?:[]);
        $meta['cleanup']=['at'=>gmdate('Y-m-d H:i:s'),'user_id'=>$this->user,'previous_status'=>$job['status']]+$extra;
        $this->db->update('listingbridge_rows',['status'=>'skipped','message'=>'Job cleared; further processing has stopped. The article has been preserved.'],'job_id='.$this->db->q($id)." AND status NOT IN ('created','updated','unchanged','duplicate','skipped','source_error','rolled_back')");
        $this->db->update('listingbridge_keys',['status'=>'created'],'job_id='.$this->db->q($id)." AND article_id>0 AND status<>'rolled_back'");
        $this->db->exec('DELETE FROM '.$this->db->table('listingbridge_keys').' WHERE job_id='.$this->db->q($id).' AND article_id=0');
        $this->update($id,['status'=>'archived','revision'=>(int)$job['revision']+1,'meta'=>$meta]);
    }
    public function finishCleanup(string $id,bool $keepJob=false,bool $keepRollback=false,bool $removeMedia=false,bool $stopUnfinished=false): array
    {
        return (new CleanupService($this->db,$this->user,fn(array $row,array $settings)=>$this->rowSummary($row,$settings)))->run($id,$keepJob,$keepRollback,$removeMedia,$stopUnfinished);
    }
    public function cleanJobs(array $ids,bool $stopUnfinished=false): array
    {
        if (!$ids || count($ids)>200)throw new \RuntimeException('Select between 1 and 200 jobs.');
        foreach($ids as $id)if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \RuntimeException('Invalid job identifier.');
        $ids=array_values(array_unique($ids));
        $this->db->withLock(function()use($ids,$stopUnfinished){
            $this->db->requireTransactionalTables();
            $this->db->transaction(function()use($ids,$stopUnfinished){
                $jobs=[];
                foreach($ids as $id){
                    $job=$this->db->row('SELECT * FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($id).' AND user_id='.$this->user.' FOR UPDATE');
                    if(!$job)throw new \RuntimeException('Job not found or owned by another user.',404);
                    if($job['status']==='archived'){$jobs[]=$job;continue;}
                    if($job['status']==='cleaning')throw new \RuntimeException('Finish the ongoing end-of-import cleanup first.',409);
                    if(!$stopUnfinished&&!in_array($job['status'],['finished','finished_errors'],true))throw new \RuntimeException('Allow unfinished jobs to be stopped when clearing.');
                    $jobs[]=$job;
                }
                foreach($jobs as $job){$this->archiveJob($job);$this->db->update('listingbridge_jobs',['settings'=>'{}'],'id='.$this->db->q($job['id']));}
            });
        });
        $cleanup=(new MaintenanceService($this->db,$this->user))->run();$result=$this->catalog();$result['maintenance']=$cleanup;return $result;
    }
    /** Started writes retain their durable plan; only untouched errors are replanned. */
    private static function hasWrittenState(array $row): bool
    {
        $plan=json_decode($row['payload']??'[]',true)?:[];
        return !empty($row['article_id'])||!empty($plan['update_started'])||!empty($plan['related_done'])||!empty($plan['content_done']);
    }
    public function retry(string $id,int $revision): array
    {
        if(!empty($this->job($id)['settings']['cleanup_finalized']))throw new \RuntimeException('This job was finalized. Create a new job instead of retrying.');
        return $this->db->withLock(function() use($id,$revision) {
            $job=$this->job($id);
            if ((int)$job['revision']!==$revision) { return $this->status($id); }
            if (!in_array($job['status'],['finished_errors','validated','importing'],true)) { throw new \RuntimeException('No completed errors to revalidate.'); }
            DebugLog::write('job.retry',['job_id'=>$id,'revision'=>$revision]);
            $last=0;
            do{
                $rows=$this->db->rows('SELECT id,article_id,payload FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.$last." AND status IN ('error','import_error','incomplete','creating') ORDER BY id LIMIT 100");
                foreach($rows as $row){$last=(int)$row['id'];if(!self::hasWrittenState($row))$this->db->update('listingbridge_rows',['status'=>'staged','message'=>''],'id='.$last.' AND job_id='.$this->db->q($id));}
            }while(count($rows)===100);
            $this->update($id,['status'=>'validating','validation_cursor'=>0,'import_cursor'=>0,'revision'=>$revision+1]);
            return $this->status($id);
        });
    }
    public function status(string $id,int $page=0,string $filter='all'): array
    {
        $job=$this->job($id);$editable=$this->canConfigure($job); $meta=$job['meta']; unset($job['meta'],$job['user_id']);$job['settings_editable']=$editable;$job['cleanup_finalized']=!empty($job['settings']['cleanup_finalized']);$job['cleanup_policy']=$meta['final_cleanup']['options']??['keep_job'=>!empty($job['settings']['save_job']),'keep_rollback'=>!empty($job['settings']['keep_rollback']),'remove_media'=>!empty($job['settings']['default_remove_media'])];
        $job['selected_sheet']=$meta['prep']['sheet']??$meta['transfer']['sheet']??null;
        $job['sheets']=array_map(static fn($sheet)=>['id'=>$sheet['id'],'name'=>$sheet['name']],$meta['sheets'] ?? []);
        $job['preparation']=['phase'=>$meta['prep']['phase'] ?? 'pending','strings'=>$meta['prep']['string_count'] ?? 0,'records'=>$meta['prep']['row_count'] ?? 0];
        $job['delimiter']=$meta['delimiter'] ?? null;
        $job['transfer_pending']=isset($meta['transfer']);
        $job['transfer_sheet']=$meta['transfer']['sheet']??null;
        $job['transfer_available']=$this->canExportTransfer($job)&&class_exists(\ZipArchive::class);
        $counts=[];
        foreach ($this->db->rows('SELECT status,COUNT(*) AS qty FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' GROUP BY status') as $row) { $counts[$row['status']]=(int)$row['qty']; }
        $job['counts']=$counts;$job['options_editable']=!$job['cleanup_finalized']&&!in_array($job['status'],['uploaded','preparing','validating'],true)&&($editable||($counts['action_required']??0)>0||($counts['error']??0)>0);
        $job['media_progress']=$meta['media_progress']??['total'=>0,'done'=>0];
        $job['retention_expires']=$meta['retention_expires']??null;
        $job['retention_saved']=!empty($job['settings']['save_job'])||!empty($job['settings']['keep_rollback']);
        $job['retention_blocked']=false;
        if($job['status']==='finished_errors'&&!$job['retention_saved']){
            $job['retention_blocked']=(bool)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)
                ." AND status IN ('creating','incomplete','import_error') AND (article_id>0 OR JSON_UNQUOTE(JSON_EXTRACT(payload,'$.update_started'))='true')");
        }
        $job['retention_mode']=RetentionPolicy::mode($job['settings']);
        $job['run_scope']=$meta['run_scope'] ?? 'all';
        $job['has_run']=isset($meta['run_scope'])||!empty($meta['import_started']);
        $job['run_progress']=null;
        if(isset($meta['run_total'])){
            $left=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.(int)$job['import_cursor'].$this->importScopeSql($job['run_scope']));
            $job['run_progress']=['total'=>(int)$meta['run_total'],'done'=>max(0,(int)$meta['run_total']-$left)];
        }$job['runnable']=['create'=>$counts['valid'] ?? 0,'update'=>$counts['valid_update'] ?? 0];
        if (($counts['creating'] ?? 0)+($counts['incomplete'] ?? 0)+($counts['import_error'] ?? 0)>0) {
            foreach ($this->db->rows("SELECT JSON_UNQUOTE(JSON_EXTRACT(payload,'$.action')) AS action,COUNT(*) AS qty FROM ".$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND status IN ('creating','incomplete','import_error') GROUP BY action") as $pending) { if (isset($job['runnable'][$pending['action']])) { $job['runnable'][$pending['action']]+=(int)$pending['qty']; } }
        }
        $job['runnable']['all']=$job['runnable']['create']+$job['runnable']['update'];
        $job['actions']=['repeat'=>RetentionPolicy::mode($job['settings'])!=='immediate'&&in_array($job['status'],['validated','finished','finished_errors','importing'],true),'publish'=>false,'rollback'=>false];
        if(in_array($job['status'],['validated','finished','finished_errors'],true)){
            $job['actions']['publish']=(bool)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND article_id>0 AND status IN ('created','updated','action_error','incomplete','import_error','creating')");
            $job['actions']['rollback']=(bool)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND article_id>0 AND status IN ('created','updated','action_error','incomplete','import_error','creating') AND (JSON_EXTRACT(payload,'$.undo.after') IS NOT NULL OR JSON_UNQUOTE(JSON_EXTRACT(payload,'$.action'))='create')");
        }
        if($job['cleanup_finalized']){$job['actions']['publish']=false;$job['runnable']=['create'=>0,'update'=>0,'all'=>0];}
        $job['job_action']=$meta['job_action']??null;
        $job['validated_count']=(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id<='.(int)$job['validation_cursor']);
        $where=$this->resultFilterSql($filter);$filterCounts=[];
        foreach (self::RESULT_FILTERS as $name=>$statuses) { $filterCounts[$name]=$name==='all'?(int)$job['total']:array_sum(array_intersect_key($counts,array_flip($statuses))); }
        $matched=$filterCounts[$filter];$pages=max(1,(int)ceil($matched/100));$page=max(0,min($page,$pages-1));
        $rows=$this->db->rows('SELECT `id` AS row_id,`row_number`,`status`,`article_id`,`message`,`payload`,`raw_data` FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).$where.' ORDER BY id LIMIT 100 OFFSET '.($page*100));
        foreach ($rows as &$row) {
            $payload=json_decode($row['payload'],true) ?: [];
            $summary=$this->rowSummary($row,$job['settings']);unset($row['payload'],$row['raw_data']);
            $row=array_merge($row,$summary);$row['requested_id']=$payload['requested_id'] ?? null;
        } unset($row);
        $preview=$this->db->rows('SELECT raw_data FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND status<>'source_error' ORDER BY id LIMIT 5");
        $samples=array_map(static fn($record)=>array_map(static fn($value)=>mb_substr((string)$value,0,300),json_decode($record['raw_data'],true) ?: []),$preview);
        return ['job'=>$job,'rows'=>$rows,'samples'=>$samples,'pagination'=>['page'=>$page,'pages'=>$pages,'total'=>$matched,'all_total'=>(int)$job['total'],'filter'=>$filter],'filter_counts'=>$filterCounts];
    }
    private function resultFilterSql(string $filter): string
    {
        if (!array_key_exists($filter,self::RESULT_FILTERS)) { throw new \RuntimeException('Unknown results filter.'); }
        return $filter==='all'?'':' AND status IN ('.implode(',',array_map([$this->db,'q'],self::RESULT_FILTERS[$filter])).')';
    }
    private function canConfigure(array $job): bool
    {
        if (!empty($job['settings']['cleanup_finalized']) || !in_array($job['status'],['staged','configured','validated'],true) || !empty($job['meta']['import_started'])) { return false; }
        if ($this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($job['id'])." AND (article_id>0 OR status IN ('created','updated','creating','incomplete','import_error') OR COALESCE(JSON_UNQUOTE(JSON_EXTRACT(payload,'$.update_started')),'false')='true')")) { return false; }
        return !(int)$this->db->value('SELECT COUNT(*) FROM '.$this->db->table('listingbridge_keys').' WHERE job_id='.$this->db->q($job['id']));
    }
    private function rowSummary(array $row,array $settings): array
    {
        $plan=json_decode($row['payload'],true) ?: [];
        if(isset($plan['cleanup_summary']))return $plan['cleanup_summary'];$raw=json_decode($row['raw_data'] ?? '[]',true) ?: [];$mapped=[];
        $mapped=RowPlanner::mappedValues($raw,$settings,true);
        $action=$plan['action'] ?? '';$changes=[];
        $rolledBack=($row['status']??'')==='rolled_back';
        $published=!empty($plan['published_by_job']);
        $observedAfter=$plan['undo']['after']??null;
        $isUpdate=in_array($action,['update','unchanged'],true);
        $article=$action==='requires_action'?[]:($isUpdate?($plan['article_changes'] ?? []):($plan['article'] ?? []));
        foreach (array_merge($article,$plan['custom_explicit'] ?? []) as $name=>$value) {
            if (in_array($name,['id','note','source_key'],true)) { continue; }
            $before=$isUpdate?($plan['before'][str_starts_with($name,'jr_')?'custom':'article'][$name] ?? null):null;
            $group=str_starts_with($name,'jr_')?'custom':'article';
            if(array_key_exists($name,$observedAfter[$group]??[]))$value=$observedAfter[$group][$name];
            if($name==='state'&&$published)$value=1;
            if ($isUpdate && ($before===null)===($value===null) && (string)$before===(string)$value) { continue; }
            $changes[]=['field'=>$name,'before'=>$before,'after'=>$value];
        }
        if($isUpdate&&$published&&!array_key_exists('state',$article)){
            $before=$plan['undo']['before']['article']['state']??$plan['before']['article']['state']??null;
            $after=1;
            if((string)$before!==(string)$after)$changes[]=['field'=>'state','before'=>$before,'after'=>$after];
        }
        if($rolledBack){if($isUpdate){foreach($changes as &$change){$value=$change['before'];$change['before']=$change['after'];$change['after']=$value;}unset($change);}else{$changes=[['field'=>'state','before'=>($published?1:($observedAfter['article']['state']??$plan['article']['state']??null)),'after'=>null]];}$action='rollback';$plan['media']=[];$plan['new_options']=[];}
        $matched=$plan['matched_by']??($settings['match']??'id');$key=$matched==='field'?($settings['match_field']??''):$matched;
        return ['title'=>$plan['article']['title'] ?? $mapped['title'] ?? '', 'action'=>$action,'issues'=>$plan['issues']??[],'conflict_job'=>$plan['conflict_job']??'','lifecycle'=>$plan['lifecycle']??[],'target_id'=>$action==='requires_action'?(int)($plan['article']['id']??0):($isUpdate?(int)$plan['article']['id']:(int)($row['article_id'] ?? 0)),'match_key'=>$key,'match_value'=>$plan['matched_value'] ?? $mapped[$key] ?? '', 'changes'=>$changes,'media'=>$plan['media']??[],'new_options'=>$plan['new_options'] ?? [],'skipped_option_values'=>$plan['skipped_option_values'] ?? [],'skipped_fields'=>array_values(array_unique(array_merge($settings['skip_fields'] ?? [],$plan['skipped_values'] ?? [])))];
    }
    public function saveProfile(string $id,string $title): void
    {
        $job=$this->job($id); $title=trim($title);
        if ($title==='' || mb_strlen($title)>150 || !$job['settings']['mapping']) { throw new \RuntimeException('Save a mapping first and enter a profile name (up to 150 characters).'); }
        $this->db->insert('listingbridge_profiles',['user_id'=>$this->user,'title'=>$title,'settings'=>self::json($job['settings']),'headers'=>self::json($job['headers']),'created'=>gmdate('Y-m-d H:i:s')]);
    }
    public function saveJobPreference(string $id,int $revision,bool $save): array
    {
        return $this->db->withLock(function() use($id,$revision,$save) {
            $job=$this->job($id);
            if ((int)$job['revision']!==$revision) { throw new \RuntimeException('Job changed. Refresh the status.',409); }
            $settings=$job['settings'];$settings['save_job']=RetentionPolicy::mode($settings)==='immediate'?false:$save;
            $this->update($id,['settings'=>$settings,'revision'=>$revision+1]);return $this->status($id);
        });
    }
    public function optionValues(string $id): array
    {
        $job=$this->job($id);$settings=$job['settings'];$pending=!$this->canConfigure($job);$groups=[];$last=0;$categories=[];$definitions=[];
        do {
            $rows=$this->db->rows('SELECT id,raw_data,payload FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).' AND id>'.$last.($pending?" AND status IN ('action_required','error') AND article_id=0":" AND status<>'source_error'").' ORDER BY id LIMIT 500');
            foreach($rows as $row) {
                $last=(int)$row['id'];$raw=json_decode($row['raw_data'],true) ?: [];$rowIssues=json_decode($row['payload']??'[]',true)['issues']??[]; $data=array_replace($settings['defaults'] ?? [],RowPlanner::mappedValues($raw,$settings));
                try { $cat=!empty($settings['category_from_file'])?$this->catalog->resolveCategory($data['catid']??'',(int)$settings['category_id'],$settings['category_map']??[]):(int)$settings['category_id'];if(!isset($categories[$cat]))$categories[$cat]=$this->catalog->fields($cat); }catch(\Throwable $e){continue;}
                foreach($data as $name=>$text) {
                    if(!isset($categories[$cat][$name])||!in_array($categories[$cat][$name]['type']??'', ['select','selectmultiple','checkboxes','radiobuttons'],true))continue;
                    $definitions[$name]=$categories[$cat][$name];try{$parts=RowPlanner::options((string)$text);}catch(\Throwable $e){continue;}
                    foreach(array_unique($parts) as $part){$key=hash('sha256',$part);if(!isset($groups[$name][$key]))$groups[$name][$key]=['source'=>$part,'qty'=>0];$groups[$name][$key]['qty']++;foreach($rowIssues as $issue)if(($issue['kind']??'')==='allow_empty'&&$issue['field']===$name&&in_array($part,$issue['sources']??[],true))$groups[$name][$key]['needs_empty']=true;}
                }
                if(array_sum(array_map('count',$groups))>5000)throw new \RuntimeException('Too many distinct values: use smaller files.');
            }
        }while(count($rows)===500);
        $result=[];
        foreach($groups as $name=>$values) {
            $field=$definitions[$name];$options=$this->db->rows('SELECT text,value,control_field,optionid FROM '.$this->db->table('jreviews_fieldoptions').' WHERE fieldid='.(int)$field['fieldid'].' ORDER BY text,value,optionid');
            $unknown=[];foreach($values as $entry){
                $rule=null;foreach($settings['option_mapping'][$name]??[] as $r)if($r['source']===$entry['source']){$rule=$r;break;}
                $matches=$this->db->rows('SELECT value,control_field FROM '.$this->db->table('jreviews_fieldoptions').' WHERE fieldid='.(int)$field['fieldid'].' AND (text='.$this->db->q($entry['source']).' OR value='.$this->db->q($entry['source']).')');
                $automatic=count($matches)===1&&trim((string)($matches[0]['control_field']??''))==='';$recognition=[];if(!$matches){$recognition=(new RowPlanner($this->db,$this->catalog))->recognizeEmployeeOption($field,$entry['source'],$options);if(isset($recognition['match'])){$matches=[$recognition['match']];$automatic=true;}}
                $unknown[]=$entry+['suggestion'=>$recognition['suggestion']??null,'recognized'=>$automatic,'automatic'=>$automatic&&!$rule,'decision'=>$rule??($automatic?['action'=>'map','target'=>$matches[0]['value']]:null)];
            }
            if($unknown)$result[]=['name'=>$name,'fieldid'=>(int)$field['fieldid'],'title'=>$field['title'],'required'=>(bool)$field['required'],'options'=>array_values($options),'values'=>$unknown];
        }
        return ['fields'=>$result,'scope'=>$pending?'pending':'all'];
    }
    public function setLanguage(string $language): array
    {
        $settings=(new AppSettings($this->db))->save(['ui_language'=>$language]);
        return ['language'=>$settings['language']];
    }
    public function categoryValues(string $id,int $column): array
    {
        $job=$this->job($id);
        if ($column<0 || $column>=count($job['headers']) || in_array($job['status'],['uploaded','preparing'],true)) { throw new \RuntimeException('Select a category column after file preparation.'); }
        $rows=$this->db->rows("SELECT TRIM(JSON_UNQUOTE(JSON_EXTRACT(raw_data,'$[".$column."]'))) COLLATE utf8mb4_bin AS value,COUNT(*) AS qty FROM ".$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id)." AND status<>'source_error' GROUP BY value ORDER BY value LIMIT 1001");
        if (count($rows)>1000) { throw new \RuntimeException('More than 1000 distinct categories in this column. Check the selected column.'); }
        foreach ($rows as &$row) { $row['value']=trim((string)($row['value'] ?? ''));$row['qty']=(int)$row['qty'];if(mb_strlen($row['value'])>500){throw new \RuntimeException('Values are too long. Select the category identifier column.');} }unset($row);
        return ['values'=>$rows];
    }
    public function resetSheet(string $id,int $revision,int $sheet): array
    {
        return $this->db->withLock(function() use($id,$revision,$sheet) {
            $job=$this->job($id);
            if ((int)$job['revision']!==$revision || $job['format']!=='xlsx' || isset($job['meta']['transfer']) || !in_array($job['status'],['staged','configured'],true) || (int)$job['validation_cursor']>0 || !isset($job['meta']['sheets'][$sheet])) { throw new \RuntimeException('Another worksheet can only be selected before validation.'); }
            $this->db->transaction(function() use($id,$revision,$job) {
                $this->db->exec('DELETE FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id));
                $meta=$job['meta'];$meta['prep']=null;$meta['media_progress']=['total'=>0,'done'=>0];$settings=$job['settings'];$settings['mapping']=[];$settings['field_mapping']=[];$settings['category_map']=[];$settings['option_mapping']=[];$settings['defaults']=[];$settings['skip_fields']=[];$settings['clear_fields']=[];$settings['copy_name']=true;
                $this->update($id,['meta'=>$meta,'settings'=>$settings,'headers'=>[],'total'=>0,'status'=>'uploaded','validation_cursor'=>0,'import_cursor'=>0,'revision'=>$revision+1]);
            });return $this->status($id);
        });
    }
    private function canExportTransfer(array $job): bool
    {
        return RetentionPolicy::mode($job['settings'])!=='immediate'&&in_array($job['status'],['validated','finished','finished_errors'],true)
            &&!empty($job['headers'])&&(isset($job['settings']['field_mapping'])||!empty($job['settings']['mapping']));
    }

    private function transferSource(array $job): array
    {
        $id=$job['id'];
        $meta=$job['meta'];
        $seen=[];
        while(!empty($meta['repeat_of'])){
            if(isset($seen[$id]))throw new \RuntimeException('Invalid transfer source history.');
            $seen[$id]=true;
            $id=$meta['repeat_of'];
            PrivateFiles::path($id,$job['format']);
            $json=$this->db->value('SELECT meta FROM '.$this->db->table('listingbridge_jobs').' WHERE id='.$this->db->q($id)
                .' AND user_id='.$this->user.' AND format='.$this->db->q($job['format']));
            if(!is_string($json))throw new \RuntimeException('The original import file is no longer available.');
            $meta=json_decode($json,true,64,JSON_THROW_ON_ERROR);
        }
        return [PrivateFiles::path($id,$job['format']),$meta];
    }

    public function prepareTransfer(string $id,int $revision,array $options=[]):array
    {
        return $this->db->withLock(function()use($id,$revision,$options){$job=$this->job($id);if((int)$job['revision']!==$revision||!$this->canExportTransfer($job))throw new \RuntimeException('Validate the job and refresh its status before preparing transfer media.',409);return ['transfer'=>(new TransferMedia($this->db))->prepare($job,$options)];});
    }
    private function transferReport(string $id):array
    {
        $rows=$this->db->rows('SELECT `row_number`,`status`,`message` FROM '.$this->db->table('listingbridge_rows').' WHERE `job_id`='.$this->db->q($id).' ORDER BY `row_number`');
        return array_map(static fn($row)=>['row_number'=>(int)$row['row_number'],'status'=>$row['status'],'message'=>DebugLog::clean($row['message'],1800)],$rows);
    }
    public function downloadTransfer(string $id,int $revision): void
    {
        $job=$this->job($id);
        if((int)$job['revision']!==$revision||!$this->canExportTransfer($job)){
            throw new \RuntimeException('Run Check changes before downloading the transfer package.',409);
        }
        [$source,$sourceMeta]=$this->transferSource($job);
        $checksum=is_file($source)?hash_file('sha256',$source):false;
        if($checksum===false)throw new \RuntimeException('The original import file is no longer available.');

        $settings=$job['settings'];
        unset($settings['owner_id'],$settings['save_job']);
        $settings['field_mapping']=RowPlanner::assignments($settings);
        $settings['category_map']??=[];
        if(!empty($settings['category_from_file'])){
            $column=RowPlanner::assignments($settings)['catid'];
            $known=array_column($settings['category_map'],'category_id','source');
            foreach($this->categoryValues($id,(int)$column)['values'] as $row){
                $value=$row['value'];
                if($value===''||isset($known[$value]))continue;
                $settings['category_map'][]=['source'=>$value,'category_id'=>$this->catalog->resolveCategory($value)];
                $known[$value]=true;
            }
        }
        $categoryIds=array_column($settings['category_map']??[],'category_id');
        $categoryIds[]=$settings['category_id']??0;
        if(isset($settings['defaults']['catid']))$categoryIds[]=$settings['defaults']['catid'];
        $paths=[];
        foreach(array_unique(array_map('intval',$categoryIds)) as $categoryId){
            if($categoryId<1)continue;
            $this->catalog->category($categoryId);
            $path=$this->db->value('SELECT path FROM '.$this->db->table('categories').' WHERE id='.$categoryId);
            if(!is_string($path)||$path==='')throw new \RuntimeException('A source category does not have a Joomla alias path.');
            $paths[$categoryId]=$path;
        }
        $manifest=[
            'filename'=>$job['filename'],'format'=>$job['format'],'headers'=>$job['headers'],
            'delimiter'=>$sourceMeta['delimiter']??'auto','sheet'=>(int)($sourceMeta['prep']['sheet']??0),
            'settings'=>$settings,'categories'=>$paths,'sha256'=>$checksum,'transfer_options'=>$job['meta']['transfer_bundle']['options']??[], 'media_warnings'=>$job['meta']['transfer_bundle']['warnings']??[],
        ];
        if(!empty($manifest['transfer_options']['report']))$manifest['report']=$this->transferReport($id);
        $destination=PrivateFiles::path(bin2hex(random_bytes(16)),'zip');
        try{
            TransferPackage::write($destination,$source,$manifest,(new TransferMedia($this->db))->ready($job));
            $app=Factory::getApplication();
            $app->setHeader('Content-Type','application/zip',true);
            $app->setHeader('Content-Disposition','attachment; filename="listingbridge-transfer-'.$id.'.zip"',true);
            $app->sendHeaders();
            readfile($destination);
        }finally{ if(is_file($destination))@unlink($destination); }
    }

    public function uploadTransfer(?array $file,bool $confirmIds,bool $saveJob=false,?string $uploadToken=null): array
    {
        if($uploadToken!==null)return $this->db->withLock(function()use($file,$confirmIds,$saveJob,$uploadToken){$this->assertUploadTicket($uploadToken);return $this->uploadTransferSource($file,$confirmIds,$saveJob,$uploadToken);});
        return $this->db->withLock(fn()=>$this->uploadTransferSource($file,$confirmIds,$saveJob));
    }
    private function uploadTransferSource(?array $file,bool $confirmIds,bool $saveJob,?string $uploadToken=null): array
    {
        $this->verifyUpload($file);
        $id=$uploadToken??bin2hex(random_bytes(16));
        $manifest=TransferPackage::unpack($file['tmp_name'],$id,fn(array $package)=>$this->transferSettings($package,$confirmIds));
        return $this->registerSource($id,$manifest['format'],$manifest['filename'],
            is_string($manifest['delimiter']??null)?$manifest['delimiter']:'auto',$saveJob,[
                'sheet'=>$manifest['sheet'],'headers'=>$manifest['headers'],'settings'=>$manifest['settings'],
            ],$uploadToken!==null);
    }

    private function transferSettings(array $package,bool $confirmIds): array
    {
        $settings=$package['settings'];
        if(!is_array($settings['defaults']??null)||!is_array($settings['category_map']??null)||!array_is_list($settings['category_map'])||count($settings['category_map'])>1000
            ||!is_array($settings['field_mapping']??null)){
            throw new \RuntimeException('Invalid mappings in the transfer package.');
        }
        $fields=RowPlanner::assignments($settings);
        if(!$confirmIds&&array_intersect(array_keys($fields+$settings['defaults']),['id','created_by','access'])){
            throw new \RuntimeException('Confirm that Joomla IDs in the source file refer to the same records on this server.');
        }

        $this->catalog->check();
        $categories=$this->db->rows('SELECT c.id,c.path FROM '.$this->db->table('categories').' c JOIN '
            .$this->db->table('jreviews_categories')." j ON j.id=c.id AND j.`option`='com_content'"
            ." WHERE c.extension='com_content' AND c.published>=0");
        $idsByPath=[];
        foreach($categories as $row)$idsByPath[$row['path']][]=(int)$row['id'];
        $categoryId=static function($sourceId)use($package,$idsByPath): int {
            if(!is_int($sourceId)&&(!is_string($sourceId)||!ctype_digit($sourceId))){
                throw new \RuntimeException('Invalid source category in the transfer package.');
            }
            $path=$package['categories'][$sourceId]??null;
            if(!is_string($path)||count($idsByPath[$path]??[])!==1){
                throw new \RuntimeException('Destination JReviews category is missing or ambiguous: '.(is_string($path)?$path:'#'.$sourceId));
            }
            return $idsByPath[$path][0];
        };
        if(!empty($settings['category_id']))$settings['category_id']=$categoryId($settings['category_id']);
        if(isset($settings['defaults']['catid']))$settings['defaults']['catid']=(string)$categoryId($settings['defaults']['catid']);
        foreach($settings['category_map']??[] as $index=>$entry){
            if(!is_array($entry))throw new \RuntimeException('Invalid category mapping in the transfer package.');
            $settings['category_map'][$index]['category_id']=$categoryId($entry['category_id']??null);
        }
        $settings['owner_id']=$this->user;
        return $settings;
    }

    public function restoreTransfer(string $id,int $revision): array
    {
        $job=$this->job($id);
        $transfer=$job['meta']['transfer']??null;
        if(!$transfer&&in_array($job['status'],['configured','validating','validated'],true))return $this->status($id);
        if(!$transfer||$job['status']!=='staged')throw new \RuntimeException('Prepare the transfer source first.',409);
        if($job['headers']!==$transfer['headers'])throw new \RuntimeException('Prepared column headers do not match the transfer package.');
        return $this->configure($id,array_replace($transfer['settings'],($transfer['settings']['media_source']??'url')==='upload'?['media_upload_id'=>$id]:[]),$revision);
    }

    public function downloadReport(string $id,string $filter='all'): void
    {
        $job=$this->job($id);$where=$this->resultFilterSql($filter); $app=Factory::getApplication();
        $app->setHeader('Content-Type','text/csv; charset=utf-8',true); $app->setHeader('Content-Disposition','attachment; filename="listingbridge-import-'.$id.($filter==='all'?'':'-'.$filter).'.csv"',true); $app->sendHeaders();
        $out=fopen('php://output','wb'); fwrite($out,"\xEF\xBB\xBF");
        fputcsv($out,['record','status','article_id','title','action','match_key','match_value','changes_json','new_options_json','skipped_fields_json','skipped_values_json','media_json','issues_json','message'],',','"',''); $last=0;
        do {
            $rows=$this->db->rows('SELECT `id`,`row_number`,`status`,`article_id`,`message`,`payload`,`raw_data` FROM '.$this->db->table('listingbridge_rows').' WHERE job_id='.$this->db->q($id).$where.' AND id>'.$last.' ORDER BY id LIMIT 100');
            foreach ($rows as $row) { $last=(int)$row['id'];$summary=$this->rowSummary($row,$job['settings']);$values=[$row['row_number'],$row['status'],$summary['target_id'],$summary['title'],$summary['action'],$summary['match_key'],$summary['match_value'],self::json($summary['changes']),self::json($summary['new_options']),self::json($summary['skipped_fields']),self::json($summary['skipped_option_values']),self::json($summary['media']),self::json($summary['issues']),I18n::translate($row['message'])];fputcsv($out,array_map([CsvFile::class,'safeExport'],$values),',','"',''); }
        } while (count($rows)===100);
        fclose($out);
    }
    public static function json($value): string { return json_encode($value,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR); }
}
