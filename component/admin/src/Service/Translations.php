<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
/** Locale data is stored separately from English-only implementation code. */
final class Translations
{
    private static array $catalogs=[];
    public static function messages(string $locale):array
    {
        if(!in_array($locale,['en-GB','ru-RU','uk-UA'],true))$locale='en-GB';
        return self::$catalogs[$locale]??=json_decode(file_get_contents(dirname(__DIR__,2).'/resources/messages.'.$locale.'.json'),true,32,JSON_THROW_ON_ERROR);
    }
}
