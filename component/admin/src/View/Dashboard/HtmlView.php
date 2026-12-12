<?php
namespace ListingBridge\Component\Listingbridge\Administrator\View\Dashboard;
defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Toolbar\ToolbarHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\CMS\Language\Text;
use ListingBridge\Component\Listingbridge\Administrator\Service\UpdateStatus;
use ListingBridge\Component\Listingbridge\Administrator\Service\JoomlaUpdateLink;
use ListingBridge\Component\Listingbridge\Administrator\Service\I18n;
use ListingBridge\Component\Listingbridge\Administrator\Service\AssetVersion;

class HtmlView extends BaseHtmlView
{
    public string $updatesUrl;
    public function display($tpl = null)
    {
        if (!Factory::getApplication()->getIdentity()->authorise('core.admin')) { throw new \RuntimeException('Super User access required.', 403); }
        $this->updatesUrl=Route::_(JoomlaUpdateLink::url(),false);
        ToolbarHelper::title('ListingBridge — CSV & XLSX Import for JReviews', 'upload');
        ToolbarHelper::preferences('com_listingbridge');
        Factory::getApplication()->getLanguage()->load('com_listingbridge',JPATH_ADMINISTRATOR,I18n::language(),true);
        HTMLHelper::_('behavior.core');
        $document = Factory::getApplication()->getDocument();
        $wa = $document->getWebAssetManager();
        $assetRoot=JPATH_ROOT.'/media/com_listingbridge/';
        $wa->registerAndUseStyle('com_listingbridge.dashboard', Uri::root().'media/com_listingbridge/css/dashboard.css', ['version'=>AssetVersion::forFile($assetRoot.'css/dashboard.css')]);
        $wa->registerAndUseScript('com_listingbridge.dashboard', Uri::root().'media/com_listingbridge/js/dashboard.js', ['version'=>AssetVersion::forFile($assetRoot.'js/dashboard.js')], ['defer'=>true], ['core']);
        $document->addScriptOptions('com_listingbridge', ['requiredLabels'=>array_combine(['required','check'],array_map(static fn($key)=>Text::_('COM_LISTINGBRIDGE_REQ_'.$key),['REQUIRED','CHECK'])),'importLexicon'=>json_decode(file_get_contents(JPATH_ADMINISTRATOR.'/components/com_listingbridge/resources/ui-lexicon.json'),true,32,JSON_THROW_ON_ERROR),'installedVersion'=>UpdateStatus::VERSION,'updateLabels'=>array_combine(['checking','current','available','error','errorMessage','open'],array_map(static fn($key)=>Text::_('COM_LISTINGBRIDGE_UPDATE_'.$key),['CHECKING','CURRENT','AVAILABLE','ERROR','ERROR_MESSAGE','OPEN'])),'url'=>Route::_('index.php?option=com_listingbridge&task=api.dispatch&format=json', false), 'token'=>Session::getFormToken(),'uiLanguage'=>I18n::language(),'languagePreference'=>I18n::preference(),'translations'=>I18n::messages(),'resumeJob'=>Factory::getApplication()->getInput()->getString('rw_job','')]);
        return parent::display($tpl);
    }
}
