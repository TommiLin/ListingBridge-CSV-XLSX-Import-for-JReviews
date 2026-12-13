<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

final class TransferPackage
{
    public const SOURCE_LIMIT=50*1024*1024;
    private const MANIFEST_LIMIT=16*1024*1024;
    private const MANIFEST='listingbridge-transfer.json';

    public static function write(string $destination,string $source,array $manifest,array $media=[]): void
    {
        self::requireZip();
        $index=[];$total=0;foreach($media as $file){LocalImages::filename($file['filename']);$total+=(int)$file['bytes'];$index[]=array_intersect_key($file,array_flip(['reference','filename','sha256','bytes']));}if(count($media)>LocalImages::MAX_FILES||$total>LocalImages::MAX_TOTAL)throw new \RuntimeException('Transfer image limits exceeded.');
        $json=ImportService::json(['format_version'=>$media?2:1]+$manifest+($media?['media'=>$index]:[]));
        if(strlen($json)>self::MANIFEST_LIMIT)throw new \RuntimeException('Transfer settings exceed 16 MiB.');
        $free=@disk_free_space(dirname($destination));if($free!==false&&$free<filesize($source)+$total+strlen($json)+1048576)throw new \RuntimeException('Not enough free disk space to build the transfer ZIP.');
        $zip=new \ZipArchive();
        if($zip->open($destination,\ZipArchive::CREATE|\ZipArchive::EXCL)!==true){
            throw new \RuntimeException('Could not create the transfer package.');
        }
        $entry='source.'.$manifest['format'];
        $added=$zip->addFromString(self::MANIFEST,$json)&&$zip->addFile($source,$entry);
        foreach($media as $file)$added=$zip->addFile($file['path'],'media/'.$file['filename'])&&$added;
        if(!$zip->close()||!$added)throw new \RuntimeException('Could not write the transfer package.');
    }

    public static function unpack(string $upload,string $jobId,callable $checkSettings): array
    {
        self::requireZip();
        $size=filesize($upload);
        if(!$size||$size>self::SOURCE_LIMIT+self::MANIFEST_LIMIT+LocalImages::MAX_TOTAL+1048576){
            throw new \RuntimeException('Transfer package exceeds the supported size.');
        }
        $zip=new \ZipArchive();
        if($zip->open($upload,\ZipArchive::CHECKCONS)!==true)throw new \RuntimeException('Could not open the transfer ZIP.');
        try{
            $manifestEntry=$zip->locateName(self::MANIFEST)!==false?self::MANIFEST:LegacyMigration::transferManifest();
            $info=$zip->statName($manifestEntry);
            if($zip->numFiles>LocalImages::MAX_FILES+2||!$info||$info['size']<1||$info['size']>self::MANIFEST_LIMIT){
                throw new \RuntimeException('Invalid ListingBridge transfer ZIP.');
            }
            $json=$zip->getFromName($manifestEntry,self::MANIFEST_LIMIT+1);
            if($json===false||strlen($json)!==(int)$info['size'])throw new \RuntimeException('Could not read transfer settings.');
            $manifest=json_decode($json,true,64,JSON_THROW_ON_ERROR);
            if(!is_array($manifest)||!in_array($manifest['format_version']??null,[1,2],true)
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
            $media=($manifest['format_version']??1)===2?($manifest['media']??null):[];
            if(!is_array($media)||!array_is_list($media)||count($media)>LocalImages::MAX_FILES||$zip->numFiles!==count($media)+2)throw new \RuntimeException('Invalid transfer media index.');
            $expected=[$manifestEntry,'source.'.$manifest['format']];$map=[];$total=0;
            foreach($media as $image){if(!is_array($image)||!is_string($image['reference']??null)||$image['reference']===''||!is_string($image['filename']??null)||!is_int($image['bytes']??null)||$image['bytes']<1||$image['bytes']>ImageDownloader::MAX_BYTES||!is_string($image['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$image['sha256']))throw new \RuntimeException('Invalid transfer image metadata.');LocalImages::filename($image['filename']);if(isset($map[$image['reference']]))throw new \RuntimeException('Duplicate transfer image reference.');$map[$image['reference']]=$image['filename'];$expected[]='media/'.$image['filename'];$total+=$image['bytes'];}
            if($total>LocalImages::MAX_TOTAL||count(array_unique($expected))!==count($expected))throw new \RuntimeException('Transfer image limits or names are invalid.');
            $actual=[];for($i=0;$i<$zip->numFiles;$i++)$actual[]=$zip->getNameIndex($i);sort($actual);sort($expected);if($actual!==$expected)throw new \RuntimeException('Unexpected or duplicate transfer archive entries.');
            if($media){$manifest['settings']['media_source']='upload';$manifest['settings']['media_upload_id']=$jobId;$manifest['settings']['media_folder']='';$manifest['settings']['media_bundle_map']=$map;}
            $manifest['settings']['transfer_missing_media']=[];
            foreach($manifest['media_warnings']??[] as $warning){
                $reference=$warning['reference']??null;
                if(is_string($reference)&&$reference!==''&&!isset($map[$reference]))$manifest['settings']['transfer_missing_media'][$reference]=true;
            }
            if($manifest['settings']['transfer_missing_media']&&!$map){
                $manifest['settings']['media_source']='url';
                unset($manifest['settings']['media_upload_id'],$manifest['settings']['media_folder'],$manifest['settings']['media_bundle_map']);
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
            $created=[];
            try{foreach($media as $image){$entry='media/'.$image['filename'];$stat=$zip->statName($entry);if(!$stat||(int)$stat['size']!==$image['bytes'])throw new \RuntimeException('Transfer image size mismatch.');$folder=LocalImages::folder('upload',$jobId,true);$destination=EncryptedFiles::file($folder.'/'.$image['filename']);$stream=$zip->getStream($entry);if(!$stream)throw new \RuntimeException('Could not read transfer image.');$output=fopen($destination,'xb');if(!$output){fclose($stream);throw new \RuntimeException('Could not store transfer image.');}$created[]=$destination;try{$copied=stream_copy_to_stream($stream,$output,ImageDownloader::MAX_BYTES+1);}finally{fclose($stream);fclose($output);}if($copied!==$image['bytes']||!hash_equals($image['sha256'],hash_file('sha256',$destination)))throw new \RuntimeException('Transfer image checksum mismatch.');@chmod($destination,0600);}}
            catch(\Throwable $error){foreach($created as $file)if(is_file($file)&&!is_link($file))unlink($file);if(is_file($path))unlink($path);throw $error;}
            $manifest['settings']=$settings;
            return $manifest;
        }finally{ $zip->close(); }
    }

    private static function requireZip(): void
    {
        if(!class_exists(\ZipArchive::class))throw new \RuntimeException('PHP zip is required for ListingBridge transfer packages.');
    }
}
