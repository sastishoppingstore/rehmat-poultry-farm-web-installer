'use strict';
const APP_BASE = (() => {
  const v = document.querySelector('meta[name="rehmat-base"]')?.content;
  const assetPath = document.currentScript?.src ? new URL(document.currentScript.src).pathname : '';
  const inferred = assetPath.replace(/\/static\/app\.js$/, '');
  const candidate = v !== undefined && v !== '__REHMAT_BASE__' ? v : inferred;
  const parts = candidate.split('/').slice(1);
  if (candidate === '' || (
    candidate.startsWith('/') && !candidate.endsWith('/') &&
    parts.every(x => x !== '.' && x !== '..' && /^[A-Za-z0-9._~-]+$/.test(x))
  )) return candidate;
  throw new Error('Invalid Rehmat installation path.');
})();
function mountedPath(path) {
  if (typeof path !== 'string' || !/^\/(?![\/\\])/.test(path)) throw new Error('Invalid link for this app.');
  const u = new URL(path, location.origin);
  if (u.origin !== location.origin) throw new Error('Invalid link for this app.');
  if (!APP_BASE || u.pathname === APP_BASE || u.pathname.startsWith(APP_BASE + '/')) {
    return u.pathname + u.search + u.hash;
  }
  return APP_BASE + u.pathname + u.search + u.hash;
}
function inAppPath() {
  const p = location.pathname;
  if (!APP_BASE) return p;
  if (p === APP_BASE) return '/';
  return p.startsWith(APP_BASE + '/') ? p.slice(APP_BASE.length) : null;
}
const onAdminRoute=()=>/^\/admin\/?$/.test(inAppPath() || '');
const $ = id => document.getElementById(id);
const view = $('view');
let state = null;
let staff = null;
let renderKey = 0;
let timerRefreshAt = Infinity;
const fmtInteger = n => Number.isFinite(Number(n)) ? Number(n).toLocaleString('en-PK') : '—';
function date(value) {
  const d = new Date(value || 'invalid');
  return Number.isNaN(d.valueOf()) ? '—' : new Intl.DateTimeFormat('en-PK', {dateStyle:'medium',timeStyle:'short',timeZone:'Asia/Karachi'}).format(d) + ' PKT';
}
const planLabel = days => Number.isInteger(Number(days)) && Number(days) > 0 ? fmtInteger(days) + (Number(days) === 1 ? ' day' : ' days') : '';
const titleCase = value => String(value || '').replace(/_/g, ' ').replace(/^./, x => x.toUpperCase());
const pkr = n => n === null || n === undefined || !Number.isFinite(Number(n)) ? 'Not set' :
  new Intl.NumberFormat('en-PK',{style:'currency',currency:'PKR'}).format(Number(n) / 100);
const node = (tag, cls, ...children) => {
  const e = document.createElement(tag);
  if (cls) e.className = cls;
  for (const child of children.flat(Infinity)) if (child !== null && child !== undefined) e.append(child);
  return e;
};
function btn(label, cls = '', onClick, type = 'button') {
  const e = node('button', 'btn ' + cls, label);
  e.type = type;
  if (onClick) e.addEventListener('click', onClick);
  return e;
}
function link(label, href, cls = '') {
  const e = node('a', cls, label);
  e.href = href;
  return e;
}
function external(label, value) {
  try {
    const u = new URL(value);
    if (u.protocol !== 'https:' || u.username || u.password) return null;
    const a = link(label, u.href);
    a.target = '_blank';
    a.rel = 'noopener noreferrer';
    return a;
  } catch { return null; }
}
function field(label, name, type = 'text', opts = {}) {
  const {multiline = false, ...attributes} = opts;
  const i = node(multiline ? 'textarea' : 'input', '');
  if (!multiline) i.type = type;
  i.name = name;
  for (const [key, val] of Object.entries(attributes)) {
    if (typeof val === 'boolean') { if (val) i.setAttribute(key, ''); }
    else if (val !== null && val !== undefined) {
      if (key === 'value') i.value = val;
      else i.setAttribute(key, String(val));
    }
  }
  return node('label', 'field', node('span', '', label), i);
}
function feedback(message = '', error = false) {
  $('notice').classList.toggle('error', error);
  $('notice').textContent = message;
  if (message && $('notice').getBoundingClientRect().top < 0) $('notice').scrollIntoView({block:'nearest'});
}
function csrf() {
  return document.cookie.split('; ').find(s => s.startsWith('csrftoken='))?.slice(10) || '';
}
async function api(url, body) {
  const init = {credentials:'same-origin',cache:'no-store',headers:{Accept:'application/json'}};
  if (body !== undefined) {
    init.method = 'POST';
    init.headers['X-CSRFToken'] = decodeURIComponent(csrf());
    if (body instanceof FormData) {
      init.body = body; // Browser writes the correct multipart boundary.
    } else {
      init.headers['Content-Type'] = 'application/json';
      init.body = JSON.stringify(body);
    }
  }
  const r = await fetch(mountedPath(url), init);
  const data = await r.json().catch(() => ({}));
  if (!r.ok) throw new Error(data.error || (r.status === 403 ? 'Access denied. Reload and sign in again if needed.' : 'The request could not be completed. Try again shortly.'));
  return data;
}
async function refresh() { state = await api('/api/state/'); }
function form(fields, submit, handler, extra) {
  const f = node('form', 'fields', fields, node('div', 'actions form-actions', btn(submit, '', null, 'submit'), extra));
  f.addEventListener('submit', async ev => {
    ev.preventDefault();
    if (f.getAttribute('aria-busy') === 'true') return;
    const controls = [...f.querySelectorAll('button')];
    const clicked = ev.submitter;
    const values = Object.fromEntries(new FormData(f, clicked || undefined));
    f.setAttribute('aria-busy','true');
    controls.forEach(b => { b.disabled = true; });
    feedback();
    try { await handler(values, clicked); }
    catch (e) { feedback(e.message, true); }
    finally {
      f.removeAttribute('aria-busy');
      controls.forEach(b => { b.disabled = false; });
    }
  });
  return f;
}
function safeTextLink(txt, url) { return external(txt, url); }
const COPY_PAGES = {
  home:'Public homepage',overview:'Overview',buy:'Buy Hen',farm:'My Farm',sell:'Sell Eggs',team:'My Team',refer:'Refer & Earn',account:'Account security',rewards:'Team Rewards',
  prizes:'Farm Prizes',notifications:'Notifications',history:'History',register:'Registration',login:'Sign in',reset:'Password reset',support:'Support',checkout:'Payment instructions'
};
const copyFor = key => state?.settings?.page_copy?.[key] || {};
const siteName = () => state?.settings?.site_name || 'Rehmat Poultry Farm';
const hero = (over, headline, sub, ...extra) => node('section','hero', node('p','eyebrow',over),node('h1','',headline),node('p','',sub), extra.length ? node('div','actions',extra) : null);
function publicHero(key,over,heading,description,...extra) {
  const copy=copyFor(key);
  return node('section','hero',node('p','eyebrow',over),node('h1','',copy.heading || heading),
    node('p','',copy.description || description),
    copy.description ? node('p','hero-note',description) : null,
    extra.length ? node('div','actions',extra) : null);
}
const card = (title,...content) => node('section','card',node('h2','',title),content);
const metric = (label,value) => node('section','card metric',node('span','',label),node('strong','',value));
const note = (txt) => node('p','muted',txt);
const rowInfo = (heading, detail, badge, tail) => node('li','',node('div','line',node('h3','',heading),badge),detail ? node('p','subtle',detail) : null,tail);
function pill(status) {
  const s = String(status || '').toLowerCase();
  return node('span','pill ' + (['pending','approved','rejected'].includes(s) ? s : s==='fulfilled' ? 'approved' : ''), titleCase(status || 'Unknown'));
}
function list(values, empty, build) { return values?.length ? node('ul','list',values.map(build)) : note(empty); }
function navigate(name, msg='') {
  if (location.hash.slice(1) === name) void render();
  else location.hash = name;
  feedback(msg);
}
const NAV_CUSTOMER = [
  ['dashboard','Overview'],['buy','Buy Hen'],['farm','My Farm'],['sell','Withdraw'],['team','My Team'],
  ['account','Refer & Earn'],['rewards','Team Rewards'],['prizes','Farm Prizes'],['history','History'],
  ['notifications','Notifications'],['daily','Daily Bonus'],['wallet','My Wallet'],['statistics','Statistics'],['support','Support'],['security','Security'],['legal','Terms & Policies']
];
const NAV_STAFF = [['dashboard','Overview'],['users','Users'],['requests','Requests'],['reports','Reports'],['rewards','Rewards'],['support','Tickets'],['audit','Audit Log'],['security','Security'],['plans-admin','Plans & Rates'],['plans-catalog','Plan catalog'],['payout-schedule','Egg payout schedule'],['payments-admin','Payment Settings'],['content-admin','Public Site Settings'],['cms-admin','Gallery, reviews & documents'],['announcements','Announcements'],['roles','Staff roles'],['settings','All Settings']];
const NAV_ICONS={
  enter:'M13 3h7v18h-7M3 12h12m-5-5 5 5-5 5',
  menu:'M3 5h18M3 12h18M3 19h18',
  dashboard:'M3 10l9-7 9 7v10a1 1 0 01-1 1h-6v-6h-4v6H4a1 1 0 01-1-1z',
  buy:'M5 8h14l1 13H4L5 8zm4 0V6a3 3 0 016 0v2',
  farm:'M3 11l9-7 9 7v10H3zM9 21v-6h6v6',
  sell:'M4 7h16a1 1 0 011 1v10a1 1 0 01-1 1H4a1 1 0 01-1-1V8a1 1 0 011-1zm17 5h-6m-11-5 12-4 3 4',
  team:'M16 20v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2m16-6a4 4 0 014 4v2M13 7a4 4 0 11-8 0 4 4 0 018 0zm3-4a4 4 0 010 8',
  account:'M10 14a4 4 0 010-6l3-3a4 4 0 016 6l-2 2m-3-3a4 4 0 010 6l-3 3a4 4 0 01-6-6l2-2',
  rewards:'M3 8h18v4H3zM5 12v8h14v-8M12 8v12M12 8c-3 0-5-1-5-3a2 2 0 012-2c2 0 3 3 3 5zm0 0c3 0 5-1 5-3a2 2 0 00-2-2c-2 0-3 3-3 5z',
  prizes:'M7 4h10v5a5 5 0 01-10 0zm0 2H4v3a3 3 0 003 3m10-6h3v3a3 3 0 01-3 3m-5 2v5m-4 2h8',
  history:'M6 3h9l4 4v14H6zM9 10h7m-7 4h7m-7 4h5',
  notifications:'M5 16v-1l2-3V9a5 5 0 0110 0v3l2 3v1zm5 3a2 2 0 004 0',
  security:'M5 10h14v11H5zm3 0V7a4 4 0 018 0v3m-4 4v3',
  support:'M4 7a2 2 0 012-2h12a2 2 0 012 2v8a2 2 0 01-2 2h-6l-4 3v-3H6a2 2 0 01-2-2zM8 10h8m-8 3h5',
  users:'M16 20v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2m16-6a4 4 0 014 4v2M13 7a4 4 0 11-8 0 4 4 0 018 0',
  requests:'M6 3h10l3 3v15H6zM9 10h6m-6 4h6m-6 4h4',
  settings:'M3 7h18M3 12h18M3 17h18M8 5v4m8 1v4m-7 1v4'
};
function navIcon(key) {
  const ns='http://www.w3.org/2000/svg';
  const icon=document.createElementNS(ns,'svg');
  const shape=document.createElementNS(ns,'path');
  icon.setAttribute('viewBox','0 0 24 24');
  for(const [attr,value] of Object.entries({width:'24',height:'24',fill:'none',stroke:'currentColor','stroke-width':'1.65','stroke-linecap':'round','stroke-linejoin':'round'}))icon.setAttribute(attr,value);
  icon.setAttribute('aria-hidden','true');
  icon.setAttribute('class','nav-icon');
  shape.setAttribute('d',NAV_ICONS[key]||NAV_ICONS.dashboard);
  icon.append(shape);
  return icon;
}
function activeNav(to,page) {
  return to===page || page.startsWith(to + '/') || to==='buy' && page.startsWith('checkout/');
}
function navLink([to,label],page,close=false) {
  const a=link(label,'#'+to);
  a.prepend(navIcon(to));
  if (activeNav(to,page)) a.setAttribute('aria-current','page');
  if (close) a.addEventListener('click',closeMobileMenu);
  return a;
}
function closeMobileMenu() {
  const drawer=$('mobile-menu');
  if(drawer.open && typeof drawer.close==='function') drawer.close();
  $('mobile-menu-button').setAttribute('aria-expanded','false');
}
function bindMobileMenu() {
  const drawer=$('mobile-menu'),trigger=$('mobile-menu-button');
  trigger.addEventListener('click',()=>{
    if (typeof drawer.showModal==='function' && !drawer.open) {
      drawer.showModal();
      trigger.setAttribute('aria-expanded','true');
      $('close-mobile-menu').focus();
    }
  });
  $('close-mobile-menu').addEventListener('click',closeMobileMenu);
  drawer.addEventListener('click',ev=>{if(ev.target===drawer)closeMobileMenu();});
  drawer.addEventListener('close',()=>trigger.setAttribute('aria-expanded','false'));
  const desktop=matchMedia('(min-width: 761px)');
  desktop.addEventListener?.('change',event=>{if(event.matches)closeMobileMenu();});
}
function chrome(page) {
  const u=state.user;
  document.querySelector('.brand').href=u?'#dashboard':'#home';
  const navs=u?.is_staff ? NAV_STAFF.filter(([section])=>canOpenStaffSection(section)) : NAV_CUSTOMER.filter(([id])=>id!=='sell'||state.settings?.withdrawals_enabled);
  document.body.dataset.customerPage=u&&!u.is_staff? (page.split('/')[0]||'dashboard') : '';
  const theme=state.settings?.theme;
  document.body.dataset.theme=['violet','forest','navy'].includes(theme) ? theme : 'violet';
  document.body.classList.toggle('staff',!!u?.is_staff);
  document.body.classList.toggle('customer',!!u && !u.is_staff);
  document.body.classList.toggle('signed-in',!!u);
  $('shell').classList.remove('with-sidebar');
  // The dock and drawer are the navigation; never render the obsolete sidebar.
  $('sidebar').hidden=true;
  const menuTrigger=$('mobile-menu-button');
  menuTrigger.hidden=!u;
  if(u){menuTrigger.setAttribute('aria-label','Menu');menuTrigger.replaceChildren(navIcon(u.is_staff?'settings':'menu'));}
  $('nav').replaceChildren();
  $('drawer-nav').replaceChildren(...(u ? navs.map(entry=>navLink(entry,page,true)) : []));
  const dock=$('mobile-dock');
  dock.hidden=!u;
  document.body.classList.toggle('demo-customer-skin',!u?.is_staff&&!onAdminRoute());
  dock.setAttribute('aria-label',u?.is_staff?'Admin shortcuts':'Mobile shortcuts');
  if(u?.is_staff){
    const preferred=['dashboard','users','requests','rewards','reports','support'];
    const tabs=preferred.map(id=>navs.find(([section])=>section===id)).filter(Boolean).slice(0,3);
    const more=btn('More','dock-more',()=>$('mobile-menu-button').click());
    more.prepend(navIcon('settings'));
    more.setAttribute('aria-haspopup','dialog');
    more.setAttribute('aria-controls','mobile-menu');
    dock.replaceChildren(...tabs.map(entry=>navLink(entry,page)),more);
  } else {
    dock.replaceChildren(...(u ? [['dashboard','Home'],['buy','Buy Hen'],['farm','My Farm'],['sell','Sell Eggs']].map(entry=>navLink(entry,page)) : []));
  }
  if(!u)closeMobileMenu();
  const signOut=btn('Sign out','ghost',async () => {
    try { await api('/api/logout/',{}); staff = null; await refresh(); navigate('login','Signed out.'); }
    catch(e){feedback(e.message,true);}
  });
  if(u&&!u.is_staff) $('drawer-nav').append(signOut);
  $('header-actions').replaceChildren(...(u ? [
    node('span','who',u.display_name || u.username),
    ...(u.is_staff ? [signOut] : [customerBell()])
  ] : []));
  const {channel_url,contact_url,group_url,ceo_url,site_name,tagline,support_note} = state.settings || {};
  $('brand-name').textContent = u&&!u.is_staff ? siteName() : (!site_name || site_name==='Rehmat Poultry Farm' ? 'Rehmat' : site_name);
  $('brand-tag').textContent = tagline || (!site_name || site_name==='Rehmat Poultry Farm' ? 'POULTRY FARM' : 'FARM PORTAL');
  $('footer-brand').textContent = siteName();
  $('support-note').hidden = !support_note;
  $('support-note').textContent = support_note || '';
  document.title = siteName();
  $('support').replaceChildren(...[safeTextLink('Farm channel',channel_url),safeTextLink('Support group',group_url),safeTextLink('Contact admin',contact_url),safeTextLink('Contact CEO',ceo_url)].filter(Boolean));
}
function usernameField(label='Username',opts={}) {
  return field(label,'username','text',{required:true,minlength:3,maxlength:40,pattern:'[A-Za-z0-9]{3,40}',autocomplete:'username',autocapitalize:'none',...opts});
}
function checkNewPassword(password) {
  if(new TextEncoder().encode(password).length>72)throw Error('Use a password of at most 72 UTF-8 bytes. Non-ASCII characters can use more than one byte.');
}
function newPasswords() {
  return [
    field('New password','password','password',{required:true,minlength:12,maxlength:72,autocomplete:'new-password'}),
    field('Repeat new password','confirm','password',{required:true,minlength:12,maxlength:72,autocomplete:'new-password'})
  ];
}
function confirmationSecret(label,value,copyLabel) {
  const read=field(label,'private_value','text',{readonly:true,value,autocomplete:'off',spellcheck:'false'});
  const input=read.querySelector('input');
  input.classList.add('private-secret');
  const copy=btn(copyLabel,'secondary',async()=>{
    try {await navigator.clipboard.writeText(value);feedback('Copied.');}
    catch { input.focus();input.select();feedback('Selected. Use your browser’s Copy command.'); }
  });
  return [read,copy];
}
function recoveryNotice(code,heading,done) {
  if(typeof code!=='string' || !code.trim())return card(heading,note('No recovery code was returned. Contact support if you cannot access your account.'),done);
  const panel=card(heading,
    node('p','subtle','This code is shown once. Save it offline somewhere private. Anyone with your username and this code can reset your password. Do not share it.'),
    node('div','fields',confirmationSecret('One-time recovery code',code,'Copy recovery code'),done));
  panel.classList.add('private-panel');
  return panel;
}
function showRecoveryReceipt(result,heading) {
  const code=result?.recovery_code;
  // Remove a consumed token from the address bar, but never write the new code to URL or storage.
  history.replaceState(null,'',mountedPath('/')+'#login');
  closeMobileMenu();
  const done=btn('Continue to sign in','ghost',()=>navigate(state?.user?'dashboard':'login'));
  const panel=recoveryNotice(code,heading,done);
  view.replaceChildren(panel);
  const title=panel.querySelector('h2');title.tabIndex=-1;title.focus();
  feedback();
  void refresh().then(()=>{
    if(panel.isConnected && state?.user)done.textContent='Continue to dashboard';
  }).catch(()=>{});
}
function passwordControl(label,name,opts) {
  const wrapped=field(label,name,'password',opts);
  const input=wrapped.querySelector('input');
  input.id='auth-password';
  const toggle=btn('Show','ghost',()=>{
    const shown=input.type==='password';
    input.type=shown?'text':'password';
    toggle.textContent=shown?'Hide':'Show';
    toggle.setAttribute('aria-label',shown?'Hide password':'Show password');
    toggle.setAttribute('aria-pressed',String(shown));
  });
  toggle.setAttribute('aria-label','Show password');
  toggle.setAttribute('aria-controls',input.id);
  toggle.setAttribute('aria-pressed','false');
  return node('div','auth-password-wrap',wrapped,toggle);
}
function rememberAccount() {
  return node('div','remember-account',checkbox('Save account on this device','remember',false),
    node('p','subtle','For customer accounts, keeps you signed in for up to 30 days. Leave unchecked on a shared device.'));
}
function farmIllustration() {
  const ns='http://www.w3.org/2000/svg';
  const svg=document.createElementNS(ns,'svg');
  svg.setAttribute('viewBox','0 0 480 270');
  svg.setAttribute('aria-hidden','true');
  svg.setAttribute('class','auth-illustration');
  function shape(t,attrs) {
    const el=document.createElementNS(ns,t);
    for(const [k,v] of Object.entries(attrs))el.setAttribute(k,v);
    svg.append(el);
  }
  shape('ellipse',{cx:242,cy:215,rx:186,ry:34,fill:'#412085','fill-opacity':'.45'});
  shape('circle',{cx:222,cy:121,r:90,fill:'#b58ef1','fill-opacity':'.34'});
  shape('path',{d:'M100 177c-11-35 14-65 44-73 6-23 35-41 65-32 18 5 33 19 35 46 21 15 23 56-7 78-35 27-97 24-128-1z',fill:'#fff5e4'});
  shape('path',{d:'M99 165c-25-11-40-34-43-60 24 13 45 15 65 14-17 7-24 27-22 46z',fill:'#e4d1ff'});
  shape('path',{d:'M161 120c8-20 25-27 45-23-3 16-12 32-25 43-11-4-17-11-20-20z',fill:'#f5ddb1'});
  shape('circle',{cx:224,cy:94,r:5,fill:'#34214a'});
  shape('path',{d:'M243 101l31 10-27 13z',fill:'#ffb250'});
  shape('path',{d:'M191 74c-7-21 2-34 13-33 8 0 11 8 12 18 8-14 18-16 23-6 3 6 2 15-4 23',fill:'#fc8eac'});
  shape('path',{d:'M150 202l-7 17m52-17l7 17m-68 0h21m37 0h23',stroke:'#ffb250','stroke-width':'7','stroke-linecap':'round',fill:'none'});
  shape('path',{d:'M299 161c0-49 91-49 91 0',stroke:'#ffd397','stroke-width':'9',fill:'none'});
  shape('path',{d:'M316 172c-12-7-6-35 5-39 13-4 20 16 18 30zm22 2c-4-16 1-32 12-35 13-3 21 16 18 33zm26-9c2-11 10-23 20-23 12 0 13 13 8 23z',fill:'#fff8e4'});
  shape('path',{d:'M282 167h122l-16 47c-6 16-81 16-89 1z',fill:'#d69657'});
  shape('path',{d:'M284 168h118m-111 18h102m-96 14h93m-70-31 10 52m18-52v53m25-53-9 52',stroke:'#ffce8b','stroke-width':'5',fill:'none','stroke-linecap':'round'});
  shape('circle',{cx:337,cy:79,r:4,fill:'#f7dbff'});
  shape('circle',{cx:85,cy:78,r:4,fill:'#f7dbff'});
  shape('path',{d:'M281 56v18m-9-9h18m112 35v17m-8-8h16',stroke:'#f7dbff','stroke-width':'3','stroke-linecap':'round'});
  return svg;
}
function authVisual() {
  return node('section','hero auth-hero',
    node('p','eyebrow','Your farm workspace'),
    node('h1','',siteName()),
    node('p','',state.settings?.tagline || 'Manage hens, track egg credits and review your farm activity in one place.'),
    farmIllustration());
}
function authContactLinks() {
  const s=state.settings || {};
  const links=[safeTextLink('WhatsApp Admin',s.contact_url),safeTextLink('WhatsApp Channel',s.channel_url)].filter(Boolean);
  return links.length ? node('div','actions auth-contacts',links) : null;
}
function signupTerms() {
  const terms=state.terms;
  if(!terms || typeof terms.body!=='string' || !terms.body.trim())return null;
  const accept=checkbox('I accept the published terms','terms_accepted',false);
  accept.querySelector('input').required=true;
  return node('div','signup-terms',detailsBox(terms.title||'Terms and conditions',node('p','feature-copy',terms.body)),accept);
}
function showStaffSetupReceipt() {
  history.replaceState(null,'',mountedPath('/')+'#login');
  view.replaceChildren(card('Staff setup complete',note('Your password is saved. Continue to sign in.'),btn('Continue to sign in','ghost',()=>navigate('login'))));
  const title=view.querySelector('h2');title.tabIndex=-1;title.focus();
  void refresh().catch(()=>{});
  feedback();
}
function renderAuth(page) {
  const invite=new URLSearchParams(location.search).get('ref') || '';
  let heading,body;
  if (page==='register') {
    heading='Create Account';
    body=form([
      usernameField('Username',{placeholder:'Choose a username'}),
      field('WhatsApp number','whatsapp','tel',{maxlength:25,inputmode:'tel',autocomplete:'tel',placeholder:'03xx xxxxxxx'}),
      passwordControl('Password','password',{required:true,minlength:12,maxlength:72,autocomplete:'new-password',placeholder:'Create a password'}),
      rememberAccount(),signupTerms(),
      invite ? field('Referral code (optional)','referral','text',{maxlength:40,value:invite}) : null
    ],'Register',async d=>{
      checkNewPassword(d.password);
      const payload={username:d.username.trim(),password:d.password,remember:d.remember==='on'};
      if(d.whatsapp.trim())payload.whatsapp=d.whatsapp.trim();
      if(d.referral?.trim())payload.referral=d.referral.trim();
      if(state.terms?.body) {
        if(d.terms_accepted!=='on') throw Error('Accept the current farm terms before registering.');
        payload.terms_accepted=true;payload.terms_version=state.terms.version;
      }
      const result=await api('/api/register/',payload);
      showRecoveryReceipt(result,'Account created. Save your recovery code');
    },node('span','subtle','Already have an account? ',link('Login','#login')));
  } else if (page.startsWith('reset/')) {
    heading='Choose a new password';
    const parts=page.split('/');
    const goodLink=parts.length===3 && /^[A-Za-z0-9_-]+$/.test(parts[1]) && /^[A-Za-z0-9_-]+$/.test(parts[2]);
    body=goodLink ? form(newPasswords(),'Save new password',async d=>{
      if(d.password!==d.confirm)throw Error('The passwords must match.');
      checkNewPassword(d.password);
      const result=await api('/api/reset/complete/',{uid:parts[1],token:parts[2],password:d.password});
      if(result.staff_setup)showStaffSetupReceipt();
      else showRecoveryReceipt(result,'Password saved. Save your recovery code');
    },link('Use my recovery code instead','#reset')) :
      node('div','fields',note('This setup or reset link is incomplete. Use your recovery code, or contact support for a new one-time link.'),link('Use my recovery code','#reset'));
  } else if (page==='reset') {
    heading='Reset your password';
    body=form([
      usernameField('Username',{pattern:undefined}),
      field('Recovery code','recovery_code','password',{required:true,maxlength:48,autocomplete:'off',spellcheck:'false'}),
      ...newPasswords()
    ],'Reset password',async d=>{
      if(d.password!==d.confirm)throw Error('The passwords must match.');
      checkNewPassword(d.password);
      const result=await api('/api/recovery/reset/',{username:d.username.trim(),recovery_code:d.recovery_code.trim(),password:d.password});
      showRecoveryReceipt(result,'Password reset. Save your replacement recovery code');
    },link('Back to sign in','#login'));
  } else {
    const admin=onAdminRoute();
    heading=admin?'Admin sign in':'Sign in';
    body=form([usernameField('Username',{minlength:undefined,pattern:undefined}),
      passwordControl('Password','password',{required:true,maxlength:72,autocomplete:'current-password'}),
      admin ? null : rememberAccount()],'Sign in',async d=>{
      await api(admin?'/api/admin-login/':'/api/login/',{username:d.username.trim(),password:d.password,remember:!admin&&d.remember==='on'});
      await refresh();navigate('dashboard');
    },admin ? link('Back to customer site',mountedPath('/')) : [link('Create an account','#register'),link('Forgot password?','#reset')]);
  }
  const copy=copyFor(page==='register'?'register':page.startsWith('reset')?'reset':'login');
  const isCustomerEntry=!onAdminRoute() && (page==='register'||page==='login');
  if(isCustomerEntry){
    const isRegister=page==='register';
    const encTitle=copy.heading||(isRegister?'Create Account':'Welcome Back');
    const headingNode=node('h2','',encTitle);
    const authTop=node('header','customer-auth-top',
      node('div','entry-auth-bar',link('‹ Home','#home','customer-auth-back'),
        link(siteName(),'#home','entry-auth-brand')),
      node('div','entry-auth-art',demoFarmArt('hen'),demoFarmArt('basket')),
      headingNode,copy.description?node('p','',copy.description):null);
    const panel=node('section','card customer-auth-form',body);
    panel.setAttribute('aria-label',isRegister?'Register form':'Login form');
    view.replaceChildren(node('div','auth customer-auth entry-auth-screen',authTop,panel,authContactLinks()));
    return;
  }
  view.replaceChildren(node('div','auth',
    authVisual(),card(onAdminRoute()?heading:(copy.heading || heading),onAdminRoute()?note('Authorized staff only.'):(copy.description ? note(copy.description) : null),body,onAdminRoute()?null:authContactLinks())));
}
function orderLabel(kind) { return ({purchase:'Hen purchase',sale:'Egg sale'})[kind] || titleCase(kind); }
function canPrintConfirmation(o) {
  if (o.kind!=='purchase' || o.status!=='approved' || !o.checkout_required) return false;
  if (typeof o.confirmation_available==='boolean') return o.confirmation_available;
  return !!(state.physical_mode && state.settings?.confirmation_enabled);
}
function orderLinks(o) {
  const safeId=String(o.id);
  if (!/^\d+$/.test(safeId) || state.user?.is_staff) return null;
  if (canPrintConfirmation(o)) {
    const print=link('Printable purchase confirmation',mountedPath('/purchase-confirmation/' + safeId + '/'),'btn secondary');
    print.target='_blank'; print.rel='noopener noreferrer';
    return node('div','actions form-actions',print);
  }
  if(o.kind==='sale' && o.can_cancel===true && o.status==='pending' && !o.payout_started) {
    return detailsBox('Cancel pending egg sale',note('Cancelling releases the eggs held for this sale. You cannot cancel after staff has started preparing the payout.'),
      form([checkbox('Confirm cancellation of this egg sale','confirmed',false)],'Confirm sale cancellation',async d=>{
        if(d.confirmed!=='on')throw Error('Confirm that you want to cancel this egg sale.');
        await api('/api/orders/'+safeId+'/cancel/',{});await refresh();await render();feedback('Egg sale cancelled.');
      }));
  }
  if (o.kind==='purchase' && o.checkout_required && ['pending','awaiting_payment','under_review'].includes(o.status)) {
    const label=o.proof_status==='submitted' ? 'View payment proof status' : 'Open payment instructions';
    return node('div','actions form-actions',link(label,'#checkout/' + safeId,'btn secondary'));
  }
  return null;
}
function orderStatus(o) {
  return o.payout_paid?node('span','pill approved','Paid') : o.kind==='sale'&&o.status==='rejected'?node('span','pill rejected','Cancelled'):pill(o.status);
}
function orders(rows, includeUser = false) {
  return list(rows,'No requests yet.',o => rowInfo(orderLabel(o.kind) + (includeUser ? ' · ' + (o.username || ('User #' + o.user_id)) : ''),
    fmtInteger(o.quantity) + ' ' + (o.kind === 'purchase' ? 'hens' : 'eggs') + (o.kind === 'purchase' && planLabel(o.plan_days) ? ' · ' + planLabel(o.plan_days) + ' plan' : '') + ' · ' + date(o.created_at) +
      (o.amount_paisa != null ? ' · ' + pkr(o.amount_paisa) : '') + (o.sale_lot_id ? ' · Lot #' + fmtInteger(o.sale_lot_id) : ''),
    orderStatus(o),[snapshotLine(o.plan),o.kind==='sale'&&o.payout_started&&o.status==='pending'?note('Staff has started preparing the payout. No transfer is confirmed yet.'):null,orderLinks(o)]));
}
function ledger(rows) {
  return list(rows, 'No egg entries yet.', r => rowInfo(titleCase(r.kind) || 'Egg entry', date(r.created_at) + (r.reason ? ' · ' + r.reason : ''),
    node('span','pill', (Number(r.delta)>0 ? '+' : '') + fmtInteger(r.delta) + ' eggs')));
}
function farm(rows, allowCollection = false) {
  return list(rows,'Once a hen request is approved, it appears here.',p => {
    const length = planLabel(p.plan?.duration_days ?? p.plan_days);
    const hasRemaining = p.remaining_daily !== undefined && p.remaining_daily !== null;
    const remaining = hasRemaining ? Number(p.remaining_daily) : null;
    const complete = remaining === 0;
    const needsDurationReview = !length && !hasRemaining;
    const hasTimer = !complete && !needsDurationReview && p.next_egg_at && Number.isFinite(Date.parse(p.next_egg_at));
    const t = hasTimer ? node('span','timer') : null;
    if (t) t.dataset.due = p.next_egg_at;
    const record = !complete && !needsDurationReview && allowCollection && state.physical_mode && state.farm_operations_enabled ?
      form([
        field('Verified eggs collected','quantity','number',{required:true,min:1,step:1}),
        field('Unique collection reference','reference','text',{required:true,maxlength:120})
      ],'Record collection',async d=>{
        await api('/api/staff/lots/' + encodeURIComponent(p.id) + '/collection/',{
          quantity:Number(d.quantity),reference:d.reference.trim()
        });
        await render();
        feedback('Verified collection recorded.');
      }) : null;
    return rowInfo(fmtInteger(p.quantity) + (Number(p.quantity) === 1 ? ' hen' : ' hens'), 'Activated ' + date(p.purchased_at),
      complete ? node('span','pill approved','Plan completed') : needsDurationReview ? node('span','pill pending','Duration needs review') : length ? node('span','pill',length + ' plan') : null,
      [snapshotLine(p.plan),state.settings?.sale_by_lot&&p.sellable_eggs!=null?node('p','subtle',fmtInteger(p.sellable_eggs)+' verified eggs available for sale'):null,length ? node('p','subtle','Plan length: ' + length + ' · First credit counts as day 1') : null,
      hasRemaining && !complete ? node('p','subtle',fmtInteger(remaining) + (remaining === 1 ? ' daily credit remaining' : ' daily credits remaining')) : null,
      t ? node('p','subtle',state.physical_mode ? 'Next eligible collection: ' : 'Next egg credit: ',t,' · ',date(p.next_egg_at)) : null,
      record ? node('div','form-actions',record) : null]);
  });
}
function tick() {
  const now = Date.now();
  for (const t of view.querySelectorAll('[data-due]')) {
    const end = Date.parse(t.dataset.due);
    if (!Number.isFinite(end)) { t.textContent='Time not available'; continue; }
    const secs = Math.max(0, Math.ceil((end-now)/1000));
    const hours = Math.floor(secs / 3600);
    const mins = Math.floor((secs % 3600) / 60);
    t.textContent = secs ? hours + 'h ' + String(mins).padStart(2,'0') + 'm ' + String(secs % 60).padStart(2,'0') + 's' : 'Due';
    if (!secs && !state?.user?.is_staff && timerRefreshAt === Infinity) timerRefreshAt = now + 1600;
  }
  if (now >= timerRefreshAt) {
    timerRefreshAt = now + 60000;
    if (state?.user && !state.user.is_staff && ['dashboard','farm'].includes(location.hash.slice(1))) void refresh().then(render).catch(()=>{});
  }
}
const TRANSFER_REFERENCE_PATTERN='#?[A-Za-z0-9\\-]{4,80}';
const isTransferReference=s=>s.length<=80 && /^#?[A-Za-z0-9-]{4,80}$/.test(s);
function positiveSetting(key,fallback,max) {
  const n=Number(state.settings?.[key]);
  return Number.isInteger(n) && n>=1 && n<=max ? n : fallback;
}
function henName() { return state.settings?.hen_label?.trim() || 'Hen'; }
function quantityChoices(wrapper,min,max) {
  const quantities=Array.isArray(state.settings?.quick_quantities) ? state.settings.quick_quantities : [1,3,5,10];
  const values=[...new Set(quantities.map(Number))].filter(n=>Number.isInteger(n)&&n>=min&&n<=max).slice(0,8);
  if(!values.length)return null;
  const input=wrapper.querySelector('input'), group=node('div','actions quantity-chips');
  group.setAttribute('role','group');group.setAttribute('aria-label','Quick purchase quantities');
  const buttons=values.map(n=>{
    const b=btn(String(n),'ghost',()=>{
      input.value=String(n);
      input.dispatchEvent(new Event('input',{bubbles:true}));
    });
    b.setAttribute('aria-label','Choose quantity ' + n);
    return [n,b];
  });
  function sync() {
    for(const [n,b] of buttons) {
      const selected=Number(input.value)===n;
      b.setAttribute('aria-pressed',String(selected));
      b.classList.toggle('ghost',!selected);
    }
  }
  buttons.forEach(([,b])=>group.append(b));
  input.addEventListener('input',sync);sync();
  return group;
}
function orderForm(kind,plan=null,{lot=null,prefs=null}={}) {
  const sale=kind==='sale', rate=plan?.price_paisa ?? state.settings?.[sale?'egg_price_paisa':'hen_price_paisa'];
  const balance=Number(state.eggs || 0), manual=!!state.manual_payments;
  const min=sale ? positiveSetting('min_sale_eggs',1,10000) : 1;
  const max=sale ? Math.min(balance,lot?Number(lot.sellable_eggs):balance,positiveSetting('max_sale_eggs',10000,10000)) :
    Math.min(positiveSetting('max_purchase_hens',100,100),plan ? Number(plan.max_per_order) : 100,plan ? Number(plan.stock) : 100);
  if (!state.farm_operations_enabled) return note('Farm orders are not open yet.');
  if (!sale && !plan && !planLabel(state.settings?.plan_days)) return note('Hen requests will open when the farm sets the plan length.');
  if (sale && balance===0) return note('You do not have any eggs available to sell.');
  if (max<min) return note(sale ? 'This sale needs at least ' + fmtInteger(min) + ' available eggs.' : 'No hens are available in this plan right now.');
  const quantity=field(sale?'Egg quantity':'Hen quantity','quantity','number',{required:true,min,max,step:1,
    placeholder:'Enter ' + (min===max ? String(min) : min + ' to ' + max)});
  let purchasePicker=null;
  let confirmedQuantity=null, checkMethod=null, paymentOptions=null, syncPurchase=null;
  if(!sale&&manual){
    const method=node('input','');method.type='radio';method.name='checkout_method';method.value='easypaisa';
    checkMethod=method;
    method.setAttribute('aria-label','Easypaisa');
    const heading=node('strong','','Payment Method');
    const merchant=node('span','reference-merchant-mark','◒');merchant.setAttribute('aria-hidden','true');
    paymentOptions=node('fieldset','reference-method-fieldset',node('legend','',heading),
      node('label','reference-method-choice',merchant,node('span','','Easypaisa'),method));
    method.disabled=true;
  }
  if(!sale){
    const input=quantity.querySelector('input');
    input.value=String(min);
    const step=offset=>{
      const value=Math.round(Number(input.value)||min);
      input.value=String(Math.min(max,Math.max(min,value+offset)));
      input.dispatchEvent(new Event('input',{bubbles:true}));
    };
    const minus=btn('−','reference-quantity-button',()=>step(-1));
    const plus=btn('+','reference-quantity-button',()=>step(1));
    minus.setAttribute('aria-label','Decrease hen quantity');plus.setAttribute('aria-label','Increase hen quantity');
    const update=()=>{
      const n=Number(input.value);
      minus.disabled=n<=min;plus.disabled=n>=max;
      total.textContent=Number.isInteger(n)&&n>=min&&n<=max&&Number(rate)>0?pkr(n*Number(rate)):'—';
      if(checkMethod&&confirmedQuantity!==n){confirmedQuantity=null;checkMethod.checked=false;}
      syncPurchase?.();
    };
    const total=node('strong','','—');
    const summary=node('div','reference-quantity-total',node('span','','Total Payable'),total);
    input.addEventListener('input',update);update();
    const confirm=checkMethod?btn('Set Quantity','reference-set-quantity',()=>{
      if(!input.reportValidity())return;
      confirmedQuantity=Number(input.value);syncPurchase?.();checkMethod.focus();
    }):null;
    purchasePicker=[node('h2','reference-quantity-label','Hen Quantity'),node('div','reference-quantity-picker',minus,quantity,plus),confirm,summary,paymentOptions];
  }
  const saved=manual&&sale&&prefs?.payout_key_ready===true&&prefs.saved_payout_available===true ?
    checkbox('Use saved Easypaisa account '+(prefs.saved_payout_masked||''),'use_saved_payout',false) : null;
  const title=field('Easypaisa payout account title','payout_title','text',{required:true,maxlength:100});
  const number=field('Easypaisa payout account number','payout_number','tel',{required:true,maxlength:11,pattern:'03[0-9]{9}',inputmode:'numeric',autocomplete:'off'});
  if(saved) {
    const input=saved.querySelector('input');
    input.addEventListener('change',()=>{
      for(const wrapper of [title,number]) {
        wrapper.hidden=input.checked;
        const detail=wrapper.querySelector('input');detail.required=!input.checked;detail.disabled=input.checked;
      }
    });
  }
  const requestForm=form([sale ? quantity : purchasePicker,
    node('p','subtle','Order quantity: ' + (min===max ? fmtInteger(min) : fmtInteger(min) + '–' + fmtInteger(max)) + ' ' + (sale?'eggs':henName().toLowerCase()+' units') + '.'),
    manual && sale ? [
    node('p','subtle','A farm staff member reviews the request and handles any approved payout separately in Easypaisa. This site does not transfer money.'),
    saved,title,number
  ] : null],
    sale? (manual?'Request sale and manual payout':'Request egg sale') : (manual?'Continue with selected method':'Request hens'), async d => {
      if(!sale&&manual&&(confirmedQuantity!==Number(d.quantity)||d.checkout_method!=='easypaisa'))throw Error('Set the quantity and choose Easypaisa before continuing.');
      const payload={kind,quantity:Number(d.quantity)};
      if(plan && !sale)payload.plan_id=Number(plan.id);
      if(sale && lot && state.settings?.sale_by_lot)payload.lot_id=Number(lot.id);
      if(manual && sale && d.use_saved_payout==='on')payload.use_saved_payout=true;
      else if (manual && sale) {
        payload.payout_title=d.payout_title.trim();
        payload.payout_number=d.payout_number.trim();
        payload.payout_method='Easypaisa';
        if (!payload.payout_title || !payload.payout_number) throw Error('Enter the payout account title and number.');
      }
      const result=await api('/api/orders/',payload);
      await refresh();
      if (result.checkout_required && /^\d+$/.test(String(result.id))) {
        navigate('checkout/' + result.id,'Purchase amount locked. No payment has been made by this site.');
      } else {
        navigate('history',manual && sale ? 'Sale and payout request submitted. No money has been sent.' :
          'Request submitted for review. No payment was made.');
      }
    },sale && rate != null ? node('span','subtle','Listed price: ' + pkr(rate)) : null);
  if(checkMethod){
    const submit=requestForm.querySelector('button[type="submit"]');
    syncPurchase=()=>{
      checkMethod.disabled=confirmedQuantity===null;
      submit.disabled=confirmedQuantity===null||!checkMethod.checked;
      paymentOptions.classList.toggle('is-ready',confirmedQuantity!==null);
    };
    checkMethod.addEventListener('change',syncPurchase);syncPurchase();
  }
  return requestForm;
}
function proofUploader(id) {
  const receipt=field('Payment receipt image','image','file',{required:true,accept:'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp'});
  const imageInput=receipt.querySelector('input');
  const problem=node('p','subtle photo-status','');
  problem.setAttribute('role','status');
  imageInput.addEventListener('change',()=>{
    const f=imageInput.files[0];
    problem.textContent=f ? checkPrizeFile(f) : '';
  });
  return form([
    field('Easypaisa transaction reference','reference','text',{required:true,minlength:4,maxlength:80,pattern:TRANSFER_REFERENCE_PATTERN,autocomplete:'off',placeholder:'Enter transaction ID (e.g. #123456)'}),
    receipt,problem,
    node('p','subtle','JPG, PNG or WebP, up to 5 MiB. Do not include your PIN, one-time code, or unrelated information.')
  ],'Submit payment proof',async d=>{
    const file=imageInput.files[0],reference=d.reference.trim();
    if (!isTransferReference(reference)) throw Error('Enter the transfer reference using 4–80 letters, numbers, or hyphens; a leading # is allowed.');
    const invalid=checkPrizeFile(file);
    if (invalid) throw Error(invalid);
    const data=new FormData();
    data.set('reference',reference);
    data.set('image',file,file.name);
    await api('/api/orders/' + id + '/proof/',data);
    await refresh(); await render();
    feedback('Payment proof submitted. The farm has not verified or approved it yet.');
  });
}
function accountCopy(value,label='Merchant account number',name='merchant_account_number') {
  const wrapper=field(label,name,'text',{value,readonly:true,autocomplete:'off'});
  const choose=btn('Copy','secondary',async()=>{
    try {await navigator.clipboard.writeText(value);feedback(label+' copied.');}
    catch {
      const input=wrapper.querySelector('input');
      input.focus();input.select();
      feedback(label+' selected. Use your browser’s Copy command.');
    }
  });
  choose.setAttribute('aria-label','Copy '+label.toLowerCase());
  return node('div','reference-account-row',wrapper,choose);
}
async function customerCheckout(page) {
  const id=page.slice('checkout/'.length);
  if (!/^\d+$/.test(id)) return [card('Order not found',link('Back to History','#history','btn secondary'))];
  const o=await api('/api/orders/' + id + '/checkout/');
  const submitted=o.proof_status==='submitted';
  const open=['pending','awaiting_payment','under_review'].includes(o.status);
  const haveAccount=typeof o.merchant_number==='string' && o.merchant_number.trim() && o.merchant_title && Number(o.amount_paisa)>0;
  const mayPay=open && !submitted && haveAccount && o.payment_available!==false;
  const mayUpload=!submitted && (typeof o.can_submit_proof==='boolean' ? o.can_submit_proof : mayPay);
  const status=mayPay ? 'Awaiting your transfer' : submitted && open ? 'Proof awaiting review' : titleCase(o.status);
  const copy=copyFor('checkout');
  const top=node('header','reference-buy-intro',node('h1','',copy.heading||'Payment Details'),
    customerJourneySteps(['Quantity','Payment'],1));
  const amountCard=node('section','card reference-checkout-amount',node('span','reference-merchant-mark','◒'),
    node('strong','',o.merchant_method||'Easypaisa'),node('span','reference-checkout-price',
      node('small','',fmtInteger(o.quantity)+(Number(o.quantity)===1?' Hen':' Hens')),node('b','',pkr(o.amount_paisa))));
  amountCard.firstChild.setAttribute('aria-hidden','true');
  const recipient=mayPay?node('section','reference-checkout-section',node('h2','','Recipient Account'),
    accountCopy(o.merchant_title,'Account Name','merchant_account_title'),
    accountCopy(o.merchant_number,'Account Number'),
    note('Check the recipient in your Easypaisa app. Already paid? Do not send another transfer.')):card(submitted?'Payment proof':'Checkout status',note(submitted ?
      'Your proof was submitted. Do not send another transfer. Check History for the farm’s decision.' :
      mayUpload ? 'New transfers are not available for this order. If you already paid, you can still submit proof below. Do not make a new transfer.' :
      'Payment instructions are not open for this order. Do not send a transfer; contact the farm if needed.'));
  return [node('section','reference-buy-panel reference-checkout-panel',top,amountCard,recipient,
    mayUpload?node('section','reference-checkout-section',node('h2','','Payment Proof'),proofUploader(id)):null,
    node('p','subtle','Status: '+status),copy.description?note(copy.description):null,
    o.plan?.name?card('Locked plan terms',snapshotLine(o.plan)):null,
    mayPay ? card('Cancel unpaid checkout',node('p','subtle','Cancel only if you did not send money. Cancelling an order does not refund a transfer. If you already paid and need help, contact the farm.'),
        form([checkbox('I have not sent a payment for this order','confirmed_unpaid',false)],'Cancel unpaid order',async d=>{
          if (d.confirmed_unpaid!=='on') throw Error('Confirm that you did not send a payment for this order.');
          await api('/api/orders/' + id + '/cancel/',{});
          await refresh();
          navigate('history','Unpaid order cancelled.');
        })) : null,link('Back to History','#history','reference-farm-more'))];

}
function demoFarmArt(kind) {
  const img=node('span','demo-farm-art demo-farm-'+kind);img.setAttribute('aria-hidden','true');return img;
}
function farmEmptyState() {
  return node('div','farm-empty-state',demoFarmArt('nest'),node('h3','','No active hens yet'),
    note('Once a request is approved and fulfilled, your hens appear here.'),link('Buy Hen','#buy','btn secondary'));
}
function homeReferralCard(){
  const referral=new URL(mountedPath('/user/register'),location.origin);
  referral.searchParams.set('ref',state.referral_code||state.user.username);
  const readable=field('Your referral link','home_referral_url','url',{value:referral.href,readonly:true});
  const copyBtn=btn('Copy Link','secondary',async()=>{
    try{await navigator.clipboard.writeText(referral.href);feedback('Referral link copied.');}
    catch{const ctl=readable.querySelector('input');ctl.focus();ctl.select();feedback('Use your browser’s Copy command.');}
  });
  return node('section','card customer-referral-strip',navIcon('account'),
    node('div','customer-referral-copy',node('div','referral-text',node('h2','',link('Refer & Earn','#account')),readable),copyBtn));
}
function customerInstallScreen(){
  const actual=btn('Install App','reference-install-button',()=>document.getElementById('install-app')?.click());
  return [node('div','reference-install-screen',node('section','card reference-install-intro',
    demoFarmArt('logo'),node('h1','','Get the '+siteName()+' app'),
    note('Add the farm app to your home screen for quick access.'),actual),
    card('Get started in 3 steps',node('ol','steps',
      node('li','','Open Rehmat in your browser.'),
      node('li','','Tap Install App, or choose Add to Home Screen in the browser menu.'),
      node('li','','Open Rehmat from your home screen.'))))];
}
function customerCertificates(){
  return card('Purchase records',orders((state.orders||[]).filter(canPrintConfirmation)),
    note('Only eligible Rehmat purchase confirmations appear here. These are not government certificates.'));
}
function openCustomerCertificates(){
  if(document.getElementById('rehmat-certificates'))return;
  const dialog=node('dialog','reference-certificates');
  dialog.id='rehmat-certificates';dialog.setAttribute('aria-labelledby','rehmat-certificates-title');
  const title=node('h2','','Certificates');title.id='rehmat-certificates-title';
  const close=btn('×','ghost',()=>dialog.close());
  close.setAttribute('aria-label','Close certificates');
  dialog.append(node('header','reference-certificates-head',title,close),customerCertificates());
  dialog.addEventListener('close',()=>dialog.remove(),{once:true});
  view.append(dialog);dialog.showModal();
}
function invitationCard(mode='team'){
  const url=new URL(mountedPath('/user/register'),location.origin);
  url.searchParams.set('ref',state.referral_code||state.user.username);
  const label=field('Your referral link','referral_link','url',{value:url.href,readonly:true});
  const copy=async()=>{
    try{await navigator.clipboard.writeText(url.href);feedback('Referral link copied.');}
    catch{const input=label.querySelector('input');input.focus();input.select();feedback('Use your browser’s Copy command.');}
  };
  const share=btn('Share','ghost',async()=>{
    if(!navigator.share)return copy();
    try{await navigator.share({title:siteName(),url:url.href});}catch(e){if(e.name!=='AbortError')await copy();}
  });
  const c=card(mode==='team'?'Invite a Friend':'Invite a new farmer',label,
    node('div','actions',btn('Copy link','secondary',copy),share,link('Open your signup link',url.href,'btn ghost')));
  c.classList.add('reference-invitation');return c;
}
function dashboardArt(key){
  const a=node('span','dashboard-art dashboard-art-'+key);
  a.setAttribute('aria-hidden','true');return a;
}
function customerBell(){
  const unread=(state.notifications||[]).filter(n=>!n.read).length;
  const b=link('','#notifications','dashboard-bell');
  b.setAttribute('aria-label',unread?'Notifications, '+fmtInteger(unread)+' unread':'Notifications');
  b.replaceChildren(navIcon('notifications'),unread?node('span','dashboard-unread',fmtInteger(Math.min(99,unread))):'');
  return b;
}
function dashboardStats() {
  const stats=state.stats||{};
  const henCount=stats.active_hens??(state.farm||[]).reduce((n,x)=>n+Number(x.quantity||0),0);
  const groups=[['Total Hens',fmtInteger(henCount),'hen','#farm'],
    ['Total Hen Purchases',pkr(stats.purchased_paisa||0),'order','#history/purchase'],
    ['Total Paid Out',pkr(stats.settled_paisa||0),'wallet','#history/sale'],
    ['Eggs Sold',fmtInteger(stats.eggs_sold||0),'basket','#history/sale'],
    ['Eggs Credited',fmtInteger(stats.credited_eggs||0),'nest','#history/credits'],
    ['Referral Points',fmtInteger(state.points||0),'team','#history/referrals']];
  const tiles=groups.map(([label,value,art,href])=>{
    const i=node('span','reference-stat-art reference-stat-'+art);i.setAttribute('aria-hidden','true');
    const a=link('',href,'reference-stat-tile');a.replaceChildren(i,node('div','',node('span','',label),node('strong','',value)));return a;
  });
  return node('section','reference-farm-stats',node('h2','','Farm Stats'),node('div','reference-stats-grid',tiles));
}
function customerDaily(){
  const latest=(state.history||[]).filter(r=>['first_egg','egg_credit'].includes(r.kind));
  const active=(state.farm||[]).filter(r=>Number(r.remaining_daily)>0&&r.next_egg_at&&Number.isFinite(Date.parse(r.next_egg_at))).sort((a,b)=>Date.parse(a.next_egg_at)-Date.parse(b.next_egg_at));
  const timer=active.length?node('span','timer'):null;if(timer)timer.dataset.due=active[0].next_egg_at;
  return [hero('Farm collection','Daily Bonus','View your verified daily egg credits. There is no separate login or cash bonus.'),
    card('Next eligible collection',timer?[timer,node('p','subtle',date(active[0].next_egg_at)),note('Only eggs verified by staff are credited.')]:note('No active collection schedule yet.'),link('Open My Farm','#farm','btn secondary')),
    card('Verified egg credits',ledger(latest),link('Open Egg Credits history','#history/credits','btn secondary'))];
}
function customerWallet(){
  const stats=state.stats||{},eggs=Number(state.eggs||0),estimated=eggs*Number(state.settings?.egg_price_paisa||0);
  return [hero('Farm account','My Wallet','View egg balances and recorded transfers. This is not a cash wallet.'),
    node('div','grid',metric('Available eggs',fmtInteger(eggs)),metric('Eggs awaiting sale review',fmtInteger(stats.pending_eggs||0)),
      metric('Estimated egg value',pkr(estimated)),metric('Verified transfers sent',pkr(stats.settled_paisa||0))),
    card('Payment activity',estimated>0?node('span','pill','Pending · not paid'):null,
      note('Estimated value is not cash received.'),link('View payment history','#history/sale','btn secondary'),
      state.settings?.withdrawals_enabled?link('Open Sell Eggs','#sell','btn secondary'):null)];
}
function customer(page) {
  if(page==='daily')return customerDaily();
  if(page==='wallet')return customerWallet();
  if(page==='statistics')return [hero('Your farm','Statistics','Review your actual farm activity and payment records.'),dashboardStats()];
  if (page === 'farm') {
    const count=Number(state.stats?.active_hens??(state.farm||[]).reduce((n,x)=>n+Number(x.quantity||0),0));
    const copy=copyFor('farm');
    const panel=node('section','reference-farm-view',
      node('div','reference-farm-heading',node('h1','',copy.heading||'Active Hens'),node('span','pill',fmtInteger(count)+' Active')),
      (state.farm||[]).length ? card('Your hens',farm(state.farm)) : farmEmptyState(),
      link('Buy more hens','#buy','reference-farm-more'),copy.description?note(copy.description):null);
    return [panel];
  }
  if (page === 'install') return customerInstallScreen();
  if (page === 'certificates') return [publicHero('history','Your account','Purchase Confirmations','Download records for eligible, verified purchases.'),customerCertificates()];
  if (page === 'team') {
    const label=state.settings?.team_label || 'My Team';
    const stats=node('div','reference-team-metrics',metric('Team Members',fmtInteger(state.referrals_count??0)),
      metric('Active Members',fmtInteger(state.fulfilled_referrals_count??0)),metric('Referral Points',fmtInteger(state.points??0)));
    return [node('section','reference-team-hero',node('span','eyebrow','Direct referrals'),node('h1','',copyFor('team').heading||label),
      node('p','',copyFor('team').description||'See your direct referral activity.'),stats),invitationCard(),
      card('Team Members',node('div','reference-team-level','Direct referral team'),note('Only counts are shown here. Referral details stay private.')),
      card('Team bonus rules',node('ol','steps',node('li','','Invite farmers with your own link.'),
        node('li','','A first qualifying purchase must be fulfilled.'),node('li','','Eligible referrals may earn noncash points. No second-level rewards.')),
        link('View Team Rewards','#rewards','btn secondary'))];
  }
  if (page === 'account') {
    const points=Number(state.settings?.referral_points||0);
    return [node('section','reference-refer-hero',node('span','eyebrow','Refer & Earn'),
      node('h1','',copyFor('refer').heading||'Invite your farm team.'),
      note(copyFor('refer').description||'Share your link and track rewards from qualifying direct referrals.'),demoFarmArt('hen')),
      invitationCard('refer'),
      card('Grow together in 3 steps',node('ol','steps',
        node('li','',node('strong','','Share your link'),node('span','','Send it yourself to someone you want to invite.')),
        node('li','',node('strong','','They join the farm'),node('span','','No points are earned for a signup alone.')),
        node('li','',node('strong','','Earn referral points'),node('span','',points>0?fmtInteger(points)+' noncash points after a qualifying first fulfilled purchase.':'Referral points are currently disabled.'))),
        link('Check My Team','#team','btn secondary'))];
  }
  if (page === 'notifications') return [publicHero('notifications','Account','Notifications','Review status updates for your farm.'),card('Activity',
    state.notifications?.some(n=>!n.read) ? btn('Mark all as read','secondary',async () => {
      try { await api('/api/notifications/read/',{}); await refresh(); await render(); feedback('Notifications marked as read.'); }
      catch(e){feedback(e.message,true);}
    }) : null,
    list(state.notifications,'No notifications yet.',n => rowInfo(n.text,date(n.created_at),!n.read ? node('span','pill','New') : null)))];
  const stats=state.stats || {};
  const henCount=stats.active_hens ?? (state.farm||[]).reduce((n,x)=>n+Number(x.quantity||0),0);
  const eggEstimate=Number(state.eggs||0)*Number(state.settings?.egg_price_paisa||0);

  const pendingTile=(label,value,art,target)=>{
    const el=link('',target,'reference-pending');el.replaceChildren(demoFarmArt(art),
      node('div','',node('span','',label),node('strong','',value)));return el;
  };
  const member=state.user.display_name||state.user.username;
  const homeCopy=copyFor('overview');
  const balanceAction=(title,href,kind)=>{
    const el=link('',href,'btn');
    el.replaceChildren(dashboardArt(kind==='hen'?'hen':'basket'),node('span','dashboard-cta-label',title),dashboardArt('arrow'));
    return el;
  };
  const balanceHero=node('section','hero customer-egg-balance',
    node('div','egg-hero-caption',node('span','',homeCopy.heading||'Egg Balance'),node('h1','',node('span','dashboard-balance-quantity',fmtInteger(state.eggs||0)),Number(state.eggs)===1?' Egg':' Eggs')),
    dashboardArt('gold'),dashboardArt('basket'),
    node('div','actions',balanceAction('Buy Hen','#buy','hen'),balanceAction('Sell Eggs','#sell','cart')));
  const duePreview=eggEstimate>0 ? link('','#history','customer-egg-estimate') : null;
  if(duePreview)duePreview.replaceChildren(node('span','','Estimated egg value'),node('strong','',pkr(eggEstimate)),node('span','pill','Pending · not paid'));
  const farmPreview=link('','#farm','customer-farm-preview');
  const farmStatus=henCount ? fmtInteger(henCount)+(Number(henCount)===1?' active hen':' active hens') : 'No active hens';
  const farmSceneStatus=node('span','dashboard-farm-scene-status',dashboardArt('hen'),farmStatus);
  farmSceneStatus.setAttribute('aria-hidden','true');
  farmPreview.replaceChildren(node('h2','',dashboardArt('barn'),'My Farm'),
    node('span','customer-farm-state',farmStatus,dashboardArt('arrow')),
    farmSceneStatus,node('span','customer-farm-scene',dashboardArt('tray')));
  const rewardsPreview=link('','#rewards','btn customer-rewards-strip');
  rewardsPreview.replaceChildren(dashboardArt('trophy'),node('span','dashboard-reward-copy',node('strong','','Team Rewards'),node('small','','View your farm rewards')),dashboardArt('gift'),dashboardArt('arrow'));
  const supportTile=(title,icon,href,click)=>{
    const item=click ? btn(title,'customer-support-tile',click) : href ? link(title,href,'customer-support-tile') :
      node('span','customer-support-tile is-unavailable',title);
    item.prepend(dashboardArt(icon));
    if(!href&&!click){item.setAttribute('aria-disabled','true');item.title='Not configured by the farm';}
    if(href&&href.startsWith('https:')){item.target='_blank';item.rel='noopener noreferrer';}
    return item;
  };
  const contactUrl=key=>safeTextLink('',state.settings?.[key])?.getAttribute('href')||null;
  const memberLink=link('','#security','customer-member-strip');
  const avatar=dashboardArt('avatar');avatar.classList.add('member-avatar');
  memberLink.replaceChildren(avatar,node('span','dashboard-member-name',node('small','','Welcome Back!'),node('strong','',member)),
    node('span','dashboard-member-chip',dashboardArt('crown'),'Farm Member'));
  const shortcuts=node('nav','dashboard-shortcuts',[
    ['Refer & Earn','Invite Friends','refer','#account'],['Daily Bonus','Verified eggs','gift','#daily'],
    ['My Wallet','View balance','wallet','#wallet'],['Statistics','Check report','stats','#statistics']
  ].map(([title,sub,icon,href])=>{
    const a=link('',href,'dashboard-shortcut');
    a.replaceChildren(dashboardArt(icon),node('strong','',title),node('small','',sub));return a;
  }));
  shortcuts.setAttribute('aria-label','Dashboard shortcuts');
  const support=node('section','customer-support',node('div','dashboard-help-head',
    node('h2','',dashboardArt('help'),'Support & Help'),link('Contact Us','#support','btn secondary')),
    node('div','customer-support-grid',
      supportTile('Admin','help',contactUrl('contact_url')||'#support'),
      supportTile('Join Channel','plane',contactUrl('channel_url')),
      supportTile('Join Group','people',contactUrl('group_url')),
      supportTile('CEO Admin','crown',contactUrl('ceo_url')),
      supportTile('Install App','download','#install'),supportTile('Certificates','certificate',null,openCustomerCertificates)));
  return [
    node('div','dashboard-deluxe-intro',memberLink,balanceHero), duePreview,shortcuts,
    node('div','stack customer-overview-stack',farmPreview,rewardsPreview,support,
      node('div','dashboard-report-details',
        node('div','customer-pending-grid',
          pendingTile('Pending Hens',fmtInteger(stats.pending_hens||0)+' Hens','hen','#history/purchase'),
          pendingTile('Pending Eggs',fmtInteger(stats.pending_eggs||0)+' Eggs','basket','#history/sale')),
        dashboardStats(),homeCopy.description?note(homeCopy.description):null))];
}
async function customerSecurity() {
  const isStaff=!!state.user?.is_staff;
  const [profile,prefs]=await Promise.all([
    api('/api/profile/').catch(()=>null),isStaff?Promise.resolve(null):api('/api/preferences/').catch(()=>null)
  ]);
  const info = profile ? card(isStaff?'Profile':'Profile Information',
    node('p','subtle',isStaff ? 'Your display name can change. Your sign-in username stays the same.' : 'You can change your display name and optional WhatsApp contact. Your sign-in username stays the same.'),
    form([
      field('Username','profile_username','text',{readonly:true,value:profile.username}),
      field('Display name','display_name','text',{maxlength:100,value:profile.display_name || '',autocomplete:'name'}),
      isStaff ? null : field('Profile WhatsApp number (optional)','whatsapp','tel',{maxlength:25,inputmode:'tel',value:profile.whatsapp || ''})
    ],'Save profile',async d=>{
      const payload={display_name:d.display_name.trim()};
      if(!isStaff)payload.whatsapp=d.whatsapp.trim();
      await api('/api/profile/',payload);
      await refresh(); await render();
      feedback('Profile saved.');
    })) : card(isStaff?'Profile':'Profile Information',note('Profile details are not available right now. You can still change your password.'));
  const rotated=node('div','stack');
  const current=field('Password to replace recovery code','current_password','password',{required:true,maxlength:72,autocomplete:'current-password'});
  const rotate=isStaff ? null : card('Recovery code',note('Replace your current code if it is lost or shared. Your old code stops working as soon as you replace it.'),
    form([current],'Replace recovery code',async d=>{
      rotated.replaceChildren();
      const result=await api('/api/recovery/rotate/',{current_password:d.current_password});
      current.querySelector('input').value='';
      rotated.replaceChildren(recoveryNotice(result.recovery_code,'Save your replacement recovery code',
        btn('Hide recovery code','ghost',()=>rotated.replaceChildren())));
      const title=rotated.querySelector('h2');title.tabIndex=-1;title.focus();
      feedback('The previous recovery code no longer works.');
    }));
  const title=isStaff ? hero('Admin','Account security','Manage your display name and password. Staff recovery is handled by the hosting administrator.') :
    node('section','reference-settings-head',node('h1','',copyFor('account').heading||'Settings'),note(copyFor('account').description||'Keep control of who can sign in as you.'));
  return [title,node('div','stack',info,customerPreferenceCards(prefs),rotate,isStaff?null:rotated,
    card('Change password',form([
      field('Current password','current_password','password',{required:true,maxlength:72,autocomplete:'current-password'}),
      field('New password','password','password',{required:true,minlength:12,maxlength:72,autocomplete:'new-password'}),
      field('Repeat new password','confirm','password',{required:true,minlength:12,maxlength:72,autocomplete:'new-password'})
    ],'Change password',async d=>{
      if (d.password !== d.confirm) throw Error('The passwords must match.');
      checkNewPassword(d.password);
      await api('/api/password/change/',{current_password:d.current_password,password:d.password});
      await refresh(); await render();
      feedback('Password updated. This session stays signed in. Other sessions were signed out.');
    })),logoutAllCard())];
}
function supportLinkRow() {
  const s=state.settings || {};
  const choices=[['Farm channel',s.channel_url],['Support group',s.group_url],['Contact admin',s.contact_url],['Contact CEO',s.ceo_url]];
  const links=choices.map(([label,url])=>safeTextLink(label,url)).filter(Boolean);
  for(const a of links)a.classList.add('btn','ghost');
  return links.length ? node('div','actions',links) : null;
}
function ticketList(rows,staffMode) {
  return list(rows,'No tickets yet.',t=>rowInfo(t.subject,
    (staffMode ? (t.username || ('User #' + t.user_id)) + ' · ' : '') +
    date(t.updated_at || t.created_at) + (staffMode && t.priority==='urgent' ? ' · Urgent' : ''),
    pill(t.status),node('div','actions form-actions',link('Open ticket', '#support/' + encodeURIComponent(t.id),'btn secondary'))));
}
function supportFields(name='Message') {
  return field(name,'message','text',{multiline:true,required:true,maxlength:4000});
}
async function supportScreen(page,staffMode) {
  const apiPath=staffMode ? '/api/staff/support/' : '/api/support/';
  const id=page.startsWith('support/') ? page.slice('support/'.length) : null;
  if (id!==null && !/^\d+$/.test(id)) return [card('Ticket not found',link('Back to tickets','#support','btn ghost'))];
  if (id===null) {
    const data=await api(apiPath);
    const extra=staffMode ? null : card('Contact the farm',state.settings?.support_note ? note(state.settings.support_note) : null,
      supportLinkRow() || (!state.settings?.support_note ? note('No outside contact links have been added.') : null));
    const create=staffMode ? null : state.settings?.support_enabled ? card('Open a ticket',form([
      field('Ticket subject','subject','text',{required:true,maxlength:140}),supportFields('Ticket message')
    ],'Submit ticket',async d=>{
      const subject=d.subject.trim(),message=d.message.trim();
      if(!subject || !message) throw Error('Enter both a subject and a message.');
      const result=await api(apiPath,{subject,message});
      const ticketId=result.ticket?.id ?? result.id;
      if(/^\d+$/.test(String(ticketId))) navigate('support/' + ticketId,'Ticket submitted.');
      else {await render();feedback('Ticket submitted.');}
    })) : card('New support requests',note('New tickets are not available right now. You can still read and reply to your existing open tickets.'));
    const intro=staffMode ? hero('Admin','Support tickets','Review customer conversations and manage ticket status.') :
      publicHero('support','Customer support','Support','Send a support request or check replies from the farm.');
    return [intro,node('div','stack',extra,create,card(staffMode?'Customer tickets':'My tickets',ticketList(data.tickets,staffMode)))];
  }
  const data=await api(apiPath + id + '/'),t=data.ticket;
  if(!t)throw Error('Ticket not found.');
  const resolved=t.status==='resolved';
  const messages=list(data.messages,'No messages on this ticket yet.',m=>{
    const who=m.sender==='staff' ? 'Farm support' : staffMode ? t.username || 'Customer' : 'You';
    return rowInfo(who,date(m.created_at),null,node('p','ticket-message',m.message || ''));
  });
  let actions;
  if(staffMode) {
    const [priorityLabel,priority]=historySelect('Priority',[['normal','Normal'],['urgent','Urgent']]);priority.value=t.priority==='urgent'?'urgent':'normal';
    const update=form([priorityLabel],'Save priority',async()=>{
      await api(apiPath+id+'/',{priority:priority.value});await render();feedback('Ticket priority saved.');
    });
    const status=form([],resolved?'Reopen ticket':'Resolve ticket',async()=>{
      await api(apiPath+id+'/',{status:resolved?'open':'resolved'});await render();feedback(resolved?'Ticket reopened.':'Ticket resolved.');
    });
    actions=card('Ticket controls',node('div','split',update,status),resolved?note('Reopen the ticket before replying.'):null);
  }
  const reply=resolved ? note('This ticket is resolved.') : form([supportFields('Reply message')],'Send reply',async d=>{
    const message=d.message.trim();
    if(!message)throw Error('Enter a reply.');
    await api(apiPath+id+'/',{message}); await render(); feedback('Reply sent.');
  });
  return [hero(staffMode?'Admin ticket':'Support ticket',t.subject,
    'Ticket #' + fmtInteger(t.id) + ' · ' + titleCase(t.status) + (staffMode ? ' · ' + (t.username || 'Customer') : ''),
    link('Back to tickets','#support','btn')),
    node('div','stack',actions,card('Conversation',messages),card('Reply',reply))];
}
function historySelect(label, entries) {
  const select=node('select','');
  select.setAttribute('aria-label',label);
  for (const [value,text] of entries) {
    const option=node('option','',text);
    option.value=value;
    select.append(option);
  }
  return [node('label','field',node('span','',label),select),select];
}
async function accountHistory(route='history') {
  let page=1,revision=0,lastQuery=1;
  const kindKeys=['purchase','sale','credits','referrals','rewards'];
  const category=kindKeys.includes(route.split('/')[1])?route.split('/')[1]:'';
  const rows=node('div','stack reference-history-rows');
  const tabs=node('nav','reference-history-tabs',kindKeys.map((key,i)=>{
    const a=link(['Buy Hens','Sell Eggs','Egg Credits','Referral Points','Rewards'][i],'#history/'+key);
    if(key===category)a.setAttribute('aria-current','page');return a;
  }));
  tabs.setAttribute('aria-label','History categories');
  const [kindLabel,kind]=historySelect('Request kind',[['','All kinds'],['purchase','Hen purchase'],['sale','Egg sale']]);
  const [statusLabel,status]=historySelect('Request status',[['','All statuses'],['pending','Pending'],['approved','Approved'],['rejected','Rejected']]);
  kind.value=['purchase','sale'].includes(category)?category:'';
  const prev=btn('Previous page','ghost',()=>void load(page-1));
  const next=btn('Next page','secondary',()=>void load(page+1));
  const retry=btn('Retry history','ghost',()=>void load(lastQuery));retry.hidden=true;
  const pageLabel=node('span','subtle','Loading…');
  const pointsOnly=category==='referrals'||category==='rewards';
  const creditOnly=category==='credits';
  const pager=node('div','actions form-actions',prev,pageLabel,next,retry);
  async function load(p) {
    if(p<1)return;
    const key=++revision;lastQuery=p;prev.disabled=next.disabled=true;retry.hidden=true;pageLabel.textContent='Loading…';
    try{
      if(pointsOnly){
        const result=await api('/api/rewards/');
        if(key!==revision)return;
        if(category==='referrals'){
          const credits=(result.ledger||[]).filter(r=>r.reason==='First fulfilled purchase by a direct referral');
          rows.replaceChildren(card('Referral point activity',list(credits,'No referral point activity yet.',r=>rowInfo('Qualifying direct referral',date(r.created_at),node('span','pill','+'+fmtInteger(r.delta)+' points')))));
        }else{
          rows.replaceChildren(card('Reward activity',list(result.claims,'No reward claims yet.',r=>rowInfo(r.title,date(r.created_at),pill(r.status))),link('Browse Farm Prizes','#prizes','btn secondary')));
        }
        pager.hidden=true;return;
      }
      const query=new URLSearchParams({page:String(p)});
      if(!creditOnly&&kind.value)query.set('kind',kind.value);
      if(!creditOnly&&status.value)query.set('status',status.value);
      const result=await api('/api/history/?'+query.toString());
      if(key!==revision)return;
      page=Number(result.page||p);
      if(creditOnly){
        rows.replaceChildren(card('Egg Credits',ledger((result.history||[]).filter(x=>['first_egg','egg_credit'].includes(x.kind)))));
      } else {
        rows.replaceChildren(card(kind.value==='purchase'?'Recent hen purchases':kind.value==='sale'?'Recent egg sales':'Orders and sale requests',orders(result.orders)),
          ...(!kind.value&&!status.value?[card('Egg ledger',ledger(result.history))]:[]));
      }
      pageLabel.textContent='Page '+page;prev.disabled=page<=1;next.disabled=!result.has_more;
    }catch(e){if(key!==revision)return;rows.replaceChildren();pageLabel.textContent='History could not load.';retry.hidden=false;feedback(e.message,true);}
  }
  for(const select of [kind,status])select.addEventListener('change',()=>{feedback();void load(1);});
  const estimated=Number(state.eggs||0)*Number(state.settings?.egg_price_paisa||0);
  const filters=node('details','reference-history-filters',node('summary','','Filter requests'),node('div','split',kindLabel,statusLabel));
  if(!category)filters.open=true;
  const summary=node('details','reference-history-filters',node('summary','','Egg payment details'),
    metric('Estimated value of verified eggs',pkr(estimated)),estimated>0?node('span','pill','Pending · not paid'):null,
    note('Estimated value is not cash received.'),state.settings?.withdrawals_enabled?link('Request withdrawal','#sell','btn secondary'):null);
  const header=node('section','reference-history-heading',node('h1','',copyFor('history').heading||'Transaction History'),
    note(copyFor('history').description||'Review your verified farm activity and requests.'));
  void load(1);
  return [header,tabs,rows,!pointsOnly&&!creditOnly?filters:null,!category?summary:null,pager,
    node('div','reference-history-footer',category?link('All activity','#history','reference-farm-more'):null,link('Download history CSV',mountedPath('/api/history/export/'),'reference-farm-more'))];
}

function proofFullLink(url) {
  const sameOrigin=localPrizeURL(url);
  if (!sameOrigin) return null;
  const a=link('Open full payment receipt',sameOrigin,'btn ghost');
  a.target='_blank';a.rel='noopener noreferrer';
  return a;
}
function staffOrders(rows, includeAll) {
  return list(rows, 'No matching requests.', o => {
    const purchase=o.kind==='purchase';
    const manual=purchase ? !!o.checkout_required : !!(o.payout_number || o.payout_required || o.checkout_required);
    const otherClaim=manual&&!purchase&&o.payout_started===true&&o.payout_assigned_to_you!==true;
    const ready=!manual || (purchase ? o.proof_status==='submitted' : o.payout_started===true&&o.payout_assigned_to_you===true);
    const mayBegin=manual&&!purchase&&!otherClaim&&o.status==='pending'&&includeAll&&o.can_begin_payout===true&&state.farm_operations_enabled;
    const act = (!otherClaim && o.status==='pending' && includeAll && state.farm_operations_enabled) ? form([
      field('Review note or rejection reason','reason','text',{required:true,maxlength:240,placeholder:'Enter the reason for this decision'}),
      !purchase&&manual ? checkbox('Confirm no payout was sent (required only for rejection)','no_payout_sent',false) : null,
      state.physical_mode && purchase && ready ? field('Verified first eggs (required to approve)','first_eggs','number',{min:1,max:o.quantity,step:1,placeholder:'Enter exactly ' + fmtInteger(o.quantity) + ' after physical verification'}) : null,
      manual && ready ? [
        field('Settlement reference (required to approve)','settlement_reference','text',{minlength:4,maxlength:80,pattern:TRANSFER_REFERENCE_PATTERN,autocomplete:'off'}),
        field('Amount verified against external transfer (paisa)','verified_paisa','number',{min:1,step:1,inputmode:'numeric'}),
        note('Independently check the exact amount in Easypaisa (' + pkr(o.amount_paisa) + '). Re-enter the verified amount as a whole number of paisa. One rupee equals 100 paisa.')
      ] : null
    ], ready ? (!purchase&&manual?'Mark payment sent':'Approve') : (!purchase?'Cancel payout':'Reject request'), async (d, button) => {
      const decision = !ready ? 'reject' : button?.dataset.decision || 'approve';
      if (!d.reason.trim()) throw Error('Enter a reason for this decision.');
      const payload = {decision,reason:d.reason.trim()};
      if(decision==='reject'&&!purchase&&manual) {
        if(d.no_payout_sent!=='on')throw Error('Before rejecting, confirm that no outside payout was sent.');
        payload.no_payout_sent=true;
      }
      if (decision==='approve' && manual) {
        const reference=d.settlement_reference.trim(),amount=Number(d.verified_paisa);
        if (!isTransferReference(reference)) throw Error('Enter a valid external transfer reference before approving.');
        if (!d.verified_paisa || !Number.isSafeInteger(amount) || amount<1 || amount!==Number(o.amount_paisa)) {
          throw Error('The independently verified amount in paisa must match the exact order amount before approval.');
        }
        payload.settlement_reference=reference;
        payload.verified_paisa=amount;
      }
      if(state.physical_mode && purchase && decision==='approve') {
        if (Number(d.first_eggs) !== Number(o.quantity)) throw Error('Approval requires actual verified first eggs equal to the number of hens.');
        payload.first_eggs = Number(d.first_eggs);
      }
      await api('/api/staff/orders/' + encodeURIComponent(o.id) + '/', payload);
      await refresh();
      await render();
      feedback(decision==='approve' ? manual ?
        'Decision recorded against a verified external transfer. This site did not move money.' :
        'Request approved. This records a decision, not a payment.' : 'Request rejected. No refund or payout was sent by this site.');
    }, ready ? (()=>{const b=btn(purchase?'Reject':'Cancel payout','danger',null,'submit'); b.dataset.decision='reject';return b;})() : null) : null;
    const manualDetails=manual && includeAll ? node('div','payment-review',purchase ? [
      node('h3','','Manual purchase transfer'),
      o.payment_reference ? node('p','subtle','Customer reference: ',node('strong','',o.payment_reference)) : note('No customer transfer reference submitted.'),
      pictureFrame(o.proof_url,'Customer payment receipt',{eager:true}),proofFullLink(o.proof_url),
      note(ready ? 'Compare the submitted proof and reference against the incoming transfer in the farm’s Easypaisa statement before approval. A screenshot alone does not verify payment.' :
        'Payment proof has not been submitted. Do not approve this purchase yet.')
    ] : [
      node('h3','','Manual payout'),
      otherClaim ? note('Claimed for payout by another staff member. Recipient details and actions are hidden.') :
      o.payout_started===true && o.payout_assigned_to_you===true ? [
        o.payout_number ? node('p','subtle',(o.payout_method || 'Easypaisa') + ': ',node('strong','',o.payout_title || 'Recipient')) : null,
        o.payout_number ? node('p','subtle','Recipient account: ',node('strong','',o.payout_number)) : null,
        note('Independently verify the recipient and exact amount. Record the external payout reference only after the transfer has already been completed outside this site.')
      ] : note('Payout details are hidden until staff starts preparing the payout. The customer can still cancel before that stage.'),
      mayBegin?form([checkbox('I am ready to start preparing this manual payout','confirm_begin',false)],'Begin manual payout',async d=>{
        if(d.confirm_begin!=='on')throw Error('Confirm that you are ready to prepare this payout.');
        await api('/api/staff/orders/'+encodeURIComponent(o.id)+'/begin-payout/',{});await render();
        feedback('Payout preparation started. This site did not send any money.');
      }):null
    ]) : null;
    return rowInfo(orderLabel(o.kind) + ' · ' + (o.username || ('User #' + o.user_id)),
      fmtInteger(o.quantity) + ' ' + (purchase ? 'hens' : 'eggs') + (purchase && planLabel(o.plan_days) ? ' · ' + planLabel(o.plan_days) + ' plan' : '') + ' · ' + date(o.created_at) +
      (o.amount_paisa != null ? ' · ' + pkr(o.amount_paisa) : '') + (o.sale_lot_id ? ' · Lot #' + fmtInteger(o.sale_lot_id) : ''),orderStatus(o),
      [snapshotLine(o.plan),manualDetails,act ? node('div','form-actions',act) : null]);
  });
}
function userList(users) {
  const input = field('Find a user', 'find-user', 'search',{placeholder:'Username or display name'});
  const entries = node('div','');
  function update(q='') {
    q = q.toLowerCase().trim();
    entries.replaceChildren(list(users.filter(u => [u.username,u.display_name].some(t=>String(t||'').toLowerCase().includes(q))),
      'No matching accounts.',u => rowInfo(u.username, u.display_name || '', link('View user','#users/' + encodeURIComponent(u.id), 'btn secondary'))));
  }
  input.querySelector('input').addEventListener('input',e=>update(e.target.value));
  update();
  return card('User directory',input,entries);
}
function rewardClaim(item, points) {
  if (!item.active || Number(item.stock) <= 0) return node('span','pill','Unavailable');
  if (['hens','eggs'].includes(item.milestone_metric)) return node('span','subtle','Request created automatically for admin review');
  if (points < Number(item.cost)) return node('span','pill','Not enough points');
  return form([], 'Claim for ' + fmtInteger(item.cost) + ' points', async () => {
    await api('/api/rewards/claim/',{item_id:Number(item.id)});
    await refresh(); await render();
    feedback('Reward claim submitted for review.');
  });
}
const IMAGE_LIMIT=5*1024*1024;
const PRIZE_TYPES=new Set(['image/jpeg','image/png','image/webp']);
function localPrizeURL(value) {
  if (!value) return '';
  try {
    const url=new URL(value,location.origin);
    const staysInMount = !APP_BASE || url.pathname.startsWith(APP_BASE + '/');
    return staysInMount && url.origin===location.origin && !url.username && !url.password ?
      url.pathname + url.search : '';
  } catch { return ''; }
}
function pictureFrame(src,alt,{preview=false,eager=false}={}) {
  const safeSrc=preview ? (/^data:image\/(?:jpeg|png|webp);base64,/.test(src) ? src : '') : localPrizeURL(src);
  if (!safeSrc) return null;
  const box=node('figure','prize-photo');
  box.hidden=true;
  const img=node('img','');
  img.alt=alt || '';
  img.decoding='async';
  if (!eager) img.loading='lazy';
  img.addEventListener('load',()=>{box.hidden=false;},{once:true});
  img.addEventListener('error',()=>{box.hidden=true;},{once:true});
  // Lazy images inside a hidden ancestor never start loading in some browsers.
  if (!eager) {
    box.hidden=false;
    img.hidden=true;
    box.classList.add('photo-loading');
    img.addEventListener('load',()=>{img.hidden=false;box.classList.remove('photo-loading');},{once:true});
    img.addEventListener('error',()=>{box.hidden=true;},{once:true});
  }
  img.src=safeSrc;
  box.append(img);
  return box;
}
function prizeImage(item) {
  return pictureFrame(item.image_url,item.image_alt || item.title,{eager:true});
}
function checkPrizeFile(file) {
  if (!file || !file.size) return 'Choose a JPG, PNG, or WebP image.';
  if (file.size>IMAGE_LIMIT) return 'This image exceeds 5 MiB. Choose a smaller JPG, PNG, or WebP.';
  if (!PRIZE_TYPES.has(file.type)) return 'Use a JPG, PNG, or WebP image.';
  return '';
}
function rewardImageEditor(item, update) {
  const endpoint='/api/staff/rewards/items/' + encodeURIComponent(item.id) + '/image/';
  const pick=field('Choose prize image','image','file',{accept:'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp'});
  const input=pick.querySelector('input');
  const alt=field('Image description (alt text)','image_alt','text',{maxlength:140,value:item.image_alt || '',placeholder:'Describe the pictured item'});
  const altInput=alt.querySelector('input');
  const preview=node('div','image-preview');
  const status=node('p','subtle photo-status');
  status.setAttribute('role','status');
  const existing=node('div','image-existing');
  const remove=btn('Remove image','danger',null,'submit');
  remove.dataset.action='remove';
  let sourceRevision=0;
  function reflect() {
    const current=prizeImage(item);
    existing.replaceChildren(current || note('No saved image.'));
    remove.hidden=!item.image_url;
  }
  function localPreview() {
    const revision=++sourceRevision;
    const file=input.files[0];
    preview.replaceChildren();
    const problem=file ? checkPrizeFile(file) : '';
    status.textContent=problem;
    if (!file || problem) return;
    const reader=new FileReader();
    reader.addEventListener('load',()=>{
      if (revision!==sourceRevision || typeof reader.result!=='string') return;
      const pic=pictureFrame(reader.result,altInput.value.trim() || item.title,{preview:true,eager:true});
      if (!pic) {status.textContent='The selected image cannot be previewed.';return;}
      const img=pic.querySelector('img');
      img.addEventListener('error',()=>{if(revision===sourceRevision)status.textContent='The selected file could not be read as an image.';},{once:true});
      preview.replaceChildren(node('p','subtle','New image preview'),pic);
    },{once:true});
    reader.addEventListener('error',()=>{if(revision===sourceRevision)status.textContent='The selected image could not be loaded.';},{once:true});
    reader.readAsDataURL(file);
  }
  input.addEventListener('change',localPreview);
  altInput.addEventListener('input',()=>{
    const img=preview.querySelector('img');
    if(img) img.alt=altInput.value.trim() || item.title;
  });
  const editor=form([pick,alt,status,preview],'Upload image',async (d,button)=>{
    const isRemoval=button?.dataset.action==='remove';
    let payload={remove:true};
    if(!isRemoval) {
      const image=input.files[0];
      const problem=checkPrizeFile(image);
      if(problem) {status.textContent=problem;throw Error(problem);}
      payload=new FormData();
      payload.set('image',image,image.name);
      payload.set('image_alt',d.image_alt.trim());
    }
    const result=await api(endpoint,payload);
    item.image_url=result.image_url || null;
    item.image_alt=result.image_alt || '';
    input.value='';
    altInput.value=item.image_alt;
    localPreview();
    reflect();
    update();
    feedback(isRemoval ? 'Prize image removed.' : 'Prize image saved.');
  },remove);
  reflect();
  return node('section','prize-image-editor',node('h3','','Prize image'),
    existing,note('JPG, PNG, or WebP up to 5 MiB. Use an image you are allowed to publish.'),editor);
}
const prizeCashLabel=i=>i.cash_pkr == null ? '' : 'Cash prize: PKR ' + fmtInteger(i.cash_pkr);
const prizeThreshold=i=>['hens','eggs'].includes(i.milestone_metric) ? fmtInteger(i.milestone_target) + ' verified ' + i.milestone_metric : fmtInteger(i.cost) + ' points';
function staffPrizeRow(i) {
  const thumbnail=node('div','prize-thumbnail');
  const preview=()=>{const pic=prizeImage(i);thumbnail.replaceChildren(...(pic ? [pic] : []));};
  preview();
  return rowInfo(i.title,prizeThreshold(i) + ' · ' + fmtInteger(i.stock) + ' available' + (i.category ? ' · ' + i.category : '') + (i.cash_pkr != null ? ' · ' + prizeCashLabel(i) : ''),
    node('span','pill',i.active ? 'Published' : 'Hidden'),
    [thumbnail,node('details','form-actions',node('summary','','Edit ' + i.title),rewardItemEditor(i),rewardImageEditor(i,preview))]);
}
function prizeCatalog(items, points) {
  const grouped=[];
  for (const i of items) {
    const label=String(i.category||'').trim();
    const key=label.toLowerCase();
    if(key && !grouped.some(x=>x.key===key)) grouped.push({key,label});
  }
  const filters=[{key:'',label:'All'},...grouped], area=node('div',''), bar=node('div','actions prize-filters');
  bar.setAttribute('role','group'); bar.setAttribute('aria-label','Filter prizes by category');
  function draw(key) {
    for(const b of bar.querySelectorAll('button')) {
      const chosen=b.dataset.filter===key;
      b.setAttribute('aria-pressed',String(chosen));
      b.classList.toggle('ghost',!chosen);
    }
    const rows=items.filter(i=>!key || String(i.category||'').trim().toLowerCase()===key);
    area.replaceChildren(list(rows,'No prizes are currently listed in this category.',i=>
      rowInfo(i.title,[prizeCashLabel(i),i.description].filter(Boolean).join(' · '),node('span','pill',prizeThreshold(i)),
        [prizeImage(i),node('div','actions form-actions',node('span','subtle',fmtInteger(i.stock) + ' available'),rewardClaim(i,points))])));
  }
  for(const f of filters) {
    const b=btn(f.label,'ghost',()=>draw(f.key));
    b.dataset.filter=f.key; bar.append(b);
  }
  draw('');
  return card('Available prizes',bar,area);
}
async function customerRewards(page) {
  const rewards = await api('/api/rewards/');
  const points = Number(rewards.points ?? state.points ?? 0);
  if (page==='prizes') return [publicHero('prizes','Farm rewards','Farm Prizes','Browse the actual prize catalog and request available items using points. Prizes require admin approval. Cash prizes are handled separately by staff, not through a wallet.'),
    node('div','grid',metric('Available points',fmtInteger(points)),metric('Prizes listed',fmtInteger((rewards.items || []).length))),
    prizeCatalog(rewards.items || [],points)];
  return [node('section','reference-rewards-hero',node('span','reference-rewards-icon','🏆'),node('h1','',copyFor('rewards').heading||'Team Rewards'),
    node('p','',copyFor('rewards').description||'Track your noncash points and prize claims.'),link('Browse Farm Prizes','#prizes','btn secondary')),
    node('div','grid',metric('Available points',fmtInteger(points)),metric('Referrals with a fulfilled purchase',fmtInteger(state.fulfilled_referrals_count ?? 0))),
    node('div','stack',
      card('Farm Milestones',prizeCatalog(rewards.items||[],points)),
      card('My claims',list(rewards.claims,'No claims yet.',c=>rowInfo(c.title,date(c.created_at) + ' · ' + (c.cost ? fmtInteger(c.cost) + ' points' : 'Verified farm milestone') + (c.cash_pkr != null ? ' · ' + prizeCashLabel(c) : ''),pill(c.status)))),
      card('Points history',list(rewards.ledger,'No points changes yet.',r=>rowInfo(r.reason||'Points entry',date(r.created_at),
        node('span','pill',(Number(r.delta)>0 ? '+' : '') + fmtInteger(r.delta) + ' points')))))];
}
function checkbox(label, name, checked) {
  const box = node('input','');
  box.type='checkbox'; box.name=name; box.value='on'; box.checked=checked;
  return node('label','check',box,node('span','',label));
}
function rewardItemEditor(item) {
  const metric=node('select',''); metric.name='milestone_metric';
  for(const [value,label] of [['points','Points (customer requests)'],['hens','Verified hens (automatic request)'],['eggs','Verified eggs (automatic request)']]){
    const option=node('option','',label); option.value=value; metric.append(option);
  }
  metric.value=item?.milestone_metric || 'points';
  const cost=field('Cost in points','cost','number',{min:1,max:10000000,step:1,value:item?.cost || ''});
  const target=field('Verified hens or eggs required','milestone_target','number',{min:1,max:10000000,step:1,value:item?.milestone_target || ''});
  const mode=()=>{const points=metric.value==='points'; for(const [wrapper,visible] of [[cost,points],[target,!points]]){wrapper.hidden=!visible; const input=wrapper.querySelector('input');input.disabled=!visible;input.required=visible;}};
  metric.addEventListener('change',mode);mode();
  return form([
    field('Reward title','title','text',{required:true,maxlength:100,value:item?.title || ''}),
    field('Description','description','text',{multiline:true,maxlength:500,value:item?.description || ''}),
    field('Category','category','text',{maxlength:60,value:item?.category || '',placeholder:'Use an existing category or type a new one'}),
    node('label','field',node('span','','How to earn the prize'),metric),
    node('div','split',cost,target,
      field('Available stock','stock','number',{required:true,min:0,max:10000000,step:1,value:item?.stock ?? ''})),
    field('Cash prize amount (PKR, blank for an item like a bike)','cash_pkr','number',{min:1,max:10000000,step:1,value:item?.cash_pkr ?? ''}),
    checkbox('Show in reward catalog','active',item ? !!item.active : true)
  ],item ? 'Save reward' : 'Add reward',async d=>{
    const payload={title:d.title.trim(),description:d.description.trim(),category:d.category.trim(),cost:Number(d.cost),stock:Number(d.stock),active:d.active==='on',cash_pkr:d.cash_pkr === '' ? null : Number(d.cash_pkr)};
    payload.milestone_metric=d.milestone_metric;
    if(d.milestone_metric!=='points') payload.milestone_target=Number(d.milestone_target);
    if(item) payload.id=Number(item.id);
    await api('/api/staff/rewards/items/',payload);
    await render();
    feedback(item ? 'Reward updated.' : 'Reward added.');
  });
}
function staffRewardClaim(c) {
  const pending = c.status === 'pending', approved = c.status === 'approved';
  const canRecord = approved && (c.cash_pkr == null || hasStaffCapability('finance'));
  const chooser = (pending || canRecord) ? form([
    field(approved ? (c.cash_pkr != null ? 'External payout reference (masked; visible to customer)' : 'Delivery note (visible to customer)') : 'Reward decision reason','reason','text',{required:true,maxlength:240})
  ], approved ? (c.cash_pkr != null ? 'Record payout' : 'Mark delivered') : 'Approve claim', async (d,button)=>{
    const reason=d.reason.trim();
    if (!reason) throw Error('Enter a reason for this decision.');
    const decision=button?.dataset.decision || (approved ? 'fulfilled' : 'approved');
    await api('/api/staff/rewards/claims/' + encodeURIComponent(c.id) + '/', {decision,reason});
    await render();
    feedback(decision==='fulfilled' ? 'Prize delivery recorded.' : decision==='approved' ? 'Reward claim approved.' : 'Reward claim rejected.');
  },pending ? (()=>{const b=btn('Reject claim','danger',null,'submit');b.dataset.decision='rejected';return b;})() : null) : null;
  return rowInfo(c.title + ' · ' + (c.username || 'Customer'),date(c.created_at) + (c.reason ? ' · ' + c.reason : '') +
    (c.cost ? ' · ' + fmtInteger(c.cost) + ' points' : ' · Verified farm milestone') + (c.cash_pkr != null ? ' · ' + prizeCashLabel(c) : ''),pill(c.status),chooser ? node('div','form-actions',chooser) : null);
}
async function staffRewards() {
  const rewards = await api('/api/staff/rewards/');
  const edit=hasStaffCapability('content'),review=hasStaffCapability('operations');
  return [hero('Admin','Rewards','Manage physical and fixed cash prizes. This site does not send payments.'),
    node('div','stack',
      edit?card('Add a reward',note('After saving a prize, open it in the catalog to upload its image.'),rewardItemEditor()):null,
      edit?card('Reward catalog',list(rewards.items,'No rewards configured.',staffPrizeRow)):null,
      review?card('Reward claims',note('Approve or reject each pending claim. Record delivery separately after handing over the prize.'),list(rewards.claims,'No customer claims yet.',staffRewardClaim)):null)];
}
function staffLinkValue(value) {
  try {
    const url=new URL(value,location.origin);
    const allowedPath=url.pathname===mountedPath('/') || (!!APP_BASE && url.pathname===APP_BASE);
    if (url.origin===location.origin && allowedPath && !url.username && !url.password &&
      /^#reset\/[A-Za-z0-9_-]+\/[A-Za-z0-9_-]+$/.test(url.hash)) return url.href;
  } catch {}
  return '';
}
function staffLinkPanel(kind,value,recipient) {
  const url=staffLinkValue(value);
  if(!url)return card('Link unavailable',note('No valid one-time link was returned. Check this customer’s account before issuing a new link.'));
  const panel=card('One-time ' + kind + ' link',
    node('p','subtle','For username ' + recipient + ' only. It expires after 30 minutes and works once. Verify the recipient before sharing it yourself. This site does not send it.'),
    node('div','fields',confirmationSecret('Private ' + kind + ' link',url,'Copy ' + kind + ' link')));
  panel.classList.add('private-panel');
  return panel;
}
function createCustomer() {
  const resultArea=node('div','stack');
  const username=usernameField('New customer username',{autocomplete:'off'});
  return card('Add customer',node('p','subtle','Create a username and get a one-time setup link. The customer chooses their own password on that link.'),
    form([username],'Create customer',async d=>{
      resultArea.replaceChildren();
      const name=d.username.trim();
      const result=await api('/api/staff/users/create/',{username:name});
      username.querySelector('input').value='';
      resultArea.replaceChildren(staffLinkPanel('setup',result.setup_url,name),
        btn('Close link and refresh directory','ghost',()=>void render()));
      const heading=resultArea.querySelector('h2');heading.tabIndex=-1;heading.focus();
      feedback('Customer account created.');
    }),resultArea);
}
function staffRecoveryCard(id,recipient) {
  const resultArea=node('div','stack');
  return card('Password reset',note('Create a private one-time link only for the verified intended customer. Staff do not choose or see customer passwords.'),
    form([field('Reason for password reset','reason','text',{required:true,maxlength:240}),
      checkbox('I verified the intended customer','verified_customer',false)],'Generate reset link',async (d)=>{
      if(d.verified_customer!=='on')throw Error('Verify the intended customer before generating a reset link.');
      const reason=d.reason.trim();
      if (!reason)throw Error('Enter the reason for the password reset.');
      resultArea.replaceChildren();
      const result=await api('/api/staff/users/'+id+'/reset/',{reason});
      resultArea.replaceChildren(staffLinkPanel('reset',result.reset_url,recipient),
        btn('Hide reset link','ghost',()=>resultArea.replaceChildren()));
      const heading=resultArea.querySelector('h2');heading.tabIndex=-1;heading.focus();
      feedback('Reset link generated.');
    }),resultArea);
}
function pageCopyEditor(s) {
  return node('fieldset','page-copy-fields',node('legend','','Page text'),
    node('p','subtle','Leave a field blank to show the default. Farm policies, physical verification and noncash safeguards remain visible.'),
    Object.entries(COPY_PAGES).map(([key,label])=>{
      const copy = s.page_copy?.[key] || {};
      return node('details','copy-page',node('summary','',label),
        node('div','fields',field(label + ' headline','copy_' + key + '_heading','text',{maxlength:100,value:copy.heading||''}),
          field(label + ' description','copy_' + key + '_description','text',{multiline:true,maxlength:240,value:copy.description||''})));
    }));
}
function copyPayload(d) {
  const page_copy={};
  const settings={};
  for (const key of ['channel_url','contact_url','group_url','ceo_url','team_label','site_name','tagline','support_note','merchant_title','merchant_number','confirmation_title','theme','hen_label']) settings[key]=(d[key]||'').trim();
  settings.merchant_enabled=d.merchant_enabled==='on';
  settings.withdrawals_enabled=d.withdrawals_enabled==='on';
  settings.merchant_method='Easypaisa';
  settings.confirmation_enabled=d.confirmation_enabled==='on';
  settings.support_enabled=d.support_enabled==='on';
  const pieces=(d.quick_quantities||'').split(',').map(x=>x.trim()).filter(Boolean);
  if (pieces.length>8 || pieces.some(x=>!/^\d{1,3}$/.test(x)||Number(x)<1||Number(x)>100))
    throw Error('Enter up to eight quick quantities, each a whole number from 1 to 100, separated by commas.');
  settings.quick_quantities=[...new Set(pieces.map(Number))];
  for (const key of ['min_sale_eggs','max_sale_eggs','max_purchase_hens']) settings[key]=Number(d[key]);
  if(settings.min_sale_eggs>settings.max_sale_eggs)throw Error('The minimum sale quantity cannot exceed the maximum.');
  for (const key of ['hen_price_paisa','egg_price_paisa','plan_days','referral_points']) settings[key]=Number(d[key]);
  for (const key of Object.keys(COPY_PAGES)) {
    const heading=(d['copy_' + key + '_heading']||'').trim();
    const description=(d['copy_' + key + '_description']||'').trim();
    if (heading||description) page_copy[key]={...(heading ? {heading} : {}),...(description ? {description} : {})};
  }
  return {...settings,page_copy};
}
async function auditScreen() {
  const filter=historySelect('Activity category',[['all','All'],['settings','Settings'],['accounts','Customer accounts'],['payments','Order reviews'],['points','Reward adjustments'],['support','Support replies']]);
  const area=node('div','stack');
  let revision=0;
  async function load() {
    const seq=++revision;
    try {
      const data=await api('/api/staff/audit/?area='+encodeURIComponent(filter[1].value || 'all'));
      if(seq!==revision)return;
      area.replaceChildren(list(data.events,'No matching activity.',e=>rowInfo(titleCase(e.action),
        e.actor+' · '+date(e.at_utc),pill(e.area))));
    } catch(e) {
      if(seq===revision)area.replaceChildren(note(e.message));
    }
  }
  filter[1].addEventListener('change',()=>void load());
  void load();
  return [hero('Administration','Audit Log','Review staff activity without exposing customer payment or support details.'),card('Activity log',filter[0],area)];
}
function siteAdminModules(page) {
  const s=staff.settings||state.settings||{};
  const save=async function(payload) { await api('/api/staff/settings/',payload); await refresh();await render();feedback('Settings saved.'); };
  const switchPanel=links=>node('div','actions form-actions',...links.filter(([,pageId])=>canOpenStaffSection(pageId)).map(([label,pageId])=>link(label,'#'+pageId,'btn secondary')));
  if(page==='plans-admin')return [
    hero('Administration','Plans & Rates','New requests use these prices and limits. Existing requests retain their agreed amounts.'),
    card('Farm plan',form([
      field('Hen label','hen_label','text',{maxlength:70,value:s.hen_label||'Hen'}),
      field('Hen price (paisa)','hen_price_paisa','number',{required:true,min:0,max:100000000,value:s.hen_price_paisa??0}),
      field('Egg price (paisa)','egg_price_paisa','number',{required:true,min:0,max:100000000,value:s.egg_price_paisa??0}),
      field('Plan duration (days)','plan_days','number',{required:true,min:1,max:365,value:s.plan_days||''}),
      field('Maximum hens per request','max_purchase_hens','number',{required:true,min:1,max:100,value:s.max_purchase_hens??100}),
      field('Minimum eggs per sale','min_sale_eggs','number',{required:true,min:1,max:10000,value:s.min_sale_eggs??1}),
      field('Maximum eggs per sale','max_sale_eggs','number',{required:true,min:1,max:10000,value:s.max_sale_eggs??10000}),
      checkbox('Require a verified farm lot for each egg sale','sale_by_lot',!!s.sale_by_lot),
      note('Older inventory may not be linked to a lot. If you turn this on, only verified eggs attributed to a farm lot can be sold.'),
      field('Referral points on first fulfilled purchase','referral_points','number',{required:true,min:0,max:10000,value:s.referral_points??0})
    ],'Save plan settings',async d=>{const q={hen_label:d.hen_label.trim(),sale_by_lot:d.sale_by_lot==='on'};for(const k of ['hen_price_paisa','egg_price_paisa','plan_days','max_purchase_hens','min_sale_eggs','max_sale_eggs','referral_points'])q[k]=Number(d[k]);await save(q);}),
    switchPanel([['All Settings','settings']]))];
  if(page==='payments-admin')return [
    hero('Administration','Payment Settings','Update the receiving account for new manual Easypaisa checkout requests.'),
    card('Authorized Easypaisa account',form([
      checkbox('Show Withdraw and accept new requests','withdrawals_enabled',!!s.withdrawals_enabled),
      checkbox('Enable manual Easypaisa checkout','merchant_enabled',!!s.merchant_enabled),
      field('Merchant account title','merchant_title','text',{maxlength:100,value:s.merchant_title||''}),
      field('Merchant Easypaisa account number','merchant_number','tel',{maxlength:11,pattern:'03[0-9]{9}',value:s.merchant_number||''}),
      checkbox('Enable printable purchase confirmation','confirmation_enabled',!!s.confirmation_enabled),
      field('Purchase confirmation title','confirmation_title','text',{maxlength:100,value:s.confirmation_title||''})
    ],'Save payment settings',async d=>await save({withdrawals_enabled:d.withdrawals_enabled==='on',merchant_enabled:d.merchant_enabled==='on',merchant_method:'Easypaisa',merchant_title:d.merchant_title.trim(),merchant_number:d.merchant_number.trim(),confirmation_enabled:d.confirmation_enabled==='on',confirmation_title:d.confirmation_title.trim()})))];
  return [hero('Administration','Public Site Settings','Edit the public landing page and support references separately from order and payout operations.'),
    card('Public content',form([
      field('Site name','site_name','text',{required:true,maxlength:80,value:s.site_name||'Rehmat Poultry Farm'}),
      field('Tagline','tagline','text',{maxlength:180,value:s.tagline||''}),
      field('Homepage headline','public_heading','text',{maxlength:100,value:s.page_copy?.home?.heading||''}),
      field('Homepage description','public_description','text',{multiline:true,maxlength:240,value:s.page_copy?.home?.description||''}),
      field('Farm channel URL','channel_url','url',{maxlength:200,value:s.channel_url||''}),
      field('Admin contact URL','contact_url','url',{maxlength:200,value:s.contact_url||''}),
      field('Support note','support_note','text',{multiline:true,maxlength:220,value:s.support_note||''}),
      checkbox('Show real public farm statistics','show_public_stats',!!s.show_public_stats),
      field('Homepage FAQs','faqs','text',{multiline:true,maxlength:6500,value:(s.faq_list||[]).map(f=>f.question+' | '+f.answer).join('\n'),placeholder:'Question | Answer — one per line'}),
      note('Enter one FAQ per line, separated by a vertical bar. Leave empty for the standard farm questions.')
    ],'Save public settings',async d=>{
      const faq_list=d.faqs.split(/\r?\n/).map(x=>x.trim()).filter(Boolean).map(x=>{const i=x.indexOf('|');if(i<1)throw Error('Use Question | Answer for each FAQ.');return {question:x.slice(0,i).trim(),answer:x.slice(i+1).trim()};});
      await save({site_name:d.site_name.trim(),tagline:d.tagline.trim(),channel_url:d.channel_url.trim(),contact_url:d.contact_url.trim(),support_note:d.support_note.trim(),show_public_stats:d.show_public_stats==='on',faq_list,
        page_copy:{...(s.page_copy||{}),home:{heading:d.public_heading.trim(),description:d.public_description.trim()}}});
    }),switchPanel([['All Settings','settings']]))];
}
async function staffView(page) {
  if (page==='payout-schedule'){
    const result=await api('/api/staff/orders/payout-schedule/');
    const sales=(staff.orders||[]).filter(o=>o.kind==='sale');
    return [hero('Finance','Egg payout schedule','Verified eggs and upcoming collection times for customers who allow staff-prepared payments. Staff transfers money separately.'),
      card('Ready and upcoming',result.payout_operations?null:note('Payout operations are closed.'),list(result.schedule,'No eligible opted-in customers yet.',r=>rowInfo(r.first_name||r.username,
        fmtInteger(r.verified_available)+' verified eggs · '+pkr(r.estimated_paisa)+' estimated'+(r.next_collection?' · Next collection '+date(r.next_collection):''),node('span','pill',r.state),
        hasStaffCapability('accounts')?link('Review customer','#users/'+r.id,'btn secondary'):null))),
      card('Pending payments',staffOrders(sales.filter(o=>o.status==='pending'),true)),
      card('Paid and cancelled payments',orders(sales.filter(o=>o.status!=='pending'),true))];
  }
  if (page==='roles')return staffRolesScreen();
  if (page==='reports')return staffReports();
  if (page==='announcements')return staffAnnouncements();
  if (page==='plans-catalog')return staffPlanCatalog();
  if (page==='cms-admin'||page.startsWith('cms-admin/'))return staffContentScreen(page);
  if (['plans-admin','payments-admin','content-admin'].includes(page)) return siteAdminModules(page);
  if (page==='security') return customerSecurity();
  if (page==='audit') return auditScreen();
  if (page==='support' || page.startsWith('support/')) return supportScreen(page,true);
  if (page === 'rewards') return staffRewards();
  if (page === 'settings') {
    const s = staff.settings || state.settings || {};
    const [themeLabel,theme]=historySelect('Customer theme',[['violet','Violet'],['forest','Forest'],['navy','Navy']]);
    theme.name='theme';theme.value=['violet','forest','navy'].includes(s.theme)?s.theme:'violet';
    return [hero('Admin','Site settings','Edit brand and page text, payment-free referral settings, channel links and farm prices.'),
      card('Public content and farm settings',form([
        field('Site name','site_name','text',{required:true,maxlength:80,value:s.site_name || 'Rehmat Poultry Farm'}),
        field('Tagline','tagline','text',{maxlength:180,value:s.tagline || ''}),
        field('Support note','support_note','text',{multiline:true,maxlength:220,value:s.support_note || ''}),
        checkbox('Allow customers to create new support tickets','support_enabled',!!s.support_enabled),
        node('fieldset','page-copy-fields fields',node('legend','','Customer interface'),
          themeLabel,field('Hen label','hen_label','text',{maxlength:70,value:s.hen_label || 'Hen'}),
          field('Quick purchase quantities','quick_quantities','text',{maxlength:40,value:(Array.isArray(s.quick_quantities)?s.quick_quantities:[1,3,5,10]).join(', '),placeholder:'1, 3, 5, 10'}),
          note('Up to eight quantities between 1 and 100, separated by commas. Quantities above the purchase limit are not shown.')),
        node('fieldset','page-copy-fields fields',node('legend','','Order quantity limits'),
          field('Minimum eggs per sale','min_sale_eggs','number',{required:true,min:1,max:10000,step:1,value:s.min_sale_eggs ?? 1}),
          field('Maximum eggs per sale','max_sale_eggs','number',{required:true,min:1,max:10000,step:1,value:s.max_sale_eggs ?? 10000}),
          field('Maximum hens per purchase','max_purchase_hens','number',{required:true,min:1,max:100,step:1,value:s.max_purchase_hens ?? 100})),
        field('Farm channel URL','channel_url','url',{value:s.channel_url||'',maxlength:200,placeholder:'https://…'}),
        field('Admin contact URL','contact_url','url',{value:s.contact_url||'',maxlength:200,placeholder:'https://wa.me/…'}),
        field('Support group URL','group_url','url',{value:s.group_url||'',maxlength:200,placeholder:'https://…'}),
        field('CEO contact URL','ceo_url','url',{value:s.ceo_url||'',maxlength:200,placeholder:'https://wa.me/…'}),
        node('fieldset','page-copy-fields fields',node('legend','','Manual Easypaisa checkout'),
          note('Enable only after the farm confirms this merchant account is authorized to receive payments. No transfers are initiated by the site.'),
          checkbox('Show Withdraw and accept new requests','withdrawals_enabled',!!s.withdrawals_enabled),
      checkbox('Enable manual Easypaisa checkout','merchant_enabled',!!s.merchant_enabled),
          node('p','subtle','Payment method: Easypaisa'),
          field('Merchant account title','merchant_title','text',{maxlength:100,value:s.merchant_title || ''}),
          field('Merchant Easypaisa account number','merchant_number','tel',{maxlength:11,pattern:'03[0-9]{9}',inputmode:'numeric',value:s.merchant_number||'',autocomplete:'off'})),
        node('fieldset','page-copy-fields fields',node('legend','','Printable purchase confirmation'),
          checkbox('Enable printable purchase confirmation','confirmation_enabled',!!s.confirmation_enabled),
          field('Purchase confirmation title','confirmation_title','text',{maxlength:100,value:s.confirmation_title||'',placeholder:'Purchase confirmation'}),
          note('For verified physical hen purchases only. It is a farm-issued purchase document, not a government certificate.')),
        node('div','split',field('Hen price (paisa)','hen_price_paisa','number',{min:0,max:100000000,step:1,required:true,value:s.hen_price_paisa ?? 0}),
          field('Egg price (paisa)','egg_price_paisa','number',{min:0,max:100000000,step:1,required:true,value:s.egg_price_paisa ?? 0})),
        field('Referral points for the first fulfilled purchase','referral_points','number',{min:0,max:10000,step:1,required:true,value:s.referral_points ?? 0}),
        field('Direct team page label','team_label','text',{required:true,maxlength:60,value:s.team_label || 'My Team'}),
        node('p','subtle','Set referral points to 0 to disable new referral awards. Points are noncash. No awards are made for signups or indirect referrals.'),
        field('Plan duration (days)','plan_days','number',{min:1,max:365,step:1,required:true,value:s.plan_days || '',placeholder:'1–365 days'}),
        node('p','subtle','New purchases use this duration. It does not change the duration recorded for existing requests or plans.'),
        pageCopyEditor(s)
      ], 'Save settings', async d => {
        await api('/api/staff/settings/',copyPayload(d));
        await refresh();
        await render();
        feedback('Settings saved. Updated public text and links are now shown on the site.');
      }))];
  }
  if (page.startsWith('users/')) {
    const id = page.slice('users/'.length);
    if (!/^\d+$/.test(id)) return [card('Unknown user',link('Back to users','#users'))];
    const data = await api('/api/staff/users/' + id + '/');
    const displayName=data.user?.display_name ?? data.display_name ?? staff.users?.find(u=>String(u.id)===id)?.display_name ?? '';
    const rename=card('Customer display name',node('p','subtle','Change the display name only. The customer’s sign-in username stays the same.'),
      data.user?.whatsapp || data.whatsapp ?
        field('Customer WhatsApp number','readonly_whatsapp','text',{readonly:true,value:data.user?.whatsapp || data.whatsapp}) : null,
      form([field('Customer display name','display_name','text',{maxlength:100,value:displayName}),
        field('Reason for display name change','reason','text',{required:true,maxlength:240})], 'Save customer display name',async d=>{
        const reason=d.reason.trim();
        if (!reason) throw Error('Enter the reason for this display name change.');
        await api('/api/staff/users/' + id + '/profile/',{display_name:d.display_name.trim(),reason});
        await render(); feedback('Customer display name saved.');
      }));
    return [hero('Read-only user view',data.user?.username || 'User account','Review the user’s farm without taking over their login.',link('Back to users','#users','btn')),
      node('div','grid',metric('Egg balance',fmtInteger(data.eggs)),metric('Active hens',fmtInteger((data.farm||[]).reduce((n,x)=>n+Number(x.quantity||0),0))),
        metric('Reward points',fmtInteger(data.points ?? 0)),metric('Direct signups',fmtInteger(data.referrals_count ?? 0)),
        metric('Referrals with a fulfilled purchase',fmtInteger(data.fulfilled_referrals_count ?? 0))),
      node('div','stack',rename,hasStaffCapability('finance')&&data.user?.active&&state.farm_operations_enabled?card('Prepare manual egg payout',
        note('For verified available eggs only. The customer must have opted in and saved their receiving account. Preparing a request does not send money.'),
        form([field('Egg quantity for payout','quantity','number',{required:true,min:1,max:10000,step:1}),
          state.settings?.sale_by_lot ? (()=>{const [l,s]=historySelect('Verified farm lot', [['','Choose a lot'],...(data.farm||[]).filter(x=>Number(x.sellable_eggs)>0).map(x=>[String(x.id),'Lot #'+x.id+' · '+x.sellable_eggs+' eggs'])]);s.name='lot_id';s.required=true;return l;})() : null,
          field('Reason for staff payout','reason','text',{required:true,maxlength:240}),
          checkbox('I am preparing a payout and have not sent money yet','confirmed',false)],
          'Prepare customer payout',async d=>{
            const payload={customer_id:Number(id),quantity:Number(d.quantity),reason:d.reason.trim(),confirmed:d.confirmed==='on'};
            if(state.settings?.sale_by_lot)payload.lot_id=Number(d.lot_id);
            await api('/api/staff/orders/prepare-customer-payout/',payload);await refresh();navigate('requests','Payout prepared. No money has been sent.');
          })) : null,card('Egg adjustment',node('p','subtle','Correct an existing record by adding or subtracting eggs. Enter a reason. For newly collected eggs, use the collection form below.'),
        state.farm_operations_enabled ? form([
          field('Change in eggs','delta','number',{required:true,min:-100000,max:100000,step:1}),
          field('Reason for adjustment','reason','text',{required:true,maxlength:240})
        ], 'Record adjustment',async d => {
          if(!Number(d.delta)||!d.reason.trim()) throw Error('Enter a non-zero change and a reason.');
          await api('/api/staff/users/' + id + '/adjust/',{delta:Number(d.delta),reason:d.reason});
          await render();
          feedback('Egg adjustment recorded.');
        }) : note('Egg adjustments are not open yet.')),
      card('Reward points adjustment',node('p','subtle','Correct noncash points only. This does not edit referral records or move money.'),form([
        field('Change in reward points','delta','number',{required:true,min:-100000,max:100000,step:1}),
        field('Reason for points adjustment','reason','text',{required:true,maxlength:240})
      ], 'Record points adjustment',async d=>{
        const delta=Number(d.delta),reason=d.reason.trim();
        if (!delta || !reason) throw Error('Enter a non-zero change and a reason.');
        await api('/api/staff/users/' + id + '/points/',{delta,reason});
        await render(); feedback('Points adjustment recorded.');
      })),
      staffRecoveryCard(id,data.user?.username || ('User #' + id)),
      typeof data.user?.active !== 'boolean' || data.user?.is_staff ? null : card('Account access',
        node('p','subtle', data.user.active ? 'Active. The user can sign in.' : 'Disabled. The user cannot sign in.'),
        form([field('Reason for status change','reason','text',{required:true,maxlength:240})],
          data.user.active ? 'Disable account' : 'Restore account', async d => {
            if (!d.reason.trim()) throw Error('Enter a reason for changing access.');
            await api('/api/staff/users/' + id + '/status/',{active:!data.user.active,reason:d.reason.trim()});
            await render();
            feedback(data.user.active ? 'Account disabled.' : 'Account access restored.');
          })),
      card('Active hens',farm(data.farm,true)), card('Recent requests',orders(data.orders)), card('Egg ledger',ledger(data.history)))];
  }
  if (page === 'users') return [hero('Admin','User management','Add an account, look up a customer, or help them reset access.'),node('div','stack',createCustomer(),userList(staff.users || []))];
  if (page === 'requests') return [hero('Admin','Review requests','Record hen and egg-sale decisions. Any manual transfer must be verified in Easypaisa independently; this site does not settle payments.',
      link('Download orders CSV',mountedPath('/api/staff/orders/export/'),'btn')),
    card('Pending requests',staffOrders((staff.orders || []).filter(o=>o.status==='pending'),true)),
    node('div','form-actions',card('Previous decisions',note('Open a user’s account to review their completed requests.')))];
  const users = staff.users || [], entries = staff.orders || [];
  return [hero('Administration','Farm operations','Open the sections available to your staff role.',canOpenStaffSection('requests')?link('Review requests','#requests','btn'):null),
    node('div','grid',canOpenStaffSection('users')?metric('Accounts shown',fmtInteger(users.length)):null,
      canOpenStaffSection('requests')?metric('Pending hen requests',fmtInteger(entries.filter(o=>o.kind==='purchase'&&o.status==='pending').length)):null,
      canOpenStaffSection('requests')?metric('Pending egg sales',fmtInteger(entries.filter(o=>o.kind==='sale'&&o.status==='pending').length)):null),
    canOpenStaffSection('requests')?card('Recent requests',staffOrders(entries.slice(0,8),false)):null];
}
const welcomedAccounts=new Set();
function showFarmWelcome(page,user) {
  if(page!=='dashboard'||!user||user.is_staff||welcomedAccounts.has(user.id))return;
  const key='farm-welcome:'+APP_BASE+':'+user.id;
  try { if(sessionStorage.getItem(key))return; } catch {}
  const channel=state.settings?.channel_url;
  let whats=null;
  try {
    const url=new URL(channel);
    if(url.protocol==='https:'&&['whatsapp.com','www.whatsapp.com'].includes(url.hostname)&&/^\/channel\/[A-Za-z0-9_-]+\/?$/.test(url.pathname)){
      whats=safeTextLink('Join WhatsApp Channel',url.href);
    }
  } catch {}
  const contact=safeTextLink('Contact Admin',state.settings?.contact_url);
  whats?.classList.add('btn');contact?.classList.add('btn','secondary');
  const box=node('dialog','farm-welcome');
  if(typeof box.showModal!=='function')return;
  box.setAttribute('aria-labelledby','farm-welcome-title');
  const close=()=>box.close();
  const cross=btn('×','ghost welcome-cross',close);
  cross.setAttribute('aria-label','Close welcome message');
  const title=node('h2','','Welcome to '+siteName());
  title.id='farm-welcome-title';
  const welcomeArt=node('div','reference-welcome-art',demoFarmArt('hen'),node('span','reference-welcome-badge','◉'));
  welcomeArt.setAttribute('aria-hidden','true');
  title.replaceChildren(node('span','','Welcome to'),node('strong','',siteName()));
  title.setAttribute('aria-label','Welcome to '+siteName());
  const channelButton=whats||link('WhatsApp Channel · coming soon','#support','btn');
  channelButton.classList.add('reference-channel-button');
  const contactButton=contact||link('Contact Admin','#support','btn secondary');
  box.append(cross,welcomeArt,title,node('section','welcome-body',
    node('p','welcome-urdu','اپنے فارم کی تازہ خبریں، انڈوں اور درخواستوں کی تفصیل یہاں دیکھیں۔'),
    whats?node('p','welcome-urdu','اہم اپ ڈیٹس کے لیے فارم کا آفیشل واٹس ایپ چینل جوائن کریں۔'):null,
    channelButton,node('div','reference-welcome-actions',contactButton,btn('Close','ghost',close))));
  box.querySelectorAll('a[href="#support"]').forEach(a=>a.addEventListener('click',close));
  box.addEventListener('close',()=>box.remove(),{once:true});
  box.addEventListener('click',ev=>{if(ev.target===box)box.close();});
  document.body.append(box);
  box.showModal();
  welcomedAccounts.add(user.id);
  try { sessionStorage.setItem(key,'1'); } catch {}
}
async function render() {
  const key = ++renderKey;
  const initial = location.hash.slice(1);
  const signupRoute = /^\/user\/register\/?$/.test(inAppPath() || '') || new URLSearchParams(location.search).has('ref');
  const u = state.user;
  const admin=onAdminRoute();
  const page = admin ? (!u?.is_staff ? 'login' : (initial && initial!=='login' ? initial : 'dashboard')) : (initial || (u ? 'dashboard' : signupRoute ? 'register' : 'home'));
  chrome(page);
  if(admin&&!u?.is_staff){renderAuth('login');return;}
  const publicPage=page==='legal' || page.startsWith('legal/');
  if (page==='reset' || page.startsWith('reset/') || (!u && !publicPage && page!=='home')) { renderAuth(page); return; }
  try {
    let output;
    if(publicPage) {
      output=await publicLegalScreen(page);
    } else if(!u && page==='home') {
      output=await publicLanding();
    } else if(u?.is_staff) {
      if (!canOpenStaffSection(page)) {
        output=[card('Section unavailable',note('Your staff role does not have access to this section.'),link('Back to overview','#dashboard','btn secondary'))];
      } else {
        if(!['roles','plans-catalog','security','reports'].includes(page)&&!page.startsWith('cms-admin')) {
          staff=await api('/api/staff/');
          if(key!==renderKey)return;
        }
        output=await staffView(page);
      }
    } else if (page==='buy') {
      output=await customerPlanScreen();
    } else if (page==='sell') {
      output=await customerSellScreen();
    } else if (page==='support' || page.startsWith('support/')) {
      output = await supportScreen(page,false);
    } else if (page === 'history' || page.startsWith('history/')) {
      output = await accountHistory(page);
    } else if (page === 'security') {
      output = await customerSecurity();
    } else if (page.startsWith('checkout/')) {
      output = await customerCheckout(page);
    } else if (page === 'rewards' || page==='prizes') {
      output = await customerRewards(page);
    } else { output = customer(page); }
    if (key !== renderKey) return;
    view.replaceChildren(...output.filter(x=>x!==null && x!==undefined));
    showFarmWelcome(page,u);
    tick();
  } catch(e) {
    if (key !== renderKey) return;
    view.replaceChildren(card('This page could not load',note(e.message),btn('Retry','secondary',()=>void render())));
  }
}
function start() {
  if (inAppPath() === null) {
    view.replaceChildren(card('Rehmat Poultry Farm',note('This page is outside the Rehmat installation path.')));
    return;
  }
  void refresh().then(render).catch(e=>{
    view.replaceChildren(card('Rehmat Poultry Farm',note(e.message),btn('Try again','secondary',start)));
  });
}
bindMobileMenu();
window.addEventListener('pagehide',()=>{
  for(const panel of document.querySelectorAll('.private-panel')) panel.remove();
});
window.addEventListener('hashchange',() => { closeMobileMenu(); if (state) void render(); });
window.setInterval(tick,1000);
start();
