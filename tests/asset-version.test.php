<?php
require __DIR__.'/../component/admin/src/Service/UpdateStatus.php';
require __DIR__.'/../component/admin/src/Service/AssetVersion.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\AssetVersion;
use ListingBridge\Component\Listingbridge\Administrator\Service\UpdateStatus;
$path=tempnam(sys_get_temp_dir(),'lb-asset-');
function verify($condition){if(!$condition)throw new RuntimeException('Asset cache regression');}
try{
    file_put_contents($path,'old-script');$stamp=filemtime($path);$old=AssetVersion::forFile($path);
    verify(AssetVersion::forFile($path)===$old);
    file_put_contents($path,'new-script');touch($path,$stamp);clearstatcache(true,$path);
    $new=AssetVersion::forFile($path);verify($new!==$old);verify($new===substr(hash_file('sha256',$path),0,20));
    verify(AssetVersion::forFile($path.'-missing')===UpdateStatus::VERSION);
    echo "PASS: unchanged assets stable; changed contents invalidate cache with same release, size and timestamp; safe missing-file fallback\n";
}finally{unlink($path);}
