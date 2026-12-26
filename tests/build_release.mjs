import {createHash} from 'node:crypto';
import {readdir,readFile,stat,writeFile} from 'node:fs/promises';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const metadata=JSON.parse(await readFile(path.join(root,'version.json'),'utf8'));
const version=metadata.version;

const sqlParts=['sql/schema.sql','sql/seeds.sql','sql/content_pack_core_3_0_0.sql','sql/content_pack_dowr_3_0_0.sql','sql/content_pack_media_3_3_0.sql','sql/content_pack_extra_3_3_0.sql'];
const sql=[];
sql.push(`-- Online Party Games ${version} — generated canonical install\n-- Sources: ${sqlParts.join(', ')}\n`);
for(const relative of sqlParts)sql.push((await readFile(path.join(root,relative),'utf8')).trimEnd()+'\n');
await writeFile(path.join(root,'sql/install.sql'),sql.join('\n'),'utf8');

const files=[];
async function walk(directory){
  for(const entry of await readdir(directory,{withFileTypes:true})){
    if(entry.name==='.git')continue;
    const absolute=path.join(directory,entry.name);
    const relative=path.relative(root,absolute).split(path.sep).join('/');
    if(entry.isSymbolicLink())throw new Error(`Symlink is not allowed: ${relative}`);
    if(entry.isDirectory()){await walk(absolute);continue;}
    if(relative==='build-manifest.json')continue;
    if(relative==='config/local.php'||relative==='.env'||relative.startsWith('.env.')||(relative.startsWith('storage/')&&relative!=='storage/.htaccess')||(relative.startsWith('uploads/')&&relative!=='uploads/.htaccess')){
      throw new Error(`Private file cannot enter release: ${relative}`);
    }
    const data=await readFile(absolute);const info=await stat(absolute);
    files.push({path:relative,size:info.size,sha256:createHash('sha256').update(data).digest('hex')});
  }
}
await walk(root);files.sort((a,b)=>a.path.localeCompare(b.path,'en'));
const manifest={package:'online-party-games',version,algorithm:'sha256',generated_at:metadata.built_at,files};
await writeFile(path.join(root,'build-manifest.json'),JSON.stringify(manifest,null,2)+'\n','utf8');
console.log(`Built sql/install.sql and manifest for ${files.length} files.`);
