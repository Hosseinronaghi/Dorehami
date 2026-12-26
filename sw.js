const CACHE='opg-static-v3.4.0-rc1';
const STATIC_RE=/\.(?:css|js|svg|png|webp|jpg|jpeg|gif|woff2?)$/i;
self.addEventListener('install',e=>e.waitUntil(self.skipWaiting()));
self.addEventListener('activate',e=>e.waitUntil((async()=>{for(const k of await caches.keys())if(k.startsWith('opg-static-')&&k!==CACHE)await caches.delete(k);await self.clients.claim()})()));
self.addEventListener('fetch',e=>{const r=e.request,u=new URL(r.url);if(r.method!=='GET'||u.origin!==location.origin||!u.pathname.includes('/assets/')||!STATIC_RE.test(u.pathname))return; e.respondWith((async()=>{const c=await caches.open(CACHE);const hit=await c.match(r);try{const net=await fetch(r,{cache:'no-cache'});if(net.ok&&net.type==='basic')c.put(r,net.clone());return net}catch(_){return hit||Response.error()}})())});
