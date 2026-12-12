<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Read-only parent existence check matching Joomla's native article asset contract. */
class CategoryAssets
{
    public static function inspect(Database $db,int $categoryId):array
    {
        $category=$db->row('SELECT id,asset_id FROM '.$db->table('categories').' WHERE id='.$categoryId." AND extension='com_content'");
        if(!$category)throw new \RuntimeException('Joomla category not found: #'.$categoryId,409);
        $assetId=(int)$category['asset_id'];
        if($assetId>0)$asset=$db->row('SELECT id,name,parent_id,lft,rgt FROM '.$db->table('assets').' WHERE id='.$assetId);
        else{
            $roots=$db->rows('SELECT id,name,parent_id,lft,rgt FROM '.$db->table('assets').' WHERE parent_id=0 ORDER BY id LIMIT 2');
            $asset=count($roots)===1?$roots[0]:$db->row('SELECT id,name,parent_id,lft,rgt FROM '.$db->table('assets').' WHERE id=1');
        }
        return ['category_id'=>$categoryId,'asset_id'=>$assetId,'effective_parent_id'=>$assetId>0?$assetId:(int)($asset['id']??1),'asset_found'=>(bool)$asset,'asset_name'=>$asset['name']??null,'parent_id'=>isset($asset['parent_id'])?(int)$asset['parent_id']:null,'lft'=>isset($asset['lft'])?(int)$asset['lft']:null,'rgt'=>isset($asset['rgt'])?(int)$asset['rgt']:null];
    }
    public static function assertValid(Database $db,int $categoryId):void
    {
        $details=self::inspect($db,$categoryId);
        DebugLog::write('category.parent',$details);
        // Joomla accepts an existing parent ID; shared asset names and tree bounds are not identity checks.
        if(!$details['asset_found'])throw new \RuntimeException('Joomla parent asset record not found: #'.$details['effective_parent_id'].' for category #'.$categoryId.' (asset_id='.$details['asset_id'].'). Check the category reference to the assets table.',409);
    }
    public static function parentError(string $message):bool
    {
        return stripos($message,'Invalid parent ID')!==false||str_contains($message,'JLIB_DATABASE_ERROR_INVALID_PARENT_ID');
    }
}
