'use strict';
async function staffReports() {
  const search=new URLSearchParams();
  const stateBox=node('div','stack');
  const dateFrom=field('From date','from','date',{});
  const dateTo=field('To date','to','date',{});
  const [stLabel,status]=historySelect('Request status',[['','All'],['pending','Pending'],['approved','Approved'],['rejected','Rejected'],['cancelled','Cancelled']]);
  const plans=await api('/api/plans/');
  const [plLabel,plan]=historySelect('Plan',[['','All plans'],...(plans.plans||[]).map(p=>[String(p.id),p.name])]);
  let rev=0;
  const mount=path=>mountedPath('/api/staff/reports/'+path)+'?'+search.toString();
  const words=[['requests','Requests'],['approved','Approved'],['eggs_sold','Eggs sold'],['amount_paisa','Quoted in period'],['settled_paisa','Externally reconciled']];
  async function load() {
    const seq=++rev;
    stateBox.replaceChildren(card('Loading report',note('Reading confirmed records.')));
    try {
      const r=await api('/api/staff/reports/?'+search.toString());
      if(seq!==rev)return;
      const summary=r.summary||{};
      const actions=node('div','actions form-actions',link('Download CSV',mount('export/'),'btn secondary'),link('Print / Save PDF',mount('print/'),'btn ghost'));
      const histogram=node('div','list');histogram.setAttribute('aria-label','Daily request counts');
      for(const day of (r.series||[]).slice(-31)) {
        const label=node('div','line',node('span','',day.day||''),node('strong','',fmtInteger(day.requests)+' requests · '+fmtInteger(day.approved)+' approved'));
        const progress=node('progress','');progress.max=Math.max(1,Number(day.requests)||0);progress.value=Math.max(0,Number(day.approved)||0);progress.setAttribute('aria-label','Approved requests');
        histogram.append(node('div','ticket-message',label,progress));
      }
      stateBox.replaceChildren(card('Period totals',
        node('p','subtle',(r.period?.from||'')+' to '+(r.period?.to||'')+' · Pakistan time'),
        node('div','grid',words.filter(([k])=>Object.hasOwn(summary,k)).map(([k,title])=>metric(title,k.endsWith('_paisa')?pkr(summary[k]):fmtInteger(summary[k])))),actions),
        card('Daily recorded requests',histogram.childElementCount?histogram:note('No requests in this period.')),
        card('Order records',list(r.rows,'No matching orders.',x=>rowInfo('Order #'+fmtInteger(x.id),[
          date(x.created_at),titleCase(x.kind),x.plan_name||null,fmtInteger(x.quantity),Object.hasOwn(x,'amount_paisa')?pkr(x.amount_paisa):null
        ].filter(Boolean).join(' · '),pill(x.status)))));
    } catch(err) {
      if(seq===rev)stateBox.replaceChildren(card('Report could not load',note(err.message),btn('Retry','ghost',()=>void load())));
    }
  }
  const controls=form([node('div','split',dateFrom,dateTo),node('div','split',stLabel,plLabel)],'Apply filters',async d=>{
    for(const [k,v] of [['from',d.from],['to',d.to],['status',status.value],['plan_id',plan.value]]){if(v)search.set(k,v);else search.delete(k);}
    await load();
  });
  void load();
  return [hero('Administration','Reports','Filter real farm orders by date, status and plan. Financial totals are shown only to authorized finance staff.'),card('Report filters',controls),stateBox];
}
