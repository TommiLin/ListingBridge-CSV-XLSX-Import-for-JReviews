<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

use Joomla\CMS\Component\ComponentHelper;

class Catalog
{
    public const STANDARD=['id','title','introtext','fulltext','alias','catid','created_by','created','publish_up','publish_down','metakey','metadesc','state','access','language','source_key'];
    public const MEDIA=['media_jr_logo','media_jr_cover','media_jr_gallery','media_joomla_intro','media_joomla_full'];
    private Database $db;
    private array $types=[];
    public function __construct(Database $db) { $this->db=$db; }
    public function check(): void
    {
        if (!ComponentHelper::isEnabled('com_jreviews')) { throw new \RuntimeException('Компонент JReviews не установлен или отключён.'); }
        $tables=$this->db->driver->getTableList();
        foreach (['content','jreviews_content','jreviews_categories','jreviews_criteria','jreviews_fields','jreviews_groups','jreviews_fieldoptions','jreviews_listing_totals'] as $table) {
            if (!in_array($this->db->driver->getPrefix().$table,$tables,true)) { throw new \RuntimeException('Не найдена таблица '.$table.'. Проверьте установку JReviews.'); }
        }
        foreach (['contentid','featured','email','ipaddress'] as $column) { if (!isset($this->db->columns('jreviews_content')[$column])) { throw new \RuntimeException('Неподдерживаемая структура JReviews: '.$column); } }
    }
    public function categories(): array
    {
        return $this->db->rows('SELECT c.id,c.title,j.criteriaid FROM '.$this->db->table('categories').' c JOIN '.$this->db->table('jreviews_categories')." j ON j.id=c.id AND j.`option`='com_content' WHERE c.extension='com_content' AND c.published>=0 ORDER BY c.lft");
    }
    public function category(int $id): array
    {
        $category=$this->db->row('SELECT c.id,c.title,c.asset_id,j.criteriaid FROM '.$this->db->table('categories').' c JOIN '.$this->db->table('jreviews_categories')." j ON j.id=c.id AND j.`option`='com_content' WHERE c.extension='com_content' AND c.published>=0 AND c.id=".$id);
        if (!$category) { throw new \RuntimeException('Категория не подключена к JReviews: '.$id); }
        return $category;
    }
    public function resolveCategory($value,int $fallback=0,array $mapping=[]): int
    {
        $value=trim((string)$value);
        if ($value==='') { if ($fallback<1) { throw new \RuntimeException('Не указана категория в строке файла.'); } $this->category($fallback);return $fallback; }
        foreach ($mapping as $entry) { if (trim((string)$entry['source'])===$value) { $id=(int)$entry['category_id'];$this->category($id);return $id; } }
        if (ctype_digit($value)) { if ((float)$value>PHP_INT_MAX || (int)$value<1) { throw new \RuntimeException('Неверный ID категории: '.$value); }$id=(int)$value;$this->category($id);return $id; }
        $found=[];foreach ($this->categories() as $category) { if (mb_strtolower(trim($category['title']),'UTF-8')===mb_strtolower($value,'UTF-8')) { $found[]=(int)$category['id']; } }
        if (count($found)!==1) { throw new \RuntimeException('Категория не найдена или название неоднозначно: '.$value.'. Используйте ID категории Joomla.'); }
        $this->category($found[0]);return $found[0];
    }
    public function fields(int $categoryId): array
    {
        if (isset($this->types[$categoryId])) { return $this->types[$categoryId]; }
        $category=$this->category($categoryId);
        $criteria=$this->db->row('SELECT id,groupid FROM '.$this->db->table('jreviews_criteria').' WHERE id='.(int)$category['criteriaid']);
        if (!$criteria) { throw new \RuntimeException('Категория «'.$category['title'].'» (#'.$categoryId.'): тип карточки JReviews #'.(int)$category['criteriaid'].' не найден. Выберите другую категорию или исправьте её настройку в JReviews.'); }
        preg_match_all('/\d+/',(string)$criteria['groupid'],$m); $groups=array_unique(array_map('intval',$m[0]));
        $rows=$groups?$this->db->rows('SELECT f.*,g.control_field AS group_control_field,g.control_value AS group_control_value FROM '.$this->db->table('jreviews_fields').' f JOIN '.$this->db->table('jreviews_groups')." g ON g.groupid=f.groupid WHERE g.type='content' AND f.location='content' AND f.published=1 AND f.groupid IN (".implode(',',$groups).') ORDER BY f.groupid,f.ordering'):[];
        $result=[];
        foreach ($rows as $field) {
            if (!str_starts_with($field['name'],'jr_')) { continue; }
            if (!isset($this->db->columns('jreviews_content')[$field['name']])) { throw new \RuntimeException('Поле JReviews не имеет столбца значений: '.$field['name']); }
            $field['params']=json_decode($field['options'] ?: '{}',true) ?: [];
            $result[$field['name']]=$field;
        }
        return $this->types[$categoryId]=$result;
    }
    public function publicFields(int $categoryId): array
    {
        return array_values(array_map(static fn($f)=>['name'=>$f['name'],'title'=>$f['title'],'type'=>$f['type'],'required'=>(bool)$f['required'],'conditional'=>($f['control_field']!=='' || $f['group_control_field']!=='')],$this->fields($categoryId)));
    }
    /** Published JReviews fields with existing value columns; independent of category setup. */
    public function allFields(): array
    {
        $columns=$this->db->columns('jreviews_content');
        $rows=$this->db->rows('SELECT f.*,g.control_field AS group_control_field FROM '.$this->db->table('jreviews_fields').' f JOIN '.$this->db->table('jreviews_groups')." g ON g.groupid=f.groupid WHERE g.type='content' AND f.location='content' AND f.published=1 ORDER BY f.ordering,f.fieldid");
        $result=[];
        foreach ($rows as $field) {
            $name=$field['name'];
            if (!str_starts_with($name,'jr_') || !isset($columns[$name])) { continue; }
            $result[]=['name'=>$name,'title'=>$field['title'],'type'=>$field['type'],'required'=>false,'conditional'=>($field['control_field']!=='' || $field['group_control_field']!==''),'table'=>'#__jreviews_content','column'=>$name,'db_type'=>$columns[$name]['Type']];
        }
        return $result;
    }
}
