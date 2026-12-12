<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Factory;
class PrivateFiles
{
    private static function validate(string $jobId,string $extension): void
    {
        if(!preg_match('/^[a-f0-9]{32}$/D',$jobId)||!preg_match('/^[a-z.]+$/D',$extension))throw new \RuntimeException('Invalid private file identifier.');
    }
    public static function directory(bool $create=true): string
    {
        return StorageLocation::directory($create);
    }
    public static function path(string $jobId,string $extension): string
    {
        return EncryptedFiles::file(self::rawPath($jobId,$extension));
    }
    public static function rawPath(string $jobId,string $extension):string{self::validate($jobId,$extension);return self::directory().'/'.$jobId.'.'.$extension;}
    /** Remove only known files for this exact job; never follow directory symlinks. */
    public static function purge(string $jobId,?string $keepSource=null): array
    {
        self::validate($jobId,'csv');$dir=self::directory(false);$report=['files'=>0,'bytes'=>0,'errors'=>[]];
        foreach(['csv','xlsx','sheet.xml','strings.xml','strings.bin','strings.idx','zip'] as $extension){
            if($extension===$keepSource)continue;$path=$dir.'/'.$jobId.'.'.$extension;
            if(!file_exists($path)&&!is_link($path))continue;
            if(!is_file($path)&&!is_link($path)){$report['errors'][]='Unexpected directory: '.basename($path);continue;}
            $size=is_link($path)?0:(int)filesize($path);
            if(EncryptedFiles::remove($path)){$report['files']++;$report['bytes']+=$size;}else $report['errors'][]='Could not remove '.basename($path);
        }
        if($keepSource===null)foreach(['media','bundle'] as $kind){$part=self::purgeCollection($jobId,$kind);$report['files']+=$part['files'];$report['bytes']+=$part['bytes'];$report['errors']=array_merge($report['errors'],$part['errors']);if(!empty($part['pending']))$report['pending']=true;}
        // Keep the site directory itself: another request may already be using it.
        return $report;
    }    public static function purgeCollection(string $jobId,string $kind):array
    {
        self::validate($jobId,'csv');if(!in_array($kind,['media','bundle'],true))throw new \RuntimeException('Unknown private collection.');$collection=self::directory(false).'/'.$jobId.'.'.$kind;$report=['files'=>0,'bytes'=>0,'errors'=>[]];
        if(is_link($collection)){if(!unlink($collection))$report['errors'][]='Could not remove upload collection link.';return $report;}if(!is_dir($collection))return $report;
        $processed=0;$started=microtime(true);foreach(new \FilesystemIterator($collection,\FilesystemIterator::SKIP_DOTS) as $entry){if($processed>=200||microtime(true)-$started>2){$report['pending']=true;break;}if($entry->isDir()&&!$entry->isLink()){$report['errors'][]='Unexpected upload subdirectory.';continue;}$size=$entry->isLink()?0:$entry->getSize();if(EncryptedFiles::remove($entry->getPathname())){$report['files']++;$report['bytes']+=$size;}else $report['errors'][]='Could not remove private image.';$processed++;}if(empty($report['pending'])&&!$report['errors']&&!@rmdir($collection))$report['errors'][]='Could not remove private collection.';return $report;
    }

}
