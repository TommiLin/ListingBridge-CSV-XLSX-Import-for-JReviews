<?php
namespace Joomla\CMS\Component {class ComponentHelper{public static string $choice='auto';public static function getParams($name){return new class{public function get($key,$default){return ComponentHelper::$choice;}};}}}
namespace Joomla\CMS {class Factory{public static string $tag='uk-UA';public static function getApplication(){return new class{public function getLanguage(){return new class{public function getTag(){return Factory::$tag;}};}};}}}
namespace {
require __DIR__.'/../component/admin/src/Service/Translations.php';require __DIR__.'/../component/admin/src/Service/I18n.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\{I18n,Translations};
function verifyLanguage($ok,$message){if(!$ok)throw new \RuntimeException($message);}
verifyLanguage(I18n::language()==='uk-UA','Auto follows Ukrainian Joomla');
foreach(['uk-UA'=>'uk-UA','uk-ua'=>'uk-UA','ru-RU'=>'ru-RU','en-GB'=>'en-GB','de-DE'=>'en-GB'] as $tag=>$expected){\Joomla\CMS\Component\ComponentHelper::$choice=$tag;verifyLanguage(I18n::language()===$expected,'Language choice '.$tag);}
verifyLanguage(array_keys(Translations::messages('en-GB'))===array_keys(Translations::messages('uk-UA')),'Ukrainian dynamic catalog covers every English key');
foreach(Translations::messages('en-GB') as $key=>$value){preg_match_all('/\{\d+\}/',$value,$en);preg_match_all('/\{\d+\}/',Translations::messages('uk-UA')[$key],$uk);sort($en[0]);sort($uk[0]);verifyLanguage($en[0]===$uk[0],'Dynamic placeholders: '.$key);verifyLanguage(Translations::messages('uk-UA')[$key]!==''&&!str_contains(Translations::messages('uk-UA')[$key],"\u{FFFD}"),'Valid Ukrainian text');}
verifyLanguage(I18n::translate('Article title','uk-UA')==='Назва матеріалу','Ukrainian server message');verifyLanguage(I18n::translate('Article title','en-GB')==='Article title','English preserved');verifyLanguage(I18n::translate('Article title','ru-RU')==='Название материала','Russian preserved');
verifyLanguage(I18n::translate('Invalid website URL: jr_website','uk-UA')==='Неправильний URL вебсайту: jr_website','Diagnostic fragments preserve field identifiers');
$base=dirname(__DIR__).'/component/admin/language/';$en=parse_ini_file($base.'en-GB/com_listingbridge.ini',false,INI_SCANNER_RAW);$uk=parse_ini_file($base.'uk-UA/com_listingbridge.ini',false,INI_SCANNER_RAW);verifyLanguage(is_array($en)&&is_array($uk),'INI syntax');
foreach($en as $key=>$value){verifyLanguage(isset($uk[$key]),'Missing template key '.$key);preg_match_all('/\{\d+\}/',$value,$a);preg_match_all('/\{\d+\}/',$uk[$key],$b);sort($a[0]);sort($b[0]);verifyLanguage($a[0]===$b[0],'Template placeholders '.$key);verifyLanguage(!str_contains($uk[$key],"\u{FFFD}"),'Damaged template text '.$key);}
verifyLanguage($uk['COM_LISTINGBRIDGE_UI_1']==='Усього','Ukrainian metrics');verifyLanguage($uk['COM_LISTINGBRIDGE_OWN_SETTINGS']==='Налаштування','Ukrainian settings');
$tpl=file_get_contents(dirname(__DIR__).'/component/admin/tmpl/dashboard/default.php');verifyLanguage(str_contains($tpl,'value="uk-UA"'),'Ukrainian selector');verifyLanguage(str_contains($tpl,'class="lb-settings-icon"')&&!str_contains($tpl,'⚙'),'Vector settings icon');
echo 'PASS: Ukrainian auto/explicit selection, '.count(Translations::messages('uk-UA')).' dynamic messages, template coverage, placeholders, UTF-8 and vector icon; RU/EN preserved'.PHP_EOL;
}
