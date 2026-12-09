import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const app=await readFile(new URL('../assets/js/app.js',import.meta.url),'utf8');
const room=await readFile(new URL('../assets/js/room.js',import.meta.url),'utf8');
const ui=await readFile(new URL('../assets/js/game-ui.js',import.meta.url),'utf8');
assert.match(app,/performance\.now\(\)/);
assert.match(room,/GameClock\?\.sync/);
assert.match(ui,/GameClock\?\.nowSeconds/);
console.log('PASS — server synchronized monotonic clock wiring');
