<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Canonical retention mode resolution shared by settings, storage setup, cleanup and maintenance. */
final class RetentionPolicy
{
    public const MODES=['minimal','immediate','extended'];
    public const MAX_DAYS=30;
    public const SCHEMA=2;
    /**
     * Resolves the effective mode without mutating the source array.
     * Legacy records used zero_retention (immediate cleanup), a custom retention_days
     * lifetime, or stored keep-job/rollback defaults to opt into extended retention.
     */
    public static function mode(array $settings):string
    {
        $mode=$settings['retention_mode']??null;
        if(in_array($mode,self::MODES,true))return $mode;
        if(!empty($settings['zero_retention']))return 'immediate';
        if((int)($settings['retention_days']??1)>1||!empty($settings['default_keep_job'])||!empty($settings['default_keep_rollback']))return 'extended';
        return 'minimal';
    }
    public static function days(array $settings):int
    {
        return max(1,min(self::MAX_DAYS,(int)($settings['retention_days']??1)));
    }
    public static function seconds(string $mode,int $days=1):int
    {
        return $mode==='immediate'?0:($mode==='extended'?max(1,min(self::MAX_DAYS,$days)):1)*86400;
    }
    public static function deadline(array $settings,int $completed):?int
    {
        if(!empty($settings['save_job'])||!empty($settings['keep_rollback']))return null;
        return $completed+self::seconds(self::mode($settings),self::days($settings));
    }
    public static function expired(array $job,int $now,int $fallbackDays=1):bool
    {
        if(!in_array($job['status']??'',['finished','finished_errors'],true))return false;
        if(!empty($job['settings']['save_job'])||!empty($job['settings']['keep_rollback']))return false;
        $deadline=$job['meta']['retention_expires']??null;
        if(!$deadline){
            $modified=strtotime(($job['modified']??'').' UTC');if(!$modified)return false;
            $settings=$job['settings']??[];
            $mode=self::mode($settings);
            // Jobs created before retention modes existed (no mode, day limit or extended flags stored)
            // default to the one-day extended grace lifetime unless explicitly saved.
            if(!isset($settings['retention_mode'])&&empty($settings['zero_retention'])&&!array_key_exists('retention_days',$settings)&&empty($settings['default_keep_job'])&&empty($settings['default_keep_rollback']))$mode='extended';
            $deadline=$modified+self::seconds($mode,(int)($settings['retention_days']??$fallbackDays));
        }
        return $now>=(int)$deadline;
    }
    /**
     * Normalizes component parameters in place. Returns true when a persisted migration is needed.
     * Extended preferences (keep job/rollback and days) are always stored and only applied in Extended mode.
     */
    public static function normalize(array &$params):bool
    {
        $before=$params;
        $mode=self::mode($params);
        $level=(string)($params['log_level']??(!empty($params['debug_mode'])?'maximum':'normal'));
        if(!in_array($level,['off','normal','maximum','progressive'],true))$level='normal';
        if($mode==='immediate'&&!in_array($level,['off','normal'],true))$level='normal';
        $params['retention_mode']=$mode;
        $params['zero_retention']=$mode==='immediate';
        $params['retention_days']=self::days($params);
        $params['default_keep_job']=!empty($params['default_keep_job']);
        $params['default_keep_rollback']=!empty($params['default_keep_rollback']);
        $params['default_remove_media']=!empty($params['default_remove_media']);
        $params['log_level']=$level;
        $params['debug_mode']=in_array($level,['maximum','progressive'],true);
        $params['settings_schema']=self::SCHEMA;
        return $before!==$params;
    }
}
