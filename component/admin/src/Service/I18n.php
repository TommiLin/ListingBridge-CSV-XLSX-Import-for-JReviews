<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;

final class I18n
{
    public static function preference(): string
    {
        return method_exists(ComponentHelper::class,'getParams')?(string)ComponentHelper::getParams('com_listingbridge')->get('ui_language','auto'):'ru-RU';
    }
    public static function language(): string
    {
        $choice=self::preference();
        if ($choice!=='auto') { return self::resolve($choice); }
        $app=Factory::getApplication();$tag=method_exists($app,'getLanguage')?$app->getLanguage()->getTag():'ru-RU';
        return self::resolve($tag);
    }
    public static function resolve(string $tag):string{$tag=strtolower($tag);return str_starts_with($tag,'uk')?'uk-UA':(str_starts_with($tag,'ru')?'ru-RU':'en-GB');}
    public static function messages(?string $language=null): array { return match($language??self::language()){'uk-UA'=>Translations::messages('uk-UA'),'ru-RU'=>Translations::messages('ru-RU'),default=>Translations::messages('en-GB')}; }
    public static function translate(string $text,?string $language=null): string
    {
        $text=strtr($text,array_flip(Translations::messages('ru-RU')));
        $messages=self::messages($language);if(isset($messages[$text]))return $messages[$text];
        // Server diagnostics concatenate stable message fragments with unmodified IDs/field values.
        return strtr($text,$messages);
    }
}
