<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

/** Bounded streaming fragments for SpreadsheetML si/row records, with byte checkpoints. */
class XmlFragments
{
    private $handle;
    private string $buffer='';
    private int $base;
    private bool $eof=false;
    private string $tag;

    public function __construct(string $path,string $tag,int $offset=0)
    {
        if (!in_array($tag,['si','row'],true)) { throw new \InvalidArgumentException('Unsupported XML fragment'); }
        $this->handle=fopen($path,'rb');
        if (!$this->handle || fseek($this->handle,$offset)!==0) { throw new \RuntimeException('Исходный XLSX недоступен. Загрузите файл повторно.'); }
        $this->base=$offset; $this->tag=$tag;
    }
    public function read(): ?string
    {
        $pattern='/<((?:[A-Za-z_][A-Za-z0-9_.-]*:)?'.$this->tag.')\b/';
        while (true) {
            if (!preg_match($pattern,$this->buffer,$m,PREG_OFFSET_CAPTURE)) {
                if ($this->eof) { $this->base+=strlen($this->buffer); $this->buffer=''; return null; }
                // Keep possible partial opening tags across chunk boundaries.
                if (strlen($this->buffer)>1024) { $drop=strlen($this->buffer)-1024; $this->buffer=substr($this->buffer,$drop); $this->base+=$drop; }
                $this->more(); continue;
            }
            $start=$m[0][1]; $tag=$m[1][0];
            if ($start) { $this->buffer=substr($this->buffer,$start); $this->base+=$start; }
            $quote=null; $openEnd=null;
            for ($i=strlen($tag)+1,$len=strlen($this->buffer);$i<$len;$i++) {
                $ch=$this->buffer[$i];
                if ($quote!==null) { if ($ch===$quote) { $quote=null; } }
                elseif ($ch==='"' || $ch==="'") { $quote=$ch; }
                elseif ($ch==='>') { $openEnd=$i; break; }
            }
            $end=null;
            if ($openEnd!==null && preg_match('/\/\s*$/',substr($this->buffer,0,$openEnd))) { $end=$openEnd+1; }
            elseif ($openEnd!==null && preg_match('/<\/'.preg_quote($tag,'/').'\s*>/',$this->buffer,$close,PREG_OFFSET_CAPTURE,$openEnd+1)) { $end=$close[0][1]+strlen($close[0][0]); }
            if ($end!==null) {
                if ($end>8*1024*1024) { throw new \RuntimeException('Одна запись XLSX превышает 8 MiB.'); }
                $result=substr($this->buffer,0,$end); $this->buffer=substr($this->buffer,$end); $this->base+=$end; return $result;
            }
            if ($this->eof) { throw new \RuntimeException('Повреждённая XML-запись XLSX.'); }
            if (strlen($this->buffer)>8*1024*1024) { throw new \RuntimeException('Одна запись XLSX превышает 8 MiB.'); }
            $this->more();
        }
    }
    private function more(): void
    {
        $chunk=fread($this->handle,65536);
        if ($chunk===false) { throw new \RuntimeException('Не удалось прочитать XLSX.'); }
        $this->buffer.=$chunk; $this->eof=feof($this->handle);
    }
    public function position(): int { return $this->base; }
    public function __destruct() { if (is_resource($this->handle)) { fclose($this->handle); } }
    public static function xml(string $fragment): \SimpleXMLElement
    {
        $fragment=preg_replace('/^\xEF\xBB\xBF/','',$fragment);
        $fragment=preg_replace('/^\s*<\?xml\b[^?]*\?>/','',$fragment);
        if (stripos($fragment,'<!DOCTYPE')!==false || stripos($fragment,'<!ENTITY')!==false) { throw new \RuntimeException('DTD и XML entities не разрешены.'); }
        preg_match_all('/<\/?([A-Za-z_][A-Za-z0-9_.-]*):/',$fragment,$matches);
        $namespaces='';
        foreach (array_unique($matches[1]) as $prefix) { if ($prefix!=='xml') { $namespaces.=' xmlns:'.$prefix.'="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'; } }
        $old=libxml_use_internal_errors(true);
        try {
            $xml=simplexml_load_string('<root'.$namespaces.'>'.$fragment.'</root>',\SimpleXMLElement::class,LIBXML_NONET|LIBXML_COMPACT);
            if ($xml===false) { throw new \RuntimeException('Неверная структура XML в XLSX.'); }
            return $xml;
        } finally { libxml_clear_errors(); libxml_use_internal_errors($old); }
    }
    public static function text(\SimpleXMLElement $node): string
    {
        $result='';
        foreach ($node->xpath('./*[local-name()="t"] | ./*[local-name()="r"]/*[local-name()="t"]') ?: [] as $part) { $result.=(string)$part; }
        return $result;
    }
}
