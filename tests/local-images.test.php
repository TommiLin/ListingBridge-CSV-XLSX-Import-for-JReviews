<?php
require __DIR__.'/cleanup.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{LocalImages,ImageDownloader,MediaPlanner,MediaGateway,ArticleGateway,PrivateFiles};
$db=new FixtureDatabase;$directories=[];$files=[];$collection=bin2hex(random_bytes(16));$second=bin2hex(random_bytes(16));
try{
 foreach([JPATH_SITE,JPATH_SITE.'/images',JPATH_SITE.'/images/source'] as $dir){mkdir($dir);$directories[]=$dir;}
 $original=JPATH_SITE.'/images/source/Приклад 1.png';$image=imagecreatetruecolor(3,2);imagepng($image,$original);imagedestroy($image);$files[]=$original;
 $item=LocalImages::describe('server','images/source','Приклад 1.png');check(str_replace('\\','/',LocalImages::path($item))===$original,'Exact Unicode basename resolves in server folder');
 foreach(['../photo.png','../source','/tmp','images/../source','php://filter'] as $bad){try{if(str_ends_with($bad,'.png'))LocalImages::filename($bad);else LocalImages::folder('server',$bad);throw new LogicException('Traversal accepted');}catch(RuntimeException $expected){}}
 try{LocalImages::describe('server','images/source','missing.png');throw new LogicException('Missing file accepted');}catch(RuntimeException $expected){}
 $planner=new MediaPlanner($db);$plan=$planner->plan(['media_joomla_intro'=>'Приклад 1.png','title'=>'Example'],0,'keep','default',false,'marker','server','images/source');check(isset($plan[0]['local'])&&str_contains($plan[0]['url'],'sha256='),'Local plan includes identity and immutable hash');
 $decoder=new ImageDownloader;$decoded=$decoder->local($original,$item['sha256']);check($decoded['width']===3&&$decoded['height']===2&&$decoded['extension']==='png','Actual GD decoding/re-encoding of local image');fclose($decoded['handle']);
 $db->insert('content',['id'=>42,'images'=>'{}','introtext'=>'','fulltext'=>'']);
 $articles=new class($db) extends ArticleGateway{public function __construct(private FixtureDatabase $fixture){parent::__construct($fixture);}public function updateImages(int $id,string $slot,string $path,string $before):void{$this->fixture->update('content',['images'=>json_encode([$slot=>$path])],'id='.$id);}};
 $gateway=new MediaGateway($db,null,null,$articles);$gateway->preflight($plan);$result=$gateway->import(42,$plan[0]);$destination=JPATH_SITE.'/'.$result['path'];$files[]=$destination;check(is_file($destination)&&is_file($original),'Gateway copies local image and keeps original');check($gateway->import(42,$plan[0])['path']===$result['path'],'Local media retry is idempotent');
 for($dir=dirname($destination);$dir!==JPATH_SITE.'/images';$dir=dirname($dir))$directories[]=$dir;
 file_put_contents($original,'changed');try{$gateway->preflight($plan);throw new LogicException('Changed source accepted');}catch(RuntimeException $expected){}try{$decoder->local($original,$item['sha256']);throw new LogicException('Snapshot change accepted');}catch(RuntimeException $expected){}
 $private=LocalImages::folder('upload',$collection,true);$photo=$private.'/photo.png';file_put_contents($photo,'fixture');check(str_replace('\\','/',LocalImages::path(LocalImages::describe('upload',$collection,'photo.png')))===str_replace('\\','/',$photo),'Uploaded collection is resolved privately');
 PrivateFiles::purge($collection,'xlsx');check(is_file($photo),'Retained/repeat source protects uploaded originals');$report=PrivateFiles::purge($collection);check(!is_dir($private)&&$report['files']===1,'Final cleanup removes uploaded originals only');check(is_file($original),'Server source survives cleanup');
 $private2=LocalImages::folder('upload',$second,true);for($n=0;$n<201;$n++)file_put_contents($private2.'/'.$n.'.png','x');$r=PrivateFiles::purge($second);check(!empty($r['pending'])&&$r['files']===200,'Uploaded folder purge is bounded');$r=PrivateFiles::purge($second);check(empty($r['pending'])&&!is_dir($private2),'Uploaded folder purge resumes');
 echo "PASS: local server and private uploaded sources; Unicode names; traversal/missing-file protection; GD decoder; actual Joomla media gateway copy/retry; hash-change refusal; retained and batched cleanup\n";
}finally{
 foreach($files as $file)if(is_file($file))unlink($file);
 usort($directories,fn($a,$b)=>strlen($b)<=>strlen($a));foreach(array_unique($directories) as $dir)if(is_dir($dir))rmdir($dir);
 foreach([$collection,$second] as $id){do{$r=PrivateFiles::purge($id);}while(!empty($r['pending']));}
}
