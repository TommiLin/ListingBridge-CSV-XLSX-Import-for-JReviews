<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;

/** Durable protected storage inside the site, with lossless migration of legacy job files. */
final class StorageLocation
{
    private static bool $migrationChecked=false;
    public static function preferred(string $root,?string $documentRoot=null):string
    {
        $root=str_replace('\\','/',@realpath($root)?:$root);
        return rtrim($root,'/').'/administrator/components/com_listingbridge/_storage/vault-'.bin2hex(random_bytes(16));
    }
    public static function external(string $root):string{$secret=(string)Factory::getApplication()->get('secret');return str_replace('\\','/',dirname(@realpath($root)?:$root)).'/listingbridge-private-'.substr(hash('sha256',JPATH_ROOT.$secret),0,24);}
    private static function within(string $path,string $root):bool
    {
        $path=rtrim(str_replace('\\','/',$path),'/');$root=rtrim(str_replace('\\','/',$root),'/');if(PHP_OS_FAMILY==='Windows'){$path=strtolower($path);$root=strtolower($root);}return $path===$root||str_starts_with($path,$root.'/');
    }
    public static function ensure(string $path,bool $create=true):string
    {
        if(!preg_match('~^(?:/|[A-Za-z]:[\\\\/])~',$path)||str_contains($path,"\0")||preg_match('~(?:^|[\\\\/])\.{1,2}(?:[\\\\/]|$)~',$path))throw new \RuntimeException('Configure an absolute private storage path.');
        for($walk=$path;;$walk=dirname($walk)){if(@is_link($walk))throw new \RuntimeException('Private storage cannot use symbolic links.');if(dirname($walk)===$walk)break;}
        $root=@realpath(JPATH_ROOT);$public=isset($_SERVER['DOCUMENT_ROOT'])&&$_SERVER['DOCUMENT_ROOT']!==''?@realpath($_SERVER['DOCUMENT_ROOT']):false;
        $internal=$root&&self::within($path,$root);
        $inside=str_replace('\\','/',$path);$site=str_replace('\\','/',$root?:JPATH_ROOT);
        $vault=(bool)preg_match('~^'.preg_quote($site,'~').'/administrator/components/com_listingbridge/_storage/vault-[a-f0-9]{32}$~D',$inside);
        $legacy=(bool)preg_match('~^'.preg_quote($site,'~').'/tmp/listingbridge-private-[a-f0-9]{24}$~D',$inside);
        if($internal&&!$vault&&!$legacy)throw new \RuntimeException('Internal storage must use the dedicated ListingBridge vault directory.');
        if(!$internal&&$public&&self::within($path,$public))throw new \RuntimeException('Custom public storage paths are not supported.');
        if($create&&!@is_dir($path)&&!@mkdir($path,0700,true)&&!@is_dir($path))throw new \RuntimeException('Private storage is not writable. Check permissions for the ListingBridge storage directory.');
        if($create&&!@is_writable($path))throw new \RuntimeException('Private storage is not writable.');
        if($create&&$internal){if($vault)self::protect(dirname($path));self::protect($path);}
        return @realpath($path)?:$path;
    }
    private static function protect(string $path):void
    {
        $files=[
            '.htaccess'=>"<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\nOptions -Indexes -ExecCGI\n<IfModule mod_php.c>\nphp_flag engine off\n</IfModule>\n",
            'web.config'=>'<?xml version="1.0" encoding="utf-8"?><configuration><system.webServer><security><authorization><clear/><add accessType="Deny" users="*"/></authorization></security></system.webServer></configuration>',
            'index.html'=>'',
            'index.php'=>"<?php http_response_code(404); exit;\n",
        ];
        foreach($files as $name=>$content){$file=$path.'/'.$name;if(@is_link($file))throw new \RuntimeException('Invalid storage protection file.');if(!is_file($file)||file_get_contents($file)!==$content){if(file_put_contents($file,$content,LOCK_EX)===false)throw new \RuntimeException('Could not protect private storage.');@chmod($file,0600);}}
    }
    /** Refuse migration into a web-readable directory, including Nginx without a deny rule. */
    public static function verifyWebAccess(string $path,?callable $request=null):void
    {
        $root=@realpath(JPATH_ROOT);if(!$root||!self::within($path,$root))return;
        $name='access-check-'.bin2hex(random_bytes(12)).'.csv';$probe=$path.'/'.$name;
        if(file_put_contents($probe,bin2hex(random_bytes(16)),LOCK_EX)===false)throw new \RuntimeException('Could not check private storage protection.');
        try{
            $relative=ltrim(substr(str_replace('\\','/',$path),strlen(str_replace('\\','/',$root))),'/');
            $request??=static function($relative){$url=rtrim(\Joomla\CMS\Uri\Uri::root(),'/').'/'.$relative;return \Joomla\CMS\Http\HttpFactory::getHttp()->get($url,['Cache-Control'=>'no-cache','User-Agent'=>'ListingBridge storage access check'],8)->getStatusCode();};
            $status=(int)$request($relative.'/'.$name);
            if(!in_array($status,[403,404],true))throw new \RuntimeException('Private storage is not protected from web access. Deny HTTP access to /tmp/listingbridge-private-* in the web server configuration, then retry installation.');
        }catch(\Throwable $error){throw new \RuntimeException('Cannot verify private storage web protection. For Nginx, configure a deny rule for /tmp/listingbridge-private-*. Existing storage has not been switched. '.$error->getMessage(),0,$error);}
        finally{if(is_file($probe))unlink($probe);}
    }
    public static function directory(bool $create=true):string
    {
        $path=defined('LISTINGBRIDGE_STORAGE_PATH')?(string)LISTINGBRIDGE_STORAGE_PATH:'';
        if($path===''&&class_exists(ComponentHelper::class)&&method_exists(ComponentHelper::class,'getParams'))$path=(string)ComponentHelper::getParams('com_listingbridge')->get('storage_path','');
        if($path==='')$path=self::preferred(JPATH_ROOT,$_SERVER['DOCUMENT_ROOT']??null);
        if($create&&class_exists(ComponentHelper::class)&&method_exists(ComponentHelper::class,'getParams')&&!ComponentHelper::getParams('com_listingbridge')->get('setup_completed',true))throw new \RuntimeException('Complete ListingBridge storage setup before uploading or processing files.',409);
        $path=self::ensure($path,$create);
        if($create&&!self::$migrationChecked){self::$migrationChecked=true;try{self::migrate($path,self::legacy());}catch(\Throwable $error){self::$migrationChecked=false;throw $error;}}return $path;
    }
    public static function legacy():string
    {
        $secret=(string)Factory::getApplication()->get('secret');return LegacyMigration::temporaryDirectory($secret);
    }
    public static function migrate(string $destination,string $legacy):void
    {
        if(!@is_dir($legacy)||@is_link($legacy)||@realpath($legacy)===@realpath($destination))return;
        $driver=null;$dbLocked=false;$lockName='';
        if(method_exists(Factory::class,'getContainer')){$driver=Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);$lockName=LegacyMigration::lockName($driver);if((int)$driver->setQuery('SELECT GET_LOCK('.$driver->quote($lockName).',5)')->loadResult()!==1)throw new \RuntimeException('Storage migration is waiting for another import. Try again shortly.',409);$dbLocked=true;}
        $lock=fopen($legacy.'-migration.lock','c+b');if(!$lock||!flock($lock,LOCK_EX)){if($dbLocked)$driver->setQuery('SELECT RELEASE_LOCK('.$driver->quote($lockName).')')->loadResult();throw new \RuntimeException('Private storage migration is busy.');}
        try{
            foreach(new \FilesystemIterator($legacy,\FilesystemIterator::SKIP_DOTS) as $entry){$name=$entry->getFilename();
                $atomic=(bool)preg_match('/^(?:[a-f0-9]{32}\.purge\.json|listingbridge-purge-active\.json)(?:\.bak)?\.[a-f0-9]{16}\.tmp$/D',$name);
                if(!$atomic&&!preg_match('/^(?:[a-f0-9]{32}\.(?:csv|xlsx|sheet\.xml|strings\.(?:xml|bin|idx)|zip|debug\.jsonl|media|bundle|purge\.json(?:\.bak)?)|listingbridge-(?:(?:[a-f0-9]{16}-)?debug\.jsonl|purge-active\.json(?:\.bak)?))$/D',$name))continue;
                if($entry->isLink())throw new \RuntimeException('Legacy storage contains an unsafe symbolic link.');
                $target=$destination.'/'.$name;
                if($entry->isDir()){
                    if(!(str_ends_with($name,'.media')||str_ends_with($name,'.bundle')))throw new \RuntimeException('Unexpected legacy storage directory.');if(@is_link($target))throw new \RuntimeException('Invalid migration destination.');if(!@is_dir($target)&&!@mkdir($target,0700))throw new \RuntimeException('Could not migrate image folder.');
                    foreach(new \FilesystemIterator($entry->getPathname(),\FilesystemIterator::SKIP_DOTS) as $file){if(!$file->isFile()||$file->isLink())throw new \RuntimeException('Unsafe legacy image entry.');self::moveVerified($file->getPathname(),$target.'/'.$file->getFilename());}rmdir($entry->getPathname());
                }else self::moveVerified($entry->getPathname(),$target);
            }
            @rmdir($legacy);
        }finally{flock($lock,LOCK_UN);fclose($lock);if($dbLocked)$driver->setQuery('SELECT RELEASE_LOCK('.$driver->quote($lockName).')')->loadResult();}
    }
    private static function moveVerified(string $source,string $target):void
    {
        if(@is_link($target))throw new \RuntimeException('Invalid migration destination.');
        $hash=hash_file('sha256',$source);
        if(is_file($target)){if(!hash_equals($hash,hash_file('sha256',$target)))throw new \RuntimeException('Private storage migration conflict; both copies were preserved.');}
        else{$temp=$target.'.migrating';if(@is_link($temp))throw new \RuntimeException('Invalid migration temporary file.');if(!copy($source,$temp)||!hash_equals($hash,hash_file('sha256',$temp)))throw new \RuntimeException('Private storage copy could not be verified.');@chmod($temp,0600);if(!rename($temp,$target))throw new \RuntimeException('Could not commit migrated file.');}
        if(!unlink($source))throw new \RuntimeException('Migrated file is verified but the old copy could not be removed.');
    }
}
