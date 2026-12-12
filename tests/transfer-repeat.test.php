<?php
namespace Joomla\CMS\Filter {class OutputFilter{public static function stringURLSafe($value){return trim(strtolower(preg_replace('/[^A-Za-z0-9]+/','-',$value)),'-');}}}
namespace {
require __DIR__.'/cleanup.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{MediaPlanner,PrivateFiles,LocalImages};
class RepeatMediaDatabase extends FixtureDatabase{
 public array $history=[],$photos=[];
 public function rows(string $sql):array{if(str_starts_with($sql,'SELECT payload FROM '))return $this->history;if(str_contains($sql,' AS import_marker FROM '))return $this->photos;if(str_starts_with($sql,'SELECT media_id,main_media')){foreach($this->photos as $photo)if(str_contains($sql,$this->q($photo['import_marker']))&&str_contains($sql,$this->q($photo['filename'])))return [['media_id'=>$photo['media_id'],'main_media'=>0]];return [];}return parent::rows($sql);}
 public function row(string $sql):?array{if(str_contains($sql,$this->table('jreviews_media')))return null;return parent::row($sql);}
}
$fixture=new RepeatMediaDatabase;$fixture->insert('content',['id'=>42,'images'=>'{}','introtext'=>'','fulltext'=>'']);$collection=bin2hex(random_bytes(16));$reference='https://example.invalid/company_logo.png';$folder=LocalImages::folder('upload',$collection,true);file_put_contents($folder.'/logo.png','packaged-image-bytes');$sha=hash_file('sha256',$folder.'/logo.png');
$done=['target'=>'media_jr_logo','url'=>'local://upload/'.str_repeat('a',32).'/'.rawurlencode($reference).'?sha256='.$sha,'original_url'=>$reference,'local'=>['sha256'=>$sha],'filename_mode'=>'title','filename_title'=>'Otten consulting','policy'=>'default','result'=>['media_id'=>33884]];
try{
 $fixture->history=[['payload'=>json_encode(['media'=>[$done]])]];$fixture->photos=[['media_id'=>33884,'filename'=>MediaPlanner::filename(42,$done),'import_marker'=>MediaPlanner::importMarker(42,$done)]];
 $plan=(new MediaPlanner($fixture))->plan(['media_jr_logo'=>$reference,'title'=>'Otten consulting'],42,'title','default',false,'','upload',$collection,[$reference=>'logo.png']);check($plan===[],'Same packaged logo already attached by a previous transfer produces no media update');
 file_put_contents($folder.'/logo.png','different-image-bytes');$plan=(new MediaPlanner($fixture))->plan(['media_jr_logo'=>$reference,'title'=>'Otten consulting'],42,'title','default',false,'','upload',$collection,[$reference=>'logo.png']);check(count($plan)===1,'Changed packaged bytes are not mistaken for the previous transfer');
 $canonical=$done;$canonical['url']=$reference;$fixture->history=[['payload'=>json_encode(['media'=>[$canonical]])]];$fixture->photos=[['media_id'=>33884,'filename'=>MediaPlanner::filename(42,$canonical),'import_marker'=>MediaPlanner::importMarker(42,$canonical)]];$plan=(new MediaPlanner($fixture))->plan(['media_jr_logo'=>$reference,'title'=>'Otten consulting'],42,'title','default',false,'','upload',$collection,[$reference=>'logo.png']);check(count($plan)===1,'Changed packaged bytes also update media previously stored under the canonical remote URL');
 $fixture->photos=[];file_put_contents($folder.'/logo.png','packaged-image-bytes');$plan=(new MediaPlanner($fixture))->plan(['media_jr_logo'=>$reference,'title'=>'Otten consulting'],42,'title','default',false,'','upload',$collection,[$reference=>'logo.png']);check(count($plan)===1,'Removed previous photo is not treated as unchanged');
 echo "PASS: prior transfer logo reuse requires matching source reference, checksum, attached media ID, native marker and filename; changed or missing media still updates.\n";
}finally{PrivateFiles::purge($collection);}

}
