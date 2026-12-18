<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Factory;

/** Validated component defaults. Storage, retention, logging and interface preferences share one atomic save. */
class AppSettings
{
    private const LANGUAGES=['auto','ru-RU','en-GB','uk-UA'];
    private const LEVELS=['off','normal','maximum','progressive'];
    private const FIELDS=['ui_language','update_checks','log_level','retention_mode','retention_days','default_keep_job','default_keep_rollback','default_remove_media'];
    public function __construct(private Database $db){}
    private function record():array
    {
        $row=$this->db->row('SELECT extension_id,params FROM '.$this->db->table('extensions')." WHERE element='com_listingbridge' AND type='component'");
        if(!$row)throw new \RuntimeException('Component settings not found.');
        return $row;
    }
    private function decode(array $row):array
    {
        return json_decode(($row['params']??'')?:'{}',true,64,JSON_THROW_ON_ERROR);
    }
    private static function encode(array $params):string
    {
        return json_encode($params,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
    }
    /** Persists the one-time legacy migration and returns the normalized settings. */
    public function get():array
    {
        $row=$this->record();$params=$this->decode($row);
        if(RetentionPolicy::normalize($params))$this->persist((int)$row['extension_id'],$params,false);
        return $this->present($params);
    }
    private function persist(int $extensionId,array $params,bool $flush=true):void
    {
        $this->db->update('extensions',['params'=>self::encode($params)],'extension_id='.$extensionId);
        if(!$flush)return;
        try{Factory::getCache('_system')->clean();}catch(\Throwable $ignored){}
    }
    private function present(array $params):array
    {
        $level=(string)($params['log_level']??'normal');if(!in_array($level,self::LEVELS,true))$level='normal';
        $mode=RetentionPolicy::mode($params);
        $language=(string)($params['ui_language']??'auto');if(!in_array($language,self::LANGUAGES,true))$language='auto';
        return [
            'setup_completed'=>filter_var($params['setup_completed']??true,FILTER_VALIDATE_BOOLEAN),
            'storage_mode'=>$params['storage_mode']??'external',
            'storage_path'=>$params['storage_path']??'',
            'encrypt_storage'=>filter_var($params['encrypt_storage']??false,FILTER_VALIDATE_BOOLEAN),
            'retention_mode'=>$mode,
            'zero_retention'=>$mode==='immediate',
            'retention_days'=>RetentionPolicy::days($params),
            'default_keep_job'=>!empty($params['default_keep_job']),
            'default_keep_rollback'=>!empty($params['default_keep_rollback']),
            'default_remove_media'=>!empty($params['default_remove_media']),
            'update_checks'=>filter_var($params['update_checks']??true,FILTER_VALIDATE_BOOLEAN),
            'language'=>$language,
            'log_level'=>$level,
            'debug'=>in_array($level,['maximum','progressive'],true),
        ];
    }
    /**
     * Atomically validates and persists any subset of settings in one database update.
     * Extended preferences are stored in every mode and apply only in Extended mode.
     */
    public function save(array $input):array
    {
        foreach($input as $key=>$value)if(!in_array($key,self::FIELDS,true))throw new \RuntimeException('Unknown setting: '.(is_scalar($key)?(string)$key:''),400);
        $row=$this->record();$params=$this->decode($row);RetentionPolicy::normalize($params);
        if(array_key_exists('ui_language',$input)){
            $value=$input['ui_language'];if(!is_string($value)||!in_array($value,self::LANGUAGES,true))throw new \RuntimeException('Unknown interface language.',400);
            $params['ui_language']=$value;
        }
        if(array_key_exists('update_checks',$input))$params['update_checks']=filter_var($input['update_checks'],FILTER_VALIDATE_BOOLEAN);
        if(array_key_exists('log_level',$input)){
            $value=$input['log_level'];if(!is_string($value)||!in_array($value,self::LEVELS,true))throw new \RuntimeException('Unknown logging level.',400);
            $params['log_level']=$value;
        }
        if(array_key_exists('retention_mode',$input)){
            $value=$input['retention_mode'];if(!is_string($value)||!in_array($value,RetentionPolicy::MODES,true))throw new \RuntimeException('Invalid retention mode.',400);
            $params['retention_mode']=$value;
        }
        if(array_key_exists('retention_days',$input)){
            $value=filter_var($input['retention_days'],FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>RetentionPolicy::MAX_DAYS]]);
            if($value===false)throw new \RuntimeException('Retention days must be a whole number from 1 to 30.',400);
            $params['retention_days']=$value;
        }
        foreach(['default_keep_job','default_keep_rollback','default_remove_media'] as $key)if(array_key_exists($key,$input))$params[$key]=filter_var($input[$key],FILTER_VALIDATE_BOOLEAN);
        $mode=RetentionPolicy::mode($params);
        $level=(string)($params['log_level']??'normal');
        if($mode==='immediate'&&in_array($level,['maximum','progressive'],true)){
            // Explicitly requesting detailed logging in Immediate mode is invalid; changing only the
            // retention mode downgrades detailed logging instead of failing the combined save.
            if(array_key_exists('log_level',$input))throw new \RuntimeException('No retention allows only Off or Normal logging.',400);
            $params['log_level']='normal';
        }
        RetentionPolicy::normalize($params);
        $this->persist((int)$row['extension_id'],$params,true);
        try{if(class_exists(DebugLog::class))DebugLog::configure((string)$params['log_level']);}catch(\Throwable $ignored){}
        return $this->present($params);
    }
    public function updateChecks(bool $enabled):array
    {
        return $this->save(['update_checks'=>$enabled]);
    }
    public function debug(bool $enabled):array{return $this->logging($enabled?'maximum':'normal');}
    public function logging(string $level):array
    {
        if(!in_array($level,self::LEVELS,true))throw new \RuntimeException('Unknown logging level.',400);
        $settings=$this->save(['log_level'=>$level]);
        if($level==='off')DebugLog::clear();
        return $settings;
    }
}
