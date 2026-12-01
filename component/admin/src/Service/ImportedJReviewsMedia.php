<?php
namespace Ratework\Component\Rateworkimport\Administrator\Service;

/** Per-import naming, without modifying JReviews settings or vendor files. */
class ImportedJReviewsMedia extends \JReviews\App\Models\Media
{
    public string $rateworkFilename='';
    public string $rateworkDirectoryKey='';
    public function fillMediaFilename($mediable,$filename=null)
    {
        if($this->rateworkFilename!=='')return $this->filename=$this->rateworkFilename;
        return parent::fillMediaFilename($mediable,$filename);
    }
    public function newMediaOriginalRelPath($filename)
    {
        $path=parent::newMediaOriginalRelPath($filename);
        return preg_match('/^[a-f0-9]{64}$/D',$this->rateworkDirectoryKey)?rtrim($path,'/').'/rw-'.$this->rateworkDirectoryKey.'/':$path;
    }
    public function getMorphClass() { return (new \JReviews\App\Models\Media)->getMorphClass(); }
}
