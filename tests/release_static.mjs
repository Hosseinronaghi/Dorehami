import {createHash} from 'node:crypto';
import {spawnSync} from 'node:child_process';
import {readdir,readFile,stat,writeFile} from 'node:fs/promises';
import path from 'node:path';
import {fileURLToPath} from 'node:url';

const root=path.resolve(path.dirname(fileURLToPath(import.meta.url)),'..');
const results=[];
const check=(name,condition,detail='')=>{if(!condition)throw new Error(`${name}${detail?`: ${detail}`:''}`);results.push({name,status:'pass'});};
const text=relative=>readFile(path.join(root,relative),'utf8');
const exists=async relative=>{try{return (await stat(path.join(root,relative))).isFile();}catch{return false;}};
const sha=data=>createHash('sha256').update(data).digest('hex');

async function filesUnder(directory=root){
  const output=[];
  async function walk(current){for(const entry of await readdir(current,{withFileTypes:true})){
    if(entry.name==='.git')continue;const absolute=path.join(current,entry.name);const relative=path.relative(root,absolute).split(path.sep).join('/');
    check(`no symlink: ${relative}`,!entry.isSymbolicLink());
    if(entry.isDirectory())await walk(absolute);else output.push(relative);
  }}
  await walk(directory);return output.sort();
}

const allFiles=await filesUnder();
const required=['config/config.php','includes/bootstrap.php','includes/security.php','classes/GameEngine.php','classes/RoomService.php','update/migrate.php','sql/schema.sql','sql/seeds.sql','sql/install.sql','assets/js/app.js','assets/js/game-ui.js','assets/js/room.js','assets/js/create-room.js','create_room.php'];
for(const file of required)check(`required file: ${file}`,await exists(file));

const config=await text('config/config.php');
const version=JSON.parse(await text('version.json'));
const packageInfo=JSON.parse(await text('opg-package.json'));
check('application version',/APP_VERSION\s*=\s*'3\.4\.0-rc1'/.test(config));
check('version.json',version.version==='3.4.0-rc1'&&version.db_version==='3.4.0-rc1');
check('package version',packageInfo.version==='3.4.0-rc1'&&packageInfo.min_version==='3.3.0-rc2');
check('production debug disabled',/APP_DEBUG\s*=\s*false/.test(config));
check('no predictable fallback secret',/define\('APP_SECRET',\s*''\)/.test(config));

const games=['name_family','spy','dowr','pantomime','truth_dare','mafia','twenty_questions','lip_reading','complete_sentence','guess_image','guess_song','guess_movie','quiz'];
const gameConfig=await text('games/config.php');const engine=await text('classes/GameEngine.php');const seeds=await text('sql/seeds.sql');
for(const slug of games){check(`game config: ${slug}`,gameConfig.includes(`'${slug}'=>[`));check(`engine mapping: ${slug}`,engine.includes(`'${slug}'`));check(`database seed: ${slug}`,seeds.includes(`('${slug}'`));}
check('exact game count',games.length===13);
check('room setup blueprint for all games',(gameConfig.match(/'recommended'=>true/g)||[]).length===13);
check('three presets for each game',(gameConfig.match(/'settings'=>\[/g)||[]).length===52);
check('server-side room setting normalization',gameConfig.includes('function normalize_game_room_settings')&&gameConfig.includes("$slug === 'truth_dare'")&&gameConfig.includes("$slug === 'spy'"));

const roomBuilder=await text('create_room.php');const roomBuilderJs=await text('assets/js/create-room.js');const roomService=await text('classes/RoomService.php');
check('game-specific room sections',roomBuilder.includes("$setup['sections']")&&roomBuilder.includes('data-room-preset')&&roomBuilder.includes('data-visible-when'));
check('unchecked switches submit explicit zero',roomBuilder.includes('name="settings[')&&roomBuilder.includes('type="hidden" name="is_public" value="0"'));
check('conditional room controls',roomBuilderJs.includes('updateConditions')&&roomBuilderJs.includes('data-team-config'));
check('room service uses canonical normalizer',roomService.includes('normalize_game_room_settings($gameSlug,$postedSettings,$max)'));

const css=await text('assets/css/app.css');
const fontFiles=['vazirmatn-arabic-400-normal.woff2','vazirmatn-latin-400-normal.woff2','vazirmatn-arabic-500-normal.woff2','vazirmatn-latin-500-normal.woff2','vazirmatn-arabic-700-normal.woff2','vazirmatn-latin-700-normal.woff2'];
for(const file of fontFiles){check(`local Vazirmatn font: ${file}`,await exists(`assets/fonts/${file}`));}
check('Vazirmatn font license',await exists('assets/fonts/LICENSE-Vazirmatn.txt'));
check('model scoped AI cache',(await text('classes/AIManager.php')).includes('AITaskSchemas::VERSION')&&(await text('classes/AICache.php')).includes('$model'));
check('server anchored clock',(await text('assets/js/app.js')).includes('performance.now()')&&(await text('assets/js/room.js')).includes('GameClock?.sync'));
check('all compressed sound cues', (await Promise.all(['click','ready','unready','notify','warning','round_start','round_end','game_start','game_end','win','error','tick'].map(name=>exists(`assets/sounds/${name}.mp3`)))).every(Boolean)); 
check('Vazirmatn is global font',css.includes('--font:Vazirmatn')&&(css.match(/@font-face\{/g)||[]).length>=6);
check('font has no remote dependency',!/@font-face[^}]+https?:/s.test(css));

const moduleFiles=(await readdir(path.join(root,'games/modules'))).filter(name=>name.endsWith('.php'));
check('all gameplay modules present',moduleFiles.length===13,`found ${moduleFiles.length}`);

const avatarFiles=(await readdir(path.join(root,'assets/avatars/v3'))).filter(name=>name.endsWith('.svg')).sort();
const expectedAvatars=["alien_neon.svg", "astronaut_nova.svg", "cat_mint.svg", "fox_coral.svg", "man_amber.svg", "man_curly.svg", "man_glasses.svg", "man_mustache.svg", "man_mustache_classic.svg", "man_ocean.svg", "man_shaved.svg", "man_swept.svg", "man_wave.svg", "panda_cloud.svg", "robot_orbit.svg", "woman_bun.svg", "woman_curly.svg", "woman_lilac.svg", "woman_ponytail.svg", "woman_short.svg", "woman_side.svg", "woman_sunrise.svg", "woman_waves.svg"];
check('expanded avatar set',JSON.stringify(avatarFiles)===JSON.stringify(expectedAvatars));
check('eight women avatars',avatarFiles.filter(name=>name.startsWith('woman_')).length===8);
check('eight men avatars',avatarFiles.filter(name=>name.startsWith('man_')).length===9);
const helpers=await text('includes/helpers.php');
check('22 avatar presets',(helpers.match(/\['id'=>'/g)||[]).length===23);
for(const file of avatarFiles){const svg=await text(`assets/avatars/v3/${file}`);check(`safe avatar SVG: ${file}`,/<svg\b/.test(svg)&&/<title\b/.test(svg)&&!/\b(?:script|foreignObject|iframe)\b|\bon\w+\s*=|\b(?:href|src)\s*=\s*["']https?:/i.test(svg));}

const corePack=await text('sql/content_pack_core_3_0_0.sql');const dowrPack=await text('sql/content_pack_dowr_3_0_0.sql');
check('core content is idempotent',/INSERT IGNORE INTO game_contents/.test(corePack));
check('extended Dowr bank',(dowrPack.match(/\('dowr','word'/g)||[]).length>=1000);
check('normalized Dowr levels',!/'medium'/.test(dowrPack)&&/'normal'/.test(dowrPack));
for(const category of ['general','cinema','music','sport','objects','animals','jobs','funny'])check(`Dowr category: ${category}`,(dowrPack+seeds).includes(`"category":"${category}"`));

const sourceSql=['sql/schema.sql','sql/seeds.sql','sql/content_pack_core_3_0_0.sql','sql/content_pack_dowr_3_0_0.sql','sql/content_pack_media_3_3_0.sql','sql/content_pack_extra_3_3_0.sql'];
for(const sqlFile of sourceSql.slice(1)){
  const sql=await text(sqlFile);
  const statements=sql.match(/INSERT(?:\s+IGNORE)?\s+INTO\s+`?game_contents`?[\s\S]*?;/gi)||[];
  check(`game content statements found: ${sqlFile}`,statements.length>0);
  check(`game content statements are repeatable: ${sqlFile}`,statements.every(statement=>/^INSERT\s+IGNORE\s+INTO/i.test(statement)||/ON\s+DUPLICATE\s+KEY\s+UPDATE/i.test(statement)));
}
for(const [packName,packSql] of [['core',corePack],['dowr',dowrPack]]){
  const identities=[...packSql.matchAll(/\('([^']*)','([^']*)','((?:[^']|'')*)'/g)].map(match=>`${match[1]}\u0000${match[2]}\u0000${match[3]}`);
  check(`no duplicate identity inside ${packName} content pack`,new Set(identities).size===identities.length);
}
const expectedInstall=[`-- Online Party Games 3.4.0-rc1 — generated canonical install\n-- Sources: ${sourceSql.join(', ')}\n`,...await Promise.all(sourceSql.map(async file=>(await text(file)).trimEnd()+'\n'))].join('\n');
check('canonical install SQL',(await text('sql/install.sql'))===expectedInstall);
const mediaPattern=/"media_path":"(assets\/[^"]+)"/g;
for(const sqlFile of ['sql/seeds.sql','sql/content_pack_core_3_0_0.sql','sql/content_pack_media_3_3_0.sql','sql/content_pack_extra_3_3_0.sql']){const sql=await text(sqlFile);for(const match of sql.matchAll(mediaPattern))check(`seeded media exists: ${match[1]}`,await exists(match[1]));}

const security=await text('includes/security.php');const layout=await text('includes/layout.php');const logout=await text('logout.php');const contents=await text('admin/contents.php');const users=await text('classes/UserService.php');const ai=await text('classes/AbstractOpenAICompatibleProvider.php');const bootstrap=await text('includes/bootstrap.php');
check('uploaded-file origin enforced',security.includes('is_uploaded_file($tmp)'));
check('logout is POST-only',logout.includes("REQUEST_METHOD'] !== 'POST'")&&logout.includes('verify_csrf()'));
check('content delete is game-scoped',contents.includes('DELETE FROM game_contents WHERE id=? AND game_slug=?'));
check('account deletion anonymises identity',users.includes('anonymizeAccount')&&users.includes('password_hash=NULL')&&users.includes('ip_address=NULL'));
check('external avatars are rejected',layout.includes("preg_match('~^https?://~i',$path)"));
check('AI endpoint blocks private networks',ai.includes('FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE')&&ai.includes('CURLOPT_RESOLVE')&&ai.includes('CURLOPT_FOLLOWLOCATION=>false'));
check('maintenance keeps admin login reachable',bootstrap.includes("$maintenanceEntryPoints=['login.php','logout.php']"));
check('session secret enforced',bootstrap.includes('strlen((string)APP_SECRET) < 32'));

for(const file of allFiles.filter(file=>file.endsWith('.js')||file.endsWith('.mjs'))){const run=spawnSync(process.execPath,['--check',path.join(root,file)],{encoding:'utf8'});check(`JavaScript syntax: ${file}`,run.status===0,(run.stderr||run.stdout).trim());}
for(const file of ['tests/action_intents.mjs','tests/client_regressions.mjs','tests/card_scores.cjs','tests/table_scores.cjs']){
  const run=spawnSync(process.execPath,[path.join(root,file)],{encoding:'utf8'});
  check(`JavaScript behavior: ${file}`,run.status===0,(run.stderr||run.stdout).trim());
}
for(const file of allFiles.filter(file=>file.endsWith('.json'))){try{JSON.parse(await text(file));check(`valid JSON: ${file}`,true);}catch(error){check(`valid JSON: ${file}`,false,error.message);}}

check('no private config in release',!allFiles.includes('config/local.php'));
check('no environment file',!allFiles.some(file=>file==='.env'||file.startsWith('.env.')));
check('no legacy release tests',!allFiles.some(file=>/tests\/(?:legacy_|.*2_2_|.*2_3_)/.test(file)));

const manifest=JSON.parse(await text('build-manifest.json'));check('manifest metadata',manifest.version==='3.4.0-rc1'&&manifest.algorithm==='sha256');
const actual=allFiles.filter(file=>file!=='build-manifest.json');const listed=manifest.files.map(entry=>entry.path).sort();
check('manifest has exact file set',JSON.stringify(actual)===JSON.stringify(listed));
for(const entry of manifest.files){const data=await readFile(path.join(root,entry.path));check(`manifest hash: ${entry.path}`,entry.size===data.length&&entry.sha256===sha(data));}

const summary={version:version.version,generated_at:version.built_at,status:'pass',checks:results.length,executed_behavior_tests:['tests/action_intents.mjs','tests/client_regressions.mjs','tests/card_scores.cjs','tests/table_scores.cjs'],not_executed:['PHP runtime and syntax','MySQL installation, migration, concurrency and snapshot restore','Browser/mobile acceptance'],limitations:['Static checks and Node behavior tests do not prove PHP/MySQL or real-browser correctness. Run docs/RELIABILITY_TESTS_FA.md on staging.']};
if(process.argv.includes('--report'))await writeFile(path.join(root,'tests/release_report_3_4_0_rc1.json'),JSON.stringify(summary,null,2)+'\n','utf8');
console.log(`PASS — ${results.length} static release checks.`);
