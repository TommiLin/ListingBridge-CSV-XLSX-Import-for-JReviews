from pathlib import Path
from zipfile import ZipFile, ZIP_DEFLATED
import hashlib, re, xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parents[1]
OUT=ROOT/'dist'
OUT.mkdir(exist_ok=True)
REPO='TommiLin/ListingBridge-CSV-XLSX-Import-for-JReviews'
versions=set()
for source,element,asset in [('component','com_listingbridge','listingbridge'),('tests-component','com_listingbridgetests','listingbridgetests')]:
    base=ROOT/source
    manifest=ET.parse(base/(element+'.xml')).getroot()
    version=manifest.findtext('version')
    if not re.fullmatch(r'\d+\.\d+\.\d+',version): raise ValueError('Stable semantic version required')
    versions.add(version)
    url=f'https://github.com/{REPO}/releases/latest/download/{asset}.xml'
    assert manifest.findtext('updateservers/server')==url
    filename=f'{asset}-{version}.zip'
    package=OUT/filename
    with ZipFile(package,'w',ZIP_DEFLATED) as z:
        for file in sorted(base.rglob('*')):
            if file.is_file() and file.name not in ('cli.php','cli-bootstrap.php') and not any(part in ['_storage','tmp','__pycache__'] for part in file.relative_to(base).parts):
                z.write(file,file.relative_to(base).as_posix())
    checksum=hashlib.sha256(package.read_bytes()).hexdigest()
    updates=ET.Element('updates'); update=ET.SubElement(updates,'update')
    for key,value in [('name', 'ListingBridge — CSV & XLSX Import for JReviews' if asset=='listingbridge' else 'ListingBridge Tests'),('description','Stable release'),('element',element),('type','component'),('client','administrator'),('version',version),('infourl',f'https://github.com/{REPO}/releases/tag/v{version}')]: ET.SubElement(update,key).text=value
    downloads=ET.SubElement(update,'downloads')
    ET.SubElement(downloads,'downloadurl',{'type':'full','format':'zip'}).text=f'https://github.com/{REPO}/releases/download/v{version}/{filename}'
    ET.SubElement(update,'tags').append(ET.Element('tag'));update.find('tags/tag').text='stable'
    ET.SubElement(update,'targetplatform',{'name':'joomla','version':r'(5|6)\..*'})
    ET.SubElement(update,'php_minimum').text='8.1.0'
    ET.SubElement(update,'sha256').text=checksum
    ET.indent(updates)
    ET.ElementTree(updates).write(OUT/(asset+'.xml'),encoding='utf-8',xml_declaration=True)
    (OUT/(filename+'.sha256')).write_text(checksum+'  '+filename+'\n',encoding='utf-8')
if len(versions)!=1:raise ValueError('Release component versions must match')
print('Built stable release '+versions.pop())

# Old installations receive a bridge package; new installations use com_listingbridge.
import copy
version=ET.parse(ROOT/'component/com_listingbridge.xml').getroot().findtext('version')
bridge=OUT/f'listingbridge-legacy-update-{version}.zip'
with ZipFile(bridge,'w',ZIP_DEFLATED) as package:
    for base,prefix in [(ROOT/'legacy-update',''),(ROOT/'component','listingbridge/')]:
        for file in sorted(base.rglob('*')):
            if file.is_file() and not any(part in ['_storage','tmp','__pycache__'] for part in file.relative_to(base).parts):package.write(file,prefix+file.relative_to(base).as_posix())
digest=hashlib.sha256(bridge.read_bytes()).hexdigest()
(OUT/(bridge.name+'.sha256')).write_text(digest+'  '+bridge.name+'\n',encoding='utf-8')
feed=ET.parse(OUT/'listingbridge.xml');legacy=copy.deepcopy(feed.getroot().find('update'))
legacy.find('element').text='com_rateworkimport'
legacy.find('downloads/downloadurl').text=f'https://github.com/{REPO}/releases/download/v{version}/{bridge.name}'
legacy.find('sha256').text=digest
feed.getroot().append(legacy);ET.indent(feed.getroot());feed.write(OUT/'listingbridge.xml',encoding='utf-8',xml_declaration=True)
