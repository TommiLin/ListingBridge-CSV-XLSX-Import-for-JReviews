<?php
namespace ListingBridge\Component\Listingbridgetests\Administrator\View\Dashboard;
defined('_JEXEC') or die;
use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;
use ListingBridge\Component\Listingbridgetests\Administrator\Testing\Suite;
class HtmlView extends BaseHtmlView
{
    public function display($tpl=null)
    {
        $app=Factory::getApplication();
        if (!$app->getIdentity()->authorise('core.admin'))throw new \RuntimeException('Super User access required',403);
        ToolbarHelper::title('ListingBridge Tests','check');
        HTMLHelper::_('behavior.core');$document=$app->getDocument();$wa=$document->getWebAssetManager();
        $wa->registerAndUseStyle('listingbridgetests.ui',Uri::root().'media/com_listingbridgetests/css/tests.css',['version'=>'1.0.12']);
        $wa->registerAndUseScript('listingbridgetests.ui',Uri::root().'media/com_listingbridgetests/js/tests.js',['version'=>'1.0.12'],['defer'=>true],['core']);
        $titles=['Installed'=>'Installation','CSV'=>'CSV: reading and export','Mapping'=>'Field mapping','Options'=>'List options','XML'=>'XML: validation and restrictions','XLSX'=>'XLSX: cells and archives','Private'=>'Temporary files','Media'=>'Media','Result'=>'Result filters','Settings'=>'Settings, retention and storage','Release'=>'Release and updates'];
        $groups=[];foreach(Suite::catalog() as $test){$key=$test['group'];$groups[$key]??=['id'=>$key,'title'=>$titles[$key]??$key,'tests'=>[]];$groups[$key]['tests'][]=['id'=>$test['id'],'title'=>$test['title'],'desc'=>'Exercises a service from the installed ListingBridge component.'];}
        $installed=is_file(JPATH_ADMINISTRATOR.'/components/com_listingbridge/src/Service/CsvFile.php');
        $env=[['title'=>'System','rows'=>[['Joomla',JVERSION,'ok'],['PHP',PHP_VERSION,PHP_VERSION_ID>=80100?'ok':'warn'],['ListingBridge',$installed?'Installed':'Not installed',$installed?'ok':'warn']]],['title'=>'PHP extensions','rows'=>array_map(static fn($e)=>[$e,extension_loaded($e)?'Available':'Unavailable',extension_loaded($e)?'ok':'warn'],['mbstring','zip','SimpleXML'])],['title'=>'Test runner','rows'=>[['Test tool version','1.0.12','ok'],['Tests',count(Suite::catalog()),'ok'],['Data handling','No database writes; temporary files are removed','ok']]]];
        $document->addScriptOptions('com_listingbridgetests',['tool'=>'1.0.12','groups'=>array_values($groups),'env'=>$env,'runUrl'=>Route::_('index.php?option=com_listingbridgetests&task=tests.run&format=json',false),'token'=>Session::getFormToken()]);
        return parent::display($tpl);
    }
}
