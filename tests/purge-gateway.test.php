<?php
namespace JReviews\App\Models {
    class Media {} class TemporaryFile {}
    class Listing {
        public int $id=0;
        public function forceFill($data){$this->id=(int)$data['id'];return $this;}
        public static function query(){return new class{public function withoutGlobalScopes(){return $this;}public function find($id){return (new Listing)->forceFill(['id'=>$id]);}};}
        private function relation($table,$key){return new \NativeRelation($table,$key,$this->id);}
        public function media(){return $this->relation('jreviews_media','listing_id');}
        public function comments(){return $this->relation('jreviews_comments','pid');}
        public function ratings(){return $this->relation('jreviews_ratings','listing_id');}
        public function field_data(){return $this->relation('jreviews_content','contentid');}
        public function aggregates(){return $this->relation('jreviews_listing_totals','listing_id');}
        public function favorites(){return $this->relation('jreviews_favorites','content_id');}
        public function inquiries(){return $this->relation('jreviews_inquiries','listing_id');}
        public function abuse_reports(){return $this->relation('jreviews_reports','listing_id');}
    }
    class ListingClaim {public static function query(){return new class{public function where($key,$value){return new \NativeRelation('jreviews_claims',$key,$value);}};}}
}
namespace Joomla\CMS\Table {
    class Asset {
        private $id=0;public function __construct(private $driver){}
        public function loadByName($name){$query=$this->driver->pdo->prepare('SELECT id FROM assets WHERE name=?');$query->execute([$name]);$this->id=(int)$query->fetchColumn();return $this->id>0;}
        public function delete(){$this->driver->pdo->exec('DELETE FROM assets WHERE id='.$this->id);return true;}
    }
}
namespace {
class FWDStorage {}
require __DIR__.'/staging.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\PurgeGateway;
class NativeRelation {
    public static $db;public static array $events=[];private array $where=[];
    public function __construct(private string $table,string $key,int $id){$this->where[]=$key.'='.$id;}
    public function where($key,$value){$this->where[]=$key.'='.self::$db->q($value);return $this;}
    public function coreExtension(){return $this->where('mode','com_content');}
    public function whereExtension($value){return $this->where('extension',$value);}
    private function condition(){return implode(' AND ',$this->where);}
    public function get(){return array_map(fn($row)=>($this->table==='jreviews_media'?new NativeMediaRow($this->table,$row['id']):new NativeRow($this->table,$row['id'])),self::$db->rows('SELECT * FROM '.$this->table.' WHERE '.$this->condition()));}
    public function delete(){self::$db->exec('DELETE FROM '.$this->table.' WHERE '.$this->condition());}
}
class NativeRow {
    public function __construct(private string $table,private int $id){}
    public function votes(){return new NativeRelation('jreviews_votes','review_id',$this->id);}
    public function discussions(){return new NativeRelation('jreviews_discussions','review_id',$this->id);}
    public function delete(){if($this->table==='jreviews_discussions')NativeRelation::$db->exec('DELETE FROM discussion_reports WHERE post_id='.$this->id);NativeRelation::$events[]=$this->table.':'.$this->id;if($this->table==='jreviews_comments')NativeRelation::$db->exec('DELETE FROM review_dependencies WHERE review_id='.$this->id);NativeRelation::$db->exec('DELETE FROM '.$this->table.' WHERE id='.$this->id);return true;}
}
class PurgeDiskFixture {public bool $deny=false;public array $files=['media-1.jpg'=>true,'media-2.jpg'=>true];public function exists($path){return $this->files[$path]??false;}public function delete($path){if($this->deny)return false;$this->files[$path]=false;return true;}}
$purgeDisk=new PurgeDiskFixture;function jr_disk($type){global $purgeDisk;return $purgeDisk;}
class NativeMediaRow extends NativeRow {public string $filename='fixture',$file_extension='jpg';public function __construct($table,private int $mediaId){parent::__construct($table,$mediaId);}public function originalRelativePath(){return 'media-'.$this->mediaId.'.jpg';}public function mediaTypeForStorage(){return 'photo';}}
class PurgeArticleFixture extends NativeModelFixture {
    public bool $denyTrash=false;public array $events=[];
    public function publish(&$ids,$state){if($this->denyTrash)return false;foreach($ids as $id)$this->db->update('content',['state'=>$state],'id='.$id);$this->events[]='trash';return true;}
    public function delete(&$ids){foreach($ids as $id){if((int)$this->db->value('SELECT state FROM content WHERE id='.$id)!==-2)throw new RuntimeException('Native trash precondition missing');$this->db->exec('DELETE FROM content WHERE id='.$id);}$this->events[]='delete';return true;}
}
$db=new StagingDatabase;NativeRelation::$db=$db;$db->driver=new class($db->pdo){public function __construct(public PDO $pdo){}public function getPrefix(){return '';}public function getTableList(){return $this->pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);}};
$db->insert('categories',['id'=>2,'extension'=>'com_content','asset_id'=>3]);$db->insert('assets',['id'=>1,'name'=>'root.1','parent_id'=>0,'lft'=>0,'rgt'=>100]);$db->insert('assets',['id'=>3,'name'=>'com_content.category.2','parent_id'=>1,'lft'=>1,'rgt'=>90]);$db->insert('assets',['id'=>107,'name'=>'com_content.article.7','parent_id'=>3,'lft'=>4,'rgt'=>5]);
$db->exec('CREATE TABLE jreviews_content(contentid INTEGER PRIMARY KEY)');$db->exec('CREATE TABLE jreviews_media(id INTEGER PRIMARY KEY,listing_id INTEGER,extension TEXT)');$db->exec('CREATE TABLE jreviews_comments(id INTEGER PRIMARY KEY,pid INTEGER,mode TEXT)');
$tables=['jreviews_ratings'=>'listing_id','jreviews_listing_totals'=>'listing_id','jreviews_favorites'=>'content_id','jreviews_inquiries'=>'listing_id','jreviews_reports'=>'listing_id','jreviews_claims'=>'listing_id'];foreach($tables as $table=>$key)$db->exec('CREATE TABLE '.$table.'(id INTEGER PRIMARY KEY,'.$key.' INTEGER,extension TEXT)');
$db->exec('CREATE TABLE jreviews_votes(id INTEGER PRIMARY KEY,review_id INTEGER)');$db->exec('CREATE TABLE jreviews_discussions(id INTEGER PRIMARY KEY,review_id INTEGER)');$db->exec('CREATE TABLE discussion_reports(post_id INTEGER)');$db->insert('jreviews_votes',['id'=>1,'review_id'=>1]);$db->insert('jreviews_discussions',['id'=>1,'review_id'=>1]);$db->insert('discussion_reports',['post_id'=>1]);
$db->exec('CREATE TABLE review_dependencies(review_id INTEGER)');$db->insert('review_dependencies',['review_id'=>1]);
foreach([7,99] as $id){$db->insert('content',['id'=>$id,'catid'=>2,'title'=>'Fixture '.$id,'state'=>1,'images'=>'{}']);$db->insert('jreviews_content',['contentid'=>$id]);$db->insert('jreviews_comments',['id'=>$id===7?1:2,'pid'=>$id,'mode'=>'com_content']);$db->insert('jreviews_media',['id'=>$id===7?1:2,'listing_id'=>$id,'extension'=>'com_content']);foreach($tables as $table=>$key)$db->insert($table,['id'=>$id===7?1:2,$key=>$id,'extension'=>'com_content']);$db->insert('workflow_associations',['item_id'=>$id,'extension'=>'com_content.article']);}
$model=new PurgeArticleFixture($db);\Joomla\CMS\Factory::$model=$model;$gateway=new PurgeGateway($db);$gateway->remove(7);
verify($model->events===['trash','delete'],'Native Joomla trash and delete lifecycle used');verify(in_array('jreviews_media:1',NativeRelation::$events)&&in_array('jreviews_comments:1',NativeRelation::$events),'Media and review native deletion hooks invoked');verify(!$db->value('SELECT COUNT(*) FROM review_dependencies'),'Review hook removes its own dependencies');verify(!$db->value('SELECT COUNT(*) FROM jreviews_votes')&&!$db->value('SELECT COUNT(*) FROM discussion_reports'),'Review helpful votes and discussion abuse reports are removed');
foreach(['content'=>'id','jreviews_content'=>'contentid','jreviews_comments'=>'pid','jreviews_media'=>'listing_id']+$tables as $table=>$key)verify((int)$db->value('SELECT COUNT(*) FROM '.$table.' WHERE '.$key.'=7')===0,'Target dependency removed: '.$table);
verify((int)$db->value('SELECT COUNT(*) FROM content WHERE id=99')===1&&(int)$db->value('SELECT COUNT(*) FROM jreviews_media WHERE listing_id=99')===1,'Unselected article and media remain');verify(!$db->value('SELECT id FROM assets WHERE id=107')&&$db->value('SELECT id FROM assets WHERE id=3')==3,'Only exact article asset removed, category asset preserved');
$model->denyTrash=true;try{$gateway->remove(99);throw new LogicException('Expected native refusal');}catch(RuntimeException $error){verify((int)$db->value('SELECT COUNT(*) FROM jreviews_comments WHERE pid=99')===1,'Native trash refusal stops before review deletion');}
$model->denyTrash=false;$purgeDisk->deny=true;try{$gateway->remove(99);throw new LogicException('Expected storage refusal');}catch(RuntimeException $error){verify((int)$db->value('SELECT COUNT(*) FROM jreviews_media WHERE listing_id=99')===1&&$purgeDisk->exists('media-2.jpg'),'Storage refusal retains the media record and path for retry');}
echo "PASS: scoped native purge lifecycle, media/review callbacks, all listing relations, exact asset cleanup and failure-before-dependencies (fixtures)\n";
}
