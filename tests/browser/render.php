<?php
namespace Joomla\CMS\Language {class Text {public static array $strings=[];public static function _($key){return self::$strings[$key]??$key;}}}
namespace {
define('_JEXEC',1);$locale=getenv('LB_BROWSER_LANGUAGE')==='uk-UA'?'uk-UA':'en-GB';$prefix=$locale==='uk-UA'?'uk':'progress';\Joomla\CMS\Language\Text::$strings=parse_ini_file(dirname(__DIR__,2).'/component/admin/language/'.$locale.'/com_listingbridge.ini',false,INI_SCANNER_RAW);
require dirname(__DIR__,2).'/component/admin/src/Service/JoomlaUpdateLink.php';
$view=new class {public string $updatesUrl;};$view->updatesUrl=\ListingBridge\Component\Listingbridge\Administrator\Service\JoomlaUpdateLink::url(10421);
ob_start();(function(){include dirname(__DIR__,2).'/component/admin/tmpl/dashboard/default.php';})->call($view);$html=ob_get_clean();file_put_contents(getenv('LB_BROWSER_FIXTURES').'/'.$prefix.'-view.html',str_replace('id="listingbridge-import-root"','id="listingbridge-import-preview"',$html));
require dirname(__DIR__,2).'/component/admin/src/Service/Translations.php';file_put_contents(getenv('LB_BROWSER_FIXTURES').'/'.$prefix.'-options.json',json_encode(['importLexicon'=>json_decode(file_get_contents(dirname(__DIR__,2).'/component/admin/resources/ui-lexicon.json'),true,32,JSON_THROW_ON_ERROR),'installedVersion'=>'1.0.8','updateLabels'=>array_combine(['checking','current','available','error','errorMessage','open'],array_map(static fn($key)=>\Joomla\CMS\Language\Text::_('COM_LISTINGBRIDGE_UPDATE_'.$key),['CHECKING','CURRENT','AVAILABLE','ERROR','ERROR_MESSAGE','OPEN'])),'uiLanguage'=>$locale,'languagePreference'=>$locale,'token'=>'csrf','url'=>'/api','translations'=>$locale==='uk-UA'?\ListingBridge\Component\Listingbridge\Administrator\Service\Translations::messages('uk-UA'):\ListingBridge\Component\Listingbridge\Administrator\Service\Translations::messages('en-GB')],JSON_HEX_TAG|JSON_UNESCAPED_SLASHES));
echo 'Rendered real importer template and English translations.'.PHP_EOL;
}
