<?php
require __DIR__.'/staging.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\CategoryAssets;
$db=new StagingDatabase;$db->insert('categories',['id'=>10,'extension'=>'com_content','asset_id'=>449]);
$db->insert('assets',['id'=>1,'name'=>'site.root','parent_id'=>0,'lft'=>0,'rgt'=>100]);
$db->insert('assets',['id'=>449,'name'=>'com_content','parent_id'=>1,'lft'=>1,'rgt'=>90]);
$before=$db->row('SELECT * FROM categories WHERE id=10');CategoryAssets::assertValid($db,10);verify(true,'Existing shared/inherited asset is accepted regardless of its name');
$details=CategoryAssets::inspect($db,10);verify($details['asset_found']&&$details['asset_name']==='com_content'&&$details['effective_parent_id']===449,'Actual parent details are available for the debug log');
$db->update('assets',['lft'=>0,'rgt'=>0,'parent_id'=>999],'id=449');CategoryAssets::assertValid($db,10);verify(true,'Preflight does not replace native tree validation with extra name/bounds restrictions');
verify($db->row('SELECT * FROM categories WHERE id=10')===$before,'Parent validation never changes category permissions or references');
$db->exec('DELETE FROM assets WHERE id=449');$details=CategoryAssets::inspect($db,10);verify(!$details['asset_found']&&$details['effective_parent_id']===449,'Missing parent is distinguished from a different asset name');
try{CategoryAssets::assertValid($db,10);throw new LogicException('Expected missing parent error');}catch(RuntimeException $error){verify($error->getCode()===409&&str_contains($error->getMessage(),'#449'),'Genuinely absent native parent remains blocked precisely');}
$db->update('categories',['asset_id'=>0],'id=10');CategoryAssets::assertValid($db,10);verify(CategoryAssets::inspect($db,10)['effective_parent_id']===1,'Zero category asset uses the available root without a name restriction');
echo "PASS: shared parent 449, native-compatible existence checks, diagnostic detail, no ACL mutation and genuine missing-parent protection\n";
