<?php
namespace Joomla\CMS\Language {class Text {public static array $strings=[];public static function _($key){return self::$strings[$key]??$key;}}}
namespace {
define('_JEXEC',1);\Joomla\CMS\Language\Text::$strings=parse_ini_file(dirname(__DIR__,2).'/component/admin/language/en-GB/com_rateworkimport.ini',false,INI_SCANNER_RAW);
require dirname(__DIR__,2).'/component/admin/src/Service/JoomlaUpdateLink.php';
$view=new class {public string $updatesUrl;};$view->updatesUrl=\Ratework\Component\Rateworkimport\Administrator\Service\JoomlaUpdateLink::url(10421);
ob_start();(function(){include dirname(__DIR__,2).'/component/admin/tmpl/dashboard/default.php';})->call($view);$html=ob_get_clean();file_put_contents(getenv('LB_BROWSER_FIXTURES').'/progress-view.html',str_replace('id="ratework-import-root"','id="ratework-import-preview"',$html));
require dirname(__DIR__,2).'/component/admin/src/Service/Translations.php';file_put_contents(getenv('LB_BROWSER_FIXTURES').'/progress-options.json',json_encode(['installedVersion'=>'1.0.7','updateLabels'=>array_combine(['checking','current','available','error','errorMessage','open'],array_map(static fn($key)=>\Joomla\CMS\Language\Text::_('COM_RATEWORKIMPORT_UPDATE_'.$key),['CHECKING','CURRENT','AVAILABLE','ERROR','ERROR_MESSAGE','OPEN'])),'token'=>'csrf','url'=>'/api','translations'=>\Ratework\Component\Rateworkimport\Administrator\Service\Translations::EN],JSON_HEX_TAG|JSON_UNESCAPED_SLASHES));
echo 'Rendered real importer template and English translations.'.PHP_EOL;
}
