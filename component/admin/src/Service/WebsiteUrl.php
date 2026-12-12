<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Website links accept common underscore subdomains; media download rules stay strict. */
final class WebsiteUrl
{
    public static function valid(string $value):bool
    {
        if($value===''||strlen($value)>8192||preg_match('/[\x00-\x20\x7f\\\\]/',$value))return false;
        if(preg_match('~^[a-z][a-z0-9+.-]*://~i',$value)&&!preg_match('~^https?://~i',$value))return false;
        $url=preg_match('~^https?://~i',$value)?$value:'https://'.$value;
        try{$parts=parse_url($url);}catch(\ValueError $error){return false;}
        if(!$parts||!in_array(strtolower($parts['scheme']??''),['http','https'],true)||empty($parts['host'])||isset($parts['user'])||isset($parts['pass']))return false;
        $host=$parts['host'];$surrogate=$host;
        if(str_contains($host,'_')){
            $labels=explode('.',$host);if(count($labels)<3||str_contains(implode('.',array_slice($labels,-2)),'_'))return false;
            foreach($labels as $label)if($label===''||!preg_match('/^[a-z0-9_-]{1,63}$/iD',$label))return false;
            $surrogate=str_replace('_','a',$host);
        }
        // Encode Unicode components for validation only; keep stored links unchanged.
        foreach(['path','query','fragment'] as $key)if(isset($parts[$key])){
            $encoded=preg_replace_callback('/[^\x00-\x7f]+/u',static fn($match)=>rawurlencode($match[0]),$parts[$key]);
            if($encoded===null)return false;$parts[$key]=$encoded;
        }
        $check=$parts['scheme'].'://'.$surrogate.(isset($parts['port'])?':'.$parts['port']:'').($parts['path']??'').(isset($parts['query'])?'?'.$parts['query']:'').(isset($parts['fragment'])?'#'.$parts['fragment']:'');
        return filter_var($check,FILTER_VALIDATE_URL)!==false;
    }
}
