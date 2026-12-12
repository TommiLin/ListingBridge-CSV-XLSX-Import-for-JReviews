<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;
use Joomla\CMS\Language\Text;

/** Keep infrastructure details in diagnostics rather than in the import workflow. */
final class DiagnosticError
{
    public static function present(\Throwable $error,string $reference):?string
    {
        if(str_contains($error->getMessage(),'InnoDB is required'))return Text::_('COM_LISTINGBRIDGE_ERROR_ENGINE').' ['.$reference.']';
        if($error instanceof \Error||$error instanceof \PDOException||preg_match('/SQLSTATE|Unknown column|SQL syntax|server has gone away|Deadlock found|Base table or view not found/i',$error->getMessage()))return Text::_('COM_LISTINGBRIDGE_ERROR_INTERNAL').' ['.$reference.']';return null;
    }
}
