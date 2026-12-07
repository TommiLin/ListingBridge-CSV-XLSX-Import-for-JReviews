<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;
use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;

/** Durable storage outside public roots, with lossless migration of legacy job files. */
final class StorageLocation
{
    private static bool $migrationChecked=false;
    public static function preferred(string $root,?string $documentRoot=null):string
    {
        $root=realpath($root)?:$root;$public=$documentRoot?realpath($documentRoot):false;
        if($public&&self::within($root,$public))$root=$public;
        $secret=(string)Factory::getApplication()->get('secret');
        return dirname($root).'/listingbridge-private-'.substr(hash('sha256',JPATH_ROOT.$secret),0,24);
    }
    private static function within(string $path,string $root):bool
    {
        $path=rtrim(str_replace('\\','/',$path),'/');$root=rtrim(str_replace('\\','/',$root),'/');if(PHP_OS_FAMILY==='Windows'){$path=strtolower($path);$root=strtolower($root);}return $path===$root||str_starts_with($path,$root.'/');
    }
    public static function ensure(string $path,bool $create=true):string
    {
        if(!preg_match('~^(?:/|[A-Za-z]:[\\\\/])~',$path)||str_contains($path,"\0")||preg_match('~(?:^|[\\\\/])\.{1,2}(?:[\\\\/]|$)~',$path))throw new \RuntimeException('Configure an absolute private storage path outside the public site root.');
        for($walk=$path;;$walk=dirname($walk)){if(is_link($walk))throw new \RuntimeException('Private storage cannot use symbolic links.');if(dirname($walk)===$walk)break;}
        $root=realpath(JPATH_ROOT);$public=isset($_SERVER['DOCUMENT_ROOT'])&&$_SERVER['DOCUMENT_ROOT']!==''?realpath($_SERVER['DOCUMENT_ROOT']):false;
        if(($root&&self::within($path,$root))||($public&&self::within($path,$public)))throw new \RuntimeException('Private storage must be outside the public site root.');
        if($create&&!is_dir($path)&&!mkdir($path,0700,true)&&!is_dir($path))throw new \RuntimeException('Private storage is not writable. Configure LISTINGBRIDGE_STORAGE_PATH outside the public root.');
        if($create&&!is_writable($path))throw new \RuntimeException('Private storage is not writable.');
        return realpath($path)?:$path;
    }
    public static function directory(bool $create=true):string
    {
        $path=defined('LISTINGBRIDGE_STORAGE_PATH')?(string)LISTINGBRIDGE_STORAGE_PATH:'';
        if($path===''&&class_exists(ComponentHelper::class)&&method_exists(ComponentHelper::class,'getParams'))$path=(string)ComponentHelper::getParams('com_rateworkimport')->get('storage_path','');
        if($path==='')$path=self::preferred(JPATH_ROOT,$_SERVER['DOCUMENT_ROOT']??null);
        $path=self::ensure($path,$create);
        if($create&&!self::$migrationChecked){self::$migrationChecked=true;try{self::migrate($path,self::legacy());}catch(\Throwable $error){self::$migrationChecked=false;throw $error;}}return $path;
    }
    public static function legacy():string
    {
        $secret=(string)Factory::getApplication()->get('secret');return rtrim(sys_get_temp_dir(),'/\\').'/ratework-import-'.substr(hash('sha256',JPATH_ROOT.$secret),0,24);
    }
    public static function migrate(string $destination,string $legacy):void
    {
        if(!is_dir($legacy)||is_link($legacy)||realpath($legacy)===realpath($destination))return;
        $driver=null;$dbLocked=false;$name='';
        if(method_exists(Factory::class,'getContainer')){$driver=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$name='rateworkimport:'.substr(hash('sha256',JPATH_ROOT.'|'.$driver->getPrefix()),0,45);if((int)$driver->setQuery('SELECT GET_LOCK('.$driver->quote($name).',5)')->loadResult()!==1)throw new \RuntimeException('Storage migration is waiting for another import. Try again shortly.',409);$dbLocked=true;}
        $lock=fopen($legacy.'-migration.lock','c+b');if(!$lock||!flock($lock,LOCK_EX)){if($dbLocked)$driver->setQuery('SELECT RELEASE_LOCK('.$driver->quote($name).')')->loadResult();throw new \RuntimeException('Private storage migration is busy.');}
        try{
            foreach(new \FilesystemIterator($legacy,\FilesystemIterator::SKIP_DOTS) as $entry){$name=$entry->getFilename();
                $atomic=(bool)preg_match('/^(?:[a-f0-9]{32}\.purge\.json|listingbridge-purge-active\.json)(?:\.bak)?\.[a-f0-9]{16}\.tmp$/D',$name);
                if(!$atomic&&!preg_match('/^(?:[a-f0-9]{32}\.(?:csv|xlsx|sheet\.xml|strings\.(?:xml|bin|idx)|zip|debug\.jsonl|media|bundle|purge\.json(?:\.bak)?)|listingbridge-(?:debug\.jsonl|purge-active\.json(?:\.bak)?))$/D',$name))continue;
                if($entry->isLink())throw new \RuntimeException('Legacy storage contains an unsafe symbolic link.');
                $target=$destination.'/'.$name;
                if($entry->isDir()){
                    if(!(str_ends_with($name,'.media')||str_ends_with($name,'.bundle')))throw new \RuntimeException('Unexpected legacy storage directory.');if(is_link($target))throw new \RuntimeException('Invalid migration destination.');if(!is_dir($target)&&!mkdir($target,0700))throw new \RuntimeException('Could not migrate image folder.');
                    foreach(new \FilesystemIterator($entry->getPathname(),\FilesystemIterator::SKIP_DOTS) as $file){if(!$file->isFile()||$file->isLink())throw new \RuntimeException('Unsafe legacy image entry.');self::moveVerified($file->getPathname(),$target.'/'.$file->getFilename());}rmdir($entry->getPathname());
                }else self::moveVerified($entry->getPathname(),$target);
            }
            @rmdir($legacy);
        }finally{flock($lock,LOCK_UN);fclose($lock);if($dbLocked)$driver->setQuery('SELECT RELEASE_LOCK('.$driver->quote($name).')')->loadResult();}
    }
    private static function moveVerified(string $source,string $target):void
    {
        if(is_link($target))throw new \RuntimeException('Invalid migration destination.');
        $hash=hash_file('sha256',$source);
        if(is_file($target)){if(!hash_equals($hash,hash_file('sha256',$target)))throw new \RuntimeException('Private storage migration conflict; both copies were preserved.');}
        else{$temp=$target.'.migrating';if(is_link($temp))throw new \RuntimeException('Invalid migration temporary file.');if(!copy($source,$temp)||!hash_equals($hash,hash_file('sha256',$temp)))throw new \RuntimeException('Private storage copy could not be verified.');@chmod($temp,0600);if(!rename($temp,$target))throw new \RuntimeException('Could not commit migrated file.');}
        if(!unlink($source))throw new \RuntimeException('Migrated file is verified but the old copy could not be removed.');
    }
}
