<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

use Joomla\CMS\Filter\OutputFilter;

class MediaNamer
{
    public static function baseName(string $mode,string $url,string $title,string $identity): string
    {
        if($mode==='numeric') {
            // A stable 128-bit numeric identifier; no floating point or optional extensions.
            $digits='0';foreach(str_split(substr($identity,0,32)) as $hex){$carry=hexdec($hex);$out='';for($i=strlen($digits)-1;$i>=0;$i--){$n=(int)$digits[$i]*16+$carry;$out=(string)($n%10).$out;$carry=intdiv($n,10);}while($carry){$out=(string)($carry%10).$out;$carry=intdiv($carry,10);}$digits=ltrim($out,'0')?:'0';}return $digits;
        }
        if($mode==='title')$name=OutputFilter::stringURLSafe(trim(strip_tags($title)));
        else {$path=rawurldecode((string)(parse_url($url,PHP_URL_PATH)??''));$name=pathinfo(basename(str_replace('\\','/',$path)),PATHINFO_FILENAME);}
        $name=preg_replace('/[\p{C}<>:"\/\\\\|?*]+/u','-',$name);
        $name=preg_replace('/\.(?:php\d?|phtml|phar|cgi|pl|asp|aspx|jsp)(?=[.\-]|$)/iu','-',$name);
        $name=trim(mb_strcut($name??'',0,120,'UTF-8')," .\t\r\n");
        if($name===''||$name==='.'||$name==='..')$name='image';
        if(preg_match('/^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)/i',$name))$name='image-'.$name;
        return $name;
    }
}
