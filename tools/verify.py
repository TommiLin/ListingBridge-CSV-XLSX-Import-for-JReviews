from pathlib import Path
import xml.etree.ElementTree as ET, zipfile, hashlib
root=Path(__file__).resolve().parents[1];dist=root/'dist';checked=0
VERSION=ET.parse(root/'component/com_listingbridge.xml').getroot().findtext('version')  # single source of truth for the release version
assert len(list(dist.iterdir()))==8
for feed in ['listingbridge','listingbridgetests']:
 for update in ET.parse(dist/(feed+'.xml')).getroot().findall('update'):
  package=dist/Path(update.findtext('downloads/downloadurl')).name
  digest=hashlib.sha256(package.read_bytes()).hexdigest()
  assert digest==update.findtext('sha256')
  assert (dist/(package.name+'.sha256')).read_text().split()[0]==digest
  with zipfile.ZipFile(package) as archive:
   assert not archive.testzip()
   names=archive.namelist()
   assert not any(n.startswith('/') or '..' in Path(n).parts or '_storage' in Path(n).parts or 'tmp' in Path(n).parts for n in names)
   manifest=ET.fromstring(archive.read(update.findtext('element')+'.xml'))
   assert manifest.findtext('version')==update.findtext('version')==VERSION
   if update.findtext('element')=='com_rateworkimport':
    embedded=ET.fromstring(archive.read('listingbridge/com_listingbridge.xml'))
    assert embedded.findtext('version')==VERSION
    assert archive.read('listingbridge/admin/src/Service/EncryptedFiles.php')
   else:
    assert manifest.findtext('updateservers/server').endswith('/'+feed+'.xml')
    for entry in manifest.findall('administration/files/*'):
     path='admin/'+entry.text
     assert path in names or any(n.startswith(path+'/') for n in names),path
  checked+=1
assert checked==3
print('PASS: 8 release assets; main, tests and migration bridge ZIPs; all feed entries, manifest paths and SHA-256 checksums')
