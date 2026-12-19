'use strict';

function hasStaffCapability(cap) {
  const u=state?.user;
  return !!u?.is_staff && (u.role==='super_admin' || (Array.isArray(u.capabilities) && u.capabilities.includes(cap)));
}
function canOpenStaffSection(page) {
  const first=page.split('/')[0];
  return ({
    dashboard:true,security:true,
    users:hasStaffCapability('accounts')||hasStaffCapability('operations'),
    requests:hasStaffCapability('finance'),
    reports:hasStaffCapability('finance')||hasStaffCapability('operations'),
    rewards:hasStaffCapability('content')||hasStaffCapability('operations'),
    support:hasStaffCapability('support'),
    audit:state?.user?.role==='super_admin',
    'plans-admin':hasStaffCapability('operations'),
    'announcements':hasStaffCapability('content'),
    'plans-catalog':hasStaffCapability('operations'),
    'payments-admin':hasStaffCapability('finance'),'payout-schedule':hasStaffCapability('finance'),
    'content-admin':hasStaffCapability('site'),
    'cms-admin':hasStaffCapability('content'),
    roles:state?.user?.role==='super_admin' && hasStaffCapability('roles'),
    settings:state?.user?.role==='super_admin'
  })[first] || false;
}
function detailsBox(summary,...parts) {
  return node('details','feature-details',node('summary','',summary),parts);
}
function mediaEditor(endpoint,item,{altField=null,label='Image',privatePhoto=false}={}) {
  const fileField=field(label,'image','file',{accept:'image/jpeg,image/png,image/webp,.jpg,.jpeg,.png,.webp'});
  const imageInput=fileField.querySelector('input');
  const alt=altField?field('Image description (alt text)',altField,'text',{maxlength:140,value:item.image_alt||''}):null;
  const preview=node('div','feature-media-preview'),notice=node('p','subtle photo-status');
  notice.setAttribute('role','status');
  let generation=0;
  imageInput.addEventListener('change',()=>{
    const seq=++generation,f=imageInput.files[0];
    preview.replaceChildren();notice.textContent=f?checkPrizeFile(f):'';
    if(!f||notice.textContent)return;
    const reader=new FileReader();
    reader.addEventListener('load',()=>{
      if(seq!==generation)return;
      const pic=pictureFrame(String(reader.result||''),'Selected image preview',{preview:true,eager:true});
      if(pic)preview.replaceChildren(pic);
    },{once:true});reader.readAsDataURL(f);
  });
  const uploader=form([fileField,alt,notice,preview,note(privatePhoto?'JPG, PNG, or WebP up to 5 MiB.':'Use an image you can publish: JPG, PNG, or WebP up to 5 MiB.')],
    'Upload image',async d=>{
      const image=imageInput.files[0],error=checkPrizeFile(image);if(error)throw Error(error);
      const body=new FormData();body.set('image',image,image.name);
      if(altField)body.set(altField,d[altField].trim());
      await api(endpoint,body);await render();feedback('Image saved.');
    });
  return [uploader,item.image_url?form([checkbox('Confirm image removal','confirmed',false)],'Remove image',async d=>{
    if(d.confirmed!=='on')throw Error('Confirm image removal first.');
    await api(endpoint,{remove:true});await render();feedback('Image removed.');
  }):null];
}
function featureImage(item,heading) {
  return pictureFrame(item.image_url,item.image_alt || heading,{eager:true});
}
function realPlanFacts(p,includeStock=false) {
  return node('p','subtle',[
    Number(p.price_paisa)>0 ? pkr(p.price_paisa)+' per hen' : '',
    planLabel(p.duration_days),
    includeStock ? fmtInteger(p.stock)+' available' : ''
  ].filter(Boolean).join(' · '));
}
function snapshotLine(plan) {
  return plan?.name ? node('div','snapshot-line',
    node('h3','',plan.name),
    realPlanFacts(plan),
    plan.terms ? node('p','subtle feature-copy',plan.terms) : null) : null;
}
function publicPlanCards(data) {
  const plans=Array.isArray(data?.plans)?data.plans.filter(p=>p.active!==false):[];
  if(!plans.length)return null;
  return card('Hen plans',node('div','feature-grid',plans.map(p=>card(p.name,
    featureImage(p,p.name),realPlanFacts(p),p.description?node('p','subtle feature-copy',p.description):null,
    p.terms?detailsBox('Plan terms',node('p','subtle feature-copy',p.terms)):null,
    link('Sign in to request hens','#login','btn secondary')))),
    note('Only verified physical eggs are recorded. These terms do not guarantee a cash return.'));
}
function customerJourneySteps(labels,current) {
  const steps=node('ol','customer-journey',labels.map((label,i)=>{
    const li=node('li',i===current?'is-current':'',node('b','',String(i+1)),node('span','',label));
    if(i===current)li.setAttribute('aria-current','step');
    return li;
  }));
  steps.setAttribute('aria-label','Order steps'); return steps;
}
async function customerPlanScreen() {
  const data=await api('/api/plans/');
  const journey=customerJourneySteps(['Quantity','Payment'],0);
  const buyCopy=copyFor('buy');
  const intro=node('section','reference-buy-intro',node('h1','',buyCopy.heading||'Buy Hens'));
  const explanation=note(buyCopy.description||(state.physical_mode ? 'Only eggs actually collected and verified by staff are credited.' : 'Review the plan terms before starting a request.'));
  explanation.classList.add('reference-buy-note');
  if(!data.catalog_required){
    const settings=state.settings||{};
    const facts=node('div','demo-hen-facts',
      metric('Hen Price',Number(settings.hen_price_paisa)>0?pkr(settings.hen_price_paisa):'Not published'),
      metric('Egg credits','Verified only'),
      metric('Referral reward',Number(settings.referral_points)>0?fmtInteger(settings.referral_points)+' points':'Not published'),
      metric('Plan Days',Number(settings.plan_days)>0?fmtInteger(settings.plan_days):'Not published'));
    const order=orderForm('purchase');
    const isOpen=order.tagName==='FORM';
    const buy=btn('Buy Hen','reference-buy-cta',()=>{
      ticket.hidden=true;quantityPane.hidden=false;
      quantityPane.querySelector('input[name="quantity"]')?.focus();
    });
    buy.disabled=!isOpen;
    buy.prepend(navIcon('buy'));
    const ticket=node('section','card demo-hen-ticket',node('div','demo-hen-ticket-title',demoFarmArt('hen'),node('strong','',henName())),facts,buy,isOpen?null:order);
    const qtyHero=node('div','reference-quantity-hero',demoFarmArt('hen'),
      node('div','',node('strong','',henName()),node('span','pill',Number(settings.hen_price_paisa)>0?pkr(settings.hen_price_paisa)+' per hen':'Price not published')));
    const qtyBack=btn('Back to hen details','ghost',()=>{quantityPane.hidden=true;ticket.hidden=false;buy.focus();});
    const quantityPane=node('div','reference-quantity-pane',qtyHero,isOpen?order:null,qtyBack,
      settings.plan_days?note(planLabel(settings.plan_days)+' · First verified credit counts as day 1.'):null);
    quantityPane.hidden=true;
    return [node('div','reference-buy-panel',intro,journey,ticket,quantityPane,explanation)];
  }
  const plans=Array.isArray(data.plans)?data.plans.filter(p=>p.active!==false):[];
  if(!plans.length)return [node('div','reference-buy-panel',intro,journey,card('No plans currently available',note('The farm has not published an active plan. Check again later.')),explanation)];
  const chooser=node('div','feature-grid demo-hen-plan-list');
  const selection=node('div','stack');selection.id='selected-plan';
  let chooseId=null;
  const controls=[];
  function choose(p) {
    chooseId=Number(p.id);
    controls.forEach(([b,id])=>b.setAttribute('aria-pressed',String(id===chooseId)));
    selection.replaceChildren(card('Request: '+p.name,realPlanFacts(p,true),
      p.terms ? node('p','subtle feature-copy',p.terms):null,
      note('Your approved plan keeps its price, duration and terms. Only verified physical eggs are recorded.'),
      Number(p.stock)>0?orderForm('purchase',p):note('This plan is out of stock.')));
    selection.querySelector('h2')?.setAttribute('tabindex','-1');
    selection.querySelector('h2')?.focus();
  }
  for(const p of plans) {
    const pick=btn('Choose '+p.name,'secondary',()=>choose(p));
    pick.setAttribute('aria-pressed','false');
    pick.setAttribute('aria-controls','selected-plan');
    pick.disabled=Number(p.stock)<1;
    controls.push([pick,Number(p.id)]);
    chooser.append(card(p.name,featureImage(p,p.name)||demoFarmArt('hen'),realPlanFacts(p,true),
      p.description?node('p','subtle feature-copy',p.description):null,
      p.terms?detailsBox('Plan terms',node('p','subtle feature-copy',p.terms)):null,
      Number(p.stock)>0?pick:node('span','pill','Out of stock')));
  }
  return [node('div','reference-buy-panel',intro,journey,chooser,selection,explanation)];
}
function planFields(p) {
  return [
    field('Plan name','name','text',{required:true,maxlength:100,value:p?.name||''}),
    field('Plan description','description','text',{multiline:true,maxlength:1200,value:p?.description||''}),
    field('Plan terms','terms','text',{multiline:true,maxlength:2500,value:p?.terms||''}),
    node('div','split',
      field('Plan price (paisa)','price_paisa','number',{required:true,min:1,max:100000000,step:1,value:p?.price_paisa}),
      field('Duration in days','duration_days','number',{required:true,min:1,max:365,step:1,value:p?.duration_days})),
    node('div','split',
      field('Maximum per order','max_per_order','number',{required:true,min:1,max:100,step:1,value:p?.max_per_order??100}),
      field('First eligible referral points','referral_points','number',{required:true,min:0,max:10000,step:1,value:p?.referral_points??0})),
    !p?field('Initial available stock','stock','number',{required:true,min:0,max:1000000,step:1,value:0}):null,
    checkbox('Show this plan in the customer catalog','active',!!p?.active)
  ];
}
function planEditor(p) {
  return form(planFields(p),p?'Save plan':'Add plan',async d=>{
    const body={action:'save',id:p?Number(p.id):null,active:d.active==='on',
      name:d.name.trim(),description:d.description.trim(),terms:d.terms.trim()};
    for(const key of ['price_paisa','duration_days','max_per_order','referral_points'])body[key]=Number(d[key]);
    if(!p)body.stock=Number(d.stock);
    await api('/api/staff/plans/',body);await render();feedback(p?'Plan saved.':'Plan added. Open it below to add an image.');
  });
}
function staffPlanRow(p) {
  const endpoint='/api/staff/plans/'+encodeURIComponent(p.id)+'/';
  return rowInfo(p.name,null,pill(p.active?'Published':'Hidden'),[
    featureImage(p,p.name),realPlanFacts(p,true),
    detailsBox('Edit '+p.name,
      planEditor(p),
      detailsBox('Adjust available stock',note('Stock is separate from the plan edit. Use a documented count correction.'),
        form([field('Change in stock','delta','number',{required:true,min:-1000000,max:1000000,step:1}),
          field('Reason for stock adjustment','reason','text',{required:true,maxlength:240})],'Record stock change',async d=>{
          const delta=Number(d.delta),reason=d.reason.trim();if(!delta||!reason)throw Error('Enter a non-zero change and a reason.');
          await api(endpoint+'stock/',{delta,reason});await render();feedback('Stock adjustment recorded.');
        })),
      detailsBox('Plan photo',mediaEditor(endpoint+'image/',p,{label:'Plan image'})))]);
}
async function staffPlanCatalog() {
  const {plans=[]}=await api('/api/staff/plans/');
  return [hero('Administration','Plan catalog','Maintain the list of hen plans without changing earlier orders.'),
    node('div','stack',card('Create a hen plan',planEditor(null)),card('Existing plans',list(plans,'No hen plans configured.',staffPlanRow)))];
}
const CMS_GROUPS={
  gallery:['Gallery','gallery item'],
  reviews:['Customer reviews','review'],
  policies:['Policies and terms','policy'],
  documents:['Farm documents','document']
};
function cmsFields(group,item) {
  const i=item || {};
  const text=(label,key,max,opts={})=>field(label,key,'text',{maxlength:max,value:i[key]||'',...opts});
  const long=(label,key,max,required=false)=>text(label,key,max,{multiline:true,required});
  const bool=(label,key)=>checkbox(label,key,!!i[key]);
  if(group==='gallery')return [text('Gallery title','title',120,{required:true}),long('Caption','caption',600),
    field('Display order','sort_order','number',{min:0,max:999999,step:1,value:i.sort_order??0}),bool('Publish gallery image','published')];
  if(group==='reviews')return [text('Customer name as approved for display','author',90,{required:true}),
    field('Rating (1 to 5)','rating','number',{required:true,min:1,max:5,step:1,value:i.rating??5}),
    long('Review text','body',3000,true),bool('I have the customer’s consent to publish this review','consent'),bool('Publish approved review','published')];
  if(group==='policies')return [text('Policy slug','slug',80,{required:true,pattern:'[a-z0-9]+(?:-[a-z0-9]+)*',placeholder:'refund-policy'}),
    text('Policy title','title',160,{required:true}),long('Policy text','body',7000,true),bool('Publish this policy','published')];
  return [text('Document title','title',150,{required:true}),text('Issuing body','issuer',140,{required:true}),
    node('div','split',field('Date issued','issued_on','date',{value:i.issued_on || ''}),field('Expiration date (optional)','expires_on','date',{value:i.expires_on || ''})),
    long('Document note','note',700),bool('I verified this is a genuine document issued by the named body','verified'),bool('Publish verified document','published')];
}
function cmsEditor(group,item) {
  const endpoint='/api/staff/content/'+group+'/';
  return form(cmsFields(group,item),item?'Save '+CMS_GROUPS[group][1]:'Add '+CMS_GROUPS[group][1],async d=>{
    const payload={};
    if(item)payload.id=Number(item.id);
    for(const [k,v] of Object.entries(d))payload[k]=['sort_order','rating'].includes(k)?Number(v):String(v).trim();
    for(const k of ['published',...(group==='reviews'?['consent']:group==='documents'?['verified']:[])])payload[k]=d[k]==='on';
    if(group==='reviews'&&payload.published&&!payload.consent)throw Error('Publishing needs the reviewer’s consent.');
    if(['gallery','documents'].includes(group)&&payload.published&&!item?.image_url)throw Error('Save a draft, upload its image, then publish it.');
    if(group==='documents'&&payload.published&&(!payload.verified||!payload.issued_on||!payload.issuer))throw Error('Confirm the actual issuing body and add the date issued before publishing.');
    await api(endpoint,payload);await render();feedback(item?'Content saved.':'Content added.');
  });
}
function cmsRow(group,i) {
  const type=CMS_GROUPS[group][1],title=i.title||i.author||type;
  const endpoint='/api/staff/content/'+group+'/';
  const media=['gallery','documents'].includes(group);
  return rowInfo(title,null,pill(i.publicly_visible===false&&i.published?'Not publicly visible':i.published?'Published':'Draft'),[media?featureImage(i,title):null,
    detailsBox('Edit '+title,cmsEditor(group,i),
      media?detailsBox('Image',mediaEditor(endpoint+encodeURIComponent(i.id)+'/image/',i,{altField:'alt'})):null,
      detailsBox('Remove '+type,form([checkbox('Confirm permanent deletion','confirmed',false)],'Delete '+type,async d=>{
        if(d.confirmed!=='on')throw Error('Confirm permanent deletion first.');
        await api(endpoint,{id:Number(i.id),action:'delete'});await render();feedback('Content deleted.');
      })))]);
}
async function staffContentScreen(page) {
  const key=page.split('/')[1],group=Object.hasOwn(CMS_GROUPS,key)?key:null;
  if(!group) return [hero('Administration','Published content','Manage real gallery items, approved reviews, legal policies and genuine documents.'),
    node('div','feature-grid',Object.entries(CMS_GROUPS).map(([id,[title]])=>card(title,link('Manage '+title.toLowerCase(),'#cms-admin/'+id,'btn secondary'))))];
  const data=await api('/api/staff/content/');
  const [title,item]=CMS_GROUPS[group],entries=Array.isArray(data[group])?data[group]:[];
  return [hero('Public content',title,'Only publish content the farm is authorized to show.',link('Back to content','#cms-admin','btn')),
    node('div','stack',card('Add '+item,group==='documents'||group==='gallery'?note('Save a draft, upload the actual image, then publish it.'):null,cmsEditor(group,null)),
      card('Saved '+title.toLowerCase(),list(entries,'Nothing added yet.',i=>cmsRow(group,i))))];
}
function publicContentCards(data) {
  const gallery=(data?.gallery||[]).filter(x=>x.image_url);
  const reviews=data?.reviews||[];
  const docs=(data?.documents||[]).filter(x=>x.image_url && x.verified!==false);
  const policies=data?.policies||[];
  return [
    gallery.length?card('Farm gallery',node('div','feature-grid',gallery.map(x=>card(x.title,featureImage(x,x.title),x.caption?node('p','subtle feature-copy',x.caption):null)))):null,
    reviews.length?card('Customer reviews',node('div','feature-grid',reviews.map(x=>card(x.author,
      node('p','subtle',fmtInteger(x.rating)+' / 5'),node('p','feature-copy',x.body))))):null,
    docs.length?card('Farm documents',node('div','feature-grid',docs.map(x=>card(x.title,
      node('p','subtle','Issued by '+x.issuer+(x.issued_on?' · '+x.issued_on:'')),
      x.expires_on?node('p','subtle','Expires '+x.expires_on):null,featureImage(x,x.title),
      x.note?node('p','subtle feature-copy',x.note):null,x.disclaimer?note(x.disclaimer):null)))):null,
    policies.length?card('Terms and policies',node('div','actions',policies.map(x=>link(x.title,'#legal/'+encodeURIComponent(x.slug),'btn ghost')))):null
  ].filter(Boolean);
}
async function publicLegalScreen(page) {
  const data=await api('/api/content/');
  const policies=Array.isArray(data.policies)?data.policies:[];
  const slug=page.split('/')[1],selected=slug?policies.find(x=>encodeURIComponent(x.slug)===slug):null;
  const home=state?.user?'#dashboard':'#home';
  if(slug&&!selected)return [hero('Farm information','Policy unavailable','This policy is not currently published.',link('All policies','#legal','btn'))];
  if(selected)return [hero('Farm information',selected.title,'Current policy published by the farm.',link('All policies','#legal','btn')),
    card('Policy text',node('p','feature-copy',selected.body))];
  return [hero('Farm information','Terms and policies','Read the actual policies published by the farm.',link('Back to home',home,'btn')),
    card('Published policies',policies.length?node('div','actions',policies.map(x=>link(x.title,'#legal/'+encodeURIComponent(x.slug),'btn secondary'))):note('The farm has not published any policies here.'))];
}
function staffRoleSelector(roles,current) {
  const allowed=roles.filter(r=>r.key!=='super_admin');
  const [label,input]=historySelect('Staff role',allowed.map(r=>[r.key,r.label]));
  input.name='role';if(current)input.value=current;
  input.required=true;
  return label;
}
async function staffRolesScreen() {
  if(state.user?.role!=='super_admin') return [card('Staff roles are restricted',note('Only the super administrator can assign staff roles.'))];
  const data=await api('/api/staff/roles/'),users=data.users||[],roles=data.roles||[];
  const result=node('div','stack');
  const create=card('Create staff account',note('Issue a one-time setup link after choosing the minimum access needed. Staff passwords are never shown.'),
    form([usernameField('New staff username',{autocomplete:'off'}),staffRoleSelector(roles)],'Create staff account',async d=>{
      result.replaceChildren();
      const created=await api('/api/staff/roles/',{username:d.username.trim(),role:d.role});
      result.replaceChildren(staffLinkPanel('setup',created.setup_url,d.username.trim()),btn('Hide link and refresh staff list','ghost',()=>void render()));
      const heading=result.querySelector('h2');if(heading){heading.tabIndex=-1;heading.focus();}feedback('Staff account created.');
    }),result);
  const listUsers=list(users,'No staff accounts found.',u=>{
    const locked=u.role==='super_admin'||Number(u.id)===Number(state.user.id);
    const assigned=roles.find(r=>r.key===u.role)?.label||titleCase(u.role);
    return rowInfo(u.username,assigned+(u.active===false?' · Inactive':''),null,locked?note('Protected role'):detailsBox('Edit role for '+u.username,
      form([staffRoleSelector(roles,u.role)],'Save staff role',async d=>{
        await api('/api/staff/roles/',{id:Number(u.id),role:d.role});await render();feedback('Staff role updated.');
      })));
  });
  return [hero('Administration','Staff roles','Assign operational, finance, support or content permissions. Super administrator access is protected.'),
    node('div','stack',create,card('Staff accounts',listUsers),
      card('Role permissions',list(roles,'No permissions listed.',r=>rowInfo(r.label,(r.capabilities||[]).join(', ')))))];
}

function customerPreferenceCards(prefs) {
  if(!prefs)return [];
  const city=card('Preferences',form([
    field('City (optional)','city','text',{maxlength:80,value:prefs.city || ''}),
    checkbox('Opt in to farm announcements','announcements_opt_in',!!prefs.announcements_opt_in),
    note('Announcements are optional. Required account, order and support notices still appear.')
  ],'Save preferences',async d=>{
    await api('/api/preferences/',{city:d.city.trim(),announcements_opt_in:d.announcements_opt_in==='on'});
    await render();feedback('Preferences saved.');
  }));
  const photo=card('Private profile photo',note('This photo is visible only in your private account.'),
    pictureFrame(prefs.photo_url,'Your private profile photo',{eager:true}),
    mediaEditor('/api/preferences/photo/',{image_url:prefs.photo_url},{label:'Choose profile photo',privatePhoto:true}));
  const changePayout=prefs.payout_key_ready===true ? card('Saved Easypaisa payout details',
    prefs.saved_payout_available ? node('p','subtle','Saved number: ',node('strong','',prefs.saved_payout_masked || 'Masked')) :
      note('No payout account is saved. You can enter payout details when requesting an egg sale.'),
    note('Older saved details are never shown in full. Re-enter the title and number to update them.'),
    prefs.saved_payout_available ? form([
      checkbox('Allow staff to prepare manual payouts to this saved account','staff_payout_opt_in',!!prefs.staff_payout_opt_in),
      note('Optional. Staff can prepare a payment only for verified available eggs. Nothing is transferred automatically. Replacing the saved account turns this off.'),
      field('Password to confirm payout consent','current_password','password',{required:true,maxlength:72,autocomplete:'current-password'})
    ],'Save payout consent',async d=>{
      await api('/api/preferences/',{staff_payout_opt_in:d.staff_payout_opt_in==='on',current_password:d.current_password});
      await render();feedback('Payout consent saved.');
    }) : null,

    detailsBox(prefs.saved_payout_available?'Replace saved payout details':'Save payout details',
      form([field('Saved payout account title','payout_title','text',{required:true,maxlength:100}),
        field('Saved payout account number','payout_number','tel',{required:true,maxlength:11,pattern:'03[0-9]{9}',inputmode:'numeric',autocomplete:'off'}),
        field('Password to update payout details','current_password','password',{required:true,maxlength:72,autocomplete:'current-password'})],
        'Save Easypaisa details',async d=>{
        await api('/api/preferences/',{payout:{number:d.payout_number.trim(),title:d.payout_title.trim()},current_password:d.current_password});
        await render();feedback('Easypaisa details saved.');
      })),
    prefs.saved_payout_available ? detailsBox('Remove saved payout details',
      form([field('Password to remove payout details','current_password','password',{required:true,maxlength:72,autocomplete:'current-password'})],
        'Remove saved Easypaisa details',async d=>{
        await api('/api/preferences/',{payout:null,current_password:d.current_password});await render();feedback('Saved Easypaisa details removed.');
      })) : null) : null;
  return [city,photo,changePayout];
}
function logoutAllCard() {
  return card('Sign out of every device',note('This signs out all devices, including this one. It also clears remembered sign-ins.'),
    form([field('Password to sign out every device','current_password','password',{required:true,maxlength:72,autocomplete:'current-password'})],
      'Sign out all devices',async d=>{
      await api('/api/logout-all/',{current_password:d.current_password});
      state={...state,user:null};staff=null;
      navigate('login','Signed out of every device.');
    }));
}

async function customerSellScreen() {
  const journey=customerJourneySteps(['Market','Method','Request'],0);
  const copy=copyFor('sell');
  const eggs=Number(state.eggs||0);
  const header=node('div','reference-sell-header',node('span','reference-cart','🛒'),
    node('h1','',copy.heading||'Egg Sell Market'));
  header.firstChild.setAttribute('aria-hidden','true');
  const balance=node('div','reference-sell-balance',demoFarmArt('basket'),node('span','','Available Balance'),
    node('strong','',fmtInteger(eggs)+(eggs===1?' Egg':' Eggs')));
  const hint=note(copy.description||'Only verified eggs can be sold. The site does not transfer money.');
  const shell=(...children)=>[node('section','reference-sell-panel',journey,header,balance,children,hint)];
  const unavailable=(reason)=>node('div','reference-sell-unavailable',node('span','reference-big-alert','!'),
    node('strong','','Select Hen'),note(reason),link('View your history','#history','reference-farm-more'));
  if(!state.settings?.withdrawals_enabled)return shell(unavailable('New withdrawal requests are currently closed.'));
  if(!state.farm_operations_enabled)return shell(unavailable('Farm orders are not open yet.'));
  const prefs=state.manual_payments ? await api('/api/preferences/').catch(()=>null) : null;
  if(!state.settings?.sale_by_lot)return shell(eggs===0?unavailable('You do not have any eggs available to sell.'):
    node('div','reference-sell-unavailable',orderForm('sale',null,{prefs})));
  const minimum=positiveSetting('min_sale_eggs',1,10000);
  const lots=(state.farm||[]).filter(lot=>Number(lot.sellable_eggs)>=minimum);
  if(!lots.length) return shell(unavailable('No eligible hen lots. Only verified eggs can be sold.'));
  const [label,select]=historySelect('Farm lot',[
    ['', 'Choose a lot'],
    ...lots.map(lot=>[String(lot.id),(lot.plan?.name||'Hen lot')+' #'+lot.id+' · '+fmtInteger(lot.sellable_eggs)+' sellable eggs'])
  ]);
  const selected=node('div','stack');
  select.addEventListener('change',()=>{
    const lot=lots.find(row=>String(row.id)===select.value);
    selected.replaceChildren(...(lot?[card('Sell from lot #'+lot.id,
      note(fmtInteger(lot.sellable_eggs)+' verified eggs available from this lot.'),orderForm('sale',null,{lot,prefs}))]:[]));
  });
  return shell(node('div','stack',card('Choose which lot to sell from',label),selected));
}

async function staffAnnouncements() {
  const result=await api('/api/staff/announcements/');
  const edit=(item)=>form([
    field('Announcement title','title','text',{required:true,maxlength:90,value:item?.title||''}),
    field('Announcement message','body','text',{required:true,maxlength:150,value:item?.body||''})
  ],item?'Save draft':'Create draft',async d=>{
    await api('/api/staff/announcements/',{action:'save',title:d.title.trim(),body:d.body.trim(),...(item?{id:item.id}:{})});
    await render();feedback('Announcement draft saved. Nothing was sent.');
  });
  return [hero('Administration','Announcements','Send in-app notices only to customers who opted in. This does not send external messages.'),
    card('New announcement',edit(null)),
    card('Drafts and sent notices',list(result.announcements,'No announcements yet.',a=>rowInfo(a.title,a.body,
      a.published_at?pill('sent'):pill('draft'),a.published_at?note(fmtInteger(a.delivered)+' opted-in accounts · '+date(a.published_at)):
      [detailsBox('Edit draft',edit(a)),form([checkbox('Send to opted-in customers in the app','confirmed',false)],'Publish notice',async d=>{
        if(d.confirmed!=='on')throw Error('Confirm that the intended audience should receive this message.');
        const sent=await api('/api/staff/announcements/',{action:'publish',id:a.id,confirmed:true});
        await render();feedback('In-app notice sent to '+fmtInteger(sent.delivered)+' opted-in accounts.');
      })])))];
}
