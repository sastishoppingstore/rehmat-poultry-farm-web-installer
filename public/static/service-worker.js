'use strict';

// Serve only our three document routes. Do not install a fetch handler for
// any API calls, static/media requests, external URLs, or neighboring projects.
const app = new URL(self.registration.scope);
const documents = new Set([
  app.pathname,
  app.pathname + 'user/register',
  app.pathname + 'user/register/',
]);

self.addEventListener('fetch', event => {
  const request = event.request;
  if (request.method !== 'GET' || request.mode !== 'navigate') return;
  const requested = new URL(request.url);
  if (requested.origin !== app.origin || !documents.has(requested.pathname)) return;

  event.respondWith(fetch(request, { cache: 'no-store' }).catch(() => new Response(
    '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Rehmat is offline</title></head><body><main><h1>You’re offline</h1><p>Reconnect to see live Rehmat farm information. No orders, payments or messages were sent from this screen.</p><p><a href="">Try again</a></p></main></body></html>',
    {
      status: 503,
      headers: {
        'Content-Type': 'text/html; charset=utf-8',
        'Cache-Control': 'private, no-store',
        'Content-Security-Policy': "default-src 'none'; base-uri 'none'; frame-ancestors 'none'",
        'Referrer-Policy': 'no-referrer',
        'X-Content-Type-Options': 'nosniff',
      },
    },
  )));
});

self.addEventListener('message',event=>{
  if(event.data?.type!=='REHMAT_ACTIVATE_UPDATE' || !event.source?.url)return;
  const source=new URL(event.source.url);
  if(source.origin===app.origin && source.pathname.startsWith(app.pathname))event.waitUntil(self.skipWaiting());
});
