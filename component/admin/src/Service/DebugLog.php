<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Factory;

/** Private level-based JSONL diagnostics with explicit retention and credential redaction. */
class DebugLog
{
    public const LIMIT=5242880;
    private static ?string $level=null;
    private static bool $writing=false;
    private static bool $muted=false;
    private static ?string $job=null;
    private static array $secrets=[];
    public static function systemName():string{return 'listingbridge-'.substr(hash('sha256',(string)Factory::getApplication()->get('secret')),0,16).'-debug.jsonl';}
    public static function scope(?string $id):void{self::$secrets=[];self::$job=is_string($id)&&preg_match('/^[a-f0-9]{32}$/D',$id)?$id:null;self::$muted=false;}
    public static function files():array{
        $dir=PrivateFiles::directory(false);if(!is_dir($dir))return [];$files=[];foreach(scandir($dir)?:[] as $name)if(preg_match('/^(?:listingbridge-(?:[a-f0-9]{16}-)?debug|[a-f0-9]{32}\.debug)\.jsonl$/D',$name)&&is_file($dir.'/'.$name)&&!is_link($dir.'/'.$name))$files[]=$dir.'/'.$name;return $files;
    }
    public static function configure(string|bool|null $level=null):void{self::$level=is_bool($level)?($level?'maximum':'normal'):$level;self::$muted=false;}
    public static function level(?AppSettings $settings=null):string
    {
        if($settings)return $settings->get()['log_level'];
        return self::$level??=(new AppSettings(new Database))->get()['log_level'];
    }
    private static function sanitize($value,$key='')
    {
        if(preg_match('/password|passwd|secret|token|authorization|cookie|csrf|api[_-]?key|private[_-]?key/i',(string)$key))return '[redacted]';
        if(is_array($value)){foreach($value as $k=>&$v)$v=self::sanitize($v,$k);unset($v);return $value;}
        return is_string($value)?self::clean($value,0):$value;
    }
    public static function source(array $headers,array $values):array
    {
        $result=[];foreach($headers as $index=>$header)$result[($index+1).'. '.$header]=$values[$index]??null;return $result;
    }
    public static function path():string
    {
        $path=PrivateFiles::directory().'/'.(self::$job?self::$job.'.debug.jsonl':self::systemName());
        if(is_link($path))throw new \RuntimeException('Invalid debug log path.');
        return EncryptedFiles::file($path);
    }
    public static function clean(string $text,int $limit=1800):string
    {
        $text=preg_replace('~(https?://)[^\s/@]+:[^\s/@]+@~i','$1[redacted]@',$text);
        $text=preg_replace('/authorization\s*[:=]\s*(?:Bearer|Basic)\s+[^\s,;]+/i','authorization=[redacted]',$text);
        $text=preg_replace('~(https?://[^\s?]+)\?[^\s]*~i','$1?[redacted]',$text);
        $text=preg_replace('/\b(password|passwd|secret|token|authorization)\s*[:=]\s*[^\s,;]+/i','$1=[redacted]',$text);
        return $limit>0?mb_substr($text,0,$limit):$text;
    }
    public static function write(string $event,array $context=[],?\Throwable $error=null,?AppSettings $settings=null):void
    {
        if(self::$writing||self::$muted)return;self::$writing=true;
        try{
            $level=self::level($settings);if($level==='off')return;$detailed=$level!=='normal';
            if(isset($context['job_id'])&&preg_match('/^[a-f0-9]{32}$/D',(string)$context['job_id']))self::$job=$context['job_id'];
            $secrets=self::$secrets;$collect=function($values,bool $sensitive=false)use(&$collect,&$secrets){foreach($values as $key=>$value){$hidden=$sensitive||(bool)preg_match('/password|passwd|secret|token|authorization|cookie|csrf|api[_-]?key|private[_-]?key/i',(string)$key);if(is_array($value))$collect($value,$hidden);elseif($hidden&&is_string($value)&&$value!=='')$secrets[]=$value;}};$collect($context);self::$secrets=array_values(array_unique($secrets));
            $mask=function($value)use(&$mask,$secrets){if(is_array($value)){foreach($value as &$v)$v=$mask($v);unset($v);}elseif(is_string($value)){foreach($secrets as $secret)if($value===$secret)$value='[redacted]';elseif(strlen($secret)>=4)$value=str_replace($secret,'[redacted]',$value);}return $value;};$context=$mask($context);
            $important=$error!==null||in_array($event,['import.started','import.batch','import.finished','upload.accepted','job.retry','purge.begin','purge.error','log.level','job.action.row','job.action.completed'],true);
            if(!$detailed&&!$important)return;
            $record=['time'=>gmdate('c'),'version'=>UpdateStatus::VERSION,'level'=>$level,'event'=>$event];
            $keys=['diagnostic_id','category_id','asset_id','effective_parent_id','asset_found','asset_name','parent_id','lft','rgt','op','job_id','row_id','article_id','revision','duration_ms','actor','count','done','status'];
            if($detailed)$keys=array_merge($keys,['source','plan','stage','media','sql','result_count','request','result','file']);
            foreach($keys as $key)if(isset($context[$key])){
                $value=$context[$key];
                if($key==='sql'){$verb=strtoupper(strtok(ltrim((string)$value)," \t\r\n")?:'QUERY');$value=(preg_match('/^[A-Z]+$/D',$verb)?$verb:'QUERY').' [values omitted]';}
                $record[$key]=self::sanitize($value,$key);
            }
            if($error){$record['error']=['class'=>get_class($error),'code'=>$error->getCode(),'message'=>self::clean($mask($error->getMessage())),'file'=>basename($error->getFile()),'line'=>$error->getLine()];
                if($detailed)$record['trace']=array_map(static fn($f)=>['file'=>basename($f['file']??''),'line'=>$f['line']??0,'call'=>($f['class']??'').($f['type']??'').($f['function']??'')],$error->getTrace());
            }
            $file=fopen(self::path(),'c+b');if(!$file)return;
            try{if(!flock($file,LOCK_EX))return;fseek($file,0,SEEK_END);fwrite($file,json_encode($record,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_INVALID_UTF8_SUBSTITUTE)."\n");fflush($file);flock($file,LOCK_UN);}finally{fclose($file);}
        }catch(\Throwable $ignored){/* Logging must never change the result of an import. */}finally{self::$writing=false;}
    }
    public static function finish(string $jobId,?AppSettings $settings=null):void
    {
        try{
            $previous=self::$job;self::scope($jobId);$level=self::level($settings);self::write('import.finished',['job_id'=>$jobId],null,$settings);
            if($level!=='progressive'){self::clearFile(self::path());self::$muted=true;}self::$job=$previous;
        }catch(\Throwable $ignored){/* A log failure must not turn saved content into an import error. */}
    }
    private static function clearFile(string $path):void
    {
        if(!is_file($path))return;$path=EncryptedFiles::file($path);$file=fopen($path,'r+b');if(!$file)throw new \RuntimeException('Could not open the debug log.');
        try{if(!flock($file,LOCK_EX))throw new \RuntimeException('Debug log is busy.');if(!ftruncate($file,0))throw new \RuntimeException('Could not reset the debug log.');fflush($file);flock($file,LOCK_UN);}finally{fclose($file);}
    }
    public static function clear():array{foreach(self::files() as $path)self::clearFile($path);return self::info();}
    public static function info():array
    {
        $bytes=0;foreach(self::files() as $path){clearstatcache(true,$path);$bytes+=(int)filesize(EncryptedFiles::file($path));}return ['bytes'=>$bytes,'limit'=>null,'warning_threshold'=>self::LIMIT];
    }
    public static function download(?array $migration=null):void
    {
        $paths=[];
        foreach(self::files() as $path){
            $plain=EncryptedFiles::file($path);
            if(!is_readable($plain))throw new \RuntimeException('Could not read the debug log.');
            $paths[]=$plain;
        }
        $app=Factory::getApplication();$app->setHeader('Content-Type','application/x-ndjson; charset=utf-8',true);$app->setHeader('Content-Disposition','attachment; filename="listingbridge-debug-'.gmdate('Ymd-His').'.jsonl"',true);$app->sendHeaders();
        if($migration!==null)echo json_encode(['time'=>gmdate('c'),'event'=>'storage.pending','phase'=>$migration['phase']??'setup','done'=>(int)($migration['cursor']??0),'mode'=>$migration['mode']??null])."\n";
        foreach($paths as $path){$file=fopen($path,'rb');if(!$file)throw new \RuntimeException('Could not read the debug log.');
            try{if(flock($file,LOCK_SH)){fpassthru($file);flock($file,LOCK_UN);}}finally{fclose($file);}}

    }
}
