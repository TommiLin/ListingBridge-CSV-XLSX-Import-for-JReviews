<?php
defined('_JEXEC') or die;
use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use ListingBridge\Plugin\Task\Listingbridge\Extension\Cleanup;
return new class implements ServiceProviderInterface{
    public function register(Container $container){$container->set(PluginInterface::class,function(Container $container){$plugin=new Cleanup((array)PluginHelper::getPlugin('task','listingbridge'));$plugin->setApplication(Factory::getApplication());return $plugin;});}
};
