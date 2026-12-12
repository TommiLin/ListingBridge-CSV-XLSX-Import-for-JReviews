<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Constrained local image sources; source files are copied, never moved or linked. */
final class LocalImages
{
    public const MAX_FILES=5000;
    public const MAX_TOTAL=524288000;
    public static function filename(string $name):string
    {
        if($name===''||strlen($name)>240||preg_match('/[\x00-\x1f\x7f\\\\\/:]/',$name)||basename($name)!==$name||!preg_match('/\.(jpe?g|png|webp)$/iD',$name)||preg_match('//u',$name)!==1)throw new \RuntimeException('Image names must be plain JPEG, PNG or WebP filenames without folders.');return $name;
    }
    public static function folder(string $source,string $folder,bool $create=false):string
    {
        if(in_array($source,['upload','bundle'],true)){$base=PrivateFiles::directory();if(!preg_match('/^[a-f0-9]{32}$/D',$folder))throw new \RuntimeException('Invalid uploaded image collection.');$path=$base.'/'.$folder.($source==='bundle'?'.bundle':'.media');if($create&&!is_dir($path)&&!is_link($path)&&!mkdir($path,0700))throw new \RuntimeException('Could not create image upload folder.');}
        elseif($source==='server'){
            if(!defined('JPATH_SITE')||$folder===''||preg_match('~[\\\\:\x00-\x1f\x7f]|^/|(?:^|/)\.{1,2}(?:/|$)~',$folder))throw new \RuntimeException('Use a folder path relative to the site root, for example images/import-source.');$base=realpath(JPATH_SITE);$path=JPATH_SITE.'/'.trim($folder,'/');
        }else throw new \RuntimeException('Unknown local image source.');
        if(!$base||is_link($path)||!is_dir($path))throw new \RuntimeException('Image source folder does not exist or is a symbolic link.');
        $real=realpath($path);$root=rtrim(str_replace('\\','/',realpath($base)),'/');if(!$real||!str_starts_with(str_replace('\\','/',$real),$root.'/'))throw new \RuntimeException('Image source folder must stay inside its allowed root.');
        for($walk=$path;str_replace('\\','/',$walk)!==$root;$walk=dirname($walk)){if(is_link($walk))throw new \RuntimeException('Symbolic links are not allowed in the image source path.');if(dirname($walk)===$walk)throw new \RuntimeException('Invalid image source path.');}
        return $real;
    }
    public static function path(array $item):string
    {
        $name=self::filename($item['filename']??'');$folder=self::folder($item['source']??'',$item['folder']??'');$path=$folder.'/'.$name;if(($item['source']??'')!=='server')$path=EncryptedFiles::file($path);
        if(is_link($path)||!is_file($path)||!is_readable($path))throw new \RuntimeException('Local image not found or unreadable: '.$name);
        $size=filesize($path);if(!$size||$size>ImageDownloader::MAX_BYTES)throw new \RuntimeException('Local image must be non-empty and at most 20 MiB: '.$name);return $path;
    }
    public static function describe(string $source,string $folder,string $name):array
    {
        $item=['source'=>$source,'folder'=>$folder,'filename'=>self::filename($name)];$path=self::path($item);$item['sha256']=hash_file('sha256',$path);return $item;
    }
}
