<?php
namespace JReviews\App\Models {
    class TemporaryFile {}
    class Media {
        public static ?object $record=null;public static bool $shared=false;
        public static function query(){return new class {
            public function where(...$args){return $this;}
            public function lockForUpdate(){return $this;}
            public function first(){return Media::$record;}
            public function exists(){return Media::$shared;}
        };}
    }
}
namespace {
    class FWDDB {public static function transaction($fn){return $fn();}}
    class FWDStorage {public static bool $exists=false;public static function disk($name){return new class{public function exists($path){return FWDStorage::$exists;}};}}
    require __DIR__.'/cleanup.test.php';
    class MediaRecord {
        public int $media_id=11,$listing_id=42,$review_id=0,$published=0,$main_media=0;
        public string $extension='com_content',$media_type='photo',$media_function='',$filename='fixture',$rel_path='owned/',$file_extension='jpg';
        public array $metadata=['listingbridge_import'=>'owned-marker'];public bool $deleted=false;
        public function getRawOriginal($key){return json_encode($this->metadata);}
        public function getKey(){return $this->media_id;}
        public function originalRelativePath(){return $this->rel_path.$this->filename.'.'.$this->file_extension;}
        public function delete(){$this->deleted=true;return true;}
    }
    $adapter=new \ListingBridge\Component\Listingbridge\Administrator\Service\JReviewsMediaAdapter;
    $expected=['media_id'=>11,'listing_id'=>42,'marker'=>'owned-marker','filename'=>'fixture','rel_path'=>'owned/','file_extension'=>'jpg'];
    foreach(['published'=>1,'main_media'=>1,'media_function'=>'logo','listing_id'=>43,'review_id'=>1,'extension'=>'other','media_type'=>'video','filename'=>'changed','rel_path'=>'other/','file_extension'=>'png','metadata'=>['listingbridge_import'=>'other']] as $field=>$value){
        $record=new MediaRecord;$record->$field=$value;\JReviews\App\Models\Media::$record=$record;
        check($adapter->removeUnpublished($db,$expected)==='protected'&&!$record->deleted,'Protect media by '.$field);
    }
    $record=new MediaRecord;\JReviews\App\Models\Media::$record=$record;\JReviews\App\Models\Media::$shared=true;
    check($adapter->removeUnpublished($db,$expected)==='protected','Shared original protected');\JReviews\App\Models\Media::$shared=false;
    $db->update('content',['introtext'=>'<img src="media/reviews/photos/owned/fixture.jpg">'],'id=42');
    check($adapter->removeUnpublished($db,$expected)==='protected','Article reference protects unpublished file');
    $db->update('content',['introtext'=>'Published article'],'id=42');
    check($adapter->removeUnpublished($db,$expected)==='removed'&&$record->deleted,'Owned unused unpublished media uses native delete');
    \JReviews\App\Models\Media::$record=null;check($adapter->removeUnpublished($db,$expected)==='missing','Missing media idempotent');
    echo "PASS: native media deletion gates with model and storage fixtures (not live JReviews)\n";
}
