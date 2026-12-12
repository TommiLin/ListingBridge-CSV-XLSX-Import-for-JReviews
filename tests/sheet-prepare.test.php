<?php
// Real XLSX extraction with an in-memory database; no production site access.
require __DIR__.'/update-recovery.test.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{PrivateFiles,XlsxFile};
$fixtureIds=[];
function workbookFixture(string $id):array{
    $path=PrivateFiles::path($id,'xlsx');$zip=new ZipArchive;$zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE);
    $zip->addFromString('xl/workbook.xml','<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="First" sheetId="1" r:id="rId1"/><sheet name="Second" sheetId="2" r:id="rId2"/></sheets></workbook>');
    $zip->addFromString('xl/_rels/workbook.xml.rels','<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet2.xml"/></Relationships>');
    foreach([1=>'Alpha',2=>'Beta'] as $n=>$text)$zip->addFromString('xl/worksheets/sheet'.$n.'.xml','<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="inlineStr"><is><t>'.$text.' header</t></is></c></row><row r="2"><c r="A2" t="inlineStr"><is><t>'.$text.' value</t></is></c></row></sheetData></worksheet>');
    $zip->close();return ['prep'=>null]+(new XlsxFile($id))->inspect();
}
try{
    $sheetId=bin2hex(random_bytes(16));$fixtureIds[]=$sheetId;$meta=workbookFixture($sheetId);job($db,$sheetId,'uploaded',$meta);
    rejects(fn()=>$s->prepare($sheetId,1),400);check(!(int)$db->value('SELECT COUNT(*) FROM listingbridge_rows WHERE job_id='.$db->q($sheetId)),'No sheet is parsed before explicit choice');
    $s->prepare($sheetId,1,1);$stored=$db->row('SELECT headers,meta FROM listingbridge_jobs WHERE id='.$db->q($sheetId));check(json_decode($stored['headers'],true)===['Beta header'],'Selected second sheet supplies headers');check((int)json_decode($stored['meta'],true)['prep']['sheet']===1,'Selected sheet persists in server state');
    $transferId=bin2hex(random_bytes(16));$fixtureIds[]=$transferId;$meta=workbookFixture($transferId);$meta['transfer']=['sheet'=>1];job($db,$transferId,'uploaded',$meta);$s->prepare($transferId,1,0);check(json_decode($db->value('SELECT headers FROM listingbridge_jobs WHERE id='.$db->q($transferId)),true)===['Beta header'],'Transfer manifest sheet overrides client fallback');
    echo "PASS: actual multi-sheet XLSX waits for explicit selection, reads second sheet and preserves transfer sheet\n";
}finally{foreach($fixtureIds as $id)PrivateFiles::purge($id);}
