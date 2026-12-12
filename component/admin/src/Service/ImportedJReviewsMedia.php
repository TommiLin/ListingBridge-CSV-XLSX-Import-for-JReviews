<?php
namespace ListingBridge\Component\Listingbridge\Administrator\Service;

/** Per-import naming, without modifying JReviews settings or vendor files. */
class ImportedJReviewsMedia extends \JReviews\App\Models\Media
{
    public string $listingBridgeFilename='';
    public string $listingBridgeDirectoryKey='';
    public function fillMediaFilename($mediable,$filename=null)
    {
        if($this->listingBridgeFilename!=='')return $this->filename=$this->listingBridgeFilename;
        return parent::fillMediaFilename($mediable,$filename);
    }
    public function newMediaOriginalRelPath($filename)
    {
        $path=parent::newMediaOriginalRelPath($filename);
        return preg_match('/^[a-f0-9]{64}$/D',$this->listingBridgeDirectoryKey)?rtrim($path,'/').'/lb-'.$this->listingBridgeDirectoryKey.'/':$path;
    }
    public function getMorphClass() { return (new \JReviews\App\Models\Media)->getMorphClass(); }
}
