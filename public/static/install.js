'use strict';

(() => {
  let offer = null;
  let installed = false;
  window.addEventListener('beforeinstallprompt', event => {
    if (typeof event.prompt !== 'function') return;
    event.preventDefault();
    offer = event;
  });
  window.addEventListener('appinstalled', () => {
    offer = null;
    installed = true;
    const button = document.getElementById('install-app');
    if (button) {
      button.textContent = 'App installed';
      button.disabled = true;
    }
    const instructions = document.getElementById('install-instructions');
    if (instructions?.open && typeof instructions.close === 'function') instructions.close();
  });

  const start = () => {
    const button = document.getElementById('install-app');
    const instructions = document.getElementById('install-instructions');
    const base = document.querySelector('meta[name="rehmat-base"]')?.content;
    if (!button || !instructions || typeof base !== 'string'
        || !/^(?:\/[A-Za-z0-9_-]+)*$/.test(base)
        || !location.pathname.startsWith(base + '/')) return;

    button.hidden = false;
    if (installed || matchMedia('(display-mode: standalone)').matches || navigator.standalone === true) {
      button.textContent = 'App installed';
      button.disabled = true;
    } else {
      const showInstructions = () => {
        if (typeof instructions.showModal === 'function') {
          if (!instructions.open) instructions.showModal();
        } else {
          window.alert('Use your browser menu to choose Install app or Add to Home Screen. On iPhone in Safari, tap Share and choose Add to Home Screen.');
        }
      };
      button.addEventListener('click', async () => {
        if (!offer) {
          showInstructions();
          return;
        }
        const prompt = offer;
        offer = null;
        button.disabled = true;
        try {
          // Invoke the browser immediately inside the user's button action.
          await prompt.prompt();
        } catch {
          showInstructions();
        } finally {
          if (!installed) button.disabled = false;
        }
      });
    }

    if (window.isSecureContext && 'serviceWorker' in navigator) {
      const scope = new URL(base + '/', location.origin);
      const script = new URL(base + '/service-worker.js', location.origin);
      void (async () => {
        try {
          const existing = await navigator.serviceWorker.getRegistration(scope.href);
          const workers = existing
            ? [existing.installing, existing.waiting, existing.active].filter(Boolean) : [];
          // Leave an unrelated worker at this exact scope untouched.
          if (existing?.scope === scope.href && workers.some(worker => worker.scriptURL !== script.href)) {
            return;
          }
          const registration=await navigator.serviceWorker.register(script.href, {
            scope: scope.href,
            updateViaCache: 'none',
          });
          let requested=false;
          const presentUpdate=()=>{
            if(!registration.waiting || !navigator.serviceWorker.controller || document.getElementById('rehmat-update-webapp')) return;
            const update=document.createElement('button');
            update.type='button'; update.id='rehmat-update-webapp'; update.className='btn ghost';update.textContent='Update web app';
            update.setAttribute('aria-label','Reload using the updated Rehmat web app');
            update.addEventListener('click',()=>{requested=true;update.disabled=true;registration.waiting?.postMessage({type:'REHMAT_ACTIVATE_UPDATE'});});
            button.insertAdjacentElement('afterend',update);
          };
          navigator.serviceWorker.addEventListener('controllerchange',()=>{if(requested)location.reload();});
          registration.addEventListener('updatefound',()=>registration.installing?.addEventListener('statechange',presentUpdate));
          presentUpdate();
        } catch {
          // Leave the manual browser instructions usable if installation is unavailable.
        }
      })();
    }
  };

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
})();
