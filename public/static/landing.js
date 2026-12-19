'use strict';
// Rehmat's public introduction. No fictional customer counts, reviews or sales.
async function publicLanding() {
  const [catalog,content]=await Promise.all([api('/api/plans/').catch(()=>null),api('/api/content/').catch(()=>null)]);
  const p=copyFor('home');
  const settings=state?.settings || {};
  const defaults=[
    ['How do I create an account?','Use a username and password. A WhatsApp contact number is optional. Save the recovery code shown after signup.'],
    ['When does my hen become active?','After staff verify your purchase and physical fulfillment. A request or uploaded receipt alone does not activate a hen.'],
    ['When are eggs added?','The first verified physical egg is recorded at fulfillment. Later collection windows follow the plan in 24-hour steps. Only physically verified eggs are credited.'],
    ['How do I sell my eggs?','Submit a sale request from your available balance. The farm reviews it and records any verified outside transfer. This site does not send money.'],
    ['What if I need assistance?','Use the farm contact links if configured, or sign in to open a private support ticket.']
  ];
  const supplied=Array.isArray(settings.faq_list) ? settings.faq_list : [];
  const q=(supplied.length ? supplied.map(f=>[f.question,f.answer]) : defaults).map(([question,answer])=>node('details','public-faq',node('summary','',question),node('p','subtle',answer)));
  const brand=siteName(), heading=p.heading&&p.heading!==brand?p.heading:'Welcome to '+brand;
  const picture=(kind,label)=>{const m=node('div','entry-picture entry-picture-'+kind);m.setAttribute('role','img');m.setAttribute('aria-label',label);return m;};
  const wordmark=node('header','entry-wordmark',node('span','entry-wordmark-name',brand.replace(/\s*Poultry Farm$/i,'')||'Rehmat'),node('span','entry-wordmark-type','Poultry Farm'));
  wordmark.setAttribute('aria-hidden','true');
  const entryArt=node('div','entry-photo-frame',node('div','entry-photo-inner',picture('hero','Illustrative photograph of a hen outdoors'),node('span','entry-hero-basket')));
  const action=(label,path,icon)=>{const el=link(label,path,'btn public-'+path.slice(1));el.prepend(navIcon(icon));return el;};
  const credits=node('details','entry-credits',node('summary','','Photo credits'),
    node('p','','Illustrative photos, resized for the web: ',
      safeTextLink('Hen in grass — Mary and Andrew','https://commons.wikimedia.org/wiki/File:Hen_in_grass.jpg'), ' (',
      safeTextLink('CC BY 4.0','https://creativecommons.org/licenses/by/4.0/'), '); ',
      safeTextLink('Free range chicken flock — woodley wonderworks','https://commons.wikimedia.org/wiki/File:Free_range_chicken_flock.jpg'), ' (',
      safeTextLink('CC BY 2.0','https://creativecommons.org/licenses/by/2.0/'), '); ',
      safeTextLink('Spiral of Brown Eggs — Krugglesuvu','https://commons.wikimedia.org/wiki/File:Spiral_of_Brown_Eggs.jpg'), ' (',
      safeTextLink('CC BY-SA 4.0','https://creativecommons.org/licenses/by-sa/4.0/'), ').'));
  return [
    node('section','public-app-start entry-poster',wordmark,
      node('div','entry-welcome-hero',entryArt,
        node('header','public-welcome-copy entry-welcome-heading',node('h1','',heading),node('span','entry-swoosh')),
        node('div','public-entry-actions',action('Register','#register','users'),action('Login','#login','enter'))),
      node('div','entry-photo-banners',
        node('section','entry-banner entry-banner-eggs',node('h2','','Fresh from the Farm'),picture('eggs','A basket of brown eggs')),
        node('section','entry-banner entry-banner-flock',node('h2','','Quality Eggs, Healthy Poultry'),picture('flock','Illustrative photograph of hens beside a coop')))),
    node('details','public-app-information',
      node('summary','','Farm information & support'),
      node('div','public-app-details',
        node('p','subtle',p.description||settings.tagline||'Staff verify each purchase and physical fulfillment before a hen becomes active.'),
        publicPlanCards(catalog),...publicContentCards(content),...q,
        settings.support_note ? note(settings.support_note) : null,
        supportLinkRow() || link('Sign in for support','#login','btn secondary'),credits))
  ];
}
