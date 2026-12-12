<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** A pending mapping decision, rather than invalid input or an import failure. */
class ActionRequired extends \RuntimeException
{
    public function __construct(string $message,public array $issues=[],public array $context=[]){parent::__construct($message);}
}
