<?php
defined('_JEXEC') or die;

class Com_RateworkimportInstallerScript
{
    public function preflight($type, $parent): bool
    {
        if ($type === 'uninstall') { return true; }
        if (PHP_VERSION_ID < 80100 || PHP_INT_SIZE<8 || !defined('JVERSION') || version_compare(JVERSION, '5.0', '<') || version_compare(JVERSION, '7.0', '>=')) {
            throw new \RuntimeException('ListingBridge — CSV & XLSX Import for JReviews 1.0.5 requires Joomla 5 or 6 and PHP 8.1+.');
        }
        if (!extension_loaded('mbstring')) { throw new \RuntimeException('PHP mbstring is required.'); }
        $db = \Joomla\CMS\Factory::getContainer()->get(\Joomla\Database\DatabaseInterface::class);
        if ($db->getServerType() !== 'mysql') { throw new \RuntimeException('This release supports MySQL/MariaDB only.'); }
        return true;
    }
}
