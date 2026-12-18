<?php
require __DIR__.'/../component/admin/src/Service/MediaPlanner.php';
require __DIR__.'/../component/admin/src/Service/RowPlanner.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\RowPlanner;
function expectTransfer($condition,$message){if(!$condition)throw new RuntimeException($message);}
$missing='https://example.invalid/missing.png?token=abc';
$present='https://example.invalid/present.png?token=xyz';
$settings=['transfer_media_only'=>true,'media_bundle_map'=>[$present=>'present.png'],'field_mapping'=>['title'=>0,'media_jr_logo'=>1,'media_jr_gallery'=>2]];
$row=RowPlanner::mappedValues(['Example',$missing,json_encode([$missing,$present])],$settings,true);
expectTransfer($row['title']==='Example'&&!isset($row['media_jr_logo']),'Missing logo must be omitted.');
expectTransfer(json_decode($row['media_jr_gallery'],true)===[$present],'Gallery must retain only bundled images.');
$settings['media_bundle_map']=[];
$row=RowPlanner::mappedValues(['Example',$missing,json_encode([$missing])],$settings,true);
expectTransfer(!isset($row['media_jr_logo'],$row['media_jr_gallery']),'No bundled media must be treated as absent.');
$settings=['field_mapping'=>['media_jr_logo'=>0]];
expectTransfer(RowPlanner::mappedValues([$missing],$settings)['media_jr_logo']===$missing,'Non-transfer imports must remain unchanged.');
echo "PASS: missing and mixed transfer media, query strings, and ordinary imports.\n";
