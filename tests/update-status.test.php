<?php
require __DIR__.'/../component/admin/src/Service/UpdateStatus.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\UpdateStatus;
function release(string $v): array {return ['tag_name'=>'v'.$v,'draft'=>false,'prerelease'=>false,'assets'=>[['name'=>'listingbridge-'.$v.'.zip','state'=>'uploaded']]];}
$cases=[];
foreach([['1.0.3','current'],['1.0.4','update'],['1.0.2','current'],['1.10.0','update']] as [$version,$expected])$cases[]=[$expected,[200,json_encode(release($version))]];
foreach([403,404,429,500] as $code)$cases[]=['error',[$code,'{}']];
$cases[]=['error',[200,'invalid JSON']];
foreach(['draft','prerelease'] as $field){$data=release('1.0.4');$data[$field]=true;$cases[]=['error',[200,json_encode($data)]];}
$data=release('1.0.4');$data['assets']=[];$cases[]=['error',[200,json_encode($data)]];
$data=release('1.0.4');$data['tag_name']='v1.0.4-beta';$cases[]=['error',[200,json_encode($data)]];
$data=release('1.0.4');$data['assets']='bad';$cases[]=['error',[200,json_encode($data)]];
foreach($cases as [$expected,$response]){$result=(new UpdateStatus(static fn()=>$response))->check('1.0.3');if($result['state']!==$expected)throw new RuntimeException(json_encode([$expected,$result,$response]));}
$result=(new UpdateStatus(static function(){throw new RuntimeException('Timeout');}))->check();if($result['state']!=='error')throw new RuntimeException('Timeout accepted');
echo 'PASS: '.(count($cases)+1).' release status cases'.PHP_EOL;
