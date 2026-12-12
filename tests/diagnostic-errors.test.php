<?php
namespace Joomla\CMS\Language {class Text{public static function _($key){return $key;}}}
namespace {require __DIR__.'/../component/admin/src/Service/DiagnosticError.php';use ListingBridge\Component\Listingbridge\Administrator\Service\DiagnosticError;
foreach([new PDOException('SQLSTATE secret table'),new TypeError('internal path'),new RuntimeException('InnoDB is required: private_table')] as $error){$message=DiagnosticError::present($error,'LB-fixture');if(!$message||!str_contains($message,'LB-fixture')||str_contains($message,'secret')||str_contains($message,'private_table'))throw new RuntimeException('Infrastructure details leaked');}
if(DiagnosticError::present(new RuntimeException('Local image not found: photo.png'),'LB-fixture')!==null)throw new RuntimeException('Actionable input error hidden');echo "PASS: friendly infrastructure errors retain reference IDs and preserve actionable input errors\n";
}
