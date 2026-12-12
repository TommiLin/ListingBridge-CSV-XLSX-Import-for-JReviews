<?php
require __DIR__.'/cleanup.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{Catalog,ImportService,CategoryAssets};
class MetadataCatalog extends Catalog {
    public function check():void{}
    public function allFields():array{return [];}
    public function publicFields(int $id):array{$this->category($id);return [['name'=>'jr_name','title'=>'Name','type'=>'text','required'=>false,'conditional'=>false]];}
}
$db=new FixtureDatabase;
$db->exec('CREATE TABLE categories(id INTEGER PRIMARY KEY,title TEXT,asset_id INTEGER,extension TEXT,published INTEGER,lft INTEGER)');
$db->exec('CREATE TABLE jreviews_categories(id INTEGER,criteriaid INTEGER,`option` TEXT)');
$db->exec('CREATE TABLE assets(id INTEGER PRIMARY KEY,name TEXT,parent_id INTEGER,lft INTEGER,rgt INTEGER)');
$db->exec('CREATE TABLE listingbridge_profiles(id INTEGER,user_id INTEGER,title TEXT,settings TEXT,headers TEXT)');
foreach([9,10] as $id){$db->insert('categories',['id'=>$id,'title'=>'Category '.$id,'asset_id'=>999,'extension'=>'com_content','published'=>1,'lft'=>$id]);$db->insert('jreviews_categories',['id'=>$id,'criteriaid'=>1,'option'=>'com_content']);}
$catalog=new MetadataCatalog($db);check($catalog->category(9)['id']==9,'Category metadata remains readable despite an invalid asset');
$service=service($db);(new ReflectionClass(ImportService::class))->getProperty('catalog')->setValue($service,$catalog);$data=$service->catalog();
check(count($data['categories'])===2,'Both categories remain in the catalog');check(!(array)$data['category_errors'],'ACL warnings are not schema errors');check(count((array)$data['category_warnings'])===2,'ACL diagnostics exposed separately');check(count($data['fields'][9])===1&&count($data['fields'][10])===1,'Field metadata remains available for both categories');
rejects(fn()=>CategoryAssets::assertValid($db,9),409);
echo "PASS: invalid ACL parents warn without disabling category metadata or field selection; native-write preflight remains enforced\n";
