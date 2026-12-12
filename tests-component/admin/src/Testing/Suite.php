<?php
namespace ListingBridge\Component\Listingbridgetests\Administrator\Testing;
use ListingBridge\Component\Listingbridge\Administrator\Service\CsvFile;
use ListingBridge\Component\Listingbridge\Administrator\Service\RowPlanner;
use ListingBridge\Component\Listingbridge\Administrator\Service\XmlFragments;
use ListingBridge\Component\Listingbridge\Administrator\Service\XlsxFile;
use ListingBridge\Component\Listingbridge\Administrator\Service\PrivateFiles;
use ListingBridge\Component\Listingbridge\Administrator\Service\MediaNamer;
use ListingBridge\Component\Listingbridge\Administrator\Service\ImportService;
use ListingBridge\Component\Listingbridge\Administrator\Service\I18n;
final class Suite
{
    // Keep non-Latin UTF-8 coverage while using English-only source text.
    private const UTF8_SAMPLE="\u{041F}\u{0440}\u{0438}\u{043C}\u{0435}\u{0440}";
    public static function englishMessage(\Throwable $error): string
    {
        $message=$error->getMessage();
        // The test runner always uses English, independently of the importer UI language.
        return class_exists(I18n::class)?I18n::translate($message,'en-GB'):$message;
    }
    private static function group(string $name): string
    {
        foreach(['CSV','XLSX','XML','Mapping','Options','Private','Media','Result','Release','Installed'] as $prefix)if(str_starts_with($name,$prefix))return $prefix;
        return 'Other';
    }
    public static function catalog(): array {return self::run('',null,true);}
    private static function same($expected,$actual): void { if($expected!==$actual)throw new \RuntimeException('Expected '.json_encode($expected,JSON_UNESCAPED_UNICODE).'; got '.json_encode($actual,JSON_UNESCAPED_UNICODE)); }
    private static function rejects(callable $work): void { try{$work();}catch(\Exception $e){return;}throw new \RuntimeException('Invalid input was accepted'); }
    public static function run(string $root,?string $selected=null,bool $catalog=false): array
    {
        $out=[];
        $test=static function(string $name,callable $work)use(&$out,$selected,$catalog){
            $id='lb_'.substr(hash('sha256',$name),0,16);
            if($selected!==null && $selected!==$id)return;
            if($catalog){$out[]=['id'=>$id,'title'=>$name,'group'=>self::group($name)];return;}
            $started=microtime(true);
            try{$work();$result=['name'=>$name,'status'=>'PASS','message'=>'OK'];}
            catch(\Throwable $e){$result=['name'=>$name,'status'=>'FAIL','message'=>self::englishMessage($e)];}
            $result['id']=$id;$result['duration']=(int)round((microtime(true)-$started)*1000);$out[]=$result;
        };
        if(!$catalog && !is_file($root.'/src/Service/CsvFile.php'))return [['id'=>$selected??'installation','name'=>'Installed importer','status'=>'FAIL','message'=>'Install ListingBridge first','duration'=>0]];
        $test('Installed importer',static function()use($root){if(!is_file($root.'/src/Service/CsvFile.php'))throw new \RuntimeException('Install ListingBridge first');});
        if(!$catalog)foreach(['StorageLocation','EncryptedFiles','LegacyMigration','ImportLexicon','CsvFile','RowPlanner','XmlFragments','XlsxFile','PrivateFiles','MediaNamer','ImportService','Translations','I18n'] as $class){$fqcn='ListingBridge\\Component\\Listingbridge\\Administrator\\Service\\'.$class;if(!class_exists($fqcn))require_once $root.'/src/Service/'.$class.'.php';}
        $test('CSV mapping ignores empty values',static fn()=>self::same(['title'=>'Demo'],CsvFile::map(['Demo',''],[0=>'title',1=>'introtext'],2,false)));
        $test('CSV explicit clear',static fn()=>self::same(['title'=>''],CsvFile::map(['','X'],[0=>'title'],2,true)));// blank records intentionally skipped
        $test('CSV column mismatch rejected',static fn()=>self::rejects(static fn()=>CsvFile::map(['A','B'],[0=>'title'],1,false)));
        foreach(['=1+1','+cmd','@SUM(A1)','-cmd','  =1'] as $value)$test('CSV formula export: '.$value,static fn()=>self::same("'".$value,CsvFile::safeExport($value)));
        $test('CSV negative number retained',static fn()=>self::same('-42.5',CsvFile::safeExport('-42.5')));
        $test('CSV BOM, quotes, multiline and delimiter',static function(){
            $file=tempnam(sys_get_temp_dir(),'lbtest-');try{file_put_contents($file,"\xEF\xBB\xBFtitle;description\r\n\"\u{041F}\u{0440}\u{0438}\u{043C}\u{0435}\u{0440}\";\"line1\nline2\"\r\n");self::same(';',CsvFile::detect($file));$csv=new CsvFile($file,';');self::same(['title','description'],$csv->read());self::same([self::UTF8_SAMPLE,"line1\nline2"],$csv->read());self::same(null,$csv->read());unset($csv);}finally{unlink($file);}
        });
        $test('CSV invalid UTF-8 rejected',static function(){$f=tempnam(sys_get_temp_dir(),'lbtest-');try{file_put_contents($f,"\xff\n");self::rejects(static function()use($f){$csv=new CsvFile($f);$csv->read();});}finally{unlink($f);}});
        $test('Mapping migration from old profile',static fn()=>self::same(['title'=>0],RowPlanner::assignments(['mapping'=>['title','']])));
        $test('Mapping skip fields',static fn()=>self::same(['title'=>'A'],RowPlanner::mappedValues(['A','B'],['field_mapping'=>['title'=>0,'jr_test'=>1],'skip_fields'=>['jr_test']])));
        $test('Mapping empty values preserved only when requested',static fn()=>self::same(['title'=>'A','introtext'=>''],RowPlanner::mappedValues(['A',''],['field_mapping'=>['title'=>0,'introtext'=>1]],true)));
        $test('Options JSON and escaped commas',static function(){self::same(['A','B'],RowPlanner::options('["A","B"]'));self::same(['A,B','C'],RowPlanner::options('A\\,B,C'));});
        $test('Options reject JSON objects',static fn()=>self::rejects(static fn()=>RowPlanner::options('[{"x":1}]')));
        $test('XML DTD rejected',static fn()=>self::rejects(static fn()=>XmlFragments::xml('<!DOCTYPE x SYSTEM "file:///etc/passwd"><row/>')));
        $test('XML entity rejected',static fn()=>self::rejects(static fn()=>XmlFragments::xml('<!ENTITY x "value"><row/>')));
        $test('XML malformed input rejected',static fn()=>self::rejects(static fn()=>XmlFragments::xml('<row>')));
        $test('XLSX inline strings and sparse cells',static function(){
            // row() has no archive dependency; exercise actual parser without opening a workbook.
            $xlsx=(new \ReflectionClass(XlsxFile::class))->newInstanceWithoutConstructor();
            self::same(['Hello','','42'],$xlsx->row('<row r="1"><c r="A1" t="inlineStr"><is><t>Hello</t></is></c><c r="C1"><v>42</v></c></row>',['date_columns'=>[],'string_count'=>0,'date1904'=>false,'date_styles'=>[]]));
        });
        $test('XLSX uncached formula rejected',static function(){$x=(new \ReflectionClass(XlsxFile::class))->newInstanceWithoutConstructor();self::rejects(static fn()=>$x->row('<row><c r="A1"><f>1+1</f></c></row>',[]));});
        $test('XLSX Excel date and leap-year bug',static function(){$m=new \ReflectionMethod(XlsxFile::class,'excelDate');self::same('1900-01-01',$m->invoke(null,1.0,false));self::same('1904-01-01',$m->invoke(null,0.0,true));self::rejects(static fn()=>$m->invoke(null,60.0,false));});
        $test('XLSX archive, shared strings and sheet extraction',static function(){
            $id=bin2hex(random_bytes(16));$xlsx=null;
            try{
                $zip=new \ZipArchive();if($zip->open(PrivateFiles::path($id,'xlsx'),\ZipArchive::CREATE)!==true)throw new \RuntimeException('Cannot create test workbook');
                $zip->addFromString('xl/workbook.xml','<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Test" sheetId="1" r:id="rId1"/></sheets></workbook>');
                $zip->addFromString('xl/_rels/workbook.xml.rels','<Relationships><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>');
                $zip->addFromString('xl/sharedStrings.xml','<sst><si><t>'.self::UTF8_SAMPLE.'</t></si></sst>');
                $zip->addFromString('xl/worksheets/sheet1.xml','<worksheet><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="C1"><v>42</v></c></row></sheetData></worksheet>');
                $zip->close();$xlsx=new XlsxFile($id);$meta=$xlsx->inspect();self::same('Test',$meta['sheets'][0]['name']);
                $state=$xlsx->extract(0,$meta);while($state['phase']==='strings')$state=$xlsx->indexStrings($state);
                $reader=new XmlFragments(PrivateFiles::path($id,'sheet.xml'),'row');$fragment=$reader->read();self::same([self::UTF8_SAMPLE,'','42'],$xlsx->row($fragment,array_merge($meta,['prep'=>$state])));unset($reader);
            }finally{
                unset($xlsx,$zip,$reader);
                foreach(['xlsx','sheet.xml','strings.xml','strings.bin','strings.idx'] as $ext){$file=PrivateFiles::path($id,$ext);if(is_file($file))unlink($file);}
            }
        });
        $test('Private path rejects traversal',static fn()=>self::rejects(static fn()=>PrivateFiles::path('../../evil','csv')));
        $test('Media stable numeric name',static fn()=>self::same('255',MediaNamer::baseName('numeric','','',str_repeat('0',30).'ff')));
        $test('Result filter statuses',static function(){foreach(['staged'=>['staged'],'created'=>['created'],'updated'=>['updated'],'skipped_only'=>['skipped'],'all'=>[]] as $filter=>$statuses)self::same($statuses,ImportService::RESULT_FILTERS[$filter]??null);});
        $test('Release manifest identity and version',static function()use($root){$path=is_file($root.'/listingbridge.xml')?$root.'/listingbridge.xml':(is_file($root.'/com_listingbridge.xml')?$root.'/com_listingbridge.xml':$root.'/../com_listingbridge.xml');$m=simplexml_load_file($path);if(!preg_match('/^\d+\.\d+\.\d+$/',(string)$m->version))throw new \RuntimeException('Expected stable version');if(!str_starts_with((string)$m->updateservers->server,'https://github.com/TommiLin/ListingBridge-CSV-XLSX-Import-for-JReviews/releases/'))throw new \RuntimeException('Missing GitHub update channel');self::same('ListingBridge\\Component\\Listingbridge',(string)$m->namespace);});
        return $out;
    }
}

