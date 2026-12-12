<?php
namespace Joomla\CMS {class Factory{public static string $secret='test-site-secret-with-entropy';public static function getApplication(){return new class{public function get($key){return Factory::$secret;}};}}}
namespace {
require __DIR__.'/../component/admin/src/Service/EncryptedFiles.php';
use ListingBridge\Component\Listingbridge\Administrator\Service\EncryptedFiles;
function cryptCheck($value,$message){if(!$value)throw new RuntimeException($message);}
$root=sys_get_temp_dir().'/listingbridge-crypto-'.bin2hex(random_bytes(8));mkdir($root,0700);$raw=$root.'/source.csv';$text=str_repeat('private source,with values'."\n",10000);$working='';
try{
 EncryptedFiles::configure($root,true);$working=EncryptedFiles::file($raw);cryptCheck(!is_file($working),'Absent encrypted source remains absent');file_put_contents($working,$text);EncryptedFiles::flush();$cipher=file_get_contents($raw);cryptCheck(str_starts_with($cipher,'LBCRYPT1')&&!str_contains($cipher,'private source'),'Stored data is encrypted');EncryptedFiles::release();cryptCheck(!is_file($working),'Temporary plaintext removed after request');
 EncryptedFiles::configure($root,true);$working=EncryptedFiles::file($raw);cryptCheck(file_get_contents($working)===$text,'Multiple chunks decrypt exactly');EncryptedFiles::release();cryptCheck(file_get_contents($raw)===$cipher,'Read-only access does not rewrite ciphertext');
 EncryptedFiles::configure($root,true);$working=EncryptedFiles::file($raw);file_put_contents($working,'extra',FILE_APPEND);EncryptedFiles::release();EncryptedFiles::configure($root,true);cryptCheck(file_get_contents(EncryptedFiles::file($raw))===$text.'extra','Append survives independent requests');EncryptedFiles::release();
 $good=file_get_contents($raw);$bad=$good;$bad[80]=chr(ord($bad[80])^1);file_put_contents($raw,$bad);try{EncryptedFiles::file($raw);throw new LogicException('Tampering accepted');}catch(RuntimeException $expected){}EncryptedFiles::release();
 file_put_contents($raw,substr($good,0,-8));try{EncryptedFiles::file($raw);throw new LogicException('Truncation accepted');}catch(RuntimeException $expected){}EncryptedFiles::release();
 file_put_contents($raw,$good);\Joomla\CMS\Factory::$secret='wrong-secret';try{EncryptedFiles::file($raw);throw new LogicException('Wrong site secret accepted');}catch(RuntimeException $expected){}EncryptedFiles::release();\Joomla\CMS\Factory::$secret='test-site-secret-with-entropy';
 EncryptedFiles::configure($root,false);cryptCheck(file_get_contents(EncryptedFiles::file($raw))===$text.'extra','Disabling encryption can read existing ciphertext');EncryptedFiles::release();cryptCheck(file_get_contents($raw)===$text.'extra','Explicit decryption converts storage');
 EncryptedFiles::configure($root,true);EncryptedFiles::file($raw);EncryptedFiles::remove($raw);EncryptedFiles::release();cryptCheck(!is_file($raw),'Deleted encrypted data is not recreated by flush');
 echo "PASS: authenticated streaming storage, multi-chunk round trip, append, no plaintext at rest, temporary cleanup, tamper/truncation/wrong-key refusal, explicit decryption and deletion\n";
}finally{EncryptedFiles::release();foreach(glob($root.'/*') as $file)if(is_file($file))unlink($file);rmdir($root);}
}
