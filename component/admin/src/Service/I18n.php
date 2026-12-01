<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;

final class I18n
{
    public static function preference(): string
    {
        return method_exists(ComponentHelper::class,'getParams')?(string)ComponentHelper::getParams('com_rateworkimport')->get('ui_language','auto'):'ru-RU';
    }
    public static function language(): string
    {
        $choice=self::preference();
        if ($choice!=='auto') { return str_starts_with($choice,'ru')?'ru-RU':'en-GB'; }
        $app=Factory::getApplication();$tag=method_exists($app,'getLanguage')?$app->getLanguage()->getTag():'ru-RU';
        return str_starts_with(strtolower($tag),'ru')?'ru-RU':'en-GB';
    }
    public static function messages(): array { return Translations::EN; }
    public static function translate(string $text,?string $language=null): string
    {
        if (($language??self::language())!=='en-GB') { return $text; }
        $messages=self::messages();if(isset($messages[$text]))return $messages[$text];
        // Server diagnostics concatenate stable message fragments with unmodified IDs/field values.
        return strtr($text,$messages);
    }
}
