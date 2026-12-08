<?php
namespace Ratework\Component\Rateworkimport\Administrator\View\Dashboard;
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;
use Ratework\Component\Rateworkimport\Administrator\Service\UpdateStatus;
use Ratework\Component\Rateworkimport\Administrator\Service\JoomlaUpdateLink;
use Ratework\Component\Rateworkimport\Administrator\Service\I18n;
use Ratework\Component\Rateworkimport\Administrator\Service\AssetVersion;

class HtmlView extends BaseHtmlView
{
    public string $updatesUrl;
    public function display($tpl = null)
    {
        if (!Factory::getApplication()->getIdentity()->authorise('core.admin')) { throw new \RuntimeException('Super User access required.', 403); }
        $this->updatesUrl=Route::_(JoomlaUpdateLink::url(),false);
        ToolbarHelper::title('ListingBridge — CSV & XLSX Import for JReviews', 'upload');
        ToolbarHelper::preferences('com_rateworkimport');
        Factory::getApplication()->getLanguage()->load('com_rateworkimport',JPATH_ADMINISTRATOR,I18n::language(),true);
        HTMLHelper::_('behavior.core');
        $document = Factory::getApplication()->getDocument();
        $wa = $document->getWebAssetManager();
        $assetRoot=JPATH_ROOT.'/media/com_rateworkimport/';
        $wa->registerAndUseStyle('com_rateworkimport.dashboard', Uri::root().'media/com_rateworkimport/css/dashboard.css', ['version'=>AssetVersion::forFile($assetRoot.'css/dashboard.css')]);
        $wa->registerAndUseScript('com_rateworkimport.dashboard', Uri::root().'media/com_rateworkimport/js/dashboard.js', ['version'=>AssetVersion::forFile($assetRoot.'js/dashboard.js')], ['defer'=>true], ['core']);
        $document->addScriptOptions('com_rateworkimport', ['installedVersion'=>UpdateStatus::VERSION,'updateLabels'=>array_combine(['checking','current','available','error','errorMessage','open'],array_map(static fn($key)=>Text::_('COM_RATEWORKIMPORT_UPDATE_'.$key),['CHECKING','CURRENT','AVAILABLE','ERROR','ERROR_MESSAGE','OPEN'])),'url'=>Route::_('index.php?option=com_rateworkimport&task=api.dispatch&format=json', false), 'token'=>Session::getFormToken(),'uiLanguage'=>I18n::language(),'languagePreference'=>I18n::preference(),'translations'=>I18n::language()!=='ru-RU'?I18n::messages():[],'resumeJob'=>Factory::getApplication()->getInput()->getString('rw_job','')]);
        return parent::display($tpl);
    }
}
