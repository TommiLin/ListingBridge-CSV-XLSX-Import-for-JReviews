<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

final class TransferPackage
{
    public const SOURCE_LIMIT=50*1024*1024;
    private const MANIFEST_LIMIT=16*1024*1024;
    private const MANIFEST='ratework-transfer.json';

    public static function write(string $destination,string $source,array $manifest): void
    {
        self::requireZip();
        $json=ImportService::json(['format_version'=>1]+$manifest);
        if(strlen($json)>self::MANIFEST_LIMIT)throw new \RuntimeException('Transfer settings exceed 16 MiB.');
        $zip=new \ZipArchive();
        if($zip->open($destination,\ZipArchive::CREATE|\ZipArchive::EXCL)!==true){
            throw new \RuntimeException('Could not create the transfer package.');
        }
        $entry='source.'.$manifest['format'];
        $added=$zip->addFromString(self::MANIFEST,$json)&&$zip->addFile($source,$entry);
        if(!$zip->close()||!$added)throw new \RuntimeException('Could not write the transfer package.');
    }

    public static function unpack(string $upload,string $jobId,callable $checkSettings): array
    {
        self::requireZip();
        $size=filesize($upload);
        if(!$size||$size>self::SOURCE_LIMIT+self::MANIFEST_LIMIT+65536){
            throw new \RuntimeException('Transfer package exceeds the supported size.');
        }
        $zip=new \ZipArchive();
        if($zip->open($upload,\ZipArchive::CHECKCONS)!==true)throw new \RuntimeException('Could not open the transfer ZIP.');
        try{
            $info=$zip->statName(self::MANIFEST);
            if($zip->numFiles!==2||!$info||$info['size']<1||$info['size']>self::MANIFEST_LIMIT){
                throw new \RuntimeException('Invalid ListingBridge transfer ZIP.');
            }
            $json=$zip->getFromName(self::MANIFEST,self::MANIFEST_LIMIT+1);
            if($json===false||strlen($json)!==(int)$info['size'])throw new \RuntimeException('Could not read transfer settings.');
            $manifest=json_decode($json,true,64,JSON_THROW_ON_ERROR);
            if(!is_array($manifest)||($manifest['format_version']??null)!==1
                ||!in_array($manifest['format']??null,['csv','xlsx'],true)
                ||!is_string($manifest['filename']??null)
                ||!is_int($manifest['sheet']??null)||$manifest['sheet']<0
                ||!is_array($manifest['settings']??null)||!is_array($manifest['categories']??null)
                ||!is_array($manifest['headers']??null)||!array_is_list($manifest['headers'])
                ||!count($manifest['headers'])||count($manifest['headers'])>250
                ||count(array_filter($manifest['headers'],'is_string'))!==count($manifest['headers'])
                ||!is_string($manifest['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$manifest['sha256'])){
                throw new \RuntimeException('Unsupported ListingBridge transfer settings.');
            }
            $entry='source.'.$manifest['format'];
            $info=$zip->statName($entry);
            if(!$info||$info['size']<1||$info['size']>self::SOURCE_LIMIT){
                throw new \RuntimeException('Transfer source must be a non-empty CSV or XLSX up to 50 MiB.');
            }
            $settings=$checkSettings($manifest);
            $path=PrivateFiles::path($jobId,$manifest['format']);
            $in=$zip->getStream($entry);
            if(!$in)throw new \RuntimeException('Could not read the transfer source.');
            try{
                $out=fopen($path,'xb');
                if(!$out)throw new \RuntimeException('Could not store the transfer source.');
                try{ $copied=stream_copy_to_stream($in,$out,self::SOURCE_LIMIT+1); }
                finally{ fclose($out); }
                if($copied!==(int)$info['size']||!hash_equals($manifest['sha256'],(string)hash_file('sha256',$path))){
                    throw new \RuntimeException('Transfer source is incomplete or does not match its checksum.');
                }
            }catch(\Throwable $e){ if(isset($out)&&$out)@unlink($path);throw $e; }
            finally{ fclose($in); }
            $manifest['settings']=$settings;
            return $manifest;
        }finally{ $zip->close(); }
    }

    private static function requireZip(): void
    {
        if(!class_exists(\ZipArchive::class))throw new \RuntimeException('PHP zip is required for ListingBridge transfer packages.');
    }
}
