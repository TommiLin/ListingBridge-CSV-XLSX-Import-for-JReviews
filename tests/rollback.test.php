<?php
require __DIR__.'/cleanup.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{JobJournal,PurgeGateway,ArticleGateway};
class JournalPurger extends PurgeGateway {public array $removed=[];public bool $fail=false;public function remove(int $id):void{$this->removed[]=$id;if($this->fail)throw new RuntimeException('Native media deletion failed');}}
class JournalFixture extends JobJournal {public array $current=[];public function capture(int $id):array{return $this->current;}}
$db=new FixtureDatabase;$db->exec('CREATE TABLE jreviews_comments(id INTEGER,pid INTEGER,mode TEXT)');$purger=new JournalPurger($db);$journal=new JournalFixture($db,null,null,$purger);
$article=['id'=>17,'title'=>'Created here','catid'=>2,'created_by'=>7,'introtext'=>'Description','fulltext'=>'','note'=>'owned-marker','state'=>0,'hits'=>0];$snapshot=['article'=>$article,'custom'=>['contentid'=>17,'jr_name'=>'Imported'],'media'=>[]];
$journal->current=$snapshot;$plan=['action'=>'create','marker'=>'owned-marker','article'=>$article,'undo'=>['before'=>['article'=>null,'custom'=>null,'media'=>[]],'after'=>$snapshot]];$saved=null;
$journal->rollback(17,$plan,function($p)use(&$saved){$saved=$p;});check($purger->removed===[17]&&!empty($saved['rollback_delete_started']),'Creation rollback uses permanent native dependency deletion after durable checkpoint');
$journal->current=['article'=>null,'custom'=>null,'media'=>[]];$journal->rollback(17,$plan);check(count($purger->removed)===2,'Deletion retry resumes after the Joomla article is gone');
$plan=['action'=>'create','marker'=>'owned-marker','article'=>$article,'undo'=>['before'=>['article'=>null]]];$journal->current=$snapshot;$journal->rollback(17,$plan);check(count($purger->removed)===3,'Owned incomplete creations can be rolled back without a final snapshot');
$plan=['action'=>'create','marker'=>'owned-marker','article'=>$article,'undo'=>['after'=>$snapshot]];$journal->current=$snapshot;$journal->current['article']['note']='someone-else';try{$journal->rollback(17,$plan);throw new LogicException('Ownership conflict accepted');}catch(RuntimeException $expected){}check(count($purger->removed)===3,'Foreign content is protected');
$journal->current=$snapshot;$db->insert('jreviews_comments',['id'=>1,'pid'=>17,'mode'=>'com_content']);try{$journal->rollback(17,$plan);throw new LogicException('New review accepted');}catch(RuntimeException $expected){}check(count($purger->removed)===3,'New reviews protect content from creation rollback');
$db->exec('DELETE FROM jreviews_comments');$purger->fail=true;try{$journal->rollback(17,$plan);throw new LogicException('Native failure hidden');}catch(RuntimeException $expected){check($expected->getMessage()==='Native media deletion failed'&&!empty($plan['rollback_delete_started']),'Native failure is exposed and retry checkpoint remains');}
echo "PASS: permanent creation rollback, owned incomplete rows, retry checkpoint, ownership/review protection and native error propagation\n";
