<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** One-time compatibility boundary for the former Joomla component identity. */
final class LegacyMigration
{
    public const ELEMENT='com_rateworkimport';
    private const TABLES=['jobs','rows','keys','profiles'];
    public static function parameters($db):array
    {
        $raw=$db->setQuery("SELECT params FROM #__extensions WHERE type='component' AND element=".$db->quote(self::ELEMENT))->loadResult();
        return json_decode($raw?:'{}',true,64,JSON_THROW_ON_ERROR)?:[];
    }
    public static function migrate($db):void
    {
        $names=$db->getTableList();$prefix=$db->getPrefix();$renames=[];$empty=[];
        foreach(self::TABLES as $suffix){$old=$prefix.'rateworkimport_'.$suffix;$new=$prefix.'listingbridge_'.$suffix;
            if(!in_array($old,$names,true))continue;
            if(in_array($new,$names,true)){
                if((int)$db->setQuery('SELECT COUNT(*) FROM '.$db->quoteName($new))->loadResult()!==0)throw new \RuntimeException('Both legacy and ListingBridge job tables contain data. Migration stopped; neither copy was overwritten.');
                $holding=$new.'_empty_'.bin2hex(random_bytes(4));$renames[]=$db->quoteName($new).' TO '.$db->quoteName($holding);$empty[]=$holding;
            }
            $renames[]=$db->quoteName($old).' TO '.$db->quoteName($new);
        }
        if($renames)$db->setQuery('RENAME TABLE '.implode(',',$renames))->execute();
        foreach($empty as $table)$db->setQuery('DROP TABLE '.$db->quoteName($table))->execute();
        $oldId=(int)$db->setQuery("SELECT extension_id FROM #__extensions WHERE type='component' AND element=".$db->quote(self::ELEMENT))->loadResult();
        if($oldId){
            $db->setQuery('UPDATE #__menu SET published=0 WHERE component_id='.$oldId)->execute();
            $db->setQuery('DELETE FROM #__update_sites_extensions WHERE extension_id='.$oldId)->execute();
            $db->setQuery('DELETE FROM #__updates WHERE extension_id='.$oldId)->execute();
            $db->setQuery('UPDATE #__extensions SET enabled=0 WHERE extension_id='.$oldId)->execute();
        }
    }
    public static function mediaMarker(array $metadata):string{return (string)($metadata['listingbridge_import']??$metadata['ratework_import']??'');}
    public static function mediaMarkerSql():string{$json="IF(JSON_VALID(CONVERT(metadata USING utf8mb4)),CONVERT(metadata USING utf8mb4),'{}')";return "COALESCE(JSON_UNQUOTE(JSON_EXTRACT($json,'$.listingbridge_import')),JSON_UNQUOTE(JSON_EXTRACT($json,'$.ratework_import')))";}
    public static function temporaryDirectory(string $secret):string{return rtrim(sys_get_temp_dir(),'/\\').'/ratework-import-'.substr(hash('sha256',JPATH_ROOT.$secret),0,24);}
    public static function articleMarkerPrefix():string{return 'ratework-import:';}
    public static function lockName($db):string{return 'rateworkimport:'.substr(hash('sha256',JPATH_ROOT.'|'.$db->getPrefix()),0,45);}
    public static function transferManifest():string{return 'ratework-transfer.json';}
    public static function mediaRoot():string{return 'images/rateworkimport/';}
}
