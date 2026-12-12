<?php
namespace Joomla\CMS\Extension {
class ExtensionHelper {
 public static int $id=10421;public static array $calls=[];
 public static function getExtensionRecord($element,$type,$client){self::$calls[]=[$element,$type,$client];return self::$id>0?(object)['extension_id'=>self::$id]:null;}
}
}
namespace {
require __DIR__.'/../component/admin/src/Service/JoomlaUpdateLink.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\JoomlaUpdateLink;
function query($url){if(parse_url($url,PHP_URL_HOST)!==null)throw new \RuntimeException('External updater link');parse_str(parse_url($url,PHP_URL_QUERY),$params);return $params;}
$params=query(JoomlaUpdateLink::url());
if($params['option']!=='com_installer'||$params['view']!=='update'||$params['filter']['search']!=='eid:10421'||$params['filter']['extension_id']!=='10421')throw new \RuntimeException('Updater is not scoped to the importer');
if($params['filter']['type']!=='component'||$params['filter']['client_id']!=='1'||$params['filter']['folder']!=='*'||$params['limitstart']!=='0')throw new \RuntimeException('Stale filters or pagination not reset');
if(\Joomla\CMS\Extension\ExtensionHelper::$calls!==[['com_listingbridge','component',1]])throw new \RuntimeException('Wrong extension record');
foreach([20421,0,-42] as $id){$p=query(JoomlaUpdateLink::url($id));if($p['filter']['search']!=='eid:'.max(0,$id))throw new \RuntimeException('Wrong exact filter');}
\Joomla\CMS\Extension\ExtensionHelper::$id=0;$p=query(JoomlaUpdateLink::url());if($p['filter']['search']!=='eid:0')throw new \RuntimeException('Missing record broadened the list');
echo 'PASS: native Joomla route, exact importer ID, separate test component, filter/pagination reset and fail-closed missing record'.PHP_EOL;
}
