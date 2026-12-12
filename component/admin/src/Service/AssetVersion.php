<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Refresh browser assets when their contents change within the same release. */
class AssetVersion
{
    public static function forFile(string $path): string
    {
        $hash=is_file($path)?hash_file('sha256',$path):false;
        return $hash===false?UpdateStatus::VERSION:substr($hash,0,20);
    }
}
