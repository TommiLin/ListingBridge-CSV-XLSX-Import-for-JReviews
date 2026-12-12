<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
/** Multilingual import-value recognition data, independent from interface messages. */
final class ImportLexicon
{
    private static ?array $patterns=null;
    public static function get(string $key):string{self::$patterns??=json_decode(file_get_contents(dirname(__DIR__,2).'/resources/import-lexicon.json'),true,32,JSON_THROW_ON_ERROR);return self::$patterns[$key];}
}
