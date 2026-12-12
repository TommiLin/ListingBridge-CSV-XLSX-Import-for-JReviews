<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Factory;
use Joomla\CMS\Component\ComponentHelper;

/** Authenticated streaming encryption at rest; readers use private temporary working files. */
final class EncryptedFiles
{
    private const MAGIC="LBCRYPT1";
    private const CHUNK=65536;
    private static ?array $configuration=null;
    private static array $files=[];
    private static $lock=null;
    private static bool $registered=false;
    public static function supported():bool{return function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push');}
    public static function configure(string $root,bool $enabled):void{self::release();if($enabled&&!self::supported())throw new \RuntimeException('File encryption requires the PHP sodium extension.');self::$configuration=['root'=>rtrim(str_replace('\\','/',$root),'/'),'enabled'=>$enabled];}
    private static function configuration():array
    {
        if(self::$configuration!==null)return self::$configuration;
        $params=class_exists(ComponentHelper::class)&&method_exists(ComponentHelper::class,'getParams')?ComponentHelper::getParams('com_listingbridge'):null;
        $enabled=$params?(bool)$params->get('encrypt_storage',false):false;
        return ['root'=>str_replace('\\','/',PrivateFiles::directory(false)),'enabled'=>$enabled];
    }
    private static function temporaryPrefix():string{return 'lb-plain-'.substr(hash('sha256',defined('JPATH_ROOT')?JPATH_ROOT:(self::$configuration['root']??'tests')),0,12).'-';}
    public static function sweepTemporary():array
    {
        $report=['files'=>0,'bytes'=>0];$files=glob(rtrim(sys_get_temp_dir(),'/\\').'/'.self::temporaryPrefix().'*.tmp')?:[];
        foreach(array_slice($files,0,100) as $file){if(is_link($file)||!is_file($file)||filemtime($file)>time()-86400)continue;if(function_exists('posix_geteuid')&&fileowner($file)!==posix_geteuid())continue;$size=filesize($file);if(@unlink($file)){$report['files']++;$report['bytes']+=$size;}}
        return $report;
    }
    public static function lockForRequest():void{$config=self::configuration();if($config['enabled']&&is_dir($config['root']))self::file($config['root'].'/crypto-request.sentinel');}
    public static function logical(string $path):string{foreach(self::$files as $raw=>$entry)if($entry['path']===$path)return $raw;return $path;}
    private static function encrypted(string $path):bool{$file=is_file($path)?fopen($path,'rb'):false;if(!$file)return false;try{return fread($file,8)===self::MAGIC;}finally{fclose($file);}}
    public static function file(string $path):string
    {
        if(self::logical($path)!==$path)return $path;
        $config=self::configuration();$raw=str_replace('\\','/',$path);
        if(!str_starts_with($raw,$config['root'].'/'))return $path;
        if(isset(self::$files[$raw]))return self::$files[$raw]['path'];
        if(!$config['enabled']&&!self::encrypted($raw))return $path;
        if(!self::supported())throw new \RuntimeException('The sodium extension is required to read encrypted storage.');
        if(is_link($raw))throw new \RuntimeException('Encrypted storage cannot use symbolic links.');
        if(!self::$lock){$lock=$config['root'].'/storage.crypto.lock';if(is_link($lock))throw new \RuntimeException('Invalid encryption lock.');self::$lock=fopen($lock,'c+b');$until=microtime(true)+8;while(!flock(self::$lock,LOCK_EX|LOCK_NB)){if(microtime(true)>$until){fclose(self::$lock);self::$lock=null;throw new \RuntimeException('Encrypted storage is busy. Retry shortly.',409);}usleep(20000);}@chmod($lock,0600);}
        $temporary=rtrim(sys_get_temp_dir(),'/\\').'/'.self::temporaryPrefix().bin2hex(random_bytes(16)).'.tmp';$temporaryHandle=fopen($temporary,'xb');if(!$temporaryHandle)throw new \RuntimeException('Could not create a private temporary working file.');fclose($temporaryHandle);@chmod($temporary,0600);
        $exists=is_file($raw);$free=@disk_free_space(sys_get_temp_dir());if($exists&&$free!==false&&$free<filesize($raw)+1048576){unlink($temporary);throw new \RuntimeException('Insufficient space for a private decryption working copy.');}
        try{if($exists){if(self::encrypted($raw)){$handle=fopen($temporary,'w+b');try{self::decode($raw,$handle);}finally{fclose($handle);}}elseif(!copy($raw,$temporary))throw new \RuntimeException('Could not prepare a storage working copy.');}else unlink($temporary);}
        catch(\Throwable $error){if(is_file($temporary))unlink($temporary);throw $error;}
        self::$files[$raw]=['path'=>$temporary,'hash'=>$exists?hash_file('sha256',$temporary):null,'encrypted'=>$exists&&self::encrypted($raw),'enabled'=>$config['enabled']];
        if(!self::$registered){self::$registered=true;register_shutdown_function(static function(){try{self::release();}catch(\Throwable $error){error_log('ListingBridge storage flush failed: '.get_class($error));}});}
        return $temporary;
    }
    private static function key(string $salt):string{$secret=(string)Factory::getApplication()->get('secret');if($secret==='')throw new \RuntimeException('A site secret is required for encrypted storage.');return hash_hkdf('sha256',$secret,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES,'ListingBridge private file v1',$salt);}
    private static function encode(string $source,string $destination):void
    {
        $input=fopen($source,'rb');$output=fopen($destination,'xb');if(!$input||!$output)throw new \RuntimeException('Could not open encrypted storage streams.');@chmod($destination,0600);
        try{$salt=random_bytes(16);[$state,$header]=sodium_crypto_secretstream_xchacha20poly1305_init_push(self::key($salt));self::write($output,self::MAGIC.$salt.$header);
            while(true){$data=fread($input,self::CHUNK);if($data===false)throw new \RuntimeException('Could not read storage data.');$final=feof($input);$cipher=sodium_crypto_secretstream_xchacha20poly1305_push($state,$data,'',$final?SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL:0);self::write($output,pack('N',strlen($cipher)).$cipher);if($final)break;}
            if(!fflush($output)||(function_exists('fsync')&&!fsync($output)))throw new \RuntimeException('Could not flush encrypted storage.');
        }finally{fclose($input);fclose($output);}
    }
    private static function decode(string $path,$output):void
    {
        $input=fopen($path,'rb');if(!$input)throw new \RuntimeException('Could not read encrypted storage.');
        try{if(self::read($input,8)!==self::MAGIC)throw new \RuntimeException('Invalid encrypted file header.');$salt=self::read($input,16);$header=self::read($input,SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);$state=sodium_crypto_secretstream_xchacha20poly1305_init_pull($header,self::key($salt));
            while(true){$size=unpack('N',self::read($input,4))[1];if($size<SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES||$size>self::CHUNK+SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)throw new \RuntimeException('Invalid encrypted chunk size.');$plain=sodium_crypto_secretstream_xchacha20poly1305_pull($state,self::read($input,$size));if($plain===false)throw new \RuntimeException('Storage authentication failed. Check the site secret and backup.');[$data,$tag]=$plain;self::write($output,$data);if($tag===SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL){if(fread($input,1)!=='')throw new \RuntimeException('Unexpected data after encrypted storage.');break;}}
            fflush($output);rewind($output);
        }finally{fclose($input);}
    }
    private static function read($handle,int $size):string{$value='';while(strlen($value)<$size){$part=fread($handle,$size-strlen($value));if($part===false||$part==='')throw new \RuntimeException('Encrypted storage is truncated.');$value.=$part;}return $value;}
    private static function write($handle,string $value):void{for($offset=0;$offset<strlen($value);){$n=fwrite($handle,substr($value,$offset));if(!$n)throw new \RuntimeException('Could not write private storage.');$offset+=$n;}}
    public static function flush():void
    {
        foreach(self::$files as $raw=>&$entry){$path=$entry['path'];clearstatcache(true,$path);if(!is_file($path)){if(is_file($raw)&&!unlink($raw))throw new \RuntimeException('Could not remove encrypted file.');continue;}
            $hash=hash_file('sha256',$path);if($hash===$entry['hash']&&$entry['enabled']===$entry['encrypted'])continue;
            $temp=$raw.'.'.bin2hex(random_bytes(8)).'.crypto';try{if($entry['enabled'])self::encode($path,$temp);elseif(!copy($path,$temp))throw new \RuntimeException('Could not restore plaintext storage.');@chmod($temp,0600);if(!rename($temp,$raw))throw new \RuntimeException('Could not commit encrypted storage.');$entry['hash']=$hash;$entry['encrypted']=$entry['enabled'];}finally{if(is_file($temp))unlink($temp);}
        }unset($entry);
    }
    public static function release():void
    {
        self::flush();foreach(self::$files as $entry){if(is_file($entry['path']))unlink($entry['path']);}self::$files=[];
        if(self::$lock){flock(self::$lock,LOCK_UN);fclose(self::$lock);self::$lock=null;}
    }
    public static function remove(string $path):bool
    {
        $raw=str_replace('\\','/',self::logical($path));if(isset(self::$files[$raw])){$entry=self::$files[$raw];if(is_file($entry['path']))unlink($entry['path']);unset(self::$files[$raw]);}return !is_file($raw)&&!is_link($raw)||unlink($raw);
    }
    public static function copyInto(string $source,string $target,bool $encrypted):void
    {
        if(is_link($target))throw new \RuntimeException('Invalid storage copy destination.');
        $temp=$target.'.'.bin2hex(random_bytes(8)).'.crypto';try{if($encrypted)self::encode($source,$temp);elseif(!copy($source,$temp))throw new \RuntimeException('Could not copy private storage.');@chmod($temp,0600);if(!rename($temp,$target))throw new \RuntimeException('Could not commit storage copy.');}finally{if(is_file($temp))unlink($temp);}
    }
    public static function put(string $path,string $data):void{$work=self::file($path);if(file_put_contents($work,$data,LOCK_EX)!==strlen($data))throw new \RuntimeException('Could not write private data.');self::flush();}
}
