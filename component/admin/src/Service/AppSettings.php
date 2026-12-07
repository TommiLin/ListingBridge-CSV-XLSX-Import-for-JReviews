<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;
use Joomla\CMS\Factory;

class AppSettings
{
    public function __construct(private Database $db){}
    public function get():array
    {
        $row=$this->db->row('SELECT extension_id,params FROM '.$this->db->table('extensions')." WHERE element='com_rateworkimport' AND type='component'");
        if(!$row)throw new \RuntimeException('ListingBridge component record not found.');
        $params=json_decode($row['params']?:'{}',true,64,JSON_THROW_ON_ERROR);
        $level=$params['log_level']??(!empty($params['debug_mode'])?'maximum':'normal');if(!in_array($level,['off','normal','maximum','progressive'],true))$level='normal';
        return ['update_checks'=>filter_var($params['update_checks']??true,FILTER_VALIDATE_BOOLEAN),'language'=>$params['ui_language']??'auto','log_level'=>$level,'debug'=>in_array($level,['maximum','progressive'],true)];
    }
    public function updateChecks(bool $enabled):array
    {
        $row=$this->db->row('SELECT extension_id,params FROM '.$this->db->table('extensions')." WHERE element='com_rateworkimport' AND type='component'");if(!$row)throw new \RuntimeException('ListingBridge component record not found.');
        $params=json_decode($row['params']?:'{}',true,64,JSON_THROW_ON_ERROR);$params['update_checks']=$enabled;$this->db->update('extensions',['params'=>ImportService::json($params)],'extension_id='.(int)$row['extension_id']);try{Factory::getCache('_system')->clean();}catch(\Throwable $ignored){}return $this->get();
    }
    public function debug(bool $enabled):array{return $this->logging($enabled?'maximum':'normal');}
    public function logging(string $level):array
    {
        if(!in_array($level,['off','normal','maximum','progressive'],true))throw new \RuntimeException('Unknown logging level.',400);
        $row=$this->db->row('SELECT extension_id,params FROM '.$this->db->table('extensions')." WHERE element='com_rateworkimport' AND type='component'");
        if(!$row)throw new \RuntimeException('ListingBridge component record not found.');
        $params=json_decode($row['params']?:'{}',true,64,JSON_THROW_ON_ERROR);$params['log_level']=$level;$params['debug_mode']=in_array($level,['maximum','progressive'],true);
        $this->db->update('extensions',['params'=>ImportService::json($params)],'extension_id='.(int)$row['extension_id']);
        DebugLog::configure($level);if($level==='off')DebugLog::clear();
        try{Factory::getCache('_system')->clean();}catch(\Throwable $ignored){}
        return $this->get();
    }
}
