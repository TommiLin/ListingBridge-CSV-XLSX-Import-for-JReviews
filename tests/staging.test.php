<?php
namespace Joomla\CMS {
    class Factory {
        public static $model;
        public static function getApplication(){return new class {
            public function getIdentity(){return (object)['id'=>7];}
            public function bootComponent($name){return $this;}
            public function getMVCFactory(){return $this;}
            public function createModel(...$args){return Factory::$model;}
        };}
    }
}
namespace {
spl_autoload_register(function($class){$prefix='ListingBridge\\Component\\Listingbridge\\Administrator\\Service\\';if(str_starts_with($class,$prefix))require __DIR__.'/../component/admin/src/Service/'.substr($class,strlen($prefix)).'.php';});
use ListingBridge\Component\Listingbridge\Administrator\Service\{Database,CategoryAssets,ArticleGateway};
class StagingDatabase extends Database {
    public PDO $pdo;
    public function __construct(){
        $this->pdo=new PDO('sqlite::memory:');$this->pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
        $this->exec('CREATE TABLE categories(id INTEGER PRIMARY KEY,extension TEXT,asset_id INTEGER)');
        $this->exec('CREATE TABLE assets(id INTEGER PRIMARY KEY,name TEXT,parent_id INTEGER,lft INTEGER,rgt INTEGER)');
        $this->exec('CREATE TABLE content(id INTEGER PRIMARY KEY AUTOINCREMENT,title TEXT,created_by INTEGER,catid INTEGER,note TEXT,introtext TEXT,fulltext TEXT,state INTEGER,publish_up TEXT,publish_down TEXT,asset_id INTEGER DEFAULT 0,checked_out INTEGER DEFAULT 0,images TEXT,urls TEXT,attribs TEXT,metadata TEXT)');
        $this->exec('CREATE TABLE workflow_associations(item_id INTEGER,extension TEXT)');
    }
    public function table(string $name):string{return '"'.$name.'"';}
    public function q($v):string{return $v===null?'NULL':$this->pdo->quote((string)$v);}
    public function exec(string $sql):void{$this->pdo->exec($sql);}
    public function rows(string $sql):array{return $this->pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);}
    public function row(string $sql):?array{return $this->pdo->query($sql)->fetch(PDO::FETCH_ASSOC)?:null;}
    public function value(string $sql){return $this->pdo->query($sql)->fetchColumn();}
    public function insert(string $table,array $data):int{$this->exec('INSERT INTO '.$table.' ('.implode(',',array_keys($data)).') VALUES ('.implode(',',array_map([$this,'q'],$data)).')');return (int)$this->pdo->lastInsertId();}
    public function update(string $table,array $data,string $where):void{$set=[];foreach($data as $k=>$v)$set[]=$k.'='.$this->q($v);$this->exec('UPDATE '.$table.' SET '.implode(',',$set).' WHERE '.$where);}
}
class NativeModelFixture {
    public int $id=0,$calls=0;public string $mode='normal';public array $submitted=[];
    public function __construct(public StagingDatabase $db){}
    public function setState($key,$value){$this->id=(int)$value;}
    public function getState($key){return $this->id;}
    public function getError(){return 'Invalid parent ID.';}
    public function save(array $data):bool{
        $this->calls++;$this->submitted[]=$data;$id=(int)$data['id'];unset($data['id']);
        if($this->mode==='publish'||$this->mode==='failure')$data['state']=1;
        if(!$id)$id=$this->db->insert('content',$data);else $this->db->update('content',$data,'id='.$id);
        $this->id=$id;if($this->mode==='failure')return false;
        $asset=100+$id;if(!$this->db->value('SELECT id FROM assets WHERE id='.$asset))$this->db->insert('assets',['id'=>$asset,'name'=>'com_content.article.'.$id,'parent_id'=>3,'lft'=>4,'rgt'=>5]);
        $this->db->update('content',['asset_id'=>$asset],'id='.$id);return true;
    }
    public function workflowCleanupBatchMove($old,$new){$this->db->insert('workflow_associations',['item_id'=>$new,'extension'=>'com_content.article']);}
}
$checks=0;function verify($ok,string $message){global $checks;if(!$ok)throw new RuntimeException($message);$checks++;}
$db=new StagingDatabase;$db->insert('categories',['id'=>2,'extension'=>'com_content','asset_id'=>3]);$db->insert('assets',['id'=>1,'name'=>'root.1','parent_id'=>0,'lft'=>0,'rgt'=>100]);$db->insert('assets',['id'=>3,'name'=>'com_content.category.2','parent_id'=>1,'lft'=>1,'rgt'=>90]);
$model=new NativeModelFixture($db);\Joomla\CMS\Factory::$model=$model;$gateway=new ArticleGateway($db);
$plan=['marker'=>'owned-fixture','article'=>['title'=>'Fixture','created_by'=>7,'catid'=>2,'note'=>'owned-fixture','introtext'=>'Body','fulltext'=>'','state'=>1,'publish_up'=>'2026-12-04 12:00:00','publish_down'=>null]];
$id=$gateway->heldArticle($plan,0);$held=$db->row('SELECT * FROM content WHERE id='.$id);verify((int)$held['state']===0&&$held['publish_up']===null,'New partial card is unpublished without artificial scheduled date');
$db->update('content',['publish_up'=>'9999-12-31 23:59:59','asset_id'=>0],'id='.$id);verify($gateway->heldArticle($plan,$id)===$id,'Legacy held card resumes using the same ID');$held=$db->row('SELECT * FROM content WHERE id='.$id);verify($held['publish_up']===null&&(int)$held['state']===0,'Legacy sentinel date cleared only for owned held card');verify((int)$db->value('SELECT COUNT(*) FROM content')===1,'Recovery creates no duplicate');verify((int)$db->value('SELECT COUNT(*) FROM workflow_associations')===1,'Missing owned workflow association restored through native hook');
$gateway->finish($id,$plan);$finished=$db->row('SELECT * FROM content WHERE id='.$id);verify((int)$finished['state']===1&&$finished['publish_up']===$plan['article']['publish_up'],'Finish applies approved publication and date');
$bad=$plan;$bad['marker']='failed-owned';$bad['article']['note']='failed-owned';$bad['article']['title']='Failed';$model->mode='failure';try{$gateway->heldArticle($bad,0);throw new LogicException('Expected native save error');}catch(RuntimeException $error){verify($error->getMessage()==='Invalid parent ID.','Native parent failure is preserved');}verify((int)$db->value("SELECT state FROM content WHERE note='failed-owned'")===0,'Failed plugin publication is compensated');
$model->mode='normal';$db->update('categories',['asset_id'=>999],'id=2');$calls=$model->calls;try{$gateway->heldArticle($plan,0);throw new LogicException('Expected ACL preflight');}catch(RuntimeException $error){verify($error->getCode()===409&&str_contains($error->getMessage(),'asset_id=999'),'Missing category parent is diagnosed precisely');}verify($calls===$model->calls,'Broken category rejected before native save');
$db->update('categories',['asset_id'=>3],'id=2');$db->update('assets',['parent_id'=>999],'id=3');CategoryAssets::assertValid($db,2);verify(true,'Preflight leaves ancestor validation to native Joomla');
verify(CategoryAssets::parentError('Invalid parent ID.'),'Native parent error classified for batch stop');
echo 'PASS: '.$checks." native-save staging, sentinel recovery, publication safety and category ACL checks (fixtures)\n";
}
