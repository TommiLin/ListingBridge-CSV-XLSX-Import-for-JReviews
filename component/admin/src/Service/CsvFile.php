<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

class CsvFile
{
    private $handle;
    private string $delimiter;
    public function __construct(string $path, string $delimiter = ',')
    {
        if (!in_array($delimiter, [',',';',"\t",'|'], true)) { throw new \InvalidArgumentException('Unsupported delimiter'); }
        $this->delimiter = $delimiter;
        $this->handle = fopen($path, 'rb');
        if (!$this->handle) { throw new \RuntimeException('CSV file is missing. Upload it again.'); }
        if (fread($this->handle, 3) !== "\xEF\xBB\xBF") { rewind($this->handle); }
    }
    public function read(): ?array
    {
        $row = fgetcsv($this->handle, 0, $this->delimiter, '"', '');
        if ($row === false) { return null; }
        $row = array_map(static fn($v) => $v === null ? '' : $v, $row);
        foreach ($row as $v) { if (strlen($v)>1024*1024 || preg_match('//u', $v) !== 1) { throw new \RuntimeException('CSV: требуется UTF-8; размер одной ячейки — не больше 1 MiB.'); } }
        return $row;
    }
    public function seek(int $offset): void { if (fseek($this->handle, $offset) !== 0) { throw new \RuntimeException('Cannot seek CSV'); } }
    public function position(): int { return (int)ftell($this->handle); }
    public function __destruct() { if (is_resource($this->handle)) { fclose($this->handle); } }
    public static function map(array $row, array $mapping, int $expected, bool $clearEmpty): array
    {
        if (count($row) === 1 && $row[0] === '') { return []; }
        if (count($row) !== $expected) { throw new \RuntimeException('CSV column count differs from the header'); }
        $out = [];
        foreach ($mapping as $index => $target) {
            if ($target === '') { continue; }
            if (!array_key_exists((int)$index, $row)) { throw new \RuntimeException('Invalid source column'); }
            $value = $row[(int)$index];
            if ($value === '' && !$clearEmpty) { continue; }
            $out[$target] = $value;
        }
        return $out;
    }
    public static function safeExport($value): string
    {
        $value = (string)($value ?? '');
        if (preg_match('/^-?\d+(?:\.\d+)?$/D', $value)) { return $value; }
        return preg_match('/^[\s]*[=+@-]/u', $value) ? "'".$value : $value;
    }
    public static function detect(string $path): string
    {
        $best=','; $bestScore=-1;
        foreach ([',',';',"\t",'|'] as $delimiter) {
            $csv=new self($path,$delimiter); $header=$csv->read();
            if (!$header) { continue; }
            $width=count($header); $good=0; $bad=0;
            for ($i=0;$i<8 && ($row=$csv->read())!==null;$i++) { if ($row===['']) { continue; } if (count($row)===$width) { $good++; } else { $bad++; } }
            $score=($width>1?100:0)+$good*10-$bad*20+min($width,50);
            if ($score>$bestScore) { $bestScore=$score; $best=$delimiter; }
        }
        return $best;
    }
}
