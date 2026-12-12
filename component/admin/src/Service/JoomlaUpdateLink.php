<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Extension\ExtensionHelper;
/** Open the native installer list scoped to the installed importer extension. */
final class JoomlaUpdateLink
{
    public static function url(?int $extensionId=null): string
    {
        if($extensionId===null){
            $extension=ExtensionHelper::getExtensionRecord('com_listingbridge','component',1);
            $extensionId=(int)($extension->extension_id??0);
        }
        // A missing extension record must produce an empty list, never all extensions.
        $extensionId=max(0,$extensionId);
        return 'index.php?'.http_build_query([
            'option'=>'com_installer','view'=>'update',
            'filter'=>['search'=>'eid:'.$extensionId,'extension_id'=>$extensionId,'type'=>'component','client_id'=>1,'folder'=>'*'],
            'limitstart'=>0,
        ],'', '&',PHP_QUERY_RFC3986);
    }
}
