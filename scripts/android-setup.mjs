import { existsSync, readFileSync, writeFileSync, copyFileSync, mkdirSync } from 'node:fs';
import { spawnSync } from 'node:child_process';
import { resolve } from 'node:path';

if (!existsSync('android/app/src/main/AndroidManifest.xml')) {
    const cli = resolve('node_modules/@capacitor/cli/bin/capacitor');
    const result = spawnSync(process.execPath,[cli,'add','android'],{stdio:'inherit'});
    if (result.error || result.status !== 0) process.exit(result.status || 1);
}

const root = 'android/app/src/main';
const dest = root + '/java/id/al/musaadah/akidah';
mkdirSync(dest,{recursive:true});
for (const name of ['MainActivity.java','LocalSchoolPlugin.java','OfflinePdfActivity.java','ImportedMaterials.java']) {
    copyFileSync('frontend/android-template/' + name,dest + '/' + name);
}
mkdirSync(root + '/res/drawable',{recursive:true});
copyFileSync('frontend/android-template/akidah_launcher.xml',root + '/res/drawable/akidah_launcher.xml');
const manifestPath = root + '/AndroidManifest.xml';
let manifest = readFileSync(manifestPath,'utf8');
for (const [key,value] of Object.entries({usesCleartextTraffic:'true',allowBackup:'false',icon:'@drawable/akidah_launcher',roundIcon:'@drawable/akidah_launcher'})) {
    const attribute = new RegExp('android:' + key + '="[^"]*"');
    manifest = attribute.test(manifest) ? manifest.replace(attribute,'android:' + key + '="' + value + '"')
        : manifest.replace('<application','<application android:' + key + '="' + value + '"');
}
if (!manifest.includes('android:name=".OfflinePdfActivity"')) {
    manifest = manifest.replace('</application>','    <activity android:name=".OfflinePdfActivity" android:exported="false" />\n    </application>');
}
if (!manifest.includes('android.permission.ACCESS_NETWORK_STATE')) {
    manifest = manifest.replace('</manifest>','    <uses-permission android:name="android.permission.ACCESS_NETWORK_STATE" />\n</manifest>');
}
writeFileSync(manifestPath,manifest);
