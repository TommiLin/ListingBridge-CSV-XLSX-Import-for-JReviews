<?php
defined('_JEXEC') or die;
/** The legacy update channel installs the renamed component with Joomla's installer. */
class Com_RateworkimportInstallerScript
{
    public function postflight($type,$parent):bool
    {
        if($type==='uninstall')return true;
        $installer=new \Joomla\CMS\Installer\Installer;
        $installer->setDatabase(\Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class));
        if(!$installer->install($parent->getParent()->getPath('source').'/listingbridge'))throw new \RuntimeException('ListingBridge migration failed. Existing job data was preserved; retry the installation.');
        return true;
    }
}
