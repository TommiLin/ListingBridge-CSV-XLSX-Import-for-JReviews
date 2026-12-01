<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

use Joomla\CMS\Factory;

class PrivateFiles
{
    public static function path(string $jobId, string $extension): string
    {
        if (!preg_match('/^[a-f0-9]{32}$/D',$jobId) || !preg_match('/^[a-z.]+$/D',$extension)) { throw new \RuntimeException('Неверный идентификатор файла.'); }
        $secret=(string)Factory::getApplication()->get('secret');
        $dir=rtrim(sys_get_temp_dir(),'/\\').'/ratework-import-'.substr(hash('sha256',JPATH_ROOT.$secret),0,24);
        if (!is_dir($dir) && !mkdir($dir,0700,true) && !is_dir($dir)) { throw new \RuntimeException('Недоступен временный каталог сервера.'); }
        if (is_link($dir)) { throw new \RuntimeException('Недопустимый временный каталог.'); }
        return $dir.'/'.$jobId.'.'.$extension;
    }
}
