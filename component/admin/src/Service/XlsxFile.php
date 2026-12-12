<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Read only XLSX values. No formulas, macros, external links or general-purpose spreadsheet engine. */
class XlsxFile
{
    private \ZipArchive $zip;
    private string $id;
    private bool $opened=false;
    private $strings=null;
    private $index=null;

    public function __construct(string $id)
    {
        if (!class_exists(\ZipArchive::class) || !extension_loaded('simplexml')) { throw new \RuntimeException('XLSX requires PHP zip and SimpleXML. CSV works without them.'); }
        $this->id=$id; $this->zip=new \ZipArchive();
        if ($this->zip->open(PrivateFiles::path($id,'xlsx'))!==true) { throw new \RuntimeException('Could not open XLSX.'); }
        $this->opened=true;
        if ($this->zip->numFiles>2000) { throw new \RuntimeException('Too many parts in XLSX.'); }
        $total=0;
        for ($i=0;$i<$this->zip->numFiles;$i++) {
            $stat=$this->zip->statIndex($i); $total+=(int)$stat['size'];
            if ($total>350*1024*1024 || (int)$stat['size']>300*1024*1024) { throw new \RuntimeException('Uncompressed XLSX is too large. Use CSV.'); }
        }
    }
    private function small(string $name): ?string
    {
        $stat=$this->zip->statName($name);
        if (!$stat) { return null; }
        if ($stat['size']>4*1024*1024) { throw new \RuntimeException('Service XML is too large: '.$name); }
        $text=$this->zip->getFromName($name);
        if ($text===false) { throw new \RuntimeException('Corrupt XLSX.'); }
        return $text;
    }
    public function inspect(): array
    {
        $bookText=$this->small('xl/workbook.xml'); $relsText=$this->small('xl/_rels/workbook.xml.rels');
        if ($bookText===null || $relsText===null) { throw new \RuntimeException('Unsupported XLSX workbook.'); }
        $book=XmlFragments::xml($bookText); $rels=XmlFragments::xml($relsText); $targets=[];
        foreach ($rels->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
            if ((string)$rel['TargetMode']==='External') { continue; }
            $target=(string)$rel['Target'];
            if (preg_match('/^[a-z]+:/i',$target)) { continue; }
            $parts=[];
            foreach (explode('/',str_starts_with($target,'/')?ltrim($target,'/'):'xl/'.$target) as $part) {
                if ($part==='' || $part==='.') { continue; }
                if ($part==='..') { array_pop($parts); } else { $parts[]=$part; }
            }
            $targets[(string)$rel['Id']]=implode('/',$parts);
        }
        $sheets=[];
        foreach ($book->xpath('//*[local-name()="sheet"]') ?: [] as $sheet) {
            $attrs=$sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            $relId=(string)($attrs['id'] ?? '');
            if ($relId==='') { foreach ($sheet->getNamespaces(true) as $ns) { $a=$sheet->attributes($ns); if (isset($a['id'])) { $relId=(string)$a['id']; break; } } }
            $target=$targets[$relId] ?? '';
            if ($target!=='' && str_starts_with($target,'xl/') && str_ends_with($target,'.xml') && $this->zip->locateName($target)!==false) {
                $sheets[]=['id'=>count($sheets),'name'=>(string)$sheet['name'],'entry'=>$target,'hidden'=>(string)$sheet['state']==='hidden'];
            }
        }
        if (!$sheets) { throw new \RuntimeException('No XLSX worksheets found.'); }
        $props=$book->xpath('//*[local-name()="workbookPr"]');
        return ['sheets'=>$sheets,'date1904'=>in_array((string)($props[0]['date1904'] ?? '0'),['1','true'],true),'styles'=>$this->styles()];
    }
    private function styles(): array
    {
        $text=$this->small('xl/styles.xml'); if ($text===null) { return []; }
        $xml=XmlFragments::xml($text); $formats=[];
        foreach ($xml->xpath('//*[local-name()="numFmts"]/*[local-name()="numFmt"]') ?: [] as $fmt) { $formats[(int)$fmt['numFmtId']]=(string)$fmt['formatCode']; }
        $result=[];
        foreach ($xml->xpath('//*[local-name()="cellXfs"]/*[local-name()="xf"]') ?: [] as $i=>$xf) {
            $id=(int)$xf['numFmtId']; $code=$formats[$id] ?? '';
            $plain=preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]/','',$code);
            $isDate=($id>=14 && $id<=22) || ($id>=45 && $id<=47) || ($id>=27 && $id<=36) || ($id>=50 && $id<=58) || (bool)preg_match('/[ymdhs]/i',$plain);
            $result[$i]=['date'=>$isDate,'zeros'=>preg_match('/^0{2,30}$/D',$code)?strlen($code):0];
        }
        return $result;
    }
    public function extract(int $sheet,array $meta): array
    {
        if (!isset($meta['sheets'][$sheet])) { throw new \RuntimeException('Invalid XLSX worksheet.'); }
        $this->extractEntry($meta['sheets'][$sheet]['entry'],PrivateFiles::path($this->id,'sheet.xml'));
        $hasStrings=$this->zip->locateName('xl/sharedStrings.xml')!==false;
        if ($hasStrings) { $this->extractEntry('xl/sharedStrings.xml',PrivateFiles::path($this->id,'strings.xml')); }
        file_put_contents(PrivateFiles::path($this->id,'strings.bin'),''); file_put_contents(PrivateFiles::path($this->id,'strings.idx'),'');
        return ['phase'=>$hasStrings?'strings':'rows','offset'=>0,'strings_offset'=>0,'string_count'=>0,'string_bytes'=>0,'row_count'=>0,'sheet'=>$sheet];
    }
    private function extractEntry(string $entry,string $destination): void
    {
        $in=$this->zip->getStream($entry); $out=fopen($destination,'wb');
        if (!$in || !$out) { throw new \RuntimeException('Could not prepare worksheet XML.'); }
        $tail=''; $size=0;
        try {
            while (!feof($in)) {
                $chunk=fread($in,65536); if ($chunk===false) { throw new \RuntimeException('XLSX read error.'); }
                $size+=strlen($chunk);
                if ($size>300*1024*1024) { throw new \RuntimeException('Worksheet XML is too large.'); }
                $scan=$tail.$chunk;
                if (preg_match('/<!DOCTYPE|<!ENTITY|<!--|<!\[CDATA\[/i',$scan)) { throw new \RuntimeException('Unsupported XML markup in XLSX. Save the file again or use CSV.'); }
                $tail=substr($scan,-32);
                if (fwrite($out,$chunk)!==strlen($chunk)) { throw new \RuntimeException('Insufficient temporary disk space.'); }
            }
        } finally { fclose($in); fclose($out); }
        @chmod($destination,0600);
    }
    public function indexStrings(array $state): array
    {
        $fragments=new XmlFragments(PrivateFiles::path($this->id,'strings.xml'),'si',(int)$state['strings_offset']);
        $data=fopen(PrivateFiles::path($this->id,'strings.bin'),'c+b'); $index=fopen(PrivateFiles::path($this->id,'strings.idx'),'c+b');
        if (!$data || !$index) { throw new \RuntimeException('XLSX string index is unavailable.'); }
        try {
            ftruncate($data,(int)$state['string_bytes']); ftruncate($index,(int)$state['string_count']*8);
            fseek($data,(int)$state['string_bytes']); fseek($index,(int)$state['string_count']*8); $started=microtime(true);
            for ($i=0;$i<1000 && microtime(true)-$started<5;$i++) {
                $fragment=$fragments->read();
                if ($fragment===null) { $state['phase']='rows'; break; }
                $xml=XmlFragments::xml($fragment); $nodes=$xml->xpath('/*/*[local-name()="si"]');
                $text=XmlFragments::text($nodes[0]); $len=strlen($text);
                if ($len>1024*1024) { throw new \RuntimeException('XLSX cell exceeds 1 MiB.'); }
                $offset=ftell($data);
                if (fwrite($index,pack('P',$offset))!==8 || fwrite($data,pack('V',$len).$text)!==$len+4) { throw new \RuntimeException('Could not write the XLSX index.'); }
                $state['string_count']++; $state['string_bytes']=$offset+4+$len;
            }
            $state['strings_offset']=$fragments->position();
        } finally { fclose($data); fclose($index); }
        return $state;
    }
    private function shared(int $number,int $count): string
    {
        if ($number<0 || $number>=$count) { throw new \RuntimeException('Corrupt XLSX string reference.'); }
        if (!$this->strings) { $this->strings=fopen(PrivateFiles::path($this->id,'strings.bin'),'rb'); $this->index=fopen(PrivateFiles::path($this->id,'strings.idx'),'rb'); }
        if (!$this->strings || !$this->index || fseek($this->index,$number*8)!==0) { throw new \RuntimeException('XLSX index was lost. Upload the file again.'); }
        $entry=fread($this->index,8); if (strlen($entry)!==8) { throw new \RuntimeException('Corrupt XLSX index.'); }
        $offset=unpack('Poffset',$entry)['offset']; fseek($this->strings,$offset); $size=fread($this->strings,4);
        if (strlen($size)!==4) { throw new \RuntimeException('Corrupt XLSX strings.'); }
        $length=unpack('Vlength',$size)['length'];
        if ($length>1024*1024) { throw new \RuntimeException('Invalid XLSX string length.'); }
        $value=$length?fread($this->strings,$length):'';
        if (strlen($value)!==$length) { throw new \RuntimeException('Truncated XLSX string.'); }
        return $value;
    }
    public function row(string $fragment,array $meta): array
    {
        $xml=XmlFragments::xml($fragment); $nodes=$xml->xpath('/*/*[local-name()="row"]'); $node=$nodes[0];
        $row=[]; $next=0;
        foreach ($node->xpath('./*[local-name()="c"]') ?: [] as $cell) {
            $ref=(string)$cell['r']; $index=$next;
            if ($ref!=='') {
                if (!preg_match('/^([A-Z]{1,3})\d+$/D',$ref,$m)) { throw new \RuntimeException('Invalid cell reference.'); }
                $index=0; foreach (str_split($m[1]) as $letter) { $index=$index*26+ord($letter)-64; } $index--;
            }
            $valueNodes=$cell->xpath('./*[local-name()="v"]'); $value=(string)($valueNodes[0] ?? '');
            $formula=$cell->xpath('./*[local-name()="f"]');
            if ($formula && !$valueNodes) { throw new \RuntimeException('Formula has no cached result. Replace it with a value in Excel.'); }
            $type=(string)$cell['t'];
            if ($type==='s') { if (!ctype_digit($value)) { throw new \RuntimeException('Invalid shared string index.'); } $value=$this->shared((int)$value,(int)$meta['prep']['string_count']); }
            elseif ($type==='inlineStr') { $inline=$cell->xpath('./*[local-name()="is"]'); $value=$inline?XmlFragments::text($inline[0]):''; }
            elseif ($type==='e') { throw new \RuntimeException('Excel cell error: '.$value); }
            elseif (($type==='' || $type==='n') && $value!=='' && is_numeric($value)) {
                $style=$meta['styles'][(int)$cell['s']] ?? ['date'=>false,'zeros'=>0];
                if ($style['date']) { $value=self::excelDate((float)$value,(bool)$meta['date1904']); }
                elseif ($style['zeros'] && preg_match('/^\d+$/D',$value)) { $value=str_pad($value,$style['zeros'],'0',STR_PAD_LEFT); }
            }
            if ($index>=250) { if ($value!=='') { throw new \RuntimeException('More than 250 columns in XLSX.'); } continue; }
            if (strlen($value)>1024*1024 || preg_match('//u',$value)!==1) { throw new \RuntimeException('Invalid XLSX cell text.'); }
            if (array_key_exists($index,$row)) { throw new \RuntimeException('Duplicate XLSX cell.'); }
            $row[$index]=$value; $next=$index+1;
        }
        if (!$row) { return []; }
        $result=array_fill(0,max(array_keys($row))+1,''); foreach ($row as $index=>$value) { $result[$index]=$value; }
        return $result;
    }
    public static function excelDate(float $value,bool $date1904): string
    {
        if (!is_finite($value) || $value<0 || $value>2958465) { throw new \RuntimeException('Excel date is outside the supported range.'); }
        if (!$date1904 && floor($value)===60.0) { throw new \RuntimeException('Excel serial 60 refers to the nonexistent date 1900-02-29.'); }
        $base=new \DateTimeImmutable($date1904?'1904-01-01 00:00:00':($value<60?'1899-12-31 00:00:00':'1899-12-30 00:00:00'),new \DateTimeZone('UTC'));
        $date=$base->modify('+'.(int)round($value*86400).' seconds');
        return $date->format('H:i:s')==='00:00:00'?$date->format('Y-m-d'):$date->format('Y-m-d H:i:s');
    }
    public function __destruct()
    {
        if ($this->opened) { $this->zip->close(); }
        if (is_resource($this->strings)) { fclose($this->strings); } if (is_resource($this->index)) { fclose($this->index); }
    }
}
