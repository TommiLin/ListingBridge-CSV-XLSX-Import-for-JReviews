<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

use Joomla\CMS\Factory;

/** Metadata and component/JReviews writes. Native article lifecycle runs separately. */
class Database
{
    public $driver;
    private array $columns = [];
    private array $transactionalTables = [];

    public function __construct() { $this->driver = Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class); }
    public function table(string $name): string { return $this->driver->quoteName($this->driver->getPrefix().$name); }
    public function q($value): string { return $value === null ? 'NULL' : $this->driver->quote((string)$value); }
    public function exec(string $sql): void { $start=microtime(true);try{$this->driver->setQuery($sql)->execute();}finally{DebugLog::write('db.query',['sql'=>$sql,'duration_ms'=>(int)((microtime(true)-$start)*1000)]);} }
    public function rows(string $sql): array { $start=microtime(true);try{return $this->driver->setQuery($sql)->loadAssocList() ?: [];}finally{DebugLog::write('db.query',['sql'=>$sql,'duration_ms'=>(int)((microtime(true)-$start)*1000)]);} }
    public function row(string $sql): ?array { $start=microtime(true);try{return $this->driver->setQuery($sql)->loadAssoc() ?: null;}finally{DebugLog::write('db.query',['sql'=>$sql,'duration_ms'=>(int)((microtime(true)-$start)*1000)]);} }
    public function value(string $sql) { $start=microtime(true);try{return $this->driver->setQuery($sql)->loadResult();}finally{DebugLog::write('db.query',['sql'=>$sql,'duration_ms'=>(int)((microtime(true)-$start)*1000)]);} }
    public function insert(string $table, array $data): int
    {
        $cols = array_map([$this->driver, 'quoteName'], array_keys($data));
        $this->exec('INSERT INTO '.$this->table($table).' ('.implode(',', $cols).') VALUES ('.implode(',', array_map([$this,'q'], array_values($data))).')');
        return (int)$this->driver->insertid();
    }
    public function update(string $table, array $data, string $where): void
    {
        if (!$data) { return; }
        $set = [];
        foreach ($data as $key => $value) { $set[] = $this->driver->quoteName($key).'='.$this->q($value); }
        $this->exec('UPDATE '.$this->table($table).' SET '.implode(',', $set).' WHERE '.$where);
    }
    public function columns(string $table): array
    {
        if (!isset($this->columns[$table])) {
            $this->columns[$table] = array_column($this->rows('SHOW FULL COLUMNS FROM '.$this->table($table)), null, 'Field');
        }
        return $this->columns[$table];
    }
    public function defaults(string $table): array
    {
        $out = [];
        foreach ($this->columns($table) as $key => $col) {
            if (str_contains(strtolower($col['Extra']), 'auto_increment')) { continue; }
            if ($col['Default'] !== null) { $out[$key] = $col['Default']; }
            elseif ($col['Null'] === 'YES') { $out[$key] = null; }
            elseif (preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|float|double|bit)/i', $col['Type'])) { $out[$key] = 0; }
            elseif (preg_match('/^(date|timestamp)/i', $col['Type'])) { $out[$key] = gmdate('Y-m-d H:i:s'); }
            else { $out[$key] = ''; }
        }
        return $out;
    }
    public function validate(string $table, array $data): void
    {
        $columns = $this->columns($table);
        foreach ($data as $key => $val) {
            if (!isset($columns[$key])) { throw new \RuntimeException('Unknown column: '.$key); }
            if ($val === null) { if ($columns[$key]['Null'] !== 'YES') { throw new \RuntimeException('NULL not allowed: '.$key); } continue; }
            $val = (string)$val;
            if (preg_match('//u', $val) !== 1) { throw new \RuntimeException('Invalid UTF-8: '.$key); }
            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/',$val)) { throw new \RuntimeException('Недопустимый управляющий символ: '.$key); }
            $textLimits=['tinytext'=>255,'text'=>65535,'mediumtext'=>16777215,'longtext'=>4294967295];
            $type=strtolower($columns[$key]['Type']);
            if (isset($textLimits[$type]) && strlen($val)>$textLimits[$type]) { throw new \RuntimeException('Превышен размер столбца: '.$key); }
            if (preg_match('/^(?:var)?char\((\d+)\)/i', $columns[$key]['Type'], $m) && mb_strlen($val, 'UTF-8') > (int)$m[1]) {
                throw new \RuntimeException('Value is too long: '.$key.' (max '.$m[1].')');
            }
            $collation = $columns[$key]['Collation'] ?? '';
            if ((str_starts_with($collation, 'utf8mb3_') || str_starts_with($collation, 'utf8_')) && preg_match('/[\x{10000}-\x{10FFFF}]/u', $val)) {
                throw new \RuntimeException('This database column does not support 4-byte Unicode: '.$key);
            }
        }
    }
    public function requireTransactionalTables(): void
    {
        foreach (['content','assets','jreviews_content','jreviews_fieldoptions','jreviews_listing_totals','workflow_associations','rateworkimport_jobs','rateworkimport_rows','rateworkimport_keys'] as $table) {
            $this->requireTransactionalTable($table);
        }
    }
    public function requireTransactionalTable(string $table): void
    {
        if(isset($this->transactionalTables[$table]))return;
        $row=$this->row('SHOW TABLE STATUS WHERE Name='.$this->q($this->driver->getPrefix().$table));
        if(!$row||strcasecmp($row['Engine']??'','InnoDB')!==0)throw new \RuntimeException('InnoDB is required for safe imports: '.$table);
        $this->transactionalTables[$table]=true;
    }
    public function transaction(callable $fn)
    {
        $this->driver->transactionStart();
        try { $result = $fn(); $this->driver->transactionCommit(); return $result; }
        catch (\Throwable $e) { $this->driver->transactionRollback(); throw $e; }
    }
    public function withLock(callable $fn)
    {
        $name='rateworkimport:'.substr(hash('sha256', JPATH_ROOT.'|'.$this->driver->getPrefix()),0,45);
        if ((int)$this->value('SELECT GET_LOCK('.$this->q($name).',5)')!==1) { throw new \RuntimeException('Другое задание сейчас выполняется. Повторите запрос.',409); }
        try { PurgeService::assertIdle();return $fn(); } finally { $this->value('SELECT RELEASE_LOCK('.$this->q($name).')'); }
    }
    public function completeJReviewsRow(string $table, array $values): array
    {
        if (!in_array($table,['jreviews_content','jreviews_listing_totals'],true)) { throw new \RuntimeException('Unsupported related table'); }
        $result=[];
        $known=['contentid','featured','email','ipaddress','metakey','metadesc','publish_down','listing_note','listing_id','extension'];
        foreach ($this->columns($table) as $name=>$col) {
            if (array_key_exists($name,$values)) { $result[$name]=$values[$name]; continue; }
            if (stripos($col['Extra'],'auto_increment')!==false) { continue; }
            if ($col['Default']!==null) { $result[$name]=$col['Default']; continue; }
            if ($col['Null']==='YES') { $result[$name]=null; continue; }
            if ($table==='jreviews_listing_totals') {
                $result[$name]=preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|float|double)/i',$col['Type'])?0:'';
            } elseif (in_array($name,$known,true) || str_starts_with($name,'jr_')) {
                $result[$name]=preg_match('/^(tinyint|smallint|mediumint|int|bigint|decimal|float|double)/i',$col['Type'])?0:'';
            } else { throw new \RuntimeException('У обязательного столбца нет значения по умолчанию: '.$table.'.'.$name); }
        }
        $this->validate($table,$result);
        return $result;
    }
}
